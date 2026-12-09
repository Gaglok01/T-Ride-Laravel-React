<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RentableItem;
use App\Models\RentalOwnerProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminRentalMarketplaceController extends Controller
{
    public function owners(Request $request)
    {
        $query = RentalOwnerProfile::query()->latest();

        if ($request->filled('status')) {
            $data = $request->validate([
                'status' => [
                    'required',
                    Rule::in(['pending', 'approved', 'rejected'])
                ],
            ]);

            $query->where(
                'verification_status',
                $data['status']
            );
        }

        return response()->json([
            'status' => true,
            'data' => $query->paginate(20),
        ]);
    }

    public function items(Request $request)
    {
        $query = RentableItem::query()->latest();

        if ($request->filled('status')) {
            $data = $request->validate([
                'status' => [
                    'required',
                    Rule::in(['pending', 'approved', 'rejected'])
                ],
            ]);

            $query->where(
                'approval_status',
                $data['status']
            );
        }

        return response()->json([
            'status' => true,
            'data' => $query->paginate(20),
        ]);
    }

    public function reviewOwner(Request $request, int $id)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        $adminId = $request->user('api')->id;

        $profile = DB::transaction(function () use ($id, $data, $adminId) {
            $profile = RentalOwnerProfile::query()
                ->lockForUpdate()
                ->findOrFail($id);

            $previous = $profile->verification_status;

            if ($previous === $data['decision']) {
                abort(409, 'Owner already has this verification status.');
            }

            $profile->verification_status = $data['decision'];
            $profile->save();

            if ($data['decision'] === 'rejected') {
                RentableItem::where('owner_id', $profile->user_id)
                    ->update([
                        'status' => 'unavailable',
                        'approval_status' => 'pending',
                        'approved_at' => null,
                    ]);
            }

            DB::table('rental_marketplace_review_logs')->insert([
                'admin_user_id' => $adminId,
                'subject_type' => 'owner',
                'subject_id' => $profile->id,
                'previous_status' => $previous,
                'new_status' => $data['decision'],
                'decision' => $data['decision'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $profile;
        }, 3);

        return response()->json([
            'status' => true,
            'data' => $profile,
        ]);
    }

    public function reviewItem(Request $request, int $id)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        $adminId = $request->user('api')->id;

        $item = DB::transaction(function () use ($id, $data, $adminId) {
            // Resolve owner identity without taking a vehicle lock.
            $candidate = RentableItem::query()
                ->select(['id', 'owner_id'])
                ->findOrFail($id);

            if (!$candidate->owner_id) {
                abort(409, 'Listing has no registered owner.');
            }

            // Consistent lock order: owner first, vehicle second.
            $owner = RentalOwnerProfile::query()
                ->where('user_id', $candidate->owner_id)
                ->lockForUpdate()
                ->first();

            if (!$owner || $owner->verification_status !== 'approved') {
                abort(409, 'Owner is not approved.');
            }

            $item = RentableItem::query()
                ->lockForUpdate()
                ->findOrFail($id);

            if ($item->owner_id !== $owner->user_id) {
                abort(409, 'Listing ownership changed. Retry review.');
            }

            $previous = $item->approval_status;

            if ($previous === $data['decision']) {
                abort(409, 'Listing already has this approval status.');
            }

            $item->approval_status = $data['decision'];
            $item->approved_at = $data['decision'] === 'approved'
                ? now()
                : null;

            $item->status = 'unavailable';
            $item->save();

            DB::table('rental_marketplace_review_logs')->insert([
                'admin_user_id' => $adminId,
                'subject_type' => 'item',
                'subject_id' => $item->id,
                'previous_status' => $previous,
                'new_status' => $data['decision'],
                'decision' => $data['decision'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $item;
        }, 3);

        return response()->json([
            'status' => true,
            'data' => $item,
        ]);
    }

    public function vehicleDetails(Request $request, int $id)
    {
        $item = RentableItem::query()->findOrFail($id);

        $detail = \App\Models\RentalVehicleDetail::query()
            ->where('rentable_item_id', $item->id)
            ->first();

        $specifications = $detail ? $detail->only([
            'make', 'model', 'year', 'color',
            'mileage', 'transmission', 'fuel_type', 'seats',
        ]) : null;

        $photos = [];

        foreach (($item->images ?? []) as $path) {
            if (
                is_string($path)
                && preg_match(
                    '#^rental-vehicle-photos/' . $item->id
                    . '/([a-f0-9-]{36}\.webp)$#',
                    $path,
                    $matches
                )
            ) {
                $photos[] = [
                    'id' => $matches[1],
                    'url' => url(
                        '/api/admin/rental/items/'
                        . $item->id . '/photos/' . $matches[1]
                    ),
                ];
            }
        }

        return response()->json([
            'status' => true,
            'data' => [
                'id' => $item->id,
                'name' => $item->name,
                'owner_id' => $item->owner_id,
                'approval_status' => $item->approval_status,
                'availability' => $item->status,
                'specifications' => $specifications,
                'photos' => $photos,
            ],
        ]);
    }

    public function vehiclePhoto(Request $request, int $id, string $photo)
    {
        $item = RentableItem::query()->findOrFail($id);

        abort_unless(
            preg_match('/^[a-f0-9-]{36}\.webp$/', $photo),
            404
        );

        $path = 'rental-vehicle-photos/'
            . $item->id . '/' . $photo;

        abort_unless(
            in_array($path, $item->images ?? [], true),
            404
        );

        $disk = \Illuminate\Support\Facades\Storage::disk('local');

        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

}
