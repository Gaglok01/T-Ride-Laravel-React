<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MaskedTransactionalRelayRoutingService
{
    public function __construct(
        private MaskedTransactionalRelayRegistry $registry,
        private MaskedSharedRelayAuthorizationService $authorization
    ) {}

    public function resolve(
        string $from,
        string $to,
        string $channel = 'voice'
    ): ?array {
        if (!in_array($channel, ['voice', 'sms'], true)) {
            return null;
        }

        if (
            !preg_match('/^\+[1-9][0-9]{1,14}$/D', $from) ||
            !preg_match('/^\+[1-9][0-9]{1,14}$/D', $to) ||
            $from === $to
        ) {
            return null;
        }

        if ($channel === 'voice') {
            return DB::transaction(function () use ($from, $to, $channel) {
                $lock = DB::table('masked_relay_locks')
                    ->where('id', 1)
                    ->lockForUpdate()
                    ->first();

                if (!$lock) {
                    return null;
                }

                return $this->resolveCandidates($from, $to, $channel);
            }, 3);
        }

        return $this->resolveCandidates($from, $to, $channel);
    }

    private function resolveCandidates(
        string $from,
        string $to,
        string $channel
    ): ?array {
        $records = $this->registry->findActiveByRelay($to);

        if (!$records) {
            return null;
        }

        $candidates = [];

        foreach ($records as $record) {
            $candidates[] = [
                'ride_id' => (int) $record['ride_id'],
                'generation' => (int) ($record['generation'] ?? 0),
                'rider_user_id' => (int) $record['rider_user_id'],
                'driver_user_id' => (int) $record['driver_user_id'],
                'relay_number' => (string) $record['relay_number'],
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

        $resolved['channel'] = $channel;

        return $resolved;
    }
}
