<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Controller;
use App\Models\DispatchAttempt;
use App\Models\DispatchSetting;
use App\Models\DocumentQueueItem;
use App\Models\Driver;
use App\Models\DriverChallenge;
use App\Models\DriverChallengeParticipant;
use App\Models\DriverJobQueue;
use App\Models\DriverReview;
use App\Models\PlatformCommissionSetting;
use App\Models\Ride;
use App\Models\ServiceZone;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\DocumentParserService;
use App\Services\DriverEligibilityService;
use App\Services\DriverOnboardingCompletionService;
use App\Services\FaceDetectionService;
use App\Services\FirestoreRideSyncService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class AppDriverController extends Controller
{
    /**
     * Driver Profile Setup
     */
    public function setupProfile(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'address' => 'required|string',
            'region' => 'required|string',
            'city' => 'required|string',
            'type_id' => 'required|exists:types,id',
            'vehicle_model' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $driver = Driver::updateOrCreate(
            ['user_id' => Auth::id()],
            [
                'driver_id' => 'DRV-'.strtoupper(substr(md5(Auth::id()), 0, 8)),
                'name' => $request->name,
                'address' => $request->address,
                'region' => $request->region,
                'city' => $request->city,
                'type_id' => $request->type_id,
                'vehicle_model' => $request->vehicle_model,
                'account_status' => 'pending',
            ]
        );

        // Link driver back to user
        $user = Auth::user();
        $user->driver_id = $driver->driver_id;
        $user->save();

        /*
         * Mark only the basic Driver Profile Setup step as completed.
         * Documents, background check and face verification remain
         * separate compliance/eligibility requirements.
         */
        $application = \App\Models\PartnerApplication::query()
            ->where('type', 'driver')
            ->where('status', 'approved')
            ->where('user_id', $user->id)
            ->latest()
            ->first();

        if ($application) {
            $metadata = $application->metadata ?? [];
            $onboarding = $metadata['onboarding'] ?? [];

            $onboarding['driver_profile_setup_required'] = false;
            $onboarding['driver_profile_setup_completed'] = true;
            $onboarding['driver_profile_setup_completed_at'] =
                now()->toIso8601String();

            $metadata['onboarding'] = $onboarding;

            $application->metadata = $metadata;
            $application->save();
        }

        return response()->json([
            'status' => true,
            'message' => 'Profile setup successfully, please upload documents',
            'data' => $driver,
            'next' => 'driver_documents',
        ]);
    }

    /**
     * Upload Driver Documents
     */
    public function uploadDocuments(Request $request)
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver profile not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'image' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'cnic_front' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'cnic_back' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'license_front' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'license_back' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'vehicle_registration' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'vehicle_photo' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'insurance' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $docs = $driver->documents ?? [];

        $fileFields = ['image', 'cnic_front', 'cnic_back', 'license_front', 'license_back', 'vehicle_registration', 'vehicle_photo', 'insurance'];
        $uploadedDocuments = [];

        foreach ($fileFields as $field) {
            if ($request->hasFile($field)) {
                $existingQueueItem = DocumentQueueItem::where('driver_id', $driver->id)
                    ->where('document_type', $field)
                    ->latest()
                    ->first();

                if ($existingQueueItem && in_array($existingQueueItem->status, [
                    'approved',
                    'verified',
                ])) {
                    return response()->json([
                        'status' => false,
                        'message' => ucfirst(str_replace('_', ' ', $field)).' is already approved and cannot be changed from the app.',
                        'document_type' => $field,
                        'document_status' => $existingQueueItem->status,
                    ], 409);
                }

                $path = $request->file($field)->store('driver_docs', 'public');

                if ($field !== 'image') {
                    $docs[$field] = $path;
                }

                // Auto parse uploaded documents and decide review status.
                $parser = new DocumentParserService;

                $ocrText = '';
                $parsed = [];
                $autoStatus = 'pending';
                $rejectionReason = null;

                if ($field === 'image') {
                    $face = (new FaceDetectionService)->analyzeProfilePhoto($path);
                    $autoStatus = $face['status'] ?? 'pending';
                    $rejectionReason = $face['reason'] ?? null;
                    $parsed = [
                        '_face_detection' => $face,
                    ];

                    if (($face['status'] ?? null) === 'rejected') {
                        $autoStatus = 'rejected';
                        $rejectionReason = $face['reason'] ?? 'Profile photo could not be verified. Please upload a clear face photo.';
                    } elseif (($face['status'] ?? null) === 'approved') {
                        $autoStatus = 'approved';
                    } else {
                        $autoStatus = 'pending_review';
                        $rejectionReason = $face['reason'] ?? 'Face verification needs manual review.';
                    }
                } else {
                    $ocrText = $parser->extractTextFromStoragePath($path);
                    $parsed = $parser->parseText($ocrText, $field);

                    if (! empty($parsed['_document_rejected'])) {
                        $autoStatus = 'rejected';
                        $rejectionReason = $parsed['_rejection_reason'] ?? 'Invalid document';
                    } elseif (! empty($parsed)) {
                        $autoStatus = 'approved';
                    } else {
                        $autoStatus = 'pending';
                    }
                }

                DocumentQueueItem::updateOrCreate(
                    [
                        'driver_id' => $driver->id,
                        'document_type' => $field,
                    ],
                    [
                        'file_path' => $path,
                        'city' => $driver->city ?? null,
                        'status' => $autoStatus,
                        'rejection_reason' => $rejectionReason,
                    ]
                );

                $uploadedDocuments[$field] = [
                    'document_type' => $field,
                    'status' => $autoStatus,
                    'rejection_reason' => $rejectionReason,
                    'file_path' => $path,
                ];

                if (! empty($parsed) && empty($parsed['_document_rejected'])) {
                    $existingParsed = $driver->parsed_documents ?? [];
                    $existingParsed[$field] = array_merge($parsed, [
                        '_ocr_status' => $autoStatus,
                        '_ocr_text_sample' => substr($ocrText, 0, 500),
                    ]);

                    $driver->parsed_documents = $existingParsed;

                    if ($field === 'image' && $autoStatus === 'approved') {
                        $driver->image = $path;
                    }

                    if ($field !== 'image') {
                        $driver->forceFill($parsed);
                    }

                    $driver->save();

                    $driver->eligible_products = app(DriverEligibilityService::class)->calculate($driver);
                    $driver->save();
                }
            }
        }

        $identityVerification = null;

        $currentDocs = $docs ?: ($driver->documents ?? []);
        $selfiePath = $driver->image ?: null;
        $licensePath = $currentDocs['license_front'] ?? null;

        if ($selfiePath && $licensePath) {
            $identityVerification = (new FaceDetectionService)->compareDriverIdentity($selfiePath, $licensePath);

            $faceStatus = $identityVerification['status'] ?? 'pending_review';
            $faceScore = $identityVerification['score'] ?? null;
            $faceReason = $identityVerification['reason'] ?? null;

            $driver->forceFill([
                'face_match_score' => $faceScore,
                'face_verification_status' => $faceStatus,
                'face_verification_reason' => $faceReason,
                'face_verified_at' => $faceStatus === 'approved' ? now() : null,
            ])->save();

            DocumentQueueItem::updateOrCreate(
                [
                    'driver_id' => $driver->id,
                    'document_type' => 'image',
                ],
                [
                    'file_path' => $selfiePath,
                    'city' => $driver->city ?? null,
                    'status' => $faceStatus,
                    'rejection_reason' => $faceReason,
                ]
            );

            $existingParsed = $driver->parsed_documents ?? [];
            $existingParsed['image']['_identity_verification'] = $identityVerification;
            $driver->parsed_documents = $existingParsed;
            $driver->save();
        }

        $driver->update([
            'documents' => $docs,
            'image' => $driver->image,
            'account_status' => $driver->account_status,
        ]);

        $onboardingStatus = app(DriverOnboardingCompletionService::class)
            ->evaluate($driver->fresh());

        $responseMessage = 'Documents uploaded successfully';

        if ($identityVerification) {
            $faceStatus = $identityVerification['status'] ?? 'pending_review';

            if ($faceStatus === 'approved') {
                $responseMessage = 'Identity verified successfully.';
            } elseif ($faceStatus === 'pending_review') {
                $responseMessage = 'Your identity verification needs manual review.';
            } elseif ($faceStatus === 'rejected') {
                $responseMessage = $identityVerification['reason'] ?? 'Identity verification failed. Please retake your selfie and upload a clear driver license photo.';
            }
        }

        return response()->json([
            'status' => true,
            'message' => $responseMessage,
            'uploaded_documents' => $uploadedDocuments,
            'identity_verification' => $identityVerification,
            'onboarding_status' => $onboardingStatus,
            'data' => $driver->fresh(),
        ]);
    }

    /**
     * Get Driver Current Status
     */
    public function getStatus()
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver profile not found'], 404);
        }

        $requiredDocumentTypes = [
            'license_front',
            'license_back',
            'insurance',
            'vehicle_registration',
            'image',
        ];

        $approvedRequiredDocuments = DocumentQueueItem::where('driver_id', $driver->id)
            ->whereIn('document_type', $requiredDocumentTypes)
            ->where('status', 'approved')
            ->distinct('document_type')
            ->count('document_type');

        $requiredDocsApproved = $approvedRequiredDocuments >= count($requiredDocumentTypes);

        $backgroundCheckApproved = in_array(
            $driver->background_check_status,
            ['approved', 'clear'],
            true
        );

        $faceApproved = $driver->face_verification_status === 'approved';

        $canDrive = (bool) $driver->admin_override || (
            $driver->account_status === 'approved'
            && $driver->status === 'Active'
            && $requiredDocsApproved
            && $backgroundCheckApproved
            && $faceApproved
        );

        return response()->json([
            'status' => true,
            'message' => 'Driver status loaded',
            'account_status' => $driver->account_status,
            'driver_status' => $driver->status,
            'background_check_status' => $driver->background_check_status,
            'face_verification_status' => $driver->face_verification_status,
            'face_match_score' => $driver->face_match_score,
            'face_verification_reason' => $driver->face_verification_reason,
            'is_online' => (bool) $driver->is_online,
            'data' => [
                'id' => $driver->id,
                'account_status' => $driver->account_status,
                'driver_status' => $driver->status,
                'background_check_status' => $driver->background_check_status,
                'face_verification_status' => $driver->face_verification_status,
                'face_match_score' => $driver->face_match_score,
                'face_verification_reason' => $driver->face_verification_reason,
                'documents_approved' => $requiredDocsApproved,
                'background_check_approved' => $backgroundCheckApproved,
                'face_approved' => $faceApproved,
                'is_online' => (bool) $driver->is_online,
                'can_drive' => $canDrive,
            ],
        ]);
    }

    /**
     * Toggle Online/Offline Status
     */
    public function toggleOnline(Request $request)
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver profile not found'], 404);
        }

        if ($driver->account_status !== 'approved') {
            return response()->json(['status' => false, 'message' => 'Your account is not approved yet'], 403);
        }

        $requiredDocumentTypes = [
            'license_front',
            'license_back',
            'insurance',
            'vehicle_registration',
            'image',
        ];

        $approvedRequiredDocuments = DocumentQueueItem::where('driver_id', $driver->id)
            ->whereIn('document_type', $requiredDocumentTypes)
            ->where('status', 'approved')
            ->distinct('document_type')
            ->count('document_type');

        $requiredDocsApproved = $approvedRequiredDocuments >= count($requiredDocumentTypes);

        $documentStatuses = DocumentQueueItem::where('driver_id', $driver->id)
            ->whereIn('document_type', [
                'vehicle_registration',
                'insurance',
            ])
            ->pluck('status', 'document_type')
            ->toArray();

        $backgroundCheckApproved = in_array(
            $driver->background_check_status,
            ['approved', 'clear'],
            true
        );

        $adminOverride = (bool) $driver->admin_override;

        $faceApproved = $driver->face_verification_status === 'approved';

        $canDrive = $adminOverride || (
            $driver->account_status === 'approved'
            && $driver->status === 'Active'
            && $requiredDocsApproved
            && $backgroundCheckApproved
            && $faceApproved
        );

        if ($request->is_online && ! $canDrive) {
            $driver->update(['is_online' => false]);

            return response()->json([
                'status' => false,
                'message' => 'Driver is not eligible to go online yet.',
                'eligibility' => [
                    'account_approved' => $driver->account_status === 'approved',
                    'driver_active' => $driver->status === 'Active',
                    'documents_approved' => $requiredDocsApproved,
                    'background_check_approved' => $backgroundCheckApproved,
                    'face_approved' => $faceApproved,
                    'face_verification_status' => $driver->face_verification_status,
                    'face_match_score' => $driver->face_match_score,
                    'face_verification_reason' => $driver->face_verification_reason,
                    'admin_override' => (bool) $driver->admin_override,

                    // T-Ride earning category eligibility
                    // Courier/Delivery unlock after vehicle registration + insurance are valid.
                    'can_courier' => isset($documentStatuses['vehicle_registration'], $documentStatuses['insurance'])
                        && in_array($documentStatuses['vehicle_registration'], ['approved', 'verified'])
                        && in_array($documentStatuses['insurance'], ['approved', 'verified']),
                    'can_delivery' => isset($documentStatuses['vehicle_registration'], $documentStatuses['insurance'])
                        && in_array($documentStatuses['vehicle_registration'], ['approved', 'verified'])
                        && in_array($documentStatuses['insurance'], ['approved', 'verified']),

                    // Ride/T-Go unlock only after full verification.
                    'can_t_go' => $requiredDocsApproved && $backgroundCheckApproved,

                    // V1 conservative defaults. Later OCR/admin rules will upgrade these.
                    'can_pooling' => false,
                    'can_t_xl' => false,
                    'can_t_comfort' => false,
                    'can_medical_courier' => false,
                    'can_medical_transport' => false,
                    'can_premium' => false,
                ],
            ], 422);
        }

        $driver->update(['is_online' => (bool) $request->is_online]);
        $driver->refresh();

        return response()->json([
            'status' => true,
            'message' => $request->is_online ? 'You are now online' : 'You are now offline',
            'account_status' => $driver->account_status,
            'driver_status' => $driver->status,
            'is_online' => (bool) $driver->is_online,
            'data' => [
                'account_status' => $driver->account_status,
                'driver_status' => $driver->status,
                'is_online' => (bool) $driver->is_online,
                'can_drive' => $canDrive,
            ],
        ]);
    }

    public function getHeatMap()
    {
        $zones = ServiceZone::where('status', 'active')
            ->whereNotNull('center_lat')
            ->whereNotNull('center_lng')
            ->get()
            ->map(function ($zone) {
                return [
                    'id' => $zone->id,
                    'name' => $zone->name,
                    'description' => $zone->description,
                    'lat' => (float) $zone->center_lat,
                    'lng' => (float) $zone->center_lng,
                    'radius_meters' => (int) $zone->radius_meters,
                    'demand_level' => $zone->demand_level ?? 'normal',
                    'surge_multiplier' => (float) $zone->surge_multiplier,
                    'price_multiplier' => (float) $zone->price_multiplier,
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'message' => 'Driver heat map loaded',
            'data' => $zones,
        ]);
    }

    /**
     * Driver Dashboard Stats
     */
    public function getDashboard()
    {
        $driver = Driver::with('tier')
            ->where('user_id', Auth::id())
            ->first();

        if (! $driver) {
            return response()->json([
                'status' => false,
                'message' => 'Driver profile not found',
            ], 404);
        }

        $rides = Ride::where('driver_id', $driver->id)
            ->where('status', 'completed');

        $earningsToday = (float) (clone $rides)
            ->whereDate('completed_at', Carbon::today())
            ->sum('fare');

        $earningsWeekly = (float) (clone $rides)
            ->where('completed_at', '>=', Carbon::now()->startOfWeek())
            ->sum('fare');

        $earningsMonthly = (float) (clone $rides)
            ->where('completed_at', '>=', Carbon::now()->startOfMonth())
            ->sum('fare');

        $totalRequests = Ride::where('driver_id', $driver->id)->count();

        $acceptedRequests = Ride::where('driver_id', $driver->id)
            ->whereIn('status', ['accepted', 'arrived', 'ongoing', 'completed'])
            ->count();

        $acceptanceRate = $totalRequests > 0
            ? round(($acceptedRequests / $totalRequests) * 100, 1)
            : 0;

        $completedRequests = Ride::where('driver_id', $driver->id)
            ->where('status', 'completed')
            ->count();

        $cancelledRequests = Ride::where('driver_id', $driver->id)
            ->where('status', 'cancelled')
            ->count();

        $totalAcceptedForOutcome = $acceptedRequests + $cancelledRequests;

        $completionRate = $totalAcceptedForOutcome > 0
            ? round(($completedRequests / $totalAcceptedForOutcome) * 100, 1)
            : 0;

        $cancellationRate = $totalAcceptedForOutcome > 0
            ? round(($cancelledRequests / $totalAcceptedForOutcome) * 100, 1)
            : 0;

        $pendingDocuments = DocumentQueueItem::where('driver_id', $driver->id)
            ->where('status', 'pending')
            ->count();

        $approvedDocuments = DocumentQueueItem::where('driver_id', $driver->id)
            ->where('status', 'approved')
            ->count();

        $documentStatuses = DocumentQueueItem::where('driver_id', $driver->id)
            ->pluck('status', 'document_type')
            ->toArray();

        $todayTrips = Ride::where('driver_id', $driver->id)
            ->whereDate('completed_at', Carbon::today())
            ->count();

        $requiredDocumentTypes = [
            'license_front',
            'license_back',
            'insurance',
            'vehicle_registration',
            'image',
        ];

        $approvedRequiredDocuments = DocumentQueueItem::where('driver_id', $driver->id)
            ->whereIn('document_type', $requiredDocumentTypes)
            ->where('status', 'approved')
            ->distinct('document_type')
            ->count('document_type');

        $requiredDocsApproved = $approvedRequiredDocuments >= count($requiredDocumentTypes);

        $backgroundCheckApproved = in_array(
            $driver->background_check_status,
            ['approved', 'clear'],
            true
        );

        $adminOverride = (bool) $driver->admin_override;

        $faceApproved = $driver->face_verification_status === 'approved';

        $canDrive = $adminOverride || (
            $driver->account_status === 'approved'
            && $driver->status === 'Active'
            && $requiredDocsApproved
            && $backgroundCheckApproved
            && $faceApproved
        );

        $realRating = Ride::where('driver_id', $driver->id)
            ->whereNotNull('rating')
            ->where('rating', '>', 0)
            ->avg('rating');

        $driverRating = $realRating !== null
            ? round((float) $realRating, 2)
            : (float) $driver->rating;

        return response()->json([
            'status' => true,
            'data' => [

                'driver_id' => $driver->id,

                'name' => $driver->name,

                'vehicle_model' => $driver->vehicle_model,
                'vehicle_make' => $driver->vehicle_make,
                'vehicle_year' => $driver->vehicle_year,
                'eligible_products' => $driver->eligible_products ?? [],
                'vehicle_plate_number' => $driver->vehicle_plate_number,
                'vehicle_vin' => $driver->vehicle_vin,
                'vehicle_color' => $driver->vehicle_color,
                'license_number' => $driver->license_number,
                'license_expiration' => optional($driver->license_expiration)->toDateString(),
                'insurance_expiration' => optional($driver->insurance_expiration)->toDateString(),
                'insurance_policy_number' => $driver->insurance_policy_number,
                'parsed_documents' => $driver->parsed_documents,

                'profile_image' => $driver->image
                    ? asset('storage/'.$driver->image)
                    : null,

                'rating' => $driverRating,

                'total_trips' => (int) $driver->trips,

                'wallet_balance' => (float) Auth::user()->wallet_balance,

                'acceptance_rate' => $acceptanceRate,

                'completion_rate' => $completionRate,

                'cancellation_rate' => $cancellationRate,

                'verified' => $driver->account_status === 'approved',

                'account_status' => $driver->account_status,

                'driver_status' => $driver->status,

                'background_check_status' => $driver->background_check_status,

                'is_online' => (bool) $driver->is_online,

                'bid_enabled' => (bool) $driver->bid_enabled,
                'pooling_enabled' => (bool) $driver->pooling_enabled,
                'courier_enabled' => (bool) $driver->courier_enabled,
                'delivery_enabled' => (bool) $driver->delivery_enabled,
                'pet_friendly_enabled' => (bool) $driver->pet_friendly_enabled,

                'pending_documents' => $pendingDocuments,

                'approved_documents' => $approvedDocuments,

                'document_statuses' => $documentStatuses,

                'today_trips' => $todayTrips,

                'tier' => $driver->tier?->name ?? 'Silver',

                'can_drive' => $canDrive,

                'eligibility' => [
                    'account_approved' => $driver->account_status === 'approved',
                    'driver_active' => $driver->status === 'Active',
                    'documents_approved' => $requiredDocsApproved,
                    'background_check_approved' => $backgroundCheckApproved,
                    'face_approved' => $faceApproved,
                    'face_verification_status' => $driver->face_verification_status,
                    'face_match_score' => $driver->face_match_score,
                    'face_verification_reason' => $driver->face_verification_reason,
                    'admin_override' => (bool) $driver->admin_override,

                    // T-Ride earning category eligibility
                    // Courier/Delivery unlock after vehicle registration + insurance are valid.
                    'can_courier' => isset($documentStatuses['vehicle_registration'], $documentStatuses['insurance'])
                        && in_array($documentStatuses['vehicle_registration'], ['approved', 'verified'])
                        && in_array($documentStatuses['insurance'], ['approved', 'verified']),
                    'can_delivery' => isset($documentStatuses['vehicle_registration'], $documentStatuses['insurance'])
                        && in_array($documentStatuses['vehicle_registration'], ['approved', 'verified'])
                        && in_array($documentStatuses['insurance'], ['approved', 'verified']),

                    // Ride/T-Go unlock only after full verification.
                    'can_t_go' => $requiredDocsApproved && $backgroundCheckApproved,

                    // V1 conservative defaults. Later OCR/admin rules will upgrade these.
                    'can_pooling' => false,
                    'can_t_xl' => false,
                    'can_t_comfort' => false,
                    'can_medical_courier' => false,
                    'can_medical_transport' => false,
                    'can_premium' => false,
                ],

                'earnings' => [
                    'today' => $earningsToday,
                    'weekly' => $earningsWeekly,
                    'monthly' => $earningsMonthly,
                ],
            ],
        ]);
    }

    public function getEarningsHistory(Request $request)
    {
        $validated = $request->validate(['day' => 'sometimes|date_format:Y-m-d']);
        $user = $request->user();

        $account = \App\Models\WalletAccount::query()
            ->where('user_id', $user->id)
            ->where('account_type', \App\Models\WalletAccount::TYPE_DRIVER_EARNINGS)
            ->where('currency', 'USD')
            ->first();

        if (! $account) {
            return response()->json(['status' => true, 'data' => []])
                ->header('Cache-Control', 'private, no-store');
        }

        $today = Carbon::today();
        $firstDay = $today->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(11);
        $end = $today->copy()->addDay();

        $credits = \Illuminate\Support\Facades\DB::table('wallet_transactions')
            ->where('wallet_account_id', $account->id)
            ->where('transaction_type', 'driver_earning')
            ->where('type', 'credit');

        if (isset($validated['day'])) {
            $day = Carbon::createFromFormat('!Y-m-d', $validated['day']);
            abort_if($day->lt($firstDay) || $day->gte($end), 422, 'Day outside history range.');

            $rows = $credits
                ->where('created_at', '>=', $day)
                ->where('created_at', '<', $day->copy()->addDay())
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['id', 'description', 'amount']);
        } else {
            $rows = $credits
                ->where('created_at', '>=', $firstDay)
                ->where('created_at', '<', $end)
                ->selectRaw('DATE(created_at) AS day, SUM(amount) AS amount')
                ->groupByRaw('DATE(created_at)')
                ->orderByDesc('day')
                ->get();
        }

        return response()->json(['status' => true, 'data' => $rows])
            ->header('Cache-Control', 'private, no-store');
    }

    public function getDispatchSettings()
    {
        $settings = DispatchSetting::firstOrCreate(['id' => 1]);

        return response()->json([
            'status' => true,
            'data' => [
                'accept_timeout_seconds' => (int) $settings->accept_timeout_seconds,
                'max_retry_attempts' => (int) $settings->max_retry_attempts,
                'driver_reject_cooldown_seconds' => (int) $settings->driver_reject_cooldown_seconds,
                'dispatch_mode' => $settings->dispatch_mode,
                'driver_batch_size' => (int) $settings->driver_batch_size,
                'surge_enabled' => (bool) $settings->surge_enabled,
                'surge_multiplier' => (float) $settings->surge_multiplier,
                'auto_dispatch_enabled' => (bool) $settings->auto_dispatch_enabled,
                'emergency_stop' => (bool) $settings->emergency_stop,
            ],
        ]);
    }

    /**
     * Get New Ride Requests (Finding rides)
     */
    public function getRideRequests()
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver || ! $driver->is_online || $driver->account_status !== 'approved') {
            return response()->json(['status' => false, 'message' => 'Driver not available to take rides']);
        }

        $driverUser = $driver->user ?? \App\Models\User::find($driver->user_id);
        $driverLat = $driverUser->lat ?? null;
        $driverLng = $driverUser->lng ?? null;
        $maxPickupMiles = 25;

        $pendingAttemptIds = DispatchAttempt::whereIn('order_type', ['ride', 'courier'])
            ->where('driver_id', $driver->id)
            ->where('status', 'pending')
            ->pluck('order_id')
            ->toArray();

        $requests = Ride::where(function ($q) use ($driver, $pendingAttemptIds) {
            $q->whereIn('id', $pendingAttemptIds)
                ->orWhere(function ($x) use ($driver) {
                    $x->where('status', 'assigned')
                        ->where('driver_id', $driver->id);
                });
        })
            ->where(function ($q) use ($driver, $pendingAttemptIds) {
                $q->whereIn('id', $pendingAttemptIds)
                    ->orWhere('vehicle_type_id', $driver->type_id)
                    ->orWhereNull('vehicle_type_id');
            })
            ->whereIn('status', ['searching', 'assigned'])
            ->with(['rider'])
            ->latest()
            ->get()
            ->map(function ($ride) use ($driverLat, $driverLng, $driver) {
                $ride->service_type = $ride->service_type ?: 'ride';
                $ride->order_type = $ride->service_type;

                $eligibleProducts = $driver->eligible_products ?? [];
                if (is_string($eligibleProducts)) {
                    $decodedProducts = json_decode($eligibleProducts, true);
                    $eligibleProducts = is_array($decodedProducts) ? $decodedProducts : [];
                }
                if (! is_array($eligibleProducts)) {
                    $eligibleProducts = [];
                }

                $requiredProduct = $this->requiredProductForRide($ride);

                if ($requiredProduct && ! $this->driverCanServeProduct($eligibleProducts, $requiredProduct, $driver)) {
                    return null;
                }

                $tripDistanceMiles = $this->calculateDistance(
                    $ride->pickup_lat,
                    $ride->pickup_lng,
                    $ride->dropoff_lat,
                    $ride->dropoff_lng
                );

                $pickupDistanceMiles = null;
                if ($driverLat !== null && $driverLng !== null) {
                    $pickupDistanceMiles = $this->calculateDistance(
                        $driverLat,
                        $driverLng,
                        $ride->pickup_lat,
                        $ride->pickup_lng
                    );
                }

                $ride->distance_miles = round($tripDistanceMiles, 1);
                $ride->pickup_distance_miles = $pickupDistanceMiles === null ? null : round($pickupDistanceMiles, 1);
                $ride->duration_minutes = max(3, round($tripDistanceMiles * 2));
                $serviceType = $ride->service_type ?: 'ride';
                $ride->estimated_fare = round((float) $ride->fare * (PlatformCommissionSetting::driverSharePercentFor($serviceType) / 100), 2);

                $attempt = DispatchAttempt::where('order_type', $serviceType)
                    ->where('order_id', $ride->id)
                    ->where('driver_id', $ride->driver_id ?: optional(Driver::where('user_id', Auth::id())->first())->id)
                    ->where('status', 'pending')
                    ->latest()
                    ->first();

                $ride->dispatch_attempt_id = $attempt?->id;

                return $ride;
            })
            ->filter(function ($ride) use ($driverLat, $driverLng, $maxPickupMiles) {
                if ($ride === null) {
                    return false;
                }

                if ($driverLat === null || $driverLng === null) {
                    return false;
                }

                return $ride->pickup_distance_miles !== null
                    && $ride->pickup_distance_miles <= $maxPickupMiles;
            })
            ->values();

        // Merge pending Delivery offers from delivery_orders.
        $deliveryAttemptIds = DispatchAttempt::where('order_type', 'delivery')
            ->where('driver_id', $driver->id)
            ->where('status', 'pending')
            ->pluck('order_id')
            ->toArray();

        $deliveryRequests = \App\Models\DeliveryOrder::whereIn('id', $deliveryAttemptIds)
            ->whereIn('status', ['preparing', 'assigned'])
            ->latest()
            ->get()
            ->map(function ($order) use ($driverLat, $driverLng, $driver) {
                if (
                    $order->pickup_lat === null ||
                    $order->pickup_lng === null ||
                    $order->delivery_lat === null ||
                    $order->delivery_lng === null
                ) {
                    return null;
                }

                $pickupDistanceMiles = null;

                if ($driverLat !== null && $driverLng !== null) {
                    $pickupDistanceMiles = $this->calculateDistance(
                        $driverLat,
                        $driverLng,
                        $order->pickup_lat,
                        $order->pickup_lng
                    );
                }

                $tripDistanceMiles = $this->calculateDistance(
                    $order->pickup_lat,
                    $order->pickup_lng,
                    $order->delivery_lat,
                    $order->delivery_lng
                );

                $attempt = DispatchAttempt::where('order_type', 'delivery')
                    ->where('order_id', $order->id)
                    ->where('driver_id', $driver->id)
                    ->where('status', 'pending')
                    ->latest()
                    ->first();

                return [
                    'id' => $order->id,
                    'order_type' => 'delivery',
                    'service_type' => 'delivery',
                    'dispatch_attempt_id' => $attempt?->id,
                    'status' => $order->status,

                    'pickup_address' => $order->pickup_address,
                    'pickup_lat' => $order->pickup_lat,
                    'pickup_lng' => $order->pickup_lng,

                    'dropoff_address' => $order->delivery_address,
                    'dropoff_lat' => $order->delivery_lat,
                    'dropoff_lng' => $order->delivery_lng,

                    'distance_miles' => round($tripDistanceMiles, 1),
                    'pickup_distance_miles' => $pickupDistanceMiles === null
                        ? null
                        : round($pickupDistanceMiles, 1),

                    'duration_minutes' => max(3, round($tripDistanceMiles * 2)),
                    'estimated_fare' => round((float) $order->delivery_fee, 2),

                    'rider_name' => $order->customer?->name ?? 'Customer',
                    'customer_name' => $order->customer?->name ?? 'Customer',
                    'vendor_name' => $order->vendor?->name,
                    'delivery_instructions' => $order->delivery_instructions,
                ];
            })
            ->filter(function ($order) use ($driverLat, $driverLng, $maxPickupMiles) {
                if ($order === null) {
                    return false;
                }

                if ($driverLat === null || $driverLng === null) {
                    return false;
                }

                return $order['pickup_distance_miles'] !== null
                    && $order['pickup_distance_miles'] <= $maxPickupMiles;
            })
            ->values();

        $requests = $requests->concat($deliveryRequests)->values();

        return response()->json([
            'status' => true,
            'data' => $requests,
        ]);
    }

    private function driverCanServeProduct(array $eligibleProducts, string $requiredProduct, ?Driver $driver = null): bool
    {
        $eligibleProducts = array_values(array_unique(array_map('strval', $eligibleProducts)));

        if (in_array($requiredProduct, ['Courier', 'Delivery'], true)) {
            if (! in_array($requiredProduct, $eligibleProducts, true)) {
                return false;
            }

            if ($requiredProduct === 'Courier' && $driver && ! (bool) $driver->courier_enabled) {
                return false;
            }

            if ($requiredProduct === 'Delivery' && $driver && ! (bool) $driver->delivery_enabled) {
                return false;
            }

            return true;
        }

        if ($driver && ! (bool) $driver->bid_enabled) {
            return false;
        }

        $levels = [
            'T-Go' => 1,
            'T-XL' => 2,
            'T-Comfort' => 3,
            'Premium' => 4,
        ];

        $requiredLevel = $levels[$requiredProduct] ?? null;

        if ($requiredLevel === null) {
            return in_array($requiredProduct, $eligibleProducts, true);
        }

        $driverLevel = 0;
        foreach ($eligibleProducts as $product) {
            if (isset($levels[$product])) {
                $driverLevel = max($driverLevel, $levels[$product]);
            }
        }

        return $driverLevel >= $requiredLevel;
    }

    private function requiredProductForRide($ride): ?string
    {
        $typeName = optional($ride->vehicleType)->type_name;

        if (! $typeName && ! empty($ride->vehicle_type_id)) {
            $type = \App\Models\Type::find($ride->vehicle_type_id);
            $typeName = $type?->type_name;
        }

        $serviceType = strtolower((string) ($ride->service_type ?? $ride->order_type ?? 'ride'));
        $name = strtolower(trim((string) $typeName));

        if (str_contains($serviceType, 'courier') || str_contains($name, 'courier')) {
            return 'Courier';
        }

        if (str_contains($serviceType, 'delivery') || str_contains($name, 'delivery')) {
            return 'Delivery';
        }

        if (str_contains($name, 'xl')) {
            return 'T-XL';
        }

        if (str_contains($name, 'comfort')) {
            return 'T-Comfort';
        }

        if (str_contains($name, 'elite') || str_contains($name, 'premium')) {
            return 'Premium';
        }

        return 'T-Go';
    }

    /**
     * Respond to Ride Request (Accept/Reject)
     */
    public function respondToRide(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'action' => 'required|in:accept,reject',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $ride = Ride::find($id);

        if (! $ride || ! in_array($ride->status, ['searching', 'assigned'], true)) {
            return response()->json(['status' => false, 'message' => 'Ride is no longer available'], 404);
        }

        $driver = Driver::where('user_id', Auth::id())->first();
        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        if ($ride->status === 'assigned' && (int) $ride->driver_id !== (int) $driver->id) {
            return response()->json([
                'status' => false,
                'message' => 'This ride is assigned to another driver',
            ], 403);
        }

        $attempt = DispatchAttempt::where('order_type', 'ride')
            ->where('order_id', $ride->id)
            ->where('driver_id', $driver->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        if ($request->action === 'accept') {
            $activeRide = Ride::where('driver_id', $driver->id)
                ->whereIn('status', ['accepted', 'arrived', 'in_progress'])
                ->where('id', '!=', $ride->id)
                ->first();

            if ($activeRide) {
                $existingQueuedJob = DriverJobQueue::where('driver_id', $driver->id)
                    ->where('ride_id', $ride->id)
                    ->whereIn('status', ['pending', 'accepted'])
                    ->first();

                if (! $existingQueuedJob) {
                    $nextPosition = (int) DriverJobQueue::where('driver_id', $driver->id)
                        ->whereIn('status', ['pending', 'accepted'])
                        ->max('position');

                    $existingQueuedJob = DriverJobQueue::create([
                        'driver_id' => $driver->id,
                        'ride_id' => $ride->id,
                        'order_type' => 'ride',
                        'status' => 'accepted',
                        'position' => max(1, $nextPosition + 1),
                        'offered_at' => now(),
                        'responded_at' => now(),
                    ]);
                } else {
                    $existingQueuedJob->update([
                        'status' => 'accepted',
                        'responded_at' => now(),
                    ]);
                }

                $ride->update([
                    'driver_id' => $driver->id,
                    'status' => 'assigned',
                ]);

                if ($attempt) {
                    $attempt->update([
                        'status' => 'accepted',
                        'responded_at' => now(),
                    ]);
                }

                ActivityLogger::log(
                    Auth::id(),
                    'Driver',
                    'RIDE_QUEUED_AFTER_ACTIVE_TRIP',
                    'Driver queued ride #'.$ride->id.' after active ride #'.$activeRide->id,
                    $ride->id,
                    'Ride',
                    [
                        'driver_id' => $driver->id,
                        'active_ride_id' => $activeRide->id,
                        'queued_job_id' => $existingQueuedJob->id,
                    ]
                );

                return response()->json([
                    'status' => true,
                    'message' => 'Ride queued after current trip',
                    'queued' => true,
                    'data' => $existingQueuedJob->fresh(['ride.rider', 'ride.vehicleType']),
                ]);
            }

            $ride->update([
                'driver_id' => $driver->id,
                'status' => 'accepted',
            ]);

            if ($attempt) {
                $attempt->update([
                    'status' => 'accepted',
                    'responded_at' => now(),
                ]);
            }

            try {
                app(FirestoreRideSyncService::class)->sync($ride->fresh(), 'accepted');
            } catch (\Throwable $e) {
                \Log::error('Firestore accepted sync failed', ['ride_id' => $ride->id, 'error' => $e->getMessage()]);
            }

            ActivityLogger::log(
                Auth::id(),
                'Driver',
                'RIDE_ACCEPTED',
                'Driver accepted ride #'.$ride->id,
                $ride->id,
                'Ride',
                ['driver_id' => $driver->id, 'ride_status' => $ride->fresh()->status]
            );

            return response()->json([
                'status' => true,
                'message' => 'Ride accepted successfully',
                'queued' => false,
                'data' => \App\Services\MaskedRideTrackingPayload::fromRide($ride->fresh(['rider', 'driver.user', 'vehicleType'])),
            ]);
        }

        if ($attempt) {
            $attempt->update([
                'status' => 'rejected',
                'responded_at' => now(),
            ]);
        }

        ActivityLogger::log(
            Auth::id(),
            'Driver',
            'RIDE_DECLINED',
            'Driver rejected ride #'.$ride->id,
            $ride->id,
            'Ride',
            ['driver_id' => $driver->id]
        );

        return response()->json([
            'status' => true,
            'message' => 'Ride rejected',
        ]);
    }

    /**
     * Update Ride Status (arrived, in_progress, completed)
     */
    public function uploadCourierProof(Request $request, $id)
    {
        $request->validate([
            'type' => 'required|in:pickup,delivery',
            'photo' => 'required|image|max:5120',
        ]);

        $authId = auth()->id();

        $driverId = $authId;
        if (auth()->user()) {
            $driver = \App\Models\Driver::where('user_id', $authId)->first();
            if ($driver) {
                $driverId = $driver->id;
            }
        }

        \Log::info('COURIER PROOF DEBUG', [
            'ride_id' => $id,
            'auth_id' => $authId,
            'driver_id_used' => $driverId,
            'type' => $request->type,
        ]);

        $ride = \App\Models\Ride::where('id', $id)
            ->where('driver_id', $driverId)
            ->where('service_type', 'courier')
            ->first();

        if (! $ride) {
            $existing = \App\Models\Ride::find($id);

            \Log::warning('COURIER PROOF NOT FOUND', [
                'ride_id' => $id,
                'auth_id' => $authId,
                'driver_id_used' => $driverId,
                'existing_driver_id' => $existing ? $existing->driver_id : null,
                'existing_service_type' => $existing ? $existing->service_type : null,
                'existing_status' => $existing ? $existing->status : null,
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Courier job not found',
            ], 404);
        }

        $folder = $request->type === 'pickup'
            ? 'courier_pickup_proofs'
            : 'courier_delivery_proofs';

        $path = $request->file('photo')->store($folder, 'public');

        if ($request->type === 'pickup') {
            $ride->package_photo = $path;
        } else {
            $ride->proof_of_delivery = $path;
        }

        $ride->save();

        return response()->json([
            'status' => true,
            'message' => 'Courier proof uploaded',
            'data' => $ride,
            'photo_url' => asset('storage/'.$path),
        ]);
    }

    public function getDeliveryDetails(Request $request, $id)
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $order = \App\Models\DeliveryOrder::with(['customer', 'vendor', 'items'])
            ->where('id', $id)
            ->where('driver_id', $driver->id)
            ->first();

        if (! $order) {
            return response()->json(['status' => false, 'message' => 'Delivery order not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $order,
        ]);
    }

    public function acceptDeliveryOrder(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'action' => 'required|in:accept,reject',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $order = \App\Models\DeliveryOrder::where('id', $id)
            ->where(function ($q) use ($driver) {
                $q->whereNull('driver_id')
                    ->orWhere('driver_id', $driver->id);
            })
            ->whereIn('status', ['preparing', 'assigned'])
            ->first();

        if (! $order) {
            return response()->json(['status' => false, 'message' => 'Delivery order is no longer available'], 404);
        }

        if ($request->action === 'reject') {
            $attempt = DispatchAttempt::where('order_type', 'delivery')
                ->where('order_id', $order->id)
                ->where('driver_id', $driver->id)
                ->where('status', 'pending')
                ->latest()
                ->first();

            if ($attempt) {
                $attempt->update([
                    'status' => 'rejected',
                    'responded_at' => now(),
                    'cooldown_until' => now()->addSeconds(120),
                ]);
            }

            if ((int) $order->driver_id === (int) $driver->id && $order->status === 'assigned') {
                $order->driver_id = null;
                $order->status = 'preparing';
                $order->assigned_at = null;
                $order->save();
            }

            ActivityLogger::log(
                Auth::id(),
                'Driver',
                'DELIVERY_DECLINED',
                'Driver rejected delivery order #'.$order->id,
                $order->id,
                'DeliveryOrder',
                ['driver_id' => $driver->id]
            );

            return response()->json([
                'status' => true,
                'message' => 'Delivery order rejected',
            ]);
        }

        $order->driver_id = $driver->id;
        $order->status = 'accepted';
        $order->assigned_at = $order->assigned_at ?: now();
        $order->save();
        $attempt = DispatchAttempt::where('order_type', 'delivery')
            ->where('order_id', $order->id)
            ->where('driver_id', $driver->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        if ($attempt) {
            $attempt->update([
                'status' => 'accepted',
                'responded_at' => now(),
            ]);
        }

        ActivityLogger::log(
            Auth::id(),
            'Driver',
            'DELIVERY_ACCEPTED',
            'Driver accepted delivery order #'.$order->id,
            $order->id,
            'DeliveryOrder',
            ['driver_id' => $driver->id, 'status' => $order->status]
        );

        return response()->json([
            'status' => true,
            'message' => 'Delivery order accepted successfully',
            'data' => $order->fresh(['customer', 'vendor', 'items']),
        ]);
    }

    public function updateDeliveryStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:arrived_pickup,picked_up,on_the_way,delivered,cancelled',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $order = \App\Models\DeliveryOrder::where('id', $id)
            ->where('driver_id', $driver->id)
            ->first();

        if (! $order) {
            return response()->json(['status' => false, 'message' => 'Delivery order not found'], 404);
        }

        $status = $request->status;
        $previousStatus = $order->status;

        $allowedTransitions = [
            'accepted' => [
                'arrived_pickup',
                'cancelled',
            ],
            'assigned' => [
                'arrived_pickup',
                'cancelled',
            ],
            'arrived_pickup' => [
                'picked_up',
                'cancelled',
            ],
            'picked_up' => [
                'on_the_way',
                'cancelled',
            ],
            'on_the_way' => [
                'delivered',
                'cancelled',
            ],
        ];

        $allowedNext = $allowedTransitions[$previousStatus] ?? [];

        if (! in_array($status, $allowedNext, true)) {
            return response()->json([
                'status' => false,
                'message' => "Invalid delivery transition: {$previousStatus} -> {$status}",
            ], 422);
        }

        $order->status = $status;

        if ($status === 'picked_up') {
            $order->pickup_confirmed_at = now();
        }

        if ($status === 'delivered') {
            $order->delivered_at = now();
        }

        $order->save();

        // Delivery completion is owned by the Driver flow.
        // Update Vendor statistics exactly once when the order
        // reaches delivered.
        if (
            $status === 'delivered' &&
            $previousStatus !== 'delivered'
        ) {
            $vendor = $order->vendor;

            if ($vendor) {
                $vendor->increment('total_orders');

                $vendor->increment(
                    'total_revenue',
                    (float) $order->total_amount
                );
            }
        }

        ActivityLogger::log(
            Auth::id(),
            'Driver',
            'DELIVERY_STATUS_UPDATED',
            'Driver updated delivery order #'.$order->id.' to '.$order->status,
            $order->id,
            'DeliveryOrder',
            ['driver_id' => $driver->id, 'new_status' => $order->status]
        );

        return response()->json([
            'status' => true,
            'message' => 'Delivery status updated',
            'data' => $order->fresh(['customer', 'vendor', 'items']),
        ]);
    }

    public function uploadDeliveryProof(Request $request, $id)
    {
        $request->validate([
            'type' => 'required|in:pickup,delivery',
            'photo' => 'required|image|max:5120',
        ]);

        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $order = \App\Models\DeliveryOrder::where('id', $id)
            ->where('driver_id', $driver->id)
            ->first();

        if (! $order) {
            return response()->json([
                'status' => false,
                'message' => 'Delivery order not found',
            ], 404);
        }

        $folder = $request->type === 'pickup'
            ? 'delivery_pickup_proofs'
            : 'delivery_dropoff_proofs';

        $path = $request->file('photo')->store($folder, 'public');

        if ($request->type === 'pickup') {
            // Proof upload only. Status transition is handled by /pickup.
            $order->package_photo = $path;
        } else {
            // Proof upload only. Status transition is handled by /complete.
            $order->proof_of_delivery = $path;
        }

        $order->save();

        ActivityLogger::log(
            Auth::id(),
            'Driver',
            $request->type === 'pickup' ? 'DELIVERY_PICKUP_PROOF_UPLOADED' : 'DELIVERY_DELIVERY_PROOF_UPLOADED',
            $request->type === 'pickup'
                ? 'Driver uploaded pickup proof for delivery order #'.$order->id
                : 'Driver uploaded delivery proof for delivery order #'.$order->id,
            $order->id,
            'DeliveryOrder',
            ['driver_id' => $driver->id, 'photo_path' => $path, 'status' => $order->status]
        );

        return response()->json([
            'status' => true,
            'message' => 'Delivery proof uploaded',
            'data' => $order->fresh(['customer', 'vendor', 'items']),
            'photo_url' => asset('storage/'.$path),
        ]);
    }

    /**
     * Driver releases an accepted ride without cancelling the rider's request.
     *
     * The ride remains alive and is immediately returned to Beast Dispatch.
     */
    public function markPickupNoShow(Request $request, $id)
    {
        $driver = Driver::query()->where('user_id', $request->user()->id)->firstOrFail();

        $ride = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $driver, $request) {
            $ride = Ride::query()->whereKey($id)->where('driver_id', $driver->id)
                ->lockForUpdate()->firstOrFail();

            $arrival = $ride->getRawOriginal('pickup_arrived_at');
            $snapshot = $ride->getRawOriginal('pickup_wait_rules');
            abort_unless(
                $ride->status === 'arrived' && ! $ride->started_at && $arrival && $snapshot,
                409, 'This ride is no longer waiting at pickup.'
            );

            $now = now();
            $arrivedAt = \Illuminate\Support\Carbon::parse($arrival);
            $rules = json_decode($snapshot, true, 512, JSON_THROW_ON_ERROR);
            $wait = app(\App\Services\Ride\PickupWaitCalculator::class)
                ->calculate($arrivedAt, $now, null, $rules);
            abort_unless($wait['decision_required'], 409, 'The pickup waiting limit has not been reached.');

            $extensions = \Illuminate\Support\Facades\DB::table('ride_pickup_wait_extensions')
                ->where('ride_id', $ride->id)->where('requested_by_driver_id', $driver->id);
            $extension = (clone $extensions)->first();
            if ($extension && $extension->status === 'accepted') {
                abort_unless($extension->responded_at, 409);
                $initialEnd = $arrivedAt->getTimestamp()
                    + ($rules['free_minutes'] + $rules['max_billable_minutes']) * 60;
                $extensionEnd = max(
                    $initialEnd,
                    \Illuminate\Support\Carbon::parse($extension->responded_at)->getTimestamp()
                ) + (int) $extension->offered_minutes * 60;
                abort_if($now->getTimestamp() < $extensionEnd, 409, 'The accepted extension is still active.');
            }

            abort_if(
                $ride->payment_status === 'paid' ||
                \Illuminate\Support\Facades\DB::table('payment_transactions')
                    ->where('ride_id', $ride->id)->whereNotNull('provider_payment_id')->exists(),
                409, 'Contact support. This ride has a payment that needs to be resolved.'
            );

            DispatchAttempt::query()
                ->where('order_type', 'ride')->where('order_id', $ride->id)
                ->whereIn('status', ['pending', 'accepted'])
                ->update(['status' => 'rejected', 'responded_at' => $now, 'updated_at' => $now]);
            $extensions->where('status', 'pending')
                ->update(['status' => 'superseded', 'updated_at' => $now]);

            $ride->status = 'cancelled';
            $ride->save();

            ActivityLogger::log(
                $request->user()->id, 'Driver', 'RIDE_PICKUP_NO_SHOW',
                'Driver reported a rider no-show for ride #'.$ride->id,
                $ride->id, 'Ride', ['driver_id' => $driver->id, 'reason' => 'rider_no_show']
            );

            return $ride;
        }, 3);

        try {
            app(FirestoreRideSyncService::class)->sync($ride, 'cancelled');
        } catch (\Throwable $error) {
            report($error);
        }

        return response()->json([
            'status' => true,
            'message' => 'Ride closed because the rider did not arrive.',
            'data' => ['ride_id' => $ride->id, 'ride_status' => $ride->status],
        ]);
    }

    public function cancelRideAssignment(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json([
                'status' => false,
                'message' => 'Driver not found',
            ], 404);
        }

        $ride = Ride::where('id', $id)
            ->where('driver_id', $driver->id)
            ->first();

        if (! $ride) {
            return response()->json([
                'status' => false,
                'message' => 'Ride not found or no longer assigned to this driver',
            ], 404);
        }

        $previousStatus = strtolower(trim((string) $ride->status));

        /*
         * Reassignment is safe only before the passenger trip has started.
         * Mid-trip cancellation requires a different emergency workflow.
         */
        if (! in_array(
            $previousStatus,
            ['accepted', 'assigned', 'confirmed', 'arrived'],
            true
        )) {
            return response()->json([
                'status' => false,
                'message' => 'This ride can no longer be released through normal cancellation.',
            ], 422);
        }

        $reason = trim((string) $request->input('reason'));
        $previousDriverId = $driver->id;

        \Illuminate\Support\Facades\DB::transaction(
            function () use (
                $ride,
                $driver,
                $reason,
                $previousStatus
            ) {
                $ride = Ride::query()->whereKey($ride->id)
                    ->where('driver_id', $driver->id)
                    ->lockForUpdate()->firstOrFail();

                abort_unless(
                    strtolower(trim((string) $ride->status)) === $previousStatus &&
                    ! $ride->started_at,
                    409,
                    'The ride changed. Refresh it before releasing the assignment.'
                );

                /*
                 * Close the old driver's dispatch attempt and put him
                 * temporarily on cooldown for this ride.
                 */
                DispatchAttempt::where('order_type', 'ride')
                    ->where('order_id', $ride->id)
                    ->where('driver_id', $driver->id)
                    ->whereIn('status', ['pending', 'accepted'])
                    ->update([
                        'status' => 'rejected',
                        'responded_at' => now(),
                        'cooldown_until' => now()->addMinutes(2),
                        'updated_at' => now(),
                    ]);

                /*
                 * IMPORTANT:
                 * The rider did NOT cancel.
                 *
                 * We release only the current driver and return
                 * the same request to the dispatch pool.
                 */
                \Illuminate\Support\Facades\DB::table('ride_pickup_wait_extensions')
                    ->where('ride_id', $ride->id)
                    ->where('requested_by_driver_id', $driver->id)
                    ->whereIn('status', ['pending', 'accepted'])
                    ->update(['status' => 'superseded', 'updated_at' => now()]);

                $ride->driver_id = null;
                $ride->status = 'searching';
                $ride->pickup_arrived_at = null;
                $ride->save();

                ActivityLogger::log(
                    Auth::id(),
                    'Driver',
                    'RIDE_RELEASED_BY_DRIVER',
                    'Driver released ride #'.
                        $ride->id.
                        ': '.
                        $reason,
                    $ride->id,
                    'Ride',
                    [
                        'driver_id' => $driver->id,
                        'previous_status' => $previousStatus,
                        'new_status' => 'searching',
                        'reason' => $reason,
                    ]
                );
            }
        );

        /*
         * Notify the rider immediately.
         *
         * FCM is an accelerator only; database status remains
         * the source of truth.
         */
        try {
            $rider = \App\Models\User::find($ride->rider_id);

            if ($rider && ! empty($rider->fcm_token)) {
                app(\App\Services\FcmNotificationService::class)
                    ->sendToToken(
                        $rider->fcm_token,
                        'Finding another driver',
                        'Your driver is no longer available. T-Ride is finding another driver now.',
                        [
                            'type' => 'driver_cancelled_assignment',

                            'ride_id' => (string) $ride->id,

                            'status' => 'searching',

                            'reason' => $reason,

                            'previous_driver_id' => (string) $previousDriverId,
                        ]
                    );
            }
        } catch (\Throwable $e) {
            \Log::error(
                'Rider FCM after driver ride release failed',
                [
                    'ride_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]
            );
        }

        /*
         * Re-dispatch this exact ride immediately.
         */
        $dispatchResult = null;

        try {
            $dispatchRequest =
                Request::create(
                    '/api/admin/dispatch/auto-assign',
                    'POST',
                    [
                        'order_type' => 'ride',
                        'order_id' => $ride->id,
                    ]
                );

            $dispatchResponse =
                app(DispatchController::class)
                    ->autoAssign($dispatchRequest);

            $dispatchResult =
                $dispatchResponse->getData(true);

        } catch (\Throwable $e) {
            \Log::error(
                'Immediate redispatch after driver ride release failed',
                [
                    'ride_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]
            );
        }

        return response()->json([
            'status' => true,
            'message' => 'Ride released. T-Ride is finding another driver.',
            'data' => [
                'ride_id' => $ride->id,
                'ride_status' => 'searching',
                'previous_driver_id' => $previousDriverId,
                'reason' => $reason,
                'redispatch_started' => true,
                'dispatch' => $dispatchResult,
            ],
        ]);
    }

    public function updateRideStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:arrived,started,in_progress,completed',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $ride = Ride::where('id', $id)->where('driver_id', $driver->id)->first();

        if (! $ride) {
            return response()->json(['status' => false, 'message' => 'Ride not found'], 404);
        }

        $current = strtolower((string) $ride->status);
        $next = strtolower((string) $request->status);
        if ($next === 'started') {
            $next = 'in_progress';
        }

        $captureLiveCard = $next === 'completed' &&
            config('ride_card_capture.enabled', false) &&
            str_starts_with((string) config('ride_card_capture.stripe_secret'), 'sk_live_') &&
            strcasecmp((string) $ride->payment_method, 'Card') === 0 &&
            \App\Models\PaymentTransaction::query()
                ->where('ride_id', $ride->id)
                ->where('purpose', 'ride_payment')
                ->where('type', 'payment')
                ->whereIn('status', ['authorized', 'completed'])
                ->where('metadata->capture_method', 'manual')
                ->exists();

        $capture = static function (Ride $completedRide): bool {
            try {
                app(\App\Services\Payments\RidePaymentService::class)
                    ->captureCompletedLiveRide($completedRide);
                return true;
            } catch (\Throwable $error) {
                \Illuminate\Support\Facades\Log::warning('Ride card capture requires follow-up', [
                    'ride_id' => $completedRide->id,
                    'exception' => get_class($error),
                ]);
                return false;
            }
        };

        if ($current === 'completed' && $captureLiveCard) {
            return response()->json([
                'status' => true,
                'message' => 'Ride already completed.',
                'data' => \App\Services\MaskedRideTrackingPayload::fromRide($ride->fresh(['rider', 'driver.user', 'vehicleType'])),
                'card_capture_pending' => !$capture($ride),
            ]);
        }

        $allowed = [
            'accepted' => ['arrived'],
            'assigned' => ['arrived'],
            'confirmed' => ['arrived'],
            'arrived' => ['in_progress'],
            'in_progress' => ['completed'],
        ];

        if (! isset($allowed[$current]) || ! in_array($next, $allowed[$current], true)) {
            return response()->json([
                'status' => false,
                'message' => "Invalid ride flow: {$current} cannot go to {$next}",
            ], 422);
        }

        $updateData = ['status' => $next];

        if ($next === 'in_progress') {
            $updateData['started_at'] = now();
        }

        if ($next === 'completed') {
            $updateData['completed_at'] = now();

            /*
             * Completing a Card ride is not evidence of payment.
             * Stripe webhook confirmation is authoritative for Card.
             *
             * Preserve the existing completion behavior for non-Card
             * payment methods until their dedicated payment flows are
             * migrated separately.
             */
            if (strcasecmp((string) $ride->payment_method, 'Card') !== 0) {
                $updateData['payment_status'] = 'paid';
            }

            $driver->increment('trips');
        }

        if ($next === 'arrived') {
            $updated = Ride::query()->whereKey($ride->id)
                ->where('driver_id', $driver->id)
                ->where('status', $ride->getRawOriginal('status'))
                ->update($updateData + [
                    'pickup_arrived_at' => $ride->getRawOriginal('pickup_arrived_at') ?? now(),
                ]);

            if ($updated !== 1) {
                return response()->json([
                    'status' => false,
                    'message' => 'Ride status changed. Refresh the ride and try again.',
                ], 409);
            }

            $ride->refresh();
        } else {
            $ride->update($updateData);
        }

        $eventName = match ($next) {
            'arrived' => 'DRIVER_ARRIVED',
            'in_progress' => 'TRIP_STARTED',
            'completed' => 'TRIP_COMPLETED',
            default => 'RIDE_STATUS_UPDATED',
        };

        ActivityLogger::log(
            Auth::id(),
            'Driver',
            $eventName,
            'Driver updated ride #'.$ride->id.' from '.$current.' to '.$next,
            $ride->id,
            'Ride',
            ['driver_id' => $driver->id, 'previous_status' => $current, 'new_status' => $next]
        );

        if ($next === 'completed') {
            $freshRide = $ride->fresh();

            $this->updateDriverChallengeProgress($driver, $freshRide);

            $driverUser = $driver->user;

            /*
             * Card rides use the new authoritative payment ledger.
             *
             * Completion may happen before or after Stripe success.
             * settleIfEligible() is safe to call in either order and
             * DriverEarningService provides ledger idempotence.
             *
             * Cash/Wallet remain on the historical earning path until
             * those payment flows are migrated separately.
             */
            if (
                strcasecmp(
                    (string) $freshRide->payment_method,
                    'Card'
                ) === 0
            ) {
                app(
                    \App\Services\Payments\RideDriverSettlementService::class
                )->settleIfEligible($freshRide);
            } elseif ($driverUser) {
                $serviceType = $freshRide->service_type ?: 'ride';
                $driverSharePercent = PlatformCommissionSetting::driverSharePercentFor($serviceType);
                $grossFare = (float) ($freshRide->fare ?? 0);
                $driverShare = round($grossFare * ($driverSharePercent / 100), 2);

                $alreadyCredited = WalletTransaction::where('user_id', $driverUser->id)
                    ->where('transaction_type', 'ride_earning')
                    ->where('reference_id', $freshRide->id)
                    ->exists();

                if ($driverShare > 0 && ! $alreadyCredited) {
                    $balanceBefore = (float) $driverUser->wallet_balance;
                    $driverUser->wallet_balance = $balanceBefore + $driverShare;
                    $driverUser->save();

                    WalletTransaction::create([
                        'user_id' => $driverUser->id,
                        'amount' => $driverShare,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $driverUser->wallet_balance,
                        'type' => 'credit',
                        'transaction_type' => 'ride_earning',
                        'status' => 'completed',
                        'description' => 'Driver earning for ride #'.$freshRide->id,
                        'reference_id' => $freshRide->id,
                    ]);

                    \Log::info('T-RIDE WALLET CREDITED', [
                        'ride_id' => $freshRide->id,
                        'driver_user_id' => $driverUser->id,
                        'gross_fare' => $grossFare,
                        'driver_share_percent' => $driverSharePercent,
                        'driver_share' => $driverShare,
                    ]);
                }
            }
        }

        try {
            app(FirestoreRideSyncService::class)->sync($ride, $next);
        } catch (\Throwable $e) {
            \Log::error('Firestore status sync failed', ['ride_id' => $ride->id, 'status' => $next, 'error' => $e->getMessage()]);
        }

        $activatedQueuedRide = null;

        if ($next === 'completed') {
            $nextQueuedJob = DriverJobQueue::where('driver_id', $driver->id)
                ->where('status', 'accepted')
                ->with('ride')
                ->orderBy('position')
                ->oldest()
                ->first();

            if ($nextQueuedJob && $nextQueuedJob->ride) {
                $queuedRide = $nextQueuedJob->ride;

                if (in_array($queuedRide->status, ['searching', 'assigned'], true)) {
                    $queuedRide->update([
                        'driver_id' => $driver->id,
                        'status' => 'accepted',
                    ]);

                    $nextQueuedJob->update([
                        'status' => 'activated',
                        'activated_at' => now(),
                    ]);

                    try {
                        app(FirestoreRideSyncService::class)->sync($queuedRide->fresh(), 'accepted');
                    } catch (\Throwable $e) {
                        \Log::error('Firestore queued ride activation sync failed', [
                            'ride_id' => $queuedRide->id,
                            'queued_job_id' => $nextQueuedJob->id,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    ActivityLogger::log(
                        Auth::id(),
                        'Driver',
                        'QUEUED_RIDE_ACTIVATED',
                        'Queued ride #'.$queuedRide->id.' activated after completed ride #'.$ride->id,
                        $queuedRide->id,
                        'Ride',
                        [
                            'driver_id' => $driver->id,
                            'completed_ride_id' => $ride->id,
                            'queued_job_id' => $nextQueuedJob->id,
                        ]
                    );

                    $activatedQueuedRide = $queuedRide->fresh(['rider', 'driver.user', 'vehicleType']);
                }
            }
        }

        $capturePending = $captureLiveCard && !$capture($ride->fresh());

        return response()->json([
            'status' => true,
            'message' => 'Status updated to '.$next,
            'card_capture_pending' => $capturePending,
            'data' => \App\Services\MaskedRideTrackingPayload::fromRide($ride->fresh(['rider', 'driver.user', 'vehicleType'])),
            'activated_next_ride' => \App\Services\MaskedRideTrackingPayload::fromRide($activatedQueuedRide),
        ]);
    }

    public function getRideHistory(Request $request)
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json([
                'status' => false,
                'message' => 'Driver profile not found',
            ], 404);
        }

        $validated = $request->validate(['page' => 'sometimes|integer|min:1']);
        $rides = Ride::query()
            ->where('driver_id', $driver->id)
            ->where('status', 'completed')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->simplePaginate(20, [
                'id', 'ride_custom_id', 'pickup_address', 'dropoff_address',
                'completed_at', 'payment_status',
            ], 'page', (int) ($validated['page'] ?? 1));

        return response()->json([
            'status' => true,
            'data' => $rides->items(),
            'has_more' => $rides->hasMorePages(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function getActiveRide()
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json([
                'status' => false,
                'message' => 'Driver profile not found',
            ], 404);
        }

        // 1. Regular ride
        $ride = Ride::where('driver_id', $driver->id)
            ->whereIn('status', ['accepted', 'arrived', 'in_progress'])
            ->with(['rider', 'driver.user', 'vehicleType'])
            ->latest()
            ->first();

        if ($ride) {
            $distanceMiles = $this->calculateDistance(
                $ride->pickup_lat,
                $ride->pickup_lng,
                $ride->dropoff_lat,
                $ride->dropoff_lng
            );

            $ride->distance_miles = round($distanceMiles, 1);
            $ride->duration_minutes = max(3, round($distanceMiles * 2));
            $ride->estimated_fare = round(
                (float) $ride->fare *
                (PlatformCommissionSetting::driverSharePercentFor('ride') / 100),
                2
            );

            return response()->json([
                'status' => true,
                'data' => \App\Services\MaskedRideTrackingPayload::fromRide($ride),
            ]);
        }

        // 2. Delivery order
        $delivery = \App\Models\DeliveryOrder::where('driver_id', $driver->id)
            ->whereIn('status', [
                'accepted',
                'assigned',
                'arrived_pickup',
                'picked_up',
                'on_the_way',
            ])
            ->with(['customer', 'vendor', 'items'])
            ->latest()
            ->first();

        if ($delivery) {
            $distanceMiles = $this->calculateDistance(
                $delivery->pickup_lat,
                $delivery->pickup_lng,
                $delivery->delivery_lat,
                $delivery->delivery_lng
            );

            $driverUser = $driver->user ?? \App\Models\User::find($driver->user_id);

            $pickupDistanceMiles = null;

            if (
                $driverUser &&
                $driverUser->lat !== null &&
                $driverUser->lng !== null
            ) {
                $pickupDistanceMiles = $this->calculateDistance(
                    $driverUser->lat,
                    $driverUser->lng,
                    $delivery->pickup_lat,
                    $delivery->pickup_lng
                );
            }

            return response()->json([
                'status' => true,
                'data' => [
                    'id' => $delivery->id,
                    'order_id' => $delivery->order_code,

                    'service_type' => 'delivery',
                    'order_type' => 'delivery',
                    'ride_type' => 'delivery',
                    'type' => 'Delivery',

                    'status' => $delivery->status,

                    'pickup_address' => $delivery->pickup_address,
                    'pickup_lat' => $delivery->pickup_lat,
                    'pickup_lng' => $delivery->pickup_lng,

                    'dropoff_address' => $delivery->delivery_address,
                    'dropoff_lat' => $delivery->delivery_lat,
                    'dropoff_lng' => $delivery->delivery_lng,

                    'distance_miles' => round($distanceMiles, 1),
                    'pickup_distance_miles' => $pickupDistanceMiles === null
                        ? null
                        : round($pickupDistanceMiles, 1),

                    'duration_minutes' => max(3, round($distanceMiles * 2)),
                    'estimated_fare' => round((float) $delivery->delivery_fee, 2),

                    'rider_name' => $delivery->customer?->name ?? 'Customer',
                    'customer_name' => $delivery->customer?->name ?? 'Customer',

                    'vendor_name' => $delivery->vendor?->name,
                    'delivery_instructions' => $delivery->delivery_instructions,
                ],
            ]);
        }

        return response()->json([
            'status' => false,
            'message' => 'No active ride or delivery found',
            'data' => null,
        ]);
    }

    private function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        $earth_radius = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        $distance_km = $earth_radius * $c;

        return $distance_km * 0.621371;
    }

    public function updatePreferences(Request $request)
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json([
                'status' => false,
                'message' => 'Driver profile not found',
            ], 404);
        }

        $driver->update([
            'bid_enabled' => $request->boolean('bid_enabled'),
            'pooling_enabled' => $request->boolean('pooling_enabled'),
            'courier_enabled' => $request->boolean('courier_enabled'),
            'delivery_enabled' => $request->boolean('delivery_enabled'),
            'pet_friendly_enabled' => $request->boolean('pet_friendly_enabled'),
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Preferences updated successfully',
            'data' => $driver,
        ]);
    }

    private function updateDriverChallengeProgress($driver, $ride): void
    {
        if (! $driver || ! $ride) {
            return;
        }

        $now = now();
        $serviceType = $ride->service_type ?: 'ride';

        $challenges = DriverChallenge::where('status', 'active')
            ->where('challenge_type', 'rides')
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->where(function ($q) use ($serviceType) {
                $q->where('service_type', 'all')
                    ->orWhere('service_type', $serviceType);
            })
            ->where(function ($q) use ($driver) {
                $q->whereNull('type_id')
                    ->orWhere('type_id', $driver->type_id);
            })
            ->get();

        foreach ($challenges as $challenge) {
            $participant = DriverChallengeParticipant::where('driver_id', $driver->id)
                ->where('challenge_id', $challenge->id)
                ->whereNull('claimed_at')
                ->first();

            if (! $participant) {
                continue;
            }

            if ($participant->joined_at && $ride->completed_at && $ride->completed_at < $participant->joined_at) {
                continue;
            }

            if ($participant->completed_at) {
                continue;
            }

            $participant->current_progress = ((int) $participant->current_progress) + 1;

            if ((int) $participant->current_progress >= (int) $challenge->target_value) {
                $participant->completed_at = now();
            }

            $participant->save();

            \Log::info('T-RIDE CHALLENGE PROGRESS UPDATED', [
                'driver_id' => $driver->id,
                'ride_id' => $ride->id,
                'challenge_id' => $challenge->id,
                'progress' => $participant->current_progress,
                'target' => $challenge->target_value,
                'completed_at' => $participant->completed_at,
            ]);
        }
    }

    public function rateRider(Request $request, $id)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string',
        ]);

        $driver = Driver::where('user_id', Auth::id())->first();

        if (! $driver) {
            return response()->json(['status' => false, 'message' => 'Driver profile not found'], 404);
        }

        $ride = Ride::where('id', $id)
            ->where('driver_id', $driver->id)
            ->first();

        if (! $ride || $ride->status !== 'completed') {
            return response()->json(['status' => false, 'message' => 'Invalid ride'], 422);
        }

        DriverReview::updateOrCreate(
            ['trip_id' => (string) $ride->id],
            [
                'driver_id' => $ride->driver_id,
                'user_id' => $ride->rider_id,
                'rating_dr' => $request->rating,
                'driver_comment' => $request->comment,
                'is_flagged' => $request->rating <= 2,
                'status' => $request->rating <= 2 ? 'moderated' : 'active',
            ]
        );

        return response()->json([
            'status' => true,
            'message' => 'Rider rating submitted, thank you!',
        ]);
    }
}
