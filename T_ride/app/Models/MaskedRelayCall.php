<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaskedRelayCall extends Model
{
    protected $table = 'masked_relay_calls';

    protected $fillable = [
        'ride_id',
        'relay_generation',
        'parent_call_sid',
        'child_call_sid',
        'status',
        'direction',
        'connected_at',
        'ended_at',
        'termination_requested_at',
        'termination_confirmed_at',
    ];

    protected $casts = [
        'ride_id' => 'integer',
        'relay_generation' => 'integer',
        'connected_at' => 'datetime',
        'ended_at' => 'datetime',
        'termination_requested_at' => 'datetime',
        'termination_confirmed_at' => 'datetime',
    ];
}
