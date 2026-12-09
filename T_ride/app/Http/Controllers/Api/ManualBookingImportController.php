<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ManualBookingImport;
use App\Services\ManualBookingPoParserService;
use App\Services\ManualBookingGeoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManualBookingImportController extends Controller
{
    /**
     * List recent PO imports for admin review.
     */
    public function index(): JsonResponse
    {
        $imports = ManualBookingImport::query()
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json([
            'status' => true,
            'data' => $imports,
        ]);
    }

    /**
     * Store a PO in private Laravel storage.
     *
     * IMPORTANT:
     * - does not parse the PO
     * - does not create a ManualBooking
     * - does not dispatch
     * - does not notify anyone
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'po' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:15360',
            ],
        ]);

        $file = $validated['po'];

        $realPath = $file->getRealPath();

        if (!$realPath || !is_readable($realPath)) {
            throw ValidationException::withMessages([
                'po' => ['Unable to read uploaded PO.'],
            ]);
        }

        $sha256 = hash_file('sha256', $realPath);

        if (!$sha256 || strlen($sha256) !== 64) {
            throw ValidationException::withMessages([
                'po' => ['Unable to fingerprint uploaded PO.'],
            ]);
        }

        /*
         * Duplicate protection for admin uploads.
         *
         * Do not create another import for an identical file that is already
         * active in the review pipeline or already approved.
         *
         * Rejected / failed imports may intentionally be uploaded again.
         */
        $duplicate = ManualBookingImport::query()
            ->where('sha256', $sha256)
            ->whereIn('status', [
                ManualBookingImport::STATUS_UPLOADED,
                ManualBookingImport::STATUS_PARSING,
                ManualBookingImport::STATUS_PENDING_REVIEW,
                ManualBookingImport::STATUS_APPROVED,
            ])
            ->latest('id')
            ->first();

        if ($duplicate) {
            return response()->json([
                'status' => true,
                'duplicate' => true,
                'message' => 'This PO has already been imported.',
                'data' => $duplicate,
            ], 200);
        }

        $extension = strtolower(
            $file->getClientOriginalExtension() ?: 'bin'
        );

        $storageName =
            now()->format('Y/m/d') . '/' .
            Str::uuid()->toString() . '.' .
            $extension;

        $storedPath = null;

        try {
            /*
             * "local" is private server-side Laravel storage.
             * Do NOT use the public disk for PO documents.
             */
            $storedPath = $file->storeAs(
                'manual-booking-pos/' . dirname($storageName),
                basename($storageName),
                'manual_booking_pos'
            );

            if (!$storedPath || !Storage::disk('manual_booking_pos')->exists($storedPath)) {
                throw new \RuntimeException(
                    'PO could not be persisted to private storage.'
                );
            }

            $import = ManualBookingImport::create([
                'source' =>
                    ManualBookingImport::SOURCE_ADMIN_UPLOAD,

                'status' =>
                    ManualBookingImport::STATUS_UPLOADED,

                'original_filename' =>
                    basename($file->getClientOriginalName()),

                'stored_path' => $storedPath,

                'mime_type' => $file->getMimeType(),

                'file_size' => $file->getSize(),

                'sha256' => $sha256,
            ]);

            return response()->json([
                'status' => true,
                'duplicate' => false,
                'message' => 'PO uploaded successfully.',
                'data' => $import,
            ], 201);
        } catch (Throwable $e) {
            /*
             * Avoid orphaned files if DB creation fails.
             */
            if (
                $storedPath &&
                Storage::disk('manual_booking_pos')->exists($storedPath)
            ) {
                Storage::disk('manual_booking_pos')->delete($storedPath);
            }

            throw $e;
        }
    }

    /**
     * Parse one uploaded PO into staging data for admin review.
     *
     * IMPORTANT:
     * - does not create a ManualBooking
     * - does not dispatch
     * - does not notify
     * - does not perform financial operations
     */
    public function parse(
        ManualBookingImport $manualBookingImport,
        ManualBookingPoParserService $parser,
        ManualBookingGeoService $geoService
    ): JsonResponse {
        /*
         * Claim the import atomically.
         *
         * Only a fresh uploaded import may enter parsing.
         */
        $claimed = DB::transaction(function () use (
            $manualBookingImport
        ) {
            $locked = ManualBookingImport::query()
                ->whereKey($manualBookingImport->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $locked->status !==
                ManualBookingImport::STATUS_UPLOADED
            ) {
                return false;
            }

            $locked->update([
                'status' =>
                    ManualBookingImport::STATUS_PARSING,

                'parse_error' => null,
            ]);

            return true;
        });

        if (!$claimed) {
            $manualBookingImport->refresh();

            return response()->json([
                'status' => false,
                'message' =>
                    'This PO is not available for parsing.',
                'data' => $manualBookingImport,
            ], 409);
        }

        try {
            $manualBookingImport->refresh();

            $result = $parser->parse(
                $manualBookingImport
            );

            $data = $result['data'] ?? [];
            $confidence = $result['confidence'] ?? [];
            $warnings = $result['warnings'] ?? [];

            if (!is_array($data)) {
                throw new \RuntimeException(
                    'Parser returned invalid parsed data.'
                );
            }

            $referenceNumber =
                $data['reference_number'] ?? null;

            /*
             * Geographic enrichment remains staging-only.
             *
             * Parsing is still considered successful if Google cannot
             * resolve the addresses. In that case the import remains
             * reviewable and the admin receives a warning.
             */
            $geo = null;

            try {
                $geo = $geoService->resolveParsed(
                    $data
                );
            } catch (Throwable $geoException) {
                $warnings[] =
                    'Automatic geocoding/timezone detection failed.';
            }

            /*
             * Finalize only if this request still owns the parsing state.
             */
            $saved = DB::transaction(function () use (
                $manualBookingImport,
                $data,
                $confidence,
                $warnings,
                $referenceNumber,
                $geo
            ) {
                $locked = ManualBookingImport::query()
                    ->whereKey($manualBookingImport->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    $locked->status !==
                    ManualBookingImport::STATUS_PARSING
                ) {
                    return false;
                }

                $locked->update([
                    'status' =>
                        ManualBookingImport::STATUS_PENDING_REVIEW,

                    'reference_number' =>
                        $referenceNumber,

                    'parsed_data' =>
                        $data,

                    'parse_confidence' =>
                        is_array($confidence)
                            ? $confidence
                            : [],

                    'parse_warnings' =>
                        is_array($warnings)
                            ? $warnings
                            : [],

                    'parse_error' =>
                        null,

                    'parsed_at' =>
                        now(),

                    'pickup_lat' =>
                        data_get($geo, 'pickup.lat'),

                    'pickup_lng' =>
                        data_get($geo, 'pickup.lng'),

                    'dropoff_lat' =>
                        data_get($geo, 'dropoff.lat'),

                    'dropoff_lng' =>
                        data_get($geo, 'dropoff.lng'),

                    'detected_timezone' =>
                        data_get($geo, 'timezone.id'),
                ]);

                return true;
            });

            if (!$saved) {
                throw new \RuntimeException(
                    'PO parsing state changed before completion.'
                );
            }

            $manualBookingImport->refresh();

            return response()->json([
                'status' => true,
                'message' =>
                    'PO parsed and is ready for admin review.',
                'data' => $manualBookingImport,
            ]);
        } catch (Throwable $e) {
            /*
             * Mark failed only if this request still owns parsing.
             * Never overwrite a later administrative state.
             */
            DB::transaction(function () use (
                $manualBookingImport,
                $e
            ) {
                $locked = ManualBookingImport::query()
                    ->whereKey($manualBookingImport->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    $locked &&
                    $locked->status ===
                    ManualBookingImport::STATUS_PARSING
                ) {
                    $locked->update([
                        'status' =>
                            ManualBookingImport::STATUS_FAILED,

                        'parse_error' =>
                            mb_substr($e->getMessage(), 0, 2000),
                    ]);
                }
            });

            throw $e;
        }
    }

    /**
     * Retrieve one import record.
     *
     * File bytes are intentionally NOT exposed here.
     */
    public function show(
        ManualBookingImport $manualBookingImport
    ): JsonResponse {
        return response()->json([
            'status' => true,
            'data' => $manualBookingImport,
        ]);
    }
}
