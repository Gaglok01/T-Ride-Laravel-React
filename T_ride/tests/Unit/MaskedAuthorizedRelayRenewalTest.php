<?php

namespace Tests\Unit;

use App\Services\MaskedAuthorizedRelayRenewalService;
use App\Services\MaskedTransactionalRelayRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaskedAuthorizedRelayRenewalTest extends TestCase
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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('phone_number')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });

        Schema::create('rides', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rider_id');
            $table->unsignedBigInteger('driver_id');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('masked_relay_locks', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
        });

        Schema::connection('sqlite')->create(
            'masked_relay_terminal_locks',
            function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->unsignedBigInteger('ride_id')->primary();
                $table->string('terminal_status', 16);
                $table->timestamps();
            }
        );

        Schema::create('masked_ride_relays', function (Blueprint $table) {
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
        });

        DB::table('masked_relay_locks')->insert(['id' => 1]);

        DB::table('users')->insert([
            [
                'id' => 2001,
                'name' => 'Test Rider',
                'email' => 'rider@example.test',
                'password' => 'unused',
                'phone_number' => '+12025550111',
                'status' => 'active',
            ],
            [
                'id' => 2002,
                'name' => 'Test Driver',
                'email' => 'driver@example.test',
                'password' => 'unused',
                'phone_number' => '+12025550122',
                'status' => 'active',
            ],
            [
                'id' => 2003,
                'name' => 'Replacement Driver',
                'email' => 'replacement@example.test',
                'password' => 'unused',
                'phone_number' => '+12025550133',
                'status' => 'active',
            ],
        ]);

        DB::table('drivers')->insert([
            ['id' => 3001, 'user_id' => 2002],
            ['id' => 3002, 'user_id' => 2003],
        ]);

        DB::table('rides')->insert([
            'id' => 1001,
            'rider_id' => 2001,
            'driver_id' => 3001,
            'status' => 'accepted',
        ]);

        $this->assertTrue(
            app(MaskedTransactionalRelayRegistry::class)
                ->reserve(1001, 2001, 2002, self::RELAY, 300)
        );
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function renew(): bool
    {
        return app(MaskedAuthorizedRelayRenewalService::class)
            ->renew(1001, 2001, 2002, self::RELAY, 3600);
    }

    public function test_active_ride_can_renew(): void
    {
        $this->assertTrue($this->renew());

        $row = DB::table('masked_ride_relays')
            ->where('ride_id', 1001)
            ->first();

        $this->assertSame(2, (int) $row->version);
    }

    public function test_completed_ride_cannot_renew(): void
    {
        DB::table('rides')->where('id', 1001)
            ->update(['status' => 'completed']);

        $this->assertFalse($this->renew());
    }

    public function test_cancelled_ride_cannot_renew(): void
    {
        DB::table('rides')->where('id', 1001)
            ->update(['status' => 'cancelled']);

        $this->assertFalse($this->renew());
    }

    public function test_reassigned_driver_cannot_renew(): void
    {
        DB::table('rides')->where('id', 1001)
            ->update(['driver_id' => 3002]);

        $this->assertFalse($this->renew());
    }

    public function test_revoked_reservation_cannot_renew(): void
    {
        $this->assertTrue(
            app(MaskedTransactionalRelayRegistry::class)
                ->revoke(1001)
        );

        $this->assertFalse($this->renew());
    }

    public function test_inactive_driver_cannot_renew(): void
    {
        DB::table('users')->where('id', 2002)
            ->update(['status' => 'inactive']);

        $this->assertFalse($this->renew());
    }
}
