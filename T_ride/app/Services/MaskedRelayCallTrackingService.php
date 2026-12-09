<?php

namespace App\Services;

use App\Models\MaskedRelayCall;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MaskedRelayCallTrackingService
{
    private const TERMINAL_STATUSES = [
        'completed',
        'busy',
        'failed',
        'no-answer',
        'canceled',
    ];

    public function register(
        int $rideId,
        int $generation,
        string $parentCallSid,
        string $direction
    ): MaskedRelayCall {
        if ($rideId <= 0 || $generation <= 0) {
            throw new InvalidArgumentException('Invalid ride or generation');
        }

        if (!preg_match('/^CA[a-fA-F0-9]{32}$/D', $parentCallSid)) {
            throw new InvalidArgumentException('Invalid Twilio CallSid');
        }

        if (!in_array($direction, ['rider_to_driver', 'driver_to_rider'], true)) {
            throw new InvalidArgumentException('Invalid call direction');
        }

        return DB::transaction(function () use (
            $rideId,
            $generation,
            $parentCallSid,
            $direction
        ) {
            $existing = MaskedRelayCall::query()
                ->where('parent_call_sid', $parentCallSid)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    (int) $existing->ride_id !== $rideId ||
                    (int) $existing->relay_generation !== $generation ||
                    $existing->direction !== $direction
                ) {
                    throw new InvalidArgumentException(
                        'CallSid already registered for another context'
                    );
                }

                return $existing;
            }

            return MaskedRelayCall::create([
                'ride_id' => $rideId,
                'relay_generation' => $generation,
                'parent_call_sid' => $parentCallSid,
                'direction' => $direction,
                'status' => 'initiated',
            ]);
        }, 3);
    }

    public function updateStatus(
        string $parentCallSid,
        string $status,
        ?string $childCallSid = null
    ): bool {
        $allowed = [
            'initiated',
            'ringing',
            'in-progress',
            ...self::TERMINAL_STATUSES,
        ];

        if (!in_array($status, $allowed, true)) {
            return false;
        }

        if (!preg_match('/^CA[a-fA-F0-9]{32}$/D', $parentCallSid)) {
            return false;
        }

        if (
            $childCallSid !== null &&
            !preg_match('/^CA[a-fA-F0-9]{32}$/D', $childCallSid)
        ) {
            return false;
        }

        return DB::transaction(function () use (
            $parentCallSid,
            $status,
            $childCallSid
        ) {
            $call = MaskedRelayCall::query()
                ->where('parent_call_sid', $parentCallSid)
                ->lockForUpdate()
                ->first();

            if (!$call) {
                return false;
            }

            if (in_array($call->status, self::TERMINAL_STATUSES, true)) {
                return $call->status === $status;
            }

            // Twilio callbacks can arrive out of order.
            // Never regress from an advanced state to an earlier one.
            $progress = [
                'initiated' => 0,
                'ringing' => 1,
                'in-progress' => 2,
            ];

            if (
                isset($progress[$status]) &&
                $progress[$status] < ($progress[$call->status] ?? 0)
            ) {
                return false;
            }

            if (
                $call->child_call_sid !== null &&
                $childCallSid !== null &&
                $call->child_call_sid !== $childCallSid
            ) {
                return false;
            }

            if ($childCallSid !== null) {
                $call->child_call_sid = $childCallSid;
            }

            $call->status = $status;

            if ($status === 'in-progress' && $call->connected_at === null) {
                $call->connected_at = now();
            }

            if (in_array($status, self::TERMINAL_STATUSES, true)) {
                $call->ended_at ??= now();
            }

            $call->save();

            return true;
        }, 3);
    }
}
