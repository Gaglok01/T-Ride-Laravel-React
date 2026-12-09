<?php

namespace App\Services;

use App\Models\CancellationPolicySetting;
use App\Models\Ride;

class CancellationPolicyService
{
    public function previewRide(Ride $ride): array
    {
        $policy = CancellationPolicySetting::forService('ride');

        $status = strtolower(trim((string) $ride->status));

        $ageSeconds = max(
            0,
            (int) $ride->created_at->diffInSeconds(now())
        );

        $driver = $ride->driver;
        $distanceToPickupMeters = null;

        if (
            $driver &&
            $driver->user &&
            $driver->user->lat !== null &&
            $driver->user->lng !== null &&
            $ride->pickup_lat !== null &&
            $ride->pickup_lng !== null
        ) {
            $distanceToPickupMeters = $this->distanceMeters(
                (float) $driver->user->lat,
                (float) $driver->user->lng,
                (float) $ride->pickup_lat,
                (float) $ride->pickup_lng,
            );
        }

        /*
         * Once the passenger trip has started, normal cancellation
         * is no longer allowed. This requires an emergency/support flow.
         */
        if (in_array($status, ['in_progress', 'started'], true)) {
            return [
                'can_cancel' => false,
                'requires_support' => true,
                'stage' => 'trip_started',
                'fee' => 0.00,
                'currency' => 'USD',
                'message' =>
                    'This trip has already started. Please contact T-Ride support.',
                'distance_to_pickup_meters' =>
                    $distanceToPickupMeters !== null
                        ? round($distanceToPickupMeters, 1)
                        : null,
            ];
        }

        if (in_array($status, ['completed', 'cancelled'], true)) {
            return [
                'can_cancel' => false,
                'requires_support' => false,
                'stage' => $status,
                'fee' => 0.00,
                'currency' => 'USD',
                'message' => 'This ride can no longer be cancelled.',
                'distance_to_pickup_meters' => null,
            ];
        }

        if (!$policy->enabled || !$policy->status) {
            return $this->result(
                stage: 'policy_disabled',
                rawFee: 0,
                policy: $policy,
                message: 'Cancellation is currently free.',
                ageSeconds: $ageSeconds,
                distanceToPickupMeters: $distanceToPickupMeters,
            );
        }

        /*
         * Grace period always wins.
         */
        if ($ageSeconds <= (int) $policy->grace_period_seconds) {
            return $this->result(
                stage: 'grace_period',
                rawFee: 0,
                policy: $policy,
                message: 'You are within the free cancellation period.',
                ageSeconds: $ageSeconds,
                distanceToPickupMeters: $distanceToPickupMeters,
            );
        }

        /*
         * No driver yet.
         */
        if (!$ride->driver_id || $status === 'searching') {
            return $this->result(
                stage: 'before_assignment',
                rawFee: (float) $policy->before_assignment_fee,
                policy: $policy,
                message: 'No driver has been assigned yet.',
                ageSeconds: $ageSeconds,
                distanceToPickupMeters: $distanceToPickupMeters,
            );
        }

        /*
         * Driver explicitly marked Arrived.
         *
         * We deliberately do not infer no-show yet because rides table
         * does not currently contain a trustworthy arrived_at timestamp.
         */
        if ($status === 'arrived') {
            return $this->result(
                stage: 'driver_arrived',
                rawFee: (float) $policy->arrived_fee,
                policy: $policy,
                message: 'Your driver has arrived at the pickup location.',
                ageSeconds: $ageSeconds,
                distanceToPickupMeters: $distanceToPickupMeters,
            );
        }

        /*
         * Driver has been assigned and GPS is available.
         */
        if (
            $distanceToPickupMeters !== null &&
            $distanceToPickupMeters <=
                (float) $policy->near_pickup_radius_meters
        ) {
            return $this->result(
                stage: 'near_pickup',
                rawFee: (float) $policy->near_pickup_fee,
                policy: $policy,
                message: 'Your driver is very close to the pickup location.',
                ageSeconds: $ageSeconds,
                distanceToPickupMeters: $distanceToPickupMeters,
            );
        }

        /*
         * Driver assigned with usable GPS and not yet near pickup.
         */
        if ($distanceToPickupMeters !== null) {
            return $this->result(
                stage: 'driver_en_route',
                rawFee: (float) $policy->en_route_fee,
                policy: $policy,
                message: 'Your driver is already on the way.',
                ageSeconds: $ageSeconds,
                distanceToPickupMeters: $distanceToPickupMeters,
            );
        }

        /*
         * Driver assigned but GPS cannot currently prove en-route/near.
         * Use the safer configured after-assignment fee.
         */
        return $this->result(
            stage: 'after_assignment',
            rawFee: (float) $policy->after_assignment_fee,
            policy: $policy,
            message: 'A driver has already been assigned to this ride.',
            ageSeconds: $ageSeconds,
            distanceToPickupMeters: null,
        );
    }

    private function result(
        string $stage,
        float $rawFee,
        CancellationPolicySetting $policy,
        string $message,
        int $ageSeconds,
        ?float $distanceToPickupMeters,
    ): array {
        $fee = max(
            (float) $policy->minimum_fee,
            min(
                (float) $policy->maximum_fee,
                $rawFee
            )
        );

        /*
         * RC1 supports flat fees operationally.
         * Percentage remains configurable in Admin but will only be
         * activated when fare-based charging is wired in a later RC.
         */
        if ($policy->charge_method !== 'flat') {
            $fee = $rawFee;
        }

        $driverShare = round(
            $fee * ((float) $policy->driver_share_percent / 100),
            2
        );

        $platformShare = round($fee - $driverShare, 2);

        return [
            'can_cancel' => true,
            'requires_support' => false,

            'stage' => $stage,

            'fee' => round($fee, 2),
            'currency' => 'USD',

            'driver_compensation' => $driverShare,
            'platform_share' => $platformShare,

            'message' => $message,

            'ride_age_seconds' => $ageSeconds,

            'distance_to_pickup_meters' =>
                $distanceToPickupMeters !== null
                    ? round($distanceToPickupMeters, 1)
                    : null,

            'policy' => [
                'service_type' => $policy->service_type,
                'grace_period_seconds' =>
                    (int) $policy->grace_period_seconds,
                'near_pickup_radius_meters' =>
                    (int) $policy->near_pickup_radius_meters,
                'charge_method' => $policy->charge_method,
            ],

            /*
             * Important for Rider UI:
             * RC1 calculates only. No payment has been taken.
             */
            'charged' => false,
        ];
    }

    private function distanceMeters(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2,
    ): float {
        $earthRadiusMeters = 6371000.0;

        $lat1Rad = deg2rad($lat1);
        $lat2Rad = deg2rad($lat2);
        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLng = deg2rad($lng2 - $lng1);

        $a =
            sin($deltaLat / 2) * sin($deltaLat / 2) +
            cos($lat1Rad) *
            cos($lat2Rad) *
            sin($deltaLng / 2) *
            sin($deltaLng / 2);

        $c = 2 * atan2(
            sqrt($a),
            sqrt(1 - $a)
        );

        return $earthRadiusMeters * $c;
    }
}
