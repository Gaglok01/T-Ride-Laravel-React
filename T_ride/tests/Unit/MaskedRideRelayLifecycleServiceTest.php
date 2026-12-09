<?php

namespace Tests\Unit;

use App\Services\MaskedRideRelayLifecycleService;
use App\Services\MaskedTransactionalRelayRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaskedRideRelayLifecycleServiceTest extends TestCase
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

        config([
            'masked_relay.enabled' => true,
            'masked_relay.reservation_ttl_seconds' => 3600,
            'services.twilio.from' => '+12025550199',
        ]);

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

    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function service(): MaskedRideRelayLifecycleService
    {
        return app(MaskedRideRelayLifecycleService::class);
    }

    private function registry(): MaskedTransactionalRelayRegistry
    {
        return app(MaskedTransactionalRelayRegistry::class);
    }

    private function setRide(
        string $status = 'assigned',
        int $driverId = 3001
    ): void {
        DB::table('rides')->where('id', 4001)->delete();

        DB::table('rides')->insert([
            'id' => 4001,
            'rider_id' => 2001,
            'driver_id' => $driverId,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_assigned_ride_creates_reservation(): void
    {
        $this->setRide();

        $this->assertTrue($this->service()->synchronize(4001));

        $row = $this->registry()->findActiveByRide(4001);

        $this->assertNotNull($row);
        $this->assertSame(2001, (int) $row['rider_user_id']);
        $this->assertSame(2002, (int) $row['driver_user_id']);
    }

    public function test_accepted_ride_renews_reservation(): void
    {
        $this->setRide();

        $this->assertTrue($this->service()->synchronize(4001));

        DB::table('rides')->where('id', 4001)
            ->update(['status' => 'accepted']);

        $this->assertTrue($this->service()->synchronize(4001));

        $row = $this->registry()->findActiveByRide(4001);

        $this->assertNotNull($row);
        $this->assertSame(2, (int) $row['version']);
    }

    public function test_reassignment_replaces_driver(): void
    {
        $this->setRide();

        $this->assertTrue($this->service()->synchronize(4001));

        DB::table('rides')->where('id', 4001)
            ->update(['driver_id' => 3002]);

        $this->assertTrue($this->service()->synchronize(4001));

        $row = $this->registry()->findActiveByRide(4001);

        $this->assertNotNull($row);
        $this->assertSame(2003, (int) $row['driver_user_id']);
        $this->assertSame(2, (int) $row['version']);
    }

    public function test_completed_ride_revokes_reservation(): void
    {
        $this->setRide();

        $this->assertTrue($this->service()->synchronize(4001));

        DB::table('rides')->where('id', 4001)
            ->update(['status' => 'completed']);

        $this->assertTrue($this->service()->synchronize(4001));

        $this->assertNull($this->registry()->findActiveByRide(4001));
    }

    public function test_expired_reservation_cannot_be_reactivated(): void
    {
        $this->setRide();

        $this->assertTrue($this->service()->synchronize(4001));

        DB::table('masked_ride_relays')
            ->where('ride_id', 4001)
            ->update(['expires_at' => now()->subMinute()]);

        $this->assertFalse($this->service()->synchronize(4001));

        $this->assertNull($this->registry()->findActiveByRide(4001));
    }

    public function test_disabled_feature_creates_no_reservation(): void
    {
        $this->setRide();

        config(['masked_relay.enabled' => false]);

        $this->assertFalse($this->service()->synchronize(4001));

        $this->assertNull($this->registry()->findActiveByRide(4001));
    }
}
