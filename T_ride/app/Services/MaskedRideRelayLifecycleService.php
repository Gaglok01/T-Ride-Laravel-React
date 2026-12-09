<?php

namespace App\Services;

use App\Models\Ride;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MaskedRideRelayLifecycleService
{
    private const ACTIVE_STATUSES = [
        'assigned',
        'accepted',
        'arrived',
        'started',
        'in_progress',
    ];

    private const TERMINAL_STATUSES = [
        'completed',
        'cancelled',
    ];

    public function __construct(
        private MaskedTransactionalRelayRegistry $registry,
        private MaskedRideCommunicationService $communication
    ) {}

    /**
     * Synchronize a ride's masked relay reservation.
     *
     * The ride row is locked before authorization, so reassignment
     * cannot invalidate the checked participants during this
     * transaction when other writers respect the same row lock.
     */
    public function synchronize(int $rideId): bool
    {
        if (
            $rideId <= 0 ||
            !config('masked_relay.enabled', false)
        ) {
            return false;
        }

        return DB::transaction(function () use ($rideId) {
            $ride = Ride::query()
                ->whereKey($rideId)
                ->lockForUpdate()
                ->first();

            if (!$ride) {
                return false;
            }

            $status = strtolower((string) $ride->status);

            if (
                !in_array($status, self::TERMINAL_STATUSES, true)
                && DB::table('masked_relay_terminal_locks')
                    ->where('ride_id', $rideId)
                    ->exists()
            ) {
                return false;
            }

            if (in_array($status, self::TERMINAL_STATUSES, true)) {
                // PM24V-2C: permanent terminal tombstone.
                // Both operations share the outer transaction.
                $revoked = $this->registry->revoke($rideId);

                DB::table('masked_relay_terminal_locks')
                    ->insertOrIgnore([
                        'ride_id' => $rideId,
                        'terminal_status' => $status,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                return $revoked;
            }

            if ($status === 'searching') {
                // The previous driver must lose relay access
                // when the ride returns to the dispatch pool.
                $this->registry->revoke($rideId);

                return false;
            }

            if (!in_array($status, self::ACTIVE_STATUSES, true)) {
                return false;
            }

            $ride->load(['rider', 'driver.user']);

            $riderId = (int) $ride->rider_id;
            $driverId = (int) ($ride->driver?->user_id ?? 0);

            if (
                $riderId <= 0 ||
                $driverId <= 0 ||
                $riderId === $driverId
            ) {
                return false;
            }

            if (!$this->communication->validate(
                $rideId,
                $riderId,
                $driverId
            )) {
                return false;
            }

            $relay = (string) config('services.twilio.from', '');

            if (!preg_match('/^\+[1-9][0-9]{1,14}$/D', $relay)) {
                return false;
            }

            $ttl = (int) config(
                'masked_relay.reservation_ttl_seconds',
                3600
            );

            if ($ttl <= 0) {
                return false;
            }

            $existing = DB::table('masked_ride_relays')
                ->where('ride_id', $rideId)
                ->orderByDesc('generation')
                ->first();

            if (!$existing) {
                return $this->registry->reserve(
                    $rideId,
                    $riderId,
                    $driverId,
                    $relay,
                    $ttl
                );
            }

            if (
                $existing->status === 'revoked' &&
                $existing->revoked_at !== null &&
                (int) $existing->rider_user_id === $riderId &&
                (int) $existing->driver_user_id !== $driverId &&
                $status === 'assigned'
            ) {
                // A different assigned driver may receive a new
                // generation. The revoked generation is preserved.
                return $this->registry->reserve(
                    $rideId, $riderId, $driverId, $relay, $ttl
                );
            }

            if (
                $existing->status !== 'active' ||
                $existing->revoked_at !== null ||
                Carbon::parse($existing->expires_at)->lte(now())
            ) {
                // Fail closed: never renew expired or revoked history.
                return false;
            }

            if (
                (int) $existing->rider_user_id === $riderId &&
                (int) $existing->driver_user_id === $driverId &&
                (string) $existing->relay_number === $relay
            ) {
                return $this->registry->renew(
                    $rideId,
                    $riderId,
                    $driverId,
                    $relay,
                    $ttl
                );
            }

            return $this->registry->replaceParticipants(
                $rideId,
                $riderId,
                $driverId,
                $relay,
                $ttl
            );
        }, 3);
    }
}
