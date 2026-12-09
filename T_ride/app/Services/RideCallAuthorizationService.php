<?php

namespace App\Services;

use App\Models\Ride;
use App\Models\User;

class RideCallAuthorizationService
{
    private const ALLOWED_STATUSES = [
        'assigned',
        'accepted',
        'arrived',
        'started',
        'in_progress',
    ];

    public function authorize(Ride $ride, User $caller): ?array
    {
        if (!in_array($ride->status, self::ALLOWED_STATUSES, true)) {
            return null;
        }

        if (!$ride->driver_id || !$ride->rider_id) {
            return null;
        }

        $ride->loadMissing(['rider', 'driver.user']);

        $rider = $ride->rider;
        $driverUser = $ride->driver?->user;

        if (!$rider || !$driverUser) {
            return null;
        }

        if (
            $rider->status !== 'active' ||
            $driverUser->status !== 'active'
        ) {
            return null;
        }

        if ((int) $caller->id === (int) $rider->id) {
            $recipient = $driverUser;
            $role = 'rider';
        } elseif ((int) $caller->id === (int) $driverUser->id) {
            $recipient = $rider;
            $role = 'driver';
        } else {
            return null;
        }

        if (
            empty($caller->phone_number) ||
            empty($recipient->phone_number)
        ) {
            return null;
        }

        return [
            'role' => $role,
            'caller_user_id' => $caller->id,
            'recipient_user_id' => $recipient->id,
        ];
    }
}
