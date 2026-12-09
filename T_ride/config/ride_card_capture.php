<?php

return [
    'enabled' => env('TRIDE_LIVE_RIDE_CAPTURE', false),
    'pilot_rider_id' => 78,
    'stripe_secret' => env('TRIDE_RIDE_STRIPE_LIVE_SECRET'),
    'stripe_key' => env('TRIDE_RIDE_STRIPE_LIVE_KEY'),
];
