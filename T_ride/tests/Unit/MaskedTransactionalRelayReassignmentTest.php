<?php

namespace Tests\Unit;

use App\Services\MaskedTransactionalRelayRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaskedTransactionalRelayReassignmentTest extends TestCase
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
            ['id' => 9001],
            ['id' => 9002],
            ['id' => 9003],
            ['id' => 9004],
            ['id' => 9005]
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

    public function test_active_reservation_can_replace_driver(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(9001, 101, 201, '+12025550199')
        );

        $this->assertTrue(
            $registry->replaceParticipants(
                9001, 101, 202, '+12025550199'
            )
        );

        $row = $registry->findActiveByRide(9001);

        $this->assertNotNull($row);
        $this->assertSame(101, (int) $row['rider_user_id']);
        $this->assertSame(202, (int) $row['driver_user_id']);
        $this->assertSame(2, (int) $row['version']);
    }

    public function test_revoked_reservation_cannot_be_replaced(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(9002, 102, 203, '+12025550199')
        );

        $this->assertTrue($registry->revoke(9002));

        $this->assertFalse(
            $registry->replaceParticipants(
                9002, 102, 204, '+12025550199'
            )
        );

        $this->assertNull(
            $registry->findActiveByRide(9002)
        );
    }

    public function test_expired_reservation_cannot_be_replaced(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(9003, 103, 205, '+12025550199')
        );

        DB::table('masked_ride_relays')
            ->where('ride_id', 9003)
            ->update([
                'expires_at' => now()->subMinute(),
            ]);

        $this->assertFalse(
            $registry->replaceParticipants(
                9003, 103, 206, '+12025550199'
            )
        );

        $this->assertNull($registry->findActiveByRide(9003));
    }

    public function test_participant_collision_is_rejected(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(9004, 104, 207, '+12025550199')
        );

        $this->assertTrue(
            $registry->reserve(9005, 105, 208, '+12025550199')
        );

        $this->assertFalse(
            $registry->replaceParticipants(
                9005, 104, 209, '+12025550199'
            )
        );

        $row = $registry->findActiveByRide(9005);

        $this->assertNotNull($row);
        $this->assertSame(105, (int) $row['rider_user_id']);
        $this->assertSame(208, (int) $row['driver_user_id']);
    }

    public function test_invalid_participants_are_rejected(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertFalse(
            $registry->replaceParticipants(
                9006, 100, 100, '+12025550199'
            )
        );

        $this->assertFalse(
            $registry->replaceParticipants(
                9006, 100, 200, 'invalid-number'
            )
        );
    }
}
