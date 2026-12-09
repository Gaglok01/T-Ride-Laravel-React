<?php

use App\Jobs\ProcessDriverCashout;
use App\Models\Driver;
use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Payments\DriverCashoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');
});

it('dispatches a driver cashout job after a cashout request is created', function () {
    Queue::fake();

    $user = User::factory()->create();

    /*
     * Minimum valid driver fixture required by the real schema.
     */
    $typeId = DB::table('types')->insertGetId([
        'type_name' => 'T-Go Cashout Dispatch Test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $driver = Driver::query()->create([
        'user_id' => $user->id,
        'driver_id' => 'DRV-CASHOUT-DISPATCH-'.$user->id,
        'name' => $user->name,
        'type_id' => $typeId,
        'status' => 'Active',
        'stripe_account_id' => 'acct_test_cashout_dispatch',
        'stripe_details_submitted' => true,
        'stripe_charges_enabled' => true,
        'stripe_payouts_enabled' => true,
        'stripe_onboarding_completed_at' => now(),
    ]);

    $account = WalletAccount::query()->create([
        'user_id' => $user->id,
        'account_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
        'currency' => 'USD',
        'pending_balance' => '0.00',
        'available_balance' => '100.00',
        'reserved_balance' => '0.00',
        'debt_balance' => '0.00',
        'lifetime_earnings' => '100.00',
    ]);

    /*
     * We mock only the cashout request here.
     * This test verifies controller -> queue integration,
     * not Stripe or ledger behavior.
     */
    $withdrawal = new \App\Models\WithdrawalRequest([
        'user_id' => $user->id,
        'wallet_account_id' => $account->id,
        'driver_id' => $driver->id,
        'amount' => '25.00',
        'currency' => 'USD',
        'stripe_account_id' => $driver->stripe_account_id,
        'status' => 'reserved',
        'reserved_at' => now(),
    ]);

    $withdrawal->id = 98765;
    $withdrawal->exists = true;

    $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) use ($user, $withdrawal) {
            $mock->shouldReceive('request')
                ->once()
                ->withArgs(
                    fn (
                        User $value,
                        string $amount,
                        string $currency,
                        string $payoutMethod,
                    ) => $value->id === $user->id
                        && $amount === '25.00'
                        && $currency === 'USD'
                        && $payoutMethod === 'standard'
                )
                ->andReturn($withdrawal);
        }
    );

    $response = $this
        ->actingAs($user, 'api')
        ->postJson('/api/app/wallet/withdraw', [
            'amount' => '25.00',
        ]);

    $response
        ->assertCreated()
        ->assertJson([
            'status' => true,
            'data' => [
                'next_action' => 'processing',
            ],
        ]);

    Queue::assertPushedOn(
        'cashouts',
        ProcessDriverCashout::class
    );

    Queue::assertPushed(
        ProcessDriverCashout::class,
        fn (ProcessDriverCashout $job) => $job->withdrawalId === 98765
    );
});

it('passes standard payout method from the api to the cashout service', function () {
    Queue::fake();

    $user = User::factory()->create();

    $account = WalletAccount::query()->create([
        'user_id' => $user->id,
        'account_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
        'currency' => 'USD',
        'pending_balance' => '0.00',
        'available_balance' => '100.00',
        'reserved_balance' => '0.00',
        'debt_balance' => '0.00',
        'lifetime_earnings' => '100.00',
    ]);

    $withdrawal = new \App\Models\WithdrawalRequest([
        'user_id' => $user->id,
        'wallet_account_id' => $account->id,
        'driver_id' => 1,
        'amount' => '25.00',
        'currency' => 'USD',
        'payout_method' => 'standard',
        'payout_fee' => '0.00',
        'payout_net_amount' => '25.00',
        'status' => 'reserved',
        'reserved_at' => now(),
    ]);

    $withdrawal->id = 99001;
    $withdrawal->exists = true;

    $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) use ($user, $withdrawal) {
            $mock->shouldReceive('request')
                ->once()
                ->withArgs(
                    fn (
                        User $value,
                        string $amount,
                        string $currency,
                        string $payoutMethod,
                    ) => $value->id === $user->id
                        && $amount === '25.00'
                        && $currency === 'USD'
                        && $payoutMethod === 'standard'
                )
                ->andReturn($withdrawal);
        }
    );

    $response = $this
        ->actingAs($user, 'api')
        ->postJson('/api/app/wallet/withdraw', [
            'amount' => '25.00',
            'payout_method' => 'standard',
        ]);

    $response
        ->assertCreated()
        ->assertJson([
            'status' => true,
            'data' => [
                'withdrawal' => [
                    'payout_method' => 'standard',
                ],
                'next_action' => 'processing',
            ],
        ]);

    Queue::assertPushed(
        ProcessDriverCashout::class
    );
});

it('passes instant payout method from the api to the cashout service', function () {
    Queue::fake();

    $user = User::factory()->create();

    $account = WalletAccount::query()->create([
        'user_id' => $user->id,
        'account_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
        'currency' => 'USD',
        'pending_balance' => '0.00',
        'available_balance' => '100.00',
        'reserved_balance' => '0.00',
        'debt_balance' => '0.00',
        'lifetime_earnings' => '100.00',
    ]);

    $withdrawal = new \App\Models\WithdrawalRequest([
        'user_id' => $user->id,
        'wallet_account_id' => $account->id,
        'driver_id' => 1,
        'amount' => '25.00',
        'currency' => 'USD',
        'payout_method' => 'instant',
        'payout_fee' => '0.00',
        'payout_net_amount' => '25.00',
        'status' => 'reserved',
        'reserved_at' => now(),
    ]);

    $withdrawal->id = 99002;
    $withdrawal->exists = true;

    $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) use ($user, $withdrawal) {
            $mock->shouldReceive('request')
                ->once()
                ->withArgs(
                    fn (
                        User $value,
                        string $amount,
                        string $currency,
                        string $payoutMethod,
                    ) => $value->id === $user->id
                        && $amount === '25.00'
                        && $currency === 'USD'
                        && $payoutMethod === 'instant'
                )
                ->andReturn($withdrawal);
        }
    );

    $response = $this
        ->actingAs($user, 'api')
        ->postJson('/api/app/wallet/withdraw', [
            'amount' => '25.00',
            'payout_method' => 'instant',
        ]);

    $response
        ->assertCreated()
        ->assertJson([
            'status' => true,
            'data' => [
                'withdrawal' => [
                    'payout_method' => 'instant',
                ],
                'next_action' => 'processing',
            ],
        ]);

    Queue::assertPushed(
        ProcessDriverCashout::class
    );
});

it('defaults the api payout method to standard when omitted', function () {
    Queue::fake();

    $user = User::factory()->create();

    $account = WalletAccount::query()->create([
        'user_id' => $user->id,
        'account_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
        'currency' => 'USD',
        'pending_balance' => '0.00',
        'available_balance' => '100.00',
        'reserved_balance' => '0.00',
        'debt_balance' => '0.00',
        'lifetime_earnings' => '100.00',
    ]);

    $withdrawal = new \App\Models\WithdrawalRequest([
        'user_id' => $user->id,
        'wallet_account_id' => $account->id,
        'driver_id' => 1,
        'amount' => '25.00',
        'currency' => 'USD',
        'payout_method' => 'standard',
        'payout_fee' => '0.00',
        'payout_net_amount' => '25.00',
        'status' => 'reserved',
        'reserved_at' => now(),
    ]);

    $withdrawal->id = 99003;
    $withdrawal->exists = true;

    $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) use ($user, $withdrawal) {
            $mock->shouldReceive('request')
                ->once()
                ->withArgs(
                    fn (
                        User $value,
                        string $amount,
                        string $currency,
                        string $payoutMethod,
                    ) => $value->id === $user->id
                        && $amount === '25.00'
                        && $currency === 'USD'
                        && $payoutMethod === 'standard'
                )
                ->andReturn($withdrawal);
        }
    );

    $response = $this
        ->actingAs($user, 'api')
        ->postJson('/api/app/wallet/withdraw', [
            'amount' => '25.00',
        ]);

    $response
        ->assertCreated()
        ->assertJson([
            'status' => true,
            'data' => [
                'withdrawal' => [
                    'payout_method' => 'standard',
                ],
            ],
        ]);
});

it('rejects an unsupported payout method before creating a cashout', function () {
    Queue::fake();

    $user = User::factory()->create();

    $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) {
            $mock->shouldNotReceive('request');
        }
    );

    $response = $this
        ->actingAs($user, 'api')
        ->postJson('/api/app/wallet/withdraw', [
            'amount' => '25.00',
            'payout_method' => 'express',
        ]);

    $response
        ->assertStatus(422)
        ->assertJson([
            'status' => false,
        ]);

    Queue::assertNothingPushed();
});
