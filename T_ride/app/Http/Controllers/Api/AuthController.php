<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use App\Models\User;
use App\Models\Otp;
use App\Models\LoginActivityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use Twilio\Rest\Client;
use App\Mail\OtpMail;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'name'         => 'required|string',
            'email'        => 'required|email|unique:users',
            'phone_number' => 'required|unique:users',
            'password'     => 'required|min:6',
        ]);

        // T-RIDE V2-C13A: public registration must never grant
        // administrative or caller-selected roles.
        $role = Role::where('name', 'customer')
            ->where('guard_name', 'api')
            ->first();

        if (!$role) {
            return response()->json([
                'success' => false,
                'message' => 'Public registration is temporarily unavailable.'
            ], 503);
        }


        $user = User::create([
            'name'         => $request->name,
            'email'        => $request->email,
            'phone_number' => $request->phone_number,
            'password'     => bcrypt($request->password),
        ]);

        $user->assignRole($role);

        $token = $user->createToken('register_token')->accessToken;

        return response()->json([
            'success' => true,
            'message' => 'Registration successful',
            'data'    => [
                'token' => $token,
                'user'  => $user
            ]
        ], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'identifier' => 'required',
            'password' => 'required'
        ]);

        $user = User::where('email', $request->identifier)
            ->orWhere('phone_number', $request->identifier)
            ->first();

        if (!$user) {
            LoginActivityLog::create([
                'email' => $request->identifier,
                'ip_address' => $request->ip(),
                'city' => $request->header('X-City') ?? $request->input('city'),
                'region' => $request->header('X-Region') ?? $request->input('region'),
                'country' => $request->header('X-Country') ?? $request->input('country'),
                'timezone' => $request->header('X-Timezone') ?? $request->input('timezone'),
                'isp' => $request->header('X-ISP') ?? $request->input('isp'),
                'user_agent' => $request->userAgent(),
                'platform' => $request->header('X-Platform') ?? $request->input('platform'),
                'device_name' => $request->header('X-Device-Name') ?? $request->input('device_name'),
                'app_version' => $request->header('X-App-Version') ?? $request->input('app_version'),
                'device_fingerprint_hash' => ($request->header('X-Device-Fingerprint') || $request->input('device_fingerprint')) ? hash('sha256', (string) ($request->header('X-Device-Fingerprint') ?? $request->input('device_fingerprint'))) : null,
                'firebase_token_hash' => ($request->header('X-Firebase-Token') || $request->input('firebase_token')) ? hash('sha256', (string) ($request->header('X-Firebase-Token') ?? $request->input('firebase_token'))) : null,
                'last_seen_at' => now(),
                'status' => 'failed',
                'failure_reason' => 'User not found',
            ]);

            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }

        if (!Hash::check($request->password, $user->password)) {
            LoginActivityLog::create([
                'email' => $request->identifier,
                'ip_address' => $request->ip(),
                'city' => $request->header('X-City') ?? $request->input('city'),
                'region' => $request->header('X-Region') ?? $request->input('region'),
                'country' => $request->header('X-Country') ?? $request->input('country'),
                'timezone' => $request->header('X-Timezone') ?? $request->input('timezone'),
                'isp' => $request->header('X-ISP') ?? $request->input('isp'),
                'user_agent' => $request->userAgent(),
                'platform' => $request->header('X-Platform') ?? $request->input('platform'),
                'device_name' => $request->header('X-Device-Name') ?? $request->input('device_name'),
                'app_version' => $request->header('X-App-Version') ?? $request->input('app_version'),
                'device_fingerprint_hash' => ($request->header('X-Device-Fingerprint') || $request->input('device_fingerprint')) ? hash('sha256', (string) ($request->header('X-Device-Fingerprint') ?? $request->input('device_fingerprint'))) : null,
                'firebase_token_hash' => ($request->header('X-Firebase-Token') || $request->input('firebase_token')) ? hash('sha256', (string) ($request->header('X-Firebase-Token') ?? $request->input('firebase_token'))) : null,
                'last_seen_at' => now(),
                'status' => 'failed',
                'failure_reason' => 'Invalid credentials',
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials'
            ], 401);
        }

        // Allow mobile and dashboard roles to login
        // Role check temporarily disabled for mobile testing.
        // The frontend will use returned role/driver data instead.

        /* OTP Logic Commented Out
        Otp::where('identifier', $request->identifier)->delete();

        $otpCode = rand(100000, 999999);

        Otp::create([
            'identifier' => $request->identifier,
            'otp'        => $otpCode,
            'expires_at' => now()->addMinutes(5)
        ]);

        if (filter_var($request->identifier, FILTER_VALIDATE_EMAIL)) {
            Mail::to($request->identifier)->send(new OtpMail($otpCode));
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP sent successfully. Please check your email.',
        ], 200);
        */

        // T-RIDE RBAC V2-C4A ACCOUNT STATUS
        if ($user->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'This account is inactive or suspended.'
            ], 403);
        }

        // Direct Login Logic
        $user->load('roles');
        $driver = \App\Models\Driver::where('user_id', $user->id)->first();
        $token = $user->createToken('login_token')->accessToken;

        // Get user roles for frontend redirection
        $roles = $user->roles->map(function($role) {
            return [
                'id' => $role->id,
                'name' => $role->name
            ];
        });

        LoginActivityLog::create([
            'user_id' => $user->id,
            'user_type' => $driver ? 'driver' : optional($user->roles->first())->name,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone_number,
            'ip_address' => $request->ip(),
            'city' => $request->header('X-City') ?? $request->input('city'),
            'region' => $request->header('X-Region') ?? $request->input('region'),
            'country' => $request->header('X-Country') ?? $request->input('country'),
            'timezone' => $request->header('X-Timezone') ?? $request->input('timezone'),
            'isp' => $request->header('X-ISP') ?? $request->input('isp'),
            'user_agent' => $request->userAgent(),
            'platform' => $request->header('X-Platform') ?? $request->input('platform'),
            'device_name' => $request->header('X-Device-Name') ?? $request->input('device_name'),
            'app_version' => $request->header('X-App-Version') ?? $request->input('app_version'),
            'device_fingerprint_hash' => ($request->header('X-Device-Fingerprint') || $request->input('device_fingerprint')) ? hash('sha256', (string) ($request->header('X-Device-Fingerprint') ?? $request->input('device_fingerprint'))) : null,
            'firebase_token_hash' => ($request->header('X-Firebase-Token') || $request->input('firebase_token')) ? hash('sha256', (string) ($request->header('X-Firebase-Token') ?? $request->input('firebase_token'))) : null,
            'last_seen_at' => now(),
            'status' => 'success',
        ]);

        return response()->json([
            'success' => true,
            'status' => true,
            'message' => 'Login successful',
            // T-RIDE V2-C14: password-change state for Staff.
            'must_change_password' => (bool) $user->must_change_password,
            'token' => $token,
            'role' => $driver ? 'Driver' : optional($user->roles->first())->name,
            'role_name' => $driver ? 'Driver' : optional($user->roles->first())->name,
            'user_type' => $driver ? 'Driver' : optional($user->roles->first())->name,
            'is_driver' => $driver ? true : false,
            'roles' => $user->roles->pluck('name')->values(),
            'driver' => $driver,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
                'role' => $driver ? 'Driver' : optional($user->roles->first())->name,
                'role_name' => $driver ? 'Driver' : optional($user->roles->first())->name,
                'user_type' => $driver ? 'Driver' : optional($user->roles->first())->name,
                'is_driver' => $driver ? true : false,
                'roles' => $roles
            ],
            'data' => [
                'token' => $token,
                'driver' => $driver,
                'role' => $driver ? 'Driver' : optional($user->roles->first())->name,
                'roles' => $user->roles->pluck('name')->values(),
                'user'  => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone_number' => $user->phone_number,
                    'role' => $driver ? 'Driver' : optional($user->roles->first())->name,
                    'role_name' => $driver ? 'Driver' : optional($user->roles->first())->name,
                    'user_type' => $driver ? 'Driver' : optional($user->roles->first())->name,
                    'is_driver' => $driver ? true : false,
                    'roles' => $roles
                ]
            ]
        ], 200);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'identifier' => 'required',
            'otp'        => 'required'
        ]);

        $otp = Otp::where('identifier', $request->identifier)
            ->where('otp', $request->otp)
            ->where('is_used', false)
            ->where('expires_at', '>', now())
            ->first();

        if (!$otp) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired OTP'
            ], 401);
        }

        $otp->update(['is_used' => true]);

        $user = User::where('email', $request->identifier)
            ->orWhere('phone_number', $request->identifier)
            ->first();

        // Allow admin and vendor roles
        if (!$user || (!$user->hasRole('admin') && !$user->hasRole('vendor'))) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.'
            ], 403);
        }

        $user->load('roles');
        $driver = \App\Models\Driver::where('user_id', $user->id)->first();
        $token = $user->createToken('login_token')->accessToken;

        // Get user roles for frontend redirection
        $roles = $user->roles->map(function($role) {
            return [
                'id' => $role->id,
                'name' => $role->name
            ];
        });

        return response()->json([
            'success' => true,
            'status' => true,
            'message' => 'Login successful',
            'token' => $token,
            'role' => $driver ? 'Driver' : optional($user->roles->first())->name,
            'role_name' => $driver ? 'Driver' : optional($user->roles->first())->name,
            'user_type' => $driver ? 'Driver' : optional($user->roles->first())->name,
            'is_driver' => $driver ? true : false,
            'roles' => $user->roles->pluck('name')->values(),
            'driver' => $driver,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
                'role' => $driver ? 'Driver' : optional($user->roles->first())->name,
                'role_name' => $driver ? 'Driver' : optional($user->roles->first())->name,
                'user_type' => $driver ? 'Driver' : optional($user->roles->first())->name,
                'is_driver' => $driver ? true : false,
                'roles' => $roles
            ],
            'data' => [
                'token' => $token,
                'driver' => $driver,
                'role' => $driver ? 'Driver' : optional($user->roles->first())->name,
                'roles' => $user->roles->pluck('name')->values(),
                'user'  => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone_number' => $user->phone_number,
                    'role' => $driver ? 'Driver' : optional($user->roles->first())->name,
                    'role_name' => $driver ? 'Driver' : optional($user->roles->first())->name,
                    'user_type' => $driver ? 'Driver' : optional($user->roles->first())->name,
                    'is_driver' => $driver ? true : false,
                    'roles' => $roles
                ]
            ]
        ], 200);
    }

    public function logout(Request $request)
    {
        $request->user()->token()->revoke();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully'
        ], 200);
    }

    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $user = User::where('email', $request->email)->first();

        if (!$user) {
            return response()->json([
                'success' => true, // Keep true to prevent enumeration, or false if you prefer explicit error
                'message' => 'If your email exists in our system, you will receive a password reset link.'
            ], 200);
        }

        // Generate OTP/Token
        $otpCode = rand(100000, 999999);

        // Delete old OTPs
        Otp::where('identifier', $request->email)->delete();

        Otp::create([
            'identifier' => $request->email,
            'otp'        => $otpCode,
            'expires_at' => now()->addMinutes(15)
        ]);

        // Send Email
        Mail::to($request->email)->send(new OtpMail($otpCode));

        return response()->json([
            'success' => true,
            'message' => 'OTP sent successfully to your email.'
        ], 200);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required',
            'password' => 'required|min:6|confirmed'
        ]);

        $otp = Otp::where('identifier', $request->email)
            ->where('otp', $request->otp)
            ->where('is_used', false)
            ->where('expires_at', '>', now())
            ->first();

        if (!$otp) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired OTP'
            ], 400); // Bad Request
        }

        $user = User::where('email', $request->email)->first();

        if (!$user) {
            LoginActivityLog::create([
                'email' => $request->email,
                'ip_address' => $request->ip(),
                'city' => $request->header('X-City') ?? $request->input('city'),
                'region' => $request->header('X-Region') ?? $request->input('region'),
                'country' => $request->header('X-Country') ?? $request->input('country'),
                'timezone' => $request->header('X-Timezone') ?? $request->input('timezone'),
                'isp' => $request->header('X-ISP') ?? $request->input('isp'),
                'user_agent' => $request->userAgent(),
                'platform' => $request->header('X-Platform') ?? $request->input('platform'),
                'device_name' => $request->header('X-Device-Name') ?? $request->input('device_name'),
                'app_version' => $request->header('X-App-Version') ?? $request->input('app_version'),
                'device_fingerprint_hash' => ($request->header('X-Device-Fingerprint') || $request->input('device_fingerprint')) ? hash('sha256', (string) ($request->header('X-Device-Fingerprint') ?? $request->input('device_fingerprint'))) : null,
                'firebase_token_hash' => ($request->header('X-Firebase-Token') || $request->input('firebase_token')) ? hash('sha256', (string) ($request->header('X-Firebase-Token') ?? $request->input('firebase_token'))) : null,
                'last_seen_at' => now(),
                'status' => 'failed',
                'failure_reason' => 'User not found',
            ]);

            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }

        $user->password = bcrypt($request->password);
        $user->save();

        $otp->update(['is_used' => true]);

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully. You can now login.'
        ], 200);
    }
}
