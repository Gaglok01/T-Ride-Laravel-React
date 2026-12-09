<?php

namespace Tests\Unit;

use App\Services\MaskedTransactionalRelayRegistry;
use App\Services\MaskedTransactionalRelayRoutingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaskedTransactionalRelayEndToEndTest extends TestCase
{
    private const RELAY = '+12025550199';
    private const RIDER = '+12025550111';
    private const DRIVER = '+12025550122';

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

        $this->seedRide(1001, 2001, 2002, 3001);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function seedRide(
        int $rideId,
        int $riderId,
        int $driverUserId,
        int $driverId,
        string $status = 'accepted'
    ): void {
        DB::table('users')->insert([
            [
                'id' => $riderId,
                'name' => 'Test Rider',
                'email' => "rider{$riderId}@example.test",
                'password' => 'unused',
                'phone_number' => $riderId === 2001
                    ? self::RIDER
                    : '+12025550133',
                'status' => 'active',
            ],
            [
                'id' => $driverUserId,
                'name' => 'Test Driver',
                'email' => "driver{$driverUserId}@example.test",
                'password' => 'unused',
                'phone_number' => $driverUserId === 2002
                    ? self::DRIVER
                    : '+12025550144',
                'status' => 'active',
            ],
        ]);

        DB::table('drivers')->insert([
            'id' => $driverId,
            'user_id' => $driverUserId,
        ]);

        DB::table('rides')->insert([
            'id' => $rideId,
            'rider_id' => $riderId,
            'driver_id' => $driverId,
            'status' => $status,
        ]);
    }

    private function registry(): MaskedTransactionalRelayRegistry
    {
        return app(MaskedTransactionalRelayRegistry::class);
    }

    private function router(): MaskedTransactionalRelayRoutingService
    {
        return app(MaskedTransactionalRelayRoutingService::class);
    }

    private function reserveFirst(): void
    {
        $this->assertTrue(
            $this->registry()->reserve(
                1001, 2001, 2002, self::RELAY
            )
        );
    }

    public function test_rider_reaches_correct_driver(): void
    {
        $this->reserveFirst();

        $result = $this->router()->resolve(
            self::RIDER,
            self::RELAY
        );

        $this->assertNotNull($result);
        $this->assertSame(self::DRIVER, $result['recipient_number']);
        $this->assertSame('rider', $result['sender_role']);
    }

    public function test_driver_reaches_correct_rider(): void
    {
        $this->reserveFirst();

        $result = $this->router()->resolve(
            self::DRIVER,
            self::RELAY
        );

        $this->assertNotNull($result);
        $this->assertSame(self::RIDER, $result['recipient_number']);
        $this->assertSame('driver', $result['sender_role']);
    }

    public function test_completed_ride_is_rejected(): void
    {
        $this->reserveFirst();

        DB::table('rides')
            ->where('id', 1001)
            ->update(['status' => 'completed']);

        $this->assertNull(
            $this->router()->resolve(self::RIDER, self::RELAY)
        );
    }

    public function test_inactive_user_is_rejected(): void
    {
        $this->reserveFirst();

        DB::table('users')
            ->where('id', 2002)
            ->update(['status' => 'inactive']);

        $this->assertNull(
            $this->router()->resolve(self::RIDER, self::RELAY)
        );
    }

    public function test_revoked_reservation_is_rejected(): void
    {
        $this->reserveFirst();

        $this->assertTrue($this->registry()->revoke(1001));

        $this->assertNull(
            $this->router()->resolve(self::RIDER, self::RELAY)
        );
    }

    public function test_two_distinct_rides_share_relay_safely(): void
    {
        $this->reserveFirst();

        $this->seedRide(1002, 2003, 2004, 3002);

        $this->assertTrue(
            $this->registry()->reserve(
                1002, 2003, 2004, self::RELAY
            )
        );

        $result = $this->router()->resolve(
            self::RIDER,
            self::RELAY
        );

        $this->assertNotNull($result);
        $this->assertSame(1001, $result['ride_id']);
        $this->assertSame(self::DRIVER, $result['recipient_number']);
    }

    public function test_unknown_caller_is_rejected(): void
    {
        $this->reserveFirst();

        $this->assertNull(
            $this->router()->resolve(
                '+12025550155',
                self::RELAY
            )
        );
    }
}
