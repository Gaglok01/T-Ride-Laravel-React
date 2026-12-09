<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualBookingPayment extends Model
{
    protected $fillable = [
        'manual_booking_id',
        'amount',
        'currency',
        'payment_method',
        'payment_reference',
        'received_at',
        'recorded_by',
        'notes',
        'idempotency_key',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'received_at' => 'datetime',
    ];

    public function manualBooking(): BelongsTo
    {
        return $this->belongsTo(ManualBooking::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
