<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

use Spatie\Permission\Models\Role;

class UserManagementController extends Controller
{
    /**
     * 1. GET ALL USERS (Stats Cards + Table)
     */
    public function index(Request $request)
    {
        // Top Cards Stats
        $stats = [
            'total_users'    => User::count(),
            'active_users'   => User::where('status', 'active')->count(),
            'suspended'      => User::where('status', 'suspended')->count(),
            'pending'        => User::where('status', 'pending')->count(),
            'new_today'      => User::whereDate('created_at', Carbon::today())->count(),
        ];

        $query = User::with('roles');
        
        // Removed role restriction to show all users by default
        // $query->whereHas('roles', function($q) {
        //     $q->whereIn('name', ['rider', 'customer']);
        // });

        // Search Logic
        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        // Filter Logic (Status)
        if ($request->has('status') && $request->status != 'All') {
            $query->where('status', $request->status);
        }

        // Filter Logic (Role) - from Tabs
        if ($request->has('role') && $request->role != 'All Users') {
             // If selected "Rider" or "Customer"
             $roleName = strtolower($request->role);
             $query->role($roleName);
        }

        // Check for export (all records)
        if ($request->has('all')) {
            $users = $query->orderBy('created_at', 'desc')->get();
            return response()->json([
                'status' => true,
                'data' => $users
            ]);
        }

        // Pagination
        $users = $query->orderBy('created_at', 'desc')->paginate(10);

        return response()->json([
            'status' => true,
            'data' => [
                'stats' => $stats,
                'users' => $users
            ]
        ]);
    }

    /**
     * 2. CREATE USER
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'           => 'required|string|max:255',
            'email'          => 'required|email|unique:users,email',
            'phone_number'   => 'required|string|unique:users,phone_number',
            'password'       => 'required|string|min:6',
            'status'         => 'required|in:active,suspended,inactive',
            'wallet_balance' => 'nullable|numeric|min:0',
            'photo'          => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'role'           => 'required|in:rider,customer', // User must select a role
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $request->only([
            'name',
            'email',
            'phone_number',
            'status',
            'wallet_balance',
        ]);

        $data['password'] = Hash::make($request->password);
        $data['wallet_balance'] = $request->wallet_balance ?? 0.00;

        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('users', 'public');
        }

        $user = User::create($data);

        // Ensure 'customer' role exists
        if ($request->role === 'customer') {
            Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'api']);
        }
        
        $user->assignRole($request->role);

        return response()->json([
            'status' => true,
            'message' => 'User created successfully',
            'data' => $user->load('roles')
        ], 201);
    }


    /**
     * 3. SHOW SINGLE USER
     */
    public function show($id)
    {
        $user = User::with('roles')->find($id);

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        return response()->json([
            'status' => true,
            'user' => $user
        ]);
    }

    /**
     * Admin: set a temporary password for a rider/customer.
     */
    public function setTemporaryPassword(Request $request, $id)
    {
        $actor = $request->user('api');
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        if (!$actor || (string) $actor->id === (string) $user->id) {
            return response()->json(['message' => 'Self password reset forbidden'], 403);
        }

        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            return response()->json([
                'message' => 'Privileged account password reset is protected.'
            ], 403);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        \Illuminate\Support\Facades\DB::transaction(
            function () use ($user, $validated) {
                $user->password = $validated['password'];
                $user->must_change_password = true;
                $user->save();
                $user->tokens()->delete();
            }
        );

        return response()->json([
            'status' => true,
            'message' => 'Temporary password set successfully.',
            'data' => [
                'user_id' => $user->id,
                'must_change_password' => true,
            ],
        ]);
    }

    /**
     * 4. UPDATE USER
     */
    public function update(Request $request, $id)
    {
        $actor = $request->user('api');
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        if (!$actor) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            return response()->json([
                'message' => 'Privileged accounts require dedicated management.'
            ], 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes', 'required', 'email',
                \Illuminate\Validation\Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone_number' => [
                'sometimes', 'required', 'string',
                \Illuminate\Validation\Rule::unique('users', 'phone_number')->ignore($user->id),
            ],
            'photo' => ['sometimes', 'nullable', 'image', 'mimes:jpeg,png,jpg', 'max:2048'],
        ]);

        $forbidden = [
            'password',
            'status',
            'role',
            'roles',
            'permissions',
            'wallet_balance',
            'must_change_password',
            'driver_id',
        ];

        foreach ($forbidden as $field) {
            if ($request->exists($field)) {
                return response()->json([
                    'message' => 'Field cannot be changed through this endpoint.',
                    'field' => $field,
                ], 422);
            }
        }

        $data = \Illuminate\Support\Arr::only(
            $validated,
            ['name', 'email', 'phone_number']
        );

        $newPhoto = null;

        if ($request->hasFile('photo')) {
            $newPhoto = $request->file('photo')->store('users', 'public');
            $data['photo'] = $newPhoto;
        }

        try {
            $user->update($data);
        } catch (\Throwable $e) {
            if ($newPhoto) {
                Storage::disk('public')->delete($newPhoto);
            }
            throw $e;
        }

        return response()->json([
            'status' => true,
            'message' => 'User updated successfully',
            'data' => $user->load('roles'),
        ]);
    }

    /**
     * 5. DELETE USER
     */
    public function destroy($id)
    {
        $actor = request()->user('api');
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        if (!$actor || (string) $actor->id === (string) $user->id) {
            return response()->json(['message' => 'Self-deletion forbidden'], 403);
        }

        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            return response()->json([
                'message' => 'Privileged accounts cannot be deleted here.'
            ], 403);
        }

        return response()->json([
            'message' => 'Permanent deletion is disabled. Suspend the account instead.'
        ], 403);
    }

    /**
     * 6. UPDATE STATUS (Specific)
     */
    public function toggleStatus(Request $request, $id)
    {
        $actor = $request->user('api');
        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended,inactive'],
        ]);

        $status = $validated['status'];

        if (!$actor || (string) $actor->id === (string) $user->id) {
            return response()->json([
                'message' => 'Self-status changes are forbidden.'
            ], 403);
        }

        if ($user->hasRole('super_admin', 'api')) {
            return response()->json([
                'message' => 'Super Admin status is protected.'
            ], 403);
        }

        if ($user->hasRole('admin', 'api')
            && !$actor->hasRole('super_admin', 'api')) {
            return response()->json([
                'message' => 'Only Super Admin can change an Admin status.'
            ], 403);
        }

        if ($user->status === $status) {
            return response()->json([
                'status' => true,
                'message' => 'Status unchanged.',
                'new_status' => $status,
            ]);
        }

        \Illuminate\Support\Facades\DB::transaction(
            function () use ($user, $status) {
                $user->status = $status;
                $user->save();

                if ($status !== 'active') {
                    $user->tokens()->delete();
                }
            }
        );

        return response()->json([
            'status' => true,
            'message' => 'User status updated successfully.',
            'new_status' => $status,
        ]);
    }
}
