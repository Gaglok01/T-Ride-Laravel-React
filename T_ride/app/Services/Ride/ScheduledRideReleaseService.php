<?php

namespace App\Services\Ride;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class ScheduledRideReleaseService
{
    /**
     * Atomically release a single due reservation.
     *
     * This method performs DATABASE WORK ONLY.
     * It does not call dispatch, Firestore or FCM.
     *
     * The release row is committed in the same transaction
     * as the ride status transition, providing a durable
     * record for the future retry worker.
     */
    public function releaseOne(int $rideId): array
    {
        if (
            !config('scheduled_rides.enabled', false) ||
            !config('scheduled_rides.release_enabled', false)
        ) {
            return [
                'released' => false,
                'reason' => 'feature_disabled',
            ];
        }

        return DB::transaction(function () use ($rideId) {
            $ride = DB::table('rides')
                ->where('id', $rideId)
                ->lockForUpdate()
                ->first();

            if (!$ride) {
                return [
                    'released' => false,
                    'reason' => 'ride_not_found',
                ];
            }

            if ($ride->status !== 'scheduled') {
                return [
                    'released' => false,
                    'reason' => 'not_scheduled',
                ];
            }

            if ($ride->driver_id !== null) {
                return [
                    'released' => false,
                    'reason' => 'driver_already_present',
                ];
            }

            if (
                $ride->scheduled_released_at !== null ||
                $ride->scheduled_at === null ||
                $ride->scheduled_dispatch_at === null
            ) {
                return [
                    'released' => false,
                    'reason' => 'invalid_schedule_state',
                ];
            }

            $now = now('UTC')->format('Y-m-d H:i:s');

            if ($ride->scheduled_dispatch_at > $now) {
                return [
                    'released' => false,
                    'reason' => 'not_due',
                ];
            }

            // A previously created tracking row is unexpected
            // for an unreleased ride. Stop instead of resetting
            // retry history or silently overwriting it.
            $existing = DB::table('scheduled_ride_releases')
                ->where('ride_id', $rideId)
                ->first();

            if ($existing) {
                Log::warning(
                    'Scheduled Ride release state conflict',
                    [
                        'ride_id' => $rideId,
                        'tracking_state' => $existing->state,
                    ]
                );

                return [
                    'released' => false,
                    'reason' => 'tracking_conflict',
                ];
            }

            $updated = DB::table('rides')
                ->where('id', $rideId)
                ->where('status', 'scheduled')
                ->whereNull('driver_id')
                ->whereNull('scheduled_released_at')
                ->where(
                    'scheduled_dispatch_at',
                    '<=',
                    $now
                )
                ->update([
                    'status' => 'searching',
                    'scheduled_released_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($updated !== 1) {
                throw new RuntimeException(
                    'Scheduled ride atomic transition failed.'
                );
            }

            // Persistent outbox record, created inside
            // the same transaction as the ride transition.
            DB::table('scheduled_ride_releases')->insert([
                'ride_id' => $rideId,
                'state' => 'pending',
                'attempt_count' => 0,
                'next_attempt_at' => $now,
                'last_attempt_at' => null,
                'completed_at' => null,
                'last_error' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'released' => true,
                'ride_id' => $rideId,
                'tracking_state' => 'pending',
            ];
        }, 3);
    }

    /**
     * Read-only list of eligible reservations.
     *
     * No locks are held after this method returns.
     * releaseOne() must independently revalidate
     * every condition inside its transaction.
     */
    public function dueIds(int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));

        return DB::table('rides')
            ->where('status', 'scheduled')
            ->whereNull('driver_id')
            ->whereNull('scheduled_released_at')
            ->whereNotNull('scheduled_at')
            ->whereNotNull('scheduled_dispatch_at')
            ->where(
                'scheduled_dispatch_at',
                '<=',
                now('UTC')->format('Y-m-d H:i:s')
            )
            ->orderBy('scheduled_dispatch_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
