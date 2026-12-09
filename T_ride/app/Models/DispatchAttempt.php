<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispatchAttempt extends Model
{
    protected $fillable = [
        'order_type',
        'order_id',
        'driver_id',
        'attempt_number',
        'status',
        'responded_at',
        'cooldown_until',
    ];

    protected $casts = [
        'cooldown_until' => 'datetime',
        'responded_at' => 'datetime',
        'attempt_number' => 'integer',
    ];


    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class, 'order_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
