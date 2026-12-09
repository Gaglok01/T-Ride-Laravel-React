<?php

use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Payments\WalletAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');
});

it('gets or creates one driver earnings account for a user', function () {
    $user = User::factory()->create();

    $service = app(WalletAccountService::class);

    $first = $service->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $second = $service->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    expect($first)
        ->toBeInstanceOf(WalletAccount::class)
        ->and($first->user_id)->toBe($user->id)
        ->and($first->account_type)->toBe(WalletAccount::TYPE_DRIVER_EARNINGS)
        ->and($first->currency)->toBe('USD');

    expect($second->id)->toBe($first->id);

    expect(
        WalletAccount::query()
            ->where('user_id', $user->id)
            ->where('account_type', WalletAccount::TYPE_DRIVER_EARNINGS)
            ->where('currency', 'USD')
            ->count()
    )->toBe(1);
});

it('rejects an unsupported account type', function () {
    $user = User::factory()->create();

    $service = app(WalletAccountService::class);

    expect(
        fn () => $service->getOrCreate($user, 'unknown_account', 'USD')
    )->toThrow(
        InvalidArgumentException::class,
        'Unsupported wallet account type'
    );

    expect(WalletAccount::where('user_id', $user->id)->count())
        ->toBe(0);
});

it('rejects a non USD wallet in US V1', function () {
    $user = User::factory()->create();

    $service = app(WalletAccountService::class);

    expect(
        fn () => $service->getOrCreate(
            $user,
            WalletAccount::TYPE_DRIVER_EARNINGS,
            'EUR'
        )
    )->toThrow(
        InvalidArgumentException::class,
        'Unsupported wallet currency'
    );

    expect(WalletAccount::where('user_id', $user->id)->count())
        ->toBe(0);
});

it('normalizes lowercase USD currency', function () {
    $user = User::factory()->create();

    $service = app(WalletAccountService::class);

    $account = $service->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'usd'
    );

    expect($account->currency)->toBe('USD');

    expect(
        WalletAccount::where('user_id', $user->id)
            ->where('account_type', WalletAccount::TYPE_DRIVER_EARNINGS)
            ->count()
    )->toBe(1);
});
