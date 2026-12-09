<?php

use App\Models\Driver;
use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\PlatformCommissionSetting;
use App\Models\Ride;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');

    config([
        'services.stripe.webhook_secret' => 'whsec_test_settlement_wiring',
    ]);

    PlatformCommissionSetting::query()->updateOrCreate(
        ['service_type' => 'ride'],
        [
            'commission_percent' => 20.00,
            'is_active' => true,
        ]
    );

    $this->rider = User::factory()->create();

    $this->driverUser = User::factory()->create([
        'wallet_balance' => 7.50,
    ]);

    $typeId = DB::table('types')->insertGetId([
        'type_name' => 'Settlement Wiring Type',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->driver = Driver::query()->create([
        'user_id' => $this->driverUser->id,
        'driver_id' => 'WIRE-'.$this->driverUser->id,
        'name' => 'Settlement Wiring Driver',
        'type_id' => $typeId,
    ]);

    $this->ride = Ride::query()->create([
        'ride_custom_id' => 'WIRE-'.uniqid(),
        'rider_id' => $this->rider->id,
        'driver_id' => $this->driver->id,

        'pickup_address' => '100 Test Pickup St',
        'pickup_lat' => 41.2565,
        'pickup_lng' => -95.9345,

        'dropoff_address' => '200 Test Dropoff St',
        'dropoff_lat' => 41.2665,
        'dropoff_lng' => -95.9245,

        'fare' => '25.00',
        'service_type' => 'ride',

        'payment_method' => 'Card',
        'payment_status' => 'pending',

        /*
         * Driver completion endpoint only permits:
         * in_progress -> completed.
         */
        'status' => 'in_progress',
        'started_at' => now(),
    ]);

    $this->provider = PaymentProvider::query()->create([
        'name' => 'Stripe',
        'type' => 'card',
        'country' => 'US',
        'is_active' => true,
        'status' => 'active',
    ]);

    $this->transaction = PaymentTransaction::query()->create([
        'transaction_id' => 'wire-tx-'.uniqid(),
        'reference' => 'WIRE-'.uniqid(),

        'payment_provider_id' => $this->provider->id,
        'user_id' => $this->rider->id,
        'ride_id' => $this->ride->id,

        'provider_payment_id' => 'pi_wire_'.uniqid(),
        'provider_charge_id' => null,

        'amount' => '25.00',
        'currency' => 'USD',

        'type' => 'payment',
        'purpose' => 'ride_payment',
        'status' => 'pending',

        'payment_method' => 'Card',

        'metadata' => [
            'ride_id' => $this->ride->id,
            'rider_id' => $this->rider->id,
            'source' => 'wiring_test',
            'stripe_created' => true,
        ],
    ]);
});

function wiringStripePayload(
    PaymentTransaction $transaction
): string {
    return json_encode([
        'id' => 'evt_wire_'.uniqid(),
        'object' => 'event',
        'type' => 'payment_intent.succeeded',

        'data' => [
            'object' => [
                'id' => $transaction->provider_payment_id,
                'object' => 'payment_intent',

                'amount' => 2500,
                'amount_received' => 2500,
                'currency' => 'usd',

                'status' => 'succeeded',
                'latest_charge' => 'ch_wire_'.uniqid(),

                'metadata' => [
                    'payment_transaction_id' => (string) $transaction->id,

                    'ride_id' => (string) $transaction->ride_id,

                    'rider_id' => (string) $transaction->user_id,

                    'purpose' => 'ride_payment',
                ],
            ],
        ],
    ], JSON_THROW_ON_ERROR);
}

function wiringStripeSignature(
    string $payload,
    string $secret
): string {
    $timestamp = time();

    $signature = hash_hmac(
        'sha256',
        $timestamp.'.'.$payload,
        $secret
    );

    return 't='.$timestamp.',v1='.$signature;
}

function postWiringStripeWebhook(
    string $payload
) {
    $secret = config(
        'services.stripe.webhook_secret'
    );

    return test()->call(
        'POST',
        '/api/stripe/ride-payments/webhook',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => wiringStripeSignature(
                $payload,
                $secret
            ),
        ],
        $payload
    );
}

function assertSingleNewDriverEarning(
    Ride $ride,
    User $driverUser
): void {
    $account = WalletAccount::query()
        ->where('user_id', $driverUser->id)
        ->where(
            'account_type',
            WalletAccount::TYPE_DRIVER_EARNINGS
        )
        ->firstOrFail();

    /*
     * $25 gross, 20% platform commission:
     * driver receives $20.
     */
    expect($account->available_balance)
        ->toBe('20.00')
        ->and($account->lifetime_earnings)
        ->toBe('20.00');

    expect(
        DB::table('wallet_transactions')
            ->where(
                'idempotency_key',
                'driver-earning:ride:'.$ride->id
            )
            ->count()
    )->toBe(1);

    /*
     * Card must never enter the historical
     * ride_earning wallet path.
     */
    expect(
        DB::table('wallet_transactions')
            ->where('user_id', $driverUser->id)
            ->where(
                'transaction_type',
                'ride_earning'
            )
            ->where(
                'reference_id',
                $ride->id
            )
            ->count()
    )->toBe(0);

    /*
     * Historical users.wallet_balance must remain
     * untouched for Card.
     */
    expect(
        number_format(
            (float) $driverUser->fresh()->wallet_balance,
            2,
            '.',
            ''
        )
    )->toBe('7.50');
}

it('settles exactly once when stripe succeeds before driver completion', function () {
    $payload = wiringStripePayload(
        $this->transaction
    );

    /*
     * Event 1: Stripe succeeds while ride is still
     * operationally in progress.
     */
    postWiringStripeWebhook($payload)
        ->assertOk()
        ->assertJson([
            'received' => true,
            'handled' => true,
        ]);

    expect($this->ride->fresh()->payment_status)
        ->toBe('paid');

    expect(
        WalletAccount::query()
            ->where(
                'user_id',
                $this->driverUser->id
            )
            ->count()
    )->toBe(0);

    /*
     * Event 2: driver completes the ride.
     */
    $this->actingAs(
        $this->driverUser,
        'api'
    );

    $this->postJson(
        '/api/app/driver/ride/'.
        $this->ride->id.
        '/complete'
    )
        ->assertOk()
        ->assertJson([
            'status' => true,
        ]);

    expect($this->ride->fresh()->status)
        ->toBe('completed')
        ->and(
            $this->ride->fresh()->payment_status
        )->toBe('paid');

    assertSingleNewDriverEarning(
        $this->ride,
        $this->driverUser
    );

    /*
     * Duplicate Stripe delivery must remain harmless.
     */
    postWiringStripeWebhook($payload)
        ->assertOk();

    assertSingleNewDriverEarning(
        $this->ride,
        $this->driverUser
    );
});

it('settles exactly once when driver completes before stripe succeeds', function () {
    /*
     * Event 1: driver completes while Card is unpaid.
     */
    $this->actingAs(
        $this->driverUser,
        'api'
    );

    $this->postJson(
        '/api/app/driver/ride/'.
        $this->ride->id.
        '/complete'
    )
        ->assertOk()
        ->assertJson([
            'status' => true,
        ]);

    expect($this->ride->fresh()->status)
        ->toBe('completed')
        ->and(
            $this->ride->fresh()->payment_status
        )->toBe('pending');

    expect(
        WalletAccount::query()
            ->where(
                'user_id',
                $this->driverUser->id
            )
            ->count()
    )->toBe(0);

    expect(
        DB::table('wallet_transactions')
            ->where('user_id', $this->driverUser->id)
            ->where(
                'transaction_type',
                'ride_earning'
            )
            ->where(
                'reference_id',
                $this->ride->id
            )
            ->count()
    )->toBe(0);

    /*
     * Event 2: signed Stripe success arrives later.
     */
    $payload = wiringStripePayload(
        $this->transaction
    );

    postWiringStripeWebhook($payload)
        ->assertOk()
        ->assertJson([
            'received' => true,
            'handled' => true,
        ]);

    expect($this->ride->fresh()->payment_status)
        ->toBe('paid');

    assertSingleNewDriverEarning(
        $this->ride,
        $this->driverUser
    );

    /*
     * Duplicate Stripe delivery must not pay twice.
     */
    postWiringStripeWebhook($payload)
        ->assertOk();

    assertSingleNewDriverEarning(
        $this->ride,
        $this->driverUser
    );
});
