<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PartnerApplication;
use App\Models\ExternalDriver;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminPartnerApplicationController extends Controller
{
    public function index(Request $request)
    {
        $query = PartnerApplication::query()->latest();

        if ($request->filled('type') && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('state', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'status' => true,
            'data' => $query->paginate(20),
        ]);
    }

    public function show(PartnerApplication $partnerApplication)
    {
        $externalDriver = null;
        $externalDriverMatch = null;

        if ($partnerApplication->type === 'driver') {
            $metadata = $partnerApplication->metadata ?? [];

            $linkedExternalDriverId =
                data_get(
                    $metadata,
                    'onboarding.external_driver_id'
                );

            // 1. Strongest relationship: persisted ExternalDriver ID.
            if ($linkedExternalDriverId) {
                $externalDriver =
                    \App\Models\ExternalDriver::find(
                        $linkedExternalDriverId
                    );

                if ($externalDriver) {
                    $externalDriverMatch = 'linked_id';
                }
            }

            // 2. Exact normalized email.
            if (
                !$externalDriver
                && $partnerApplication->email
            ) {
                $email = strtolower(
                    trim($partnerApplication->email)
                );

                $externalDriver =
                    \App\Models\ExternalDriver::query()
                        ->whereRaw(
                            'LOWER(TRIM(email)) = ?',
                            [$email]
                        )
                        ->first();

                if ($externalDriver) {
                    $externalDriverMatch = 'email';
                }
            }

            // 3. Exact phone digits.
            // Never match by name alone.
            if (
                !$externalDriver
                && $partnerApplication->phone
            ) {
                $applicationPhone =
                    preg_replace(
                        '/[^0-9]/',
                        '',
                        (string) $partnerApplication->phone
                    );

                if ($applicationPhone !== '') {
                    $externalDriver =
                        \App\Models\ExternalDriver::query()
                            ->whereNotNull('phone')
                            ->get()
                            ->first(function ($driver) use (
                                $applicationPhone
                            ) {
                                $driverPhone =
                                    preg_replace(
                                        '/[^0-9]/',
                                        '',
                                        (string) $driver->phone
                                    );

                                return $driverPhone !== ''
                                    && $driverPhone ===
                                        $applicationPhone;
                            });

                    if ($externalDriver) {
                        $externalDriverMatch = 'phone';
                    }
                }
            }
        }

        $currentDriverProfile = null;

        if ($externalDriver) {
            $currentDriverProfile = [
                'id' => $externalDriver->id,
                'name' => $externalDriver->name,
                'phone' => $externalDriver->phone,
                'email' => $externalDriver->email,

                'address' => $externalDriver->address,
                'address_line2' =>
                    $externalDriver->address_line2,
                'city' => $externalDriver->city,
                'state' => $externalDriver->state,
                'postal_code' =>
                    $externalDriver->postal_code,

                'vehicle_make' =>
                    $externalDriver->vehicle_make,
                'vehicle_model' =>
                    $externalDriver->vehicle_model,
                'vehicle_year' =>
                    $externalDriver->vehicle_year,
                'vehicle_color' =>
                    $externalDriver->vehicle_color,
                'license_plate' =>
                    $externalDriver->license_plate,
                'plate_state' =>
                    $externalDriver->plate_state,

                'drivers_license_number' =>
                    $externalDriver
                        ->drivers_license_number,
                'drivers_license_state' =>
                    $externalDriver
                        ->drivers_license_state,
                'drivers_license_expiration' =>
                    $externalDriver
                        ->drivers_license_expiration,

                'insurance_company' =>
                    $externalDriver->insurance_company,
                'insurance_policy_number' =>
                    $externalDriver
                        ->insurance_policy_number,
                'insurance_expiration' =>
                    $externalDriver
                        ->insurance_expiration,

                'status' => $externalDriver->status,

                'profile_complete' =>
                    method_exists(
                        $externalDriver,
                        'profileComplete'
                    )
                        ? (bool)
                            $externalDriver
                                ->profileComplete()
                        : false,

                'match_type' => $externalDriverMatch,
            ];
        }

        return response()->json([
            'status' => true,
            'data' => array_merge(
                $partnerApplication->toArray(),
                [
                    'current_external_driver' =>
                        $currentDriverProfile,
                ]
            ),
        ]);
    }

    public function updateStatus(Request $request, int $id)
    {
        $validated = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'pending',
                    'under_review',
                    'approved',
                    'rejected',
                ]),
            ],
            'review_notes' => 'nullable|string|max:5000',
        ]);

        $application = PartnerApplication::findOrFail($id);

        $application->status = $validated['status'];

        if (array_key_exists('review_notes', $validated)) {
            $application->review_notes = $validated['review_notes'];
        }

        if (in_array($validated['status'], ['approved', 'rejected'], true)) {
            $application->reviewed_at = now();
            $application->reviewed_by = auth()->id();
        } else {
            $application->reviewed_at = null;
            $application->reviewed_by = null;
        }

        $application->save();

        $provisioned = false;

        if ($validated['status'] === 'approved') {
            if ($application->type === 'vendor') {
                $this->provisionApprovedVendor($application);
                $provisioned = true;
            } elseif ($application->type === 'driver') {
                $this->provisionApprovedDriver($application);
                $provisioned = true;
            }
        }

        $message = 'Application updated successfully.';

        if ($provisioned && $application->type === 'vendor') {
            $message = 'Vendor application approved. Vendor account provisioned and store setup is required.';
        } elseif ($provisioned && $application->type === 'driver') {
            $message = 'Driver application approved. Driver account provisioned and driver onboarding is required.';
        }

        return response()->json([
            'status' => true,
            'message' => $message,
            'data' => $application->fresh(),
        ]);
    }


    private function provisionApprovedVendor(PartnerApplication $application): User
    {
        if ($application->type !== 'vendor') {
            throw new \RuntimeException('This application is not a vendor application.');
        }

        return DB::transaction(function () use ($application) {
            $user = $application->user_id
                ? User::query()->whereKey($application->user_id)->lockForUpdate()->firstOrFail()
                : User::query()->where('email', $application->email)->lockForUpdate()->first();
            $isNewUser = !$user;

            if (!$user) {
                $user = User::create([
                    'name' => $application->name,
                    'email' => $application->email,
                    'phone_number' => $application->phone,
                    'city' => $application->city,
                    'region' => $application->state,
                    'status' => 1,

                    // Unknown random password.
                    // Vendor must set their own password through the OTP flow.
                    'password' => Hash::make(Str::random(64)),
                    'must_change_password' => true,
                ]);
            } else {
                // Never replace an existing user's password.
                // Only fill safe missing profile information.
                if (!$user->city && $application->city) {
                    $user->city = $application->city;
                }

                if (!$user->region && $application->state) {
                    $user->region = $application->state;
                }

                $user->save();
            }

            $vendorRole = Role::where('name', 'vendor')
                ->where('guard_name', 'api')
                ->firstOrFail();

            if (!$user->hasRole($vendorRole)) {
                $user->assignRole($vendorRole);
            }

            $application->user_id = $user->id;

            $metadata = $application->metadata ?? [];
            $metadata['onboarding'] = [
                'account_provisioned' => true,
                'store_setup_required' => true,
                'password_setup_required' => $isNewUser,
                'provisioned_at' => now()->toIso8601String(),
            ];

            $application->metadata = $metadata;
            $application->save();

            return $user;
        });
    }

    private function provisionApprovedDriver(
        PartnerApplication $application
    ): ExternalDriver {
        if ($application->type !== 'driver') {
            throw new \RuntimeException(
                'This application is not a driver application.'
            );
        }

        return DB::transaction(function () use ($application) {
            $email = strtolower(trim((string) $application->email));
            $phone = trim((string) $application->phone);

            /*
             * Keep normalization compatible with the existing
             * ExternalDriver identity fields.
             */
            $emailNormalized = $email !== ''
                ? $email
                : null;

            $phoneNormalized = $phone !== ''
                ? preg_replace('/\D+/', '', $phone)
                : null;

            /*
             * Prefer an exact normalized identity match.
             * Email is checked first, then phone.
             */
            $driver = null;

            if ($emailNormalized) {
                $driver = ExternalDriver::where(
                    'email_normalized',
                    $emailNormalized
                )->first();

                if (!$driver) {
                    $driver = ExternalDriver::whereRaw(
                        'LOWER(email) = ?',
                        [$emailNormalized]
                    )->first();
                }
            }

            if (!$driver && $phoneNormalized) {
                $driver = ExternalDriver::where(
                    'phone_normalized',
                    $phoneNormalized
                )->first();
            }

            $isNewDriver = !$driver;

            if (!$driver) {
                $driver = new ExternalDriver();
            }

            $profile = data_get(
                $application->metadata,
                'external_driver',
                []
            );

            if (!is_array($profile)) {
                $profile = [];
            }

            /*
             * Identity/contact from the application.
             */
            $driver->name = $application->name;
            $driver->phone = $phone !== '' ? $phone : $driver->phone;
            $driver->phone_normalized =
                $phoneNormalized ?: $driver->phone_normalized;

            $driver->email =
                $email !== '' ? $email : $driver->email;

            $driver->email_normalized =
                $emailNormalized ?: $driver->email_normalized;

            /*
             * Operational address.
             *
             * city/state live on the main PartnerApplication record.
             * The remaining address fields live under metadata.external_driver.
             */
            $driver->address =
                $profile['address'] ?? $driver->address;

            $driver->address_line2 =
                $profile['address_line2'] ?? $driver->address_line2;

            $driver->city =
                $application->city ?: $driver->city;

            $driver->state =
                $application->state ?: $driver->state;

            $driver->postal_code =
                $profile['postal_code'] ?? $driver->postal_code;

            /*
             * Vehicle.
             */
            $driver->vehicle_make =
                $profile['vehicle_make'] ?? $driver->vehicle_make;

            $driver->vehicle_model =
                $profile['vehicle_model'] ?? $driver->vehicle_model;

            $driver->vehicle_year =
                $profile['vehicle_year'] ?? $driver->vehicle_year;

            $driver->vehicle_color =
                $profile['vehicle_color'] ?? $driver->vehicle_color;

            $driver->license_plate =
                $profile['license_plate'] ?? $driver->license_plate;

            $driver->plate_state =
                $profile['plate_state'] ?? $driver->plate_state;

            /*
             * Driver license — admin-only information.
             */
            $driver->drivers_license_number =
                $profile['drivers_license_number']
                ?? $driver->drivers_license_number;

            $driver->drivers_license_state =
                $profile['drivers_license_state']
                ?? $driver->drivers_license_state;

            $driver->drivers_license_expiration =
                $profile['drivers_license_expiration']
                ?? $driver->drivers_license_expiration;

            /*
             * Insurance — admin-only information.
             */
            $driver->insurance_company =
                $profile['insurance_company']
                ?? $driver->insurance_company;

            $driver->insurance_policy_number =
                $profile['insurance_policy_number']
                ?? $driver->insurance_policy_number;

            $driver->insurance_expiration =
                $profile['insurance_expiration']
                ?? $driver->insurance_expiration;

            $driver->status = ExternalDriver::STATUS_ACTIVE;
            $driver->save();

            /*
             * Keep PartnerApplication.user_id untouched.
             *
             * That column historically references users and must NOT
             * be repurposed to store an ExternalDriver ID.
             */
            $metadata = $application->metadata ?? [];

            $metadata['onboarding'] = [
                'external_driver_provisioned' => true,
                'external_driver_id' => $driver->id,
                'profile_complete' => true,
                'provisioned_at' => now()->toIso8601String(),
                'created_new_external_driver' => $isNewDriver,
            ];

            $application->metadata = $metadata;
            $application->save();

            return $driver;
        });
    }

    public function stats()
    {
        return response()->json([
            'status' => true,
            'data' => [
                'total' => PartnerApplication::count(),
                'pending' => PartnerApplication::where('status', 'pending')->count(),
                'under_review' => PartnerApplication::where('status', 'under_review')->count(),
                'approved' => PartnerApplication::where('status', 'approved')->count(),
                'rejected' => PartnerApplication::where('status', 'rejected')->count(),

                'drivers' => PartnerApplication::where('type', 'driver')->count(),
                'vendors' => PartnerApplication::where('type', 'vendor')->count(),
                'business' => PartnerApplication::where('type', 'business')->count(),
                'fleet' => PartnerApplication::where('type', 'fleet')->count(),
            ],
        ]);
    }
}
