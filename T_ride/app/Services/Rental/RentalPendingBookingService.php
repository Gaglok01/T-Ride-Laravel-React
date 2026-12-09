<?php

namespace App\Services\Rental;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class RentalPendingBookingService
{
    // Keep disabled until expiration, payment
    // reconciliation and concurrency tests pass.
    private const CREATION_ENABLED = false;

    private const HOLD_MINUTES = 15;

    public function __construct(
        private readonly RentalPricingService $pricing,
        private readonly RentalAvailabilityService $availability
    ) {}

    public function create(
        int $userId,
        int $itemId,
        string $userName,
        string $userPhone,
        string $startDate,
        string $endDate
    ): int {
        // Critical: check before any database write.
        if (!self::CREATION_ENABLED) {
            throw new LogicException(
                'Rental pending booking creation is disabled.'
            );
        }

        if ($userId < 1 || $itemId < 1) {
            throw ValidationException::withMessages([
                'booking' => 'Invalid customer or vehicle.',
            ]);
        }

        $userName = trim($userName);
        $userPhone = trim($userPhone);

        if (
            $userName === '' ||
            mb_strlen($userName) > 255 ||
            $userPhone === '' ||
            mb_strlen($userPhone) > 255
        ) {
            throw ValidationException::withMessages([
                'customer' => 'Invalid customer information.',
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
            $userId,
            $itemId,
            $userName,
            $userPhone,
            $startDate,
            $endDate
        ) {
            // Locks the vehicle row and checks conflicts.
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

            // Never accept a price from the customer.
            $quote = $this->pricing->quote(
                (string) $item->price,
                $startDate,
                $endDate
            );

            $now = CarbonImmutable::now(
                config('app.timezone', 'UTC')
            );

            return DB::table('rentable_bookings')
                ->insertGetId([
                    'user_id' => $userId,
                    'rentable_item_id' => $item->id,
                    'user_name' => $userName,
                    'user_phone' => $userPhone,
                    'booking_details' => json_encode([
                        'source' => 'rental_pending_engine',
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ], JSON_THROW_ON_ERROR),
                    'status' => 'pending_payment',
                    'payment_status' => 'unpaid',
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'daily_rate' => $quote['daily_rate'],
                    'rental_days' => $quote['rental_days'],
                    'base_amount' => $quote['base_amount'],
                    'commission_amount' =>
                        $quote['commission_amount'],
                    'owner_amount' => $quote['owner_amount'],
                    'total_price' => $quote['base_amount'],
                    'currency' => $quote['currency'],
                    'stripe_payment_intent_id' => null,
                    'expires_at' => $now
                        ->addMinutes(self::HOLD_MINUTES)
                        ->format('Y-m-d H:i:s'),
                    'created_at' => $now
                        ->format('Y-m-d H:i:s'),
                    'updated_at' => $now
                        ->format('Y-m-d H:i:s'),
                ]);
        }, 3);
    }
}
