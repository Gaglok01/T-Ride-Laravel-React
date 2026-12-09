<?php

use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Payments\DriverEarningService;
use App\Services\Payments\WalletAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');
});

it('recovers existing driver debt before making the remaining earning available', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $account->debt_balance = '10.00';
    $account->save();

    $service = app(DriverEarningService::class);

    $service->creditEarning(
        account: $account,
        amount: '25.00',
        sourceType: 'ride',
        sourceId: '915',
        idempotencyKey: 'driver-earning:ride:915',
        description: 'Ride 915 driver earning',
        metadata: [
            'ride_id' => 915,
        ],
    );

    $account->refresh();

    expect($account->debt_balance)
        ->toBe('0.00')
        ->and($account->available_balance)
        ->toBe('15.00')
        ->and($account->lifetime_earnings)
        ->toBe('25.00');

    $entries = DB::table('wallet_transactions')
        ->where('wallet_account_id', $account->id)
        ->orderBy('id')
        ->get();

    expect($entries)->toHaveCount(2);

    expect($entries[0]->transaction_type)
        ->toBe('debt_recovery')
        ->and($entries[0]->amount)
        ->toBe('10.00');

    expect($entries[1]->transaction_type)
        ->toBe('driver_earning')
        ->and($entries[1]->bucket)
        ->toBe('available')
        ->and($entries[1]->amount)
        ->toBe('15.00');
});

it('does not apply the same driver earning twice', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $account->debt_balance = '10.00';
    $account->save();

    $service = app(DriverEarningService::class);

    $arguments = [
        'account' => $account,
        'amount' => '25.00',
        'sourceType' => 'ride',
        'sourceId' => '916',
        'idempotencyKey' => 'driver-earning:ride:916',
        'description' => 'Ride 916 driver earning',
        'metadata' => [
            'ride_id' => 916,
        ],
    ];

    $service->creditEarning(...$arguments);
    $service->creditEarning(...$arguments);

    $account->refresh();

    expect($account->debt_balance)
        ->toBe('0.00')
        ->and($account->available_balance)
        ->toBe('15.00')
        ->and($account->lifetime_earnings)
        ->toBe('25.00');

    expect(
        DB::table('wallet_transactions')
            ->where('wallet_account_id', $account->id)
            ->where('source_type', 'ride')
            ->where('source_id', '916')
            ->count()
    )->toBe(2);

    expect(
        DB::table('wallet_transactions')
            ->where('idempotency_key', 'driver-earning:ride:916')
            ->count()
    )->toBe(1);

    expect(
        DB::table('wallet_transactions')
            ->where(
                'idempotency_key',
                'driver-earning:ride:916:debt-recovery'
            )
            ->count()
    )->toBe(1);
});
