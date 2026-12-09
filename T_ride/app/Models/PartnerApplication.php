<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerApplication extends Model
{
    protected $fillable = [
        'type',
        'name',
        'email',
        'phone',
        'company_name',
        'website',
        'city',
        'state',
        'country',
        'fleet_size',
        'message',
        'status',
        'review_notes',
        'reviewed_at',
        'reviewed_by',
        'user_id',
        'onboarding_completed_at',
        'metadata',
    ];

    protected $casts = [
        'fleet_size' => 'integer',
        'reviewed_at' => 'datetime',
        'metadata' => 'array',
    ];
}
