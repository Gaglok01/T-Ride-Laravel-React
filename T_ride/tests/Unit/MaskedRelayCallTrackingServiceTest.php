<?php

namespace Tests\Unit;

use App\Services\MaskedRelayCallTrackingService;
use PHPUnit\Framework\TestCase;

class MaskedRelayCallTrackingServiceTest extends TestCase
{
    public function test_invalid_call_sid_is_rejected(): void
    {
        $service = new MaskedRelayCallTrackingService();

        $this->expectException(\InvalidArgumentException::class);

        $service->register(
            1,
            1,
            'INVALID',
            'driver_to_rider'
        );
    }

    public function test_invalid_status_is_rejected(): void
    {
        $service = new MaskedRelayCallTrackingService();

        $this->assertFalse(
            $service->updateStatus(
                'CA'.str_repeat('a', 32),
                'unknown-status'
            )
        );
    }

    public function test_invalid_child_sid_is_rejected(): void
    {
        $service = new MaskedRelayCallTrackingService();

        $this->assertFalse(
            $service->updateStatus(
                'CA'.str_repeat('a', 32),
                'ringing',
                'INVALID'
            )
        );
    }
}
