<?php

namespace App\Services\Rental;

final class RentalBookingLifecycle
{
    /**
     * Pure decision function.
     *
     * This does not update bookings, release inventory,
     * call Stripe, or create payments.
     *
     * A Stripe PaymentIntent must be reconciled with
     * Stripe before an automatic expiration is allowed.
     */
    public function mayExpire(
        string $bookingStatus,
        ?string $paymentStatus,
        ?string $stripePaymentIntentId,
        bool $deadlinePassed
    ): bool {
        if (!$deadlinePassed) {
            return false;
        }

        if ($bookingStatus !== 'pending_payment') {
            return false;
        }

        if (
            $stripePaymentIntentId !== null &&
            trim($stripePaymentIntentId) !== ''
        ) {
            return false;
        }

        return in_array(
            $paymentStatus,
            [null, 'pending', 'unpaid'],
            true
        );
    }

    /**
     * A booking can be confirmed only after a trusted
     * payment verification. This method is not itself
     * proof that a Stripe payment succeeded.
     */
    public function mayConfirm(
        string $bookingStatus,
        bool $verifiedPaymentSucceeded
    ): bool {
        return $bookingStatus === 'pending_payment'
            && $verifiedPaymentSucceeded;
    }
}
