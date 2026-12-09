<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'user_type',
        'event',
        'description',
        'reference_id',
        'reference_type',
        'ip_address',
        'platform',
        'app_version',
        'device_name',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];
}
