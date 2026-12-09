<?php

declare(strict_types=1);

namespace App\Services\Rental;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

final class RentalAtomicExpirationService
{
    // T_RIDE_RENTAL_R6O_E_DISABLED
    // Do not enable before isolated end-to-end tests,
    // payment reconciliation and concurrency validation.

    private const EXPIRATION_ENABLED = false;

    public function __construct(
        private readonly RentalExpirationInspector $inspector
    ) {}

    public function inspect(
        string $bookingStatus,
        ?string $paymentStatus,
        ?string $paymentIntentId,
        ?string $expiresAt,
        CarbonImmutable $now
    ): string {
        return $this->inspector->inspect(
            $bookingStatus,
            $paymentStatus,
            $paymentIntentId,
            $expiresAt,
            $now
        );
    }

    public function expire(int $bookingId): string
    {
        // The guard MUST remain before database access.
        if (!self::EXPIRATION_ENABLED) {
            throw new LogicException(
                'Rental atomic expiration is disabled.'
            );
        }

        if ($bookingId < 1) {
            throw new LogicException(
                'Invalid rental booking ID.'
            );
        }

        // Preliminary read selects the lock order.
        // This read is not an expiration decision.
        $itemId = DB::table('rentable_bookings')
            ->where('id', $bookingId)
            ->value('rentable_item_id');

        if (!$itemId) {
            return 'booking_not_found';
        }

        return DB::transaction(function () use (
            $bookingId,
            $itemId
        ): string {
            // Always lock the vehicle first.
            $item = DB::table('rentable_items')
                ->where('id', $itemId)
                ->lockForUpdate()
                ->first();

            if (!$item) {
                return 'vehicle_not_found';
            }

            $booking = DB::table('rentable_bookings')
                ->where('id', $bookingId)
                ->lockForUpdate()
                ->first();

            if (!$booking) {
                return 'booking_not_found';
            }

            if ((int) $booking->rentable_item_id !==
                (int) $item->id) {
                return 'manual_review_vehicle_changed';
            }

            if ($booking->status === 'expired') {
                return 'already_expired';
            }

            // Fail closed while any payment attempt exists.
            // Attempt status alone cannot prove Stripe safety.
            // This check runs after the vehicle and booking locks.
            $hasPaymentAttempt = DB::table('rental_payment_attempts')
                ->where('rentable_booking_id', $bookingId)
                ->exists();

            if ($hasPaymentAttempt) {
                return 'manual_review_payment_attempt_exists';
            }

            $now = CarbonImmutable::now('UTC');

            $decision = $this->inspect(
                (string) $booking->status,
                $booking->payment_status,
                $booking->stripe_payment_intent_id,
                $booking->expires_at === null
                    ? null
                    : (string) $booking->expires_at,
                $now
            );

            if ($decision !== 'eligible_for_review') {
                return $decision;
            }

            // Fail closed: only recognized unpaid states
            // and no linked Stripe intent may transition.
            $updated = DB::table('rentable_bookings')
                ->where('id', $bookingId)
                ->where('rentable_item_id', $item->id)
                ->where('status', 'pending_payment')
                ->where(function ($query) {
                    $query->whereNull('payment_status')
                        ->orWhereIn('payment_status', [
                            'pending',
                            'unpaid',
                        ]);
                })
                ->whereNull('stripe_payment_intent_id')
                ->whereNotNull('expires_at')
                ->where(
                    'expires_at',
                    '<=',
                    $now->format('Y-m-d H:i:s')
                )
                ->update([
                    'status' => 'expired',
                    'updated_at' => $now->format(
                        'Y-m-d H:i:s'
                    ),
                ]);

            if ($updated !== 1) {
                return 'manual_review_state_changed';
            }

            return 'expired';
        }, 3);
    }
}
