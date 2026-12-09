<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('creates wallet accounts with separate financial balance buckets', function () {
    $database = DB::connection()->getDatabaseName();

    expect($database)
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');

    expect(Schema::hasTable('wallet_accounts'))->toBeTrue();

    foreach ([
        'id',
        'user_id',
        'account_type',
        'currency',
        'pending_balance',
        'available_balance',
        'reserved_balance',
        'debt_balance',
        'lifetime_earnings',
        'created_at',
        'updated_at',
    ] as $column) {
        expect(Schema::hasColumn('wallet_accounts', $column))->toBeTrue();
    }
});
