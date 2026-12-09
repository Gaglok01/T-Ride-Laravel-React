<?php

return [
    /*
     * T-Ride masked communications.
     *
     * All forwarding remains disabled by default.
     * Do not enable without verified webhook signatures,
     * ride-scoped routing and integration tests.
     */

    'enabled' => env('MASKED_RELAY_ENABLED', false),
    'voice_number' => env('MASKED_RELAY_VOICE_NUMBER', '+12483273493'),

    'voice_enabled' => env(
        'MASKED_RELAY_VOICE_ENABLED',
        false
    ),

    'sms_enabled' => env(
        'MASKED_RELAY_SMS_ENABLED',
        false
    ),

    /*
     * Independent production safety switches.
     *
     * Both remain OFF unless explicitly enabled
     * after security and integration validation.
     */

    'live_dial_enabled' => env(
        'MASKED_RELAY_LIVE_DIAL_ENABLED',
        false
    ),

    'lifecycle_observer_enabled' => env(
        'MASKED_RELAY_LIFECYCLE_OBSERVER_ENABLED',
        false
    ),

    'reservation_ttl_seconds' => (int) env(
        'MASKED_RELAY_TTL_SECONDS',
        3600
    ),
];
