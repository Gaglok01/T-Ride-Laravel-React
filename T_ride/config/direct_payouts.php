<?php

return [
    'live_enabled' => env('TRIDE_DIRECT_PAYOUTS_LIVE', false),
    'pin_cashout_destination' => env('TRIDE_PIN_CASHOUT_DESTINATION', false),
    'live_cashout_pilot' => env('TRIDE_LIVE_CASHOUT_PILOT', false),
    'charge_funded_ride_pilot' => env('TRIDE_CHARGE_FUNDED_RIDE_PILOT', false),
];
