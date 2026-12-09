<?php

namespace App\Services\Payments;

use App\Models\ExternalDriver;
use RuntimeException;
use Stripe\StripeClient;

class ExternalDriverStripeConnectService
{
    private StripeClient $stripe;

    private string $mode;

    public function __construct()
    {
        $mode = strtolower(
            (string) config(
                'services.stripe.connect_mode',
                'test'
            )
        );

        if (! in_array($mode, ['test', 'live'], true)) {
            throw new RuntimeException(
                'Stripe Connect mode must be test or live.'
            );
        }

        $secret = $mode === 'live'
            ? config('services.stripe.connect_live_secret')
            : config('services.stripe.connect_test_secret');

        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException(
                "Stripe Connect {$mode} secret key is not configured."
            );
        }

        $expectedPrefix = $mode === 'live'
            ? 'sk_live_'
            : 'sk_test_';

        if (! str_starts_with($secret, $expectedPrefix)) {
            throw new RuntimeException(
                "Stripe Connect {$mode} secret does not match configured mode."
            );
        }

        $this->mode = $mode;
        $this->stripe = new StripeClient($secret);
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public function getOrCreateAccount(
        ExternalDriver $driver
    ): object {
        $accountId = $driver->activeStripeAccountId();

        if ($accountId) {
            $account = $this->stripe->accounts->retrieve(
                $accountId,
                []
            );

            $this->syncAccountStatus(
                $driver,
                $account
            );

            return $account;
        }

        $parameters = [
            'controller' => [
                'fees' => [
                    'payer' => 'application',
                ],
                'losses' => [
                    'payments' => 'application',
                ],
                'stripe_dashboard' => [
                    'type' => 'express',
                ],
            ],

            'metadata' => [
                't_ride_external_driver_id' =>
                    (string) $driver->id,

                't_ride_identity_type' =>
                    'external_driver',

                't_ride_connect_mode' =>
                    $this->mode,
            ],
        ];

        if (! empty($driver->email_normalized)) {
            $parameters['email'] =
                $driver->email_normalized;
        } elseif (! empty($driver->email)) {
            $parameters['email'] =
                $driver->email;
        }

        $account = $this->stripe->accounts->create(
            $parameters
        );

        $this->storeAccountId(
            $driver,
            $account->id
        );

        $this->syncAccountStatus(
            $driver,
            $account
        );

        return $account;
    }

    public function createOnboardingLink(
        ExternalDriver $driver,
        string $refreshUrl,
        string $returnUrl,
    ): string {
        $account = $this->getOrCreateAccount(
            $driver
        );

        $link = $this->stripe->accountLinks->create([
            'account' => $account->id,
            'refresh_url' => $refreshUrl,
            'return_url' => $returnUrl,
            'type' => 'account_onboarding',
        ]);

        if (
            ! isset($link->url) ||
            ! is_string($link->url) ||
            $link->url === ''
        ) {
            throw new RuntimeException(
                'Stripe did not return an onboarding URL.'
            );
        }

        return $link->url;
    }

    public function refreshAccountStatus(
        ExternalDriver $driver
    ): object {
        $accountId =
            $driver->activeStripeAccountId();

        if (! $accountId) {
            throw new RuntimeException(
                'External driver does not have a connected payout account.'
            );
        }

        $account = $this->stripe->accounts->retrieve(
            $accountId,
            []
        );

        $this->syncAccountStatus(
            $driver,
            $account
        );

        return $account;
    }

    public function transferToExternalDriver(
        ExternalDriver $driver,
        string $amount,
        string $currency,
        string $idempotencyKey,
        array $metadata = [],
    ): object {
        $amountCents = $this->amountToCents(
            $amount,
            'transfer'
        );

        $accountId =
            $driver->activeStripeAccountId();

        if (! $accountId) {
            throw new RuntimeException(
                'External driver does not have a connected payout account.'
            );
        }

        $currency = strtolower($currency);

        if ($currency !== 'usd') {
            throw new RuntimeException(
                "Unsupported Stripe transfer currency: {$currency}"
            );
        }

        if ($idempotencyKey === '') {
            throw new RuntimeException(
                'Stripe transfer idempotency key is required.'
            );
        }

        $parameters = [
            'amount' => $amountCents,
            'currency' => $currency,
            'destination' => $accountId,

            'metadata' => array_merge(
                [
                    't_ride_external_driver_id' =>
                        (string) $driver->id,

                    't_ride_identity_type' =>
                        'external_driver',

                    't_ride_connect_mode' =>
                        $this->mode,
                ],
                $metadata
            ),
        ];

        return $this->stripe->transfers->create(
            $parameters,
            [
                'idempotency_key' =>
                    $idempotencyKey,
            ]
        );
    }

    public function createExternalDriverPayout(
        ExternalDriver $driver,
        string $amount,
        string $currency,
        string $method,
        string $idempotencyKey,
        array $metadata = [],
    ): object {
        $amountCents = $this->amountToCents(
            $amount,
            'payout'
        );

        $accountId =
            $driver->activeStripeAccountId();

        if (! $accountId) {
            throw new RuntimeException(
                'External driver does not have a connected payout account.'
            );
        }

        $currency = strtolower($currency);

        if ($currency !== 'usd') {
            throw new RuntimeException(
                "Unsupported Stripe payout currency: {$currency}"
            );
        }

        $method = strtolower($method);

        if (! in_array(
            $method,
            ['standard', 'instant'],
            true
        )) {
            throw new RuntimeException(
                "Unsupported Stripe payout method: {$method}"
            );
        }

        if ($idempotencyKey === '') {
            throw new RuntimeException(
                'Stripe payout idempotency key is required.'
            );
        }

        $parameters = [
            'amount' => $amountCents,
            'currency' => $currency,
            'method' => $method,

            'metadata' => array_merge(
                [
                    't_ride_external_driver_id' =>
                        (string) $driver->id,

                    't_ride_identity_type' =>
                        'external_driver',

                    't_ride_connect_mode' =>
                        $this->mode,
                ],
                $metadata
            ),
        ];

        return $this->stripe->payouts->create(
            $parameters,
            [
                'stripe_account' =>
                    $accountId,

                'idempotency_key' =>
                    $idempotencyKey,
            ]
        );
    }

    private function amountToCents(
        string $amount,
        string $operation
    ): int {
        if (
            ! preg_match(
                '/^\d+(?:\.\d{1,2})?$/D',
                $amount
            )
        ) {
            throw new RuntimeException(
                "Stripe {$operation} amount must have at most 2 decimal places."
            );
        }

        if (
            bccomp(
                $amount,
                '0.00',
                2
            ) <= 0
        ) {
            throw new RuntimeException(
                "Stripe {$operation} amount must be greater than zero."
            );
        }

        [$whole, $fraction] = array_pad(
            explode('.', $amount, 2),
            2,
            ''
        );

        $fraction = str_pad(
            $fraction,
            2,
            '0'
        );

        $amountCents =
            ((int) $whole * 100)
            + (int) $fraction;

        if ($amountCents <= 0) {
            throw new RuntimeException(
                "Stripe {$operation} amount must be at least one cent."
            );
        }

        return $amountCents;
    }

    private function storeAccountId(
        ExternalDriver $driver,
        string $accountId
    ): void {
        if ($this->mode === 'live') {
            $driver->forceFill([
                'stripe_live_account_id' =>
                    $accountId,
            ])->save();

            return;
        }

        $driver->forceFill([
            'stripe_account_id' =>
                $accountId,
        ])->save();
    }

    private function syncAccountStatus(
        ExternalDriver $driver,
        object $account,
    ): void {
        $detailsSubmitted =
            (bool) (
                $account->details_submitted
                ?? false
            );

        $chargesEnabled =
            (bool) (
                $account->charges_enabled
                ?? false
            );

        $payoutsEnabled =
            (bool) (
                $account->payouts_enabled
                ?? false
            );

        if ($this->mode === 'live') {
            $completedAt =
                $driver
                    ->stripe_live_onboarding_completed_at;

            if (
                $detailsSubmitted &&
                $payoutsEnabled &&
                $completedAt === null
            ) {
                $completedAt = now();
            }

            $driver->forceFill([
                'stripe_live_details_submitted' =>
                    $detailsSubmitted,

                'stripe_live_charges_enabled' =>
                    $chargesEnabled,

                'stripe_live_payouts_enabled' =>
                    $payoutsEnabled,

                'stripe_live_onboarding_completed_at' =>
                    $completedAt,
            ])->save();

            return;
        }

        $completedAt =
            $driver->stripe_onboarding_completed_at;

        if (
            $detailsSubmitted &&
            $payoutsEnabled &&
            $completedAt === null
        ) {
            $completedAt = now();
        }

        $driver->forceFill([
            'stripe_details_submitted' =>
                $detailsSubmitted,

            'stripe_charges_enabled' =>
                $chargesEnabled,

            'stripe_payouts_enabled' =>
                $payoutsEnabled,

            'stripe_onboarding_completed_at' =>
                $completedAt,
        ])->save();
    }
}
