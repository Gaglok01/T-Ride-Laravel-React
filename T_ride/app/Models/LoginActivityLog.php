<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'user_type',
        'name',
        'email',
        'phone',
        'ip_address',
        'isp',
        'timezone',
        'country',
        'region',
        'city',
        'user_agent',
        'platform',
        'device_name',
        'app_version',
        'status',
        'failure_reason',
        'last_seen_at',
        'firebase_token_hash',
        'device_fingerprint_hash',
    ];
}
