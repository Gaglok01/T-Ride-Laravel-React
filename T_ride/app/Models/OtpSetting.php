<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OtpSetting extends Model
{
    protected $fillable = [
        'static_otp_enabled',
        'static_otp_code',
    ];

    protected $casts = [
        'static_otp_enabled' => 'boolean',
    ];

    public static function current(): self
    {
        return static::query()->firstOrCreate(
            ['id' => 1],
            [
                'static_otp_enabled' => true,
                'static_otp_code' => '1234',
            ]
        );
    }
}
