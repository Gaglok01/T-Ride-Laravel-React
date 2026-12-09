<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WithdrawalRequest extends Model
{
    protected $fillable = [
        'user_id',
        'wallet_account_id',
        'driver_id',
        'amount',
        'currency',
        'stripe_account_id',
        'stripe_transfer_id',
        'stripe_payout_id',
        'stripe_destination_id',
        'payout_method',
        'payout_fee',
        'payout_net_amount',
        'payout_created_at',
        'payout_arrival_at',

        // Legacy fields kept temporarily for backward compatibility.
        'payment_method',
        'account_number',
        'iban',

        'status',
        'failure_code',
        'failure_message',
        'reserved_at',
        'processing_at',
        'paid_at',
        'failed_at',
        'released_at',
        'admin_notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payout_fee' => 'decimal:2',
        'payout_net_amount' => 'decimal:2',
        'reserved_at' => 'datetime',
        'processing_at' => 'datetime',
        'payout_created_at' => 'datetime',
        'payout_arrival_at' => 'datetime',
        'paid_at' => 'datetime',
        'failed_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function walletAccount(): BelongsTo
    {
        return $this->belongsTo(WalletAccount::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
