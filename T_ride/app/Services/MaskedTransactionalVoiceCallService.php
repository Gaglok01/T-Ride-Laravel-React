<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

class MaskedTransactionalVoiceCallService
{
    public function __construct(
        private MaskedTransactionalRelayRegistry $registry,
        private MaskedSharedRelayAuthorizationService $authorization,
        private MaskedRelayCallTrackingService $tracking
    ) {}

    /**
     * Atomically authorize and register a Twilio parent call.
     *
     * This service is not connected to the production webhook yet.
     */
    public function authorizeAndRegister(
        string $from,
        string $to,
        string $callSid
    ): ?array {
        if (
            preg_match('/^\+[1-9][0-9]{1,14}$/D', $from) !== 1 ||
            preg_match('/^\+[1-9][0-9]{1,14}$/D', $to) !== 1 ||
            preg_match('/^CA[a-fA-F0-9]{32}$/D', $callSid) !== 1 ||
            $from === $to
        ) {
            return null;
        }

        try {
            return DB::transaction(function () use ($from, $to, $callSid) {
                /*
                 * Preliminary discovery is not an authorization.
                 * It only identifies the ride rows to lock.
                 */
                $snapshot = $this->registry->findActiveByRelay($to);

                if (!$snapshot) {
                    return null;
                }

                $rideIds = [];

                foreach ($snapshot as $record) {
                    $rideId = (int) ($record['ride_id'] ?? 0);

                    if ($rideId <= 0) {
                        return null;
                    }

                    $rideIds[$rideId] = $rideId;
                }

                sort($rideIds, SORT_NUMERIC);

                /*
                 * Match registry lock ordering:
                 * rides first, global relay lock second.
                 */
                foreach ($rideIds as $rideId) {
                    $ride = DB::table('rides')
                        ->where('id', $rideId)
                        ->lockForUpdate()
                        ->first();

                    if (!$ride) {
                        return null;
                    }
                }

                $globalLock = DB::table('masked_relay_locks')
                    ->where('id', 1)
                    ->lockForUpdate()
                    ->first();

                if (!$globalLock) {
                    return null;
                }

                /*
                 * Re-read after locks. Reject changed candidate sets.
                 */
                $current = DB::table('masked_ride_relays')
                    ->where('relay_number', $to)
                    ->whereNotNull('active_ride_id')
                    ->where('status', 'active')
                    ->whereNull('revoked_at')
                    ->where('expires_at', '>', now())
                    ->lockForUpdate()
                    ->get()
                    ->map(static fn ($row) => (array) $row)
                    ->all();

                $normalize = static function (array $records): array {
                    $result = [];

                    foreach ($records as $record) {
                        $result[] = [
                            'ride_id' => (int) ($record['ride_id'] ?? 0),
                            'generation' => (int) ($record['generation'] ?? 0),
                            'rider_user_id' => (int) ($record['rider_user_id'] ?? 0),
                            'driver_user_id' => (int) ($record['driver_user_id'] ?? 0),
                            'relay_number' => (string) ($record['relay_number'] ?? ''),
                        ];
                    }

                    usort($result, static function ($a, $b) {
                        return [$a['ride_id'], $a['generation']]
                            <=> [$b['ride_id'], $b['generation']];
                    });

                    return $result;
                };

                if ($normalize($snapshot) !== $normalize($current)) {
                    return null;
                }

                $candidates = [];

                foreach ($current as $record) {
                    $candidates[] = [
                        'ride_id' => (int) ($record['ride_id'] ?? 0),
                        'generation' => (int) ($record['generation'] ?? 0),
                        'rider_user_id' => (int) ($record['rider_user_id'] ?? 0),
                        'driver_user_id' => (int) ($record['driver_user_id'] ?? 0),
                        'relay_number' => (string) ($record['relay_number'] ?? ''),
                    ];
                }

                $resolved = $this->authorization->resolve(
                    $candidates,
                    $from,
                    $to,
                    true
                );

                if (!is_array($resolved)) {
                    return null;
                }

                $rideId = $resolved['ride_id'] ?? null;
                $generation = $resolved['generation'] ?? null;
                $role = $resolved['sender_role'] ?? null;

                if (
                    !is_int($rideId) || $rideId <= 0 ||
                    !is_int($generation) || $generation <= 0 ||
                    !in_array($role, ['rider', 'driver'], true)
                ) {
                    return null;
                }

                $ride = DB::table('rides')->where('id', $rideId)->first();
                if (!$ride || !in_array(strtolower((string) $ride->status),
                    ['assigned', 'accepted', 'arrived', 'started', 'in_progress'], true)) {
                    return null;
                }

                $direction = $role === 'rider'
                    ? 'rider_to_driver'
                    : 'driver_to_rider';

                $this->tracking->register(
                    $rideId,
                    $generation,
                    $callSid,
                    $direction
                );

                $resolved['channel'] = 'voice';

                return $resolved;
            }, 3);
        } catch (Throwable $e) {
            /*
             * Fail closed. Do not expose internal details to Twilio.
             * Database transaction rolls back on exceptions.
             */
            report($e);

            return null;
        }
    }
}
