<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PartnerApplication;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PartnerApplicationController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => [
                'required',
                Rule::in(['driver', 'vendor', 'business', 'fleet']),
            ],

            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',

            'company_name' => 'nullable|string|max:255',
            'website' => 'nullable|string|max:255',

            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',

            'fleet_size' => 'nullable|integer|min:1|max:100000',
            'message' => 'nullable|string|max:5000',

            // Lightweight external-driver application fields.
            'address' => 'nullable|string|max:255',
            'address_line2' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',

            'vehicle_make' => 'nullable|string|max:100',
            'vehicle_model' => 'nullable|string|max:100',
            'vehicle_year' => 'nullable|integer|min:1980|max:2100',
            'vehicle_color' => 'nullable|string|max:50',
            'license_plate' => 'nullable|string|max:50',
            'plate_state' => 'nullable|string|max:100',

            'drivers_license_number' => 'nullable|string|max:100',
            'drivers_license_state' => 'nullable|string|max:100',
            'drivers_license_expiration' => 'nullable|date',

            'insurance_company' => 'nullable|string|max:255',
            'insurance_policy_number' => 'nullable|string|max:100',
            'insurance_expiration' => 'nullable|date',
        ]);

        if (
            in_array(
                $validated['type'],
                ['vendor', 'business', 'fleet'],
                true
            ) &&
            empty($validated['company_name'])
        ) {
            return response()->json([
                'message' => 'Business or company name is required.',
            ], 422);
        }

        $metadata = null;

        if ($validated['type'] === 'driver') {
            $requiredDriverFields = [
                'phone',
                'address',
                'city',
                'state',
                'postal_code',
                'vehicle_make',
                'vehicle_model',
                'vehicle_year',
                'vehicle_color',
                'license_plate',
                'plate_state',
                'drivers_license_number',
                'drivers_license_state',
                'drivers_license_expiration',
                'insurance_company',
                'insurance_policy_number',
                'insurance_expiration',
            ];

            foreach ($requiredDriverFields as $field) {
                if (blank($validated[$field] ?? null)) {
                    return response()->json([
                        'message' => 'Please complete all required driver information.',
                        'errors' => [
                            $field => ['This field is required.'],
                        ],
                    ], 422);
                }
            }

            $metadata = [
                'external_driver' => [
                    'address' => $validated['address'],
                    'address_line2' => $validated['address_line2'] ?? null,
                    'postal_code' => $validated['postal_code'],

                    'vehicle_make' => $validated['vehicle_make'],
                    'vehicle_model' => $validated['vehicle_model'],
                    'vehicle_year' => (int) $validated['vehicle_year'],
                    'vehicle_color' => $validated['vehicle_color'],
                    'license_plate' => $validated['license_plate'],
                    'plate_state' => $validated['plate_state'],

                    'drivers_license_number' =>
                        $validated['drivers_license_number'],

                    'drivers_license_state' =>
                        $validated['drivers_license_state'],

                    'drivers_license_expiration' =>
                        $validated['drivers_license_expiration'],

                    'insurance_company' =>
                        $validated['insurance_company'],

                    'insurance_policy_number' =>
                        $validated['insurance_policy_number'],

                    'insurance_expiration' =>
                        $validated['insurance_expiration'],
                ],
            ];
        }

        $baseFields = [
            'type',
            'name',
            'email',
            'phone',
            'company_name',
            'website',
            'city',
            'state',
            'country',
            'fleet_size',
            'message',
        ];

        $applicationData = [];

        foreach ($baseFields as $field) {
            $applicationData[$field] = $validated[$field] ?? null;
        }

        $application = PartnerApplication::create([
            ...$applicationData,
            'metadata' => $metadata,
            'status' => 'pending',
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Your application has been submitted successfully.',
            'application_id' => $application->id,
        ], 201);
    }
}
