<?php

namespace Tests\Unit;

use App\Services\MaskedRideRelayLifecycleService;
use App\Services\MaskedTransactionalRelayRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaskedRideRelayReassignmentGenerationTest extends TestCase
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
            $table->unsignedBigInteger('driver_id')->nullable();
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













    public function test_searching_ride_revokes_previous_driver_relay(): void
    {
        $this->setRide('accepted');

        $service = app(MaskedRideRelayLifecycleService::class);
        $registry = app(MaskedTransactionalRelayRegistry::class);

        $this->assertTrue($service->synchronize(4001));

        $this->assertNotNull(
            $registry->findActiveByRide(4001)
        );

        \Illuminate\Support\Facades\DB::table('rides')
            ->where('id', 4001)
            ->update([
                'driver_id' => null,
                'status' => 'searching',
                'updated_at' => now(),
            ]);

        $this->assertFalse($service->synchronize(4001));

        $this->assertNull(
            $registry->findActiveByRide(4001)
        );

        $row = \Illuminate\Support\Facades\DB::table(
            'masked_ride_relays'
        )->where('ride_id', 4001)->first();

        $this->assertNotNull($row);
        $this->assertSame('revoked', $row->status);
        $this->assertNotNull($row->revoked_at);

        // PM24V: Driver A (3001 / user 2002) was released.
        // Driver B (3002 / user 2003) is now assigned.
        // The revoked generation must remain inaccessible.
        // Current limitation: no new generation is created.
        \Illuminate\Support\Facades\DB::table('rides')
            ->where('id', 4001)
            ->update([
                'driver_id' => 3002,
                'status' => 'assigned',
                'updated_at' => now(),
            ]);

        $this->assertTrue($service->synchronize(4001));

        $active = $registry->findActiveByRide(4001);
        $this->assertNotNull($active);
        $this->assertSame(2, (int) $active['generation']);
        $this->assertSame(2003, (int) $active['driver_user_id']);
        $this->assertSame(4001, (int) $active['active_ride_id']);

        $this->assertSame(
            2,
            DB::table('masked_ride_relays')
                ->where('ride_id', 4001)
                ->count()
        );

        $historical = \Illuminate\Support\Facades\DB::table(
            'masked_ride_relays'
        )->where('ride_id', 4001)->first();

        $this->assertSame('revoked', $historical->status);
        $this->assertNotNull($historical->revoked_at);
        $this->assertSame(1, (int) $historical->generation);
        $this->assertNull($historical->active_ride_id);
        $this->assertSame(2002, (int) $historical->driver_user_id);


    }


    public function test_observer_creates_and_revokes_relay(): void
    {
        config([
            'masked_relay.enabled' => true,
            'masked_relay.lifecycle_observer_enabled' => true,
        ]);

        $this->setRide('searching', 3001);

        $ride = \App\Models\Ride::findOrFail(4001);
        $ride->status = 'assigned';
        $ride->save();

        $registry = $this->registry();

        $this->assertNotNull(
            $registry->findActiveByRide(4001)
        );

        $ride->driver_id = null;
        $ride->status = 'searching';
        $ride->save();

        $this->assertNull(
            $registry->findActiveByRide(4001)
        );

        $ride->driver_id = 3002;
        $ride->status = 'assigned';
        $ride->save();

        $active = $registry->findActiveByRide(4001);

        $this->assertNotNull($active);
        $this->assertSame(2, (int) $active['generation']);
        $this->assertSame(2003, (int) $active['driver_user_id']);

        $this->assertSame(
            2,
            DB::table('masked_ride_relays')
                ->where('ride_id', 4001)
                ->count()
        );
    }

    public function test_disabled_observer_does_not_create_relay(): void
    {
        config([
            'masked_relay.enabled' => true,
            'masked_relay.lifecycle_observer_enabled' => false,
        ]);

        $this->setRide('searching', 3001);

        $ride = \App\Models\Ride::findOrFail(4001);
        $ride->status = 'assigned';
        $ride->save();

        $this->assertSame(
            0,
            DB::table('masked_ride_relays')
                ->where('ride_id', 4001)
                ->count()
        );
    }

}
