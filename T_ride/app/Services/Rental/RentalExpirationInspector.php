<?php

namespace App\Services\Rental;

use App\Models\RentableBooking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

final class RentalExpirationInspector
{
    public function __construct(
        private readonly RentalBookingLifecycle $lifecycle
    ) {}

    /**
     * Returns a decision only.
     * Does not change booking status or availability.
     */
    public function inspect(
        string $bookingStatus,
        ?string $paymentStatus,
        ?string $paymentIntentId,
        ?string $expiresAt,
        CarbonImmutable $now
    ): string {
        if ($expiresAt === null || trim($expiresAt) === '') {
            return 'manual_review';
        }

        try {
            $deadline = CarbonImmutable::parse(
                $expiresAt,
                config('app.timezone', 'UTC')
            );
        } catch (\Throwable $exception) {
            return 'manual_review';
        }

        if ($deadline->greaterThan($now)) {
            return 'not_expired';
        }

        if (
            $paymentIntentId !== null &&
            trim($paymentIntentId) !== ''
        ) {
            return 'stripe_reconciliation_required';
        }

        if ($this->lifecycle->mayExpire(
            $bookingStatus,
            $paymentStatus,
            $paymentIntentId,
            true
        )) {
            return 'eligible_for_review';
        }

        return 'not_eligible';
    }

    /**
     * Read-only snapshot. No automatic expiration.
     * Limit the number of rows inspected.
     */
    public function snapshot(int $limit = 100): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new LogicException(
                'Inspection limit must be between 1 and 500.'
            );
        }

        $now = CarbonImmutable::now(
            config('app.timezone', 'UTC')
        );

        $bookings = RentableBooking::query()
            ->where('status', 'pending_payment')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $results = [];

        foreach ($bookings as $booking) {
            $results[] = [
                'booking_id' => $booking->id,
                'decision' => $this->inspect(
                    (string) $booking->status,
                    $booking->payment_status,
                    $booking->stripe_payment_intent_id,
                    $booking->expires_at === null
                        ? null
                        : (string) $booking->expires_at,
                    $now
                ),
            ];
        }

        return $results;
    }
}
