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

it('credits an available balance only once for the same idempotency key', function () {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $service = app(WalletLedgerService::class);

    $first = $service->creditAvailable(
        account: $account,
        amount: '25.00',
        transactionType: 'driver_earning',
        sourceType: 'ride',
        sourceId: '912',
        idempotencyKey: 'driver-earning:ride:912',
        description: 'Test driver earning',
        metadata: [
            'ride_id' => 912,
        ],
    );

    $second = $service->creditAvailable(
        account: $account,
        amount: '25.00',
        transactionType: 'driver_earning',
        sourceType: 'ride',
        sourceId: '912',
        idempotencyKey: 'driver-earning:ride:912',
        description: 'Test driver earning',
        metadata: [
            'ride_id' => 912,
        ],
    );

    $account->refresh();

    expect($account->available_balance)
        ->toBe('25.00');

    expect($first->id)
        ->toBe($second->id);

    expect(
        DB::table('wallet_transactions')
            ->where(
                'idempotency_key',
                'driver-earning:ride:912'
            )
            ->count()
    )->toBe(1);

    $ledger = DB::table('wallet_transactions')
        ->where(
            'idempotency_key',
            'driver-earning:ride:912'
        )
        ->first();

    expect((int) $ledger->wallet_account_id)
        ->toBe($account->id)
        ->and($ledger->currency)->toBe('USD')
        ->and($ledger->bucket)->toBe('available')
        ->and($ledger->amount)->toBe('25.00')
        ->and($ledger->balance_before)->toBe('0.00')
        ->and($ledger->balance_after)->toBe('25.00');
});


it('rejects a non-positive available credit amount without changing the wallet', function (string $amount) {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $service = app(WalletLedgerService::class);

    expect(
        fn () => $service->creditAvailable(
            account: $account,
            amount: $amount,
            transactionType: 'driver_earning',
            sourceType: 'ride',
            sourceId: '913',
            idempotencyKey: "driver-earning:ride:913:{$amount}",
            description: 'Invalid driver earning',
        )
    )->toThrow(
        InvalidArgumentException::class,
        'Credit amount must be greater than zero'
    );

    $account->refresh();

    expect($account->available_balance)->toBe('0.00');

    expect(
        DB::table('wallet_transactions')
            ->where('wallet_account_id', $account->id)
            ->count()
    )->toBe(0);
})->with([
    'zero amount' => ['0.00'],
    'negative amount' => ['-25.00'],
]);


it('rejects malformed or over-precision credit amounts without changing the wallet', function (string $amount) {
    $user = User::factory()->create();

    $account = app(WalletAccountService::class)->getOrCreate(
        $user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD'
    );

    $service = app(WalletLedgerService::class);

    expect(
        fn () => $service->creditAvailable(
            account: $account,
            amount: $amount,
            transactionType: 'driver_earning',
            sourceType: 'ride',
            sourceId: '914',
            idempotencyKey: "driver-earning:ride:914:{$amount}",
            description: 'Invalid money format',
        )
    )->toThrow(
        InvalidArgumentException::class,
        'Credit amount must be a valid USD amount with at most 2 decimal places'
    );

    $account->refresh();

    expect($account->available_balance)->toBe('0.00');

    expect(
        DB::table('wallet_transactions')
            ->where('wallet_account_id', $account->id)
            ->count()
    )->toBe(0);
})->with([
    'three decimal places' => ['25.999'],
    'alphabetic value' => ['abc'],
    'mixed value' => ['25abc'],
    'empty value' => [''],
    'scientific notation' => ['1e2'],
]);

