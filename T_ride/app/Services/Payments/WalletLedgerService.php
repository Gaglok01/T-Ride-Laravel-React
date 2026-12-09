<?php

namespace App\Services\Payments;

use App\Models\WalletAccount;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

class WalletLedgerService
{
    /**
     * Atomically move driver funds from available to reserved.
     *
     * A cashout request must never destroy money when it is created.
     * The amount remains owned by the driver, but becomes unavailable
     * for a second withdrawal until the payout is completed or released.
     */
    public function reserveAvailable(
        WalletAccount $account,
        string $amount,
        string $transactionType,
        string $sourceType,
        string $sourceId,
        string $idempotencyKey,
        string $description,
        array $metadata = [],
    ): stdClass {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
            throw new InvalidArgumentException(
                'Reserve amount must be a valid USD amount with at most 2 decimal places'
            );
        }

        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidArgumentException(
                'Reserve amount must be greater than zero'
            );
        }

        return DB::transaction(function () use (
            $account,
            $amount,
            $transactionType,
            $sourceType,
            $sourceId,
            $idempotencyKey,
            $description,
            $metadata,
        ) {
            $existing = DB::table('wallet_transactions')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            $lockedAccount = WalletAccount::query()
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = DB::table('wallet_transactions')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            if (bccomp(
                $lockedAccount->available_balance,
                $amount,
                2
            ) < 0) {
                throw new InvalidArgumentException(
                    'Insufficient available balance'
                );
            }

            $availableBefore = $lockedAccount->available_balance;
            $availableAfter = bcsub($availableBefore, $amount, 2);

            $reservedBefore = $lockedAccount->reserved_balance;
            $reservedAfter = bcadd($reservedBefore, $amount, 2);

            /*
             * Ledger amount/balance pair describes the AVAILABLE bucket.
             * The corresponding reserved-bucket values are retained in
             * metadata so the entire movement remains auditable.
             */
            $ledgerMetadata = array_merge($metadata, [
                'available_before' => $availableBefore,
                'available_after' => $availableAfter,
                'reserved_before' => $reservedBefore,
                'reserved_after' => $reservedAfter,
            ]);

            $ledgerId = DB::table('wallet_transactions')->insertGetId([
                'user_id' => $lockedAccount->user_id,
                'wallet_account_id' => $lockedAccount->id,
                'amount' => $amount,
                'balance_before' => $availableBefore,
                'balance_after' => $availableAfter,
                'type' => 'debit',
                'transaction_type' => $transactionType,
                'status' => 'pending',
                'description' => $description,
                'currency' => $lockedAccount->currency,
                'bucket' => 'available',
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'idempotency_key' => $idempotencyKey,
                'metadata' => json_encode(
                    $ledgerMetadata,
                    JSON_THROW_ON_ERROR
                ),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $lockedAccount->available_balance = $availableAfter;
            $lockedAccount->reserved_balance = $reservedAfter;
            $lockedAccount->save();

            return DB::table('wallet_transactions')
                ->where('id', $ledgerId)
                ->first();
        });
    }

    /**
     * Return a failed/rejected cashout reservation to available balance.
     */
    public function releaseReserved(
        WalletAccount $account,
        string $amount,
        string $sourceType,
        string $sourceId,
        string $idempotencyKey,
        string $description,
        array $metadata = [],
    ): stdClass {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
            throw new InvalidArgumentException(
                'Release amount must be a valid USD amount with at most 2 decimal places'
            );
        }

        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidArgumentException(
                'Release amount must be greater than zero'
            );
        }

        return DB::transaction(function () use (
            $account,
            $amount,
            $sourceType,
            $sourceId,
            $idempotencyKey,
            $description,
            $metadata,
        ) {
            $existing = DB::table('wallet_transactions')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            $lockedAccount = WalletAccount::query()
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = DB::table('wallet_transactions')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            if (bccomp($lockedAccount->reserved_balance, $amount, 2) < 0) {
                throw new InvalidArgumentException(
                    'Insufficient reserved balance'
                );
            }

            $reservedBefore = $lockedAccount->reserved_balance;
            $reservedAfter = bcsub($reservedBefore, $amount, 2);

            $availableBefore = $lockedAccount->available_balance;
            $availableAfter = bcadd($availableBefore, $amount, 2);

            $ledgerMetadata = array_merge($metadata, [
                'reserved_before' => $reservedBefore,
                'reserved_after' => $reservedAfter,
                'available_before' => $availableBefore,
                'available_after' => $availableAfter,
            ]);

            $ledgerId = DB::table('wallet_transactions')->insertGetId([
                'user_id' => $lockedAccount->user_id,
                'wallet_account_id' => $lockedAccount->id,
                'amount' => $amount,
                'balance_before' => $reservedBefore,
                'balance_after' => $reservedAfter,
                'type' => 'credit',
                'transaction_type' => 'cashout_release',
                'status' => 'completed',
                'description' => $description,
                'currency' => $lockedAccount->currency,
                'bucket' => 'reserved',
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'idempotency_key' => $idempotencyKey,
                'metadata' => json_encode(
                    $ledgerMetadata,
                    JSON_THROW_ON_ERROR
                ),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $lockedAccount->reserved_balance = $reservedAfter;
            $lockedAccount->available_balance = $availableAfter;
            $lockedAccount->save();

            return DB::table('wallet_transactions')
                ->where('id', $ledgerId)
                ->first();
        });
    }

    /**
     * Permanently settle a successful payout from reserved balance.
     */
    public function settleReserved(
        WalletAccount $account,
        string $amount,
        string $sourceType,
        string $sourceId,
        string $idempotencyKey,
        string $description,
        array $metadata = [],
    ): stdClass {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
            throw new InvalidArgumentException(
                'Settlement amount must be a valid USD amount with at most 2 decimal places'
            );
        }

        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidArgumentException(
                'Settlement amount must be greater than zero'
            );
        }

        return DB::transaction(function () use (
            $account,
            $amount,
            $sourceType,
            $sourceId,
            $idempotencyKey,
            $description,
            $metadata,
        ) {
            $existing = DB::table('wallet_transactions')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            $lockedAccount = WalletAccount::query()
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = DB::table('wallet_transactions')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            if (bccomp($lockedAccount->reserved_balance, $amount, 2) < 0) {
                throw new InvalidArgumentException(
                    'Insufficient reserved balance'
                );
            }

            $reservedBefore = $lockedAccount->reserved_balance;
            $reservedAfter = bcsub($reservedBefore, $amount, 2);

            $ledgerMetadata = array_merge($metadata, [
                'reserved_before' => $reservedBefore,
                'reserved_after' => $reservedAfter,
            ]);

            $ledgerId = DB::table('wallet_transactions')->insertGetId([
                'user_id' => $lockedAccount->user_id,
                'wallet_account_id' => $lockedAccount->id,
                'amount' => $amount,
                'balance_before' => $reservedBefore,
                'balance_after' => $reservedAfter,
                'type' => 'debit',
                'transaction_type' => 'cashout_settlement',
                'status' => 'completed',
                'description' => $description,
                'currency' => $lockedAccount->currency,
                'bucket' => 'reserved',
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'idempotency_key' => $idempotencyKey,
                'metadata' => json_encode(
                    $ledgerMetadata,
                    JSON_THROW_ON_ERROR
                ),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $lockedAccount->reserved_balance = $reservedAfter;
            $lockedAccount->save();

            return DB::table('wallet_transactions')
                ->where('id', $ledgerId)
                ->first();
        });
    }

    public function creditAvailable(
        WalletAccount $account,
        string $amount,
        string $transactionType,
        string $sourceType,
        string $sourceId,
        string $idempotencyKey,
        string $description,
        array $metadata = [],
    ): stdClass {
        if (! preg_match('/^-?\\d+(?:\\.\\d{1,2})?$/D', $amount)) {
            throw new InvalidArgumentException(
                'Credit amount must be a valid USD amount with at most 2 decimal places'
            );
        }

        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidArgumentException(
                'Credit amount must be greater than zero'
            );
        }

        return DB::transaction(function () use (
            $account,
            $amount,
            $transactionType,
            $sourceType,
            $sourceId,
            $idempotencyKey,
            $description,
            $metadata,
        ) {
            $existing = DB::table('wallet_transactions')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            $lockedAccount = WalletAccount::query()
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * Re-check after acquiring the account lock.
             * A concurrent request may have completed while this
             * request was waiting for the lock.
             */
            $existing = DB::table('wallet_transactions')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            $balanceBefore = $lockedAccount->available_balance;
            $balanceAfter = bcadd($balanceBefore, $amount, 2);

            $ledgerId = DB::table('wallet_transactions')->insertGetId([
                'user_id' => $lockedAccount->user_id,
                'wallet_account_id' => $lockedAccount->id,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'type' => 'credit',
                'transaction_type' => $transactionType,
                'status' => 'completed',
                'description' => $description,
                'currency' => $lockedAccount->currency,
                'bucket' => 'available',
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'idempotency_key' => $idempotencyKey,
                'metadata' => json_encode(
                    $metadata,
                    JSON_THROW_ON_ERROR
                ),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $lockedAccount->available_balance = $balanceAfter;
            $lockedAccount->save();

            return DB::table('wallet_transactions')
                ->where('id', $ledgerId)
                ->first();
        });
    }
}
