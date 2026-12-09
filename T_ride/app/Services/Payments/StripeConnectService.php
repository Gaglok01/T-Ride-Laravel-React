<?php

namespace App\Services\Payments;

use App\Models\Driver;
use RuntimeException;
use Stripe\StripeClient;

class StripeConnectService
{
    private StripeClient $stripe;

    public function __construct()
    {
        $secret = config('services.stripe.secret');

        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('Stripe secret key is not configured.');
        }

        $this->stripe = new StripeClient($secret);
    }

    /**
     * Return the driver's existing Stripe connected account,
     * or create it when onboarding starts for the first time.
     */
    public function getOrCreateAccount(Driver $driver, ?\Stripe\StripeClient $stripeClient = null): object
    {
        $client = $stripeClient ?? $this->stripe;
        if ($driver->stripe_account_id) {
            $account = $client->accounts->retrieve(
                $driver->stripe_account_id,
                []
            );

            $this->syncAccountStatus($driver, $account);

            return $account;
        }

        $driver->loadMissing('user');

        $user = $driver->user;

        if (! $user) {
            throw new RuntimeException(
                'Driver must belong to a user before Stripe onboarding.'
            );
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
                't_ride_driver_id' => (string) $driver->id,
                't_ride_user_id' => (string) $user->id,
            ],
        ];

        if (! empty($user->email)) {
            $parameters['email'] = $user->email;
        }

        $account = $client->accounts->create($parameters, [
            'idempotency_key' => 'tride:driver-connect-account:'.$driver->id,
        ]);

        $driver->forceFill([
            'stripe_account_id' => $account->id,
        ])->save();

        $this->syncAccountStatus($driver, $account);

        return $account;
    }

    /**
     * Generate a single-use Stripe-hosted onboarding URL.
     */
    public function createOnboardingLink(
        Driver $driver,
        string $refreshUrl,
        string $returnUrl,
    ): string {
        $account = $this->getOrCreateAccount($driver);

        $link = $this->stripe->accountLinks->create([
            'account' => $account->id,
            'refresh_url' => $refreshUrl,
            'return_url' => $returnUrl,
            'type' => 'account_onboarding',
        ]);

        return $link->url;
    }

    /**
     * Retrieve Stripe's current account state and persist only the
     * operational flags T-Ride needs.
     */
    public function refreshAccountStatus(Driver $driver): object
    {
        if (! $driver->stripe_account_id) {
            throw new RuntimeException(
                'Driver does not have a Stripe connected account.'
            );
        }

        $account = $this->stripe->accounts->retrieve(
            $driver->stripe_account_id,
            []
        );

        $this->syncAccountStatus($driver, $account);

        return $account;
    }

    public function forLiveCashoutPilot(): self
    {
        $key = (string) config('services.stripe.connect_live_secret');
        if (!preg_match('/\A(?:sk|rk)_live_/', $key)) {
            throw new RuntimeException('Stripe Connect live key is unavailable.');
        }

        $service = clone $this;
        $service->stripe = new StripeClient($key);
        return $service;
    }

    /**
     * Transfer already-earned platform funds to a driver's connected
     * Stripe account.
     *
     * This does NOT create the driver's external bank payout.
     * Stripe manages payout scheduling from the connected account.
     */
    public function transferToDriver(
        Driver $driver,
        string $amount,
        string $currency,
        string $idempotencyKey,
        array $metadata = [],
        ?string $sourceTransaction = null,
    ): object {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
            throw new RuntimeException(
                'Stripe transfer amount must have at most 2 decimal places.'
            );
        }

        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new RuntimeException(
                'Stripe transfer amount must be greater than zero.'
            );
        }

        if (! $driver->stripe_account_id) {
            throw new RuntimeException(
                'Driver does not have a Stripe connected account.'
            );
        }

        $currency = strtolower($currency);

        if ($currency !== 'usd') {
            throw new RuntimeException(
                "Unsupported Stripe transfer currency: {$currency}"
            );
        }

        /*
         * Convert the exact decimal amount to integer cents without
         * floating-point arithmetic.
         */
        [$whole, $fraction] = array_pad(
            explode('.', $amount, 2),
            2,
            ''
        );

        $fraction = str_pad($fraction, 2, '0');

        $amountCents = ((int) $whole * 100) + (int) $fraction;

        if ($amountCents <= 0) {
            throw new RuntimeException(
                'Stripe transfer amount must be at least one cent.'
            );
        }

        $parameters = [
            'amount' => $amountCents,
            'currency' => $currency,
            'destination' => $driver->stripe_account_id,
            'metadata' => array_merge(
                [
                    't_ride_driver_id' => (string) $driver->id,
                ],
                $metadata,
            ),
        ];

        if ($sourceTransaction !== null) {
            if (!preg_match('/\Ach_[A-Za-z0-9]+\z/', $sourceTransaction)) {
                throw new RuntimeException('A Stripe charge ID is required as transfer source.');
            }
            $parameters['source_transaction'] = $sourceTransaction;
        }

        return $this->stripe->transfers->create(
            $parameters,
            [
                'idempotency_key' => $idempotencyKey,
            ],
        );
    }

    /**
     * Create a payout from the driver's connected Stripe balance
     * to the driver's default external payout destination.
     *
     * This is intentionally separate from transferToDriver():
     *
     *   Transfer:
     *     T-Ride platform -> connected Stripe account
     *
     *   Payout:
     *     connected Stripe account -> external bank/card
     *
     * The Stripe-Account request option is critical. Without it,
     * Stripe would attempt to create the payout on T-Ride's
     * platform account instead of the driver's connected account.
     */
    public function createDriverPayout(
        Driver $driver,
        string $amount,
        string $currency,
        string $method,
        string $idempotencyKey,
        array $metadata = [],
        ?string $destination = null,
    ): object {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
            throw new RuntimeException(
                'Stripe payout amount must have at most 2 decimal places.'
            );
        }

        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new RuntimeException(
                'Stripe payout amount must be greater than zero.'
            );
        }

        if (! $driver->stripe_account_id) {
            throw new RuntimeException(
                'Driver does not have a Stripe connected account.'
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

        /*
         * Convert the exact decimal amount to integer cents without
         * floating-point arithmetic.
         */
        [$whole, $fraction] = array_pad(
            explode('.', $amount, 2),
            2,
            ''
        );

        $fraction = str_pad($fraction, 2, '0');

        $amountCents =
            ((int) $whole * 100)
            + (int) $fraction;

        if ($amountCents <= 0) {
            throw new RuntimeException(
                'Stripe payout amount must be at least one cent.'
            );
        }

        $parameters = [
            'amount' => $amountCents,
            'currency' => $currency,
            'method' => $method,
            'metadata' => array_merge(
                [
                    't_ride_driver_id' => (string) $driver->id,
                ],
                $metadata,
            ),
        ];

        if ($destination !== null) {
            $parameters['destination'] = $destination;
        }

        return $this->stripe->payouts->create(
            $parameters,
            [
                'stripe_account' => $driver->stripe_account_id,
                'idempotency_key' => $idempotencyKey,
            ],
        );
    }

    public function livePilotCashoutOptions(Driver $driver, bool $includeDestinationId = false): array
    {
        if ((int) $driver->id !== 35) {
            throw new RuntimeException('Cashout pilot is restricted to driver 35.');
        }

        $pilot = clone $driver;
        $pilot->forceFill(['stripe_account_id' => 'acct_1UjAotPTYdOR7Uca']);
        return $this->forLiveCashoutPilot()->currentCashoutOptions($pilot, $includeDestinationId, true);
    }

    public function currentCashoutOptions(
        Driver $driver,
        bool $includeDestinationId = false,
        bool $livePilot = false,
    ): array
    {
        if (! $driver->stripe_account_id) {
            return ['payouts_enabled' => false, 'options' => []];
        }

        $account = $this->stripe->accounts->retrieve($driver->stripe_account_id, []);
        if (! $account->payouts_enabled) {
            return ['payouts_enabled' => false, 'options' => []];
        }

        // The current payout worker delegates destination selection to Stripe's defaults.
        // Do not offer a non-default destination until the withdrawal stores its exact ID.
        $options = [];
        foreach (['bank_account', 'card'] as $type) {
            $rows = $this->stripe->accounts->allExternalAccounts($account->id, [
                'object' => $type,
                'limit' => 100,
            ]);

            foreach ($rows->autoPagingIterator() as $row) {
                if ((!$livePilot && ($row->default_for_currency ?? false) !== true) ||
                    strtolower((string) ($row->currency ?? '')) !== 'usd' ||
                    ! preg_match('/^[0-9]{4}$/D', (string) ($row->last4 ?? '')) ||
                    in_array(($row->status ?? ''), ['errored', 'verification_failed'], true)) {
                    continue;
                }

                foreach (['standard', 'instant'] as $method) {
                    if (! in_array($method, (array) ($row->available_payout_methods ?? []), true) ||
                        ($method === 'standard' && $type !== 'bank_account') ||
                        ($livePilot && $method === 'instant' && $type !== 'card')) {
                        continue;
                    }
                    $options[$method][] = [
                        'method' => $method,
                        'kind' => $type,
                        'label' => $type === 'card' ? ($row->brand ?? 'Debit card') : ($row->bank_name ?? 'Bank account'),
                        'last4' => $row->last4,
                        ...($includeDestinationId ? ['destination_id' => (string) $row->id] : []),
                    ];
                }
            }
        }

        // An ambiguous default is not a destination that the client can safely preview.
        $unambiguous = [];
        foreach ($options as $candidates) {
            if (count($candidates) === 1) {
                $unambiguous[] = $candidates[0];
            }
        }

        return ['payouts_enabled' => true, 'options' => $unambiguous];
    }

    public function createPayoutManagementLink(Driver $driver): string
    {
        if (! $driver->stripe_account_id) {
            throw new RuntimeException('Driver does not have a Stripe connected account.');
        }

        $link = $this->stripe->accounts->createLoginLink($driver->stripe_account_id, []);

        return $link->url;
    }

    private function syncAccountStatus(
        Driver $driver,
        object $account,
    ): void {
        $detailsSubmitted = (bool) ($account->details_submitted ?? false);
        $chargesEnabled = (bool) ($account->charges_enabled ?? false);
        $payoutsEnabled = (bool) ($account->payouts_enabled ?? false);

        $completedAt = $driver->stripe_onboarding_completed_at;

        if ($detailsSubmitted && $payoutsEnabled && $completedAt === null) {
            $completedAt = now();
        }

        $driver->forceFill([
            'stripe_details_submitted' => $detailsSubmitted,
            'stripe_charges_enabled' => $chargesEnabled,
            'stripe_payouts_enabled' => $payoutsEnabled,
            'stripe_onboarding_completed_at' => $completedAt,
        ])->save();
    }
}
