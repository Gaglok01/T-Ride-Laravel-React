<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CancellationPolicySetting extends Model
{
    protected $fillable = [
        'service_type',
        'enabled',
        'grace_period_seconds',
        'before_assignment_fee',
        'after_assignment_fee',
        'en_route_fee',
        'near_pickup_fee',
        'arrived_fee',
        'no_show_fee',
        'near_pickup_radius_meters',
        'no_show_wait_minutes',
        'minimum_fee',
        'maximum_fee',
        'driver_share_percent',
        'platform_share_percent',
        'charge_method',
        'waive_reasons',
        'driver_cancellation_penalty_enabled',
        'status',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'grace_period_seconds' => 'integer',

        'before_assignment_fee' => 'decimal:2',
        'after_assignment_fee' => 'decimal:2',
        'en_route_fee' => 'decimal:2',
        'near_pickup_fee' => 'decimal:2',
        'arrived_fee' => 'decimal:2',
        'no_show_fee' => 'decimal:2',

        'near_pickup_radius_meters' => 'integer',
        'no_show_wait_minutes' => 'integer',

        'minimum_fee' => 'decimal:2',
        'maximum_fee' => 'decimal:2',

        'driver_share_percent' => 'decimal:2',
        'platform_share_percent' => 'decimal:2',

        'waive_reasons' => 'array',

        'driver_cancellation_penalty_enabled' => 'boolean',
        'status' => 'boolean',
    ];

    public static function forService(string $serviceType): self
    {
        return static::firstOrCreate(
            ['service_type' => strtolower(trim($serviceType))],
            [
                'enabled' => true,
                'grace_period_seconds' => 120,
                'before_assignment_fee' => 0,
                'after_assignment_fee' => 0,
                'en_route_fee' => 5,
                'near_pickup_fee' => 7,
                'arrived_fee' => 8,
                'no_show_fee' => 10,
                'near_pickup_radius_meters' => 150,
                'no_show_wait_minutes' => 5,
                'minimum_fee' => 0,
                'maximum_fee' => 50,
                'driver_share_percent' => 80,
                'platform_share_percent' => 20,
                'charge_method' => 'flat',
                'waive_reasons' => [
                    'driver_issue',
                    'duplicate_request',
                    'system_error',
                ],
                'driver_cancellation_penalty_enabled' => true,
                'status' => true,
            ]
        );
    }
}
