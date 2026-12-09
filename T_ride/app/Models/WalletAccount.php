<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletAccount extends Model
{
    public const TYPE_RIDER_WALLET = 'rider_wallet';
    public const TYPE_DRIVER_EARNINGS = 'driver_earnings';

    protected $fillable = [
        'user_id',
        'account_type',
        'currency',
        'pending_balance',
        'available_balance',
        'reserved_balance',
        'debt_balance',
        'lifetime_earnings',
    ];

    protected $casts = [
        'pending_balance' => 'decimal:2',
        'available_balance' => 'decimal:2',
        'reserved_balance' => 'decimal:2',
        'debt_balance' => 'decimal:2',
        'lifetime_earnings' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
