<?php

use App\Models\Driver;
use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Payments\DriverWalletAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function createWalletProvisioningDriver(): array
{
    $user = User::factory()->create();

    $typeId = DB::table('types')->value('id');

    if (! $typeId) {
        $typeId = DB::table('types')->insertGetId([
            'type_custom_id' => 'TYPE-WALLET-TEST',
            'type_name' => 'Wallet Test Vehicle',
            'description' => 'Test vehicle type',
            'capacity' => 4,
            'max_weight' => 1000,
            'service_type' => 'ride',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $driver = Driver::query()->create([
        'user_id' => $user->id,
        'driver_id' => 'DRV-WALLET-'.uniqid(),
        'name' => 'Wallet Provisioning Driver',
        'type_id' => $typeId,
    ]);

    return [$user, $driver];
}

it('creates a driver earnings wallet with zero balances', function () {
    [$user] = createWalletProvisioningDriver();

    $account = app(
        DriverWalletAccountService::class
    )->resolveOrCreate($user);

    expect($account->user_id)
        ->toBe($user->id)
        ->and($account->account_type)
        ->toBe(WalletAccount::TYPE_DRIVER_EARNINGS)
        ->and($account->currency)
        ->toBe('USD')
        ->and($account->pending_balance)
        ->toBe('0.00')
        ->and($account->available_balance)
        ->toBe('0.00')
        ->and($account->reserved_balance)
        ->toBe('0.00')
        ->and($account->debt_balance)
        ->toBe('0.00')
        ->and($account->lifetime_earnings)
        ->toBe('0.00');

    expect(
        WalletAccount::query()
            ->where('user_id', $user->id)
            ->where(
                'account_type',
                WalletAccount::TYPE_DRIVER_EARNINGS
            )
            ->count()
    )->toBe(1);
});

it('reuses the same driver earnings wallet', function () {
    [$user] = createWalletProvisioningDriver();

    $service = app(
        DriverWalletAccountService::class
    );

    $first = $service->resolveOrCreate($user);
    $second = $service->resolveOrCreate($user);

    expect($second->id)->toBe($first->id);

    expect(
        WalletAccount::query()
            ->where('user_id', $user->id)
            ->where(
                'account_type',
                WalletAccount::TYPE_DRIVER_EARNINGS
            )
            ->count()
    )->toBe(1);
});

it('does not modify an existing driver earnings wallet', function () {
    [$user] = createWalletProvisioningDriver();

    $existing = WalletAccount::query()->create([
        'user_id' => $user->id,
        'account_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
        'currency' => 'USD',
        'pending_balance' => '1.00',
        'available_balance' => '12.34',
        'reserved_balance' => '2.00',
        'debt_balance' => '3.00',
        'lifetime_earnings' => '50.00',
    ]);

    $resolved = app(
        DriverWalletAccountService::class
    )->resolveOrCreate($user);

    expect($resolved->id)
        ->toBe($existing->id)
        ->and($resolved->available_balance)
        ->toBe('12.34')
        ->and($resolved->reserved_balance)
        ->toBe('2.00')
        ->and($resolved->debt_balance)
        ->toBe('3.00')
        ->and($resolved->lifetime_earnings)
        ->toBe('50.00');
});

it('refuses to provision driver earnings for a non driver user', function () {
    $user = User::factory()->create();

    expect(
        fn () => app(
            DriverWalletAccountService::class
        )->resolveOrCreate($user)
    )->toThrow(
        RuntimeException::class,
        'Driver earnings wallet requires a driver user.'
    );

    expect(
        WalletAccount::query()
            ->where('user_id', $user->id)
            ->count()
    )->toBe(0);
});

it('creates and reuses usd driver wallet when another currency exists', function () {
    $driverUser = User::factory()->create();

    $typeId = DB::table('types')->insertGetId([
        'type_name' => 'Currency Test Type',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Driver::query()->create([
        'user_id' => $driverUser->id,
        'driver_id' => 'CURRENCY-'.$driverUser->id,
        'name' => 'Currency Test Driver',
        'type_id' => $typeId,
    ]);

    $eur = WalletAccount::query()->create([
        'user_id' => $driverUser->id,
        'account_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
        'currency' => 'EUR',
        'pending_balance' => '0.00',
        'available_balance' => '12.34',
        'reserved_balance' => '0.00',
        'debt_balance' => '0.00',
        'lifetime_earnings' => '12.34',
    ]);

    $service = app(
        \App\Services\Payments\DriverWalletAccountService::class
    );

    $usdFirst = $service->resolveOrCreate($driverUser);
    $usdSecond = $service->resolveOrCreate($driverUser);

    expect($usdFirst->currency)->toBe('USD')
        ->and($usdSecond->id)->toBe($usdFirst->id)
        ->and($usdFirst->id)->not->toBe($eur->id)
        ->and(
            WalletAccount::query()
                ->where('user_id', $driverUser->id)
                ->count()
        )->toBe(2)
        ->and($eur->fresh()->available_balance)->toBe('12.34');
});
