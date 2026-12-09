<?php

namespace App\Services\Ride;

use DateTimeInterface;
use InvalidArgumentException;

final class PickupWaitCalculator
{
    public function calculate(
        DateTimeInterface $arrivedAt,
        DateTimeInterface $now,
        ?DateTimeInterface $startedAt,
        array $rules
    ): array {
        $free = $rules['free_minutes'] ?? null;
        $limit = $rules['max_billable_minutes'] ?? null;
        $rate = $rules['rate_cents_per_minute'] ?? null;

        if (! is_int($free) || $free < 0 || $free > 60 ||
            ! is_int($limit) || $limit < 1 || $limit > 120 ||
            ! is_int($rate) || $rate < 0 || $rate > 9999) {
            throw new InvalidArgumentException('Invalid pickup wait rules.');
        }

        $end = $startedAt
            ? min($startedAt->getTimestamp(), $now->getTimestamp())
            : $now->getTimestamp();
        $elapsed = max(0, $end - $arrivedAt->getTimestamp());
        $freeSeconds = $free * 60;
        $capSeconds = $limit * 60;
        $billable = min($capSeconds, max(0, $elapsed - $freeSeconds));

        return [
            'elapsed_seconds' => $elapsed,
            'free_seconds_remaining' => max(0, $freeSeconds - $elapsed),
            'billable_seconds' => $billable,
            'fee_cents' => intdiv($billable * $rate, 60),
            'decision_required' => $startedAt === null && $billable === $capSeconds,
        ];
    }
}
