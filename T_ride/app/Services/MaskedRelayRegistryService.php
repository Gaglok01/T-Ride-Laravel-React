<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class MaskedRelayRegistryService
{
    // T-RIDE V2-PM13B
    private const TTL_SECONDS = 3600;

    private function relayKey(string $relayNumber): string
    {
        return 'tride:masked-relay:number:' .
            hash('sha256', $relayNumber);
    }

    private function rideKey(int $rideId): string
    {
        return 'tride:masked-relay:ride:' . $rideId;
    }

    public function reserve(
        int $rideId,
        int $riderUserId,
        int $driverUserId,
        string $relayNumber
    ): bool {
        if (
            $rideId <= 0 ||
            $riderUserId <= 0 ||
            $driverUserId <= 0 ||
            $riderUserId === $driverUserId ||
            !preg_match('/^\+[1-9][0-9]{1,14}$/D', $relayNumber)
        ) {
            return false;
        }

        // Global lock serializes registry mutations on this cache store.
        return Cache::lock(
            'tride:masked-relay:registry-lock',
            10
        )->block(3, function () use (
            $rideId,
            $riderUserId,
            $driverUserId,
            $relayNumber
        ) {
            $numberKey = $this->relayKey($relayNumber);
            $rideKey = $this->rideKey($rideId);

            // Refuse duplicate reservations.
            if (
                Cache::has($numberKey) ||
                Cache::has($rideKey)
            ) {
                return false;
            }

            $data = [
                'ride_id' => $rideId,
                'rider_user_id' => $riderUserId,
                'driver_user_id' => $driverUserId,
                'relay_number' => $relayNumber,
                'created_at' => now()->toIso8601String(),
            ];

            if (!Cache::put($numberKey, $data, self::TTL_SECONDS)) {
                return false;
            }

            if (!Cache::put($rideKey, $data, self::TTL_SECONDS)) {
                Cache::forget($numberKey);
                return false;
            }

            return true;
        });
    }

    public function findByRide(int $rideId): ?array
    {
        if ($rideId <= 0) {
            return null;
        }

        $data = Cache::get($this->rideKey($rideId));

        return is_array($data) ? $data : null;
    }

    public function findByRelay(string $relayNumber): ?array
    {
        if (!preg_match('/^\+[1-9][0-9]{1,14}$/D', $relayNumber)) {
            return null;
        }

        $data = Cache::get($this->relayKey($relayNumber));

        return is_array($data) ? $data : null;
    }

    public function release(int $rideId): bool
    {
        if ($rideId <= 0) {
            return false;
        }

        return Cache::lock(
            'tride:masked-relay:registry-lock',
            10
        )->block(3, function () use ($rideId) {
            $rideKey = $this->rideKey($rideId);
            $data = Cache::get($rideKey);

            if (!is_array($data)) {
                return false;
            }

            $numberKey = $this->relayKey(
                $data['relay_number']
            );

            $current = Cache::get($numberKey);

            if (
                is_array($current) &&
                (int) ($current['ride_id'] ?? 0) === $rideId
            ) {
                Cache::forget($numberKey);
            }

            Cache::forget($rideKey);

            return true;
        });
    }
}
