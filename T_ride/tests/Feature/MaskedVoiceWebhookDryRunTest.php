<?php

namespace Tests\Feature;

use App\Services\MaskedTransactionalVoiceCallService;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;
use Twilio\Security\RequestValidator;

class MaskedVoiceWebhookDryRunTest extends TestCase
{
    private const TOKEN = 'pm23e-r2-test-token';

    private const PATH = '/api/twilio/masked-calls/voice';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.twilio.auth_token' => self::TOKEN,
            'services.twilio.sid' => 'AC00000000000000000000000000000001',
            'services.twilio.from' => '+12025550199',
            'masked_relay.enabled' => false,
            'masked_relay.voice_enabled' => false,
        ]);
    }

    private function payload(): array
    {
        return [
            'From' => '+12025550111',
            'To' => '+12025550199',
            'CallSid' => 'CA00000000000000000000000000000001',
            'AccountSid' => 'AC00000000000000000000000000000001',
        ];
    }

    private function signedPost(array $payload): TestResponse
    {
        /*
         * Generate the signature from the exact URL
         * Laravel will see during the HTTP test.
         *
         * Laravel's test request is explicitly HTTPS.
         */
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
        ])->post(
            $url,
            $payload
        );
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

    public function test_disabled_feature_rejects_signed_call(): void
    {
        $response = $this->signedPost($this->payload());

        $response->assertOk();
        $response->assertSee('<Reject', false);
        $response->assertDontSee('<Dial', false);
    }

    public function test_unknown_number_is_rejected(): void
    {
        config([
            'masked_relay.enabled' => true,
            'masked_relay.voice_enabled' => true,
            'masked_relay.live_dial_enabled' => true,
        ]);

        $mock = Mockery::mock(
            MaskedTransactionalVoiceCallService::class
        );

        $mock->shouldReceive('authorizeAndRegister')
            ->once()
            ->with(
                '+12025550111',
                '+12025550199',
                'CA00000000000000000000000000000001'
            )
            ->andReturn(null);

        $this->app->instance(
            MaskedTransactionalVoiceCallService::class,
            $mock
        );

        $response = $this->signedPost($this->payload());

        $response->assertOk();
        $response->assertSee('<Reject', false);
        $response->assertDontSee('<Dial', false);
    }

    public function test_wrong_twilio_account_is_rejected(): void
    {
        config([
            'masked_relay.enabled' => true,
            'masked_relay.voice_enabled' => true,
        ]);

        $payload = $this->payload();
        $payload['AccountSid'] = 'AC99999999999999999999999999999999';

        $response = $this->signedPost($payload);

        $response->assertOk();
        $response->assertSee('<Reject', false);
        $response->assertDontSee('<Dial', false);
    }

    public function test_wrong_twilio_number_is_rejected(): void
    {
        config([
            'masked_relay.enabled' => true,
            'masked_relay.voice_enabled' => true,
        ]);

        $payload = $this->payload();
        $payload['To'] = '+12025550888';

        $response = $this->signedPost($payload);

        $response->assertOk();
        $response->assertSee('<Reject', false);
        $response->assertDontSee('<Dial', false);
    }

    public function test_live_dial_generates_twiml_only_when_enabled(): void
    {
        config([
            'masked_relay.enabled' => true,
            'masked_relay.voice_enabled' => true,
            'masked_relay.live_dial_enabled' => true,
        ]);

        $mock = Mockery::mock(
            MaskedTransactionalVoiceCallService::class
        );

        $mock->shouldReceive('authorizeAndRegister')
            ->once()
            ->with(
                '+12025550111',
                '+12025550199',
                'CA00000000000000000000000000000001'
            )
            ->andReturn([
            'ride_id' => 1001,
            'sender_role' => 'rider',
            'relay_number' => '+12025550199',
            'recipient_number' => '+12025550122',
            'channel' => 'voice',
        ]);

        $this->app->instance(
            MaskedTransactionalVoiceCallService::class,
            $mock
        );

        $response = $this->signedPost($this->payload());

        $response->assertOk();
        $response->assertSee(
            '<Dial callerId="+12025550199">',
            false
        );
        $response->assertSee(
            '<Number>+12025550122</Number>',
            false
        );
    }

    public function test_valid_routing_still_does_not_dial(): void
    {
        config([
            'masked_relay.enabled' => true,
            'masked_relay.voice_enabled' => true,
        ]);

        $mock = Mockery::mock(
            MaskedTransactionalVoiceCallService::class
        );

        $mock->shouldNotReceive('authorizeAndRegister');

        /*
         * The service must not be called when live dialing
         * is disabled, even for a potentially valid route.
         */
        $unusedResolved = [
                'ride_id' => 1001,
                'sender_role' => 'rider',
                'relay_number' => '+12025550199',
                'recipient_number' => '+12025550122',
                'channel' => 'voice',
            ];

        $this->app->instance(
            MaskedTransactionalVoiceCallService::class,
            $mock
        );

        $response = $this->signedPost($this->payload());

        $response->assertOk();
        $response->assertSee('<Reject', false);
        $response->assertDontSee('<Dial', false);
        $response->assertDontSee('+12025550122');
    }
}
