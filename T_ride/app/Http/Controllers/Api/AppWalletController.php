<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessDriverCashout;
use App\Models\Driver;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\Payments\DriverCashoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Stripe\PaymentIntent;
use Stripe\Stripe;

class AppWalletController extends Controller
{
    /**
     * Get wallet balance and transaction history
     */
    public function getWalletData()
    {
        $user = Auth::user();

        $transactions = WalletTransaction::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(20)
            ->get();

        /*
         * T-RIDE WALLET V2
         *
         * Keep "balance" for backward compatibility with the current
         * mobile application, but make WalletAccount the authority
         * whenever a V2 account exists.
         *
         * Driver earnings and rider wallet are separate accounts.
         */
        $driver = Driver::query()
            ->where('user_id', $user->id)
            ->first();

        if ($driver) {
            $account = WalletAccount::query()
                ->where('user_id', $user->id)
                ->where(
                    'account_type',
                    WalletAccount::TYPE_DRIVER_EARNINGS
                )
                ->where('currency', 'USD')
                ->first();

            if ($account) {
                return response()->json([
                    'status' => true,
                    'data' => [
                        // Backward-compatible field used by current Flutter UI.
                        'balance' => (float) $account->available_balance,

                        'wallet_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
                        'currency' => $account->currency,

                        'pending_balance' => (float) $account->pending_balance,
                        'available_balance' => (float) $account->available_balance,
                        'reserved_balance' => (float) $account->reserved_balance,
                        'debt_balance' => (float) $account->debt_balance,
                        'lifetime_earnings' => (float) $account->lifetime_earnings,

                        'legacy_balance' => (float) $user->wallet_balance,

                        'transactions' => $transactions,
                    ],
                ]);
            }
        }

        /*
         * Rider / legacy compatibility.
         *
         * If a rider_wallet account already exists, it becomes the
         * displayed balance. Otherwise preserve the current legacy
         * users.wallet_balance behavior until rider-wallet migration
         * is completed.
         */
        $riderAccount = WalletAccount::query()
            ->where('user_id', $user->id)
            ->where(
                'account_type',
                WalletAccount::TYPE_RIDER_WALLET
            )
            ->where('currency', 'USD')
            ->first();

        if ($riderAccount) {
            return response()->json([
                'status' => true,
                'data' => [
                    'balance' => (float) $riderAccount->available_balance,
                    'wallet_type' => WalletAccount::TYPE_RIDER_WALLET,
                    'currency' => $riderAccount->currency,
                    'pending_balance' => (float) $riderAccount->pending_balance,
                    'available_balance' => (float) $riderAccount->available_balance,
                    'reserved_balance' => (float) $riderAccount->reserved_balance,
                    'debt_balance' => (float) $riderAccount->debt_balance,
                    'lifetime_earnings' => (float) $riderAccount->lifetime_earnings,
                    'legacy_balance' => (float) $user->wallet_balance,
                    'transactions' => $transactions,
                ],
            ]);
        }

        return response()->json([
            'status' => true,
            'data' => [
                'balance' => (float) $user->wallet_balance,
                'wallet_type' => 'legacy',
                'currency' => 'USD',
                'transactions' => $transactions,
            ],
        ]);
    }

    /**
     * Add money to wallet
     */
    public function addMoney(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'required|string', // Card, Mobile Money, Bank Transfer
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $user = User::find(Auth::id());
        $amount = $request->amount;
        $balanceBefore = $user->wallet_balance;

        DB::beginTransaction();
        try {
            // In a real scenario, you'd process payment here via a gateway

            $user->wallet_balance += $amount;
            $user->save();

            $transaction = WalletTransaction::create([
                'user_id' => $user->id,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $user->wallet_balance,
                'type' => 'credit',
                'transaction_type' => 'deposit',
                'status' => 'completed',
                'description' => 'Money added via '.$request->payment_method,
            ]);

            ActivityLogger::log(
                Auth::id(),
                'User',
                'WALLET_DEPOSIT_COMPLETED',
                'User added money to wallet',
                $transaction->id,
                'WalletTransaction',
                [
                    'amount' => $amount,
                    'payment_method' => $request->payment_method,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $user->wallet_balance,
                    'transaction_id' => $transaction->id,
                ]
            );

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => 'Money added successfully',
                'data' => [
                    'new_balance' => (float) $user->wallet_balance,
                    'transaction' => $transaction,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['status' => false, 'message' => 'Failed to add money: '.$e->getMessage()], 500);
        }
    }

    /**
     * Create Stripe PaymentIntent for wallet top-up
     */
    public function createPaymentIntent(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:1',
            'currency' => 'nullable|string|in:usd',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        try {
            $amount = round((float) $request->amount, 2);
            $amountCents = (int) round($amount * 100);
            $currency = strtolower($request->currency ?? 'usd');

            Stripe::setApiKey(config('services.stripe.secret'));

            $intent = PaymentIntent::create([
                'amount' => $amountCents,
                'currency' => $currency,
                'automatic_payment_methods' => [
                    'enabled' => true,
                ],
                'metadata' => [
                    'user_id' => Auth::id(),
                    'purpose' => 'wallet_topup',
                    'amount' => $amount,
                ],
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Payment intent created',
                'data' => [
                    'payment_intent_id' => $intent->id,
                    'client_secret' => $intent->client_secret,
                    'amount' => $amount,
                    'amount_cents' => $amountCents,
                    'currency' => $currency,
                    'publishable_key' => config('services.stripe.key'),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => 'Stripe error: '.$e->getMessage()], 500);
        }
    }

    /**
     * Confirm Stripe payment and credit wallet after successful PaymentIntent
     */
    public function confirmPayment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'payment_intent_id' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        try {
            Stripe::setApiKey(config('services.stripe.secret'));
            $intent = PaymentIntent::retrieve($request->payment_intent_id);

            if (($intent->metadata->purpose ?? null) !== 'wallet_topup') {
                return response()->json(['status' => false, 'message' => 'Invalid payment purpose'], 400);
            }

            if ((string) ($intent->metadata->user_id ?? '') !== (string) Auth::id()) {
                return response()->json(['status' => false, 'message' => 'Payment does not belong to this user'], 403);
            }

            if ($intent->status !== 'succeeded') {
                return response()->json(['status' => false, 'message' => 'Payment not completed', 'stripe_status' => $intent->status], 400);
            }

            if (strtolower((string) $intent->currency) !== 'usd'
                || (int) $intent->amount_received < 100
                || (int) $intent->amount_received !== (int) $intent->amount) {
                return response()->json([
                    'status' => false,
                    'message' => 'Wallet confirmation requires a completed USD payment',
                ], 422);
            }

            $amount = ((int) $intent->amount_received) / 100;

            DB::beginTransaction();
            $user = User::lockForUpdate()->findOrFail(Auth::id());

            $existing = WalletTransaction::where('reference_id', $intent->id)
                ->where('user_id', $user->id)
                ->where('transaction_type', 'deposit')
                ->lockForUpdate()->first();

            if ($existing) {
                DB::commit();
                return response()->json([
                    'status' => true,
                    'message' => 'Payment already credited',
                    'data' => [
                        'new_balance' => (float) $user->wallet_balance,
                        'transaction' => $existing,
                    ],
                ]);
            }

            $balanceBefore = (float) $user->wallet_balance;
            $user->wallet_balance = $balanceBefore + $amount;
            $user->save();

            $transaction = WalletTransaction::create([
                'user_id' => $user->id,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $user->wallet_balance,
                'type' => 'credit',
                'transaction_type' => 'deposit',
                'status' => 'completed',
                'description' => 'Wallet top-up via Stripe',
                'reference_id' => $intent->id,
            ]);

            ActivityLogger::log(
                Auth::id(),
                'User',
                'WALLET_DEPOSIT_COMPLETED',
                'User added money to wallet via Stripe',
                $transaction->id,
                'WalletTransaction',
                [
                    'amount' => $amount,
                    'stripe_payment_intent_id' => $intent->id,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $user->wallet_balance,
                    'transaction_id' => $transaction->id,
                ]
            );

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => 'Wallet credited successfully',
                'data' => [
                    'new_balance' => (float) $user->wallet_balance,
                    'transaction' => $transaction,
                ],
            ]);
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            return response()->json(['status' => false, 'message' => 'Payment confirmation failed: '.$e->getMessage()], 500);
        }
    }

    /**
     * Request withdrawal
     */
    public function withdrawMoney(
        Request $request,
        DriverCashoutService $cashouts,
    ) {
        $validator = Validator::make(
            $request->all(),
            [
                'amount' => [
                    'required',
                    'regex:/^\d+(?:\.\d{1,2})?$/',
                ],
                'payout_method' => [
                    'sometimes',
                    'string',
                    'in:standard,instant',
                ],
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'code' => 'invalid_cashout_amount',
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $user = $request->user();

        if (! $user) {
            return response()->json([
                'status' => false,
                'code' => 'unauthenticated',
                'message' => 'Authentication required.',
            ], 401);
        }

        try {
            $withdrawal = $cashouts->request(
                $user,
                (string) $request->input('amount'),
                'USD',
                (string) $request->input(
                    'payout_method',
                    'standard'
                ),
            );

            /*
             * Process the Stripe transfer asynchronously.
             *
             * afterCommit() guarantees that a queue worker cannot
             * process a withdrawal before its reservation is durably
             * committed to the database.
             */
            ProcessDriverCashout::dispatch($withdrawal->id)
                ->afterCommit();

            $account = WalletAccount::query()
                ->findOrFail($withdrawal->wallet_account_id)
                ->fresh();

            ActivityLogger::log(
                $user->id,
                'Driver',
                'DRIVER_CASHOUT_REQUESTED',
                'Driver requested a cashout',
                $withdrawal->id,
                'WithdrawalRequest',
                [
                    'withdrawal_id' => $withdrawal->id,
                    'driver_id' => $withdrawal->driver_id,
                    'amount' => (string) $withdrawal->amount,
                    'currency' => $withdrawal->currency,
                    'payout_method' => $withdrawal->payout_method,
                    'payout_fee' => (string) $withdrawal->payout_fee,
                    'payout_net_amount' => (string) $withdrawal->payout_net_amount,
                    'available_balance' => (string) $account->available_balance,
                    'reserved_balance' => (string) $account->reserved_balance,
                ]
            );

            return response()->json([
                'status' => true,
                'message' => 'Cashout request created successfully.',
                'data' => [
                    'withdrawal' => $withdrawal,
                    'wallet' => [
                        'available_balance' => (float) $account->available_balance,
                        'reserved_balance' => (float) $account->reserved_balance,
                        'currency' => $account->currency,
                    ],
                    'next_action' => 'processing',
                ],
            ], 201);
        } catch (\InvalidArgumentException $exception) {
            return response()->json([
                'status' => false,
                'code' => 'invalid_cashout',
                'message' => $exception->getMessage(),
            ], 422);
        } catch (\RuntimeException $exception) {
            $message = $exception->getMessage();

            $code = match (true) {
                str_contains(
                    $message,
                    'Complete payout setup'
                ) => 'payout_setup_required',

                str_contains(
                    $message,
                    'payout setup is incomplete'
                ) => 'payout_setup_incomplete',

                str_contains(
                    $message,
                    'payouts are not enabled'
                ) => 'payouts_not_enabled',

                str_contains(
                    $message,
                    'registered driver'
                ) => 'driver_required',

                str_contains(
                    strtolower($message),
                    'insufficient'
                ) => 'insufficient_balance',

                default => 'cashout_unavailable',
            };

            $httpStatus = match ($code) {
                'driver_required' => 403,
                'insufficient_balance' => 409,
                'payout_setup_required',
                'payout_setup_incomplete',
                'payouts_not_enabled' => 409,
                default => 409,
            };

            return response()->json([
                'status' => false,
                'code' => $code,
                'message' => $message,
                'action' => str_starts_with(
                    $code,
                    'payout_'
                )
                    ? 'setup_payouts'
                    : null,
            ], $httpStatus);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => false,
                'code' => 'cashout_failed',
                'message' => 'Unable to create the cashout request.',
            ], 500);
        }
    }
}
