<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MaskedCallSessionService
{
    // T-RIDE V2-PM9A
    private const TTL_SECONDS = 300;

    private function key(string $token): string
    {
        return 'tride:masked-call:' . hash('sha256', $token);
    }

    public function create(
        int $rideId,
        int $callerUserId,
        int $recipientUserId,
        string $channel = 'voice'
    ): string {
        if (!in_array($channel, ['voice', 'sms'], true)) {
            throw new \InvalidArgumentException(
                'Unsupported communication channel.'
            );
        }

        $token = Str::random(64);

        $stored = Cache::put(
            $this->key($token),
            [
                'ride_id' => $rideId,
                'caller_user_id' => $callerUserId,
                'recipient_user_id' => $recipientUserId,
                'channel' => $channel,
                'created_at' => now()->toIso8601String(),
            ],
            self::TTL_SECONDS
        );

        if ($stored === false) {
            throw new \RuntimeException(
                'Unable to store masked communication session.'
            );
        }

        return $token;
    }

    public function consume(
        string $token,
        string $channel = 'voice'
    ): ?array {
        if (
            !preg_match('/^[A-Za-z0-9]{64}$/D', $token)
            || !in_array($channel, ['voice', 'sms'], true)
        ) {
            return null;
        }

        $key = $this->key($token);

        // Requires a shared Laravel cache store supporting atomic locks.
        return Cache::lock(
            'tride:masked-call-lock:' . hash('sha256', $token),
            10
        )->block(3, function () use ($key, $channel) {
            $session = Cache::get($key);

            if (!is_array($session)) {
                return null;
            }

            // PM7 sessions had no channel; treat them as voice only.
            $storedChannel = $session['channel'] ?? 'voice';

            if ($storedChannel !== $channel) {
                return null;
            }

            if (!Cache::forget($key)) {
                return null;
            }

            return $session;
        });
    }
}
