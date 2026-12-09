<?php

namespace App\Services;

class MaskedRelayAuthorizationService
{
    // T-RIDE V2-PM14A

    public function __construct(
        private MaskedRelayRegistryService $registry,
        private MaskedRideCommunicationService $communication
    ) {}

    public function authorizeByRide(int $rideId): ?array
    {
        if ($rideId <= 0) {
            return null;
        }

        $data = $this->registry->findByRide($rideId);

        if (!is_array($data)) {
            return null;
        }

        if (
            !isset(
                $data['ride_id'],
                $data['rider_user_id'],
                $data['driver_user_id'],
                $data['relay_number']
            )
        ) {
            return null;
        }

        if ((int) $data['ride_id'] !== $rideId) {
            return null;
        }

        $relay = $this->registry->findByRelay(
            $data['relay_number']
        );

        if (
            !is_array($relay) ||
            (int) ($relay['ride_id'] ?? 0) !== $rideId ||
            (int) ($relay['rider_user_id'] ?? 0) !==
                (int) $data['rider_user_id'] ||
            (int) ($relay['driver_user_id'] ?? 0) !==
                (int) $data['driver_user_id']
        ) {
            return null;
        }

        $valid = $this->communication->validate(
            $rideId,
            (int) $data['rider_user_id'],
            (int) $data['driver_user_id']
        );

        if (!$valid) {
            return null;
        }

        return $data;
    }

    public function authorizeByRelay(string $relayNumber): ?array
    {
        if (!preg_match('/^\+[1-9][0-9]{1,14}$/D', $relayNumber)) {
            return null;
        }

        $data = $this->registry->findByRelay($relayNumber);

        if (!is_array($data)) {
            return null;
        }

        $rideId = (int) ($data['ride_id'] ?? 0);

        if ($rideId <= 0) {
            return null;
        }

        $authorized = $this->authorizeByRide($rideId);

        if (
            !is_array($authorized) ||
            ($authorized['relay_number'] ?? null) !== $relayNumber
        ) {
            return null;
        }

        return $authorized;
    }
}
