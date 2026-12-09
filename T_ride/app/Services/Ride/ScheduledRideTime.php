<?php

namespace App\Services\Ride;

use Carbon\CarbonImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class ScheduledRideTime
{
    public static function parse(
        string $value,
        string $timezone
    ): array {
        if (
            $timezone === '' ||
            !in_array($timezone, DateTimeZone::listIdentifiers(), true)
        ) {
            throw new InvalidArgumentException(
                'A valid IANA scheduled_timezone is required.'
            );
        }

        // Require an explicit numeric offset to avoid DST ambiguity.
        if (!preg_match(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})$/',
            $value
        )) {
            throw new InvalidArgumentException(
                'scheduled_at must be ISO 8601 with an explicit UTC offset.'
            );
        }

        try {
            $instant = CarbonImmutable::parse($value);
            $local = $instant->setTimezone($timezone);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException(
                'Invalid scheduled_at timestamp.'
            );
        }

        // Reject normalized impossible calendar dates.
        $canonical = $instant->format('Y-m-d\TH:i:sP');
        $input = $value;

        if (!preg_match('/:\d{2}(Z|[+-]\d{2}:\d{2})$/', $input)) {
            $input = preg_replace(
                '/(Z|[+-]\d{2}:\d{2})$/',
                ':00$1',
                $input
            );
        }

        if (str_ends_with($input, 'Z')) {
            $input = substr($input, 0, -1) . '+00:00';
        }

        if ($canonical !== $input) {
            throw new InvalidArgumentException(
                'Invalid or normalized scheduled_at timestamp.'
            );
        }

        // Verify the supplied offset is valid for the IANA
        // timezone at this exact instant.
        if ($instant->format('P') !== $local->format('P')) {
            throw new InvalidArgumentException(
                'scheduled_at offset does not match scheduled_timezone.'
            );
        }

        $now = CarbonImmutable::now('UTC');
        $utc = $instant->setTimezone('UTC');

        $min = (int) config(
            'scheduled_rides.minimum_advance_minutes', 30
        );
        $max = (int) config(
            'scheduled_rides.maximum_advance_days', 30
        );
        $lead = (int) config(
            'scheduled_rides.dispatch_lead_minutes', 15
        );

        if ($utc->lessThan($now->addMinutes($min))) {
            throw new InvalidArgumentException(
                'Scheduled pickup is too soon.'
            );
        }

        if ($utc->greaterThan($now->addDays($max))) {
            throw new InvalidArgumentException(
                'Scheduled pickup is too far in the future.'
            );
        }

        return [
            'scheduled_at' => $utc->format('Y-m-d H:i:s'),
            'scheduled_timezone' => $timezone,
            'scheduled_dispatch_at' => $utc
                ->subMinutes($lead)
                ->format('Y-m-d H:i:s'),
        ];
    }
}
