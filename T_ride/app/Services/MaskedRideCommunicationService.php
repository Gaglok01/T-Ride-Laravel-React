<?php

namespace App\Services;

use App\Models\Ride;
use App\Models\User;

class MaskedRideCommunicationService
{
    // T-RIDE V2-PM12B
    public function __construct(
        private RideCallAuthorizationService $authorization
    ) {}

    public function validate(
        int $rideId,
        int $callerUserId,
        int $recipientUserId
    ): bool {
        if (
            $rideId <= 0 ||
            $callerUserId <= 0 ||
            $recipientUserId <= 0 ||
            $callerUserId === $recipientUserId
        ) {
            return false;
        }

        $ride = Ride::query()
            ->with(['rider', 'driver.user'])
            ->find($rideId);

        if (!$ride) {
            return false;
        }

        $caller = User::query()->find($callerUserId);

        if (!$caller) {
            return false;
        }

        $result = $this->authorization->authorize(
            $ride,
            $caller
        );

        if (!$result) {
            return false;
        }

        return (int) $result['caller_user_id'] === $callerUserId
            && (int) $result['recipient_user_id'] === $recipientUserId;
    }

    public function validateSession(array $session): bool
    {
        foreach ([
            'ride_id',
            'caller_user_id',
            'recipient_user_id',
        ] as $field) {
            if (
                !isset($session[$field]) ||
                !is_int($session[$field]) ||
                $session[$field] <= 0
            ) {
                return false;
            }
        }

        return $this->validate(
            (int) $session['ride_id'],
            (int) $session['caller_user_id'],
            (int) $session['recipient_user_id']
        );
    }
}
