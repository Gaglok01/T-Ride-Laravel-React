<?php

namespace App\Services;

class MaskedSharedRelayAuthorizationService
{
    public function __construct(
        private MaskedRideCommunicationService $communication,
        private MaskedParticipantPhoneProvider $phones,
        private MaskedSharedRelayResolver $resolver
    ) {}

    public function resolve(
        array $candidates,
        string $from,
        string $to,
        bool $complete
    ): ?array {
        // Never route from a partial candidate snapshot.
        if (!$complete || !$candidates) {
            return null;
        }

        $associations = [];
        $seen = [];

        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                return null;
            }

            $rideId = $candidate['ride_id'] ?? null;
            $riderId = $candidate['rider_user_id'] ?? null;
            $driverId = $candidate['driver_user_id'] ?? null;
            $relay = $candidate['relay_number'] ?? null;
            $generation = $candidate['generation'] ?? null;
            if (array_key_exists('generation', $candidate) &&
                (!is_int($generation) || $generation <= 0)) {
                return null;
            }

            if (
                !is_int($rideId) || $rideId <= 0 ||
                !is_int($riderId) || $riderId <= 0 ||
                !is_int($driverId) || $driverId <= 0 ||
                $riderId === $driverId ||
                !is_string($relay) ||
                isset($seen[$rideId])
            ) {
                return null;
            }

            $seen[$rideId] = true;

            if ($relay !== $to) {
                return null;
            }

            if (!$this->communication->validate(
                $rideId,
                $riderId,
                $driverId
            )) {
                // Fail closed on invalid candidate.
                return null;
            }

            $phones = $this->phones->getPhones(
                $riderId,
                $driverId
            );

            if (!is_array($phones)) {
                return null;
            }

            $associations[] = [
                'ride_id' => $rideId,
                'relay_number' => $relay,
                'rider_phone' => $phones['rider'] ?? null,
                'driver_phone' => $phones['driver'] ?? null,
                'authorized' => true,
                ...($generation !== null
                    ? ['generation' => $generation]
                    : []),
            ];
        }

        return $this->resolver->resolve(
            $associations,
            $from,
            $to
        );
    }
}
