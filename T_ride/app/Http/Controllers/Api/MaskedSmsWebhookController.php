<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MaskedTransactionalRelayRoutingService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Twilio\Security\RequestValidator;

class MaskedSmsWebhookController extends Controller
{
    public function handle(
        Request $request,
        MaskedTransactionalRelayRoutingService $routing
    ): Response {
        $token = (string) config('services.twilio.auth_token', '');

        if ($token === '') {
            return response('Unavailable', 503);
        }

        $signature = (string) $request->header(
            'X-Twilio-Signature',
            ''
        );

        if ($signature === '') {
            return response('Forbidden', 403);
        }

        $validator = new RequestValidator($token);

        if (!$validator->validate(
            $signature,
            $request->fullUrl(),
            $request->post()
        )) {
            return response('Forbidden', 403);
        }

        $empty = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Response></Response>';

        $optOutType = strtoupper((string) $request->input('OptOutType', ''));

        if ($optOutType !== '') {
            $from = (string) $request->input('From', '');
            $key = (string) config('app.key');

            if (
                $optOutType === 'STOP' &&
                $request->input('MessagingServiceSid') === 'MGfbfb72edcedb0e142fe44561b267010c' &&
                $request->input('To') === '+12483273493' &&
                $key !== '' &&
                preg_match('/^\+1[2-9][0-9]{9}$/D', $from)
            ) {
                \Illuminate\Support\Facades\DB::table('masked_ride_sms_consents')
                    ->where('phone_fingerprint', hash_hmac('sha256', substr($from, 1), $key))
                    ->whereNull('revoked_at')
                    ->update([
                        'revoked_at' => now(),
                        'updated_at' => now(),
                    ]);
            }

            return response($empty, 200)
                ->header('Content-Type', 'text/xml; charset=UTF-8');
        }

        if (
            !config('masked_relay.enabled', false) ||
            !config('masked_relay.sms_enabled', false)
        ) {
            return response($empty, 200)
                ->header('Content-Type', 'text/xml; charset=UTF-8');
        }

        $from = (string) $request->input('From', '');
        $to = (string) $request->input('To', '');

        $resolved = $routing->resolve($from, $to, 'sms');

        if (!is_array($resolved) || !$this->participantsConsented($resolved, $from)) {
            return response($empty, 200)
                ->header('Content-Type', 'text/xml; charset=UTF-8');
        }

        if (config('masked_relay.sms_live_forwarding_enabled', false)) {
            $this->forwardOnce($request, $resolved, $from, $to, $token);
        }

        return response($empty, 200)
            ->header('Content-Type', 'text/xml; charset=UTF-8');
    }

    private function forwardOnce(
        Request $request,
        array $resolved,
        string $from,
        string $to,
        string $token
    ): void {
        $accountSid = (string) config('services.twilio.sid');
        $serviceSid = 'MGfbfb72edcedb0e142fe44561b267010c';
        $relay = '+12483273493';
        $inboundSid = (string) $request->input('MessageSid', '');
        $body = trim((string) $request->input('Body', ''));

        if (
            $accountSid === '' ||
            $request->input('AccountSid') !== $accountSid ||
            $request->input('MessagingServiceSid') !== $serviceSid ||
            $to !== $relay ||
            !preg_match('/^SM[a-fA-F0-9]{32}$/D', $inboundSid) ||
            (string) $request->input('NumMedia', '') !== '0' ||
            $body === '' ||
            mb_strlen($body) > 500 ||
            in_array(strtoupper($body), [
                'STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT',
                'OPTOUT', 'REVOKE', 'START', 'YES', 'UNSTOP', 'HELP', 'INFO',
            ], true)
        ) {
            return;
        }

        $db = app('db');
        $deliveries = $db->table('masked_ride_sms_deliveries');
        $created = $deliveries->insertOrIgnore([
            'inbound_message_sid' => $inboundSid,
            'ride_id' => (int) $resolved['ride_id'],
            'status' => 'reserved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($created !== 1) {
            return;
        }

        // Recheck the route and consent immediately before the external call.
        $current = app(\App\Services\MaskedTransactionalRelayRoutingService::class)
            ->resolve($from, $to, 'sms');

        $delivery = $db->table('masked_ride_sms_deliveries')
            ->where('inbound_message_sid', $inboundSid);

        if ($current !== $resolved || !$this->participantsConsented($resolved, $from)) {
            $delivery->update(['status' => 'blocked', 'updated_at' => now()]);
            return;
        }

        $role = $resolved['sender_role'];
        try {
            $twilio = new \Twilio\Rest\Client($accountSid, $token);
            $outbound = $twilio->messages->create($resolved['recipient_number'], [
                'from' => $relay,
                'messagingServiceSid' => $serviceSid,
                'body' => "T-Ride ride message from your {$role}: {$body}",
            ]);
        } catch (\Twilio\Exceptions\RestException $error) {
            $delivery->update(['status' => 'send_error', 'updated_at' => now()]);
            \Illuminate\Support\Facades\Log::warning('Masked SMS send failed', [
                'ride_id' => (int) $resolved['ride_id'],
                'provider_code' => $error->getCode(),
            ]);
            return;
        }

        $delivery->update([
            'status' => 'submitted',
            'outbound_message_sid' => (string) $outbound->sid,
            'updated_at' => now(),
        ]);
    }

    private function participantsConsented(array $resolved, string $from): bool
    {
        $role = $resolved['sender_role'] ?? null;
        $recipient = $resolved['recipient_number'] ?? null;
        if (!in_array($role, ['rider', 'driver'], true) || !is_string($recipient)) {
            return false;
        }

        $riderNumber = $role === 'rider' ? $from : $recipient;
        $driverNumber = $role === 'driver' ? $from : $recipient;
        if (
            !preg_match('/^\+1[2-9][0-9]{9}$/D', $riderNumber) ||
            !preg_match('/^\+1[2-9][0-9]{9}$/D', $driverNumber) ||
            $riderNumber === $driverNumber
        ) {
            return false;
        }

        $key = (string) config('app.key');
        if ($key === '') {
            return false;
        }

        $ride = \App\Models\Ride::query()
            ->with('driver')
            ->find($resolved['ride_id'] ?? null);
        if (
            !$ride ||
            !in_array(strtolower((string) $ride->status), [
                'assigned', 'accepted', 'arrived', 'started', 'in_progress',
            ], true)
        ) {
            return false;
        }

        $riderId = (int) $ride->rider_id;
        $driverId = (int) ($ride->driver?->user_id ?? 0);
        if ($riderId <= 0 || $driverId <= 0 || $riderId === $driverId) {
            return false;
        }

        $phones = app(\App\Services\MaskedParticipantPhoneProvider::class)
            ->getPhones($riderId, $driverId);
        if (($phones['rider'] ?? null) !== $riderNumber ||
            ($phones['driver'] ?? null) !== $driverNumber) {
            return false;
        }

        return \Illuminate\Support\Facades\DB::table('masked_ride_sms_consents')
            ->where('policy_version', '2026-12-v1')
            ->whereNull('revoked_at')
            ->where(function ($query) use ($riderId, $driverId, $riderNumber, $driverNumber, $key) {
                $query->where(function ($row) use ($riderId, $riderNumber, $key) {
                    $row->where('user_id', $riderId)
                        ->where('phone_fingerprint', hash_hmac('sha256', substr($riderNumber, 1), $key));
                })->orWhere(function ($row) use ($driverId, $driverNumber, $key) {
                    $row->where('user_id', $driverId)
                        ->where('phone_fingerprint', hash_hmac('sha256', substr($driverNumber, 1), $key));
                });
            })
            ->count() === 2;
    }
}
