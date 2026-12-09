<?php

namespace Tests\Unit\Rbac;

use App\Http\Controllers\Api\AppAuthController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Passport\Token;
use Tests\RbacTestCase;

class StaffPasswordIntegrationTest extends RbacTestCase
{
    public function test_password_change_revokes_old_tokens(): void
    {
        // Fail closed if the wrong database is selected.
        $this->assertSame(
            'tride_rbac_ci_20261011',
            DB::connection()->getDatabaseName()
        );

        $user = new User();
        $user->name = 'RBAC Password Test';
        $user->email = 'rbac-' . Str::random(12) . '@example.invalid';
        $user->phone_number = '+1555' . random_int(1000000, 9999999);
        $user->password = 'TemporaryPassword123!';
        $user->status = 'active';
        $user->must_change_password = true;
        $user->save();

        $current = new Token();
        $current->id = (string) Str::uuid();
        $current->user_id = $user->id;
        $current->client_id = '1';
        $current->name = 'RBAC current';
        $current->scopes = [];
        $current->revoked = false;
        $current->expires_at = now()->addDay();
        $current->save();

        $old = new Token();
        $old->id = (string) Str::uuid();
        $old->user_id = $user->id;
        $old->client_id = '1';
        $old->name = 'RBAC old';
        $old->scopes = [];
        $old->revoked = false;
        $old->expires_at = now()->addDay();
        $old->save();

        // Attach the current Passport token to the user.
        $authenticatedToken = \Mockery::mock(
            \Laravel\Passport\Contracts\ScopeAuthorizable::class
        );
        $authenticatedToken->id = $current->id;
        $user->withAccessToken($authenticatedToken);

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

        $user->refresh();

        $this->assertFalse((bool) $user->must_change_password);

        $this->assertTrue(
            Hash::check('NewSecurePassword123!', $user->password)
        );

        $this->assertFalse(
            (bool) Token::findOrFail($current->id)->revoked
        );

        $this->assertTrue(
            (bool) Token::findOrFail($old->id)->revoked
        );
    }
}
