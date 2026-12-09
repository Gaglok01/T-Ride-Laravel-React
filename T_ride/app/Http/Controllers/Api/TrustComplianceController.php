<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Driver;
use App\Services\DriverOnboardingCompletionService;
use App\Models\City;
use App\Models\EnforcementRule;
use App\Models\DocumentQueueItem;

class TrustComplianceController extends Controller
{
    public function getDashboardStats()
    {
        $drivers = Driver::all();

        $compliant = 0;
        $warning = 0;
        $nonCompliant = 0;
        $restricted = 0;
        $expiring7d = 0;

        foreach ($drivers as $driver) {
            $documentStatuses = DocumentQueueItem::where('driver_id', $driver->id)
                ->whereIn('document_type', [
                    'license_front',
                    'license_back',
                    'insurance',
                    'vehicle_registration',
                    'image',
                ])
                ->pluck('status', 'document_type')
                ->toArray();

            $requiredDocumentStatuses = [
                $documentStatuses['license_front'] ?? null,
                $documentStatuses['license_back'] ?? null,
                $documentStatuses['insurance'] ?? null,
                $documentStatuses['vehicle_registration'] ?? null,
                $documentStatuses['image'] ?? null,
            ];

            $documentsApproved = collect($requiredDocumentStatuses)
                ->every(fn ($status) => $status === 'approved');

            $backgroundApproved = in_array(
                $driver->background_check_status,
                ['approved', 'clear'],
                true
            );

            $faceApproved = $driver->face_verification_status === 'approved';

            $hasRejectedRequirement =
                in_array('rejected', $requiredDocumentStatuses, true)
                || in_array($driver->background_check_status, ['failed', 'rejected'], true)
                || ($driver->license_expiration && $driver->license_expiration->isPast())
                || ($driver->insurance_expiration && $driver->insurance_expiration->isPast());

            $needsManualReview =
                $driver->account_status === 'pending_review'
                || in_array('pending_review', $requiredDocumentStatuses, true)
                || in_array('manual_review', $requiredDocumentStatuses, true);

            $fullyCompliant =
                $documentsApproved
                && $backgroundApproved
                && $faceApproved
                && $driver->account_status === 'approved'
                && $driver->status === 'Active';

            $dispatchActive =
                (bool) $driver->admin_override
                || $fullyCompliant;

            if (!$driver->admin_override && $fullyCompliant) {
                $compliant++;
            } elseif (!$driver->admin_override
                && (
                    $hasRejectedRequirement
                    || in_array($driver->account_status, ['rejected', 'suspended'], true)
                    || $driver->status === 'Inactive'
                )) {
                $nonCompliant++;
            } elseif (!$driver->admin_override && $needsManualReview) {
                $warning++;
            }

            if (!$dispatchActive) {
                $restricted++;
            }

            $expirations = collect([
                $driver->license_expiration,
                $driver->insurance_expiration,
            ])->filter();

            if ($expirations->contains(function ($date) {
                $days = now()->startOfDay()
                    ->diffInDays($date->copy()->startOfDay(), false);

                return $days >= 0 && $days <= 7;
            })) {
                $expiring7d++;
            }
        }

        $stats = [
            'compliant' => $compliant,
            'warning' => $warning,
            'non_compliant' => $nonCompliant,
            'restricted' => $restricted,
            'expiring_7d' => $expiring7d,
            'pending_review' => DocumentQueueItem::whereIn('status', [
                'pending',
                'pending_review',
                'manual_review',
            ])->count(),
        ];

        return response()->json(['status' => true, 'data' => $stats]);
    }

    public function getDrivers()
    {
        $drivers = Driver::with('type')->get()->map(function ($driver) {
            $documentStatuses = DocumentQueueItem::where('driver_id', $driver->id)
                ->whereIn('document_type', [
                    'license_front',
                    'license_back',
                    'insurance',
                    'vehicle_registration',
                    'image',
                ])
                ->pluck('status', 'document_type')
                ->toArray();

            $singleDocumentStatus = function (string $type) use ($documentStatuses) {
                $status = $documentStatuses[$type] ?? null;

                return match ($status) {
                    'approved' => 'Approved',
                    'rejected' => 'Rejected',
                    'pending_review', 'manual_review' => 'Pending Review',
                    'pending' => 'Pending',
                    default => 'Missing',
                };
            };

            $licenseFront = $documentStatuses['license_front'] ?? null;
            $licenseBack = $documentStatuses['license_back'] ?? null;

            if ($licenseFront === 'rejected' || $licenseBack === 'rejected') {
                $licenseStatus = 'Rejected';
            } elseif (in_array($licenseFront, ['pending_review', 'manual_review'], true)
                || in_array($licenseBack, ['pending_review', 'manual_review'], true)) {
                $licenseStatus = 'Pending Review';
            } elseif ($licenseFront === 'pending' || $licenseBack === 'pending') {
                $licenseStatus = 'Pending';
            } elseif ($licenseFront === 'approved' && $licenseBack === 'approved') {
                if ($driver->license_expiration && $driver->license_expiration->isPast()) {
                    $licenseStatus = 'Expired';
                } elseif ($driver->license_expiration && now()->diffInDays($driver->license_expiration, false) <= 30) {
                    $licenseStatus = 'Expiring';
                } else {
                    $licenseStatus = $driver->license_expiration ? 'Valid' : 'Approved';
                }
            } else {
                $licenseStatus = 'Missing';
            }

            $insuranceStatus = $singleDocumentStatus('insurance');

            if ($insuranceStatus === 'Approved' && $driver->insurance_expiration) {
                if ($driver->insurance_expiration->isPast()) {
                    $insuranceStatus = 'Expired';
                } elseif (now()->diffInDays($driver->insurance_expiration, false) <= 30) {
                    $insuranceStatus = 'Expiring';
                } else {
                    $insuranceStatus = 'Valid';
                }
            }

            $vehicleStatus = $singleDocumentStatus('vehicle_registration');

            $backgroundStatus = match ($driver->background_check_status) {
                'approved', 'clear' => 'Cleared',
                'failed', 'rejected' => 'Rejected',
                'pending', 'in_progress' => 'Pending',
                'not_checked', 'not_started', null => 'Not Started',
                default => ucwords(str_replace('_', ' ', $driver->background_check_status)),
            };

            $requiredDocumentStatuses = [
                $documentStatuses['license_front'] ?? null,
                $documentStatuses['license_back'] ?? null,
                $documentStatuses['insurance'] ?? null,
                $documentStatuses['vehicle_registration'] ?? null,
                $documentStatuses['image'] ?? null,
            ];

            $documentsApproved = collect($requiredDocumentStatuses)
                ->every(fn ($status) => $status === 'approved');

            $backgroundApproved = in_array(
                $driver->background_check_status,
                ['approved', 'clear'],
                true
            );

            $faceApproved = $driver->face_verification_status === 'approved';

            if ($driver->admin_override) {
                $complianceStatus = 'Admin Override';
            } elseif (in_array($driver->account_status, ['rejected', 'suspended'], true)
                || $driver->status === 'Inactive'
                || in_array('rejected', $requiredDocumentStatuses, true)
                || in_array($driver->background_check_status, ['failed', 'rejected'], true)) {
                $complianceStatus = 'Non-Compliant';
            } elseif ($documentsApproved && $backgroundApproved && $faceApproved
                && $driver->account_status === 'approved'
                && $driver->status === 'Active') {
                $complianceStatus = 'Compliant';
            } elseif ($driver->account_status === 'pending_review'
                || in_array('pending_review', $requiredDocumentStatuses, true)
                || in_array('manual_review', $requiredDocumentStatuses, true)) {
                $complianceStatus = 'Warning';
            } else {
                $complianceStatus = 'Pending';
            }

            $expirationDates = collect([
                $driver->license_expiration,
                $driver->insurance_expiration,
            ])->filter();

            $expiring = '—';

            if ($expirationDates->isNotEmpty()) {
                $nearestExpiration = $expirationDates->sort()->first();
                $daysRemaining = now()->startOfDay()
                    ->diffInDays($nearestExpiration->copy()->startOfDay(), false);

                if ($daysRemaining < 0) {
                    $expiring = 'Overdue';
                } elseif ($daysRemaining <= 30) {
                    $expiring = $daysRemaining . 'd';
                }
            }

            $dispatchActive = (bool) $driver->admin_override
                || (
                    $driver->account_status === 'approved'
                    && $driver->status === 'Active'
                    && $documentsApproved
                    && $backgroundApproved
                    && $faceApproved
                );

            return [
                'db_id' => $driver->id,
                'id' => $driver->driver_id ?: ("DRV-" . str_pad($driver->id, 3, '0', STR_PAD_LEFT)),
                'name' => $driver->name,
                'city' => $driver->city ?? 'Unknown',
                'license' => $licenseStatus,
                'insurance' => $insuranceStatus,
                'background' => $backgroundStatus,
                'vehicle' => $vehicleStatus,
                'face' => $faceApproved ? 'Verified' : ($driver->face_verification_status ?? 'Not Started'),
                'expiring' => $expiring,
                'dispatch' => $dispatchActive ? 'Active' : 'Restricted',
                'status' => $complianceStatus,
                'admin_override' => (bool) $driver->admin_override,
                'account_status' => $driver->account_status,
            ];
        });

        return response()->json(['status' => true, 'data' => $drivers]);
    }

    public function getDocumentQueue()
    {
        $queue = DocumentQueueItem::with('driver')
            ->whereIn('status', [
                'pending',
                'pending_review',
                'manual_review',
            ])
            ->get()
            ->map(function($item) {
                return [
                    'id' => $item->id,
                    'name' => $item->driver->name,
                    'doc' => $item->document_type,
                    'city' => $item->city,
                    'submitted' => $item->created_at->diffForHumans()
                ];
            });

        return response()->json(['status' => true, 'data' => $queue]);
    }

    public function getCityRules()
    {
        $cities = City::all()->map(function($city) {
            return [
                'city' => $city->name,
                'license' => $city->license_renewal ?? 'Annual',
                'insurance' => $city->insurance_req ?? 'Third-Party',
                'background' => $city->background_freq ?? 'Annual',
                'inspection' => $city->vehicle_inspection ?? 'Annual',
                'age' => $city->min_age ?? 21
            ];
        });

        return response()->json(['status' => true, 'data' => $cities]);
    }

    public function getEnforcementRules()
    {
        $rules = EnforcementRule::all();
        
        // Seed if empty
        if ($rules->isEmpty()) {
            $defaultRules = [
                ['label' => 'Block dispatch on expired license', 'rule_key' => 'block_expired_license', 'enabled' => true],
                ['label' => 'Block dispatch on expired insurance', 'rule_key' => 'block_expired_insurance', 'enabled' => true],
                ['label' => 'Block dispatch on pending background check', 'rule_key' => 'block_pending_background', 'enabled' => true],
                ['label' => 'Block dispatch on failed vehicle inspection', 'rule_key' => 'block_failed_inspection', 'enabled' => true],
                ['label' => 'Send expiry warning (14 days before)', 'rule_key' => 'warning_14_days', 'enabled' => true],
                ['label' => 'Send expiry warning (7 days before)', 'rule_key' => 'warning_7_days', 'enabled' => true],
                ['label' => 'Auto-deactivate after 30 days expired', 'rule_key' => 'auto_deactivate_30d', 'enabled' => true],
                ['label' => 'Require re-onboarding after deactivation', 'rule_key' => 'require_reonboarding', 'enabled' => false],
            ];
            foreach ($defaultRules as $rule) {
                EnforcementRule::create($rule);
            }
            $rules = EnforcementRule::all();
        }

        return response()->json(['status' => true, 'data' => $rules]);
    }

    public function toggleEnforcementRule($id)
    {
        $rule = EnforcementRule::findOrFail($id);
        $rule->enabled = !$rule->enabled;
        $rule->save();

        return response()->json(['status' => true, 'data' => $rule]);
    }

    public function processDocument(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:approved,rejected',
            'reason' => 'required_if:status,rejected|nullable|string|max:1000',
        ]);

        $item = DocumentQueueItem::findOrFail($id);
        $status = $request->status;

        $item->status = $status;
        $item->rejection_reason =
            $status === 'rejected'
                ? $request->reason
                : null;
        $item->save();

        $driver = $item->driver;

        $onboardingStatus = null;

        if ($driver) {
            if ($status === 'rejected') {
                $driver->update([
                    'is_online' => false,
                ]);
            }

            $onboardingStatus = app(DriverOnboardingCompletionService::class)
                ->evaluate($driver->fresh());
        }

        return response()->json([
            'status' => true,
            'message' => 'Document ' . ucfirst($status),
            'onboarding_status' => $onboardingStatus,
        ]);
    }

    public function approveDriverForTesting($id)
    {
        $driver = Driver::findOrFail($id);

        $driver->update([
            'account_status' => 'approved',
            'status' => 'Active',
            'background_check_status' => 'not_started',
            'is_online' => false,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Driver approved successfully',
            'data' => $driver->fresh(),
        ]);
    }

    public function toggleAdminOverride($id)
    {
        $driver = Driver::findOrFail($id);

        $driver->admin_override = !$driver->admin_override;

        if ($driver->admin_override) {
            $driver->account_status = 'approved';
            $driver->status = 'Active';
            $driver->is_online = false;
            $driver->save();
        } else {
            $driver->account_status = 'pending';
            $driver->is_online = false;
            $driver->save();

            app(DriverOnboardingCompletionService::class)
                ->evaluate($driver->fresh());
        }

        $driver->refresh();

        return response()->json([
            'status' => true,
            'message' => $driver->admin_override
                ? 'Admin override enabled'
                : 'Admin override disabled',
            'data' => [
                'id' => $driver->id,
                'admin_override' => (bool) $driver->admin_override,
                'account_status' => $driver->account_status,
                'driver_status' => $driver->status,
            ],
        ]);
    }


    public function suspendDriverForTesting($id)
    {
        $driver = Driver::findOrFail($id);

        $driver->update([
            'account_status' => 'suspended',
            'status' => 'Active',
            'is_online' => false,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Driver suspended successfully',
            'data' => $driver->fresh(),
        ]);
    }

}
