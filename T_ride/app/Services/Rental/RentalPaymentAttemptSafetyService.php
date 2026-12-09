<?php

declare(strict_types=1);

namespace App\Services\Rental;

/**
 * R6P-C1: Pure safety decisions.
 *
 * No Stripe API calls, no database reads or writes.
 * Not connected to production expiration.
 */
final class RentalPaymentAttemptSafetyService
{
    /**
     * Returns a conservative decision for expiration review.
     *
     * Each attempt contains:
     * - status
     * - stripe_payment_intent_id
     * - reconciled_at
     */
    public function inspect(array $attempts): string
    {
        if ($attempts === []) {
            return 'no_attempts';
        }

        foreach ($attempts as $attempt) {
            if (!is_array($attempt)) {
                return 'manual_review';
            }

            $status = $attempt['status'] ?? null;

            if (!is_string($status)) {
                return 'manual_review';
            }

            $status = trim($status);

            if (in_array($status, [
                'initiating',
                'processing',
                'succeeded',
                'manual_review',
            ], true)) {
                return 'expiration_blocked';
            }

            if (!in_array($status, [
                'failed',
                'cancelled',
            ], true)) {
                return 'manual_review';
            }

            $reconciledAt = $attempt['reconciled_at'] ?? null;

            if (!is_string($reconciledAt) ||
                trim($reconciledAt) === '') {
                return 'manual_review';
            }

            // A linked Stripe intent requires a separate
            // trusted verification before expiration.
            $intent = $attempt['stripe_payment_intent_id'] ?? null;

            if ($intent !== null && trim((string)$intent) !== '') {
                return 'stripe_reconciliation_required';
            }
        }

        return 'attempts_resolved_for_review';
    }
}
