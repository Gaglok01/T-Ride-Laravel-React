<?php

namespace App\Helpers;

use App\Models\ActivityLog;

class ActivityLogger
{
    public static function log(
        $userId = null,
        $userType = null,
        $event = null,
        $description = null,
        $referenceId = null,
        $referenceType = null,
        $metadata = []
    ) {
        if (!$event) return null;

        return ActivityLog::create([
            'user_id' => $userId,
            'user_type' => $userType,
            'event' => $event,
            'description' => $description,
            'reference_id' => $referenceId,
            'reference_type' => $referenceType,
            'ip_address' => request()?->ip(),
            'platform' => request()?->header('X-Platform'),
            'app_version' => request()?->header('X-App-Version'),
            'device_name' => request()?->header('X-Device-Name'),
            'metadata' => $metadata,
        ]);
    }
}
