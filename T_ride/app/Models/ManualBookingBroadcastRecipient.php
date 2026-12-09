<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManualBookingBroadcastRecipient extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT = 'sent';
    public const STATUS_OPENED = 'opened';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_LOST = 'lost';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'broadcast_id',
        'driver_id',
        'external_driver_id',
        'name',
        'phone',
        'email',
        'token_hash',
        'token_expires_at',
        'status',
        'sms_sent_at',
        'email_sent_at',
        'opened_at',
        'accepted_at',
        'declined_at',
        'expired_at',
    ];

    protected $casts = [
        'token_expires_at' => 'datetime',
        'sms_sent_at' => 'datetime',
        'email_sent_at' => 'datetime',
        'opened_at' => 'datetime',
        'accepted_at' => 'datetime',
        'declined_at' => 'datetime',
        'expired_at' => 'datetime',
    ];

    public function broadcast()
    {
        return $this->belongsTo(
            ManualBookingBroadcast::class,
            'broadcast_id'
        );
    }

    public function driver()
    {
        return $this->belongsTo(Driver::class);
    }

    public function externalDriver()
    {
        return $this->belongsTo(ExternalDriver::class);
    }

    public function isRegisteredDriver(): bool
    {
        return !empty($this->driver_id);
    }

    public function isExternalDriver(): bool
    {
        return !empty($this->external_driver_id);
    }
}
