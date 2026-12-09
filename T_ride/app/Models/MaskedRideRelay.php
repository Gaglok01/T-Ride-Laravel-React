<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaskedRideRelay extends Model
{
    protected $table = 'masked_ride_relays';

    protected $fillable = [
        'ride_id',
        'rider_user_id',
        'driver_user_id',
        'relay_number',
        'status',
        'version',
        'expires_at',
        'revoked_at',
    ];

    protected $casts = [
        'ride_id' => 'integer',
        'rider_user_id' => 'integer',
        'driver_user_id' => 'integer',
        'version' => 'integer',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];
}
