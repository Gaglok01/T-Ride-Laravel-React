<?php

namespace Tests\Unit;

use App\Services\MaskedTransactionalRelayRegistry;
use App\Services\MaskedTransactionalRelayRoutingService;
use App\Services\MaskedSharedRelayAuthorizationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class MaskedTransactionalRelayRoutingTest extends TestCase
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

    private function service(
        ?MaskedSharedRelayAuthorizationService $authorization = null
    ): MaskedTransactionalRelayRoutingService {
        $authorization ??= Mockery::mock(
            MaskedSharedRelayAuthorizationService::class
        );

        return new MaskedTransactionalRelayRoutingService(
            new MaskedTransactionalRelayRegistry(),
            $authorization
        );
    }

    public function test_unknown_relay_is_rejected(): void
    {
        $service = $this->service();

        $this->assertNull(
            $service->resolve(
                '+12025550111',
                '+12025550199'
            )
        );
    }

    public function test_invalid_channel_is_rejected(): void
    {
        $service = $this->service();

        $this->assertNull(
            $service->resolve(
                '+12025550111',
                '+12025550199',
                'email'
            )
        );
    }

    public function test_same_sender_and_relay_is_rejected(): void
    {
        $service = $this->service();

        $this->assertNull(
            $service->resolve(
                '+12025550199',
                '+12025550199'
            )
        );
    }

    public function test_valid_reservation_is_passed_to_authorization(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );

        $authorization = Mockery::mock(
            MaskedSharedRelayAuthorizationService::class
        );

        $authorization
            ->shouldReceive('resolve')
            ->once()
            ->withArgs(function (
                $candidates,
                $from,
                $to,
                $complete
            ) {
                return count($candidates) === 1
                    && $candidates[0]['ride_id'] === 1001
                    && $from === '+12025550111'
                    && $to === '+12025550199'
                    && $complete === true;
            })
            ->andReturn([
                'ride_id' => 1001,
                'recipient_number' => '+12025550122',
            ]);

        $service = $this->service($authorization);

        $result = $service->resolve(
            '+12025550111',
            '+12025550199'
        );

        $this->assertSame(1001, $result['ride_id']);
        $this->assertSame('voice', $result['channel']);
    }

    public function test_revoked_reservation_is_not_routed(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );

        $this->assertTrue($registry->revoke(1001));

        $service = $this->service();

        $this->assertNull(
            $service->resolve(
                '+12025550111',
                '+12025550199'
            )
        );
    }

    public function test_expired_reservation_is_not_routed(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );

        DB::table('masked_ride_relays')
            ->where('ride_id', 1001)
            ->update([
                'expires_at' => now()->subMinute(),
            ]);

        $service = $this->service();

        $this->assertNull(
            $service->resolve(
                '+12025550111',
                '+12025550199'
            )
        );
    }

    public function test_shared_relay_passes_complete_candidates(): void
    {
        $registry = new MaskedTransactionalRelayRegistry();

        $this->assertTrue(
            $registry->reserve(
                1001, 2001, 2002, '+12025550199'
            )
        );

        $this->assertTrue(
            $registry->reserve(
                1002, 2003, 2004, '+12025550199'
            )
        );

        $authorization = Mockery::mock(
            MaskedSharedRelayAuthorizationService::class
        );

        $authorization
            ->shouldReceive('resolve')
            ->once()
            ->withArgs(function ($candidates) {
                return count($candidates) === 2
                    && collect($candidates)
                        ->pluck('ride_id')
                        ->sort()
                        ->values()
                        ->all() === [1001, 1002];
            })
            ->andReturn(null);

        $service = $this->service($authorization);

        $this->assertNull(
            $service->resolve(
                '+12025550111',
                '+12025550199'
            )
        );
    }
}
