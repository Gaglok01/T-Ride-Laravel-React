<?php

use App\Models\Driver;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WithdrawalRequest;
use App\Services\Payments\DriverCashoutService;
use App\Services\Payments\StripeConnectService;
use App\Services\Payments\WalletAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');

    $this->user = User::factory()->create();

    // Build the minimum valid driver fixture required by the real schema.
    // drivers.type_id is a foreign key and driver_id/name are NOT NULL.
    $typeId = DB::table('types')->insertGetId([
        'type_name' => 'T-Go Cashout Test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->driver = Driver::query()->create([
        'user_id' => $this->user->id,
        'driver_id' => 'TEST-CASHOUT-'.$this->user->id,
        'name' => 'Cashout Test Driver',
        'type_id' => $typeId,
    ]);

    // Stripe fields are intentionally force-filled because the current
    // Driver model does not expose them through $fillable.
    $this->driver->forceFill([
        'stripe_account_id' => 'acct_test_tride_cashout',
        'stripe_details_submitted' => true,
        'stripe_charges_enabled' => true,
        'stripe_payouts_enabled' => true,
        'stripe_onboarding_completed_at' => now(),
    ])->save();

    $this->account = app(WalletAccountService::class)->getOrCreate(
        $this->user,
        WalletAccount::TYPE_DRIVER_EARNINGS,
        'USD',
    );

    $this->account->forceFill([
        'available_balance' => '100.00',
        'reserved_balance' => '0.00',
    ])->save();

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) {
            $mock->shouldReceive('refreshAccountStatus')
                ->andReturnUsing(function (Driver $driver) {
                    $driver->forceFill([
                        'stripe_details_submitted' => true,
                        'stripe_charges_enabled' => true,
                        'stripe_payouts_enabled' => true,
                    ])->save();

                    return (object) [
                        'id' => $driver->stripe_account_id,
                        'details_submitted' => true,
                        'charges_enabled' => true,
                        'payouts_enabled' => true,
                    ];
                });
        }
    );
});

it('creates a cashout and moves available funds to reserved', function () {
    $withdrawal = app(DriverCashoutService::class)->request(
        $this->user,
        '40.00',
    );

    $this->account->refresh();

    expect($withdrawal)
        ->toBeInstanceOf(WithdrawalRequest::class)
        ->and($withdrawal->status)->toBe('reserved')
        ->and($withdrawal->amount)->toBe('40.00')
        ->and($withdrawal->currency)->toBe('USD')
        ->and($withdrawal->driver_id)->toBe($this->driver->id)
        ->and($withdrawal->wallet_account_id)->toBe($this->account->id)
        ->and($withdrawal->stripe_account_id)
        ->toBe('acct_test_tride_cashout')
        ->and($withdrawal->reserved_at)->not->toBeNull();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');

    $this->assertDatabaseHas('wallet_transactions', [
        'wallet_account_id' => $this->account->id,
        'source_type' => 'withdrawal',
        'source_id' => (string) $withdrawal->id,
        'idempotency_key' => "cashout:{$withdrawal->id}:reserve",
        'transaction_type' => 'cashout_reservation',
        'status' => 'pending',
    ]);
});

it('rejects cashout above available balance without moving money', function () {
    expect(fn () => app(DriverCashoutService::class)->request(
        $this->user,
        '101.00',
    ))->toThrow(InvalidArgumentException::class);

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('100.00')
        ->and($this->account->reserved_balance)->toBe('0.00');

    expect(WithdrawalRequest::query()->count())->toBe(0);
});

it('releases a reserved cashout back to available balance', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $released = $service->release(
        $withdrawal,
        'transfer_failed',
        'Stripe transfer failed',
    );

    $this->account->refresh();

    expect($released->status)->toBe('failed')
        ->and($released->failure_code)->toBe('transfer_failed')
        ->and($released->released_at)->not->toBeNull();

    expect($this->account->available_balance)->toBe('100.00')
        ->and($this->account->reserved_balance)->toBe('0.00');
});

it('does not release the same cashout twice', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $service->release($withdrawal, 'failed', 'First release');
    $service->release($withdrawal->fresh(), 'failed', 'Second release');

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('100.00')
        ->and($this->account->reserved_balance)->toBe('0.00');

    expect(
        DB::table('wallet_transactions')
            ->where(
                'idempotency_key',
                "cashout:{$withdrawal->id}:release"
            )
            ->count()
    )->toBe(1);
});

it('settles reserved funds exactly once', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $settled = $service->settle($withdrawal);

    $this->account->refresh();

    expect($settled->status)->toBe('paid')
        ->and($settled->paid_at)->not->toBeNull();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('0.00');

    $service->settle($settled->fresh());

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('0.00');

    expect(
        DB::table('wallet_transactions')
            ->where(
                'idempotency_key',
                "cashout:{$withdrawal->id}:settle"
            )
            ->count()
    )->toBe(1);
});

it('refuses to release funds after a stripe transfer exists', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $withdrawal->forceFill([
        'stripe_transfer_id' => 'tr_test_already_transferred',
        'status' => 'processing',
        'processing_at' => now(),
    ])->save();

    expect(fn () => $service->release(
        $withdrawal->fresh(),
        'payout_failed',
        'Bank payout failed after Stripe transfer',
    ))->toThrow(RuntimeException::class);

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('refuses to settle an already released cashout', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $service->release(
        $withdrawal,
        'transfer_failed',
        'Transfer failed',
    );

    expect(
        fn () => $service->settle($withdrawal->fresh())
    )->toThrow(RuntimeException::class);

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('100.00')
        ->and($this->account->reserved_balance)->toBe('0.00');
});

it('executes a reserved cashout transfer and records the stripe transfer id', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) use ($withdrawal) {
            $mock->shouldReceive('transferToDriver')
                ->once()
                ->withArgs(function (
                    Driver $driver,
                    string $amount,
                    string $currency,
                    string $idempotencyKey,
                    array $metadata,
                ) use ($withdrawal) {
                    return $driver->id === $this->driver->id
                        && $amount === '40.00'
                        && $currency === 'USD'
                        && $idempotencyKey ===
                            "cashout:{$withdrawal->id}:stripe-transfer"
                        && $metadata['withdrawal_id'] ===
                            (string) $withdrawal->id;
                })
                ->andReturn((object) [
                    'id' => 'tr_test_cashout_001',
                ]);
        }
    );

    /*
     * Re-resolve after replacing StripeConnectService in the container.
     */
    $service = app(DriverCashoutService::class);

    $processed = $service->executeTransfer($withdrawal);

    $this->account->refresh();

    expect($processed->status)->toBe('processing')
        ->and($processed->stripe_transfer_id)
        ->toBe('tr_test_cashout_001')
        ->and($processed->processing_at)->not->toBeNull();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('does not call stripe again when transfer id is already recorded', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $withdrawal->forceFill([
        'stripe_transfer_id' => 'tr_test_existing_001',
        'status' => 'processing',
        'processing_at' => now(),
    ])->save();

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) {
            $mock->shouldNotReceive('transferToDriver');
        }
    );

    $service = app(DriverCashoutService::class);

    $processed = $service->executeTransfer(
        $withdrawal->fresh()
    );

    expect($processed->stripe_transfer_id)
        ->toBe('tr_test_existing_001')
        ->and($processed->status)->toBe('processing');

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('refuses to transfer a released cashout', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $service->release(
        $withdrawal,
        'cancelled',
        'Cashout cancelled before transfer',
    );

    expect(
        fn () => $service->executeTransfer(
            $withdrawal->fresh()
        )
    )->toThrow(RuntimeException::class);

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('100.00')
        ->and($this->account->reserved_balance)->toBe('0.00');
});

it('recovers safely when stripe succeeds but laravel crashes before transfer id is persisted', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $stripeCalls = 0;
    $idempotencyKeys = [];

    /*
     * Simulate Stripe behavior:
     *
     * Laravel will call Stripe twice because the first execution
     * "crashes" before the transfer ID is persisted.
     *
     * Stripe returns the SAME transfer for the SAME idempotency key.
     */
    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) use (
            &$stripeCalls,
            &$idempotencyKeys
        ) {
            $mock->shouldReceive('transferToDriver')
                ->twice()
                ->andReturnUsing(function (
                    Driver $driver,
                    string $amount,
                    string $currency,
                    string $idempotencyKey,
                    array $metadata,
                ) use (
                    &$stripeCalls,
                    &$idempotencyKeys
                ) {
                    $stripeCalls++;
                    $idempotencyKeys[] = $idempotencyKey;

                    return (object) [
                        'id' => 'tr_test_crash_recovery_001',
                    ];
                });
        }
    );

    $service = app(DriverCashoutService::class);

    /*
     * First reproduce the durable state that exists immediately
     * before Stripe is called.
     */
    $withdrawal->forceFill([
        'status' => 'processing',
        'processing_at' => now(),
    ])->save();

    /*
     * This represents:
     *
     * Stripe SUCCESS
     * Laravel CRASH
     *
     * Stripe knows tr_test_crash_recovery_001, but the local
     * withdrawal still has stripe_transfer_id = NULL.
     *
     * We call the mocked Stripe service directly once to represent
     * the external success that Laravel failed to persist.
     */
    $firstTransfer = app(StripeConnectService::class)
        ->transferToDriver(
            driver: $this->driver,
            amount: '40.00',
            currency: 'USD',
            idempotencyKey: "cashout:{$withdrawal->id}:stripe-transfer",
            metadata: [
                'withdrawal_id' => (string) $withdrawal->id,
                't_ride_driver_id' => (string) $this->driver->id,
                'wallet_account_id' => (string) $withdrawal->wallet_account_id,
            ],
        );

    expect($firstTransfer->id)
        ->toBe('tr_test_crash_recovery_001');

    $withdrawal->refresh();

    expect($withdrawal->status)->toBe('processing')
        ->and($withdrawal->stripe_transfer_id)->toBeNull();

    /*
     * Application restarts / job retries.
     *
     * executeTransfer() sends the SAME Stripe idempotency key.
     * Stripe therefore returns the original transfer rather than
     * moving another $40.
     */
    $recovered = $service->executeTransfer(
        $withdrawal
    );

    expect($stripeCalls)->toBe(2)
        ->and($idempotencyKeys)->toHaveCount(2)
        ->and($idempotencyKeys[0])
        ->toBe("cashout:{$withdrawal->id}:stripe-transfer")
        ->and($idempotencyKeys[1])
        ->toBe($idempotencyKeys[0]);

    expect($recovered->status)->toBe('processing')
        ->and($recovered->stripe_transfer_id)
        ->toBe('tr_test_crash_recovery_001');

    /*
     * Wallet money must STILL be reserved.
     * Transfer execution itself does not settle accounting.
     */
    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');

    /*
     * Once the transfer ID has been recovered locally, another
     * execution must use the local fast path and never call Stripe.
     *
     * The mock expects exactly two calls total, so a third call
     * automatically fails this test.
     */
    $again = $service->executeTransfer(
        $recovered
    );

    expect($again->stripe_transfer_id)
        ->toBe('tr_test_crash_recovery_001');
});

it('keeps funds reserved when stripe transfer outcome is uncertain', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) {
            $mock->shouldReceive('transferToDriver')
                ->once()
                ->andThrow(
                    new RuntimeException(
                        'Simulated Stripe network timeout'
                    )
                );
        }
    );

    $service = app(DriverCashoutService::class);

    expect(
        fn () => $service->executeTransfer($withdrawal)
    )->toThrow(
        RuntimeException::class,
        'Simulated Stripe network timeout'
    );

    $withdrawal->refresh();
    $this->account->refresh();

    expect($withdrawal->status)->toBe('processing')
        ->and($withdrawal->stripe_transfer_id)->toBeNull()
        ->and($withdrawal->failure_code)
        ->toBe('stripe_transfer_uncertain')
        ->and($withdrawal->failure_message)
        ->toBe('Simulated Stripe network timeout')
        ->and($withdrawal->released_at)->toBeNull();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('retries an uncertain stripe transfer with the same idempotency key', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $keys = [];
    $attempt = 0;

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) use (&$keys, &$attempt) {
            $mock->shouldReceive('transferToDriver')
                ->twice()
                ->andReturnUsing(function (
                    Driver $driver,
                    string $amount,
                    string $currency,
                    string $idempotencyKey,
                    array $metadata,
                ) use (&$keys, &$attempt) {
                    $keys[] = $idempotencyKey;
                    $attempt++;

                    if ($attempt === 1) {
                        throw new RuntimeException(
                            'Simulated lost Stripe response'
                        );
                    }

                    return (object) [
                        'id' => 'tr_test_uncertain_recovered_001',
                    ];
                });
        }
    );

    $service = app(DriverCashoutService::class);

    try {
        $service->executeTransfer($withdrawal);
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())
            ->toBe('Simulated lost Stripe response');
    }

    $afterFailure = $withdrawal->fresh();

    expect($afterFailure->status)->toBe('processing')
        ->and($afterFailure->stripe_transfer_id)->toBeNull()
        ->and($afterFailure->failure_code)
        ->toBe('stripe_transfer_uncertain');

    $recovered = $service->executeTransfer(
        $afterFailure
    );

    expect($keys)->toHaveCount(2)
        ->and($keys[0])
        ->toBe("cashout:{$withdrawal->id}:stripe-transfer")
        ->and($keys[1])->toBe($keys[0]);

    expect($recovered->status)->toBe('processing')
        ->and($recovered->stripe_transfer_id)
        ->toBe('tr_test_uncertain_recovered_001')
        ->and($recovered->failure_code)->toBeNull()
        ->and($recovered->failure_message)->toBeNull();

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('executes a standard payout after the stripe transfer exists', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $withdrawal->forceFill([
        'status' => 'processing',
        'stripe_transfer_id' => 'tr_test_standard_001',
        'payout_method' => 'standard',
        'processing_at' => now(),
    ])->save();

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) use ($withdrawal) {
            $mock->shouldReceive('createDriverPayout')
                ->once()
                ->withArgs(function (
                    Driver $driver,
                    string $amount,
                    string $currency,
                    string $method,
                    string $idempotencyKey,
                    array $metadata,
                ) use ($withdrawal) {
                    return $driver->id === $this->driver->id
                        && $amount === '40.00'
                        && $currency === 'USD'
                        && $method === 'standard'
                        && $idempotencyKey ===
                            "cashout:{$withdrawal->id}:stripe-payout:standard"
                        && $metadata['withdrawal_id'] ===
                            (string) $withdrawal->id
                        && $metadata['stripe_transfer_id'] ===
                            'tr_test_standard_001';
                })
                ->andReturn((object) [
                    'id' => 'po_test_standard_001',
                    'arrival_date' => now()
                        ->addDays(2)
                        ->timestamp,
                ]);
        }
    );

    $service = app(DriverCashoutService::class);

    $processed = $service->executePayout(
        $withdrawal->fresh()
    );

    expect($processed->status)->toBe('processing')
        ->and($processed->stripe_payout_id)
        ->toBe('po_test_standard_001')
        ->and($processed->payout_method)
        ->toBe('standard')
        ->and($processed->payout_created_at)
        ->not->toBeNull()
        ->and($processed->payout_arrival_at)
        ->not->toBeNull()
        ->and($processed->paid_at)
        ->toBeNull();

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('executes an instant payout after the stripe transfer exists', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $withdrawal->forceFill([
        'status' => 'processing',
        'stripe_transfer_id' => 'tr_test_instant_001',
        'payout_method' => 'instant',
        'processing_at' => now(),
    ])->save();

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) use ($withdrawal) {
            $mock->shouldReceive('createDriverPayout')
                ->once()
                ->withArgs(function (
                    Driver $driver,
                    string $amount,
                    string $currency,
                    string $method,
                    string $idempotencyKey,
                    array $metadata,
                ) use ($withdrawal) {
                    return $driver->id === $this->driver->id
                        && $amount === '40.00'
                        && $currency === 'USD'
                        && $method === 'instant'
                        && $idempotencyKey ===
                            "cashout:{$withdrawal->id}:stripe-payout:instant";
                })
                ->andReturn((object) [
                    'id' => 'po_test_instant_001',
                    'arrival_date' => now()->timestamp,
                ]);
        }
    );

    $service = app(DriverCashoutService::class);

    $processed = $service->executePayout(
        $withdrawal->fresh()
    );

    expect($processed->stripe_payout_id)
        ->toBe('po_test_instant_001')
        ->and($processed->payout_method)
        ->toBe('instant')
        ->and($processed->payout_created_at)
        ->not->toBeNull()
        ->and($processed->paid_at)
        ->toBeNull();

    $this->account->refresh();

    expect($this->account->reserved_balance)
        ->toBe('40.00');
});

it('does not call stripe payout again when payout id already exists', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $withdrawal->forceFill([
        'status' => 'processing',
        'stripe_transfer_id' => 'tr_test_existing_payout_001',
        'stripe_payout_id' => 'po_test_existing_001',
        'payout_method' => 'standard',
        'processing_at' => now(),
        'payout_created_at' => now(),
    ])->save();

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) {
            $mock->shouldNotReceive('createDriverPayout');
        }
    );

    $service = app(DriverCashoutService::class);

    $processed = $service->executePayout(
        $withdrawal->fresh()
    );

    expect($processed->stripe_payout_id)
        ->toBe('po_test_existing_001')
        ->and($processed->status)
        ->toBe('processing');

    $this->account->refresh();

    expect($this->account->reserved_balance)
        ->toBe('40.00');
});

it('refuses payout when stripe transfer does not exist', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $withdrawal->forceFill([
        'status' => 'processing',
        'payout_method' => 'standard',
        'processing_at' => now(),
    ])->save();

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) {
            $mock->shouldNotReceive('createDriverPayout');
        }
    );

    $service = app(DriverCashoutService::class);

    expect(
        fn () => $service->executePayout(
            $withdrawal->fresh()
        )
    )->toThrow(
        RuntimeException::class,
        'Cashout cannot be paid out before the Stripe transfer exists.'
    );

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('keeps funds reserved when stripe payout outcome is uncertain', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $withdrawal->forceFill([
        'status' => 'processing',
        'stripe_transfer_id' => 'tr_test_payout_timeout_001',
        'payout_method' => 'standard',
        'processing_at' => now(),
    ])->save();

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) {
            $mock->shouldReceive('createDriverPayout')
                ->once()
                ->andThrow(
                    new RuntimeException(
                        'Simulated Stripe payout timeout'
                    )
                );
        }
    );

    $service = app(DriverCashoutService::class);

    expect(
        fn () => $service->executePayout(
            $withdrawal->fresh()
        )
    )->toThrow(
        RuntimeException::class,
        'Simulated Stripe payout timeout'
    );

    $withdrawal->refresh();
    $this->account->refresh();

    expect($withdrawal->status)->toBe('processing')
        ->and($withdrawal->stripe_payout_id)->toBeNull()
        ->and($withdrawal->failure_code)
        ->toBe('stripe_payout_uncertain')
        ->and($withdrawal->failure_message)
        ->toBe('Simulated Stripe payout timeout')
        ->and($withdrawal->released_at)->toBeNull();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('retries an uncertain stripe payout with the same idempotency key', function () {
    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '40.00',
    );

    $withdrawal->forceFill([
        'status' => 'processing',
        'stripe_transfer_id' => 'tr_test_payout_retry_001',
        'payout_method' => 'instant',
        'processing_at' => now(),
    ])->save();

    $keys = [];
    $attempt = 0;

    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) use (
            &$keys,
            &$attempt
        ) {
            $mock->shouldReceive('createDriverPayout')
                ->twice()
                ->andReturnUsing(function (
                    Driver $driver,
                    string $amount,
                    string $currency,
                    string $method,
                    string $idempotencyKey,
                    array $metadata,
                ) use (&$keys, &$attempt) {
                    $keys[] = $idempotencyKey;
                    $attempt++;

                    if ($attempt === 1) {
                        throw new RuntimeException(
                            'Simulated lost payout response'
                        );
                    }

                    return (object) [
                        'id' => 'po_test_recovered_001',
                        'arrival_date' => now()->timestamp,
                    ];
                });
        }
    );

    $service = app(DriverCashoutService::class);

    try {
        $service->executePayout(
            $withdrawal->fresh()
        );
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())
            ->toBe('Simulated lost payout response');
    }

    $afterFailure = $withdrawal->fresh();

    expect($afterFailure->status)
        ->toBe('processing')
        ->and($afterFailure->stripe_payout_id)
        ->toBeNull()
        ->and($afterFailure->failure_code)
        ->toBe('stripe_payout_uncertain');

    $recovered = $service->executePayout(
        $afterFailure
    );

    expect($keys)->toHaveCount(2)
        ->and($keys[0])
        ->toBe(
            "cashout:{$withdrawal->id}:stripe-payout:instant"
        )
        ->and($keys[1])
        ->toBe($keys[0]);

    expect($recovered->stripe_payout_id)
        ->toBe('po_test_recovered_001')
        ->and($recovered->failure_code)->toBeNull()
        ->and($recovered->failure_message)->toBeNull();

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('transfers only the net cashout amount while settling the full gross reservation', function () {
    /*
     * Financial contract:
     *
     * Gross cashout:       $100.00
     * T-Ride fee:            $2.00
     * Stripe transfer:      $98.00
     * Wallet settlement:   $100.00
     */

    $settings = \App\Models\CashoutSetting::current();

    $settings->forceFill([
        'standard_enabled' => true,
        'minimum_cashout' => '0.01',
        'maximum_cashout' => null,
        'standard_fee_percent' => '0.0000',
        'standard_fee_fixed' => '2.00',
    ])->save();

    $settings->refresh();

    expect($settings->standard_fee_fixed)
        ->toBe('2.00');

    $service = app(DriverCashoutService::class);

    $withdrawal = $service->request(
        $this->user,
        '100.00',
        'USD',
        'standard',
    );

    $this->account->refresh();

    /*
     * The complete gross amount must leave available balance
     * and become reserved.
     */
    expect($withdrawal->amount)->toBe('100.00')
        ->and($withdrawal->payout_method)->toBe('standard')
        ->and($withdrawal->payout_fee)->toBe('2.00')
        ->and($withdrawal->payout_net_amount)->toBe('98.00')
        ->and($this->account->available_balance)->toBe('0.00')
        ->and($this->account->reserved_balance)->toBe('100.00');

    /*
     * Replace StripeConnectService only after request(), because
     * request() uses refreshAccountStatus().
     */
    $this->mock(
        StripeConnectService::class,
        function (MockInterface $mock) use ($withdrawal) {
            $mock->shouldReceive('transferToDriver')
                ->once()
                ->withArgs(function (
                    Driver $driver,
                    string $amount,
                    string $currency,
                    string $idempotencyKey,
                    array $metadata,
                ) use ($withdrawal) {
                    return $driver->id === $this->driver->id
                        && $amount === '98.00'
                        && $currency === 'USD'
                        && $idempotencyKey ===
                            "cashout:{$withdrawal->id}:stripe-transfer"
                        && $metadata['withdrawal_id'] ===
                            (string) $withdrawal->id
                        && $metadata['gross_amount'] === '100.00'
                        && $metadata['payout_fee'] === '2.00'
                        && $metadata['payout_net_amount'] === '98.00';
                })
                ->andReturn((object) [
                    'id' => 'tr_test_net_cashout_001',
                ]);
        }
    );

    $service = app(DriverCashoutService::class);

    $processed = $service->executeTransfer(
        $withdrawal->fresh()
    );

    expect($processed->stripe_transfer_id)
        ->toBe('tr_test_net_cashout_001')
        ->and($processed->status)->toBe('processing');

    $this->account->refresh();

    /*
     * Transfer execution must not consume the wallet reservation.
     */
    expect($this->account->available_balance)->toBe('0.00')
        ->and($this->account->reserved_balance)->toBe('100.00');

    /*
     * settle() represents successful completion of the external
     * cashout. Give it durable payout evidence before settlement.
     */
    $processed->forceFill([
        'stripe_payout_id' => 'po_test_net_cashout_001',
        'payout_created_at' => now(),
    ])->save();

    $settled = $service->settle(
        $processed->fresh()
    );

    $this->account->refresh();

    /*
     * The wallet consumes the FULL $100 gross reservation.
     * The $2 fee must never remain in the driver's wallet.
     */
    expect($settled->status)->toBe('paid')
        ->and($settled->paid_at)->not->toBeNull()
        ->and($settled->amount)->toBe('100.00')
        ->and($settled->payout_fee)->toBe('2.00')
        ->and($settled->payout_net_amount)->toBe('98.00')
        ->and($this->account->available_balance)->toBe('0.00')
        ->and($this->account->reserved_balance)->toBe('0.00');

    $this->assertDatabaseHas('wallet_transactions', [
        'wallet_account_id' => $this->account->id,
        'source_type' => 'withdrawal',
        'source_id' => (string) $withdrawal->id,
        'idempotency_key' => "cashout:{$withdrawal->id}:settle",
        'transaction_type' => 'cashout_settlement',
    ]);
});
