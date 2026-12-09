<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DriverWalletAccountService
{
    public function resolveOrCreate(User $driverUser): WalletAccount
    {
        return DB::transaction(function () use ($driverUser) {
            /*
             * Lock the user row so concurrent first-use requests for the
             * same driver cannot independently provision accounts.
             */
            $lockedUser = User::query()
                ->whereKey($driverUser->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = WalletAccount::query()
                ->where('user_id', $lockedUser->id)
                ->where(
                    'account_type',
                    WalletAccount::TYPE_DRIVER_EARNINGS
                )
                ->where('currency', 'USD')
                ->first();

            if ($existing) {
                return $existing;
            }

            /*
             * A driver earnings account must only be provisioned for a
             * user that is actually linked to a driver record.
             */
            $isDriver = DB::table('drivers')
                ->where('user_id', $lockedUser->id)
                ->exists();

            if (! $isDriver) {
                throw new RuntimeException(
                    'Driver earnings wallet requires a driver user.'
                );
            }

            return WalletAccount::query()->create([
                'user_id' => $lockedUser->id,
                'account_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
                'currency' => 'USD',
                'pending_balance' => '0.00',
                'available_balance' => '0.00',
                'reserved_balance' => '0.00',
                'debt_balance' => '0.00',
                'lifetime_earnings' => '0.00',
            ]);
        });
    }
}
