<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');
});

it('provides a wallet account domain model', function () {
    expect(class_exists(\App\Models\WalletAccount::class))->toBeTrue();
});
