<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PartnerApplication;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class VendorAuthController extends Controller
{
    public function login(Request $request)
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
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

        $isVendor = $user->roles()
            ->where('guard_name', 'api')
            ->where('name', 'vendor')
            ->exists();

        if (!$isVendor) {
            throw ValidationException::withMessages([
                'identifier' =>
                    'This account is not an approved T-Ride vendor account.',
            ]);
        }

        $application = PartnerApplication::where('user_id', $user->id)
            ->where('type', 'vendor')
            ->where('status', 'approved')
            ->latest()
            ->first();

        if (!$application) {
            throw ValidationException::withMessages([
                'identifier' =>
                    'No approved vendor application was found for this account.',
            ]);
        }

        if ($user->must_change_password) {
            throw ValidationException::withMessages([
                'identifier' =>
                    'Please activate your vendor account and set your password before signing in.',
            ]);
        }

        Auth::guard('web')->login(
            $user,
            (bool) ($validated['remember'] ?? false)
        );

        $request->session()->regenerate();

        $vendor = Vendor::where('user_id', $user->id)->first();

        $onboardingCompleted =
            $vendor !== null &&
            $application->onboarding_completed_at !== null;

        $user->tokens()
            ->where('name', 'VendorWeb')
            ->where('revoked', false)
            ->update(['revoked' => true]);

        $token = $user->createToken('VendorWeb')->accessToken;

        $user->load('roles');

        return response()->json([
            'status' => true,
            'message' => 'Vendor login successful.',
            'token' => $token,
            'user' => $user,
            'next' => $onboardingCompleted
                ? '/vendor'
                : '/vendor/onboarding',
        ]);
    }

    public function logout(Request $request)
    {
        $user = Auth::guard('web')->user();

        if ($user) {
            $user->tokens()
                ->where('name', 'VendorWeb')
                ->where('revoked', false)
                ->update(['revoked' => true]);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/vendor/login');
    }
}
