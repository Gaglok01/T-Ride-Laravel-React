<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\RentableItem;
use App\Models\RentalCalendarBlock;
use App\Models\RentalOwnerProfile;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RentalCalendarController extends Controller
{
    private function ownerItem(Request $request, int $id): RentableItem
    {
        return RentableItem::query()
            ->where('owner_id', $request->user('web')->id)
            ->findOrFail($id);
    }

    private function approvedOwner(Request $request): void
    {
        abort_unless(
            RentalOwnerProfile::query()
                ->where('user_id', $request->user('web')->id)
                ->where('verification_status', 'approved')
                ->exists(),
            403,
            'Approved rental owner required.'
        );
    }

    private function publicBlock(RentalCalendarBlock $block): array
    {
        return [
            'id' => $block->id,
            'start_date' => $block->start_date->format('Y-m-d'),
            'end_date' => $block->end_date->format('Y-m-d'),
            'reason' => $block->reason,
        ];
    }

    public function index(Request $request, int $id)
    {
        $item = $this->ownerItem($request, $id);

        $blocks = RentalCalendarBlock::query()
            ->where('rentable_item_id', $item->id)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get()
            ->map(fn ($block) => $this->publicBlock($block));

        return response()->json([
            'status' => true,
            'data' => $blocks,
        ]);
    }

    public function store(Request $request, int $id)
    {
        $this->approvedOwner($request);

        $data = $request->validate([
            'start_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ],
            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],
            'reason' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        $start = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $data['start_date']
        );

        $end = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $data['end_date']
        );

        if ($start->diffInDays($end) > 366) {
            throw ValidationException::withMessages([
                'end_date' => 'Maximum period is 366 days.',
            ]);
        }

        $block = DB::transaction(function () use (
            $request,
            $id,
            $data
        ) {
            // Serialize concurrent writes for this vehicle.
            $item = RentableItem::query()
                ->where('owner_id', $request->user('web')->id)
                ->lockForUpdate()
                ->findOrFail($id);

            // R5E_BOOKING_CONFLICT_GUARD
            // The item row is already locked by this transaction.
            // All future booking writers must lock the same row.
            $blockingStatuses = [
                'rejected',
                'cancelled',
                'canceled',
                'expired',
            ];

            $activeBookings = \App\Models\RentableBooking::query()
                ->where('rentable_item_id', $item->id)
                ->where(function ($query) use ($blockingStatuses) {
                    $query->whereNull('status')
                        ->orWhereNotIn('status', $blockingStatuses);
                });

            // Legacy bookings without dates require manual review.
            $legacyConflict = (clone $activeBookings)
                ->where(function ($query) {
                    $query->whereNull('start_date')
                        ->orWhereNull('end_date');
                })
                ->exists();

            if ($legacyConflict) {
                abort(409, 'Existing rental booking requires date review.');
            }

            // Booking periods: [start_date, end_date).
            // Owner blocks: inclusive start_date and end_date.
            $bookingConflict = (clone $activeBookings)
                ->whereDate('start_date', '<=', $data['end_date'])
                ->whereDate('end_date', '>', $data['start_date'])
                ->exists();

            if ($bookingConflict) {
                abort(409, 'Calendar period overlaps an existing booking.');
            }

            $overlap = RentalCalendarBlock::query()
                ->where('rentable_item_id', $item->id)
                ->whereDate('start_date', '<=', $data['end_date'])
                ->whereDate('end_date', '>=', $data['start_date'])
                ->exists();

            if ($overlap) {
                abort(409, 'Calendar period overlaps an existing block.');
            }

            return RentalCalendarBlock::create([
                'rentable_item_id' => $item->id,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'reason' => $data['reason'] ?? null,
            ]);
        }, 3);

        return response()->json([
            'status' => true,
            'message' => 'Calendar period blocked.',
            'data' => $this->publicBlock($block),
        ], 201);
    }

    public function destroy(Request $request, int $id, int $block)
    {
        $this->approvedOwner($request);

        DB::transaction(function () use ($request, $id, $block) {
            $item = RentableItem::query()
                ->where('owner_id', $request->user('web')->id)
                ->lockForUpdate()
                ->findOrFail($id);

            $calendarBlock = RentalCalendarBlock::query()
                ->where('rentable_item_id', $item->id)
                ->whereKey($block)
                ->firstOrFail();

            $calendarBlock->delete();
        }, 3);

        return response()->json([
            'status' => true,
            'message' => 'Calendar period unblocked.',
        ]);
    }
}
