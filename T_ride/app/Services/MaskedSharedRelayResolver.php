<?php

namespace App\Services;

class MaskedSharedRelayResolver
{
    private function validPhone(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^\+[1-9][0-9]{1,14}$/D', $value) === 1;
    }

    public function resolve(
        array $associations,
        string $from,
        string $to
    ): ?array {
        if (
            !$this->validPhone($from) ||
            !$this->validPhone($to) ||
            $from === $to
        ) {
            return null;
        }

        $matches = [];

        foreach ($associations as $association) {
            if (!is_array($association)) {
                return null;
            }

            if (($association['relay_number'] ?? null) !== $to) {
                continue;
            }

            // Only already-validated active associations
            // may be passed into this resolver.
            if (($association['authorized'] ?? false) !== true) {
                continue;
            }

            $rideId = $association['ride_id'] ?? null;
            $generation = $association['generation'] ?? null;
            if (array_key_exists('generation', $association) &&
                (!is_int($generation) || $generation <= 0)) {
                return null;
            }
            $rider = $association['rider_phone'] ?? null;
            $driver = $association['driver_phone'] ?? null;

            if (
                !is_int($rideId) ||
                $rideId <= 0 ||
                !$this->validPhone($rider) ||
                !$this->validPhone($driver) ||
                $rider === $driver ||
                $rider === $to ||
                $driver === $to
            ) {
                return null;
            }

            if ($from === $rider) {
                $recipient = $driver;
                $role = 'rider';
            } elseif ($from === $driver) {
                $recipient = $rider;
                $role = 'driver';
            } else {
                continue;
            }

            $matches[] = [
                'ride_id' => $rideId,
                'sender_role' => $role,
                'relay_number' => $to,
                'recipient_number' => $recipient,
                ...($generation !== null
                    ? ['generation' => $generation]
                    : []),
            ];

            // Never choose the first match when ambiguous.
            if (count($matches) > 1) {
                return null;
            }
        }

        return count($matches) === 1
            ? $matches[0]
            : null;
    }
}
