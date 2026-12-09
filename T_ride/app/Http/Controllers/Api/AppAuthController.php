<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Otp;
use App\Models\LoginActivityLog;
use App\Models\Feedback;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Twilio\Rest\Client;
use App\Mail\OtpMail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use App\Services\IpGeoLookupService;

class AppAuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'identifier' => 'required',
            'password' => 'required'
        ]);

        $geo = app(IpGeoLookupService::class)->lookup($request->ip());

        $user = User::where('email', $request->identifier)
            ->orWhere('phone_number', $request->identifier)
            ->orWhere('whatsapp_number', $request->identifier)
            ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            LoginActivityLog::create([
                'email' => $request->identifier,
                'ip_address' => $request->ip(),
                'city' => $request->header('X-City') ?? $request->input('city') ?? ($geo['city'] ?? null),
                'region' => $request->header('X-Region') ?? $request->input('region') ?? ($geo['region'] ?? null),
                'country' => $request->header('X-Country') ?? $request->input('country') ?? ($geo['country'] ?? null),
                'timezone' => $request->header('X-Timezone') ?? $request->input('timezone') ?? ($geo['timezone'] ?? null),
                'isp' => $request->header('X-ISP') ?? $request->input('isp') ?? ($geo['isp'] ?? null),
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
                'status' => false,
                'message' => 'Invalid credentials'
            ], 401);
        }

        $user->load('roles');
        $driver = \App\Models\Driver::where('user_id', $user->id)->first();

        // T-RIDE ACCESS LOG SUCCESS APP LOGIN
        LoginActivityLog::create([
            'user_id' => $user->id,
            'user_type' => $driver ? 'driver' : optional($user->roles->first())->name,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone_number,
            'ip_address' => $request->ip(),
            'city' => $request->header('X-City') ?? $request->input('city') ?? ($geo['city'] ?? null),
            'region' => $request->header('X-Region') ?? $request->input('region') ?? ($geo['region'] ?? null),
            'country' => $request->header('X-Country') ?? $request->input('country') ?? ($geo['country'] ?? null),
            'timezone' => $request->header('X-Timezone') ?? $request->input('timezone') ?? ($geo['timezone'] ?? null),
            'isp' => $request->header('X-ISP') ?? $request->input('isp') ?? ($geo['isp'] ?? null),
            'user_agent' => $request->userAgent(),
            'platform' => $request->header('X-Platform') ?? $request->input('platform'),
            'device_name' => $request->header('X-Device-Name') ?? $request->input('device_name'),
            'app_version' => $request->header('X-App-Version') ?? $request->input('app_version'),
            'device_fingerprint_hash' => ($request->header('X-Device-Fingerprint') || $request->input('device_fingerprint')) ? hash('sha256', (string) ($request->header('X-Device-Fingerprint') ?? $request->input('device_fingerprint'))) : null,
            'firebase_token_hash' => ($request->header('X-Firebase-Token') || $request->input('firebase_token')) ? hash('sha256', (string) ($request->header('X-Firebase-Token') ?? $request->input('firebase_token'))) : null,
            'last_seen_at' => now(),
            'status' => 'success',
        ]);

        $roleNames = $user->roles->pluck('name');

        $isDriver = $roleNames->contains('driver');
        $isVendor = $roleNames->contains('vendor');

        $driverApplication = null;
        $vendorApplication = null;
        $vendor = null;

        if ($isDriver) {
            $driverApplication = \App\Models\PartnerApplication::query()
                ->where('type', 'driver')
                ->where('status', 'approved')
                ->where('user_id', $user->id)
                ->latest()
                ->first();
        }

        if ($isVendor) {
            $vendorApplication = \App\Models\PartnerApplication::query()
                ->where('type', 'vendor')
                ->where('status', 'approved')
                ->where('user_id', $user->id)
                ->latest()
                ->first();

            $vendor = \App\Models\Vendor::where(
                'user_id',
                $user->id
            )->first();
        }

        if ($user->must_change_password) {
            $next = 'change_password';
        } elseif ($isDriver) {
            $next = $driver
                ? 'home'
                : 'driver_profile_setup';
        } elseif ($isVendor) {
            $vendorOnboardingComplete =
                $vendorApplication?->onboarding_completed_at !== null
                && $vendor !== null;

            $next = $vendorOnboardingComplete
                ? 'vendor_dashboard'
                : 'vendor_onboarding';
        } else {
            $next = 'location';
        }

        return response()->json([
            'status' => true,
            'message' => 'Login successful',
            'user' => array_merge($user->toArray(), [
                'driver_id' => $driver?->id,
                'role' => $isDriver
                    ? 'Driver'
                    : optional($user->roles->first())->name,
                'roles' => $isDriver
                    ? array_merge([['name' => 'Driver']], $user->roles->toArray())
                    : $user->roles->toArray(),
                'is_driver' => $isDriver,
                'user_type' => $isDriver
                    ? 'Driver'
                    : optional($user->roles->first())->name,
            ]),
            'role' => $isDriver
                ? 'Driver'
                : optional($user->roles->first())->name,
            'roles' => $isDriver
                ? array_values(array_unique(array_merge(['Driver'], $roleNames->all())))
                : $roleNames,
            'is_driver' => $isDriver,
            'driver' => $driver,
            'driver_onboarding_completed' => $isDriver
                ? $driver !== null
                : null,
            'driver_application' => $isDriver
                ? $driverApplication
                : null,
            'vendor' => $vendor,
            'vendor_onboarding_completed' => $isVendor
                ? (
                    $vendorApplication?->onboarding_completed_at !== null
                    && $vendor !== null
                )
                : null,
            'token' => $user->createToken('MobileApp')->accessToken,
            'must_change_password' => (bool) $user->must_change_password,
            'next' => $next,
        ]);
    }


    public function changePassword(Request $request)
    {
        $request->validate([
            'password' => 'required|string|min:12|confirmed',
        ]);

        $user = $request->user('api');

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        // T-RIDE V2-C15: suspended accounts cannot restore access.
        if ($user->status !== 'active') {
            return response()->json([
                'status' => false,
                'message' => 'Account inactive or suspended.',
            ], 403);
        }

        // The User model hashes passwords automatically.
        $user->password = $request->password;
        $user->must_change_password = false;
        $user->save();

        // Revoke other Passport access tokens after password change.
        // Preserve the current token so the user can continue securely.
        $currentToken = $user->token();
        $currentTokenId = $currentToken ? $currentToken->id : null;

        if ($currentTokenId !== null) {
            // T-RIDE V2-C18: revoke all other Passport tokens,
            // including tokens whose OAuth client is excluded by
            // the filtered HasApiTokens::tokens() relationship.
            $tokenModel = \Laravel\Passport\Passport::tokenModel();

            $tokenModel::query()
                ->where('user_id', $user->getAuthIdentifier())
                ->where('id', '!=', $currentTokenId)
                ->update(['revoked' => true]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Password changed successfully.',
            'must_change_password' => false,
            'next' => $user->driver_id ? 'home' : 'location',
        ]);
    }

public function sendOtp(Request $request)
{
    $request->validate([
        'method' => 'required|in:phone,email,whatsapp',
    ]);

    $method = $request->input('method');
    $identifier = null;

    if ($method === 'phone') {
        $request->validate([
            'phone_number' => 'required|string'
        ]);
        $identifier = $request->phone_number;
    }

    if ($method === 'email') {
        $request->validate([
            'email' => 'required|email'
        ]);
        $identifier = $request->email;
    }

    if ($method === 'whatsapp') {
        $request->validate([
            'whatsapp_number' => 'required|string'
        ]);
        $identifier = $request->whatsapp_number;
    }

    $settings = \App\Models\OtpSetting::current();
    $staticMode = (bool) $settings->static_otp_enabled;

    $otp = $staticMode
        ? (string) $settings->static_otp_code
        : (string) random_int(1000, 9999);

    Otp::updateOrCreate(
        ['identifier' => $identifier],
        [
            'method' => $method,
            'otp' => $otp,
            'expires_at' => now()->addMinutes(10),
            'is_used' => false,
        ]
    );

    if (!$staticMode) {
        try {
            if ($method === 'phone') {
                $client = new Client(
                    env('TWILIO_SID'),
                    env('TWILIO_AUTH_TOKEN')
                );

                $client->messages->create(
                    $identifier,
                    [
                        'from' => env('TWILIO_PHONE_NUMBER'),
                        'body' => "Your T-Ride verification code is {$otp}",
                    ]
                );
            }

            if ($method === 'whatsapp') {
                $client = new Client(
                    env('TWILIO_SID'),
                    env('TWILIO_AUTH_TOKEN')
                );

                $client->messages->create(
                    "whatsapp:{$identifier}",
                    [
                        'from' => env('TWILIO_WHATSAPP_NUMBER'),
                        'body' => "Your T-Ride verification code is {$otp}",
                    ]
                );
            }

            if ($method === 'email') {
                Mail::to($identifier)->send(
                    new OtpMail($otp)
                );
            }

        } catch (\Throwable $e) {

            Otp::where('identifier', $identifier)
                ->where('otp', $otp)
                ->where('is_used', false)
                ->delete();

            Log::error('OTP delivery failed', [
                'method' => $method,
                'identifier' => $identifier,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to deliver the verification code. Please try again.',
            ], 503);
        }
    }

    $response = [
        'status' => true,
        'message' => $staticMode
            ? 'Static OTP mode is enabled.'
            : 'OTP sent successfully.',
        'next' => 'verify_otp',
    ];

    if ($staticMode) {
        $response['otp'] = $otp;
        $response['otp_debug'] = $otp;
    }

    return response()->json($response);
}

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'identifier' => 'required',
            'otp' => 'required'
        ]);

        $query = Otp::where('identifier', $request->identifier)
            ->where('expires_at', '>', now());

    $query->where('otp', (string) $request->otp);

        $otp = $query->latest()->first();

        if (!$otp) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid or expired OTP'
            ], 422);
        }

        $otp->update(['is_used' => true]);


        return response()->json([
            'status' => true,
            'message' => 'OTP verified successfully',
            'next' => 'role'
        ]);
    }

    public function register(Request $request)
    {
        $request->validate([
            'identifier' => 'required',
            'name' => 'required|string|max:255',
            'password' => 'required|min:8',
            'role' => 'required|string',
            'language_id' => 'required|exists:languages,id',
            'address' => 'nullable|string',
            'city' => 'nullable|string',
            'region' => 'nullable|string',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $otp = Otp::where('identifier', $request->identifier)
            ->where('is_used', true)
            ->latest()
            ->first();

        if (!$otp) {
            return response()->json([
                'status' => false,
                'message' => 'OTP verification required'
            ], 403);
        }

        $column = null;

        if ($otp->method === 'phone') {
            $column = 'phone_number';
        } elseif ($otp->method === 'email') {
            $column = 'email';
        } elseif ($otp->method === 'whatsapp') {
            $column = 'whatsapp_number';
        }

        if (!$column) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid OTP method'
            ], 422);
        }

        try {
            $user = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $otp, $column) {
                $data = [
                    'name' => $request->name,
                    'password' => Hash::make($request->password),
                    'language_id' => $request->language_id,
                    'address' => $request->address,
                    'city' => $request->city,
                    'region' => $request->region,
                    'status' => 'active',
                    $column => $otp->identifier,
                ];

                if ($request->hasFile('photo')) {
                    $photo = $request->file('photo');
                    $photoName = time() . '.' . $photo->getClientOriginalExtension();
                    $photo->move(public_path('uploads/photos'), $photoName);
                    $data['photo'] = $photoName;
                }

                $user = User::where($column, $otp->identifier)->first();

                if ($user) {
                    $updateData = [
                        'name' => $request->name ?: $user->name,
                        'language_id' => $request->language_id ?: $user->language_id,
                        'address' => $user->address ?: $request->address,
                        'city' => $user->city ?: $request->city,
                        'region' => $user->region ?: $request->region,
                        'status' => $user->status ?: 'active',
                    ];

                    $updateData['password'] = Hash::make($request->password);

                    if (isset($data['photo'])) {
                        $updateData['photo'] = $data['photo'];
                    }

                    $user->update(array_filter($updateData, fn($v) => !is_null($v)));
                } else {
                    $user = User::create($data);
                }

                $roleName = strtolower($request->role);
                $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'api']);
                if (!$user->hasRole($roleName)) {
                    $user->assignRole($role);
                }

    
            // T-RIDE VENDOR REGISTRATION RC1
            if (strtolower($request->role) === 'vendor') {

                $categoryId =
                    $request->category_id
                    ?? \App\Models\Category::where('status', 1)
                        ->orderBy('id')
                        ->value('id')
                    ?? \App\Models\Category::orderBy('id')
                        ->value('id');

                if (!$categoryId) {
                    throw new \RuntimeException(
                        'A vendor category is required before vendor registration.'
                    );
                }

                \App\Models\Vendor::firstOrCreate(
                    [
                        'user_id' => $user->id
                    ],
                    [
                        'category_id' => $categoryId,
                        'name' => $request->name,
                        'address' => $request->address
                            ?? 'Omaha, Nebraska, USA',
                        'country' => $request->country
                            ?? 'US',
                        'city' => $request->city
                            ?? 'Omaha',
                        'commission_rate' => 0,
                        'status' => 1,
                        'is_open' => false,
                        'is_available_for_delivery' => 1,
                        'total_orders' => 0,
                        'total_revenue' => 0,
                        'rating' => 0,
                    ]
                );
            }

            if (strtolower($request->role) === 'driver') {
                    $existingDriver = \App\Models\Driver::where('user_id', $user->id)->first();

                    if (!$existingDriver) {
                        \App\Models\Driver::create([
                            'user_id' => $user->id,
                            'driver_id' => 'DRV-' . $user->id,
                            'name' => $user->name,
                            'address' => $user->address ?? 'Test address',
                            'region' => $user->region ?? 'NE',
                            'city' => $user->city ?? 'Omaha',
                            'type_id' => 3,
                            'vehicle_model' => $request->vehicle_model,
                            'vehicle_plate_number' => $request->vehicle_plate_number,
                            'vehicle_color' => $request->vehicle_color,
                            'trips' => 0,
                            'rating' => 0,
                            'completion_rate' => 0,
                            'status' => 'active',
                            'is_online' => 0,
                            'account_status' => 'pending_review',
                            'background_check_status' => 'not_started',
                        ]);
                    }
                }

                return $user;
            });

            return response()->json([
                'status' => true,
                'message' => 'Registration successful',
                'user' => $user,
                'driver' => \App\Models\Driver::where('user_id', $user->id)->first(),
                'token' => $user->createToken('MobileApp')->accessToken,
                'next' => strtolower($request->role) === 'driver' ? 'home' : 'location'
            ]);

        } catch (\Throwable $e) {
            Log::error('Registration failed', [
                'message' => $e->getMessage()
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Registration failed. Please try again.'
            ], 500);
        }
    }

    public function saveLocation(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);

        $request->user()->update([
            'lat' => $request->lat,
            'lng' => $request->lng,
        ]);


        return response()->json([
            'status' => true,
            'message' => 'Location saved'
        ]);
    }

    public function getProfile()
    {
        $user = User::Select('id', 'name', 'email', 'phone_number', 'whatsapp_number', 'photo', 'address', 'city', 'region', 'language_id', 'status', 'created_at', 'updated_at')->findorfail(Auth::id());
        $user->load('roles');


        return response()->json([
            'status' => true,
            'user' => $user
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = User::findOrFail(Auth::id());

        $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string',
            'phone_number' => 'nullable|string|max:30|unique:users,phone_number,' . $user->id,
            'region' => 'nullable|string',
            'city' => 'nullable|string',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $data = $request->only(['name', 'address', 'region', 'city']);

        if ($request->filled('phone_number') && $request->phone_number !== $user->phone_number) {
            abort_if(\App\Models\Driver::query()->where('user_id', $user->id)->exists(),
                422, 'Use phone verification to add a driver phone number.');
            $data['phone_number'] = $request->phone_number;
        }

        if ($request->hasFile('photo')) {
            // Delete old photo if it exists
            if ($user->photo) {
                $oldPath = public_path('uploads/photos/' . $user->photo);
                if (File::exists($oldPath)) {
                    File::delete($oldPath);
                }
            }

            $photo = $request->file('photo');
            $photoName = time() . '.' . $photo->getClientOriginalExtension();
            $photo->move(public_path('uploads/photos'), $photoName);
            $data['photo'] = $photoName;
        }

        $user->update($data);



        return response()->json([
            'status' => true,
            'message' => 'Profile updated successfully',
            'user' => $user->load('roles')
        ]);
    }

    public function submitFeedback(Request $request)
    {

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'role' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'comments' => 'required|string',
        ]);

        Feedback::create([
            'user_id' => Auth::id(),
            'name' => $request->name,
            'email' => $request->email,
            'role' => $request->role,
            'city' => $request->city,
            'comments' => $request->comments,
        ]);


        return response()->json([
            'status' => true,
            'message' => 'Feedback submitted successfully'
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->token()->revoke();


        return response()->json([
            'status' => true,
            'message' => 'Successfully logged out'
        ]);
    }


    private function sendSms($to, $otp)
    {
        try {
            $client = new Client(env('TWILIO_SID'), env('TWILIO_AUTH_TOKEN'));
            $client->messages->create($to, [
                'from' => env('TWILIO_PHONE_NUMBER'),
                'body' => "Your T-Ride verification code is: $otp"
            ]);
        } catch (\Exception $e) {
            Log::error($e->getMessage());
        }
    }

    private function sendWhatsapp($to, $otp)
    {
        try {
            $client = new Client(env('TWILIO_SID'), env('TWILIO_AUTH_TOKEN'));
            $client->messages->create("whatsapp:$to", [
                'from' => env('TWILIO_WHATSAPP_NUMBER'),
                'body' => "Your T-Ride verification code is: $otp"
            ]);
        } catch (\Exception $e) {
            Log::error($e->getMessage());
        }
    }

    private function sendEmail($to, $otp)
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Mail::to($to)->send(new OtpMail($otp));
        }
    }
}
