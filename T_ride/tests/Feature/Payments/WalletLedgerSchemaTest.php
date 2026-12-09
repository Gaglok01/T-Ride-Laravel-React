<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');
});

it('extends wallet transactions into an auditable wallet ledger', function () {
    expect(Schema::hasTable('wallet_transactions'))->toBeTrue();

    foreach ([
        'wallet_account_id',
        'currency',
        'bucket',
        'source_type',
        'source_id',
        'idempotency_key',
        'metadata',
    ] as $column) {
        expect(
            Schema::hasColumn('wallet_transactions', $column)
        )->toBeTrue();
    }
});

it('has a unique database index protecting ledger idempotency keys', function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');

    $indexes = DB::select("
        SHOW INDEX FROM wallet_transactions
        WHERE Key_name = 'wallet_transactions_idempotency_key_unique'
    ");

    expect($indexes)->toHaveCount(1)
        ->and($indexes[0]->Column_name)->toBe('idempotency_key')
        ->and((int) $indexes[0]->Non_unique)->toBe(0);
});
