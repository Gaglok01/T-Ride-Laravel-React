<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\OtpMail;
use App\Models\Otp;
use App\Models\OtpSetting;
use App\Models\PartnerApplication;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class VendorActivationController extends Controller
{
    /**
     * Send an OTP only to a newly-provisioned approved vendor
     * that still needs to create their password.
     */
    public function sendOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));

        $user = User::whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'No vendor account was found for this email.',
            ], 404);
        }

        $approvedApplication = PartnerApplication::query()
            ->where('type', 'vendor')
            ->where('status', 'approved')
            ->where('user_id', $user->id)
            ->exists();

        if (!$approvedApplication) {
            return response()->json([
                'status' => false,
                'message' => 'This vendor account has not been approved yet.',
            ], 403);
        }

        $isVendor = $user->roles()
            ->where('guard_name', 'api')
            ->where('name', 'vendor')
            ->exists();

        if (!$isVendor) {
            return response()->json([
                'status' => false,
                'message' => 'Vendor account is not provisioned correctly.',
            ], 403);
        }

        /*
         * Existing users keep their existing password.
         * Only newly-created vendor accounts need activation.
         */
        if (!$user->must_change_password) {
            return response()->json([
                'status' => false,
                'message' => 'This account is already activated. Please sign in with your existing password.',
                'next' => 'vendor_login',
            ], 409);
        }

        $settings = OtpSetting::current();
        $staticMode = (bool) $settings->static_otp_enabled;

        $otpCode = $staticMode
            ? (string) $settings->static_otp_code
            : (string) random_int(100000, 999999);

        Otp::where('identifier', $user->email)
            ->where('is_used', false)
            ->delete();

        Otp::create([
            'identifier' => $user->email,
            'method' => 'email',
            'otp' => $otpCode,
            'expires_at' => now()->addMinutes(10),
            'is_used' => false,
        ]);

        if (!$staticMode) {
            try {
                Mail::to($user->email)->send(
                    new OtpMail($otpCode)
                );
            } catch (\Throwable $e) {
                Otp::where('identifier', $user->email)
                    ->where('otp', $otpCode)
                    ->where('is_used', false)
                    ->delete();

                Log::error('Vendor activation OTP delivery failed', [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'message' => $e->getMessage(),
                ]);

                return response()->json([
                    'status' => false,
                    'message' => 'Unable to deliver the activation code. Please try again.',
                ], 503);
            }
        }

        $response = [
            'status' => true,
            'message' => $staticMode
                ? 'Vendor activation OTP created in static test mode.'
                : 'Activation code sent successfully.',
            'email' => $user->email,
            'expires_in' => 600,
            'next' => 'vendor_set_password',
        ];

        /*
         * Keep this only while static OTP/testing mode is enabled.
         * Production mode never returns the OTP.
         */
        if ($staticMode) {
            $response['otp_debug'] = $otpCode;
        }

        return response()->json($response);
    }

    /**
     * Consume the OTP and create the vendor's first real password.
     */
    public function setPassword(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'otp' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = strtolower(trim($validated['email']));

        $user = User::whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Vendor account not found.',
            ], 404);
        }

        $approvedApplication = PartnerApplication::query()
            ->where('type', 'vendor')
            ->where('status', 'approved')
            ->where('user_id', $user->id)
            ->exists();

        if (!$approvedApplication) {
            return response()->json([
                'status' => false,
                'message' => 'Vendor approval is required.',
            ], 403);
        }

        $isVendor = $user->roles()
            ->where('guard_name', 'api')
            ->where('name', 'vendor')
            ->exists();

        if (!$isVendor) {
            return response()->json([
                'status' => false,
                'message' => 'Vendor account is not provisioned correctly.',
            ], 403);
        }

        if (!$user->must_change_password) {
            return response()->json([
                'status' => false,
                'message' => 'This vendor account is already activated.',
                'next' => 'vendor_login',
            ], 409);
        }

        $otp = Otp::query()
            ->where('identifier', $user->email)
            ->where('method', 'email')
            ->where('otp', (string) $validated['otp'])
            ->where('is_used', false)
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (!$otp) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid or expired activation code.',
            ], 422);
        }

        DB::transaction(function () use ($user, $otp, $validated) {
            /*
             * User model already casts password as "hashed",
             * so assigning the plain password here hashes it once.
             */
            $user->password = $validated['password'];
            $user->must_change_password = false;

            if (!$user->email_verified_at) {
                $user->email_verified_at = now();
            }

            $user->save();

            $otp->is_used = true;
            $otp->save();

            Otp::where('identifier', $user->email)
                ->where('id', '!=', $otp->id)
                ->where('is_used', false)
                ->delete();

            $application = PartnerApplication::query()
                ->where('type', 'vendor')
                ->where('status', 'approved')
                ->where('user_id', $user->id)
                ->latest()
                ->first();

            if ($application) {
                $metadata = $application->metadata ?? [];

                $onboarding = $metadata['onboarding'] ?? [];

                $onboarding['account_provisioned'] = true;
                $onboarding['password_setup_required'] = false;
                $onboarding['password_setup_completed'] = true;
                $onboarding['password_setup_completed_at'] = now()->toIso8601String();

                $metadata['onboarding'] = $onboarding;

                $application->metadata = $metadata;
                $application->save();
            }
        });

        return response()->json([
            'status' => true,
            'message' => 'Vendor account activated successfully. You can now sign in.',
            'must_change_password' => false,
            'next' => 'vendor_login',
        ]);
    }
}
