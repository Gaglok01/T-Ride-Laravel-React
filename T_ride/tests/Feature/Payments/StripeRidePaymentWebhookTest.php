<?php

use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function stripeWebhookSignature(
    string $payload,
    string $secret,
    ?int $timestamp = null
): string {
    $timestamp ??= time();

    $signedPayload = $timestamp.'.'.$payload;

    $signature = hash_hmac(
        'sha256',
        $signedPayload,
        $secret
    );

    return "t={$timestamp},v1={$signature}";
}

function postStripeWebhook(
    string $payload,
    ?string $signature = null
) {
    $headers = [
        'CONTENT_TYPE' => 'application/json',
    ];

    if ($signature !== null) {
        $headers['HTTP_STRIPE_SIGNATURE'] = $signature;
    }

    return test()->call(
        'POST',
        '/api/stripe/ride-payments/webhook',
        [],
        [],
        [],
        $headers,
        $payload
    );
}

function makeStripeRideWebhookFixture(): array
{
    $rider = User::factory()->create();

    $provider = PaymentProvider::query()->create([
        'name' => 'Stripe',
        'type' => 'card',
        'country' => 'US',
        'is_active' => true,
        'status' => 'active',
    ]);

    $ride = Ride::query()->create([
        'ride_custom_id' => 'WEBHOOK-'.Str::random(10),

        'rider_id' => $rider->id,
        'driver_id' => null,

        'pickup_address' => 'Webhook Test Pickup',
        'pickup_lat' => 41.2565,
        'pickup_lng' => -95.9345,

        'dropoff_address' => 'Webhook Test Dropoff',
        'dropoff_lat' => 41.2600,
        'dropoff_lng' => -95.9400,

        'fare' => 27.35,

        'payment_method' => 'Card',
        'payment_status' => 'pending',

        'status' => 'completed',
    ]);

    $transaction = PaymentTransaction::query()->create([
        'transaction_id' => 'ride_local_'.Str::uuid(),
        'reference' => 'WEBHOOK-'.Str::uuid(),

        'payment_provider_id' => $provider->id,
        'user_id' => $rider->id,
        'ride_id' => $ride->id,

        'provider_payment_id' => 'pi_webhook_test_123',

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

    return compact(
        'rider',
        'provider',
        'ride',
        'transaction'
    );
}

function stripeSucceededPayload(
    PaymentTransaction $transaction,
    array $overrides = []
): string {
    $object = array_merge([
        'id' => $transaction->provider_payment_id,
        'object' => 'payment_intent',

        'amount' => 2735,
        'amount_received' => 2735,

        'currency' => 'usd',

        'status' => 'succeeded',

        'latest_charge' => 'ch_webhook_test_123',

        'metadata' => [
            'payment_transaction_id' => (string) $transaction->id,

            'ride_id' => (string) $transaction->ride_id,

            'rider_id' => (string) $transaction->user_id,

            'purpose' => 'ride_payment',
        ],
    ], $overrides);

    return json_encode([
        'id' => 'evt_'.Str::random(20),
        'object' => 'event',
        'api_version' => '2024-06-20',
        'created' => time(),
        'type' => 'payment_intent.succeeded',
        'data' => [
            'object' => $object,
        ],
    ], JSON_THROW_ON_ERROR);
}

beforeEach(function () {
    config()->set(
        'services.stripe.webhook_secret',
        'whsec_test_tride_webhook_secret'
    );
});

it('rejects webhook when stripe signature is missing', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction']
    );

    postStripeWebhook($payload)
        ->assertStatus(400)
        ->assertJson([
            'received' => false,
            'message' => 'Missing Stripe signature.',
        ]);

    $fixture['ride']->refresh();
    $fixture['transaction']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');

    expect($fixture['transaction']->status)
        ->toBe('pending');
});

it('rejects webhook when stripe signature is invalid', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction']
    );

    postStripeWebhook(
        $payload,
        't='.time().',v1=invalid_signature'
    )
        ->assertStatus(400)
        ->assertJson([
            'received' => false,
            'message' => 'Invalid Stripe webhook.',
        ]);

    $fixture['ride']->refresh();
    $fixture['transaction']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');

    expect($fixture['transaction']->status)
        ->toBe('pending');
});

it('accepts a correctly signed stripe success event', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction']
    );

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook(
        $payload,
        $signature
    )
        ->assertOk()
        ->assertJson([
            'received' => true,
            'handled' => true,
        ]);

    $fixture['ride']->refresh();
    $fixture['transaction']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('paid');

    expect($fixture['transaction']->status)
        ->toBe('completed');

    expect($fixture['transaction']->provider_charge_id)
        ->toBe('ch_webhook_test_123');
});

it('is idempotent when stripe delivers success twice', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction']
    );

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook(
        $payload,
        $signature
    )->assertOk();

    $fixture['transaction']->refresh();

    $capturedAt =
        $fixture['transaction']
            ->captured_at
            ?->toDateTimeString();

    postStripeWebhook(
        $payload,
        $signature
    )->assertOk();

    $fixture['ride']->refresh();
    $fixture['transaction']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('paid');

    expect($fixture['transaction']->status)
        ->toBe('completed');

    expect(
        $fixture['transaction']
            ->captured_at
            ?->toDateTimeString()
    )->toBe($capturedAt);

    expect(
        PaymentTransaction::query()
            ->where(
                'provider_payment_id',
                'pi_webhook_test_123'
            )
            ->count()
    )->toBe(1);
});

it('ignores signed stripe events for another purpose', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction'],
        [
            'metadata' => [
                'purpose' => 'wallet_topup',
            ],
        ]
    );

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook(
        $payload,
        $signature
    )
        ->assertOk()
        ->assertJson([
            'received' => true,
            'handled' => false,
        ]);

    $fixture['ride']->refresh();
    $fixture['transaction']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');

    expect($fixture['transaction']->status)
        ->toBe('pending');
});

it('acknowledges unrelated signed stripe event types', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = json_encode([
        'id' => 'evt_'.Str::random(20),
        'object' => 'event',
        'created' => time(),
        'type' => 'customer.created',
        'data' => [
            'object' => [
                'id' => 'cus_test_123',
                'object' => 'customer',
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook(
        $payload,
        $signature
    )
        ->assertOk()
        ->assertJson([
            'received' => true,
            'handled' => false,
        ]);

    $fixture['ride']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');
});

it('returns retryable error for unknown ride payment intent', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction'],
        [
            'id' => 'pi_unknown_webhook',
        ]
    );

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook(
        $payload,
        $signature
    )->assertStatus(500);

    $fixture['ride']->refresh();
    $fixture['transaction']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');

    expect($fixture['transaction']->status)
        ->toBe('pending');
});

it('fails closed when webhook secret is not configured', function () {
    config()->set(
        'services.stripe.webhook_secret',
        null
    );

    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction']
    );

    postStripeWebhook(
        $payload,
        'anything'
    )
        ->assertStatus(503)
        ->assertJson([
            'received' => false,
            'message' => 'Stripe webhook is not configured.',
        ]);

    $fixture['ride']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');
});

it('rejects signed success when stripe amount does not match ledger', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction'],
        [
            'amount_received' => 1,
        ]
    );

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook($payload, $signature)
        ->assertStatus(500);

    $fixture['ride']->refresh();
    $fixture['transaction']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');

    expect($fixture['transaction']->status)
        ->toBe('pending');
});

it('rejects signed success when stripe currency does not match ledger', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction'],
        [
            'currency' => 'eur',
        ]
    );

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook($payload, $signature)
        ->assertStatus(500);

    $fixture['ride']->refresh();
    $fixture['transaction']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');

    expect($fixture['transaction']->status)
        ->toBe('pending');
});

it('rejects signed success with wrong transaction metadata', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction'],
        [
            'metadata' => [
                'payment_transaction_id' => '999999',
                'ride_id' => (string) $fixture['transaction']->ride_id,
                'rider_id' => (string) $fixture['transaction']->user_id,
                'purpose' => 'ride_payment',
            ],
        ]
    );

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook($payload, $signature)
        ->assertStatus(500);

    $fixture['ride']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');
});

it('rejects signed success with wrong ride metadata', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction'],
        [
            'metadata' => [
                'payment_transaction_id' => (string) $fixture['transaction']->id,
                'ride_id' => '999999',
                'rider_id' => (string) $fixture['transaction']->user_id,
                'purpose' => 'ride_payment',
            ],
        ]
    );

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook($payload, $signature)
        ->assertStatus(500);

    $fixture['ride']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');
});

it('rejects signed success with wrong rider metadata', function () {
    $fixture = makeStripeRideWebhookFixture();

    $payload = stripeSucceededPayload(
        $fixture['transaction'],
        [
            'metadata' => [
                'payment_transaction_id' => (string) $fixture['transaction']->id,
                'ride_id' => (string) $fixture['transaction']->ride_id,
                'rider_id' => '999999',
                'purpose' => 'ride_payment',
            ],
        ]
    );

    $signature = stripeWebhookSignature(
        $payload,
        config('services.stripe.webhook_secret')
    );

    postStripeWebhook($payload, $signature)
        ->assertStatus(500);

    $fixture['ride']->refresh();

    expect($fixture['ride']->payment_status)
        ->toBe('pending');
});
