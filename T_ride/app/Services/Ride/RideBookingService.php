<?php

namespace App\Services\Ride;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Api\DispatchController;
use App\Models\DispatchSetting;
use App\Models\Ride;
use App\Models\Type;
use App\Models\User;
use App\Services\FirestoreRideSyncService;
use App\Services\Pricing\PricingEngineService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RideBookingService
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

        $stopLat = isset($data['stop_lat']) && $data['stop_lat'] !== ''
            ? (float) $data['stop_lat']
            : null;

        $stopLng = isset($data['stop_lng']) && $data['stop_lng'] !== ''
            ? (float) $data['stop_lng']
            : null;

        $distanceKm = $this->geo->calculateTripDistanceKm(
            $pickupLat,
            $pickupLng,
            $dropoffLat,
            $dropoffLng,
            $stopLat,
            $stopLng
        );

        $zone = $this->geo->findServiceZoneForPoint(
            $pickupLat,
            $pickupLng
        );

        if (!$zone) {
            return [
                'ok' => false,
                'http' => 404,
                'message' => 'No active service zone found for pickup location',
            ];
        }

        $city = $zone->city;

        $distanceUnit =
            ($city?->distance_unit === 'mile')
                ? 'miles'
                : 'km';

        $distance =
            $distanceUnit === 'miles'
                ? ($distanceKm * 0.621371)
                : $distanceKm;

        $dispatchSettings = DispatchSetting::current();

        $surgeZone = $this->geo->findDispatchSurgeZone(
            $pickupLat,
            $pickupLng
        );

        $surgeMultiplier = 1.00;

        if ($dispatchSettings->surge_enabled) {
            $surgeMultiplier = max(
                (float) $dispatchSettings->surge_multiplier,
                (float) ($zone->surge_multiplier ?: 1),
                (float) ($surgeZone?->surge_multiplier ?: 1)
            );
        }

        $enabledServices = collect($zone->services ?? [])
            ->map(fn ($service) =>
                strtolower(trim((string) $service))
            )
            ->filter()
            ->values()
            ->all();

        $vehicleTypes = Type::query()
            ->where('status', 'active')
            ->where('service_type', 'ride')
            ->when(
                !empty($enabledServices),
                function ($query) use ($enabledServices) {
                    $query->whereIn(
                        \Illuminate\Support\Facades\DB::raw(
                            'LOWER(type_name)'
                        ),
                        $enabledServices
                    );
                }
            )
            ->get();

        $estimates = [];

        foreach ($vehicleTypes as $type) {
            $normalizedType =
                strtolower(trim((string) $type->type_name));

            $multiplier = match ($normalizedType) {
                't-go' => 1.00,
                't-comfort' => 1.20,
                't-xl' => 1.45,
                't-elite' => 1.75,
                't-premium' => 1.75,
                default => 1.00,
            };

            $vehicleCategory = match ($normalizedType) {
                't-go' => 'standard',
                't-comfort' => 'standard',
                't-xl' => 'xl',
                't-elite' => 'premium',
                't-premium' => 'premium',
                default => 'standard',
            };

            try {
                $pricingResult = $this->pricing->estimate(
                    $city,
                    $zone,
                    'ride',
                    $vehicleCategory,
                    $distanceKm * 1000,
                    20 * 60,
                    $surgeMultiplier * $multiplier,
                    0
                );

                $rule = $pricingResult['rule'];
                $fareBreakdown =
                    $pricingResult['breakdown'];

                $fare =
                    (float) $pricingResult['total'];

                $distanceRate =
                    (float) (
                        $fareBreakdown['distance_rate']
                        ?? 0
                    );

                $pricingSource =
                    $pricingResult['pricing_source'];

            } catch (\Throwable $e) {

                \Log::warning(
                    'T-RIDE RIDE BOOKING ESTIMATE FALLBACK',
                    [
                        'error' => $e->getMessage(),
                        'zone_id' => $zone->id ?? null,
                        'city_id' => $city?->id,
                        'vehicle_type' => $type->type_name,
                    ]
                );

                $baseFare =
                    (float) ($zone->base_fare ?? 0);

                $distanceRate =
                    $distanceUnit === 'miles'
                        ? (float) ($zone->per_mile ?? 0)
                        : (float) ($zone->per_km ?? 0);

                $minFare =
                    (float) ($zone->min_fare ?? 0);

                $zoneMultiplier =
                    (float) ($zone->price_multiplier ?: 1);

                $fare =
                    $baseFare +
                    ($distance * $distanceRate);

                $fare *= $multiplier;
                $fare *= $zoneMultiplier;
                $fare *= $surgeMultiplier;

                if (
                    $minFare > 0 &&
                    $fare < $minFare
                ) {
                    $fare = $minFare;
                }

                $rule = null;
                $fareBreakdown = null;
                $pricingSource =
                    'service_zone_fallback';
            }

            $estimates[] = [
                'type_id' => $type->id,
                'name' => $type->type_name,
                'image' => $type->photo
                    ? asset(
                        'storage/' . $type->photo
                    )
                    : null,

                'fare' => round($fare, 2),
                'distance' => round($distance, 2),
                'distance_unit' => $distanceUnit,

                // Keep the existing mobile response shape for now.
                // Real ETA will replace this in a later isolated change.
                'eta' => rand(2, 10) . ' mins',

                'surge_multiplier' =>
                    round($surgeMultiplier, 2),

                'surge_enabled' =>
                    (bool) $dispatchSettings->surge_enabled,

                'surge_zone' =>
                    $surgeZone?->name,

                'service_zone' =>
                    $zone->name,

                'city' =>
                    $city?->name,

                'distance_rate' =>
                    round($distanceRate, 2),

                'pricing_source' =>
                    $pricingSource,

                'pricing_rule_id' =>
                    $rule?->id,

                'pricing_rule_name' =>
                    $rule?->name,

                'vehicle_category' =>
                    $vehicleCategory,

                'fare_breakdown' =>
                    $fareBreakdown,
            ];
        }

        return [
            'ok' => true,
            'http' => 200,
            'data' => $estimates,
        ];
    }

    public function book(
        User $user,
        array $data
    ): array {
        $scheduled = null;
        $holdForCard = ($data['hold_for_card_authorization'] ?? false) === true;

        if (array_key_exists('scheduled_at', $data)) {
            if (!config('scheduled_rides.enabled', false)) {
                return [
                    'ok' => false,
                    'http' => 503,
                    'message' => 'Scheduled Ride is not available yet.',
                ];
            }

            try {
                $scheduled = ScheduledRideTime::parse(
                    (string) $data['scheduled_at'],
                    (string) ($data['scheduled_timezone'] ?? '')
                );
            } catch (\InvalidArgumentException $e) {
                return [
                    'ok' => false,
                    'http' => 422,
                    'message' => $e->getMessage(),
                ];
            }
        }

        $activeRide = Ride::query()
            ->where('rider_id', $user->id)
            ->whereIn(
                'status',
                [
                    'searching',
                    'pending',
                    'assigned',
                    'accepted',
                    'arrived',
                    'started',
                    'in_progress',
                ]
            )
            ->first();

        if ($activeRide) {
            return [
                'ok' => false,
                'http' => 409,
                'message' =>
                    'You already have an active ride.',
            ];
        }

        $pickupLat = (float) $data['pickup_lat'];
        $pickupLng = (float) $data['pickup_lng'];
        $dropoffLat = (float) $data['dropoff_lat'];
        $dropoffLng = (float) $data['dropoff_lng'];

        $stopLat = isset($data['stop_lat']) &&
                   $data['stop_lat'] !== ''
            ? (float) $data['stop_lat']
            : null;

        $stopLng = isset($data['stop_lng']) &&
                   $data['stop_lng'] !== ''
            ? (float) $data['stop_lng']
            : null;

        $pricingZone =
            $this->geo->findServiceZoneForPoint(
                $pickupLat,
                $pickupLng
            );

        if (!$pricingZone) {
            return [
                'ok' => false,
                'http' => 422,
                'message' =>
                    'No active service zone found for pickup location.',
            ];
        }

        $pricingCity =
            $pricingZone->city;

        $distanceKm =
            $this->geo->calculateTripDistanceKm(
                $pickupLat,
                $pickupLng,
                $dropoffLat,
                $dropoffLng,
                $stopLat,
                $stopLng
            );

        $distanceUnit =
            ($pricingCity?->distance_unit === 'mile')
                ? 'miles'
                : 'km';

        $distanceValue =
            $distanceUnit === 'miles'
                ? ($distanceKm * 0.621371)
                : $distanceKm;

        $distanceRate =
            $distanceUnit === 'miles'
                ? (float) ($pricingZone->per_mile ?? 0)
                : (float) ($pricingZone->per_km ?? 0);

        $dispatchSettings =
            DispatchSetting::current();

        $surgeZone =
            $this->geo->findDispatchSurgeZone(
                $pickupLat,
                $pickupLng
            );

        $surgeMultiplier = 1.00;

        if ($dispatchSettings->surge_enabled) {
            $surgeMultiplier = max(
                (float) $dispatchSettings->surge_multiplier,
                (float) (
                    $pricingZone->surge_multiplier
                    ?: 1
                ),
                (float) (
                    $surgeZone?->surge_multiplier
                    ?: 1
                )
            );
        }

        $vehicleCategory = 'standard';

        if (!empty($data['vehicle_type_id'])) {
            $vehicleType =
                Type::find(
                    $data['vehicle_type_id']
                );

            if ($vehicleType) {
                $vehicleCategory = match (
                    strtolower(
                        trim(
                            (string) $vehicleType->type_name
                        )
                    )
                ) {
                    't-go' => 'standard',
                    't-comfort' => 'standard',
                    't-xl' => 'xl',
                    't-elite' => 'premium',
                    't-premium' => 'premium',
                    default => 'standard',
                };
            }
        }

        try {
            $pricingResult =
                $this->pricing->estimate(
                    $pricingCity,
                    $pricingZone,
                    'ride',
                    $vehicleCategory,
                    $distanceKm * 1000,
                    20 * 60,
                    $surgeMultiplier,
                    0
                );

            $fare =
                (float) $pricingResult['total'];

            $pricingSource =
                $pricingResult['pricing_source'];

        } catch (\Throwable $e) {

            \Log::warning(
                'T-RIDE RIDE BOOKING REQUEST FALLBACK',
                [
                    'message' => $e->getMessage(),
                ]
            );

            $fare =
                (float) ($pricingZone->base_fare ?? 0)
                +
                ($distanceValue * $distanceRate);

            $fare *=
                (float) (
                    $pricingZone->price_multiplier
                    ?: 1
                );

            $fare *= $surgeMultiplier;

            $minFare =
                (float) ($pricingZone->min_fare ?? 0);

            if (
                $minFare > 0 &&
                $fare < $minFare
            ) {
                $fare = $minFare;
            }

            $pricingSource =
                'service_zone_fallback';
        }

        $waitRules = \Illuminate\Support\Facades\DB::table('ride_wait_rules')
            ->where('id', 1)->first([
                'free_minutes',
                'max_billable_minutes',
                'rate_cents_per_minute',
            ]);

        $ride = new Ride([
            'ride_custom_id' =>
                'TR-' . strtoupper(Str::random(8)),

            'rider_id' =>
                $user->id,

            'driver_id' =>
                null,

            'vehicle_type_id' =>
                $data['vehicle_type_id'] ?? null,

            'pickup_address' =>
                $data['pickup_address'],

            'pickup_lat' =>
                $pickupLat,

            'pickup_lng' =>
                $pickupLng,

            'stop_address' =>
                $data['stop_address'] ?? null,

            'stop_lat' =>
                $stopLat,

            'stop_lng' =>
                $stopLng,

            'dropoff_address' =>
                $data['dropoff_address'],

            'dropoff_lat' =>
                $dropoffLat,

            'dropoff_lng' =>
                $dropoffLng,

            'pickup_city_id' =>
                $pricingCity?->id,

            'pickup_zone_id' =>
                $pricingZone->id,

            'fare' =>
                round($fare, 2),

            'pricing_source' =>
                $pricingSource,

            'distance_unit' =>
                $distanceUnit,

            'distance_value' =>
                round($distanceValue, 2),

            'distance_rate' =>
                round($distanceRate, 2),

            'surge_multiplier' =>
                round($surgeMultiplier, 2),

            'payment_method' =>
                $data['payment_method'],

            'scheduled_at' =>
                $scheduled['scheduled_at'] ?? null,

            'scheduled_timezone' =>
                $scheduled['scheduled_timezone'] ?? null,

            'scheduled_dispatch_at' =>
                $scheduled['scheduled_dispatch_at'] ?? null,

            'scheduled_released_at' =>
                null,

            'status' =>
                $holdForCard ? 'awaiting_payment' : ($scheduled ? 'scheduled' : 'searching'),

            'started_at' =>
                null,
        ]);

        if ($waitRules) {
            $ride->forceFill([
                'pickup_wait_rules' => json_encode([
                    'free_minutes' => (int) $waitRules->free_minutes,
                    'max_billable_minutes' => (int) $waitRules->max_billable_minutes,
                    'rate_cents_per_minute' => (int) $waitRules->rate_cents_per_minute,
                ], JSON_THROW_ON_ERROR),
            ]);
        }

        if ($holdForCard) {
            $ride->forceFill(['card_tip_cents' => (int) ($data['card_tip_cents'] ?? 0)]);
        }

        $ride->save();

        ActivityLogger::log(
            $user->id,
            'Rider',
            'RIDE_CREATED',
            'Rider requested ride #' . $ride->id,
            $ride->id,
            'Ride',
            [
                'pickup_address' =>
                    $ride->pickup_address,

                'dropoff_address' =>
                    $ride->dropoff_address,

                'fare' =>
                    $ride->fare,

                'payment_method' =>
                    $ride->payment_method,

                'service_type' =>
                    $ride->service_type ?: 'ride',
            ]
        );

        if (!$scheduled && !$holdForCard) {
            try {
                app(
                    FirestoreRideSyncService::class
                )->sync(
                    $ride,
                    'searching'
                );
            } catch (\Throwable $e) {
                \Log::error(
                    'Firestore searching sync failed',
                    [
                        'ride_id' => $ride->id,
                        'error' => $e->getMessage(),
                    ]
                );
            }

            try {
                app(
                    DispatchController::class
                )->autoAssign(
                    new Request([
                        'dry_run' => false,
                    ])
                );
            } catch (\Throwable $e) {
                \Log::error(
                    'Auto dispatch after ride request failed',
                    [
                        'ride_id' => $ride->id,
                        'error' => $e->getMessage(),
                    ]
                );
            }

        }

        return [
            'ok' => true,
            'http' => 201,
            'message' => $scheduled
                ? 'Ride scheduled successfully.'
                : 'Ride requested, searching for driver...',

            'data' =>
                $ride->fresh([
                    'vehicleType',
                    'driver.user',
                ]),
        ];
    }
}
