<?php

use App\Models\User;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function rbacUser(string $status = 'active'): User
{
    return User::factory()->create([
        'status' => $status,
        'phone_number' => '555' . fake()->unique()->numerify('#######'),
    ]);
}

function rbacAdmin(array $permissions = []): User
{
    $role = Role::firstOrCreate([
        'name' => 'admin',
        'guard_name' => 'api',
    ]);

    foreach ($permissions as $name) {
        $permission = Permission::firstOrCreate([
            'name' => $name,
            'guard_name' => 'api',
        ]);

        $role->givePermissionTo($permission);
    }

    $user = rbacUser();
    $user->assignRole($role);

    return $user;
}

it('rejects unauthenticated user management requests', function () {
    $this->getJson('/api/admin/users')->assertStatus(401);
});

it('rejects suspended staff accounts', function () {
    $admin = rbacAdmin(['view_users']);
    $admin->update(['status' => 'suspended']);

    Passport::actingAs($admin, [], 'api');

    $this->getJson('/api/admin/users')->assertStatus(403);
});

it('rejects an administrator without view permission', function () {
    $admin = rbacAdmin();

    Passport::actingAs($admin, [], 'api');

    $this->getJson('/api/admin/users')->assertStatus(403);
});

it('allows an authorized administrator to view users', function () {
    $admin = rbacAdmin(['view_users']);

    Passport::actingAs($admin, [], 'api');

    $this->getJson('/api/admin/users')->assertStatus(200);
});

it('protects a super administrator from profile modification', function () {
    $admin = rbacAdmin(['edit_users']);
    $protected = rbacUser();

    $role = Role::firstOrCreate([
        'name' => 'super_admin',
        'guard_name' => 'api',
    ]);

    $protected->assignRole($role);

    Passport::actingAs($admin, [], 'api');

    $this->putJson('/api/admin/users/' . $protected->id, [
        'name' => 'Unauthorized Change',
    ])->assertStatus(403);

    expect($protected->fresh()->name)->not->toBe('Unauthorized Change');
});

it('blocks permanent user deletion', function () {
    $admin = rbacAdmin(['delete_users']);
    $target = rbacUser();

    Passport::actingAs($admin, [], 'api');

    $this->deleteJson('/api/admin/users/' . $target->id)
        ->assertStatus(403);

    expect(User::find($target->id))->not->toBeNull();
});


it('blocks privilege escalation through profile updates', function () {
    $admin = rbacAdmin(['edit_users']);
    $target = rbacUser();

    Passport::actingAs($admin, [], 'api');

    $this->putJson('/api/admin/users/' . $target->id, [
        'role' => 'super_admin',
        'wallet_balance' => 999999,
    ])->assertStatus(422);

    expect($target->fresh()->hasRole('super_admin', 'api'))->toBeFalse();
});

it('blocks administrators from suspending themselves', function () {
    $admin = rbacAdmin(['suspend_users']);

    Passport::actingAs($admin, [], 'api');

    $this->patchJson('/api/admin/users/' . $admin->id . '/status', [
        'status' => 'suspended',
    ])->assertStatus(403);

    expect($admin->fresh()->status)->toBe('active');
});

it('blocks administrators from suspending super admins', function () {
    $admin = rbacAdmin(['suspend_users']);
    $target = rbacUser();

    $role = Role::firstOrCreate([
        'name' => 'super_admin',
        'guard_name' => 'api',
    ]);

    $target->assignRole($role);

    Passport::actingAs($admin, [], 'api');

    $this->patchJson('/api/admin/users/' . $target->id . '/status', [
        'status' => 'suspended',
    ])->assertStatus(403);

    expect($target->fresh()->status)->toBe('active');
});

it('protects privileged account passwords', function () {
    $admin = rbacAdmin(['edit_users']);
    $target = rbacUser();

    $role = Role::firstOrCreate([
        'name' => 'super_admin',
        'guard_name' => 'api',
    ]);

    $target->assignRole($role);

    Passport::actingAs($admin, [], 'api');

    $this->postJson(
        '/api/admin/users/' . $target->id . '/temporary-password',
        [
            'password' => 'TemporaryPass123!',
            'password_confirmation' => 'TemporaryPass123!',
        ]
    )->assertStatus(403);
});

it('rejects role management by ordinary admins', function () {
    $admin = rbacAdmin(['manage_roles']);

    Passport::actingAs($admin, [], 'api');

    $this->getJson('/api/admin/roles')->assertStatus(403);
});

it('allows super admins to inspect role management', function () {
    $admin = rbacAdmin(['manage_roles']);

    $role = Role::firstOrCreate([
        'name' => 'super_admin',
        'guard_name' => 'api',
    ]);

    $admin->assignRole($role);

    Passport::actingAs($admin, [], 'api');

    $this->getJson('/api/admin/roles')->assertStatus(200);
});

it('rejects unauthorized role creation', function () {
    $admin = rbacAdmin(['manage_roles']);

    Passport::actingAs($admin, [], 'api');

    $this->postJson('/api/admin/roles', [
        'name' => 'unauthorized_privileged_role',
        'permissions' => [],
    ])->assertStatus(403);

    expect(
        Role::where('name', 'unauthorized_privileged_role')
            ->where('guard_name', 'api')
            ->exists()
    )->toBeFalse();
});


it('allows authorized customer creation', function () {
    $admin = rbacAdmin(['create_users']);
    Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'api']);
    Passport::actingAs($admin, [], 'api');

    $email = fake()->unique()->safeEmail();
    $phone = '555' . fake()->unique()->numerify('#######');

    $this->postJson('/api/admin/users', [
        'name' => 'RBAC Test Customer',
        'email' => $email,
        'phone_number' => $phone,
        'password' => 'TemporaryPass123!',
        'status' => 'active',
        'role' => 'customer',
    ])->assertCreated();

    $created = User::where('email', $email)->firstOrFail();

    expect($created->hasRole('customer', 'api'))->toBeTrue();
});

it('allows authorized customer profile updates', function () {
    $admin = rbacAdmin(['edit_users']);
    $customer = rbacUser();
    Passport::actingAs($admin, [], 'api');

    $this->putJson('/api/admin/users/' . $customer->id, [
        'name' => 'Updated RBAC Customer',
    ])->assertOk();

    expect($customer->fresh()->name)->toBe('Updated RBAC Customer');
});

it('allows authorized customer suspension', function () {
    $admin = rbacAdmin(['suspend_users']);
    $customer = rbacUser();
    Passport::actingAs($admin, [], 'api');

    $this->patchJson('/api/admin/users/' . $customer->id . '/status', [
        'status' => 'suspended',
    ])->assertOk();

    expect($customer->fresh()->status)->toBe('suspended');
});

it('allows authorized temporary password assignment', function () {
    $admin = rbacAdmin(['edit_users']);
    $customer = rbacUser();
    Passport::actingAs($admin, [], 'api');

    $this->postJson(
        '/api/admin/users/' . $customer->id . '/temporary-password',
        [
            'password' => 'NewTemporaryPass123!',
            'password_confirmation' => 'NewTemporaryPass123!',
        ]
    )->assertOk();

    $customer->refresh();

    expect($customer->must_change_password)->toBeTrue();
    expect(
        \Illuminate\Support\Facades\Hash::check(
            'NewTemporaryPass123!',
            $customer->password
        )
    )->toBeTrue();
});

it('blocks password changes through profile update', function () {
    $admin = rbacAdmin(['edit_users']);
    $customer = rbacUser();
    $originalHash = $customer->password;
    Passport::actingAs($admin, [], 'api');

    $this->putJson('/api/admin/users/' . $customer->id, [
        'password' => 'UnauthorizedPass123!',
    ])->assertStatus(422);

    expect($customer->fresh()->password)->toBe($originalHash);
});

it('blocks unauthorized customer creation', function () {
    $admin = rbacAdmin();
    Passport::actingAs($admin, [], 'api');

    $this->postJson('/api/admin/users', [
        'name' => 'Unauthorized Customer',
        'email' => fake()->unique()->safeEmail(),
        'phone_number' => '555' . fake()->unique()->numerify('#######'),
        'password' => 'TemporaryPass123!',
        'status' => 'active',
        'role' => 'customer',
    ])->assertForbidden();
});
