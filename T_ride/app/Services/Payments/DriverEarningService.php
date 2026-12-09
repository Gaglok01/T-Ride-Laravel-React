<?php

namespace App\Services\Payments;

use App\Jobs\FundRideEarning;
use App\Models\WalletAccount;
use Illuminate\Support\Facades\DB;

class DriverEarningService
{
    public function __construct(
        private WalletLedgerService $ledgerService,
    ) {
    }

    public function creditEarning(
        WalletAccount $account,
        string $amount,
        string $sourceType,
        string $sourceId,
        string $idempotencyKey,
        string $description,
        array $metadata = [],
    ): void {
        DB::transaction(function () use (
            $account,
            $amount,
            $sourceType,
            $sourceId,
            $idempotencyKey,
            $description,
            $metadata,
        ) {
            $lockedAccount = WalletAccount::query()
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            $alreadyProcessed = DB::table('wallet_transactions')
                ->where('wallet_account_id', $lockedAccount->id)
                ->where('idempotency_key', $idempotencyKey)
                ->exists();

            if ($alreadyProcessed) {
                return;
            }

            $debtBefore = $lockedAccount->debt_balance;

            $debtRecovery = '0.00';

            if (bccomp($debtBefore, '0.00', 2) > 0) {
                $debtRecovery = bccomp(
                    $amount,
                    $debtBefore,
                    2
                ) >= 0
                    ? $debtBefore
                    : $amount;
            }

            if (bccomp($debtRecovery, '0.00', 2) > 0) {
                $debtAfter = bcsub(
                    $debtBefore,
                    $debtRecovery,
                    2
                );

                DB::table('wallet_transactions')->insert([
                    'user_id' => $lockedAccount->user_id,
                    'wallet_account_id' => $lockedAccount->id,
                    'amount' => $debtRecovery,
                    'balance_before' => $debtBefore,
                    'balance_after' => $debtAfter,
                    'type' => 'debit',
                    'transaction_type' => 'debt_recovery',
                    'status' => 'completed',
                    'description' => 'Automatic debt recovery',
                    'currency' => $lockedAccount->currency,
                    'bucket' => 'debt',
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'idempotency_key' => $idempotencyKey
                        . ':debt-recovery',
                    'metadata' => json_encode(
                        $metadata,
                        JSON_THROW_ON_ERROR
                    ),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $lockedAccount->debt_balance = $debtAfter;
            }

            $lockedAccount->lifetime_earnings = bcadd(
                $lockedAccount->lifetime_earnings,
                $amount,
                2
            );

            $lockedAccount->save();

            $availableAmount = bcsub(
                $amount,
                $debtRecovery,
                2
            );

            if (bccomp($availableAmount, '0.00', 2) > 0) {
                $this->ledgerService->creditAvailable(
                    account: $lockedAccount,
                    amount: $availableAmount,
                    transactionType: 'driver_earning',
                    sourceType: $sourceType,
                    sourceId: $sourceId,
                    idempotencyKey: $idempotencyKey,
                    description: $description,
                    metadata: $metadata,
                );

                if (
                    config('direct_payouts.charge_funded_ride_pilot', false)
                    && $sourceType === 'ride'
                    && ($metadata['stripe_livemode'] ?? null) === true
                    && (int) ($metadata['driver_id'] ?? 0) === 35
                ) {
                    $charge = (string) ($metadata['provider_charge_id'] ?? '');
                    if (
                        preg_match('/\Ach_[A-Za-z0-9]+\z/', $charge) !== 1
                        || !ctype_digit($sourceId) || (int) $sourceId <= 0
                        || strtoupper((string) $lockedAccount->currency) !== 'USD'
                    ) {
                        throw new \RuntimeException('Verified ride charge is required for driver funding.');
                    }

                    $creditId = DB::table('wallet_transactions')
                        ->where('wallet_account_id', $lockedAccount->id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->where('type', 'credit')
                        ->where('transaction_type', 'driver_earning')
                        ->value('id');

                    if (!$creditId) {
                        throw new \RuntimeException('Driver earning ledger entry was not persisted.');
                    }

                    $fundingId = DB::table('ride_earning_fundings')->insertGetId([
                        'ride_id' => (int) $sourceId,
                        'wallet_transaction_id' => $creditId,
                        'driver_id' => 35,
                        'stripe_charge_id' => $charge,
                        'stripe_account_id' => 'acct_1UjAotPTYdOR7Uca',
                        'amount_cents' => (int) bcmul($availableAmount, '100', 0),
                        'currency' => 'USD',
                        'status' => 'pending_transfer',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    FundRideEarning::dispatch((int) $fundingId)->afterCommit();
                }

            }
        });
    }
}
