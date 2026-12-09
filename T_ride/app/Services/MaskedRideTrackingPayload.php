<?php

namespace App\Services;

use App\Models\Ride;

final class MaskedRideTrackingPayload
{
    public static function fromRide(?Ride $ride): ?array
    {
        if (!$ride) {
            return null;
        }

        $data = $ride->toArray();
        if (!in_array(strtolower((string) $ride->service_type), ['', 'ride'], true)) {
            return $data;
        }

        return self::withoutPhones($data);
    }

    private static function withoutPhones(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array($key, [
                'phone', 'phone_number', 'phoneNumber', 'rider_phone', 'riderPhone',
                'driver_phone', 'driverPhone', 'contact_phone', 'contactPhone',
                'customer_phone', 'mobile_number',
            ], true)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = self::withoutPhones($value);
            }
        }

        return $data;
    }
}
