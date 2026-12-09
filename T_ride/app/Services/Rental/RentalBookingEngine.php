<?php

namespace App\Services\Rental;

use App\Models\RentableItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class RentalBookingEngine
{
    public function __construct(
        private readonly RentalPricingService $pricing,
        private readonly RentalAvailabilityService $availability
    ) {}

    /**
     * Read-only quote for an approved, available car.
     *
     * Does not reserve dates or create a payment.
     * The quote must be recalculated under a lock
     * when the actual booking is eventually created.
     */
    public function quote(
        int $itemId,
        string $startDate,
        string $endDate
    ): array {
        if ($itemId < 1) {
            throw ValidationException::withMessages([
                'vehicle' => 'Invalid rental vehicle.',
            ]);
        }

        $today = CarbonImmutable::today(
            config('app.timezone', 'UTC')
        )->format('Y-m-d');

        if ($startDate < $today) {
            throw ValidationException::withMessages([
                'start_date' => 'Rental cannot start in the past.',
            ]);
        }

        return DB::transaction(function () use (
            $itemId,
            $startDate,
            $endDate
        ) {
            $item = $this->availability
                ->assertAvailableForBooking(
                    $itemId,
                    $startDate,
                    $endDate
                );

            if ($item->price_unit !== 'day') {
                throw ValidationException::withMessages([
                    'price_unit' =>
                        'Only daily rentals are supported.',
                ]);
            }

            $result = $this->pricing->quote(
                (string) $item->price,
                $startDate,
                $endDate
            );

            return [
                'rentable_item_id' => $item->id,
                'quote' => $result,
                'reservation_created' => false,
                'payment_created' => false,
            ];
        }, 3);
    }

    /**
     * Intentionally disabled until the calendar,
     * payment, expiration and webhook workflows
     * have been implemented and tested.
     */
    public function createBooking(): never
    {
        throw new LogicException(
            'Rental booking creation is not enabled.'
        );
    }
}
