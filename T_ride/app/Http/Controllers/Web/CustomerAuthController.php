<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class CustomerAuthController extends Controller
{
    /**
     * Only allow local storefront destinations.
     */
    private function safeRedirect(?string $redirect): string
    {
        return in_array($redirect, [
            '/ride',
            '/courier',
            '/checkout',
            '/products',
            '/vendors',
            '/customer',
            '/rental/owner',
            '/',
        ], true)
            ? $redirect
            : '/customer';
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
            'redirect' => ['nullable', 'string'],
        ]);

        $identifier = trim($validated['identifier']);

        $user = User::query()
            ->where('email', $identifier)
            ->orWhere('phone_number', $identifier)
            ->first();

        if (
            !$user ||
            !Hash::check($validated['password'], $user->password)
        ) {
            throw ValidationException::withMessages([
                'identifier' =>
                    'The email/phone number or password is incorrect.',
            ]);
        }

        if ($user->status !== 'active') {
            throw ValidationException::withMessages([
                'identifier' =>
                    'This account is currently unavailable.',
            ]);
        }

        $canUseStorefront = $user->roles()
            ->where('guard_name', 'api')
            ->whereIn('name', ['customer', 'rider'])
            ->exists();

        if (!$canUseStorefront) {
            throw ValidationException::withMessages([
                'identifier' =>
                    'This account is not a T-Ride customer account.',
            ]);
        }

        Auth::guard('web')->login(
            $user,
            (bool) ($validated['remember'] ?? false)
        );

        $request->session()->regenerate();

        return redirect()->to(
            $this->safeRedirect($validated['redirect'] ?? null)
        );
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'phone_number' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('users', 'phone_number'),
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
            'redirect' => [
                'nullable',
                'string',
            ],
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone_number' =>
                filled($validated['phone_number'] ?? null)
                    ? trim($validated['phone_number'])
                    : null,
            'password' => $validated['password'],
            'status' => 'active',
        ]);

        /*
         * SECURITY:
         * Public storefront registration can ONLY create a customer.
         * Never accept a role from the browser.
         */
        $customerRole = Role::firstOrCreate([
            'name' => 'customer',
            'guard_name' => 'api',
        ]);

        $user->assignRole($customerRole);

        Auth::guard('web')->login($user);

        $request->session()->regenerate();

        return redirect()->to(
            $this->safeRedirect($validated['redirect'] ?? null)
        );
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
