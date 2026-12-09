<?php

use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\Ride;
use App\Models\User;
use App\Services\Payments\RidePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function secureStripeEvidence(
    PaymentTransaction $transaction
): array {
    return [
        ((int) explode(
            '.',
            (string) $transaction->amount
        )[0] * 100) +
        (int) str_pad(
            explode(
                '.',
                (string) $transaction->amount
            )[1] ?? '',
            2,
            '0'
        ),

        strtolower(
            (string) $transaction->currency
        ),

        [
            'payment_transaction_id' => (string) $transaction->id,

            'ride_id' => (string) $transaction->ride_id,

            'rider_id' => (string) $transaction->user_id,

            'purpose' => 'ride_payment',
        ],
    ];
}

beforeEach(function () {
    $this->rider = User::factory()->create();

    $this->provider = PaymentProvider::query()->create([
        'name' => 'Stripe',
        'type' => 'card',
        'country' => 'US',
        'is_active' => true,
        'status' => 'active',
    ]);

    $this->ride = Ride::query()->create([
        'ride_custom_id' => 'TEST-'.Str::random(10),

        'rider_id' => $this->rider->id,

        'driver_id' => null,

        'pickup_address' => 'Test Pickup',
        'pickup_lat' => 41.2565,
        'pickup_lng' => -95.9345,

        'dropoff_address' => 'Test Dropoff',
        'dropoff_lat' => 41.2600,
        'dropoff_lng' => -95.9400,

        'fare' => 27.35,

        'payment_method' => 'Card',
        'payment_status' => 'pending',

        'status' => 'completed',
    ]);

    $this->transaction = PaymentTransaction::query()->create([
        'transaction_id' => 'ride_local_'.Str::uuid(),
        'reference' => 'TEST-'.Str::uuid(),
        'payment_provider_id' => $this->provider->id,
        'user_id' => $this->rider->id,
        'ride_id' => $this->ride->id,
        'provider_payment_id' => 'pi_test_success_123',
        'amount' => '27.35',
        'currency' => 'USD',
        'type' => 'payment',
        'purpose' => 'ride_payment',
        'status' => 'pending',
        'payment_method' => 'Card',
        'metadata' => [
            'stripe_created' => true,
        ],
    ]);
});

it('marks ledger completed and ride paid after verified stripe success', function () {
    $service = app(RidePaymentService::class);

    [
        $amountReceivedCents,
        $currency,
        $providerMetadata,
    ] = secureStripeEvidence($this->transaction);

    $result = $service->markStripePaymentSucceeded(
        'pi_test_success_123',
        'ch_test_success_123',
        $amountReceivedCents,
        $currency,
        $providerMetadata
    );

    expect($result->status)->toBe('completed');

    expect($result->provider_charge_id)
        ->toBe('ch_test_success_123');

    expect($result->processed_at)->not->toBeNull();

    expect($result->captured_at)->not->toBeNull();

    expect(
        $result->metadata['stripe_succeeded'] ?? false
    )->toBeTrue();

    $this->ride->refresh();

    expect($this->ride->payment_status)->toBe('paid');

    $this->assertDatabaseHas(
        'payment_transactions',
        [
            'id' => $this->transaction->id,
            'status' => 'completed',
            'provider_payment_id' => 'pi_test_success_123',
            'provider_charge_id' => 'ch_test_success_123',
        ]
    );
});

it('is idempotent when stripe success is delivered twice', function () {
    $service = app(RidePaymentService::class);

    [
        $amountReceivedCents,
        $currency,
        $providerMetadata,
    ] = secureStripeEvidence($this->transaction);

    $first = $service->markStripePaymentSucceeded(
        'pi_test_success_123',
        'ch_test_success_123',
        $amountReceivedCents,
        $currency,
        $providerMetadata
    );

    $capturedAt = $first->captured_at?->toDateTimeString();

    $second = $service->markStripePaymentSucceeded(
        'pi_test_success_123',
        'ch_test_success_123',
        $amountReceivedCents,
        $currency,
        $providerMetadata
    );

    expect($second->id)->toBe($first->id);

    expect($second->status)->toBe('completed');

    expect(
        $second->captured_at?->toDateTimeString()
    )->toBe($capturedAt);

    expect(
        PaymentTransaction::query()
            ->where(
                'provider_payment_id',
                'pi_test_success_123'
            )
            ->count()
    )->toBe(1);

    $this->ride->refresh();

    expect($this->ride->payment_status)->toBe('paid');
});

it('refuses unknown stripe payment intent', function () {
    $service = app(RidePaymentService::class);

    expect(
        fn () => $service->markStripePaymentSucceeded(
            'pi_unknown_payment'
        )
    )->toThrow(
        RuntimeException::class,
        'Ride payment transaction not found.'
    );

    $this->ride->refresh();

    expect($this->ride->payment_status)->toBe('pending');
});

it('does not mark unrelated ride paid', function () {
    $otherRider = User::factory()->create();

    $otherRide = Ride::query()->create([
        'ride_custom_id' => 'TEST-'.Str::random(10),

        'rider_id' => $otherRider->id,

        'driver_id' => null,

        'pickup_address' => 'Other Test Pickup',
        'pickup_lat' => 41.2565,
        'pickup_lng' => -95.9345,

        'dropoff_address' => 'Other Test Dropoff',
        'dropoff_lat' => 41.2600,
        'dropoff_lng' => -95.9400,

        'fare' => 50.00,

        'payment_method' => 'Card',
        'payment_status' => 'pending',

        'status' => 'completed',
    ]);

    $service = app(RidePaymentService::class);

    [
        $amountReceivedCents,
        $currency,
        $providerMetadata,
    ] = secureStripeEvidence($this->transaction);

    $service->markStripePaymentSucceeded(
        'pi_test_success_123',
        'ch_test_success_123',
        $amountReceivedCents,
        $currency,
        $providerMetadata
    );

    $otherRide->refresh();

    expect($otherRide->payment_status)->toBe('pending');
});

it('rejects stripe success when amount evidence is missing', function () {
    $service = app(\App\Services\Payments\RidePaymentService::class);

    [, $currency, $metadata] = secureStripeEvidence(
        $this->transaction
    );

    expect(
        fn () => $service->markStripePaymentSucceeded(
            $this->transaction->provider_payment_id,
            'ch_missing_amount',
            null,
            $currency,
            $metadata,
        )
    )->toThrow(
        RuntimeException::class,
        'Missing Stripe payment amount.'
    );

    expect($this->ride->fresh()->payment_status)
        ->toBe('pending');

    expect($this->transaction->fresh()->status)
        ->toBe('pending');
});

it('rejects stripe success when currency evidence is missing', function () {
    $service = app(\App\Services\Payments\RidePaymentService::class);

    [$amount, , $metadata] = secureStripeEvidence(
        $this->transaction
    );

    expect(
        fn () => $service->markStripePaymentSucceeded(
            $this->transaction->provider_payment_id,
            'ch_missing_currency',
            $amount,
            null,
            $metadata,
        )
    )->toThrow(
        RuntimeException::class,
        'Missing Stripe payment currency.'
    );

    expect($this->ride->fresh()->payment_status)
        ->toBe('pending');

    expect($this->transaction->fresh()->status)
        ->toBe('pending');
});

it('validates evidence again on duplicate stripe success', function () {
    $service = app(\App\Services\Payments\RidePaymentService::class);

    [$amount, $currency, $metadata] = secureStripeEvidence(
        $this->transaction
    );

    $service->markStripePaymentSucceeded(
        $this->transaction->provider_payment_id,
        'ch_first_valid_success',
        $amount,
        $currency,
        $metadata,
    );

    expect($this->transaction->fresh()->status)
        ->toBe('completed');

    expect(
        fn () => $service->markStripePaymentSucceeded(
            $this->transaction->provider_payment_id,
            'ch_duplicate_wrong_evidence',
            $amount + 1,
            $currency,
            $metadata,
        )
    )->toThrow(
        RuntimeException::class,
        'Stripe payment amount mismatch.'
    );

    expect($this->transaction->fresh()->status)
        ->toBe('completed');

    expect($this->ride->fresh()->payment_status)
        ->toBe('paid');
});

it('validates metadata again on duplicate stripe success', function () {
    $service = app(\App\Services\Payments\RidePaymentService::class);

    [$amount, $currency, $metadata] = secureStripeEvidence(
        $this->transaction
    );

    $service->markStripePaymentSucceeded(
        $this->transaction->provider_payment_id,
        'ch_first_metadata_success',
        $amount,
        $currency,
        $metadata,
    );

    $badMetadata = $metadata;
    $badMetadata['ride_id'] =
        (string) ((int) $this->transaction->ride_id + 999);

    expect(
        fn () => $service->markStripePaymentSucceeded(
            $this->transaction->provider_payment_id,
            'ch_duplicate_bad_metadata',
            $amount,
            $currency,
            $badMetadata,
        )
    )->toThrow(
        RuntimeException::class,
        'Stripe ride metadata mismatch.'
    );

    expect($this->ride->fresh()->payment_status)
        ->toBe('paid');
});

it('validates one cent stripe success exactly', function () {
    $this->transaction->forceFill([
        'amount' => '0.01',
        'provider_payment_id' => 'pi_exact_one_cent',
    ])->save();

    $result = app(
        RidePaymentService::class
    )->markStripePaymentSucceeded(
        paymentIntentId: 'pi_exact_one_cent',
        chargeId: 'ch_exact_one_cent',
        amountReceivedCents: 1,
        currency: 'USD',
        providerMetadata: [
            'payment_transaction_id' => (string) $this->transaction->id,
            'ride_id' => (string) $this->ride->id,
            'rider_id' => (string) $this->rider->id,
            'purpose' => 'ride_payment',
        ],
    );

    expect($result->status)
        ->toBe('completed')
        ->and($result->amount)
        ->toBe('0.01')
        ->and(
            $this->ride->fresh()->payment_status
        )
        ->toBe('paid');
});
