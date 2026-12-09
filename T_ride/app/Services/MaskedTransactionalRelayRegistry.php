<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MaskedTransactionalRelayRegistry
{
    private function valid(
        int $rideId,
        int $riderId,
        int $driverId,
        string $relay,
        int $ttl
    ): bool {
        return $rideId > 0
            && $riderId > 0
            && $driverId > 0
            && $riderId !== $driverId
            && $ttl > 0
            && preg_match('/^\+[1-9][0-9]{1,14}$/D', $relay) === 1;
    }

    private function rideLocked(int $rideId): bool
    {
        return DB::table('rides')
            ->where('id', $rideId)
            ->lockForUpdate()
            ->first() !== null;
    }

    /**
     * Reject terminal rides while holding the ride row lock.
     * Revocation retains the original rideLocked method.
     */
    private function rideActiveLocked(int $rideId): bool
    {
        $ride = DB::table('rides')
            ->where('id', $rideId)
            ->lockForUpdate()
            ->first();

        if (!$ride) {
            return false;
        }

        return !in_array(
            strtolower((string) $ride->status),
            ['completed', 'cancelled'],
            true
        );
    }

    private function locked(): bool
    {
        return DB::table('masked_relay_locks')
            ->where('id', 1)
            ->lockForUpdate()
            ->first() !== null;
    }

    private function collision(
        int $rideId,
        int $riderId,
        int $driverId,
        string $relay
    ): bool {
        return DB::table('masked_ride_relays')
            ->where('ride_id', '!=', $rideId)
            ->where('relay_number', $relay)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->where(function ($query) use ($riderId, $driverId) {
                $query->whereIn('rider_user_id', [$riderId, $driverId])
                    ->orWhereIn('driver_user_id', [$riderId, $driverId]);
            })
            ->exists();
    }

    public function reserve(
        int $rideId,
        int $riderId,
        int $driverId,
        string $relay,
        int $ttlSeconds = 3600
    ): bool {
        if (!$this->valid($rideId, $riderId, $driverId, $relay, $ttlSeconds)) {
            return false;
        }

        return DB::transaction(function () use (
            $rideId, $riderId, $driverId, $relay, $ttlSeconds
        ) {
            if (!$this->rideActiveLocked($rideId)) {
                return false;
            }

            if (!$this->locked()) {
                return false;
            }

            if (DB::table('masked_relay_terminal_locks')
                ->where('ride_id', $rideId)
                ->exists()) {
                return false;
            }

            $latest = DB::table('masked_ride_relays')
                ->where('ride_id', $rideId)
                ->orderByDesc('generation')
                ->first();

            if ($latest) {
                // Never resurrect an active or expired reservation.
                // A new generation requires a revoked prior generation
                // and a different driver.
                if (
                    $latest->status !== 'revoked' ||
                    $latest->revoked_at === null ||
                    (int) $latest->rider_user_id !== $riderId ||
                    (int) $latest->driver_user_id === $driverId
                ) {
                    return false;
                }

                $generation = (int) $latest->generation + 1;
            } else {
                $generation = 1;
            }

            if (
                DB::table('masked_ride_relays')
                    ->where('active_ride_id', $rideId)
                    ->exists()
                || $this->collision($rideId, $riderId, $driverId, $relay)
            ) {
                return false;
            }

            DB::table('masked_ride_relays')->insert([
                'ride_id' => $rideId,
                'generation' => $generation,
                'active_ride_id' => $rideId,
                'rider_user_id' => $riderId,
                'driver_user_id' => $driverId,
                'relay_number' => $relay,
                'status' => 'active',
                'version' => 1,
                'expires_at' => now()->addSeconds($ttlSeconds),
                'revoked_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        }, 3);
    }

    public function renew(
        int $rideId,
        int $riderId,
        int $driverId,
        string $relay,
        int $ttlSeconds = 3600
    ): bool {
        if (!$this->valid($rideId, $riderId, $driverId, $relay, $ttlSeconds)) {
            return false;
        }

        return DB::transaction(function () use (
            $rideId, $riderId, $driverId, $relay, $ttlSeconds
        ) {
            if (!$this->rideActiveLocked($rideId)) {
                return false;
            }

            if (!$this->locked()) {
                return false;
            }

            if (DB::table('masked_relay_terminal_locks')
                ->where('ride_id', $rideId)
                ->exists()) {
                return false;
            }

            $row = DB::table('masked_ride_relays')
                ->where('active_ride_id', $rideId)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->first();

            if (
                !$row ||
                (int) $row->rider_user_id !== $riderId ||
                (int) $row->driver_user_id !== $driverId ||
                (string) $row->relay_number !== $relay ||
                $this->collision($rideId, $riderId, $driverId, $relay)
            ) {
                return false;
            }

            return DB::table('masked_ride_relays')
                ->where('id', $row->id)
                ->where('active_ride_id', $rideId)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->update([
                    'expires_at' => now()->addSeconds($ttlSeconds),
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]) === 1;
        }, 3);
    }

    public function findActiveByRide(int $rideId): ?array
    {
        if ($rideId <= 0) {
            return null;
        }

        $row = DB::table('masked_ride_relays')
            ->where('active_ride_id', $rideId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        return $row ? (array) $row : null;
    }

    public function findActiveByRelay(string $relay): array
    {
        if (!preg_match('/^\+[1-9][0-9]{1,14}$/D', $relay)) {
            return [];
        }

        return DB::table('masked_ride_relays')
            ->where('relay_number', $relay)
            ->whereNotNull('active_ride_id')
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public function replaceParticipants(
        int $rideId,
        int $riderId,
        int $driverId,
        string $relay,
        int $ttlSeconds = 3600
    ): bool {
        if (!$this->valid($rideId, $riderId, $driverId, $relay, $ttlSeconds)) {
            return false;
        }

        return DB::transaction(function () use (
            $rideId, $riderId, $driverId, $relay, $ttlSeconds
        ) {
            if (!$this->rideActiveLocked($rideId)) {
                return false;
            }

            if (!$this->locked()) {
                return false;
            }

            if (DB::table('masked_relay_terminal_locks')
                ->where('ride_id', $rideId)
                ->exists()) {
                return false;
            }

            $row = DB::table('masked_ride_relays')
                ->where('active_ride_id', $rideId)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->first();

            if (
                !$row ||
                $this->collision($rideId, $riderId, $driverId, $relay)
            ) {
                return false;
            }

            return DB::table('masked_ride_relays')
                ->where('id', $row->id)
                ->where('active_ride_id', $rideId)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->update([
                    'rider_user_id' => $riderId,
                    'driver_user_id' => $driverId,
                    'relay_number' => $relay,
                    'expires_at' => now()->addSeconds($ttlSeconds),
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]) === 1;
        }, 3);
    }

    public function revoke(int $rideId): bool
    {
        if ($rideId <= 0) {
            return false;
        }

        return DB::transaction(function () use ($rideId) {
            if (!$this->rideLocked($rideId)) {
                return false;
            }

            if (!$this->locked()) {
                return false;
            }

            $row = DB::table('masked_ride_relays')
                ->where('active_ride_id', $rideId)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->first();

            if (!$row) {
                return false;
            }

            return DB::table('masked_ride_relays')
                ->where('id', $row->id)
                ->where('active_ride_id', $rideId)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->update([
                    'status' => 'revoked',
                    'active_ride_id' => null,
                    'revoked_at' => now(),
                    'updated_at' => now(),
                ]) === 1;
        }, 3);
    }
}
