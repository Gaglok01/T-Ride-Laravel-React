<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RoleController extends Controller
{
    private const SYSTEM_ROLES = [
        'admin',
        'super_admin',
        'rider',
        'driver',
        'courier',
        'delivery',
        'vendor',
        'customer',
    ];

    private function authorizeManager(Request $request): void
    {
        $user = $request->user('api');

        abort_unless(
            $user && $user->hasRole('super_admin', 'api'),
            403,
            'Only an API Super Admin can manage roles.'
        );
    }

    private function validatedPermissions(Request $request): array
    {
        $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => [
                'string',
                'distinct',
                Rule::exists('permissions', 'name')
                    ->where('guard_name', 'api'),
            ],
        ]);

        return $request->input('permissions', []);
    }

    public function index(Request $request)
    {
        $this->authorizeManager($request);

        return response()->json(
            Role::with('permissions')
                ->orderBy('id')
                ->get()
        );
    }

    public function getRole(Request $request)
    {
        $this->authorizeManager($request);

        return response()->json([
            'status' => true,
            'roles' => Role::where('name', '!=', 'admin')->get(),
        ]);
    }

    public function getAllPermissions(Request $request)
    {
        $this->authorizeManager($request);

        return response()->json(
            Permission::where('guard_name', 'api')
                ->orderBy('name')
                ->get()
        );
    }

    public function store(Request $request)
    {
        $this->authorizeManager($request);

        $request->validate([
            'name' => [
                'required',
                'string',
                'max:125',
                'regex:/^[a-z][a-z0-9_]*$/',
                Rule::notIn(self::SYSTEM_ROLES),
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'api'),
            ],
        ]);

        $permissions = $this->validatedPermissions($request);

        $role = DB::transaction(function () use ($request, $permissions) {
            $role = Role::create([
                'name' => $request->input('name'),
                'guard_name' => 'api',
            ]);

            $role->syncPermissions($permissions);

            return $role;
        });

        return response()->json([
            'message' => 'Role created successfully',
            'role' => $role->load('permissions'),
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $this->authorizeManager($request);

        return response()->json(
            Role::with('permissions')->findOrFail($id)
        );
    }

    public function update(Request $request, $id)
    {
        $this->authorizeManager($request);

        $role = Role::findOrFail($id);

        abort_unless(
            $role->guard_name === 'api',
            403,
            'Web roles cannot be modified through this API.'
        );

        abort_if(
            $role->name === 'super_admin',
            403,
            'Super Admin permissions are protected.'
        );

        $request->validate([
            'name' => [
                'required',
                'string',
                'max:125',
                Rule::in([$role->name]),
            ],
        ]);

        $permissions = $this->validatedPermissions($request);

        DB::transaction(function () use ($role, $permissions) {
            $role->syncPermissions($permissions);
        });

        return response()->json([
            'message' => 'Role permissions updated successfully',
            'role' => $role->load('permissions'),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $this->authorizeManager($request);

        $role = Role::findOrFail($id);

        abort_unless(
            $role->guard_name === 'api',
            403,
            'Web roles cannot be deleted through this API.'
        );

        abort_if(
            in_array($role->name, self::SYSTEM_ROLES, true),
            403,
            'System roles cannot be deleted.'
        );

        abort_if(
            DB::table('model_has_roles')
                ->where('role_id', $role->id)
                ->exists(),
            409,
            'This role is assigned to users and cannot be deleted.'
        );

        $role->delete();

        return response()->json([
            'message' => 'Role deleted successfully',
        ]);
    }
}
