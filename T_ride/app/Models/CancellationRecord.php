<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CancellationRecord extends Model
{
    protected $fillable = [
        'service_type',
        'reference_id',
        'reference_code',
        'cancelled_by',
        'customer_id',
        'driver_id',
        'reason',
        'stage_at_cancel',
        'previous_status',
        'fee_amount',
        'driver_compensation',
        'platform_amount',
        'currency',
        'distance_to_pickup_meters',
        'charged',
        'charged_at',
        'cancelled_at',
        'metadata',
    ];

    protected $casts = [
        'fee_amount' => 'decimal:2',
        'driver_compensation' => 'decimal:2',
        'platform_amount' => 'decimal:2',
        'distance_to_pickup_meters' => 'decimal:2',
        'charged' => 'boolean',
        'charged_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'metadata' => 'array',
    ];
}
