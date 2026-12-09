<?php

namespace Tests\Unit;

use App\Services\MaskedTransactionalRelayRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaskedTransactionalRelayIntegrationTest extends TestCase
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
            ['id' => 1002],
            ['id' => 7001],
            ['id' => 7002],
            ['id' => 7003]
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

    public function test_first_reservation_succeeds(): void
    {
        $service = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $service->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );
    }

    public function test_duplicate_ride_is_rejected(): void
    {
        $service = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $service->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );

        $this->assertFalse(
            $service->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );
    }

    public function test_participant_collision_is_rejected(): void
    {
        $service = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $service->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );

        $this->assertFalse(
            $service->reserve(
                1002, 2001, 2003, '+12025550199'
            )
        );
    }

    public function test_distinct_participants_can_share_relay(): void
    {
        $service = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $service->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );

        $this->assertTrue(
            $service->reserve(
                1002, 2003, 2004, '+12025550199'
            )
        );
    }

    public function test_expired_reservation_does_not_block(): void
    {
        $service = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $service->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );

        DB::table('masked_ride_relays')
            ->where('ride_id', 1001)
            ->update([
                'expires_at' => now()->subMinute()
            ]);

        $this->assertTrue(
            $service->reserve(
                1002, 2001, 2003, '+12025550199'
            )
        );
    }

    public function test_terminal_lock_blocks_new_reservation(): void
    {
        DB::table('masked_relay_terminal_locks')->insert([
            'ride_id' => 7001,
            'terminal_status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertFalse(
            $registry->reserve(7001, 8001, 8002, '+12025550199')
        );

        $this->assertSame(
            0,
            DB::table('masked_ride_relays')
                ->where('ride_id', 7001)
                ->count()
        );
    }

    public function test_terminal_lock_blocks_renewal(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(7002, 8001, 8002, '+12025550199')
        );

        DB::table('masked_relay_terminal_locks')->insert([
            'ride_id' => 7002,
            'terminal_status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse(
            $registry->renew(7002, 8001, 8002, '+12025550199')
        );
    }

    public function test_terminal_lock_blocks_participant_replacement(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(7003, 8001, 8002, '+12025550199')
        );

        DB::table('masked_relay_terminal_locks')->insert([
            'ride_id' => 7003,
            'terminal_status' => 'cancelled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse(
            $registry->replaceParticipants(
                7003, 8001, 8003, '+12025550199'
            )
        );
    }

}
