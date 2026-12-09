<?php

namespace App\Services;

class MaskedAuthorizedRelayRenewalService
{
    public function __construct(
        private MaskedTransactionalRelayRegistry $registry,
        private MaskedRideCommunicationService $communication
    ) {}

    public function renew(
        int $rideId,
        int $riderId,
        int $driverId,
        string $relay,
        int $ttlSeconds = 3600
    ): bool {
        if (
            $rideId <= 0 ||
            $riderId <= 0 ||
            $driverId <= 0 ||
            $riderId === $driverId ||
            $ttlSeconds <= 0
        ) {
            return false;
        }

        $existing = $this->registry->findActiveByRide($rideId);

        if (!$existing) {
            return false;
        }

        if (
            (int) $existing['rider_user_id'] !== $riderId ||
            (int) $existing['driver_user_id'] !== $driverId ||
            (string) $existing['relay_number'] !== $relay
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

        return $this->registry->renew(
            $rideId,
            $riderId,
            $driverId,
            $relay,
            $ttlSeconds
        );
    }
}
