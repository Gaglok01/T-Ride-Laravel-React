<?php

namespace App\Services\Rental;

use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

final class RentalAtomicConfirmationService
{
    // DO NOT ENABLE before concurrency, availability,
    // Stripe reconciliation and late-payment testing.
    private const CONFIRMATION_ENABLED = false;

    public function __construct(
        private readonly RentalStripeIntentVerifier $verifier,
        private readonly RentalPaymentDecisionService $decisions
    ) {}

    /**
     * Foundation only. No database mutations are enabled.
     *
     * $trustedIntent must originate from a verified Stripe
     * webhook or an authenticated Stripe API retrieval.
     */
    public function confirm(
        int $bookingId,
        array $trustedIntent
    ): string {
        if (!self::CONFIRMATION_ENABLED) {
            throw new LogicException(
                'Rental atomic confirmation is disabled.'
            );
        }

        if ($bookingId < 1) {
            throw new RuntimeException(
                'Invalid rental booking ID.'
            );
        }

        // First read the vehicle identifier. This is not
        // a confirmation decision; it selects lock order.
        $itemId = DB::table('rentable_bookings')
            ->where('id', $bookingId)
            ->value('rentable_item_id');

        if (!$itemId) {
            return 'booking_not_found';
        }

        return DB::transaction(function () use (
            $bookingId,
            $itemId,
            $trustedIntent
        ) {
            // Vehicle first: same lock order as the
            // rental availability and calendar services.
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

            if (
                (int) $booking->rentable_item_id !==
                (int) $item->id
            ) {
                return 'manual_review_vehicle_changed';
            }

            if (
                $booking->stripe_payment_intent_id === null ||
                trim((string) $booking->stripe_payment_intent_id) === ''
            ) {
                return 'manual_review_missing_intent';
            }

            if (
                $booking->base_amount === null ||
                $booking->currency === null
            ) {
                return 'manual_review_missing_amount';
            }

            // Convert exact decimal currency values to cents
            // without floating-point multiplication.
            $amount = (string) $booking->total_price;

            if (
                !preg_match(
                    '/^(0|[1-9][0-9]*)\.[0-9]{2}$/',
                    $amount
                )
            ) {
                return 'manual_review_invalid_amount';
            }

            [$whole, $fraction] = explode('.', $amount);

            if (
                strlen($whole) > 10 ||
                (int) $whole > 20000000
            ) {
                return 'manual_review_amount_range';
            }

            $cents = ((int) $whole * 100) +
                (int) $fraction;

            if ($cents < 1) {
                return 'manual_review_invalid_amount';
            }

            if (!$this->verifier->matchesSucceededPayment(
                $trustedIntent,
                $bookingId,
                (string) $booking->stripe_payment_intent_id,
                $cents,
                (string) $booking->currency
            )) {
                return 'payment_verification_failed';
            }

            // Deliberately no UPDATE here.
            // We still need a fully tested atomic state
            // transition, event ledger integration and
            // availability revalidation.
            return 'verified_but_confirmation_disabled';
        }, 3);
    }
}
