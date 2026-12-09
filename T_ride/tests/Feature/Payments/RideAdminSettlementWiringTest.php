<?php

use App\Models\Driver;
use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\PlatformCommissionSetting;
use App\Models\Ride;
use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Payments\RideDriverSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');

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
        'type_name' => 'Admin Settlement Wiring Type',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->driver = Driver::query()->create([
        'user_id' => $this->driverUser->id,
        'driver_id' => 'ADMIN-WIRE-'.$this->driverUser->id,
        'name' => 'Admin Settlement Wiring Driver',
        'type_id' => $typeId,
    ]);

    $this->ride = Ride::query()->create([
        'ride_custom_id' => 'ADMIN-WIRE-'.uniqid(),
        'rider_id' => $this->rider->id,
        'driver_id' => $this->driver->id,

        'pickup_address' => '100 Admin Test Pickup St',
        'pickup_lat' => 41.2565,
        'pickup_lng' => -95.9345,

        'dropoff_address' => '200 Admin Test Dropoff St',
        'dropoff_lat' => 41.2665,
        'dropoff_lng' => -95.9245,

        'fare' => '25.00',
        'service_type' => 'ride',

        'payment_method' => 'Card',
        'payment_status' => 'pending',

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
});

function createCompletedAdminCardPayment(
    Ride $ride,
    User $rider,
    PaymentProvider $provider
): PaymentTransaction {
    return PaymentTransaction::query()->create([
        'transaction_id' => 'admin-wire-tx-'.uniqid(),
        'reference' => 'ADMIN-WIRE-'.uniqid(),

        'payment_provider_id' => $provider->id,
        'user_id' => $rider->id,
        'ride_id' => $ride->id,

        'provider_payment_id' => 'pi_admin_wire_'.uniqid(),
        'provider_charge_id' => 'ch_admin_wire_'.uniqid(),

        'amount' => '25.00',
        'currency' => 'USD',

        'type' => 'payment',
        'purpose' => 'ride_payment',
        'status' => 'completed',

        'payment_method' => 'Card',
        'captured_at' => now(),

        'metadata' => [
            'ride_id' => $ride->id,
            'rider_id' => $rider->id,
            'source' => 'admin_wiring_test',
            'stripe_created' => true,
        ],
    ]);
}

function assertSingleAdminDriverEarning(
    Ride $ride,
    User $driverUser
): void {
    $account = WalletAccount::query()
        ->where('user_id', $driverUser->id)
        ->where(
            'account_type',
            WalletAccount::TYPE_DRIVER_EARNINGS
        )
        ->where('currency', 'USD')
        ->firstOrFail();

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

    expect(
        DB::table('wallet_transactions')
            ->where('user_id', $driverUser->id)
            ->where('transaction_type', 'ride_earning')
            ->where('reference_id', $ride->id)
            ->count()
    )->toBe(0);

    expect(
        number_format(
            (float) $driverUser->fresh()->wallet_balance,
            2,
            '.',
            ''
        )
    )->toBe('7.50');
}

it('settles a verified paid card ride when admin completes it', function () {
    createCompletedAdminCardPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    /*
     * Simulate the state produced by verified Stripe success
     * before operational completion.
     */
    $this->ride->forceFill([
        'payment_status' => 'paid',
    ])->save();

    /*
     * Call the controller directly.
     *
     * Authentication of the surrounding admin route is independent
     * from the settlement behavior under test.
     */
    $response = app(
        \App\Http\Controllers\Api\RideController::class
    )->updateStatus(
        \Illuminate\Http\Request::create(
            '/api/admin/rides/'.$this->ride->id.'/status',
            'PUT',
            ['status' => 'completed']
        ),
        $this->ride->id
    );

    expect($response->getStatusCode())->toBe(200);

    expect($this->ride->fresh()->status)
        ->toBe('completed')
        ->and($this->ride->fresh()->payment_status)
        ->toBe('paid');

    assertSingleAdminDriverEarning(
        $this->ride,
        $this->driverUser
    );
});

it('does not settle admin completed card ride before verified payment', function () {
    /*
     * Even if an authoritative Stripe PaymentIntent id exists,
     * a pending ledger is not sufficient for settlement.
     */
    PaymentTransaction::query()->create([
        'transaction_id' => 'admin-pending-'.uniqid(),
        'reference' => 'ADMIN-PENDING-'.uniqid(),

        'payment_provider_id' => $this->provider->id,
        'user_id' => $this->rider->id,
        'ride_id' => $this->ride->id,

        'provider_payment_id' => 'pi_admin_pending_'.uniqid(),

        'amount' => '25.00',
        'currency' => 'USD',

        'type' => 'payment',
        'purpose' => 'ride_payment',
        'status' => 'pending',

        'payment_method' => 'Card',
    ]);

    $response = app(
        \App\Http\Controllers\Api\RideController::class
    )->updateStatus(
        \Illuminate\Http\Request::create(
            '/api/admin/rides/'.$this->ride->id.'/status',
            'PUT',
            ['status' => 'completed']
        ),
        $this->ride->id
    );

    expect($response->getStatusCode())->toBe(200);

    expect($this->ride->fresh()->status)
        ->toBe('completed')
        ->and($this->ride->fresh()->payment_status)
        ->toBe('pending');

    expect(
        WalletAccount::query()
            ->where('user_id', $this->driverUser->id)
            ->count()
    )->toBe(0);

    expect(
        DB::table('wallet_transactions')
            ->where(
                'idempotency_key',
                'driver-earning:ride:'.$this->ride->id
            )
            ->count()
    )->toBe(0);
});

it('keeps admin card settlement idempotent', function () {
    createCompletedAdminCardPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    $this->ride->forceFill([
        'payment_status' => 'paid',
    ])->save();

    $request = fn () => \Illuminate\Http\Request::create(
        '/api/admin/rides/'.$this->ride->id.'/status',
        'PUT',
        ['status' => 'completed']
    );

    $controller = app(
        \App\Http\Controllers\Api\RideController::class
    );

    $controller->updateStatus(
        $request(),
        $this->ride->id
    );

    /*
     * Repeat admin completion.
     */
    $controller->updateStatus(
        $request(),
        $this->ride->id
    );

    /*
     * Also invoke the shared settlement service again,
     * representing another event path.
     */
    app(RideDriverSettlementService::class)
        ->settleIfEligible($this->ride->fresh());

    assertSingleAdminDriverEarning(
        $this->ride,
        $this->driverUser
    );
});
