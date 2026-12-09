<?php

namespace Tests\Unit;

use App\Services\MaskedSharedRelayResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MaskedSharedRelayResolverTest extends TestCase
{
    private function resolver(): MaskedSharedRelayResolver
    {
        return new MaskedSharedRelayResolver();
    }

    private function associations(): array
    {
        return [
            [
                'ride_id' => 1001,
                'relay_number' => '+12025550199',
                'rider_phone' => '+12025550101',
                'driver_phone' => '+12025550102',
                'authorized' => true,
            ],
            [
                'ride_id' => 1002,
                'relay_number' => '+12025550199',
                'rider_phone' => '+12025550103',
                'driver_phone' => '+12025550104',
                'authorized' => true,
            ],
        ];
    }

    #[Test]
    public function rider_routes_to_correct_driver(): void
    {
        $result = $this->resolver()->resolve(
            $this->associations(),
            '+12025550101',
            '+12025550199'
        );

        $this->assertSame(1001, $result['ride_id'] ?? null);
        $this->assertSame(
            '+12025550102',
            $result['recipient_number'] ?? null
        );
    }

    #[Test]
    public function driver_routes_to_correct_rider(): void
    {
        $result = $this->resolver()->resolve(
            $this->associations(),
            '+12025550104',
            '+12025550199'
        );

        $this->assertSame(1002, $result['ride_id'] ?? null);
        $this->assertSame(
            '+12025550103',
            $result['recipient_number'] ?? null
        );
    }

    #[Test]
    public function ambiguous_sender_is_rejected(): void
    {
        $data = $this->associations();
        $data[1]['rider_phone'] = '+12025550101';

        $this->assertNull(
            $this->resolver()->resolve(
                $data,
                '+12025550101',
                '+12025550199'
            )
        );
    }

    #[Test]
    public function unauthorized_ride_is_ignored(): void
    {
        $data = $this->associations();
        $data[0]['authorized'] = false;

        $this->assertNull(
            $this->resolver()->resolve(
                $data,
                '+12025550101',
                '+12025550199'
            )
        );
    }

    #[Test]
    public function unknown_sender_is_rejected(): void
    {
        $this->assertNull(
            $this->resolver()->resolve(
                $this->associations(),
                '+12025550999',
                '+12025550199'
            )
        );
    }

    #[Test]
    public function wrong_relay_is_rejected(): void
    {
        $this->assertNull(
            $this->resolver()->resolve(
                $this->associations(),
                '+12025550101',
                '+12025550888'
            )
        );
    }

    #[Test]
    public function malformed_phone_is_rejected(): void
    {
        $this->assertNull(
            $this->resolver()->resolve(
                $this->associations(),
                '2025550101',
                '+12025550199'
            )
        );
    }

    #[Test]
    public function malformed_matching_association_is_rejected(): void
    {
        $data = $this->associations();
        $data[0]['driver_phone'] = 'invalid';

        $this->assertNull(
            $this->resolver()->resolve(
                $data,
                '+12025550101',
                '+12025550199'
            )
        );
    }

    #[Test]
    public function empty_associations_are_rejected(): void
    {
        $this->assertNull(
            $this->resolver()->resolve(
                [],
                '+12025550101',
                '+12025550199'
            )
        );
    }

    #[Test]
    public function duplicate_association_is_rejected(): void
    {
        $data = $this->associations();
        $data[] = $data[0];

        $this->assertNull(
            $this->resolver()->resolve(
                $data,
                '+12025550101',
                '+12025550199'
            )
        );
    }
}
