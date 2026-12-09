<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalDriverSettlement extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_TRANSFER_CREATED = 'transfer_created';
    public const STATUS_PAYOUT_CREATED = 'payout_created';
    public const STATUS_POSTED = 'posted';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'manual_booking_id',
        'external_driver_id',
        'amount',
        'currency',
        'stripe_mode',
        'status',
        'stripe_account_id',
        'idempotency_key',
        'stripe_transfer_id',
        'stripe_payout_id',
        'payout_method',
        'transfer_created_at',
        'payout_created_at',
        'posted_at',
        'failed_at',
        'last_error',
        'attempt_count',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transfer_created_at' => 'datetime',
        'payout_created_at' => 'datetime',
        'posted_at' => 'datetime',
        'failed_at' => 'datetime',
        'attempt_count' => 'integer',
    ];

    public function manualBooking(): BelongsTo
    {
        return $this->belongsTo(
            ManualBooking::class
        );
    }

    public function externalDriver(): BelongsTo
    {
        return $this->belongsTo(
            ExternalDriver::class
        );
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }
}
