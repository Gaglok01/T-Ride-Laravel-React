<?php

namespace App\Services\Payments;

use App\Models\Driver;
use App\Models\PaymentTransaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Stripe\StripeClient;

class RideEarningFundingService
{
    private const DRIVER_ID = 35;
    private const ACCOUNT_ID = 'acct_1UjAotPTYdOR7Uca';

    public function __construct(
        private readonly StripeConnectService $connect,
    ) {}

    public function fund(int $fundingId): string
    {
        if (!config('direct_payouts.charge_funded_ride_pilot', false)) {
            throw new RuntimeException('Charge-funded ride pilot is disabled.');
        }

        $funding = DB::transaction(function () use ($fundingId) {
            $row = DB::table('ride_earning_fundings')
                ->where('id', $fundingId)->lockForUpdate()->first();

            if (!$row || (int) $row->driver_id !== self::DRIVER_ID
                || $row->stripe_account_id !== self::ACCOUNT_ID
                || $row->currency !== 'USD'
                || (int) $row->amount_cents <= 0) {
                throw new RuntimeException('Invalid pilot ride funding record.');
            }

            if ($row->status === 'transferred' && $row->stripe_transfer_id) {
                return $row;
            }

            if ($row->status !== 'pending_transfer' || $row->stripe_transfer_id) {
                throw new RuntimeException('Ride funding is not transferable.');
            }

            if ($row->transfer_attempted_at &&
                Carbon::parse($row->transfer_attempted_at)->lte(now()->subHours(20))) {
                throw new RuntimeException('Check Stripe for the prior transfer before retrying.');
            }

            if (!$row->transfer_attempted_at) {
                DB::table('ride_earning_fundings')->where('id', $fundingId)->update([
                    'transfer_attempted_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $row;
        });

        if ($funding->stripe_transfer_id) {
            return $funding->stripe_transfer_id;
        }

        $key = (string) config('services.stripe.connect_live_secret');
        if (!preg_match('/\A(?:sk|rk)_live_/', $key)) {
            throw new RuntimeException('Stripe Connect live key is unavailable.');
        }

        $payment = PaymentTransaction::query()
            ->where('ride_id', $funding->ride_id)
            ->where('provider_charge_id', $funding->stripe_charge_id)
            ->where('purpose', 'ride_payment')
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->firstOrFail();

        $stripe = new StripeClient($key);
        $charge = $stripe->charges->retrieve($funding->stripe_charge_id, []);
        $account = $stripe->accounts->retrieve(self::ACCOUNT_ID, []);

        if ($charge->livemode !== true || $charge->paid !== true
            || $charge->captured !== true || $charge->disputed
            || $charge->currency !== 'usd'
            || (string) $charge->payment_intent !== (string) $payment->provider_payment_id
            || (int) $charge->amount_refunded !== 0
            || (int) $charge->amount_captured < (int) $funding->amount_cents
            || ($account->capabilities->transfers ?? null) !== 'active') {
            throw new RuntimeException('Stripe charge or destination failed funding checks.');
        }

        $driver = Driver::query()->findOrFail(self::DRIVER_ID);
        $driver->forceFill(['stripe_account_id' => self::ACCOUNT_ID]);

        $transfer = $this->connect->forLiveCashoutPilot()->transferToDriver(
            driver: $driver,
            amount: bcdiv((string) $funding->amount_cents, '100', 2),
            currency: 'USD',
            idempotencyKey: 'tride:ride-funding:'.$funding->id,
            metadata: [
                'ride_id' => (string) $funding->ride_id,
                'ride_earning_funding_id' => (string) $funding->id,
            ],
            sourceTransaction: $funding->stripe_charge_id,
        );

        if ($transfer->livemode !== true
            || (string) $transfer->source_transaction !== $funding->stripe_charge_id
            || (string) $transfer->destination !== self::ACCOUNT_ID
            || (int) $transfer->amount !== (int) $funding->amount_cents
            || $transfer->currency !== 'usd'
            || !preg_match('/\Atr_[A-Za-z0-9]+\z/', (string) $transfer->id)) {
            throw new RuntimeException('Stripe transfer does not match ride funding.');
        }

        return DB::transaction(function () use ($fundingId, $transfer) {
            $row = DB::table('ride_earning_fundings')
                ->where('id', $fundingId)->lockForUpdate()->first();

            if ($row && $row->status === 'transferred'
                && $row->stripe_transfer_id === $transfer->id) {
                return $transfer->id;
            }

            if (!$row || $row->status !== 'pending_transfer' || $row->stripe_transfer_id) {
                throw new RuntimeException('Ride funding state changed. Reconcile the Stripe transfer.');
            }

            DB::table('ride_earning_fundings')->where('id', $fundingId)->update([
                'status' => 'transferred',
                'stripe_transfer_id' => $transfer->id,
                'updated_at' => now(),
            ]);

            return $transfer->id;
        });
    }
}
