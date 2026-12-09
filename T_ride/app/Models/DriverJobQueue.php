<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DriverJobQueue extends Model
{
    protected $fillable = [
        'driver_id',
        'ride_id',
        'order_type',
        'status',
        'position',
        'offered_at',
        'responded_at',
        'activated_at',
    ];

    protected $casts = [
        'offered_at' => 'datetime',
        'responded_at' => 'datetime',
        'activated_at' => 'datetime',
    ];

    public function driver()
    {
        return $this->belongsTo(Driver::class);
    }

    public function ride()
    {
        return $this->belongsTo(Ride::class);
    }
}
