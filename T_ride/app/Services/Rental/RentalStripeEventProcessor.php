<?php

namespace App\Services\Rental;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class RentalStripeEventProcessor
{
    /**
     * Atomically claim an already authenticated and
     * previously recorded Stripe event.
     *
     * No Stripe calls, booking updates or payouts.
     *
     * An interrupted "processing" event is deliberately
     * NOT reclaimed automatically. Reconciliation must
     * inspect its external payment and local state first.
     */
    public function claim(string $eventId): string
    {
        if (
            trim($eventId) === '' ||
            strlen($eventId) > 255
        ) {
            throw new InvalidArgumentException(
                'Invalid Stripe event ID.'
            );
        }

        return DB::transaction(function () use ($eventId) {
            $row = DB::table('rental_stripe_events')
                ->where('stripe_event_id', $eventId)
                ->lockForUpdate()
                ->first();

            if (!$row) {
                return 'not_found';
            }

            if ($row->processing_status === 'processed') {
                return 'already_processed';
            }

            if ($row->processing_status === 'processing') {
                return 'already_processing';
            }

            if (!in_array(
                $row->processing_status,
                ['received', 'failed'],
                true
            )) {
                return 'manual_review';
            }

            $updated = DB::table('rental_stripe_events')
                ->where('id', $row->id)
                ->where(
                    'processing_status',
                    $row->processing_status
                )
                ->update([
                    'processing_status' => 'processing',
                    'attempts' => DB::raw('attempts + 1'),
                    'last_attempt_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw new RuntimeException(
                    'Atomic event claim failed.'
                );
            }

            return 'claimed';
        }, 3);
    }
}
