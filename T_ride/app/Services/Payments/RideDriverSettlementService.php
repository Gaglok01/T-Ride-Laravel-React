<?php

namespace App\Services\Payments;

use App\Models\PaymentTransaction;
use App\Models\PlatformCommissionSetting;
use App\Models\Ride;
use RuntimeException;

class RideDriverSettlementService
{
    public function __construct(
        private readonly DriverWalletAccountService $walletAccounts,
        private readonly DriverEarningService $earnings,
    ) {}

    public function settleIfEligible(Ride $ride): bool
    {
        /*
         * This settlement path is intentionally Card-only.
         *
         * Cash and Wallet still use the historical earning flow in
         * AppDriverController until those payment methods are migrated.
         */
        if (
            strcasecmp(
                (string) $ride->payment_method,
                'Card'
            ) !== 0
        ) {
            return false;
        }

        /*
         * Operational completion and verified payment are independent.
         * Both must exist before driver money can move.
         */
        if (
            strtolower((string) $ride->status) !== 'completed' ||
            strtolower((string) $ride->payment_status) !== 'paid'
        ) {
            return false;
        }

        /*
         * The payment ledger is the financial source of truth.
         *
         * Historical Card rides that were merely marked paid do not have
         * this authoritative completed PaymentTransaction and therefore
         * cannot be settled by the new wallet system.
         */
        $payment = PaymentTransaction::query()
            ->where('ride_id', $ride->id)
            ->where('purpose', 'ride_payment')
            ->where('type', 'payment')
            ->where('status', 'completed')
            ->whereNotNull('provider_payment_id')
            ->latest('id')
            ->first();

        if (! $payment) {
            return false;
        }

        /*
         * Driver earnings wallets are currently USD-only.
         * Never credit a USD wallet from a payment in another currency.
         */
        if (
            strcasecmp(
                (string) $payment->currency,
                'USD'
            ) !== 0
        ) {
            return false;
        }

        $key = (string) config("ride_card_capture.stripe_secret");
        if (! preg_match("/\A(?:sk|rk)_live_/", $key)) {
            return false;
        }

        $stripe = new \Stripe\StripeClient($key);
        try {
            $intent = $stripe->paymentIntents->retrieve((string) $payment->provider_payment_id, []);
        } catch (\Stripe\Exception\InvalidRequestException $error) {
            if ($error->getStripeCode() === "resource_missing") {
                return false;
            }
            throw $error;
        }

        if ($intent->livemode !== true || $intent->status !== "succeeded" ||
            strtolower((string) $intent->currency) !== "usd" ||
            (string) $intent->amount_received !== bcmul((string) $payment->amount, "100", 0) ||
            ($intent->metadata->purpose ?? null) !== "ride_payment" ||
            (string) ($intent->metadata->ride_id ?? "") !== (string) $ride->id ||
            (string) ($intent->metadata->payment_transaction_id ?? "") !== (string) $payment->id) {
            return false;
        }

        if (! $ride->driver_id) {
            return false;
        }

        $driver = $ride->driver()
            ->with('user')
            ->first();

        if (! $driver || ! $driver->user) {
            throw new RuntimeException(
                'Ride driver user not found.'
            );
        }

        /*
         * Use the captured ledger amount, never the mutable ride fare.
         */
        $tipCents = ($payment->metadata['capture_method'] ?? null) === 'manual'
            ? (int) ($payment->metadata['card_tip_cents'] ?? 0)
            : 0;
        $tip = bcdiv((string) $tipCents, '100', 2);
        $grossFare = bcsub((string) $payment->amount, $tip, 2);

        if (bccomp($grossFare, '0.00', 2) <= 0) {
            return false;
        }

        $serviceType = $ride->service_type ?: 'ride';

        /*
         * Keep the commission itself as its database decimal string.
         * Do not pass money or percentages through binary floats.
         */
        $commissionSetting = PlatformCommissionSetting::query()
            ->where(
                'service_type',
                strtolower($serviceType)
            )
            ->where('is_active', true)
            ->first();

        if (! $commissionSetting) {
            throw new RuntimeException(
                'Active platform commission setting not found.'
            );
        }

        /*
         * Bypass the model float cast deliberately.
         * Financial percentages stay in exact database-decimal form.
         */
        $commissionPercent = (string) $commissionSetting
            ->getRawOriginal('commission_percent');

        if (
            bccomp($commissionPercent, '0.00', 2) < 0 ||
            bccomp($commissionPercent, '100.00', 2) > 0
        ) {
            throw new RuntimeException(
                'Invalid platform commission percentage.'
            );
        }

        $driverSharePercent = bcsub(
            '100.00',
            $commissionPercent,
            2
        );

        /*
         * Calculate at six decimal places, then perform explicit
         * half-up rounding to two decimal places.
         *
         * Adding 0.005 before truncating is correct here because all
         * validated financial inputs are non-negative.
         */
        $unroundedDriverShare = bcdiv(
            bcmul(
                $grossFare,
                $driverSharePercent,
                6
            ),
            '100',
            6
        );

        $driverShare = bcadd(
            $unroundedDriverShare,
            '0.005',
            2
        );

        $driverTotal = bcadd($driverShare, $tip, 2);
        if (bccomp($driverTotal, '0.00', 2) <= 0) {
            return false;
        }

        $account = $this->walletAccounts
            ->resolveOrCreate($driver->user);

        $this->earnings->creditEarning(
            account: $account,
            amount: $driverTotal,
            sourceType: 'ride',
            sourceId: (string) $ride->id,
            idempotencyKey: 'driver-earning:ride:'.$ride->id,
            description: 'Ride '.$ride->id.' driver earning',
            metadata: [
                'ride_id' => $ride->id,
                'stripe_livemode' => true,
                'driver_id' => $driver->id,
                'driver_user_id' => $driver->user->id,
                'payment_transaction_id' => $payment->id,
                'provider_payment_id' => $payment->provider_payment_id,
                'provider_charge_id' => $payment->provider_charge_id,
                'gross_fare' => $grossFare,
                'tip_amount' => $tip,
                'driver_fare_share' => $driverShare,
                'currency' => strtoupper(
                    (string) $payment->currency
                ),
                'driver_share_percent' => $driverSharePercent,
                'payment_method' => $ride->payment_method,
                'payment_status' => $ride->payment_status,
                'service_type' => $serviceType,
            ],
        );

        return true;
    }
}
