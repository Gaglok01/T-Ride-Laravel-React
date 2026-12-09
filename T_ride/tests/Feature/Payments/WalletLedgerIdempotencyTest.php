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

it('prevents two ledger entries from using the same idempotency key', function () {
    $user = User::factory()->create();

    $entry = [
        'user_id' => $user->id,
        'amount' => 25.00,
        'balance_before' => 0.00,
        'balance_after' => 25.00,
        'currency' => 'USD',
        'type' => 'credit',
        'transaction_type' => 'driver_earning',
        'status' => 'completed',
        'description' => 'Test driver earning',
        'source_type' => 'ride',
        'source_id' => '912',
        'idempotency_key' => 'driver-earning:ride:912',
        'created_at' => now(),
        'updated_at' => now(),
    ];

    DB::table('wallet_transactions')->insert($entry);

    expect(
        fn () => DB::table('wallet_transactions')->insert($entry)
    )->toThrow(QueryException::class);

    expect(
        DB::table('wallet_transactions')
            ->where('idempotency_key', 'driver-earning:ride:912')
            ->count()
    )->toBe(1);
});
