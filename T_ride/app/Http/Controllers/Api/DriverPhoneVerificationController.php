<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class DriverPhoneVerificationController extends Controller
{
    public function send(Request $request): JsonResponse
    {
        $user = $this->driverUser($request);
        $phone = $this->phone($request);
        return Cache::lock($this->key($phone).':lock', 35)->block(3, function () use ($user, $phone) {
            $this->requireAvailable($user, $phone);
            $key = $this->key($phone);
            $existing = Cache::get($key);
            if (is_array($existing)) {
                abort_unless($existing['user_id'] === (int) $user->id, 409, 'A verification is already pending for this number.');
                return response()->json(['status' => true, 'message' => 'Use the SMS code already sent.']);
            }

            $response = $this->verifyRequest()->post($this->url('Verifications'), [
                'To' => $phone, 'Channel' => 'sms',
            ]);
            $sid = $response->json('sid');
            abort_unless(
                $response->successful() && $response->json('status') === 'pending' &&
                is_string($sid) && preg_match('/^VE[a-fA-F0-9]{32}$/D', $sid),
                502,
                'Could not send the verification SMS.',
            );
            abort_unless(Cache::put($key, ['user_id' => (int) $user->id, 'sid' => $sid], 600), 503);
            return response()->json(['status' => true, 'message' => 'Verification code sent.']);
        });
    }

    public function confirm(Request $request): JsonResponse
    {
        $user = $this->driverUser($request);
        $phone = $this->phone($request);
        $code = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/D']])['code'];

        return Cache::lock($this->key($phone).':lock', 35)->block(3, function () use ($user, $phone, $code) {
            $this->requireAvailable($user, $phone);
            $key = $this->key($phone);
            $record = Cache::get($key);
            abort_unless(is_array($record) && $record['user_id'] === (int) $user->id, 422, 'Request a new SMS code.');
            $result = $this->verifyRequest()->post($this->url('VerificationCheck'), [
                'VerificationSid' => $record['sid'], 'Code' => $code,
            ]);
            abort_unless(
                $result->successful() && $result->json('status') === 'approved' &&
                $result->json('sid') === $record['sid'] && $result->json('to') === $phone,
                422,
                'Invalid or expired verification code.',
            );

            DB::transaction(function () use ($user, $phone) {
                $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $this->requireAvailable($locked, $phone);
                $locked->forceFill(['phone_number' => $phone])->saveOrFail();
            });
            Cache::forget($key);

            return response()->json(['status' => true, 'message' => 'Phone number verified and saved.']);
        });
    }

    private function driverUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && Driver::query()->where('user_id', $user->id)->exists(), 403);
        return $user;
    }

    private function phone(Request $request): string
    {
        return $request->validate([
            'phone_number' => ['required', 'string', 'regex:/^\+1[2-9][0-9]{9}$/D'],
        ])['phone_number'];
    }

    private function requireAvailable(User $user, string $phone): void
    {
        abort_if(filled($user->phone_number), 409, 'This account already has a phone number.');
        abort_if(User::query()->where('phone_number', $phone)->exists(), 409, 'This number is already linked to a T-Ride account.');
    }

    private function key(string $phone): string
    {
        return 'tride:driver-phone-verify:'.hash_hmac('sha256', $phone, (string) config('app.key'));
    }

    private function verifyRequest(): \Illuminate\Http\Client\PendingRequest
    {
        $sid = (string) config('services.twilio.sid');
        $token = (string) config('services.twilio.auth_token');
        abort_if($sid === '' || $token === '', 503, 'Phone verification unavailable.');
        return Http::asForm()->withBasicAuth($sid, $token)->timeout(10);
    }

    private function url(string $resource): string
    {
        $service = (string) config('driver_phone_verification.service_sid');
        abort_unless(preg_match('/^VA[a-fA-F0-9]{32}$/D', $service), 503, 'Phone verification unavailable.');
        return 'https://verify.twilio.com/v2/Services/'.$service.'/'.$resource;
    }
}
