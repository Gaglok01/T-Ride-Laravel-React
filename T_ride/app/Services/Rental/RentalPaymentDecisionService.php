<?php

namespace App\Services\Rental;

final class RentalPaymentDecisionService
{
    /**
     * Pure decision only.
     *
     * The caller must supply paymentVerified=true only
     * after trusted Stripe verification, including
     * the booking ID, PaymentIntent ID, amount and currency.
     *
     * No database updates, Stripe calls or transfers.
     */
    public function decide(
        string $bookingStatus,
        ?string $paymentStatus,
        bool $paymentVerified,
        bool $deadlinePassed
    ): string {
        if (!$paymentVerified) {
            return 'reject_unverified';
        }

        // Repeated success notification for an already
        // confirmed and recorded payment.
        if (
            $bookingStatus === 'confirmed' &&
            $paymentStatus === 'succeeded'
        ) {
            return 'already_confirmed';
        }

        // A successful payment arriving after a booking
        // was cancelled, rejected or expired must not
        // silently recreate the reservation.
        if (in_array($bookingStatus, [
            'expired',
            'cancelled',
            'canceled',
            'rejected',
        ], true)) {
            return 'manual_review_late_payment';
        }

        if ($bookingStatus !== 'pending_payment') {
            return 'manual_review_unknown_status';
        }

        if ($paymentStatus === 'succeeded') {
            return 'manual_review_inconsistent_state';
        }

        if (!in_array($paymentStatus, [
            'unpaid',
            'pending',
        ], true)) {
            return 'manual_review_payment_state';
        }

        if ($deadlinePassed) {
            return 'manual_review_deadline';
        }

        // This is permission to proceed to an atomic
        // revalidation, NOT permission to update directly.
        return 'eligible_for_atomic_confirmation';
    }
}
