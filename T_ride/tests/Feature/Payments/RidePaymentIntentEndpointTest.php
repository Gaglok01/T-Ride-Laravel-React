<?php

use App\Models\Driver;
use App\Models\PaymentProvider;
use App\Models\Ride;
use App\Models\Type;
use App\Models\User;
use App\Services\Payments\StripeRidePaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| FAKE STRIPE GATEWAY
|--------------------------------------------------------------------------
|
| Absolutely no Stripe API call is allowed from this test suite.
|
*/

class FakeRidePaymentGateway extends StripeRidePaymentGateway
{
    public int $calls = 0;

    public array $lastRequest = [];

    public function createPaymentIntent(
        int $amountCents,
        string $currency,
        string $idempotencyKey,
        array $metadata = []
    ): \Stripe\PaymentIntent {
        $this->calls++;

        $this->lastRequest = [
            'amount_cents' => $amountCents,
            'currency' => $currency,
            'idempotency_key' => $idempotencyKey,
            'metadata' => $metadata,
        ];

        return \Stripe\PaymentIntent::constructFrom([
            'id' => 'pi_test_tride_ride_123',
            'object' => 'payment_intent',
            'amount' => $amountCents,
            'currency' => $currency,
            'status' => 'requires_payment_method',
            'client_secret' => 'pi_test_tride_ride_123_secret_fake',
            'metadata' => $metadata,
        ]);
    }
}

beforeEach(function () {
    /*
     * Absolute production safety boundary.
     */
    if (
        DB::connection()->getDatabaseName() !== 't_ride_test'
    ) {
        throw new RuntimeException(
            'REFUSING TO RUN: test database is not t_ride_test.'
        );
    }

    $this->stripeGateway = new FakeRidePaymentGateway;

    app()->instance(
        StripeRidePaymentGateway::class,
        $this->stripeGateway
    );

    $this->rider = User::factory()->create();

    $this->otherRider = User::factory()->create();

    $this->driverUser = User::factory()->create();

    /*
     * Create a test-only ride vehicle type.
     *
     * Never depend on a production Type ID because RefreshDatabase
     * owns the isolated t_ride_test database.
     */
    $this->driverType = Type::query()->create([
        'type_custom_id' => 'TEST-RIDE-TYPE',
        'type_name' => 'Test Ride',
        'service_type' => 'ride',
        'status' => 'active',
    ]);

    /*
     * Driver has three database-required fields:
     * driver_id, name, and type_id.
     */
    $this->driver = Driver::query()->create([
        'user_id' => $this->driverUser->id,
        'driver_id' => 'TEST-DRIVER-001',
        'name' => 'Test Payment Driver',
        'type_id' => $this->driverType->id,
    ]);

    $this->provider = PaymentProvider::query()->create([
        'name' => 'Stripe',
        'type' => 'card',
        'country' => 'US',
        'is_active' => true,
        'status' => 'active',
    ]);
});

function makeEndpointRide(
    User $rider,
    Driver $driver,
    string $paymentMethod = 'Card',
    string $fare = '27.35'
): Ride {
    return Ride::query()->create([
        'ride_custom_id' => 'TEST-'.uniqid(),
        'rider_id' => $rider->id,
        'driver_id' => $driver->id,
        'vehicle_type_id' => null,

        'pickup_address' => 'Test Pickup',
        'pickup_lat' => 41.2565,
        'pickup_lng' => -95.9345,

        'dropoff_address' => 'Test Dropoff',
        'dropoff_lat' => 41.2665,
        'dropoff_lng' => -95.9445,

        'fare' => $fare,

        'payment_method' => $paymentMethod,
        'payment_status' => 'pending',

        'status' => 'pending',
    ]);
}

it('creates a ride payment intent using authoritative ride fare', function () {
    $ride = makeEndpointRide(
        $this->rider,
        $this->driver,
        'Card',
        '27.35'
    );

    /*
     * Deliberately send a malicious client amount.
     *
     * The endpoint must completely ignore it.
     */
    $response = $this
        ->actingAs($this->rider, 'api')
        ->postJson(
            "/api/app/rides/{$ride->id}/payment-intent",
            [
                'amount' => 0.01,
                'currency' => 'eur',
            ]
        );

    $response
        ->assertOk()
        ->assertJson([
            'status' => true,
            'message' => 'Ride payment intent ready.',
        ])
        ->assertJsonPath(
            'data.payment_intent_id',
            'pi_test_tride_ride_123'
        )
        ->assertJsonPath(
            'data.client_secret',
            'pi_test_tride_ride_123_secret_fake'
        )
        ->assertJsonPath(
            'data.amount',
            27.35
        )
        ->assertJsonPath(
            'data.amount_cents',
            2735
        )
        ->assertJsonPath(
            'data.currency',
            'usd'
        )
        ->assertJsonPath(
            'data.ride_id',
            $ride->id
        )
        ->assertJsonPath(
            'data.payment_status',
            'pending'
        );

    expect($this->stripeGateway->calls)
        ->toBe(1);

    expect(
        $this->stripeGateway->lastRequest['amount_cents']
    )->toBe(2735);

    expect(
        $this->stripeGateway->lastRequest['currency']
    )->toBe('USD');

    $this->assertDatabaseHas(
        'payment_transactions',
        [
            'ride_id' => $ride->id,
            'user_id' => $this->rider->id,
            'amount' => '27.35',
            'currency' => 'USD',
            'type' => 'payment',
            'purpose' => 'ride_payment',
            'status' => 'pending',
            'provider_payment_id' => 'pi_test_tride_ride_123',
        ]
    );

    /*
     * Creating a PaymentIntent MUST NOT mark the ride paid.
     */
    $this->assertDatabaseHas(
        'rides',
        [
            'id' => $ride->id,
            'payment_status' => 'pending',
        ]
    );
});

it('reuses the existing stripe payment intent', function () {
    $ride = makeEndpointRide(
        $this->rider,
        $this->driver,
        'Card',
        '19.80'
    );

    $first = $this
        ->actingAs($this->rider, 'api')
        ->postJson(
            "/api/app/rides/{$ride->id}/payment-intent"
        );

    $first->assertOk();

    $second = $this
        ->actingAs($this->rider, 'api')
        ->postJson(
            "/api/app/rides/{$ride->id}/payment-intent"
        );

    $second
        ->assertOk()
        ->assertJsonPath(
            'data.payment_intent_id',
            'pi_test_tride_ride_123'
        );

    expect($this->stripeGateway->calls)
        ->toBe(1);

    expect(
        DB::table('payment_transactions')
            ->where('ride_id', $ride->id)
            ->where('purpose', 'ride_payment')
            ->count()
    )->toBe(1);
});

it('does not allow another rider to create the payment intent', function () {
    $ride = makeEndpointRide(
        $this->rider,
        $this->driver
    );

    $response = $this
        ->actingAs($this->otherRider, 'api')
        ->postJson(
            "/api/app/rides/{$ride->id}/payment-intent"
        );

    $response
        ->assertNotFound()
        ->assertJsonPath(
            'status',
            false
        );

    expect($this->stripeGateway->calls)
        ->toBe(0);

    expect(
        DB::table('payment_transactions')
            ->where('ride_id', $ride->id)
            ->count()
    )->toBe(0);
});

it('refuses payment intent creation for a cash ride', function () {
    $ride = makeEndpointRide(
        $this->rider,
        $this->driver,
        'Cash',
        '22.00'
    );

    $response = $this
        ->actingAs($this->rider, 'api')
        ->postJson(
            "/api/app/rides/{$ride->id}/payment-intent"
        );

    $response
        ->assertStatus(422)
        ->assertJsonPath(
            'status',
            false
        );

    expect($this->stripeGateway->calls)
        ->toBe(0);

    expect(
        DB::table('payment_transactions')
            ->where('ride_id', $ride->id)
            ->count()
    )->toBe(0);
});

it('does not mark the ride paid before stripe succeeds', function () {
    $ride = makeEndpointRide(
        $this->rider,
        $this->driver,
        'Card',
        '44.90'
    );

    $response = $this
        ->actingAs($this->rider, 'api')
        ->postJson(
            "/api/app/rides/{$ride->id}/payment-intent"
        );

    $response->assertOk();

    $ride->refresh();

    expect($ride->payment_status)
        ->toBe('pending');

    $this->assertDatabaseHas(
        'payment_transactions',
        [
            'ride_id' => $ride->id,
            'status' => 'pending',
        ]
    );
});

it('preserves one cent exactly when preparing ride payment ledger', function () {
    $ride = makeEndpointRide(
        $this->rider,
        $this->driver,
        'Card',
        '0.01'
    );

    $response = $this
        ->actingAs($this->rider, 'api')
        ->postJson(
            "/api/app/rides/{$ride->id}/payment-intent"
        );

    $response
        ->assertOk()
        ->assertJsonPath(
            'data.amount_cents',
            1
        );

    expect($this->stripeGateway->calls)
        ->toBe(1);

    expect(
        $this->stripeGateway->lastRequest['amount_cents']
    )->toBe(1);

    $transaction =
        \App\Models\PaymentTransaction::query()
            ->where('ride_id', $ride->id)
            ->where('purpose', 'ride_payment')
            ->firstOrFail();

    expect((string) $transaction->amount)
        ->toBe('0.01');

    expect(
        $transaction->ride_id
    )->toBe($ride->id);
});
