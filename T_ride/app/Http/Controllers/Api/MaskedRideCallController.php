<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use App\Services\RideCallAuthorizationService;
use App\Services\MaskedCallSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MaskedRideCallController extends Controller
{
    public function authorizeCall(
        Request $request,
        int $id,
        RideCallAuthorizationService $authorization,
        MaskedCallSessionService $sessions
    ): JsonResponse {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $ride = Ride::find($id);

        if (!$ride) {
            return response()->json([
                'message' => 'Call unavailable.',
            ], 404);
        }

        $result = $authorization->authorize($ride, $user);

        if (!$result) {
            return response()->json([
                'message' => 'Call unavailable.',
            ], 403);
        }

        if (
            config('masked_relay.enabled', false) &&
            config('masked_relay.voice_enabled', false) &&
            config('masked_relay.live_dial_enabled', false)
        ) {
            $relay = (string) config('masked_relay.voice_number', '');
            if (!preg_match('/^\+[1-9][0-9]{1,14}$/D', $relay) ||
                !filled(config('services.twilio.sid')) ||
                !filled(config('services.twilio.auth_token'))) {
                return response()->json(['call_available' => false, 'message' => 'Call unavailable.'], 503);
            }

            $riderId = (int) $ride->rider_id;
            $driverId = (int) $ride->driver?->user?->id;
            $phones = app(\App\Services\MaskedParticipantPhoneProvider::class)->getPhones($riderId, $driverId);
            $digits = static function ($phone): string {
                $value = preg_replace("/\D/", "", (string) $phone);
                return strlen($value) === 11 && str_starts_with($value, "1") ? substr($value, 1) : $value;
            };
            $riderLine = $digits($phones["rider"] ?? "");
            $driverLine = $digits($phones["driver"] ?? "");
            if ($riderLine === "" || $driverLine === "" || $riderLine === $driverLine) {
                return response()->json(["call_available" => false, "message" => "This ride requires two distinct phone lines."], 409)
                    ->header("Cache-Control", "private, no-store");
            }

            $registry = app(\App\Services\MaskedTransactionalRelayRegistry::class);
            $record = $registry->findActiveByRide($id);
            if (!$record) {
                $registry->reserve($id, $riderId, $driverId, $relay);
                $record = $registry->findActiveByRide($id);
            }

            if (!$record || (int) $record['rider_user_id'] !== $riderId ||
                (int) $record['driver_user_id'] !== $driverId ||
                $record['relay_number'] !== $relay) {
                return response()->json(['call_available' => false, 'message' => 'Call unavailable.'], 409);
            }

            return response()->json([
                'authorized' => true,
                'call_available' => true,
                'relay_number' => $relay,
            ])->header('Cache-Control', 'private, no-store');
        }

        $token = $sessions->create(
            (int) $ride->id,
            (int) $result['caller_user_id'],
            (int) $result['recipient_user_id']
        );

        return response()->json([
            'authorized' => true,
            'call_available' => false,
            'session_token' => $token,
            'expires_in' => 300,
            'message' => 'Masked calling is not yet enabled.',
        ]);
    }
}
