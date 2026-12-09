<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExternalDriver;
use App\Models\ExternalDriverProfileToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExternalDriverProfileController extends Controller
{
    private function resolveToken(
        string $token
    ): ExternalDriverProfileToken {
        abort_unless(
            strlen($token) === 64
            && ctype_xdigit($token),
            404
        );

        $record = ExternalDriverProfileToken::with(
            'externalDriver'
        )
            ->where(
                'token_hash',
                hash('sha256', $token)
            )
            ->firstOrFail();

        abort_unless(
            $record->isUsable()
            && $record->externalDriver
            && $record->externalDriver->status
                === ExternalDriver::STATUS_ACTIVE,
            404
        );

        return $record;
    }

    public function show(string $token): JsonResponse
    {
        $record = $this->resolveToken($token);
        $driver = $record->externalDriver;

        /*
         * This endpoint intentionally returns the operational
         * profile because possession of the active, expiring
         * token authorizes this driver to review/update it.
         *
         * Stripe/payment credentials are never returned.
         */
        return response()->json([
            'status' => true,
            'data' => [
                'driver' => [
                    'name' => $driver->name,

                    'address' => $driver->address,
                    'address_line2' => $driver->address_line2,
                    'city' => $driver->city,
                    'state' => $driver->state,
                    'postal_code' => $driver->postal_code,

                    'vehicle_make' => $driver->vehicle_make,
                    'vehicle_model' => $driver->vehicle_model,
                    'vehicle_year' => $driver->vehicle_year,
                    'vehicle_color' => $driver->vehicle_color,
                    'license_plate' => $driver->license_plate,
                    'plate_state' => $driver->plate_state,

                    'drivers_license_number' =>
                        $driver->drivers_license_number,
                    'drivers_license_state' =>
                        $driver->drivers_license_state,
                    'drivers_license_expiration' =>
                        optional(
                            $driver->drivers_license_expiration
                        )->format('Y-m-d'),

                    'insurance_company' =>
                        $driver->insurance_company,
                    'insurance_policy_number' =>
                        $driver->insurance_policy_number,
                    'insurance_expiration' =>
                        optional(
                            $driver->insurance_expiration
                        )->format('Y-m-d'),
                ],

                'profile_complete' =>
                    $driver->profileComplete(),

                'missing_profile_fields' =>
                    $driver->missingProfileFields(),

                'expires_at' =>
                    $record->expires_at?->toIso8601String(),
            ],
        ]);
    }

    public function update(
        Request $request,
        string $token
    ): JsonResponse {
        $record = $this->resolveToken($token);

        $currentYear = (int) now()->year;

        $data = $request->validate([
            'address' => [
                'required',
                'string',
                'max:255',
            ],
            'address_line2' => [
                'nullable',
                'string',
                'max:255',
            ],
            'city' => [
                'required',
                'string',
                'max:100',
            ],
            'state' => [
                'required',
                'string',
                'max:100',
            ],
            'postal_code' => [
                'required',
                'string',
                'max:20',
            ],

            'vehicle_make' => [
                'required',
                'string',
                'max:100',
            ],
            'vehicle_model' => [
                'required',
                'string',
                'max:100',
            ],
            'vehicle_year' => [
                'required',
                'integer',
                'min:1980',
                'max:'.($currentYear + 1),
            ],
            'vehicle_color' => [
                'required',
                'string',
                'max:50',
            ],
            'license_plate' => [
                'required',
                'string',
                'max:50',
            ],
            'plate_state' => [
                'required',
                'string',
                'max:100',
            ],

            'drivers_license_number' => [
                'required',
                'string',
                'max:100',
            ],
            'drivers_license_state' => [
                'required',
                'string',
                'max:100',
            ],
            'drivers_license_expiration' => [
                'required',
                'date',
                'after_or_equal:today',
            ],

            'insurance_company' => [
                'required',
                'string',
                'max:150',
            ],
            'insurance_policy_number' => [
                'required',
                'string',
                'max:150',
            ],
            'insurance_expiration' => [
                'required',
                'date',
                'after_or_equal:today',
            ],
        ]);

        DB::transaction(
            function () use ($record, $data): void {
                $lockedToken =
                    ExternalDriverProfileToken::query()
                        ->whereKey($record->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                /*
                 * Re-check inside the transaction. This prevents
                 * two simultaneous requests from reusing a token.
                 */
                abort_unless(
                    $lockedToken->isUsable(),
                    409,
                    'This profile update link is no longer valid.'
                );

                $driver = ExternalDriver::query()
                    ->whereKey(
                        $lockedToken->external_driver_id
                    )
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless(
                    $driver->status
                        === ExternalDriver::STATUS_ACTIVE,
                    403
                );

                $driver->fill($data);
                $driver->save();

                /*
                 * Successful completion makes this URL one-time.
                 */
                $lockedToken->used_at = now();
                $lockedToken->save();
            }
        );

        return response()->json([
            'status' => true,
            'message' =>
                'Driver profile updated successfully.',
            'data' => [
                'profile_complete' => true,
            ],
        ]);
    }
}
