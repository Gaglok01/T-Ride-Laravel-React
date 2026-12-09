<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');
});

it('accepts rider wallet and driver earnings account types', function () {
    $user = User::factory()->create();

    DB::table('wallet_accounts')->insert([
        'user_id' => $user->id,
        'account_type' => 'rider_wallet',
        'currency' => 'USD',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('wallet_accounts')->insert([
        'user_id' => $user->id,
        'account_type' => 'driver_earnings',
        'currency' => 'USD',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(
        DB::table('wallet_accounts')
            ->where('user_id', $user->id)
            ->count()
    )->toBe(2);
});

it('rejects unsupported wallet account types', function () {
    $user = User::factory()->create();

    expect(fn () => DB::table('wallet_accounts')->insert([
        'user_id' => $user->id,
        'account_type' => 'anything_else',
        'currency' => 'USD',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('prevents duplicate accounts for the same user type and currency', function () {
    $user = User::factory()->create();

    $account = [
        'user_id' => $user->id,
        'account_type' => 'driver_earnings',
        'currency' => 'USD',
        'created_at' => now(),
        'updated_at' => now(),
    ];

    DB::table('wallet_accounts')->insert($account);

    expect(
        fn () => DB::table('wallet_accounts')->insert($account)
    )->toThrow(QueryException::class);

    expect(
        DB::table('wallet_accounts')
            ->where('user_id', $user->id)
            ->where('account_type', 'driver_earnings')
            ->where('currency', 'USD')
            ->count()
    )->toBe(1);
});
