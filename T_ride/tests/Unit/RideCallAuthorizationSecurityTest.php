<?php

namespace Tests\Unit;

use App\Models\Driver;
use App\Models\Ride;
use App\Models\User;
use App\Services\RideCallAuthorizationService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RideCallAuthorizationSecurityTest extends TestCase
{
    private function scenario(string $status): array
    {
        $rider = new User();
        $rider->id = 901001;
        $rider->status = 'active';
        $rider->phone_number = '+12025550101';

        $driverUser = new User();
        $driverUser->id = 901002;
        $driverUser->status = 'active';
        $driverUser->phone_number = '+12025550102';

        $driver = new Driver();
        $driver->id = 902001;
        $driver->user_id = $driverUser->id;
        $driver->setRelation('user', $driverUser);

        $ride = new Ride();
        $ride->id = 903001;
        $ride->rider_id = $rider->id;
        $ride->driver_id = $driver->id;
        $ride->status = $status;
        $ride->setRelation('rider', $rider);
        $ride->setRelation('driver', $driver);

        return [$ride, $rider, $driverUser, $driver];
    }

    #[Test]
    public function completed_ride_is_rejected(): void
    {
        [$ride, $rider] = $this->scenario('completed');

        $this->assertNull(
            app(RideCallAuthorizationService::class)
                ->authorize($ride, $rider)
        );
    }

    #[Test]
    public function cancelled_ride_is_rejected(): void
    {
        [$ride, $rider] = $this->scenario('cancelled');

        $this->assertNull(
            app(RideCallAuthorizationService::class)
                ->authorize($ride, $rider)
        );
    }

    #[Test]
    public function unrelated_user_is_rejected(): void
    {
        [$ride] = $this->scenario('accepted');

        $outsider = new User();
        $outsider->id = 901999;
        $outsider->status = 'active';
        $outsider->phone_number = '+12025550188';

        $this->assertNull(
            app(RideCallAuthorizationService::class)
                ->authorize($ride, $outsider)
        );
    }

    #[Test]
    public function reassigned_driver_is_rejected(): void
    {
        [$ride, $rider, $oldDriver] = $this->scenario('accepted');

        $newDriverUser = new User();
        $newDriverUser->id = 901003;
        $newDriverUser->status = 'active';
        $newDriverUser->phone_number = '+12025550103';

        $newDriver = new Driver();
        $newDriver->id = 902003;
        $newDriver->user_id = $newDriverUser->id;
        $newDriver->setRelation('user', $newDriverUser);

        $ride->driver_id = $newDriver->id;
        $ride->setRelation('driver', $newDriver);

        $this->assertNull(
            app(RideCallAuthorizationService::class)
                ->authorize($ride, $oldDriver)
        );

        $result = app(RideCallAuthorizationService::class)
            ->authorize($ride, $rider);

        $this->assertSame(
            $newDriverUser->id,
            $result['recipient_user_id'] ?? null
        );
    }

    #[Test]
    public function inactive_driver_is_rejected(): void
    {
        [$ride, $rider, $driverUser] = $this->scenario('accepted');

        $driverUser->status = 'inactive';

        $this->assertNull(
            app(RideCallAuthorizationService::class)
                ->authorize($ride, $rider)
        );
    }

    #[Test]
    public function accepted_ride_allows_both_participants(): void
    {
        [$ride, $rider, $driverUser] = $this->scenario('accepted');

        $service = app(RideCallAuthorizationService::class);

        $riderResult = $service->authorize($ride, $rider);
        $driverResult = $service->authorize($ride, $driverUser);

        $this->assertSame(
            $driverUser->id,
            $riderResult['recipient_user_id'] ?? null
        );

        $this->assertSame(
            $rider->id,
            $driverResult['recipient_user_id'] ?? null
        );
    }

    #[Test]
    public function assigned_status_behavior_is_documented(): void
    {
        [$ride, $rider] = $this->scenario('assigned');

        $result = app(RideCallAuthorizationService::class)
            ->authorize($ride, $rider);

        // Current behavior: assigned is permitted.
        // This test documents behavior, not policy approval.
        $this->assertNotNull($result);
    }
}
