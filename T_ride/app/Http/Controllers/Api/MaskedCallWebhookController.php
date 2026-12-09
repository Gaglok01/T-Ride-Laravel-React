<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MaskedTransactionalVoiceCallService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Twilio\Security\RequestValidator;

class MaskedCallWebhookController extends Controller
{
    public function handle(
        Request $request,
        MaskedTransactionalVoiceCallService $voice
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

        $reject = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Response><Reject reason="rejected"/></Response>';

        if (
            !config('masked_relay.enabled', false) ||
            !config('masked_relay.voice_enabled', false)
        ) {
            return response($reject, 200)
                ->header('Content-Type', 'text/xml; charset=UTF-8');
        }

        $from = (string) $request->input('From', '');
        $to = (string) $request->input('To', '');

        // PM24B: Only accept calls to our configured Twilio relay.
        $configuredRelay = (string) config('masked_relay.voice_number', '');
        $configuredSid = (string) config('services.twilio.sid', '');
        $incomingSid = (string) $request->input('AccountSid', '');

        if (
            $configuredRelay === '' ||
            $configuredSid === '' ||
            $incomingSid === '' ||
            !hash_equals($configuredRelay, $to) ||
            !hash_equals($configuredSid, $incomingSid)
        ) {
            return response($reject, 200)
                ->header('Content-Type', 'text/xml; charset=UTF-8');
        }

        // Independent kill switch: do not register a CallSid when OFF.
        if (!config('masked_relay.live_dial_enabled', false)) {
            return response($reject, 200)
                ->header('Content-Type', 'text/xml; charset=UTF-8');
        }

        $callSid = (string) $request->input('CallSid', '');

        if (preg_match('/^CA[a-fA-F0-9]{32}$/D', $callSid) !== 1) {
            return response($reject, 200)
                ->header('Content-Type', 'text/xml; charset=UTF-8');
        }

        $resolved = $voice->authorizeAndRegister(
            $from,
            $to,
            $callSid
        );

        if (!is_array($resolved)) {
            return response($reject, 200)
                ->header('Content-Type', 'text/xml; charset=UTF-8');
        }

        $recipient = (string) ($resolved['recipient_number'] ?? '');
        $relay = (string) ($resolved['relay_number'] ?? '');

        if (
            !preg_match('/^\\+[1-9][0-9]{1,14}$/D', $recipient) ||
            !hash_equals($configuredRelay, $relay) ||
            $recipient === $relay ||
            $recipient === $from
        ) {
            return response($reject, 200)
                ->header('Content-Type', 'text/xml; charset=UTF-8');
        }

        $twiml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Response><Dial callerId="'
            . htmlspecialchars($relay, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            . '"><Number>'
            . htmlspecialchars($recipient, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            . '</Number></Dial></Response>';

        return response($twiml, 200)
            ->header('Content-Type', 'text/xml; charset=UTF-8');
    }
}
