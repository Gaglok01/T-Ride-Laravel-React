<?php

namespace App\Services\Payments;

use App\Models\CashoutSetting;
use App\Models\Driver;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class DriverCashoutService
{
    public function __construct(
        private readonly WalletAccountService $walletAccounts,
        private readonly WalletLedgerService $ledger,
        private readonly StripeConnectService $stripeConnect,
    ) {}

    /**
     * Create a cashout request and reserve the driver's funds.
     *
     * No money is sent to Stripe here.
     */
    public function quoteCashout(string $amount, string $currency, string $payoutMethod): array
    {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
            throw new InvalidArgumentException(
                'Cashout amount must be a valid amount with at most 2 decimal places.'
            );
        }

        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new InvalidArgumentException(
                'Cashout amount must be greater than zero.'
            );
        }

        $currency = strtoupper($currency);

        $payoutMethod = strtolower(trim($payoutMethod));

        if (! in_array(
            $payoutMethod,
            ['standard', 'instant'],
            true
        )) {
            throw new InvalidArgumentException(
                "Unsupported payout method: {$payoutMethod}"
            );
        }

        if ($currency !== 'USD') {
            throw new InvalidArgumentException(
                "Unsupported cashout currency: {$currency}"
            );
        }

        /*
         * Cashout policy is authoritative on the server.
         *
         * The mobile app may request a payout method, but it cannot
         * override availability, limits, or fees configured by admin.
         *
         * The calculated fee and net amount are snapshotted onto the
         * withdrawal so later admin changes cannot alter an already
         * accepted cashout.
         */
        $settings = CashoutSetting::current();

        if ($payoutMethod === 'standard' &&
            ! $settings->standard_enabled) {
            throw new InvalidArgumentException(
                'Standard cashout is currently unavailable.'
            );
        }

        if ($payoutMethod === 'instant' &&
            ! $settings->instant_enabled) {
            throw new InvalidArgumentException(
                'Instant cashout is currently unavailable.'
            );
        }

        if (bccomp(
            $amount,
            (string) $settings->minimum_cashout,
            2
        ) < 0) {
            throw new InvalidArgumentException(
                'Cashout amount is below the minimum allowed.'
            );
        }

        if ($settings->maximum_cashout !== null &&
            bccomp(
                $amount,
                (string) $settings->maximum_cashout,
                2
            ) > 0) {
            throw new InvalidArgumentException(
                'Cashout amount exceeds the maximum allowed.'
            );
        }

        if ($payoutMethod === 'instant') {
            $feePercent = (string) $settings->instant_fee_percent;
            $feeFixed = (string) $settings->instant_fee_fixed;
        } else {
            $feePercent = (string) $settings->standard_fee_percent;
            $feeFixed = (string) $settings->standard_fee_fixed;
        }

        /*
         * percentage fields are stored as human percentages:
         *
         * 1.5000 = 1.5%
         *
         * Use BCMath throughout so money never passes through binary
         * floating-point arithmetic.
         */
        $percentageFee = bcdiv(
            bcmul($amount, $feePercent, 6),
            '100',
            6
        );

        $payoutFee = bcadd(
            $percentageFee,
            $feeFixed,
            6
        );

        /*
         * Monetary values sent to Stripe and persisted on the
         * withdrawal are cents, so round the computed fee to 2
         * decimal places using decimal half-up rounding.
         */
        $payoutFee = bcadd($payoutFee, '0.005', 3);
        $payoutFee = bcdiv($payoutFee, '1', 2);

        if ($payoutMethod === 'instant') {
            if (bccomp(
                $payoutFee,
                (string) $settings->instant_fee_minimum,
                2
            ) < 0) {
                $payoutFee = (string) $settings->instant_fee_minimum;
            }

            if ($settings->instant_fee_maximum !== null &&
                bccomp(
                    $payoutFee,
                    (string) $settings->instant_fee_maximum,
                    2
                ) > 0) {
                $payoutFee = (string) $settings->instant_fee_maximum;
            }
        }

        $payoutFee = number_format(
            (float) $payoutFee,
            2,
            '.',
            ''
        );

        if (bccomp($payoutFee, $amount, 2) >= 0) {
            throw new InvalidArgumentException(
                'Cashout fee must be less than the cashout amount.'
            );
        }

        $payoutNetAmount = bcsub(
            $amount,
            $payoutFee,
            2
        );

        return [
            'amount' => bcadd($amount, '0.00', 2),
            'currency' => $currency,
            'payout_method' => $payoutMethod,
            'payout_fee' => $payoutFee,
            'payout_net_amount' => $payoutNetAmount,
        ];
    }

    public function request(
        User $user,
        string $amount,
        string $currency = 'USD',
        string $payoutMethod = 'standard',
    ): WithdrawalRequest {
        $quote = $this->quoteCashout($amount, $currency, $payoutMethod);
        $amount = $quote['amount'];
        $currency = $quote['currency'];
        $payoutMethod = $quote['payout_method'];
        $payoutFee = $quote['payout_fee'];
        $payoutNetAmount = $quote['payout_net_amount'];

        $driver = Driver::query()
            ->where('user_id', $user->id)
            ->first();

        if (! $driver) {
            throw new RuntimeException(
                'Only a registered driver can request a driver cashout.'
            );
        }

        $livePilot = (int) $driver->id === 35 &&
            config('direct_payouts.live_cashout_pilot', false);
        if ($livePilot) {
            $available = $this->stripeConnect->livePilotCashoutOptions($driver, true);
            $selected = collect($available['options'])->firstWhere('method', $payoutMethod);
            $destination = $selected['destination_id'] ?? null;
            if (!$available['payouts_enabled'] || !is_string($destination) ||
                !preg_match('/\A(?:ba|card)_[A-Za-z0-9]+\z/', $destination)) {
                throw new RuntimeException('No eligible live payout destination is available.');
            }

            $stripeAccountId = 'acct_1UjAotPTYdOR7Uca';
        } else {
            /*
             * Refresh Stripe state before trusting our cached database flags.
             */
            if (! $driver->stripe_account_id) {
                throw new RuntimeException(
                    'Complete payout setup before requesting a cashout.'
                );
            }

            $this->stripeConnect->refreshAccountStatus($driver);

            $driver->refresh();

            if (! $driver->stripe_details_submitted) {
                throw new RuntimeException(
                    'Stripe payout setup is incomplete.'
                );
            }

            if (! $driver->stripe_payouts_enabled) {
                throw new RuntimeException(
                    'Stripe payouts are not enabled for this driver.'
                );
            }

            $destination = null;
            if ((int) $driver->id === 35 && config('direct_payouts.pin_cashout_destination', false)) {
                $available = $this->stripeConnect->currentCashoutOptions($driver, true);
                $selected = collect($available['options'])->firstWhere('method', $payoutMethod);
                $destination = $selected['destination_id'] ?? null;
                if (! is_string($destination) || ! preg_match('/\A(?:ba|card)_[a-zA-Z0-9]+\z/', $destination)) {
                    throw new \RuntimeException('No eligible default payout destination is available.');
                }
            }

            $stripeAccountId = $driver->stripe_account_id;
        }

        $account = $this->walletAccounts->getOrCreate(
            $user,
            WalletAccount::TYPE_DRIVER_EARNINGS,
            $currency,
        );

        return DB::transaction(function () use (
            $user,
            $driver,
            $account,
            $amount,
            $currency,
            $payoutMethod,
            $payoutFee,
            $payoutNetAmount,
            $destination,
            $stripeAccountId,
            $livePilot,
        ) {
            $connectedBalance = $livePilot
                && config('direct_payouts.charge_funded_ride_pilot', false);

            if ($connectedBalance) {
                if (bccomp((string) $payoutFee, '0.00', 2) !== 0) {
                    throw new RuntimeException('This payout method is not enabled for charge-funded pilot withdrawals.');
                }

                WalletAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            }

            if ($livePilot) {
                WalletAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                $availableLive = '0.00';
                $hasLiveCredit = false;
                $entries = DB::table('wallet_transactions')
                    ->where('wallet_account_id', $account->id)
                    ->where('bucket', 'available')
                    ->orderBy('id')
                    ->cursor();

                foreach ($entries as $entry) {
                    if ($entry->type === 'debit' && $hasLiveCredit) {
                        $availableLive = bcsub($availableLive, (string) $entry->amount, 2);
                    } elseif ($entry->type === 'credit' && $entry->status === 'completed' &&
                        $entry->transaction_type === 'cashout_fee_refund') {
                        $metadata = json_decode((string) $entry->metadata, true);
                        $refundId = (int) ($metadata['withdrawal_id'] ?? 0);
                        if ($refundId <= 0 ||
                            ($metadata['requested_method'] ?? null) !== 'instant' ||
                            ($metadata['actual_method'] ?? null) !== 'standard' ||
                            $entry->source_type !== 'withdrawal' ||
                            (string) $entry->source_id !== (string) $refundId ||
                            $entry->idempotency_key !== "cashout:{$refundId}:instant-fee-refund") {
                            continue;
                        }

                        $paid = WithdrawalRequest::query()
                            ->whereKey($refundId)
                            ->where('wallet_account_id', $account->id)
                            ->where('driver_id', $driver->id)
                            ->where('status', 'paid')
                            ->where('payout_method', 'instant')
                            ->whereNotNull('paid_at')
                            ->whereNull('released_at')
                            ->first();

                        if (!$paid || !$paid->stripe_payout_id ||
                            $paid->stripe_payout_id !== ($metadata['stripe_payout_id'] ?? null) ||
                            $paid->payout_net_amount === null ||
                            bccomp((string) $entry->amount, '0.00', 2) <= 0 ||
                            bccomp(
                                (string) $entry->amount,
                                bcsub((string) $paid->amount, (string) $paid->payout_net_amount, 2),
                                2
                            ) !== 0) {
                            continue;
                        }

                        $hasLiveCredit = true;
                        $availableLive = bcadd($availableLive, (string) $entry->amount, 2);
                    } elseif ($entry->type === 'credit' && $entry->status === 'completed' &&
                        $entry->transaction_type === 'driver_earning') {
                        $metadata = json_decode((string) $entry->metadata, true);
                        if (($metadata['stripe_livemode'] ?? null) === true &&
                            (int) ($metadata['driver_id'] ?? 0) === (int) $driver->id) {
                            $hasLiveCredit = true;
                            $availableLive = bcadd($availableLive, (string) $entry->amount, 2);
                        }
                    }
                }

                if (bccomp($availableLive, $amount, 2) < 0) {
                    throw new RuntimeException('Insufficient verified live cashout balance.');
                }
            }

            /*
             * Create the durable cashout identity first.
             *
             * The withdrawal ID becomes the stable source/idempotency identity
             * for every later ledger and Stripe operation.
             */
            $withdrawal = WithdrawalRequest::create([
                'user_id' => $user->id,
                'wallet_account_id' => $account->id,
                'driver_id' => $driver->id,
                'amount' => $amount,
                'currency' => $currency,
                'stripe_account_id' => $stripeAccountId,
                'payout_method' => $payoutMethod,
                'stripe_destination_id' => $destination,
                'payout_fee' => $payoutFee,
                'payout_net_amount' => $payoutNetAmount,

                // Legacy DB column remains non-null.
                'payment_method' => 'Stripe Connect',

                'status' => 'pending',
            ]);

            $sourceId = (string) $withdrawal->id;

            $this->ledger->reserveAvailable(
                account: $account,
                amount: $amount,
                transactionType: 'cashout_reservation',
                sourceType: 'withdrawal',
                sourceId: $sourceId,
                idempotencyKey: "cashout:{$sourceId}:reserve",
                description: 'Driver cashout funds reserved',
                metadata: [
                    'withdrawal_id' => $withdrawal->id,
                    'driver_id' => $driver->id,
                    'stripe_account_id' => $stripeAccountId,
                    'payout_method' => $payoutMethod,
                    'gross_amount' => $amount,
                    'payout_fee' => $payoutFee,
                    'payout_net_amount' => $payoutNetAmount,
                ],
            );

            if ($connectedBalance) {
                $this->reserveFundedCredits($withdrawal);
                $withdrawal->funding_mode = 'connected_balance';
            }

            $withdrawal->forceFill([
                'status' => 'reserved',
                'reserved_at' => now(),
            ])->save();

            return $withdrawal->fresh([
                'user',
                'driver',
                'walletAccount',
            ]);
        });
    }

    /**
     * Release a reservation that has NOT been successfully transferred
     * out of the T-Ride platform.
     */

    /**
     * Execute the Stripe platform -> connected-account transfer.
     *
     * Stripe idempotency is derived from the durable withdrawal ID.
     * Retrying the same cashout therefore cannot intentionally create
     * a second Stripe transfer.
     *
     * This method does NOT settle the wallet reservation.
     * Settlement remains a separate accounting transition.
     */
    private function reserveFundedCredits(WithdrawalRequest $withdrawal): void
    {
        $remaining = (int) bcmul((string) $withdrawal->amount, '100', 0);
        $fundings = DB::table('ride_earning_fundings as funding')
            ->join('wallet_transactions as credit', 'credit.id', '=', 'funding.wallet_transaction_id')
            ->where('credit.wallet_account_id', $withdrawal->wallet_account_id)
            ->where('credit.status', 'completed')
            ->where('credit.type', 'credit')
            ->where('credit.transaction_type', 'driver_earning')
            ->where('funding.driver_id', $withdrawal->driver_id)
            ->where('funding.stripe_account_id', $withdrawal->stripe_account_id)
            ->where('funding.currency', $withdrawal->currency)
            ->where('funding.status', 'transferred')
            ->whereNotNull('funding.stripe_transfer_id')
            ->orderBy('funding.id')
            ->get(['funding.wallet_transaction_id', 'funding.stripe_charge_id', 'funding.amount_cents']);

        foreach ($fundings as $funding) {
            if ($remaining === 0) {
                break;
            }

            $used = (int) DB::table('cashout_charge_allocations')
                ->where('wallet_transaction_id', $funding->wallet_transaction_id)
                ->whereIn('status', ['reserved', 'consumed'])
                ->sum('gross_cents');

            $portion = min($remaining, (int) $funding->amount_cents - $used);
            if ($portion <= 0) {
                continue;
            }

            $now = now();
            DB::table('cashout_charge_allocations')->insert([
                'withdrawal_request_id' => $withdrawal->id,
                'wallet_transaction_id' => $funding->wallet_transaction_id,
                'stripe_source_charge_id' => $funding->stripe_charge_id,
                'gross_cents' => $portion,
                'net_cents' => $portion,
                'status' => 'reserved',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $remaining -= $portion;
        }

        if ($remaining !== 0) {
            throw new RuntimeException('Insufficient charge-funded driver earnings.');
        }
    }

    public function executeTransfer(
        WithdrawalRequest $withdrawal,
    ): WithdrawalRequest {
        /*
         * PHASE 1
         *
         * Validate and durably mark the cashout as processing.
         * We deliberately do NOT keep this transaction open while
         * communicating with Stripe.
         */
        $prepared = DB::transaction(function () use ($withdrawal) {
            $locked = WithdrawalRequest::query()
                ->whereKey($withdrawal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->released_at !== null) {
                throw new RuntimeException(
                    'A released cashout cannot be transferred.'
                );
            }

            if ($locked->paid_at !== null) {
                return $locked->fresh();
            }

            /*
             * Local idempotency fast path.
             */
            if ($locked->stripe_transfer_id) {
                return $locked->fresh();
            }

            if (! in_array(
                $locked->status,
                ['reserved', 'processing'],
                true
            )) {
                throw new RuntimeException(
                    "Cashout is not transferable from status {$locked->status}."
                );
            }

            if (! $locked->wallet_account_id) {
                throw new RuntimeException(
                    'Cashout does not have a wallet account.'
                );
            }

            if (! $locked->driver_id) {
                throw new RuntimeException(
                    'Cashout does not have a driver.'
                );
            }

            if (! $locked->stripe_account_id) {
                throw new RuntimeException(
                    'Cashout does not have a Stripe connected account.'
                );
            }

            if ($locked->processing_at === null) {
                $locked->forceFill([
                    'status' => 'processing',
                    'processing_at' => now(),
                ])->save();
            }

            return $locked->fresh();
        });

        /*
         * Already completed locally.
         */
        if ($prepared->paid_at !== null ||
            $prepared->stripe_transfer_id) {
            return $prepared;
        }

        if ($prepared->funding_mode === 'connected_balance') {
            return $prepared;
        }

        $driver = Driver::query()
            ->whereKey($prepared->driver_id)
            ->firstOrFail();

        $stripeConnect = $this->stripeConnect;
        if ($prepared->stripe_account_id === 'acct_1UjAotPTYdOR7Uca') {
            if ((int) $driver->id !== 35 || !$prepared->stripe_destination_id) {
                throw new RuntimeException('Live pilot withdrawal is missing its destination.');
            }
            $stripeConnect = $stripeConnect->forLiveCashoutPilot();
            // Use the frozen payout account for this operation only.
            $driver = clone $driver;
            $driver->forceFill(['stripe_account_id' => $prepared->stripe_account_id]);
        }

        if (! $driver->stripe_account_id) {
            throw new RuntimeException(
                'Driver does not have a Stripe connected account.'
            );
        }

        if (
            $driver->stripe_account_id !==
            $prepared->stripe_account_id
        ) {
            throw new RuntimeException(
                'Driver Stripe account no longer matches the cashout destination.'
            );
        }

        $sourceId = (string) $prepared->id;

        /*
         * CRASH-RECOVERY BOUNDARY
         *
         * If Stripe accepts this transfer and Laravel dies before
         * stripe_transfer_id is persisted, the retry uses exactly
         * the same Stripe idempotency key.
         */
        try {
            /*
             * Transfer only the driver's NET cashout amount.
             *
             * The full gross amount was already reserved from the driver's
             * T-Ride wallet. payout_fee remains on the T-Ride platform while
             * payout_net_amount is transferred to the Stripe connected
             * account.
             *
             * These values were snapshotted when the cashout was created,
             * therefore later admin fee changes cannot alter this withdrawal.
             */
            $netAmount = (string) (
                $prepared->payout_net_amount
                    ?? $prepared->amount
            );

            if (bccomp($netAmount, '0.00', 2) <= 0) {
                throw new RuntimeException(
                    'Cashout net payout amount must be greater than zero.'
                );
            }

            $transfer = $stripeConnect->transferToDriver(
                driver: $driver,
                amount: $netAmount,
                currency: (string) $prepared->currency,
                idempotencyKey: "cashout:{$sourceId}:stripe-transfer",
                metadata: [
                    'withdrawal_id' => $sourceId,
                    't_ride_driver_id' => (string) $driver->id,
                    'wallet_account_id' => (string) $prepared->wallet_account_id,
                    'gross_amount' => (string) $prepared->amount,
                    'payout_fee' => (string) ($prepared->payout_fee ?? '0.00'),
                    'payout_net_amount' => $netAmount,
                ],
            );
        } catch (\Throwable $exception) {
            /*
             * IMPORTANT:
             *
             * An exception from Stripe does NOT prove that Stripe failed
             * before creating the transfer.
             *
             * Example:
             * Stripe accepts the request, creates the transfer, but the
             * HTTP response is lost. Releasing the reservation here would
             * give the driver the money twice:
             *
             *   Stripe transfer + restored T-Ride available balance.
             *
             * Therefore the cashout remains PROCESSING and RESERVED.
             * A retry uses the exact same Stripe idempotency key.
             */
            DB::transaction(function () use (
                $prepared,
                $exception,
            ) {
                $locked = WithdrawalRequest::query()
                    ->whereKey($prepared->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
                 * Never overwrite evidence of a transfer that another
                 * worker may already have persisted.
                 */
                if ($locked->stripe_transfer_id) {
                    return;
                }

                if ($locked->released_at !== null) {
                    return;
                }

                $locked->forceFill([
                    'status' => 'processing',
                    'failure_code' => 'stripe_transfer_uncertain',
                    'failure_message' => mb_substr(
                        $exception->getMessage(),
                        0,
                        2000
                    ),
                    'processing_at' => $locked->processing_at ?? now(),
                ])->save();
            });

            throw $exception;
        }

        if (
            ! isset($transfer->id) ||
            ! is_string($transfer->id) ||
            ! str_starts_with($transfer->id, 'tr_')
        ) {
            throw new RuntimeException(
                'Stripe returned an invalid transfer identifier.'
            );
        }

        /*
         * PHASE 2
         *
         * Persist Stripe's transfer identity.
         */
        return DB::transaction(function () use (
            $prepared,
            $transfer,
        ) {
            $locked = WithdrawalRequest::query()
                ->whereKey($prepared->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->released_at !== null) {
                throw new RuntimeException(
                    'Cashout was released while Stripe transfer was executing.'
                );
            }

            /*
             * Another execution may already have persisted the
             * Stripe result.
             */
            if ($locked->stripe_transfer_id) {
                if (
                    $locked->stripe_transfer_id !==
                    $transfer->id
                ) {
                    throw new RuntimeException(
                        'Cashout already references a different Stripe transfer.'
                    );
                }

                return $locked->fresh();
            }

            $locked->forceFill([
                'stripe_transfer_id' => $transfer->id,
                'status' => 'processing',
                'processing_at' => $locked->processing_at ?? now(),
                'failure_code' => null,
                'failure_message' => null,
            ])->save();

            return $locked->fresh([
                'user',
                'driver',
                'walletAccount',
            ]);
        });
    }

    /**
     * Execute the connected-account -> external destination payout.
     *
     * The platform -> connected-account transfer MUST already exist.
     *
     * Stripe idempotency is derived from the durable withdrawal ID,
     * exactly like executeTransfer().
     *
     * This method does NOT settle the wallet reservation.
     */
    public function executePayout(
        WithdrawalRequest $withdrawal,
    ): WithdrawalRequest {
        /*
         * PHASE 1
         *
         * Validate the durable local state before contacting Stripe.
         */
        $prepared = DB::transaction(function () use ($withdrawal) {
            $locked = WithdrawalRequest::query()
                ->whereKey($withdrawal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->released_at !== null) {
                throw new RuntimeException(
                    'A released cashout cannot be paid out.'
                );
            }

            if ($locked->paid_at !== null) {
                return $locked->fresh();
            }

            /*
             * Local idempotency fast path.
             */
            if ($locked->stripe_payout_id) {
                return $locked->fresh();
            }

            if ($locked->funding_mode !== 'connected_balance' && ! $locked->stripe_transfer_id) {
                throw new RuntimeException(
                    'Cashout cannot be paid out before the Stripe transfer exists.'
                );
            }

            if ($locked->funding_mode === 'connected_balance') {
                $reservedCents = (int) DB::table('cashout_charge_allocations')
                    ->where('withdrawal_request_id', $locked->id)
                    ->where('status', 'reserved')
                    ->sum('gross_cents');

                if ($reservedCents !== (int) bcmul((string) $locked->amount, '100', 0)) {
                    throw new RuntimeException('Connected-balance cashout has incomplete funding allocations.');
                }
            }

            if ($locked->status !== 'processing') {
                throw new RuntimeException(
                    "Cashout is not payable from status {$locked->status}."
                );
            }

            if (! $locked->driver_id) {
                throw new RuntimeException(
                    'Cashout does not have a driver.'
                );
            }

            if (! $locked->stripe_account_id) {
                throw new RuntimeException(
                    'Cashout does not have a Stripe connected account.'
                );
            }

            $method = strtolower(
                (string) ($locked->payout_method ?: 'standard')
            );

            if (! in_array(
                $method,
                ['standard', 'instant'],
                true
            )) {
                throw new RuntimeException(
                    "Unsupported cashout payout method: {$method}."
                );
            }

            return $locked->fresh();
        });

        /*
         * Already completed locally.
         */
        if (
            $prepared->paid_at !== null
            || $prepared->stripe_payout_id
        ) {
            return $prepared;
        }

        if ($prepared->funding_mode === 'connected_balance') {
            if ((int) $prepared->driver_id !== 35
                || $prepared->stripe_account_id !== 'acct_1UjAotPTYdOR7Uca'
                || !$prepared->stripe_destination_id
                || $prepared->stripe_transfer_id
                || strtoupper((string) $prepared->currency) !== 'USD'
                || $prepared->payout_fee === null
                || bccomp((string) $prepared->payout_fee, '0.00', 2) !== 0
                || $prepared->payout_net_amount === null
                || bccomp((string) $prepared->payout_net_amount, '0.00', 2) <= 0
                || bccomp((string) $prepared->amount, (string) $prepared->payout_net_amount, 2) !== 0) {
                throw new RuntimeException('Invalid connected-balance pilot withdrawal.');
            }

            $key = (string) config('services.stripe.connect_live_secret');
            if (!preg_match('/\A(?:sk|rk)_live_/', $key)) {
                throw new RuntimeException('Stripe Connect live key is unavailable.');
            }

            $stripe = new \Stripe\StripeClient($key);
            $balance = $stripe->balance->retrieve(
                [],
                ['stripe_account' => $prepared->stripe_account_id],
            );
            $bucket = $prepared->payout_method === 'instant'
                ? ($balance->instant_available ?? [])
                : ($balance->available ?? []);
            $availableCents = 0;
            foreach ($bucket as $entry) {
                if ($entry->currency === 'usd') {
                    $availableCents += (int) $entry->amount;
                }
            }

            $requiredCents = (int) bcmul((string) $prepared->payout_net_amount, '100', 0);
            if ($balance->livemode !== true || $availableCents < $requiredCents) {
                throw new RuntimeException('Connected-account funds are not ready for this payout.');
            }
        }

        $driver = Driver::query()
            ->whereKey($prepared->driver_id)
            ->firstOrFail();

        $stripeConnect = $this->stripeConnect;
        if ($prepared->stripe_account_id === 'acct_1UjAotPTYdOR7Uca') {
            if ((int) $driver->id !== 35 || !$prepared->stripe_destination_id) {
                throw new RuntimeException('Live pilot withdrawal is missing its destination.');
            }
            $stripeConnect = $stripeConnect->forLiveCashoutPilot();
            // Use the frozen payout account for this operation only.
            $driver = clone $driver;
            $driver->forceFill(['stripe_account_id' => $prepared->stripe_account_id]);
        }

        if (! $driver->stripe_account_id) {
            throw new RuntimeException(
                'Driver does not have a Stripe connected account.'
            );
        }

        if (
            $driver->stripe_account_id !==
            $prepared->stripe_account_id
        ) {
            throw new RuntimeException(
                'Driver Stripe account no longer matches the cashout destination.'
            );
        }

        $sourceId = (string) $prepared->id;

        $method = strtolower(
            (string) ($prepared->payout_method ?: 'standard')
        );

        /*
         * For now the payout amount equals the cashout amount.
         *
         * payout_fee / payout_net_amount will become authoritative
         * when the instant-cashout fee policy is installed.
         */
        $payoutAmount = (string) (
            $prepared->payout_net_amount
            ?: $prepared->amount
        );

        /*
         * CRASH-RECOVERY BOUNDARY
         *
         * If Stripe creates the payout but Laravel dies before
         * stripe_payout_id is persisted, retrying uses exactly the
         * same Stripe idempotency key.
         */
        try {
            $payout = $stripeConnect->createDriverPayout(
                driver: $driver,
                amount: $payoutAmount,
                currency: (string) $prepared->currency,
                method: $method,
                idempotencyKey: "cashout:{$sourceId}:stripe-payout:{$method}",
                destination: $prepared->getRawOriginal('stripe_destination_id'),
                metadata: [
                    'withdrawal_id' => $sourceId,
                    't_ride_driver_id' => (string) $driver->id,
                    'wallet_account_id' => (string) $prepared->wallet_account_id,
                    'stripe_transfer_id' => (string) $prepared->stripe_transfer_id,
                    'payout_method' => $method,
                ],
            );
        } catch (\Throwable $exception) {
            /*
             * An exception does NOT prove Stripe failed before
             * creating the payout.
             *
             * Never release the wallet reservation here.
             */
            DB::transaction(function () use (
                $prepared,
                $exception,
            ) {
                $locked = WithdrawalRequest::query()
                    ->whereKey($prepared->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->stripe_payout_id) {
                    return;
                }

                if ($locked->released_at !== null) {
                    return;
                }

                $locked->forceFill([
                    'status' => 'processing',
                    'failure_code' => 'stripe_payout_uncertain',
                    'failure_message' => mb_substr(
                        $exception->getMessage(),
                        0,
                        2000
                    ),
                ])->save();
            });

            throw $exception;
        }

        if (
            ! isset($payout->id)
            || ! is_string($payout->id)
            || ! str_starts_with($payout->id, 'po_')
        ) {
            throw new RuntimeException(
                'Stripe returned an invalid payout identifier.'
            );
        }

        /*
         * Stripe's arrival_date is a Unix timestamp when supplied.
         */
        $arrivalAt = null;

        if (
            isset($payout->arrival_date)
            && is_numeric($payout->arrival_date)
        ) {
            $arrivalAt = now()->setTimestamp(
                (int) $payout->arrival_date
            );
        }

        /*
         * PHASE 2
         *
         * Persist Stripe's payout identity before wallet settlement.
         */
        return DB::transaction(function () use (
            $prepared,
            $payout,
            $arrivalAt,
        ) {
            $locked = WithdrawalRequest::query()
                ->whereKey($prepared->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->released_at !== null) {
                throw new RuntimeException(
                    'Cashout was released while Stripe payout was executing.'
                );
            }

            /*
             * Another worker/retry may already have persisted it.
             */
            if ($locked->stripe_payout_id) {
                if (
                    $locked->stripe_payout_id !==
                    $payout->id
                ) {
                    throw new RuntimeException(
                        'Cashout already references a different Stripe payout.'
                    );
                }

                return $locked->fresh();
            }

            $locked->forceFill([
                'stripe_payout_id' => $payout->id,
                'payout_created_at' => $locked->payout_created_at ?? now(),
                'payout_arrival_at' => $arrivalAt,
                'status' => 'processing',
                'failure_code' => null,
                'failure_message' => null,
            ])->save();

            return $locked->fresh([
                'user',
                'driver',
                'walletAccount',
            ]);
        });
    }

    public function release(
        WithdrawalRequest $withdrawal,
        ?string $failureCode = null,
        ?string $failureMessage = null,
    ): WithdrawalRequest {
        return DB::transaction(function () use (
            $withdrawal,
            $failureCode,
            $failureMessage,
        ) {
            $locked = WithdrawalRequest::query()
                ->whereKey($withdrawal->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * Idempotent terminal state.
             */
            if ($locked->released_at !== null) {
                return $locked->fresh();
            }

            if ($locked->paid_at !== null) {
                throw new RuntimeException(
                    'A paid cashout cannot be released.'
                );
            }

            if ($locked->funding_mode === 'connected_balance'
                && ($locked->status !== 'reserved' || $locked->processing_at !== null
                    || $locked->stripe_payout_id)) {
                throw new RuntimeException('Verify the Stripe payout before releasing this cashout.');
            }

            if ($locked->stripe_transfer_id) {
                throw new RuntimeException(
                    'Cashout funds have already been transferred to Stripe and cannot be automatically released.'
                );
            }

            $account = WalletAccount::query()
                ->whereKey($locked->wallet_account_id)
                ->firstOrFail();

            $sourceId = (string) $locked->id;

            $this->ledger->releaseReserved(
                account: $account,
                amount: (string) $locked->amount,
                sourceType: 'withdrawal',
                sourceId: $sourceId,
                idempotencyKey: "cashout:{$sourceId}:release",
                description: 'Driver cashout reservation released',
                metadata: [
                    'withdrawal_id' => $locked->id,
                    'driver_id' => $locked->driver_id,
                    'failure_code' => $failureCode,
                    'failure_message' => $failureMessage,
                ],
            );

            if ($locked->funding_mode === 'connected_balance') {
                DB::table('cashout_charge_allocations')
                    ->where('withdrawal_request_id', $locked->id)
                    ->where('status', 'reserved')
                    ->update(['status' => 'released', 'updated_at' => now()]);
            }

            $locked->forceFill([
                'status' => 'failed',
                'failure_code' => $failureCode,
                'failure_message' => $failureMessage,
                'failed_at' => $locked->failed_at ?? now(),
                'released_at' => now(),
            ])->save();

            return $locked->fresh();
        });
    }

    /**
     * Permanently consume reserved funds after the external cashout
     * has reached the state we consider financially successful.
     *
     * Stripe execution is deliberately NOT implemented here yet.
     */
    public function settle(
        WithdrawalRequest $withdrawal,
    ): WithdrawalRequest {
        if ($withdrawal->stripe_account_id === "acct_1UjAotPTYdOR7Uca" && $withdrawal->paid_at === null) {
            if ((int) $withdrawal->driver_id !== 35 || !$withdrawal->stripe_payout_id || !$withdrawal->stripe_destination_id) {
                throw new \RuntimeException("Incomplete live payout evidence.");
            }

            $key = (string) config("services.stripe.connect_live_secret");
            if (!preg_match("/\A(?:sk|rk)_live_/", $key)) {
                throw new \RuntimeException("Stripe Connect live key is unavailable.");
            }

            $stripe = new \Stripe\StripeClient($key);
            $payout = $stripe->payouts->retrieve(
                $withdrawal->stripe_payout_id,
                [],
                ["stripe_account" => $withdrawal->stripe_account_id],
            );
            if ($payout->livemode !== true || $payout->status !== "paid" ||
                (string) $payout->amount !== bcmul((string) $withdrawal->payout_net_amount, "100", 0) ||
                strtolower((string) $payout->currency) !== strtolower((string) $withdrawal->currency) ||
                (string) $payout->destination !== $withdrawal->stripe_destination_id) {
                throw new \RuntimeException("Live payout is not confirmed for settlement.");
            }
        }

        return DB::transaction(function () use ($withdrawal) {
            $locked = WithdrawalRequest::query()
                ->whereKey($withdrawal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->paid_at !== null) {
                return $locked->fresh();
            }

            if ($locked->released_at !== null) {
                throw new RuntimeException(
                    'A released cashout cannot be settled.'
                );
            }

            $account = WalletAccount::query()
                ->whereKey($locked->wallet_account_id)
                ->firstOrFail();

            $sourceId = (string) $locked->id;

            $this->ledger->settleReserved(
                account: $account,
                amount: (string) $locked->amount,
                sourceType: 'withdrawal',
                sourceId: $sourceId,
                idempotencyKey: "cashout:{$sourceId}:settle",
                description: 'Driver cashout settled',
                metadata: [
                    'withdrawal_id' => $locked->id,
                    'driver_id' => $locked->driver_id,
                    'stripe_account_id' => $locked->stripe_account_id,
                    'stripe_transfer_id' => $locked->stripe_transfer_id,
                    'stripe_payout_id' => $locked->stripe_payout_id,
                ],
            );

            if ($locked->funding_mode === 'connected_balance') {
                DB::table('cashout_charge_allocations')
                    ->where('withdrawal_request_id', $locked->id)
                    ->where('status', 'reserved')
                    ->update(['status' => 'consumed', 'updated_at' => now()]);
            }

            $locked->forceFill([
                'status' => 'paid',
                'paid_at' => now(),
            ])->save();

            return $locked->fresh();
        });
    }
}
