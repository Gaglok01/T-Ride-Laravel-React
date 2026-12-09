<?php

namespace Tests\Unit\Rbac;

use App\Http\Controllers\Api\AppAuthController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class StaffPasswordFlowTest extends TestCase
{
    public function test_active_staff_changes_temporary_password(): void
    {
        $user = Mockery::mock(User::class)->makePartial();

        $user->status = 'active';
        $user->must_change_password = true;
        $user->password = 'TemporaryPassword123!';

        $currentToken = (object) ['id' => 'current-token'];

        $user->shouldReceive('save')
            ->once()
            ->andReturn(true);

        $user->shouldReceive('token')
            ->once()
            ->andReturn($currentToken);

        $tokens = Mockery::mock();

        $tokens->shouldReceive('where')
            ->once()
            ->with('id', '!=', 'current-token')
            ->andReturnSelf();

        $tokens->shouldReceive('update')
            ->once()
            ->with(['revoked' => true])
            ->andReturn(1);

        $user->shouldReceive('tokens')
            ->once()
            ->andReturn($tokens);

        $request = Request::create(
            '/api/app/change-password',
            'POST',
            [
                'password' => 'NewSecurePassword123!',
                'password_confirmation' => 'NewSecurePassword123!',
            ]
        );

        $request->setUserResolver(
            fn ($guard = null) => $user
        );

        $response = app(AppAuthController::class)
            ->changePassword($request);

        $this->assertSame(200, $response->getStatusCode());

        $this->assertFalse(
            (bool) $user->must_change_password
        );

        $this->assertTrue(
            Hash::check(
                'NewSecurePassword123!',
                $user->password
            )
        );
    }
}
