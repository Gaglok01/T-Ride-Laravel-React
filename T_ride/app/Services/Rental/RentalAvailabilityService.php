<?php

namespace App\Services\Rental;

use App\Models\RentableItem;
use App\Models\RentableBooking;
use App\Models\RentalCalendarBlock;
use App\Models\RentalOwnerProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class RentalAvailabilityService
{
    public function overlaps(
        string $existingStart,
        string $existingEnd,
        string $requestedStart,
        string $requestedEnd
    ): bool {
        return $existingStart < $requestedEnd
            && $existingEnd > $requestedStart;
    }

    /**
     * Call inside DB::transaction().
     * Keep the vehicle lock until the booking insert commits.
     * Rental periods use [start, end).
     * Owner calendar blocks have inclusive end dates.
     */
    public function assertAvailableForBooking(
        int $itemId,
        string $startDate,
        string $endDate
    ): RentableItem {
        if (
            !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $startDate) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $endDate) ||
            !checkdate(
                (int) substr($startDate, 5, 2),
                (int) substr($startDate, 8, 2),
                (int) substr($startDate, 0, 4)
            ) ||
            !checkdate(
                (int) substr($endDate, 5, 2),
                (int) substr($endDate, 8, 2),
                (int) substr($endDate, 0, 4)
            ) ||
            $startDate >= $endDate
        ) {
            throw new InvalidArgumentException(
                'Invalid rental period.'
            );
        }

        if (DB::transactionLevel() < 1) {
            throw new \LogicException(
                'Rental availability requires a database transaction.'
            );
        }

        $item = RentableItem::query()
            ->whereKey($itemId)
            ->lockForUpdate()
            ->firstOrFail();

        if (
            $item->category !== 'Car' ||
            $item->status !== 'available' ||
            $item->approval_status !== 'approved' ||
            !$item->owner_id
        ) {
            throw ValidationException::withMessages([
                'vehicle' => 'Vehicle is not available for rental.',
            ]);
        }

        $approvedOwner = RentalOwnerProfile::query()
            ->where('user_id', $item->owner_id)
            ->where('verification_status', 'approved')
            ->exists();

        if (!$approvedOwner) {
            throw ValidationException::withMessages([
                'owner' => 'Rental owner is not approved.',
            ]);
        }

        $calendarConflict = RentalCalendarBlock::query()
            ->where('rentable_item_id', $item->id)
            ->whereDate('start_date', '<', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->exists();

        if ($calendarConflict) {
            throw ValidationException::withMessages([
                'dates' => 'Vehicle is blocked for these dates.',
            ]);
        }

        // Unknown statuses and incomplete dates must fail closed.
        // Cancelled/rejected/expired bookings do not block dates.
        $activeBookings = RentableBooking::query()
            ->where('rentable_item_id', $item->id)
            ->where(function ($query) {
                $query->whereNull('status')
                    ->orWhereNotIn('status', [
                        'rejected', 'cancelled', 'canceled', 'expired'
                    ]);
            });

        $legacyBooking = (clone $activeBookings)
            ->where(function ($query) {
                $query->whereNull('start_date')
                    ->orWhereNull('end_date');
            })
            ->exists();

        if ($legacyBooking) {
            throw ValidationException::withMessages([
                'dates' => 'Vehicle booking history requires review.',
            ]);
        }

        // Booking intervals use [start_date, end_date).
        $bookingConflict = (clone $activeBookings)
            ->whereDate('start_date', '<', $endDate)
            ->whereDate('end_date', '>', $startDate)
            ->exists();

        if ($bookingConflict) {
            throw ValidationException::withMessages([
                'dates' => 'Vehicle is already reserved for these dates.',
            ]);
        }

        return $item;
    }
}
