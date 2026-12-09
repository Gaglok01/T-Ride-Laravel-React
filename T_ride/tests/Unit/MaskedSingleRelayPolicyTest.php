<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MaskedSingleRelayPolicyTest extends TestCase
{
    private function resolveUnique(
        array $rides,
        string $from,
        string $relay
    ): ?array {
        $matches = [];

        foreach ($rides as $ride) {
            if (
                ($ride['relay'] ?? null) !== $relay ||
                ($ride['status'] ?? null) !== 'active'
            ) {
                continue;
            }

            $rider = $ride['rider'] ?? null;
            $driver = $ride['driver'] ?? null;

            if ($from === $rider && $rider !== $driver) {
                $matches[] = [
                    'ride' => $ride['id'],
                    'recipient' => $driver,
                ];
            } elseif ($from === $driver && $rider !== $driver) {
                $matches[] = [
                    'ride' => $ride['id'],
                    'recipient' => $rider,
                ];
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    private function rides(): array
    {
        return [
            [
                'id' => 1001,
                'relay' => '+12025550199',
                'rider' => '+12025550101',
                'driver' => '+12025550102',
                'status' => 'active',
            ],
            [
                'id' => 1002,
                'relay' => '+12025550199',
                'rider' => '+12025550103',
                'driver' => '+12025550104',
                'status' => 'active',
            ],
        ];
    }

    #[Test]
    public function unique_sender_routes_to_correct_participant(): void
    {
        $result = $this->resolveUnique(
            $this->rides(),
            '+12025550101',
            '+12025550199'
        );

        $this->assertSame(1001, $result['ride'] ?? null);
        $this->assertSame(
            '+12025550102',
            $result['recipient'] ?? null
        );
    }

    #[Test]
    public function two_rides_with_same_sender_are_rejected(): void
    {
        $rides = $this->rides();
        $rides[1]['rider'] = '+12025550101';

        $this->assertNull(
            $this->resolveUnique(
                $rides,
                '+12025550101',
                '+12025550199'
            )
        );
    }

    #[Test]
    public function unknown_sender_is_rejected(): void
    {
        $this->assertNull(
            $this->resolveUnique(
                $this->rides(),
                '+12025550999',
                '+12025550199'
            )
        );
    }

    #[Test]
    public function completed_ride_is_not_routed(): void
    {
        $rides = $this->rides();
        $rides[0]['status'] = 'completed';

        $this->assertNull(
            $this->resolveUnique(
                $rides,
                '+12025550101',
                '+12025550199'
            )
        );
    }

    #[Test]
    public function wrong_relay_is_rejected(): void
    {
        $this->assertNull(
            $this->resolveUnique(
                $this->rides(),
                '+12025550101',
                '+12025550888'
            )
        );
    }

    #[Test]
    public function reassigned_driver_is_rejected(): void
    {
        $rides = $this->rides();
        $rides[0]['driver'] = '+12025550105';

        $this->assertNull(
            $this->resolveUnique(
                $rides,
                '+12025550102',
                '+12025550199'
            )
        );
    }
}
