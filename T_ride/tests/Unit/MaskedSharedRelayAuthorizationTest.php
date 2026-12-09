<?php

namespace Tests\Unit;

use App\Services\MaskedParticipantPhoneProvider;
use App\Services\MaskedRideCommunicationService;
use App\Services\MaskedSharedRelayAuthorizationService;
use App\Services\MaskedSharedRelayResolver;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MaskedSharedRelayAuthorizationTest extends TestCase
{
    private function candidates(): array
    {
        return [[
            'ride_id' => 1001,
            'rider_user_id' => 2001,
            'driver_user_id' => 2002,
            'relay_number' => '+12025550199',
        ]];
    }

    private function service(
        bool $authorized = true
    ): MaskedSharedRelayAuthorizationService {
        $communication = Mockery::mock(
            MaskedRideCommunicationService::class
        );

        $communication->shouldReceive('validate')
            ->zeroOrMoreTimes()
            ->andReturn($authorized);

        $phones = Mockery::mock(
            MaskedParticipantPhoneProvider::class
        );

        $phones->shouldReceive('getPhones')
            ->zeroOrMoreTimes()
            ->andReturn([
                'rider' => '+12025550101',
                'driver' => '+12025550102',
            ]);

        return new MaskedSharedRelayAuthorizationService(
            $communication,
            $phones,
            new MaskedSharedRelayResolver()
        );
    }

    #[Test]
    public function valid_candidate_is_resolved(): void
    {
        $result = $this->service()->resolve(
            $this->candidates(),
            '+12025550101',
            '+12025550199',
            true
        );

        $this->assertSame(1001, $result['ride_id'] ?? null);
    }

    #[Test]
    public function incomplete_snapshot_is_rejected(): void
    {
        $this->assertNull(
            $this->service()->resolve(
                $this->candidates(),
                '+12025550101',
                '+12025550199',
                false
            )
        );
    }

    #[Test]
    public function unauthorized_candidate_is_rejected(): void
    {
        $this->assertNull(
            $this->service(false)->resolve(
                $this->candidates(),
                '+12025550101',
                '+12025550199',
                true
            )
        );
    }

    #[Test]
    public function duplicate_ride_is_rejected(): void
    {
        $data = $this->candidates();
        $data[] = $data[0];

        $this->assertNull(
            $this->service()->resolve(
                $data,
                '+12025550101',
                '+12025550199',
                true
            )
        );
    }

    #[Test]
    public function malformed_identifiers_are_rejected(): void
    {
        $data = $this->candidates();
        $data[0]['ride_id'] = '1001';

        $this->assertNull(
            $this->service()->resolve(
                $data,
                '+12025550101',
                '+12025550199',
                true
            )
        );
    }

    #[Test]
    public function unknown_sender_is_rejected(): void
    {
        $this->assertNull(
            $this->service()->resolve(
                $this->candidates(),
                '+12025550999',
                '+12025550199',
                true
            )
        );
    }
}
