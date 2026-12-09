<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class StaffManagementController extends Controller
{
    private const ASSIGNABLE_ROLES = [
        'admin',
        'operations_manager',
        'dispatcher',
        'finance_manager',
        'support_agent',
        'trust_safety',
        'vendor_manager',
        'marketing_manager',
        'read_only_auditor',
    ];

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless(
            $request->user('api')?->hasRole('super_admin', 'api'),
            403,
            'Super Admin access required.'
        );
    }

    public function index(Request $request)
    {
        $this->authorizeSuperAdmin($request);

        $roleNames = array_merge(
            self::ASSIGNABLE_ROLES,
            ['super_admin']
        );

        $users = User::query()
            ->whereHas('roles', function ($query) use ($roleNames) {
                $query->where('guard_name', 'api')
                    ->whereIn('name', $roleNames);
            })
            ->with(['roles' => function ($query) {
                $query->where('guard_name', 'api');
            }])
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($users);
    }

    public function roles(Request $request)
    {
        $this->authorizeSuperAdmin($request);

        return response()->json(
            Role::query()
                ->where('guard_name', 'api')
                ->whereIn('name', self::ASSIGNABLE_ROLES)
                ->orderBy('name')
                ->get(['id', 'name'])
        );
    }

    public function store(Request $request)
    {
        $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')
            ],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'role' => [
                'required',
                Rule::in(self::ASSIGNABLE_ROLES)
            ],
        ]);

        $role = Role::query()
            ->where('guard_name', 'api')
            ->where('name', $validated['role'])
            ->firstOrFail();

        $user = DB::transaction(function () use ($validated, $role) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone_number' => $validated['phone_number'] ?? null,
                'password' => $validated['password'],
                'status' => 'active',
                'must_change_password' => true,
            ]);

            $user->assignRole($role);

            return $user;
        });

        return response()->json([
            'status' => true,
            'message' => 'Staff account created.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $role->name,
            ],
        ], 201);
    }

    private function findEditableStaff(Request $request, $id): User
    {
        $this->authorizeSuperAdmin($request);

        $actor = $request->user('api');
        $user = User::findOrFail($id);

        abort_if(
            (string) $actor->id === (string) $user->id,
            403,
            'Self-management is forbidden.'
        );

        abort_if(
            $user->hasRole('super_admin', 'api'),
            403,
            'Super Admin accounts are protected.'
        );

        $allowed = array_merge(self::ASSIGNABLE_ROLES, ['super_admin']);

        abort_unless(
            $user->roles()
                ->where('guard_name', 'api')
                ->whereIn('name', $allowed)
                ->exists(),
            403,
            'This account is not a staff account.'
        );

        return $user;
    }

    public function update(Request $request, $id)
    {
        $user = $this->findEditableStaff($request, $id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id)
            ],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in(self::ASSIGNABLE_ROLES)],
        ]);

        $role = Role::query()
            ->where('guard_name', 'api')
            ->where('name', $validated['role'])
            ->firstOrFail();

        DB::transaction(function () use ($user, $validated, $role) {
            $previousRoleIds = $user->roles()
                ->where('guard_name', 'api')
                ->pluck('roles.id')
                ->all();

            $user->name = $validated['name'];
            $user->email = $validated['email'];
            $user->phone_number = $validated['phone_number'] ?? null;
            $user->save();

            // V2-C10: Reject accounts with unrelated roles.
            // Never silently remove driver, rider, vendor or other roles.
            $nonStaffRoles = $user->roles()
                ->where('guard_name', 'api')
                ->whereNotIn('name', self::ASSIGNABLE_ROLES)
                ->exists();

            abort_if(
                $nonStaffRoles,
                409,
                'Account has non-staff roles. Role change requires review.'
            );

            $user->syncRoles([$role]);

            if (!in_array($role->id, $previousRoleIds, true)
                || count($previousRoleIds) !== 1) {
                $user->tokens()->delete();
            }
        });

        return response()->json([
            'status' => true,
            'message' => 'Staff updated successfully.',
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $user = $this->findEditableStaff($request, $id);

        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended,inactive'],
        ]);

        DB::transaction(function () use ($user, $validated) {
            $user->status = $validated['status'];
            $user->save();

            if ($validated['status'] !== 'active') {
                $user->tokens()->delete();
            }
        });

        return response()->json([
            'status' => true,
            'message' => 'Staff status updated.',
            'new_status' => $user->status,
        ]);
    }

    public function setTemporaryPassword(Request $request, $id)
    {
        $user = $this->findEditableStaff($request, $id);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        DB::transaction(function () use ($user, $validated) {
            $user->password = $validated['password'];
            $user->must_change_password = true;
            $user->save();
            $user->tokens()->delete();
        });

        return response()->json([
            'status' => true,
            'message' => 'Temporary staff password updated.',
            'must_change_password' => true,
        ]);
    }

}
