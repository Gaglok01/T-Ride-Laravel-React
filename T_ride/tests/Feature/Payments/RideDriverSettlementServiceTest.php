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
    $this->driverUser = User::factory()->create();

    $typeId = DB::table('types')->insertGetId([
        'type_name' => 'Settlement Test Type',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->driver = Driver::query()->create([
        'user_id' => $this->driverUser->id,
        'driver_id' => 'SETTLEMENT-'.$this->driverUser->id,
        'name' => 'Settlement Test Driver',
        'type_id' => $typeId,
    ]);

    $this->ride = Ride::query()->create([
        'ride_custom_id' => 'SETTLEMENT-'.uniqid(),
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
        'status' => 'in_progress',
    ]);

    $this->provider = PaymentProvider::query()->create([
        'name' => 'Stripe',
        'type' => 'card',
        'country' => 'US',
        'is_active' => true,
        'status' => 'active',
    ]);
});

function createVerifiedSettlementPayment(
    Ride $ride,
    User $rider,
    PaymentProvider $provider
): PaymentTransaction {
    return PaymentTransaction::query()->create([
        'transaction_id' => 'settlement-'.uniqid(),
        'reference' => 'SETTLEMENT-'.uniqid(),
        'payment_provider_id' => $provider->id,
        'user_id' => $rider->id,
        'ride_id' => $ride->id,
        'provider_payment_id' => 'pi_'.uniqid(),
        'provider_charge_id' => 'ch_'.uniqid(),
        'amount' => $ride->fare,
        'currency' => 'USD',
        'type' => 'payment',
        'purpose' => 'ride_payment',
        'status' => 'completed',
        'payment_method' => 'Card',
        'captured_at' => now(),
        'processed_at' => now(),
    ]);
}

it('does not settle before ride completion', function () {
    $this->ride->forceFill([
        'payment_status' => 'paid',
        'status' => 'in_progress',
    ])->save();

    createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeFalse()
        ->and(WalletAccount::query()->count())->toBe(0)
        ->and(
            DB::table('wallet_transactions')
                ->where(
                    'idempotency_key',
                    'driver-earning:ride:'.$this->ride->id
                )
                ->count()
        )->toBe(0);
});

it('does not settle an unpaid completed card ride', function () {
    $this->ride->forceFill([
        'payment_status' => 'pending',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeFalse()
        ->and(WalletAccount::query()->count())->toBe(0);
});

it('does not settle legacy card paid state without verified ledger', function () {
    $this->ride->forceFill([
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeFalse()
        ->and(WalletAccount::query()->count())->toBe(0);
});

it('settles a completed verified paid card ride', function () {
    $this->ride->forceFill([
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeTrue();

    $account = WalletAccount::query()
        ->where('user_id', $this->driverUser->id)
        ->where(
            'account_type',
            WalletAccount::TYPE_DRIVER_EARNINGS
        )
        ->firstOrFail();

    // 20% platform commission => 80% driver share.
    expect($account->available_balance)
        ->toBe('20.00')
        ->and($account->lifetime_earnings)
        ->toBe('20.00');

    expect(
        DB::table('wallet_transactions')
            ->where(
                'idempotency_key',
                'driver-earning:ride:'.$this->ride->id
            )
            ->count()
    )->toBe(1);
});

it('settles the same ride only once', function () {
    $this->ride->forceFill([
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    $service = app(
        RideDriverSettlementService::class
    );

    expect(
        $service->settleIfEligible($this->ride->fresh())
    )->toBeTrue();

    expect(
        $service->settleIfEligible($this->ride->fresh())
    )->toBeTrue();

    $account = WalletAccount::query()
        ->where('user_id', $this->driverUser->id)
        ->where(
            'account_type',
            WalletAccount::TYPE_DRIVER_EARNINGS
        )
        ->firstOrFail();

    expect($account->available_balance)
        ->toBe('20.00')
        ->and($account->lifetime_earnings)
        ->toBe('20.00');

    expect(
        DB::table('wallet_transactions')
            ->where(
                'idempotency_key',
                'driver-earning:ride:'.$this->ride->id
            )
            ->count()
    )->toBe(1);
});

it('does not use new settlement path for non card rides', function () {
    $this->ride->forceFill([
        'payment_method' => 'Cash',
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeFalse()
        ->and(WalletAccount::query()->count())->toBe(0);
});

it('does not settle card payment without provider payment id', function () {
    $this->ride->forceFill([
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    $payment = createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    $payment->forceFill([
        'provider_payment_id' => null,
    ])->save();

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeFalse()
        ->and(WalletAccount::query()->count())->toBe(0);
});

it('does not settle a non usd card payment', function () {
    $this->ride->forceFill([
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    $payment = createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    $payment->forceFill([
        'currency' => 'EUR',
    ])->save();

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeFalse()
        ->and(WalletAccount::query()->count())->toBe(0);
});

it('uses verified payment amount when ride fare changes after payment', function () {
    $this->ride->forceFill([
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    $payment = createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    expect($payment->amount)->toBe('25.00');

    /*
     * Simulate an accidental or later mutation of rides.fare after
     * the authoritative Card payment has already been captured.
     */
    $this->ride->forceFill([
        'fare' => '100.00',
    ])->save();

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeTrue();

    $account = WalletAccount::query()
        ->where('user_id', $this->driverUser->id)
        ->where(
            'account_type',
            WalletAccount::TYPE_DRIVER_EARNINGS
        )
        ->where('currency', 'USD')
        ->firstOrFail();

    /*
     * Payment ledger = $25.00.
     * Platform commission = 20%.
     * Driver earning must therefore remain $20.00,
     * NOT $80.00 from the mutated rides.fare.
     */
    expect($account->available_balance)
        ->toBe('20.00')
        ->and($account->lifetime_earnings)
        ->toBe('20.00');

    $earning = DB::table('wallet_transactions')
        ->where(
            'idempotency_key',
            'driver-earning:ride:'.$this->ride->id
        )
        ->first();

    expect($earning)->not->toBeNull()
        ->and((string) $earning->amount)->toBe('20.00');
});

it('rounds driver share to nearest cent using exact decimal arithmetic', function () {
    PlatformCommissionSetting::query()
        ->where('service_type', 'ride')
        ->update([
            'commission_percent' => '33.33',
        ]);

    $this->ride->forceFill([
        'fare' => '10.01',
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    $payment = createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    expect($payment->amount)->toBe('10.01');

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeTrue();

    /*
     * Driver share:
     *
     * 100.00 - 33.33 = 66.67%
     * 10.01 * 66.67 / 100 = 6.673667
     *
     * Half-up to cents => 6.67.
     */
    $account = WalletAccount::query()
        ->where('user_id', $this->driverUser->id)
        ->where(
            'account_type',
            WalletAccount::TYPE_DRIVER_EARNINGS
        )
        ->where('currency', 'USD')
        ->firstOrFail();

    expect($account->available_balance)
        ->toBe('6.67')
        ->and($account->lifetime_earnings)
        ->toBe('6.67');
});

it('rounds an exact half cent up for driver settlement', function () {
    PlatformCommissionSetting::query()
        ->where('service_type', 'ride')
        ->update([
            'commission_percent' => '50.00',
        ]);

    $this->ride->forceFill([
        'fare' => '0.03',
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    $settled = app(
        RideDriverSettlementService::class
    )->settleIfEligible($this->ride->fresh());

    expect($settled)->toBeTrue();

    /*
     * $0.03 * 50% = $0.015.
     * Financial half-up rounding => $0.02.
     */
    $account = WalletAccount::query()
        ->where('user_id', $this->driverUser->id)
        ->where(
            'account_type',
            WalletAccount::TYPE_DRIVER_EARNINGS
        )
        ->where('currency', 'USD')
        ->firstOrFail();

    expect($account->available_balance)
        ->toBe('0.02')
        ->and($account->lifetime_earnings)
        ->toBe('0.02');
});

it('fails closed when active ride commission setting is missing', function () {
    $this->ride->forceFill([
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    PlatformCommissionSetting::query()
        ->where('service_type', 'ride')
        ->delete();

    expect(
        PlatformCommissionSetting::query()
            ->where('service_type', 'ride')
            ->count()
    )->toBe(0);

    expect(
        fn () => app(
            RideDriverSettlementService::class
        )->settleIfEligible($this->ride->fresh())
    )->toThrow(
        RuntimeException::class,
        'Active platform commission setting not found.'
    );

    /*
     * Settlement must fail closed.
     *
     * In particular, it must not call percentFor(), because that legacy
     * helper would silently recreate a default 20% commission setting.
     */
    expect(
        PlatformCommissionSetting::query()
            ->where('service_type', 'ride')
            ->count()
    )->toBe(0)
        ->and(
            WalletAccount::query()
                ->where('user_id', $this->driverUser->id)
                ->where(
                    'account_type',
                    WalletAccount::TYPE_DRIVER_EARNINGS
                )
                ->where('currency', 'USD')
                ->count()
        )->toBe(0)
        ->and(
            DB::table('wallet_transactions')
                ->where(
                    'idempotency_key',
                    'driver-earning:ride:'.$this->ride->id
                )
                ->count()
        )->toBe(0);
});

it('fails closed when ride commission setting is inactive', function () {
    $this->ride->forceFill([
        'payment_status' => 'paid',
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    createVerifiedSettlementPayment(
        $this->ride,
        $this->rider,
        $this->provider
    );

    PlatformCommissionSetting::query()
        ->where('service_type', 'ride')
        ->update([
            'is_active' => false,
        ]);

    expect(
        fn () => app(
            RideDriverSettlementService::class
        )->settleIfEligible($this->ride->fresh())
    )->toThrow(
        RuntimeException::class,
        'Active platform commission setting not found.'
    );

    $commission = PlatformCommissionSetting::query()
        ->where('service_type', 'ride')
        ->firstOrFail();

    /*
     * The existing inactive configuration must remain untouched.
     * Settlement must not replace/reactivate it with a default value.
     */
    expect($commission->is_active)
        ->toBeFalse()
        ->and(
            PlatformCommissionSetting::query()
                ->where('service_type', 'ride')
                ->count()
        )->toBe(1)
        ->and(
            WalletAccount::query()
                ->where('user_id', $this->driverUser->id)
                ->where(
                    'account_type',
                    WalletAccount::TYPE_DRIVER_EARNINGS
                )
                ->where('currency', 'USD')
                ->count()
        )->toBe(0)
        ->and(
            DB::table('wallet_transactions')
                ->where(
                    'idempotency_key',
                    'driver-earning:ride:'.$this->ride->id
                )
                ->count()
        )->toBe(0);
});
