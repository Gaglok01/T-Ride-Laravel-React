<?php

use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\Ride;
use App\Models\User;
use App\Services\Payments\RidePaymentService;
use App\Services\Payments\StripeRidePaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stripe\PaymentIntent;

uses(RefreshDatabase::class);

beforeEach(function () {
    /*
     * Fake Stripe gateway.
     *
     * Absolutely no network request can leave this test.
     */
    $this->stripeCalls = [];

    $fake = Mockery::mock(
        StripeRidePaymentGateway::class
    );

    $fake->shouldReceive('createPaymentIntent')
        ->andReturnUsing(function (
            int $amountCents,
            string $currency,
            string $idempotencyKey,
            array $metadata
        ) {
            $this->stripeCalls[] = [
                'amount_cents' => $amountCents,
                'currency' => $currency,
                'idempotency_key' => $idempotencyKey,
                'metadata' => $metadata,
            ];

            $intent = new PaymentIntent('pi_test_tride_123');

            $intent->client_secret =
                'pi_test_tride_123_secret_test';

            return $intent;
        });

    app()->instance(
        StripeRidePaymentGateway::class,
        $fake
    );
});

function makeStripeRideLedger(): array
{
    $provider = PaymentProvider::query()->create([
        'name' => 'Stripe',
        'type' => 'card',
        'country' => 'US',
        'is_active' => true,
        'status' => 'active',
    ]);

    $rider = User::factory()->create();

    $ride = Ride::query()->create([
        'ride_custom_id' => 'STRIPE-'.strtoupper(
            \Illuminate\Support\Str::random(8)
        ),

        'rider_id' => $rider->id,
        'driver_id' => null,

        'pickup_address' => 'Test Pickup',
        'pickup_lat' => 41.2565,
        'pickup_lng' => -95.9345,

        'dropoff_address' => 'Test Dropoff',
        'dropoff_lat' => 41.2600,
        'dropoff_lng' => -95.9400,

        'fare' => 17.42,

        'payment_method' => 'Card',
        'payment_status' => 'pending',
        'status' => 'searching',
    ]);

    $transaction = PaymentTransaction::query()->create([
        'transaction_id' => 'ride_local_'.
            \Illuminate\Support\Str::uuid(),

        'reference' => 'TEST-'.
            strtoupper(
                \Illuminate\Support\Str::random(12)
            ),

        'payment_provider_id' => $provider->id,
        'user_id' => $rider->id,
        'ride_id' => $ride->id,

        'amount' => '17.42',
        'currency' => 'USD',

        'type' => 'payment',
        'purpose' => 'ride_payment',
        'status' => 'pending',

        'payment_method' => 'Card',

        'metadata' => [
            'stripe_created' => false,
        ],
    ]);

    return [
        $rider,
        $ride,
        $transaction,
    ];
}

it('creates stripe intent from authoritative ledger amount', function () {
    [$rider, $ride, $transaction] =
        makeStripeRideLedger();

    $result = app(
        RidePaymentService::class
    )->createStripeIntent(
        $transaction,
        $rider
    );

    expect($this->stripeCalls)
        ->toHaveCount(1);

    $call = $this->stripeCalls[0];

    expect($call['amount_cents'])
        ->toBe(1742)
        ->and($call['currency'])
        ->toBe('USD')
        ->and($call['idempotency_key'])
        ->toBe(
            'tride:ride-payment:'.
            $transaction->id
        )
        ->and($call['metadata']['ride_id'])
        ->toBe((string) $ride->id)
        ->and($call['metadata']['rider_id'])
        ->toBe((string) $rider->id)
        ->and($call['metadata']['purpose'])
        ->toBe('ride_payment');

    expect($result['payment_intent_id'])
        ->toBe('pi_test_tride_123')
        ->and($result['client_secret'])
        ->toBe(
            'pi_test_tride_123_secret_test'
        )
        ->and($result['reused'])
        ->toBeFalse();

    $transaction->refresh();

    expect($transaction->provider_payment_id)
        ->toBe('pi_test_tride_123');

    expect(
        $transaction->metadata[
            'stripe_idempotency_key'
        ]
    )->toBe(
        'tride:ride-payment:'.
        $transaction->id
    );
});

it('does not create a second stripe intent after provider id is stored', function () {
    [$rider, , $transaction] =
        makeStripeRideLedger();

    $service = app(
        RidePaymentService::class
    );

    $first = $service->createStripeIntent(
        $transaction,
        $rider
    );

    $transaction->refresh();

    $second = $service->createStripeIntent(
        $transaction,
        $rider
    );

    expect($this->stripeCalls)
        ->toHaveCount(1)
        ->and($first['payment_intent_id'])
        ->toBe('pi_test_tride_123')
        ->and($second['payment_intent_id'])
        ->toBe('pi_test_tride_123')
        ->and($second['reused'])
        ->toBeTrue();
});

it('refuses stripe intent creation for another rider', function () {
    [, , $transaction] =
        makeStripeRideLedger();

    $otherRider = User::factory()->create();

    expect(
        fn () => app(
            RidePaymentService::class
        )->createStripeIntent(
            $transaction,
            $otherRider
        )
    )->toThrow(
        RuntimeException::class,
        'Payment transaction does not belong to this rider.'
    );

    expect($this->stripeCalls)
        ->toHaveCount(0);
});

it('converts one cent exactly without floating point', function () {
    [$rider, , $transaction] =
        makeStripeRideLedger();

    $transaction->forceFill([
        'amount' => '0.01',
    ])->save();

    app(
        RidePaymentService::class
    )->createStripeIntent(
        $transaction->fresh(),
        $rider
    );

    expect($this->stripeCalls)
        ->toHaveCount(1)
        ->and(
            $this->stripeCalls[0]['amount_cents']
        )->toBe(1);
});
