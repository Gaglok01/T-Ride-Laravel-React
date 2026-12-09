<?php

namespace Tests\Unit;

use App\Services\MaskedRideCommunicationService;
use App\Services\RideCallAuthorizationService;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MaskedSessionValidationTest extends TestCase
{
    private function service(): MaskedRideCommunicationService
    {
        $authorization = Mockery::mock(
            RideCallAuthorizationService::class
        );

        return new MaskedRideCommunicationService($authorization);
    }

    #[Test]
    public function decimal_identifiers_are_rejected(): void
    {
        $this->assertFalse($this->service()->validateSession([
            'ride_id' => 1.5,
            'caller_user_id' => 2,
            'recipient_user_id' => 3,
        ]));
    }

    #[Test]
    public function scientific_notation_is_rejected(): void
    {
        $this->assertFalse($this->service()->validateSession([
            'ride_id' => '1e3',
            'caller_user_id' => 2,
            'recipient_user_id' => 3,
        ]));
    }

    #[Test]
    public function negative_identifiers_are_rejected(): void
    {
        $this->assertFalse($this->service()->validateSession([
            'ride_id' => -1,
            'caller_user_id' => 2,
            'recipient_user_id' => 3,
        ]));
    }

    #[Test]
    public function missing_identifiers_are_rejected(): void
    {
        $this->assertFalse($this->service()->validateSession([
            'ride_id' => 1,
            'caller_user_id' => 2,
        ]));
    }

    #[Test]
    public function string_identifiers_are_rejected(): void
    {
        $this->assertFalse($this->service()->validateSession([
            'ride_id' => '1',
            'caller_user_id' => 2,
            'recipient_user_id' => 3,
        ]));
    }
}
