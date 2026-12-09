<?php

use App\Models\PaymentProvider;
use App\Models\Ride;
use App\Models\User;
use App\Services\Payments\RidePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeRidePaymentProvider(): PaymentProvider
{
    return PaymentProvider::query()->create([
        'name' => 'Stripe',
        'type' => 'card',
        'country' => 'US',
        'is_active' => true,
        'status' => 'active',
    ]);
}

function makeRidePaymentUser(): User
{
    return User::factory()->create();
}

function makeCardRideForPayment(
    User $user,
    float $fare = 12.34
): Ride {
    return Ride::query()->create([
        'ride_custom_id' => 'TEST-'.strtoupper(\Illuminate\Support\Str::random(8)),

        'rider_id' => $user->id,

        'driver_id' => null,

        'pickup_address' => 'Test Pickup',

        'pickup_lat' => 41.2565,

        'pickup_lng' => -95.9345,

        'dropoff_address' => 'Test Dropoff',

        'dropoff_lat' => 41.2600,

        'dropoff_lng' => -95.9400,

        'fare' => $fare,

        'payment_method' => 'Card',

        'payment_status' => 'pending',

        'status' => 'searching',
    ]);
}

it('prepares an authoritative ledger entry from the ride fare', function () {
    $provider = makeRidePaymentProvider();

    $rider = makeRidePaymentUser();

    $ride = makeCardRideForPayment(
        $rider,
        17.42
    );

    $transaction = app(
        RidePaymentService::class
    )->prepareCardPayment(
        $ride,
        $rider
    );

    expect($transaction->ride_id)
        ->toBe($ride->id)
        ->and($transaction->user_id)
        ->toBe($rider->id)
        ->and($transaction->payment_provider_id)
        ->toBe($provider->id)
        ->and((float) $transaction->amount)
        ->toBe(17.42)
        ->and($transaction->currency)
        ->toBe('USD')
        ->and($transaction->type)
        ->toBe('payment')
        ->and($transaction->purpose)
        ->toBe('ride_payment')
        ->and($transaction->status)
        ->toBe('pending')
        ->and($transaction->provider_payment_id)
        ->toBeNull();

    $this->assertDatabaseHas(
        'payment_transactions',
        [
            'ride_id' => $ride->id,

            'user_id' => $rider->id,

            'payment_provider_id' => $provider->id,

            'amount' => '17.42',

            'purpose' => 'ride_payment',

            'status' => 'pending',
        ]
    );
});

it('is idempotent when payment preparation is repeated', function () {
    makeRidePaymentProvider();

    $rider = makeRidePaymentUser();

    $ride = makeCardRideForPayment(
        $rider,
        21.55
    );

    $service = app(
        RidePaymentService::class
    );

    $first = $service->prepareCardPayment(
        $ride,
        $rider
    );

    $second = $service->prepareCardPayment(
        $ride,
        $rider
    );

    expect($second->id)
        ->toBe($first->id);

    expect(
        DB::table('payment_transactions')
            ->where('ride_id', $ride->id)
            ->where('purpose', 'ride_payment')
            ->count()
    )->toBe(1);
});

it('refuses payment preparation for another rider', function () {
    makeRidePaymentProvider();

    $owner = makeRidePaymentUser();

    $otherRider = makeRidePaymentUser();

    $ride = makeCardRideForPayment(
        $owner,
        11.25
    );

    expect(
        fn () => app(
            RidePaymentService::class
        )->prepareCardPayment(
            $ride,
            $otherRider
        )
    )->toThrow(
        RuntimeException::class,
        'Ride does not belong to this rider.'
    );

    expect(
        DB::table('payment_transactions')->count()
    )->toBe(0);
});

it('refuses non card rides', function () {
    makeRidePaymentProvider();

    $rider = makeRidePaymentUser();

    $ride = makeCardRideForPayment(
        $rider,
        8.75
    );

    $ride->payment_method = 'Cash';
    $ride->save();

    expect(
        fn () => app(
            RidePaymentService::class
        )->prepareCardPayment(
            $ride,
            $rider
        )
    )->toThrow(
        RuntimeException::class,
        'Ride is not configured for card payment.'
    );

    expect(
        DB::table('payment_transactions')->count()
    )->toBe(0);
});

it('refuses a zero ride fare', function () {
    makeRidePaymentProvider();

    $rider = makeRidePaymentUser();

    $ride = makeCardRideForPayment(
        $rider,
        0
    );

    expect(
        fn () => app(
            RidePaymentService::class
        )->prepareCardPayment(
            $ride,
            $rider
        )
    )->toThrow(
        RuntimeException::class,
        'Ride fare must be greater than zero.'
    );

    expect(
        DB::table('payment_transactions')->count()
    )->toBe(0);
});
