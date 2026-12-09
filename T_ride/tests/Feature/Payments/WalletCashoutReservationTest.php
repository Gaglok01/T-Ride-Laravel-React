<?php

use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Payments\WalletAccountService;
use App\Services\Payments\WalletLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');
});

it('atomically reserves available driver funds for cashout', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $account->available_balance = '100.00';
    $account->save();

    app(WalletLedgerService::class)->reserveAvailable(
        account: $account,
        amount: '40.00',
        transactionType: 'cashout_reservation',
        sourceType: 'withdrawal',
        sourceId: '1001',
        idempotencyKey: 'cashout:1001:reserve',
        description: 'Driver cashout reservation',
    );

    $account->refresh();

    expect($account->available_balance)
        ->toBe('60.00')
        ->and($account->reserved_balance)
        ->toBe('40.00');

    $entry = DB::table('wallet_transactions')
        ->where('idempotency_key', 'cashout:1001:reserve')
        ->first();

    expect($entry)
        ->not->toBeNull()
        ->and($entry->transaction_type)
        ->toBe('cashout_reservation')
        ->and($entry->status)
        ->toBe('pending');
});

it('rejects cashout above available balance without moving money', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $account->available_balance = '100.00';
    $account->save();

    expect(
        fn () => app(WalletLedgerService::class)->reserveAvailable(
            account: $account,
            amount: '101.00',
            transactionType: 'cashout_reservation',
            sourceType: 'withdrawal',
            sourceId: '1002',
            idempotencyKey: 'cashout:1002:reserve',
            description: 'Driver cashout reservation',
        )
    )->toThrow(
        InvalidArgumentException::class,
        'Insufficient available balance'
    );

    $account->refresh();

    expect($account->available_balance)
        ->toBe('100.00')
        ->and($account->reserved_balance)
        ->toBe('0.00');

    expect(
        DB::table('wallet_transactions')
            ->where('idempotency_key', 'cashout:1002:reserve')
            ->count()
    )->toBe(0);
});

it('does not reserve the same cashout twice', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $account->available_balance = '100.00';
    $account->save();

    $arguments = [
        'account' => $account,
        'amount' => '40.00',
        'transactionType' => 'cashout_reservation',
        'sourceType' => 'withdrawal',
        'sourceId' => '1003',
        'idempotencyKey' => 'cashout:1003:reserve',
        'description' => 'Driver cashout reservation',
    ];

    $first = app(WalletLedgerService::class)
        ->reserveAvailable(...$arguments);

    $second = app(WalletLedgerService::class)
        ->reserveAvailable(...$arguments);

    $account->refresh();

    expect($account->available_balance)
        ->toBe('60.00')
        ->and($account->reserved_balance)
        ->toBe('40.00')
        ->and($first->id)
        ->toBe($second->id);

    expect(
        DB::table('wallet_transactions')
            ->where('idempotency_key', 'cashout:1003:reserve')
            ->count()
    )->toBe(1);
});

it('releases reserved cashout funds back to available balance', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $account->available_balance = '60.00';
    $account->reserved_balance = '40.00';
    $account->save();

    app(WalletLedgerService::class)->releaseReserved(
        account: $account,
        amount: '40.00',
        sourceType: 'withdrawal',
        sourceId: '2001',
        idempotencyKey: 'cashout:2001:release',
        description: 'Driver cashout released',
    );

    $account->refresh();

    expect($account->available_balance)
        ->toBe('100.00')
        ->and($account->reserved_balance)
        ->toBe('0.00');

    expect(
        DB::table('wallet_transactions')
            ->where('idempotency_key', 'cashout:2001:release')
            ->count()
    )->toBe(1);
});

it('settles reserved cashout funds after successful payout', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $account->available_balance = '60.00';
    $account->reserved_balance = '40.00';
    $account->save();

    app(WalletLedgerService::class)->settleReserved(
        account: $account,
        amount: '40.00',
        sourceType: 'withdrawal',
        sourceId: '2002',
        idempotencyKey: 'cashout:2002:settle',
        description: 'Driver cashout paid',
    );

    $account->refresh();

    expect($account->available_balance)
        ->toBe('60.00')
        ->and($account->reserved_balance)
        ->toBe('0.00');

    expect(
        DB::table('wallet_transactions')
            ->where('idempotency_key', 'cashout:2002:settle')
            ->count()
    )->toBe(1);
});

it('does not release the same cashout twice', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $account->available_balance = '60.00';
    $account->reserved_balance = '40.00';
    $account->save();

    $arguments = [
        'account' => $account,
        'amount' => '40.00',
        'sourceType' => 'withdrawal',
        'sourceId' => '2003',
        'idempotencyKey' => 'cashout:2003:release',
        'description' => 'Driver cashout released',
    ];

    app(WalletLedgerService::class)->releaseReserved(...$arguments);
    app(WalletLedgerService::class)->releaseReserved(...$arguments);

    $account->refresh();

    expect($account->available_balance)
        ->toBe('100.00')
        ->and($account->reserved_balance)
        ->toBe('0.00');

    expect(
        DB::table('wallet_transactions')
            ->where('idempotency_key', 'cashout:2003:release')
            ->count()
    )->toBe(1);
});

it('does not settle the same cashout twice', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $account->available_balance = '60.00';
    $account->reserved_balance = '40.00';
    $account->save();

    $arguments = [
        'account' => $account,
        'amount' => '40.00',
        'sourceType' => 'withdrawal',
        'sourceId' => '2004',
        'idempotencyKey' => 'cashout:2004:settle',
        'description' => 'Driver cashout paid',
    ];

    app(WalletLedgerService::class)->settleReserved(...$arguments);
    app(WalletLedgerService::class)->settleReserved(...$arguments);

    $account->refresh();

    expect($account->available_balance)
        ->toBe('60.00')
        ->and($account->reserved_balance)
        ->toBe('0.00');

    expect(
        DB::table('wallet_transactions')
            ->where('idempotency_key', 'cashout:2004:settle')
            ->count()
    )->toBe(1);
});
