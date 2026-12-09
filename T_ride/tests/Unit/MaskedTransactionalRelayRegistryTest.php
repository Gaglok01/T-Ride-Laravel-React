<?php

namespace Tests\Unit;

use App\Services\MaskedTransactionalRelayRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MaskedTransactionalRelayRegistryTest extends TestCase
{
    #[Test]
    public function rejects_invalid_ride_id(): void
    {
        $service = new MaskedTransactionalRelayRegistry();

        $this->assertFalse(
            $service->reserve(0, 10, 20, '+12025550199')
        );
    }

    #[Test]
    public function rejects_same_participant(): void
    {
        $service = new MaskedTransactionalRelayRegistry();

        $this->assertFalse(
            $service->reserve(100, 10, 10, '+12025550199')
        );
    }

    #[Test]
    public function rejects_invalid_relay(): void
    {
        $service = new MaskedTransactionalRelayRegistry();

        $this->assertFalse(
            $service->reserve(100, 10, 20, 'invalid')
        );
    }

    #[Test]
    public function rejects_invalid_ttl(): void
    {
        $service = new MaskedTransactionalRelayRegistry();

        $this->assertFalse(
            $service->reserve(100, 10, 20, '+12025550199', 0)
        );
    }
}
