<?php

namespace Tests\Feature;

use App\Services\MaskedTransactionalRelayRoutingService;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;
use Twilio\Security\RequestValidator;

class MaskedSmsWebhookDryRunTest extends TestCase
{
    private const TOKEN = 'pm23g-test-token';
    private const PATH = '/api/twilio/masked-calls/sms';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.twilio.auth_token' => self::TOKEN,
            'masked_relay.enabled' => false,
            'masked_relay.sms_enabled' => false,
        ]);
    }

    private function payload(): array
    {
        return [
            'From' => '+12025550111',
            'To' => '+12025550199',
            'Body' => 'PM23G test message',
            'MessageSid' => 'SM00000000000000000000000000000001',
        ];
    }

    private function signedPost(array $payload): TestResponse
    {
        $url = 'https://localhost' . self::PATH;

        $validator = new RequestValidator(self::TOKEN);

        $signature = $validator->computeSignature(
            $url,
            $payload
        );

        return $this->withServerVariables([
            'HTTPS' => 'on',
            'SERVER_PORT' => '443',
            'HTTP_HOST' => 'localhost',
            'SERVER_NAME' => 'localhost',
        ])->withHeaders([
            'X-Twilio-Signature' => $signature,
        ])->post($url, $payload);
    }

    public function test_missing_signature_is_forbidden(): void
    {
        $this->post(self::PATH, $this->payload())
            ->assertStatus(403);
    }

    public function test_invalid_signature_is_forbidden(): void
    {
        $this->withHeaders([
            'X-Twilio-Signature' => 'invalid',
        ])->post(self::PATH, $this->payload())
            ->assertStatus(403);
    }

    public function test_disabled_sms_returns_empty_twiml(): void
    {
        $response = $this->signedPost($this->payload());

        $response->assertOk();
        $response->assertSee('<Response></Response>', false);
        $response->assertDontSee('<Message', false);
    }

    public function test_unknown_sender_is_not_forwarded(): void
    {
        config([
            'masked_relay.enabled' => true,
            'masked_relay.sms_enabled' => true,
        ]);

        $mock = Mockery::mock(
            MaskedTransactionalRelayRoutingService::class
        );

        $mock->shouldReceive('resolve')
            ->once()
            ->with(
                '+12025550111',
                '+12025550199',
                'sms'
            )
            ->andReturn(null);

        $this->app->instance(
            MaskedTransactionalRelayRoutingService::class,
            $mock
        );

        $response = $this->signedPost($this->payload());

        $response->assertOk();
        $response->assertSee('<Response></Response>', false);
        $response->assertDontSee('<Message', false);
    }

    public function test_authorized_sms_is_still_not_forwarded(): void
    {
        config([
            'masked_relay.enabled' => true,
            'masked_relay.sms_enabled' => true,
        ]);

        $mock = Mockery::mock(
            MaskedTransactionalRelayRoutingService::class
        );

        $mock->shouldReceive('resolve')
            ->once()
            ->with(
                '+12025550111',
                '+12025550199',
                'sms'
            )
            ->andReturn([
                'ride_id' => 1001,
                'sender_role' => 'rider',
                'relay_number' => '+12025550199',
                'recipient_number' => '+12025550122',
                'channel' => 'sms',
            ]);

        $this->app->instance(
            MaskedTransactionalRelayRoutingService::class,
            $mock
        );

        $response = $this->signedPost($this->payload());

        $response->assertOk();
        $response->assertSee('<Response></Response>', false);
        $response->assertDontSee('<Message', false);
        $response->assertDontSee('+12025550122');
    }
}
