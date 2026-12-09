<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManualBookingBroadcast extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'manual_booking_id',
        'status',
        'filters',
        'created_by',
        'accepted_recipient_id',
        'sent_at',
        'closed_at',
    ];

    protected $casts = [
        'filters' => 'array',
        'sent_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function manualBooking()
    {
        return $this->belongsTo(ManualBooking::class);
    }

    public function recipients()
    {
        return $this->hasMany(
            ManualBookingBroadcastRecipient::class,
            'broadcast_id'
        );
    }

    public function acceptedRecipient()
    {
        return $this->belongsTo(
            ManualBookingBroadcastRecipient::class,
            'accepted_recipient_id'
        );
    }
}
