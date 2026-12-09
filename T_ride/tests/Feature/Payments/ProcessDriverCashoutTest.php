<?php

use App\Jobs\ProcessDriverCashout;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WithdrawalRequest;
use App\Services\Payments\DriverCashoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');

    $this->user = User::factory()->create();

    $this->account = WalletAccount::query()->create([
        'user_id' => $this->user->id,
        'account_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
        'currency' => 'USD',
        'pending_balance' => '0.00',
        'available_balance' => '60.00',
        'reserved_balance' => '40.00',
        'debt_balance' => '0.00',
        'lifetime_earnings' => '100.00',
    ]);
});

function makeQueuedCashout(
    User $user,
    WalletAccount $account,
    array $overrides = [],
): WithdrawalRequest {
    return WithdrawalRequest::query()->create(array_merge([
        'user_id' => $user->id,
        'wallet_account_id' => $account->id,
        'amount' => '40.00',
        'currency' => 'USD',
        'stripe_account_id' => 'acct_test_job_cashout',
        'payment_method' => 'Stripe Connect',
        'payout_method' => 'standard',
        'payout_fee' => '0.00',
        'payout_net_amount' => '40.00',
        'status' => 'reserved',
        'reserved_at' => now(),
    ], $overrides));
}

it('executes transfer payout and settlement in order', function () {
    $withdrawal = makeQueuedCashout(
        $this->user,
        $this->account,
    );

    $service = $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) use ($withdrawal) {
            $mock->shouldReceive('executeTransfer')
                ->once()
                ->ordered()
                ->withArgs(
                    fn (WithdrawalRequest $value) => $value->id === $withdrawal->id
                )
                ->andReturnUsing(
                    function (WithdrawalRequest $value) {
                        $value->forceFill([
                            'status' => 'processing',
                            'stripe_transfer_id' => 'tr_test_job_001',
                            'processing_at' => now(),
                        ])->save();

                        return $value->fresh();
                    }
                );

            $mock->shouldReceive('executePayout')
                ->once()
                ->ordered()
                ->withArgs(
                    fn (WithdrawalRequest $value) => $value->id === $withdrawal->id
                        && $value->stripe_transfer_id
                            === 'tr_test_job_001'
                )
                ->andReturnUsing(
                    function (WithdrawalRequest $value) {
                        $value->forceFill([
                            'stripe_payout_id' => 'po_test_job_001',
                            'payout_created_at' => now(),
                            'payout_arrival_at' => now()->addDays(2),
                        ])->save();

                        return $value->fresh();
                    }
                );

            $mock->shouldReceive('settle')
                ->once()
                ->ordered()
                ->withArgs(
                    fn (WithdrawalRequest $value) => $value->id === $withdrawal->id
                        && $value->stripe_transfer_id
                            === 'tr_test_job_001'
                        && $value->stripe_payout_id
                            === 'po_test_job_001'
                );
        }
    );

    (new ProcessDriverCashout($withdrawal->id))
        ->handle($service);
});

it('does nothing for an already paid cashout', function () {
    $withdrawal = makeQueuedCashout(
        $this->user,
        $this->account,
        [
            'status' => 'paid',
            'stripe_transfer_id' => 'tr_test_paid',
            'stripe_payout_id' => 'po_test_paid',
            'paid_at' => now(),
        ],
    );

    $service = $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) {
            $mock->shouldNotReceive('executeTransfer');
            $mock->shouldNotReceive('executePayout');
            $mock->shouldNotReceive('settle');
        }
    );

    (new ProcessDriverCashout($withdrawal->id))
        ->handle($service);
});

it('does nothing for an already released cashout', function () {
    $withdrawal = makeQueuedCashout(
        $this->user,
        $this->account,
        [
            'status' => 'released',
            'released_at' => now(),
        ],
    );

    $service = $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) {
            $mock->shouldNotReceive('executeTransfer');
            $mock->shouldNotReceive('executePayout');
            $mock->shouldNotReceive('settle');
        }
    );

    (new ProcessDriverCashout($withdrawal->id))
        ->handle($service);
});

it('does not payout or settle when transfer execution throws', function () {
    $withdrawal = makeQueuedCashout(
        $this->user,
        $this->account,
    );

    $service = $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) {
            $mock->shouldReceive('executeTransfer')
                ->once()
                ->andThrow(
                    new RuntimeException(
                        'Simulated Stripe transfer timeout'
                    )
                );

            $mock->shouldNotReceive('executePayout');
            $mock->shouldNotReceive('settle');
        }
    );

    expect(
        fn () => (new ProcessDriverCashout($withdrawal->id))
            ->handle($service)
    )->toThrow(
        RuntimeException::class,
        'Simulated Stripe transfer timeout'
    );
});

it('refuses to continue without a stripe transfer id', function () {
    $withdrawal = makeQueuedCashout(
        $this->user,
        $this->account,
    );

    $service = $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) {
            $mock->shouldReceive('executeTransfer')
                ->once()
                ->andReturnUsing(
                    function (WithdrawalRequest $value) {
                        $value->forceFill([
                            'status' => 'processing',
                            'stripe_transfer_id' => null,
                            'processing_at' => now(),
                        ])->save();

                        return $value->fresh();
                    }
                );

            $mock->shouldNotReceive('executePayout');
            $mock->shouldNotReceive('settle');
        }
    );

    expect(
        fn () => (new ProcessDriverCashout($withdrawal->id))
            ->handle($service)
    )->toThrow(
        RuntimeException::class,
        'Cashout cannot continue without a Stripe transfer ID.'
    );
});

it('does not settle when payout execution throws', function () {
    $withdrawal = makeQueuedCashout(
        $this->user,
        $this->account,
    );

    $service = $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) {
            $mock->shouldReceive('executeTransfer')
                ->once()
                ->andReturnUsing(
                    function (WithdrawalRequest $value) {
                        $value->forceFill([
                            'status' => 'processing',
                            'stripe_transfer_id' => 'tr_test_payout_error',
                            'processing_at' => now(),
                        ])->save();

                        return $value->fresh();
                    }
                );

            $mock->shouldReceive('executePayout')
                ->once()
                ->andThrow(
                    new RuntimeException(
                        'Simulated Stripe payout timeout'
                    )
                );

            $mock->shouldNotReceive('settle');
        }
    );

    expect(
        fn () => (new ProcessDriverCashout($withdrawal->id))
            ->handle($service)
    )->toThrow(
        RuntimeException::class,
        'Simulated Stripe payout timeout'
    );
});

it('refuses to settle without a stripe payout id', function () {
    $withdrawal = makeQueuedCashout(
        $this->user,
        $this->account,
    );

    $service = $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) {
            $mock->shouldReceive('executeTransfer')
                ->once()
                ->andReturnUsing(
                    function (WithdrawalRequest $value) {
                        $value->forceFill([
                            'status' => 'processing',
                            'stripe_transfer_id' => 'tr_test_no_payout_id',
                            'processing_at' => now(),
                        ])->save();

                        return $value->fresh();
                    }
                );

            $mock->shouldReceive('executePayout')
                ->once()
                ->andReturnUsing(
                    fn (WithdrawalRequest $value) => $value->fresh()
                );

            $mock->shouldNotReceive('settle');
        }
    );

    expect(
        fn () => (new ProcessDriverCashout($withdrawal->id))
            ->handle($service)
    )->toThrow(
        RuntimeException::class,
        'Cashout cannot be settled without a Stripe payout ID.'
    );
});

it('resumes safely when transfer and payout ids already exist', function () {
    $withdrawal = makeQueuedCashout(
        $this->user,
        $this->account,
        [
            'status' => 'processing',
            'stripe_transfer_id' => 'tr_test_resume_001',
            'stripe_payout_id' => 'po_test_resume_001',
            'processing_at' => now(),
            'payout_created_at' => now(),
        ],
    );

    $service = $this->mock(
        DriverCashoutService::class,
        function (MockInterface $mock) use ($withdrawal) {
            /*
             * The Job still enters the service methods.
             * Their own idempotency fast paths make this safe.
             */
            $mock->shouldReceive('executeTransfer')
                ->once()
                ->ordered()
                ->andReturn($withdrawal->fresh());

            $mock->shouldReceive('executePayout')
                ->once()
                ->ordered()
                ->andReturn($withdrawal->fresh());

            $mock->shouldReceive('settle')
                ->once()
                ->ordered()
                ->withArgs(
                    fn (WithdrawalRequest $value) => $value->stripe_transfer_id
                            === 'tr_test_resume_001'
                        && $value->stripe_payout_id
                            === 'po_test_resume_001'
                );
        }
    );

    (new ProcessDriverCashout($withdrawal->id))
        ->handle($service);
});
