<?php

namespace Tests\Unit;

use App\Services\MaskedTransactionalRelayRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaskedTransactionalRelayRenewalTest extends TestCase
{
    private const RELAY = '+12025550199';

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
            ['id' => 1001]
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

    private function registry(): MaskedTransactionalRelayRegistry
    {
        return new MaskedTransactionalRelayRegistry();
    }

    private function reserve(): void
    {
        $this->assertTrue(
            $this->registry()->reserve(
                1001, 2001, 2002, self::RELAY, 300
            )
        );
    }

    public function test_active_reservation_can_be_renewed(): void
    {
        $this->reserve();

        $before = DB::table('masked_ride_relays')
            ->where('ride_id', 1001)
            ->first();

        $this->assertTrue(
            $this->registry()->renew(
                1001, 2001, 2002, self::RELAY, 3600
            )
        );

        $after = DB::table('masked_ride_relays')
            ->where('ride_id', 1001)
            ->first();

        $this->assertSame(2, (int) $after->version);
        $this->assertGreaterThan(
            strtotime($before->expires_at),
            strtotime($after->expires_at)
        );
    }

    public function test_expired_reservation_cannot_be_renewed(): void
    {
        $this->reserve();

        DB::table('masked_ride_relays')
            ->where('ride_id', 1001)
            ->update([
                'expires_at' => now()->subMinute(),
            ]);

        $this->assertFalse(
            $this->registry()->renew(
                1001, 2001, 2002, self::RELAY
            )
        );
    }

    public function test_revoked_reservation_cannot_be_renewed(): void
    {
        $this->reserve();

        $this->assertTrue(
            $this->registry()->revoke(1001)
        );

        $this->assertFalse(
            $this->registry()->renew(
                1001, 2001, 2002, self::RELAY
            )
        );
    }

    public function test_participant_change_is_rejected(): void
    {
        $this->reserve();

        $this->assertFalse(
            $this->registry()->renew(
                1001, 2001, 9999, self::RELAY
            )
        );
    }

    public function test_relay_change_is_rejected(): void
    {
        $this->reserve();

        $this->assertFalse(
            $this->registry()->renew(
                1001, 2001, 2002, '+12025550188'
            )
        );
    }

    public function test_invalid_renewal_is_rejected(): void
    {
        $this->reserve();

        $this->assertFalse(
            $this->registry()->renew(
                1001, 2001, 2002, self::RELAY, 0
            )
        );

        $this->assertFalse(
            $this->registry()->renew(
                -1, 2001, 2002, self::RELAY
            )
        );
    }
}
