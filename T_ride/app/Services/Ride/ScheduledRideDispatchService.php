<?php

namespace App\Services\Ride;

use Illuminate\Support\Facades\DB;

final class ScheduledRideDispatchService
{
    /**
     * Determine the next safe action for a released ride.
     *
     * READ ONLY.
     * No dispatch, notifications or state changes.
     */
    public function inspect(int $rideId): array
    {
        $ride = DB::table('rides')
            ->where('id', $rideId)
            ->first();

        if (!$ride) {
            return $this->result('missing_ride');
        }

        $tracking = DB::table('scheduled_ride_releases')
            ->where('ride_id', $rideId)
            ->first();

        if (!$tracking) {
            return $this->result('missing_tracking');
        }

        if ($ride->scheduled_released_at === null) {
            return $this->result('not_released');
        }

        if (in_array(
            $ride->status,
            ['cancelled', 'canceled'],
            true
        )) {
            return $this->result('cancelled');
        }

        if (
            $ride->driver_id !== null ||
            in_array(
                $ride->status,
                [
                    'assigned',
                    'accepted',
                    'arrived',
                    'started',
                    'in_progress',
                    'completed',
                ],
                true
            )
        ) {
            return $this->result('already_assigned');
        }

        if ($ride->status !== 'searching') {
            return $this->result('unexpected_ride_status');
        }

        if (!in_array(
            $ride->service_type,
            [null, 'ride'],
            true
        )) {
            return $this->result('unsupported_service_type');
        }

        if ($tracking->completed_at !== null) {
            return $this->result('tracking_already_completed');
        }

        if (!in_array(
            $tracking->state,
            ['pending', 'retry'],
            true
        )) {
            return $this->result('unexpected_tracking_state');
        }

        $pending = DB::table('dispatch_attempts')
            ->where('order_type', 'ride')
            ->where('order_id', $rideId)
            ->where('status', 'pending')
            ->orderByDesc('id')
            ->first();

        if ($pending) {
            return [
                'decision' => 'wait_for_offer',
                'attempt_id' => $pending->id,
                'driver_id' => $pending->driver_id,
            ];
        }

        if (
            $tracking->next_attempt_at !== null &&
            $tracking->next_attempt_at >
                now('UTC')->format('Y-m-d H:i:s')
        ) {
            return $this->result('retry_not_due');
        }

        return $this->result('eligible_for_targeted_dispatch');
    }

    /**
     * Inspect a bounded set of existing tracking rows.
     */
    public function inspectBatch(int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));

        $ids = DB::table('scheduled_ride_releases')
            ->whereIn('state', ['pending', 'retry'])
            ->orderBy('id')
            ->limit($limit)
            ->pluck('ride_id');

        return $ids
            ->map(fn ($id) => [
                'ride_id' => (int) $id,
                'inspection' => $this->inspect((int) $id),
            ])
            ->all();
    }

    private function result(string $decision): array
    {
        return ['decision' => $decision];
    }
}
