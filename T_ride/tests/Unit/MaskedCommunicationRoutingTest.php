<?php

namespace Tests\Unit;

use App\Services\MaskedCommunicationRoutingService;
use App\Services\MaskedRelayAuthorizationService;
use App\Services\MaskedParticipantPhoneProvider;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MaskedCommunicationRoutingTest extends TestCase
{
    private const RELAY = '+12025550199';
    private const RIDER = '+12025550101';
    private const DRIVER = '+12025550102';

    private function service(bool $authorized = true): MaskedCommunicationRoutingService
    {
        $authorization = Mockery::mock(
            MaskedRelayAuthorizationService::class
        );

        $authorization->shouldReceive('authorizeByRelay')
            ->zeroOrMoreTimes()
            ->andReturnUsing(function ($relay) use ($authorized) {
                if (!$authorized || $relay !== self::RELAY) {
                    return null;
                }

                return [
                    'ride_id' => 999999981,
                    'rider_user_id' => 999999983,
                    'driver_user_id' => 999999984,
                    'relay_number' => self::RELAY,
                ];
            });

        $phones = Mockery::mock(
            MaskedParticipantPhoneProvider::class
        );

        $phones->shouldReceive('getPhones')
            ->zeroOrMoreTimes()
            ->andReturn([
                'rider' => self::RIDER,
                'driver' => self::DRIVER,
            ]);

        return new MaskedCommunicationRoutingService(
            $authorization,
            $phones
        );
    }

    #[Test]
    public function invalid_channel_is_rejected(): void
    {
        $this->assertNull(
            $this->service()->resolve(self::RIDER, self::RELAY, 'email')
        );
    }

    #[Test]
    public function invalid_sender_is_rejected(): void
    {
        $this->assertNull(
            $this->service()->resolve('invalid', self::RELAY, 'sms')
        );
    }

    #[Test]
    public function same_sender_and_relay_is_rejected(): void
    {
        $this->assertNull(
            $this->service()->resolve(self::RELAY, self::RELAY, 'sms')
        );
    }

    #[Test]
    public function unknown_relay_is_rejected(): void
    {
        $this->assertNull(
            $this->service(false)->resolve(self::RIDER, self::RELAY, 'sms')
        );
    }

    #[Test]
    public function sms_rider_to_driver_is_resolved(): void
    {
        $result = $this->service()->resolve(
            self::RIDER, self::RELAY, 'sms'
        );

        $this->assertSame('rider', $result['sender_role'] ?? null);
        $this->assertSame(self::DRIVER, $result['recipient_number'] ?? null);
    }

    #[Test]
    public function sms_driver_to_rider_is_resolved(): void
    {
        $result = $this->service()->resolve(
            self::DRIVER, self::RELAY, 'sms'
        );

        $this->assertSame('driver', $result['sender_role'] ?? null);
        $this->assertSame(self::RIDER, $result['recipient_number'] ?? null);
    }

    #[Test]
    public function voice_rider_to_driver_is_resolved(): void
    {
        $result = $this->service()->resolve(
            self::RIDER, self::RELAY, 'voice'
        );

        $this->assertSame('voice', $result['channel'] ?? null);
        $this->assertSame(self::DRIVER, $result['recipient_number'] ?? null);
    }

    #[Test]
    public function unknown_sender_is_rejected(): void
    {
        $this->assertNull(
            $this->service()->resolve(
                '+12025550188', self::RELAY, 'sms'
            )
        );
    }
}
