<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AdminIdentityController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user('api');

        abort_unless($user, 401);

        $roles = $user->roles()
            ->where('guard_name', 'api')
            ->pluck('name')
            ->values()
            ->all();

        $permissions = $user->getAllPermissions()
            ->where('guard_name', 'api')
            ->pluck('name')
            ->unique()
            ->sort()
            ->values()
            ->all();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'roles' => $roles,
            'permissions' => $permissions,
            'is_super_admin' => in_array(
                'super_admin',
                $roles,
                true
            ),
        ]);
    }
}
