<?php

namespace App\Services\Ride;

use App\Models\DispatchZone;
use App\Models\ServiceZone;

class RideGeoService
{
    public function findServiceZoneForPoint(float $lat, float $lng): ?ServiceZone
    {
        $zones = ServiceZone::with('city')
            ->where('status', 'active')
            ->whereNotNull('center_lat')
            ->whereNotNull('center_lng')
            ->get();

        $matched = null;

        foreach ($zones as $zone) {
            $radius = (float) (
                $zone->radius_meters
                ?: $zone->dispatch_radius_meters
                ?: 0
            );

            if ($radius <= 0) {
                continue;
            }

            $meters = $this->calculateDistanceKm(
                $lat,
                $lng,
                (float) $zone->center_lat,
                (float) $zone->center_lng
            ) * 1000;

            if ($meters <= $radius) {
                if (!$matched || $meters < $matched['meters']) {
                    $matched = [
                        'zone' => $zone,
                        'meters' => $meters,
                    ];
                }
            }
        }

        return $matched['zone'] ?? null;
    }

    public function findDispatchSurgeZone(
        float $lat,
        float $lng
    ): ?DispatchZone {
        $zones = DispatchZone::where('is_active', true)->get();

        $matched = null;

        foreach ($zones as $zone) {
            if (
                $zone->center_lat === null ||
                $zone->center_lng === null
            ) {
                continue;
            }

            $radius = (float) (
                $zone->radius_meters
                ?? $zone->dispatch_radius_meters
                ?? 0
            );

            if ($radius <= 0) {
                continue;
            }

            $meters = $this->calculateDistanceKm(
                $lat,
                $lng,
                (float) $zone->center_lat,
                (float) $zone->center_lng
            ) * 1000;

            if ($meters <= $radius) {
                if (!$matched || $meters < $matched['meters']) {
                    $matched = [
                        'zone' => $zone,
                        'meters' => $meters,
                    ];
                }
            }
        }

        return $matched['zone'] ?? null;
    }

    public function calculateDistanceKm(
        float $lat1,
        float $lon1,
        float $lat2,
        float $lon2
    ): float {
        $earthRadiusKm = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a =
            sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) *
            cos(deg2rad($lat2)) *
            sin($dLon / 2) *
            sin($dLon / 2);

        $c = 2 * atan2(
            sqrt($a),
            sqrt(1 - $a)
        );

        return $earthRadiusKm * $c;
    }

    public function calculateTripDistanceKm(
        float $pickupLat,
        float $pickupLng,
        float $dropoffLat,
        float $dropoffLng,
        ?float $stopLat = null,
        ?float $stopLng = null
    ): float {
        if ($stopLat !== null && $stopLng !== null) {
            return $this->calculateDistanceKm(
                $pickupLat,
                $pickupLng,
                $stopLat,
                $stopLng
            ) + $this->calculateDistanceKm(
                $stopLat,
                $stopLng,
                $dropoffLat,
                $dropoffLng
            );
        }

        return $this->calculateDistanceKm(
            $pickupLat,
            $pickupLng,
            $dropoffLat,
            $dropoffLng
        );
    }
}
