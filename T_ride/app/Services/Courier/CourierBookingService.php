<?php

namespace App\Services\Courier;

use App\Helpers\ActivityLogger;
use App\Models\Ride;
use App\Models\Type;
use App\Models\User;
use App\Services\Pricing\PricingEngineService;
use App\Services\Ride\RideGeoService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CourierBookingService
{
    public function __construct(
        protected RideGeoService $geo,
        protected PricingEngineService $pricing
    ) {}

    public function estimate(array $data): array
    {
        $pickupLat = (float) $data['pickup_lat'];
        $pickupLng = (float) $data['pickup_lng'];
        $dropoffLat = (float) $data['dropoff_lat'];
        $dropoffLng = (float) $data['dropoff_lng'];

        $zone = $this->geo->findServiceZoneForPoint(
            $pickupLat,
            $pickupLng
        );

        if (!$zone) {
            return [
                'ok' => false,
                'http' => 404,
                'message' => 'No active service zone found for pickup location.',
            ];
        }

        $city = $zone->city;

        if (!$city) {
            return [
                'ok' => false,
                'http' => 422,
                'message' => 'No city is configured for this service zone.',
            ];
        }

        $distanceKm = $this->geo->calculateDistanceKm(
            $pickupLat,
            $pickupLng,
            $dropoffLat,
            $dropoffLng
        );

        $distanceUnit =
            $city->distance_unit === 'mile'
                ? 'miles'
                : 'km';

        $distanceValue =
            $distanceUnit === 'miles'
                ? $distanceKm * 0.621371
                : $distanceKm;

        $surgeZone = $this->geo->findDispatchSurgeZone(
            $pickupLat,
            $pickupLng
        );

        $dynamicSurge = $surgeZone
            ? max(1.0, (float) $surgeZone->surge_multiplier)
            : 1.0;

        $enabledServices = collect($zone->services ?? [])
            ->map(fn ($service) => strtolower(trim((string) $service)))
            ->filter()
            ->values()
            ->all();

        $types = Type::query()
            ->where('status', 'active')
            ->where('service_type', 'courier')
            ->when(
                !empty($enabledServices),
                function ($query) use ($enabledServices) {
                    $query->whereIn(
                        \Illuminate\Support\Facades\DB::raw('LOWER(type_name)'),
                        $enabledServices
                    );
                }
            )
            ->get();

        if ($types->isEmpty()) {
            return [
                'ok' => false,
                'http' => 404,
                'message' => 'No courier services available.',
            ];
        }

        $estimates = [];

        foreach ($types as $type) {
            $vehicleCategory = $this->vehicleCategory($type);

            try {
                $pricingResult = $this->pricing->estimate(
                    $city,
                    $zone,
                    'courier',
                    $vehicleCategory,
                    $distanceKm * 1000,
                    20 * 60,
                    $dynamicSurge,
                    0
                );

                $breakdown = $pricingResult['breakdown'];

                $estimates[] = [
                    'type_id' => $type->id,
                    'name' => $type->type_name,
                    'description' =>
                        $type->description ?? 'Fast and reliable delivery',
                    'image' =>
                        $type->photo
                            ? asset('storage/' . $type->photo)
                            : null,

                    'fare' => round(
                        (float) $pricingResult['total'],
                        2
                    ),

                    'distance' => round($distanceValue, 2),
                    'distance_unit' => $distanceUnit,

                    'eta' => '10-20 mins',

                    'capacity' =>
                        $type->capacity
                            ? $type->capacity . ' kg'
                            : 'Standard',

                    'max_weight' =>
                        $type->max_weight
                            ? $type->max_weight . ' kg'
                            : null,

                    'service_zone' => $zone->name,
                    'city' => $city->name,

                    'surge_multiplier' => $dynamicSurge,
                    'surge_zone' => $surgeZone?->name,

                    'distance_rate' =>
                        (float) ($breakdown['distance_rate'] ?? 0),

                    'pricing_source' =>
                        $pricingResult['pricing_source'],

                    'pricing_rule_id' =>
                        $pricingResult['rule']->id ?? null,

                    'pricing_rule_name' =>
                        $pricingResult['rule']->name ?? null,

                    'vehicle_category' => $vehicleCategory,

                    'fare_breakdown' => $breakdown,
                ];
            } catch (\Throwable $e) {
                \Log::warning('Courier estimate pricing failed', [
                    'message' => $e->getMessage(),
                    'zone_id' => $zone->id,
                    'city_id' => $city->id,
                    'vehicle_type_id' => $type->id,
                ]);
            }
        }

        if (empty($estimates)) {
            return [
                'ok' => false,
                'http' => 422,
                'message' => 'Unable to calculate courier pricing.',
            ];
        }

        return [
            'ok' => true,
            'http' => 200,
            'data' => $estimates,
        ];
    }

    public function book(User $user, array $data): array
    {
        $estimateResult = $this->estimate([
            'pickup_lat' => $data['sender_pickup_lat'],
            'pickup_lng' => $data['sender_pickup_lng'],
            'dropoff_lat' => $data['receiver_dropoff_lat'],
            'dropoff_lng' => $data['receiver_dropoff_lng'],
            'package_size' => $data['package_size'] ?? null,
        ]);

        if (!($estimateResult['ok'] ?? false)) {
            return $estimateResult;
        }

        $selectedEstimate = collect($estimateResult['data'])
            ->firstWhere(
                'type_id',
                (int) $data['vehicle_type_id']
            );

        if (!$selectedEstimate) {
            return [
                'ok' => false,
                'http' => 422,
                'message' => 'Selected courier service is not available.',
            ];
        }

        $zone = $this->geo->findServiceZoneForPoint(
            (float) $data['sender_pickup_lat'],
            (float) $data['sender_pickup_lng']
        );

        $city = $zone?->city;

        if (!$zone || !$city) {
            return [
                'ok' => false,
                'http' => 422,
                'message' => 'Courier service is unavailable at this pickup location.',
            ];
        }

        $ride = Ride::create([
            'ride_custom_id' =>
                'DEL-' . strtoupper(Str::random(8)),

            'rider_id' => $user->id,
            'service_type' => 'courier',
            'status' => 'searching',

            'pickup_address' => $data['sender_pickup_address'],
            'pickup_lat' => $data['sender_pickup_lat'],
            'pickup_lng' => $data['sender_pickup_lng'],

            'dropoff_address' =>
                $data['receiver_dropoff_address'],
            'dropoff_lat' =>
                $data['receiver_dropoff_lat'],
            'dropoff_lng' =>
                $data['receiver_dropoff_lng'],

            'pickup_city_id' => $city->id,
            'pickup_zone_id' => $zone->id,

            'receiver_name' => $data['receiver_name'],
            'receiver_phone' => $data['receiver_phone'],

            'package_size' => $data['package_size'],
            'package_weight' =>
                $data['package_weight'] ?? null,
            'package_photo' =>
                $data['package_photo'] ?? null,

            'pickup_instructions' =>
                $data['pickup_instructions'] ?? null,
            'dropoff_instructions' =>
                $data['dropoff_instructions'] ?? null,

            'vehicle_type_id' => $data['vehicle_type_id'],

            // Never trust a fare sent by the browser/mobile client.
            'fare' => $selectedEstimate['fare'],

            'pricing_source' =>
                $selectedEstimate['pricing_source'],

            'distance_unit' =>
                $selectedEstimate['distance_unit'],

            'distance_value' =>
                $selectedEstimate['distance'],

            'distance_rate' =>
                $selectedEstimate['distance_rate'],

            'surge_multiplier' =>
                $selectedEstimate['surge_multiplier'],

            'payment_method' => $data['payment_method'],
            'payment_status' => 'pending',
        ]);

        ActivityLogger::log(
            $user->id,
            'Rider',
            'COURIER_CREATED',
            'Rider requested courier delivery #' . $ride->id,
            $ride->id,
            'Ride',
            [
                'pickup_address' => $ride->pickup_address,
                'dropoff_address' => $ride->dropoff_address,
                'receiver_name' => $ride->receiver_name,
                'receiver_phone' => $ride->receiver_phone,
                'package_size' => $ride->package_size,
                'package_weight' => $ride->package_weight,
                'fare' => $ride->fare,
                'payment_method' => $ride->payment_method,
                'service_type' => 'courier',
            ]
        );

        try {
            app(\App\Services\FirestoreRideSyncService::class)
                ->sync($ride, 'searching');
        } catch (\Throwable $e) {
            \Log::error(
                'Firestore courier searching sync failed',
                [
                    'ride_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]
            );
        }

        try {
            app(
                \App\Http\Controllers\Api\DispatchController::class
            )->autoAssign(
                new Request(['dry_run' => false])
            );
        } catch (\Throwable $e) {
            \Log::error(
                'Auto dispatch after courier request failed',
                [
                    'ride_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]
            );
        }

        return [
            'ok' => true,
            'http' => 201,
            'message' => 'Courier request created successfully',
            'data' => $ride->fresh(),
        ];
    }

    private function vehicleCategory(?Type $type): string
    {
        if (!$type) {
            return 'standard';
        }

        return match (strtolower(trim($type->type_name))) {
            'courier' => 'standard',
            'bike courier' => 'bike',
            'car courier' => 'car',
            'van courier' => 'van',
            'cargo courier' => 'cargo',
            default => 'standard',
        };
    }
}
