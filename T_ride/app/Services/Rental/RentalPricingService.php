<?php

namespace App\Services\Rental;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class RentalPricingService
{
    private const COMMISSION_PERCENT = 15;

    public function quote(
        string $dailyRate,
        string $startDate,
        string $endDate
    ): array {
        if (!preg_match(
            '/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/D',
            $dailyRate
        )) {
            throw new InvalidArgumentException(
                'Invalid daily rental rate.'
            );
        }

        [$whole, $fraction] = array_pad(
            explode('.', $dailyRate, 2),
            2,
            ''
        );

        $dailyCents =
            ((int) $whole * 100) +
            (int) str_pad($fraction, 2, '0');

        if ($dailyCents <= 0) {
            throw new InvalidArgumentException(
                'Daily rental rate must be positive.'
            );
        }

        foreach ([$startDate, $endDate] as $date) {
            $parsed = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $date
            );

            if (
                !$parsed ||
                $parsed->format('Y-m-d') !== $date
            ) {
                throw new InvalidArgumentException(
                    'Invalid rental date.'
                );
            }
        }

        $start = CarbonImmutable::parse($startDate);
        $end = CarbonImmutable::parse($endDate);

        $days = (int) $start->diffInDays($end, false);

        if ($days < 1 || $days > 366) {
            throw new InvalidArgumentException(
                'Rental duration must be 1 to 366 days.'
            );
        }

        $baseCents = $dailyCents * $days;

        $commissionCents = intdiv(
            $baseCents * self::COMMISSION_PERCENT + 50,
            100
        );

        $ownerCents = $baseCents - $commissionCents;

        $money = static fn (int $cents): string =>
            number_format($cents / 100, 2, '.', '');

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'daily_rate' => $money($dailyCents),
            'rental_days' => $days,
            'base_amount' => $money($baseCents),
            'commission_percent' => self::COMMISSION_PERCENT,
            'commission_amount' => $money($commissionCents),
            'owner_amount' => $money($ownerCents),
            'currency' => 'USD',
        ];
    }
}
