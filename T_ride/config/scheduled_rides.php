<?php

return [
    // Keep disabled until C2 and integration tests pass.
    'enabled' => true,

    // Independent safety gate for the release engine.
    'release_enabled' => true,

    'dispatch_lead_minutes' => 15,
    'minimum_advance_minutes' => 30,
    'maximum_advance_days' => 30,
];
