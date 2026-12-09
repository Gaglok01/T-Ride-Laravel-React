<?php

namespace App\Services\Rental;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class RentalStripeEventLedger
{
    /**
     * Call ONLY after verifying the Stripe webhook signature
     * or retrieving the event from Stripe's authenticated API.
     *
     * The payload must be the original trusted event body.
     *
     * This method records receipt only. It does NOT mark an
     * event processed, confirm bookings, or transfer funds.
     *
     * Return values:
     * recorded, duplicate, conflict
     */
    public function recordVerified(
        string $eventId,
        string $eventType,
        string $payload,
        ?string $paymentIntentId = null,
        ?int $bookingId = null
    ): string {
        $eventId = trim($eventId);
        $eventType = trim($eventType);

        if (
            $eventId === '' ||
            strlen($eventId) > 255 ||
            $eventType === '' ||
            strlen($eventType) > 120 ||
            $payload === ''
        ) {
            throw new InvalidArgumentException(
                'Invalid Stripe event data.'
            );
        }

        if (
            $paymentIntentId !== null &&
            (
                trim($paymentIntentId) === '' ||
                strlen($paymentIntentId) > 255
            )
        ) {
            throw new InvalidArgumentException(
                'Invalid PaymentIntent ID.'
            );
        }

        if ($bookingId !== null && $bookingId < 1) {
            throw new InvalidArgumentException(
                'Invalid rental booking ID.'
            );
        }

        $hash = hash('sha256', $payload);

        // UNIQUE(stripe_event_id) protects concurrent inserts.
        // insertOrIgnore avoids creating a second record.
        $inserted = DB::table('rental_stripe_events')
            ->insertOrIgnore([
                'stripe_event_id' => $eventId,
                'event_type' => $eventType,
                'stripe_payment_intent_id' =>
                    $paymentIntentId,
                'rental_booking_id' => $bookingId,
                'processing_status' => 'received',
                'payload_sha256' => $hash,
                'attempts' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        $existing = DB::table('rental_stripe_events')
            ->where('stripe_event_id', $eventId)
            ->first();

        if (!$existing) {
            throw new RuntimeException(
                'Stripe event could not be persisted.'
            );
        }

        if (
            !hash_equals(
                (string) $existing->payload_sha256,
                $hash
            ) ||
            $existing->event_type !== $eventType ||
            $existing->stripe_payment_intent_id !==
                $paymentIntentId ||
            (
                $existing->rental_booking_id === null
                    ? null
                    : (int) $existing->rental_booking_id
            ) !== $bookingId
        ) {
            return 'conflict';
        }

        return $inserted === 1
            ? 'recorded'
            : 'duplicate';
    }
}
