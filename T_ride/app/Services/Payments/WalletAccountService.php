<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Models\WalletAccount;
use InvalidArgumentException;

class WalletAccountService
{
    public function getOrCreate(
        User $user,
        string $accountType,
        string $currency = 'USD'
    ): WalletAccount {
        $allowedTypes = [
            WalletAccount::TYPE_RIDER_WALLET,
            WalletAccount::TYPE_DRIVER_EARNINGS,
        ];

        if (! in_array($accountType, $allowedTypes, true)) {
            throw new InvalidArgumentException(
                "Unsupported wallet account type: {$accountType}"
            );
        }

        $currency = strtoupper($currency);

        if ($currency !== 'USD') {
            throw new InvalidArgumentException(
                "Unsupported wallet currency: {$currency}"
            );
        }

        return WalletAccount::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'account_type' => $accountType,
                'currency' => $currency,
            ],
            [
                'pending_balance' => 0,
                'available_balance' => 0,
                'reserved_balance' => 0,
                'debt_balance' => 0,
                'lifetime_earnings' => 0,
            ]
        );
    }
}
