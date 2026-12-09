<?php

namespace App\Services;

use App\Models\Driver;
use App\Models\DocumentQueueItem;
use App\Models\PartnerApplication;

class DriverOnboardingCompletionService
{
    private const REQUIRED_DOCUMENTS = [
        'license_front',
        'license_back',
        'insurance',
        'vehicle_registration',
        'image',
    ];

    public function evaluate(Driver $driver): array
    {
        $approvedDocumentCount = DocumentQueueItem::query()
            ->where('driver_id', $driver->id)
            ->whereIn('document_type', self::REQUIRED_DOCUMENTS)
            ->where('status', 'approved')
            ->distinct('document_type')
            ->count('document_type');

        $documentsApproved =
            $approvedDocumentCount >= count(self::REQUIRED_DOCUMENTS);

        /*
         * Only DB-valid successful background states are accepted here.
         *
         * Do NOT treat provider report status "completed" as automatically clear.
         * A completed report still needs its actual result/disposition evaluated.
         */
        $backgroundApproved = in_array(
            $driver->background_check_status,
            ['approved', 'clear'],
            true
        );

        $faceApproved =
            $driver->face_verification_status === 'approved';

        $allRequirementsApproved =
            $documentsApproved
            && $backgroundApproved
            && $faceApproved;

        if ($allRequirementsApproved) {
            Driver::query()
                ->whereKey($driver->getKey())
                ->where('account_status', 'pending')
                ->update([
                    'account_status' => 'approved',
                    'is_online' => false,
                ]);
        }

        $application = PartnerApplication::query()
            ->where('type', 'driver')
            ->where('status', 'approved')
            ->where('user_id', $driver->user_id)
            ->latest()
            ->first();

        if ($application) {
            $metadata = $application->metadata ?? [];
            $onboarding = $metadata['onboarding'] ?? [];

            $onboarding['documents_required'] = !$documentsApproved;
            $onboarding['documents_completed'] = $documentsApproved;

            if ($documentsApproved) {
                $onboarding['documents_completed_at'] ??=
                    now()->toIso8601String();
            } else {
                unset($onboarding['documents_completed_at']);
            }

            $onboarding['background_check_required'] =
                !$backgroundApproved;
            $onboarding['background_check_completed'] =
                $backgroundApproved;

            if ($backgroundApproved) {
                $onboarding['background_check_completed_at'] ??=
                    now()->toIso8601String();
            } else {
                unset($onboarding['background_check_completed_at']);
            }

            $onboarding['face_verification_required'] =
                !$faceApproved;
            $onboarding['face_verification_completed'] =
                $faceApproved;

            if ($faceApproved) {
                $onboarding['face_verification_completed_at'] ??=
                    now()->toIso8601String();
            } else {
                unset($onboarding['face_verification_completed_at']);
            }

            $metadata['onboarding'] = $onboarding;

            $application->metadata = $metadata;

            if ($allRequirementsApproved) {
                $application->onboarding_completed_at ??= now();
            } else {
                $application->onboarding_completed_at = null;
            }

            $application->save();
        }

        return [
            'documents_approved' => $documentsApproved,
            'background_check_approved' => $backgroundApproved,
            'face_approved' => $faceApproved,
            'all_requirements_approved' => $allRequirementsApproved,
            'account_status' => $driver->fresh()->account_status,
        ];
    }
}
