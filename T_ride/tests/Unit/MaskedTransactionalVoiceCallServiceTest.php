<?php

namespace Tests\Unit;

use App\Services\MaskedTransactionalVoiceCallService;
use Tests\TestCase;

class MaskedTransactionalVoiceCallServiceTest extends TestCase
{
    public function test_invalid_call_sid_is_rejected(): void
    {
        $service = app(MaskedTransactionalVoiceCallService::class);

        $result = $service->authorizeAndRegister(
            '+12025550111',
            '+12025550199',
            'invalid'
        );

        $this->assertNull($result);
    }

    public function test_self_call_is_rejected(): void
    {
        $service = app(MaskedTransactionalVoiceCallService::class);

        $result = $service->authorizeAndRegister(
            '+12025550199',
            '+12025550199',
            'CA00000000000000000000000000000001'
        );

        $this->assertNull($result);
    }

    public function test_invalid_sender_number_is_rejected(): void
    {
        $service = app(MaskedTransactionalVoiceCallService::class);

        $result = $service->authorizeAndRegister(
            'invalid',
            '+12025550199',
            'CA00000000000000000000000000000001'
        );

        $this->assertNull($result);
    }
}
