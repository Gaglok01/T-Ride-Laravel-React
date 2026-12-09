<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaskedRideSmsConsentController extends Controller
{
    private const POLICY_VERSION = '2026-12-v1';

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $fingerprint = $this->phoneFingerprint($user->phone_number);

        $accepted = $fingerprint !== null && DB::table('masked_ride_sms_consents')
            ->where('user_id', $user->id)
            ->where('policy_version', self::POLICY_VERSION)
            ->where('phone_fingerprint', $fingerprint)
            ->whereNull('revoked_at')
            ->exists();

        return response()->json([
            'accepted' => $accepted,
            'policy_version' => self::POLICY_VERSION,
            'acceptance_open' => $this->acceptanceOpen(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['accepted' => ['required', 'boolean']]);
        $user = $request->user();

        if (!$data['accepted']) {
            DB::table('masked_ride_sms_consents')
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            return $this->show($request);
        }

        abort_unless($this->acceptanceOpen(), 409, 'SMS consent is not open yet.');

        $request->validate([
            'policy_version' => ['required', 'in:'.self::POLICY_VERSION],
        ]);

        $fingerprint = $this->phoneFingerprint($user->phone_number);
        abort_if($fingerprint === null, 422, 'An eligible US phone number is required.');

        $now = now();
        DB::table('masked_ride_sms_consents')->upsert(
            [[
                'user_id' => $user->id,
                'policy_version' => self::POLICY_VERSION,
                'phone_fingerprint' => $fingerprint,
                'accepted_at' => $now,
                'revoked_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['user_id', 'policy_version'],
            ['phone_fingerprint', 'accepted_at', 'revoked_at', 'updated_at']
        );

        return $this->show($request);
    }

    private function acceptanceOpen(): bool
    {
        return (bool) config('masked_relay.sms_consent_acceptance_enabled', false);
    }

    private function phoneFingerprint(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) === 10) {
            $digits = '1'.$digits;
        }

        if (!preg_match('/^1[2-9][0-9]{9}$/D', $digits)) {
            return null;
        }

        return hash_hmac('sha256', $digits, (string) config('app.key'));
    }
}
