<?php

namespace Tests\Unit;

use App\Services\MaskedTransactionalRelayRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaskedTransactionalRelayLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
        ]);

        DB::purge('sqlite');

        Schema::connection('sqlite')->create(
            'rides',
            function (Blueprint $table) {
                $table->string('status')->default('accepted');
                $table->unsignedBigInteger('id')->primary();
            }
        );

        DB::connection('sqlite')->table('rides')->insert([
            ['id' => 1001],
            ['id' => 1002]
        ]);

        Schema::connection('sqlite')->create(
            'masked_relay_locks',
            function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
            }
        );

        Schema::connection('sqlite')->create(
            'masked_relay_terminal_locks',
            function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->unsignedBigInteger('ride_id')->primary();
                $table->string('terminal_status', 16);
                $table->timestamps();
            }
        );

        Schema::connection('sqlite')->create(
            'masked_ride_relays',
            function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ride_id');
                $table->unsignedInteger('generation')->default(1);
                $table->unsignedBigInteger('active_ride_id')->nullable()->unique();
                $table->unique(['ride_id', 'generation']);
                $table->unsignedBigInteger('rider_user_id');
                $table->unsignedBigInteger('driver_user_id');
                $table->string('relay_number', 16);
                $table->string('status', 16);
                $table->unsignedInteger('version');
                $table->timestamp('expires_at');
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
            }
        );

        DB::connection('sqlite')
            ->table('masked_relay_locks')
            ->insert(['id' => 1]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    public function test_active_reservation_can_be_found_by_ride(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(1001, 2001, 2002, '+12025550199')
        );

        $row = $registry->findActiveByRide(1001);

        $this->assertNotNull($row);
        $this->assertSame(1001, (int) $row['ride_id']);
    }

    public function test_active_reservations_can_be_found_by_relay(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(1001, 2001, 2002, '+12025550199')
        );

        $this->assertTrue(
            $registry->reserve(1002, 2003, 2004, '+12025550199')
        );

        $rows = $registry->findActiveByRelay('+12025550199');

        $this->assertCount(2, $rows);
    }

    public function test_expired_reservation_is_not_returned(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(1001, 2001, 2002, '+12025550199')
        );

        DB::table('masked_ride_relays')
            ->where('ride_id', 1001)
            ->update([
                'expires_at' => now()->subMinute(),
            ]);

        $this->assertNull(
            $registry->findActiveByRide(1001)
        );

        $this->assertSame(
            [],
            $registry->findActiveByRelay('+12025550199')
        );
    }

    public function test_revocation_disables_reservation(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(1001, 2001, 2002, '+12025550199')
        );

        $this->assertTrue($registry->revoke(1001));

        $this->assertNull(
            $registry->findActiveByRide(1001)
        );

        $this->assertSame(
            [],
            $registry->findActiveByRelay('+12025550199')
        );
    }

    public function test_revocation_is_idempotent_for_read_state(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(1001, 2001, 2002, '+12025550199')
        );

        $this->assertTrue($registry->revoke(1001));
        $this->assertFalse($registry->revoke(1001));

        $this->assertNull(
            $registry->findActiveByRide(1001)
        );
    }

    public function test_invalid_lookup_is_rejected(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertNull(
            $registry->findActiveByRide(-1)
        );

        $this->assertSame(
            [],
            $registry->findActiveByRelay('invalid')
        );

        $this->assertFalse(
            $registry->revoke(-1)
        );
    }
}
