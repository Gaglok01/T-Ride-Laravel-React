<?php

namespace App\Services\Rental;

final class RentalStripeIntentVerifier
{
    /**
     * Pure validation of already trusted Stripe data.
     *
     * IMPORTANT:
     * The caller must first retrieve the PaymentIntent
     * from Stripe or validate a signed Stripe webhook.
     *
     * Never pass untrusted client-provided payment data.
     */
    public function matchesSucceededPayment(
        array $intent,
        int $bookingId,
        string $expectedIntentId,
        int $expectedAmountCents,
        string $expectedCurrency = 'usd'
    ): bool {
        if (
            $bookingId < 1 ||
            $expectedAmountCents < 1 ||
            $expectedIntentId === ''
        ) {
            return false;
        }

        $metadata = $intent['metadata'] ?? null;

        if (!is_array($metadata)) {
            return false;
        }

        return ($intent['id'] ?? null) === $expectedIntentId
            && ($intent['status'] ?? null) === 'succeeded'
            && ($intent['currency'] ?? null)
                === strtolower($expectedCurrency)
            && ($intent['amount_received'] ?? null)
                === $expectedAmountCents
            && ($intent['amount'] ?? null)
                === $expectedAmountCents
            && ($metadata['purpose'] ?? null)
                === 'rental_booking'
            && ($metadata['rental_booking_id'] ?? null)
                === (string) $bookingId;
    }
}
