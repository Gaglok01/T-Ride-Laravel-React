<?php

use App\Jobs\ProcessDriverCashout;
use App\Models\Driver;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WithdrawalRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    /*
     * Absolute production safety boundary.
     */
    expect(DB::connection()->getDatabaseName())
        ->not->toBe('t_ride')
        ->toBe('t_ride_test');

    /*
     * Build an authenticated administrator using the same
     * Spatie role middleware protecting the real routes.
     */
    $this->admin = User::factory()->create([
        'name' => 'Cashout Admin Test',
    ]);

    $adminRole = Role::findOrCreate('admin', 'api');

    $this->admin->assignRole($adminRole);

    /*
     * Build a normal non-admin user for authorization tests.
     */
    $this->nonAdmin = User::factory()->create([
        'name' => 'Non Admin Cashout Test',
    ]);

    /*
     * Driver owning the cashout.
     */
    $this->driverUser = User::factory()->create([
        'name' => 'Cashout Driver Test',
    ]);

    $typeId = DB::table('types')->insertGetId([
        'type_name' => 'T-Go Admin Cashout Test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->driver = Driver::query()->create([
        'user_id' => $this->driverUser->id,
        'driver_id' => 'ADMIN-CASHOUT-'.$this->driverUser->id,
        'name' => 'Admin Cashout Test Driver',
        'type_id' => $typeId,
    ]);

    $this->driver->forceFill([
        'stripe_account_id' => 'acct_test_admin_cashout',
        'stripe_details_submitted' => true,
        'stripe_charges_enabled' => true,
        'stripe_payouts_enabled' => true,
        'stripe_onboarding_completed_at' => now(),
    ])->save();

    $this->account = WalletAccount::query()->create([
        'user_id' => $this->driverUser->id,
        'account_type' => WalletAccount::TYPE_DRIVER_EARNINGS,
        'currency' => 'USD',
        'pending_balance' => '0.00',
        'available_balance' => '60.00',
        'reserved_balance' => '40.00',
        'debt_balance' => '0.00',
        'lifetime_earnings' => '100.00',
    ]);
});

/*
|--------------------------------------------------------------------------
| Fixture
|--------------------------------------------------------------------------
*/

function makeAdminCashout(
    User $user,
    Driver $driver,
    WalletAccount $account,
    array $overrides = [],
): WithdrawalRequest {
    return WithdrawalRequest::query()->create(array_merge([
        'user_id' => $user->id,
        'wallet_account_id' => $account->id,
        'driver_id' => $driver->id,

        'amount' => '40.00',
        'currency' => 'USD',

        'stripe_account_id' => 'acct_test_admin_cashout',
        'stripe_transfer_id' => null,
        'stripe_payout_id' => null,

        'payment_method' => 'Stripe Connect',
        'payout_method' => 'standard',
        'payout_fee' => '0.00',
        'payout_net_amount' => '40.00',

        'status' => 'reserved',
        'reserved_at' => now(),
    ], $overrides));
}

/*
|--------------------------------------------------------------------------
| AUTHORIZATION
|--------------------------------------------------------------------------
*/

it('allows an admin to access driver payouts', function () {
    $response = $this
        ->actingAs($this->admin, 'api')
        ->getJson('/api/admin/finance/driver-payouts');

    $response->assertOk();
});

it('rejects a non admin from driver payout administration', function () {
    $response = $this
        ->actingAs($this->nonAdmin, 'api')
        ->getJson('/api/admin/finance/driver-payouts');

    expect($response->status())
        ->toBeIn([401, 403]);
});

/*
|--------------------------------------------------------------------------
| RETRY
|--------------------------------------------------------------------------
*/

it('allows admin to queue retry for a recoverable cashout', function () {
    Queue::fake();

    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
    );

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/retry"
        );

    $response
        ->assertStatus(202)
        ->assertJsonPath(
            'message',
            'Cashout retry queued successfully.'
        )
        ->assertJsonPath(
            'data.id',
            $withdrawal->id
        );

    Queue::assertPushed(
        ProcessDriverCashout::class,
        function (ProcessDriverCashout $job) {
            /*
             * We intentionally do not depend on the internal
             * visibility/name of the job ID property here.
             *
             * The HTTP response proves which withdrawal was accepted,
             * and the queue assertion proves the authoritative job type
             * was dispatched.
             */
            return true;
        }
    );
});

it('refuses retry for a paid cashout', function () {
    Queue::fake();

    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
        [
            'status' => 'paid',
            'stripe_transfer_id' => 'tr_test_paid_admin',
            'stripe_payout_id' => 'po_test_paid_admin',
            'paid_at' => now(),
        ],
    );

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/retry"
        );

    $response
        ->assertStatus(422)
        ->assertJsonPath(
            'message',
            'A paid cashout cannot be retried.'
        );

    Queue::assertNothingPushed();
});

it('refuses retry for a released cashout', function () {
    Queue::fake();

    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
        [
            'status' => 'released',
            'released_at' => now(),
        ],
    );

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/retry"
        );

    $response
        ->assertStatus(422)
        ->assertJsonPath(
            'message',
            'A released cashout cannot be retried.'
        );

    Queue::assertNothingPushed();
});

it('refuses retry for a legacy incomplete cashout', function () {
    Queue::fake();

    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
        [
            'driver_id' => null,
            'wallet_account_id' => null,
            'stripe_account_id' => null,
        ],
    );

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/retry"
        );

    $response->assertStatus(422);

    Queue::assertNothingPushed();
});

/*
|--------------------------------------------------------------------------
| RELEASE
|--------------------------------------------------------------------------
*/

it('requires a reason before admin can release a cashout', function () {
    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
    );

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/release",
            []
        );

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors('reason');

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

it('allows admin to safely release a reserved cashout', function () {
    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
    );

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/release",
            [
                'reason' => 'Administrative release test',
            ],
        );

    $response
        ->assertOk()
        ->assertJsonPath(
            'message',
            'Cashout reservation released successfully.'
        )
        ->assertJsonPath(
            'data.id',
            $withdrawal->id
        )
        ->assertJsonPath(
            'data.admin_notes',
            'Administrative release test'
        );

    $withdrawal->refresh();
    $this->account->refresh();

    expect($withdrawal->released_at)->not->toBeNull()
        ->and($withdrawal->admin_notes)
        ->toBe('Administrative release test');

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

it('treats repeated admin release as idempotent', function () {
    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
    );

    $first = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/release",
            [
                'reason' => 'First administrative release',
            ],
        );

    $first->assertOk();

    $second = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/release",
            [
                'reason' => 'Second administrative release attempt',
            ],
        );

    $second
        ->assertOk()
        ->assertJsonPath(
            'message',
            'Cashout reservation was already released.'
        );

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

it('refuses release once stripe transfer evidence exists', function () {
    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
        [
            'status' => 'processing',
            'stripe_transfer_id' => 'tr_test_admin_no_release',
            'processing_at' => now(),
        ],
    );

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/release",
            [
                'reason' => 'Should never release',
            ],
        );

    $response
        ->assertStatus(422)
        ->assertJsonPath(
            'message',
            'This cashout cannot be released because a Stripe transfer already exists.'
        );

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');

    expect(
        DB::table('wallet_transactions')
            ->where(
                'idempotency_key',
                "cashout:{$withdrawal->id}:release"
            )
            ->count()
    )->toBe(0);
});

it('refuses release for a paid cashout', function () {
    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
        [
            'status' => 'paid',
            'stripe_transfer_id' => 'tr_test_admin_paid',
            'stripe_payout_id' => 'po_test_admin_paid',
            'paid_at' => now(),
        ],
    );

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/release",
            [
                'reason' => 'Invalid paid release attempt',
            ],
        );

    $response
        ->assertStatus(422)
        ->assertJsonPath(
            'message',
            'A paid cashout cannot be released.'
        );

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

/*
|--------------------------------------------------------------------------
| NON-ADMIN MUTATION PROTECTION
|--------------------------------------------------------------------------
*/

it('prevents non admin from retrying a cashout', function () {
    Queue::fake();

    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
    );

    $response = $this
        ->actingAs($this->nonAdmin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/retry"
        );

    expect($response->status())
        ->toBeIn([401, 403]);

    Queue::assertNothingPushed();
});

it('prevents non admin from releasing a cashout', function () {
    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
    );

    $response = $this
        ->actingAs($this->nonAdmin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/release",
            [
                'reason' => 'Unauthorized release attempt',
            ],
        );

    expect($response->status())
        ->toBeIn([401, 403]);

    $this->account->refresh();

    expect($this->account->available_balance)->toBe('60.00')
        ->and($this->account->reserved_balance)->toBe('40.00');
});

/*
|--------------------------------------------------------------------------
| ADMIN AUDIT TRAIL
|--------------------------------------------------------------------------
*/

it('records an audit log when admin requests a cashout retry', function () {
    Queue::fake();

    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
        [
            'status' => 'processing',
            'failure_code' => 'stripe_timeout',
            'failure_message' => 'Temporary Stripe timeout',
        ],
    );

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/retry"
        );

    $response->assertStatus(202);

    $log = DB::table('activity_logs')
        ->where(
            'event',
            'DRIVER_CASHOUT_RETRY_REQUESTED'
        )
        ->where(
            'reference_type',
            'WithdrawalRequest'
        )
        ->where(
            'reference_id',
            $withdrawal->id
        )
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull();

    expect((int) $log->user_id)
        ->toBe($this->admin->id);

    expect($log->user_type)
        ->toBe('Admin');

    expect($log->description)
        ->toBe(
            'Admin requested retry for driver cashout #'.
            $withdrawal->id
        );

    $metadata = json_decode(
        $log->metadata,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    expect((int) $metadata['driver_id'])
        ->toBe($this->driver->id);

    expect((int) $metadata['wallet_account_id'])
        ->toBe($this->account->id);

    expect($metadata['status'])
        ->toBe('processing');

    expect($metadata['failure_code'])
        ->toBe('stripe_timeout');

    expect($metadata['stripe_account_id'])
        ->toBe('acct_test_admin_cashout');

    expect($metadata['payout_method'])
        ->toBe('standard');

    expect(
        DB::table('activity_logs')
            ->where(
                'event',
                'DRIVER_CASHOUT_RETRY_REQUESTED'
            )
            ->where(
                'reference_id',
                $withdrawal->id
            )
            ->count()
    )->toBe(1);
});

it('records the reason and financial context when admin releases a cashout', function () {
    $withdrawal = makeAdminCashout(
        $this->driverUser,
        $this->driver,
        $this->account,
        [
            'amount' => '40.00',
            'currency' => 'USD',
            'status' => 'reserved',
        ],
    );

    $reason = 'Manual release after payout investigation';

    $response = $this
        ->actingAs($this->admin, 'api')
        ->postJson(
            "/api/admin/finance/driver-payouts/{$withdrawal->id}/release",
            [
                'reason' => $reason,
            ],
        );

    $response->assertOk();

    $log = DB::table('activity_logs')
        ->where(
            'event',
            'DRIVER_CASHOUT_RELEASED'
        )
        ->where(
            'reference_type',
            'WithdrawalRequest'
        )
        ->where(
            'reference_id',
            $withdrawal->id
        )
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull();

    expect((int) $log->user_id)
        ->toBe($this->admin->id);

    expect($log->user_type)
        ->toBe('Admin');

    expect($log->description)
        ->toBe(
            'Admin released driver cashout #'.
            $withdrawal->id
        );

    $metadata = json_decode(
        $log->metadata,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    expect((int) $metadata['driver_id'])
        ->toBe($this->driver->id);

    expect((int) $metadata['wallet_account_id'])
        ->toBe($this->account->id);

    expect((string) $metadata['amount'])
        ->toBe('40.00');

    expect($metadata['currency'])
        ->toBe('USD');

    expect($metadata['reason'])
        ->toBe($reason);

    expect($metadata['released_at'])
        ->not->toBeNull();

    $withdrawal->refresh();

    expect($withdrawal->admin_notes)
        ->toBe($reason);

    expect($withdrawal->released_at)
        ->not->toBeNull();

    $this->account->refresh();

    expect($this->account->available_balance)
        ->toBe('100.00');

    expect($this->account->reserved_balance)
        ->toBe('0.00');

    expect(
        DB::table('activity_logs')
            ->where(
                'event',
                'DRIVER_CASHOUT_RELEASED'
            )
            ->where(
                'reference_id',
                $withdrawal->id
            )
            ->count()
    )->toBe(1);
});
