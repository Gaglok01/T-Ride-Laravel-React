<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RentalOwnerProfile extends Model
{
    protected $fillable = [
        'user_id',
        'business_name',
        'phone',
        'city',
        'state',
        'verification_status',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(
            RentableItem::class,
            'owner_id',
            'user_id'
        );
    }
}
