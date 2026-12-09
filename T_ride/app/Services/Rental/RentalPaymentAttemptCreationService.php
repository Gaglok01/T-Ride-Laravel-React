<?php

declare(strict_types=1);

namespace App\Services\Rental;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

final class RentalPaymentAttemptCreationService
{
    // Production must remain disabled.
    private const ATTEMPT_CREATION_ENABLED = false;

    /**
     * Prepare one local attempt before any future Stripe call.
     *
     * This method does not contact Stripe.
     * It must not be enabled until payment/expiration
     * coordination and reconciliation are implemented.
     */
    public function create(
        int $bookingId,
        int $amountCents,
        string $currency = 'USD'
    ): array {
        if (!self::ATTEMPT_CREATION_ENABLED) {
            throw new LogicException(
                'Rental payment attempt creation is disabled.'
            );
        }

        if ($bookingId < 1 || $amountCents < 1) {
            throw new LogicException(
                'Invalid booking or payment amount.'
            );
        }

        if ($currency !== 'USD') {
            throw new LogicException(
                'Unsupported rental currency.'
            );
        }

        return DB::transaction(function () use (
            $bookingId,
            $amountCents,
            $currency
        ): array {
            // Read item ID without locking.
            // The booking is revalidated after acquiring locks.
            $itemId = DB::table('rentable_bookings')
                ->where('id', $bookingId)
                ->value('rentable_item_id');

            if ($itemId === null) {
                throw new RuntimeException(
                    'Rental booking not found.'
                );
            }

            // Global lock order:
            // vehicle -> booking -> payment attempts.
            $item = DB::table('rentable_items')
                ->where('id', $itemId)
                ->lockForUpdate()
                ->first();

            if ($item === null) {
                throw new RuntimeException(
                    'Rental vehicle not found.'
                );
            }

            $booking = DB::table('rentable_bookings')
                ->where('id', $bookingId)
                ->lockForUpdate()
                ->first();

            if ($booking === null ||
                (int) $booking->rentable_item_id !== (int) $itemId) {
                throw new RuntimeException(
                    'Rental booking changed during locking.'
                );
            }

            if ($booking === null) {
                throw new RuntimeException(
                    'Rental booking not found.'
                );
            }

            if (
                $booking->status !== 'pending_payment' ||
                !in_array(
                    $booking->payment_status,
                    ['unpaid', 'pending'],
                    true
                )
            ) {
                throw new LogicException(
                    'Booking is not eligible for payment.'
                );
            }

            if (
                $booking->stripe_payment_intent_id !== null
            ) {
                throw new LogicException(
                    'Booking already has a Stripe intent.'
                );
            }

            // An expired or missing deadline is unsafe.
            if (
                $booking->expires_at === null ||
                strtotime((string) $booking->expires_at) === false ||
                strtotime((string) $booking->expires_at)
                    <= time()
            ) {
                throw new LogicException(
                    'Booking payment deadline is invalid.'
                );
            }

            // Validate against the server-side booking total.
            // The amount is never accepted solely on caller trust.
            if (
                $booking->total_price === null ||
                !is_numeric($booking->total_price)
            ) {
                throw new LogicException(
                    'Booking total is unavailable.'
                );
            }

            $storedAmount = (string) $booking->total_price;

            if (!preg_match(
                '/^\d{1,12}(?:\.\d{1,2})?$/',
                $storedAmount
            )) {
                throw new LogicException(
                    'Booking total has invalid precision.'
                );
            }

            [$whole, $fraction] = array_pad(
                explode('.', $storedAmount, 2),
                2,
                '0'
            );

            $fraction = str_pad($fraction, 2, '0');

            $expectedCents = ((int) $whole * 100)
                + (int) $fraction;

            if ($expectedCents !== $amountCents) {
                throw new LogicException(
                    'Payment amount does not match booking.'
                );
            }

            if (strtoupper((string) $booking->currency)
                !== $currency) {
                throw new LogicException(
                    'Payment currency mismatch.'
                );
            }

            // Fail closed: retries require explicit reconciliation.
            $existing = DB::table('rental_payment_attempts')
                ->where('rentable_booking_id', $bookingId)
                ->lockForUpdate()
                ->exists();

            if ($existing) {
                throw new LogicException(
                    'Booking already has a payment attempt.'
                );
            }

            $key = 'rental-booking-'.$bookingId.'-'
                .Str::uuid()->toString();

            $id = DB::table('rental_payment_attempts')
                ->insertGetId([
                    'rentable_booking_id' => $bookingId,
                    'idempotency_key' => $key,
                    'stripe_payment_intent_id' => null,
                    'status' => 'initiating',
                    'amount_cents' => $amountCents,
                    'currency' => $currency,
                    'initiated_at' => now('UTC'),
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);

            return [
                'attempt_id' => $id,
                'booking_id' => $bookingId,
                'idempotency_key' => $key,
                'status' => 'initiating',
            ];
        }, 3);
    }
}
