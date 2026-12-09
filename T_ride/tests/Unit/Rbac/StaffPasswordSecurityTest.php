<?php

namespace Tests\Unit\Rbac;

use App\Http\Controllers\Api\AppAuthController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class StaffPasswordSecurityTest extends TestCase
{
    public function test_unauthenticated_user_cannot_change_password(): void
    {
        $request = Request::create(
            '/api/app/change-password',
            'POST',
            [
                'password' => 'SecurePassword123!',
                'password_confirmation' => 'SecurePassword123!',
            ]
        );

        $response = app(AppAuthController::class)->changePassword($request);

        $this->assertSame(401, $response->getStatusCode());
    }

    public function test_suspended_user_cannot_change_password(): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->status = 'suspended';

        $request = Request::create(
            '/api/app/change-password',
            'POST',
            [
                'password' => 'SecurePassword123!',
                'password_confirmation' => 'SecurePassword123!',
            ]
        );

        $request->setUserResolver(
            fn ($guard = null) => $user
        );

        $response = app(AppAuthController::class)->changePassword($request);

        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_short_password_is_rejected(): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->status = 'active';

        $request = Request::create(
            '/api/app/change-password',
            'POST',
            [
                'password' => 'short123',
                'password_confirmation' => 'short123',
            ]
        );

        $request->setUserResolver(
            fn ($guard = null) => $user
        );

        $this->expectException(
            \Illuminate\Validation\ValidationException::class
        );

        app(AppAuthController::class)->changePassword($request);
    }

    public function test_user_model_hashes_password(): void
    {
        $user = new User();
        $user->password = 'SecurePassword123!';

        $this->assertNotSame(
            'SecurePassword123!',
            $user->password
        );

        $this->assertTrue(
            Hash::check('SecurePassword123!', $user->password)
        );
    }
}
