<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Controller;
use App\Models\DispatchSetting;
use App\Models\DispatchZone;
use App\Models\Driver;
use App\Models\DriverReview;
use App\Models\Ride;
use App\Models\ServiceZone;
use App\Models\Type;
use App\Services\FcmNotificationService;
use App\Services\FirestoreRideSyncService;
use App\Services\Payments\RidePaymentService;
use App\Services\Pricing\PricingEngineService;
use App\Services\Ride\RideBookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class AppRideController extends Controller
{
    public function getEstimates(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pickup_lat' => 'required|numeric',
            'pickup_lng' => 'required|numeric',
            'stop_lat' => 'nullable|numeric',
            'stop_lng' => 'nullable|numeric',
            'dropoff_lat' => 'required|numeric',
            'dropoff_lng' => 'required|numeric',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $result = app(RideBookingService::class)->estimate(
            $request->only([
                'pickup_lat',
                'pickup_lng',
                'stop_lat',
                'stop_lng',
                'dropoff_lat',
                'dropoff_lng',
            ])
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'status' => false,
                'message' => $result['message'] ?? 'Unable to estimate ride.',
            ], $result['http'] ?? 422);
        }

        return response()->json([
            'status' => true,
            'data' => $result['data'] ?? [],
        ]);
    }

    private function findServiceZoneForPoint(float $lat, float $lng): ?ServiceZone
    {
        $zones = ServiceZone::with('city')
            ->where('status', 'active')
            ->whereNotNull('center_lat')
            ->whereNotNull('center_lng')
            ->get();

        $matched = null;

        foreach ($zones as $zone) {
            $radius = (float) ($zone->radius_meters ?: $zone->dispatch_radius_meters ?: 0);
            if ($radius <= 0) {
                continue;
            }

            $meters = $this->calculateDistance(
                $lat,
                $lng,
                (float) $zone->center_lat,
                (float) $zone->center_lng
            ) * 1000;

            if ($meters <= $radius) {
                if (! $matched || $meters < $matched['meters']) {
                    $matched = ['zone' => $zone, 'meters' => $meters];
                }
            }
        }

        return $matched['zone'] ?? null;
    }

    public function getNearbyDrivers(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pickup_lat' => 'required|numeric',
            'pickup_lng' => 'required|numeric',
            'vehicle_type_id' => 'nullable|exists:types,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $driversQuery = Driver::where('status', 'active');

        if ($request->filled('vehicle_type_id')) {
            $requestedType = Type::find($request->vehicle_type_id);
            $requiredProduct = $this->normalizeRequestedProduct($requestedType?->type_name);

            if ($requiredProduct) {
                $driversQuery->where(function ($q) use ($requiredProduct) {
                    $q->whereJsonContains('eligible_products', $requiredProduct)
                        ->orWhere('type_id', request('vehicle_type_id')); // legacy fallback
                });
            }
        }

        $drivers = $driversQuery->whereHas('user', function ($query) {
            $query->whereNotNull('lat')->whereNotNull('lng');
        })
            ->with(['user', 'type'])
            ->get();

        $availableDrivers = [];
        foreach ($drivers as $driver) {
            $dist = $this->calculateDistance(
                $request->pickup_lat,
                $request->pickup_lng,
                $driver->user->lat,
                $driver->user->lng
            );

            $distanceMiles = $dist * 0.621371;

            if ($distanceMiles <= 8) {
                $longPickup = $distanceMiles > 5;
                $pickupFee = 0;

                if ($distanceMiles > 5) {
                    $pickupFee += ($distanceMiles - 5) * 1.25;
                }

                $availableDrivers[] = [
                    'id' => $driver->id,
                    'name' => $driver->name,
                    'lat' => (float) $driver->user->lat,
                    'lng' => (float) $driver->user->lng,
                    'rating' => $driver->rating ?? 5.0,
                    'vehicle' => trim(($driver->vehicle_color ? $driver->vehicle_color.' ' : '').($driver->vehicle_make ? $driver->vehicle_make.' ' : '').($driver->vehicle_model ?? '')),
                    'vehicle_make' => $driver->vehicle_make,
                    'vehicle_model' => $driver->vehicle_model,
                    'vehicle_year' => $driver->vehicle_year,
                    'vehicle_color' => $driver->vehicle_color,
                    'vehicle_plate_number' => $driver->vehicle_plate_number,
                    'photo' => $driver->image_url,
                    'eta' => round(($dist / 30) * 60).' mins',
                    'distance' => round($distanceMiles, 1).' miles',
                    'pickup_distance_miles' => round($distanceMiles, 2),
                    'long_pickup' => $longPickup,
                    'pickup_fee' => round($pickupFee, 2),
                ];
            }
        }

        usort($availableDrivers, function ($a, $b) {
            return floatval($a['pickup_distance_miles']) <=> floatval($b['pickup_distance_miles']);
        });

        return response()->json([
            'status' => true,
            'data' => $availableDrivers,
        ]);
    }

    public function requestRide(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pickup_address' => 'required|string',
            'pickup_lat' => 'required|numeric',
            'pickup_lng' => 'required|numeric',
            'stop_address' => 'nullable|string',
            'stop_lat' => 'nullable|numeric',
            'stop_lng' => 'nullable|numeric',
            'dropoff_address' => 'required|string',
            'dropoff_lat' => 'required|numeric',
            'dropoff_lng' => 'required|numeric',
            'vehicle_type_id' => 'nullable|exists:types,id',
            'payment_method' => 'required|in:Cash,Wallet,Card',
            'card_authorization_test' => 'sometimes|boolean',
            'card_tip_cents' => 'sometimes|integer|min:0|max:99999999',
            'driver_id' => 'nullable|exists:drivers,id',
            'scheduled_at' => 'sometimes|required|date',
            'scheduled_timezone' => 'required_with:scheduled_at|timezone',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $user = $request->user();

        if (! $user) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        if ($request->filled('scheduled_at')) {
            if (!config('scheduled_rides.enabled', false)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Scheduled Ride is not available yet.',
                ], 503);
            }

            try {
                $schedule = \App\Services\Ride\ScheduledRideTime::parse(
                    (string) $request->input('scheduled_at'),
                    (string) $request->input('scheduled_timezone')
                );
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'status' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }
        }

        $cardTest = $request->boolean('card_authorization_test');
        $cardLive = config('ride_card_capture.enabled', false)
            && (int) $user->id === (int) config('ride_card_capture.pilot_rider_id')
            && str_starts_with((string) config('ride_card_capture.stripe_secret'), 'sk_live_')
            && $request->input('payment_method') === 'Card';

        if ($cardLive && ($cardTest || $request->filled('scheduled_at'))) {
            return response()->json([
                'status' => false,
                'message' => 'Live card authorization requires an immediate ride.',
            ], 422);
        }

        if ($cardTest && (
            config('ride_card_capture.enabled', false) ||
            $request->input('payment_method') !== 'Card' ||
            $request->filled('scheduled_at') ||
            ! str_starts_with((string) config('services.stripe.secret'), 'sk_test_')
        )) {
            return response()->json([
                'status' => false,
                'message' => 'Card authorization testing requires an immediate ride and Stripe test mode.',
            ], 422);
        }

        $bookingData = $request->only([
                'pickup_address',
                'pickup_lat',
                'pickup_lng',
                'stop_address',
                'stop_lat',
                'stop_lng',
                'dropoff_address',
                'dropoff_lat',
                'dropoff_lng',
                'vehicle_type_id',
                'payment_method',
                'driver_id',
                'scheduled_at',
                'scheduled_timezone',
        ]);

        if ($cardTest || $cardLive) {
            $tipCents = (int) $request->input('card_tip_cents', 0);
            $result = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $bookingData, $tipCents, $cardLive) {
                $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();

                $pending = Ride::query()
                    ->where('rider_id', $user->id)
                    ->where('status', 'awaiting_payment')
                    ->where('payment_method', 'Card')
                    ->latest('id')->first();

                if ($pending && $cardLive) {
                    return ['ok' => false, 'http' => 409, 'message' => 'An existing card reservation must be resolved before starting another.'];
                }

                if ($pending) {
                    if ((int) $pending->getRawOriginal('card_tip_cents') !== $tipCents) {
                        return [
                            'ok' => false,
                            'http' => 409,
                            'message' => 'The pending card reservation has a different tip.',
                            'code' => 'pending_card_tip_mismatch',
                            'pending_ride' => [
                                'id' => $pending->id,
                                'status' => $pending->status,
                                'card_tip_cents' => (int) $pending->getRawOriginal('card_tip_cents'),
                            ],
                        ];
                    }

                    return [
                        'ok' => true,
                        'http' => 200,
                        'message' => 'Resume the existing card authorization.',
                        'data' => $pending,
                    ];
                }

                return app(RideBookingService::class)->book(
                    $user, $bookingData + [
                        'hold_for_card_authorization' => true,
                        'card_tip_cents' => $tipCents,
                    ]
                );
            }, 3);
        } else {
            $result = app(RideBookingService::class)->book($user, $bookingData);
        }

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'status' => false,
                'message' => $result['message'] ?? 'Unable to request ride.',
                ...array_intersect_key($result, array_flip(['code', 'pending_ride'])),
            ], $result['http'] ?? 422);
        }

        return response()->json([
            'status' => true,
            'message' => $result['message'],
            'data' => $result['data'],
        ], $result['http'] ?? 200);
    }

    /**
     * Rider edits an active trip.
     *
     * Pickup remains immutable.
     * Rider may:
     * - add/edit/remove one stop;
     * - change the destination.
     *
     * Fare is recalculated using the same pricing architecture
     * used when the ride was originally requested.
     */
    public function updateTrip(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'stop_address' => 'nullable|string|max:500',
            'stop_lat' => 'nullable|numeric|between:-90,90',
            'stop_lng' => 'nullable|numeric|between:-180,180',

            'dropoff_address' => 'required|string|max:500',
            'dropoff_lat' => 'required|numeric|between:-90,90',
            'dropoff_lng' => 'required|numeric|between:-180,180',

            'remove_stop' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $removeStop = $request->boolean('remove_stop');

        if (! $removeStop) {
            $stopParts = [
                $request->input('stop_address'),
                $request->input('stop_lat'),
                $request->input('stop_lng'),
            ];

            $providedStopParts = collect($stopParts)
                ->filter(fn ($value) => $value !== null &&
                    $value !== ''
                )
                ->count();

            if (
                $providedStopParts > 0 &&
                $providedStopParts < 3
            ) {
                return response()->json([
                    'status' => false,
                    'message' => 'Stop address, latitude and longitude must be provided together.',
                ], 422);
            }
        }

        $result = \Illuminate\Support\Facades\DB::transaction(
            function () use ($request, $id, $removeStop) {

                $ride = Ride::where('id', $id)
                    ->where('rider_id', Auth::id())
                    ->lockForUpdate()
                    ->first();

                if (! $ride) {
                    return [
                        'ok' => false,
                        'http' => 404,
                        'message' => 'Ride not found.',
                    ];
                }

                $currentStatus =
                    strtolower(trim((string) $ride->status));

                $editableStatuses = [
                    'searching',
                    'pending',
                    'assigned',
                    'accepted',
                    'arrived',
                    'started',
                    'in_progress',
                ];

                if (
                    ! in_array(
                        $currentStatus,
                        $editableStatuses,
                        true
                    )
                ) {
                    return [
                        'ok' => false,
                        'http' => 422,
                        'message' => 'This trip can no longer be edited.',
                    ];
                }

                /*
                 * Pickup never changes during Edit Trip.
                 */
                $pickupLat = (float) $ride->pickup_lat;
                $pickupLng = (float) $ride->pickup_lng;

                $dropoffAddress =
                    trim((string) $request->dropoff_address);

                $dropoffLat =
                    (float) $request->dropoff_lat;

                $dropoffLng =
                    (float) $request->dropoff_lng;

                $stopAddress = null;
                $stopLat = null;
                $stopLng = null;

                if (
                    ! $removeStop &&
                    $request->filled('stop_lat') &&
                    $request->filled('stop_lng')
                ) {
                    $stopAddress =
                        trim((string) $request->stop_address);

                    $stopLat =
                        (float) $request->stop_lat;

                    $stopLng =
                        (float) $request->stop_lng;
                }

                /*
                 * Use the original pickup pricing zone.
                 */
                $pricingZone = $ride->pickup_zone_id
                    ? ServiceZone::with('city')
                        ->find($ride->pickup_zone_id)
                    : null;

                if (! $pricingZone) {
                    $pricingZone =
                        $this->findServiceZoneForPoint(
                            $pickupLat,
                            $pickupLng
                        );
                }

                if (! $pricingZone) {
                    return [
                        'ok' => false,
                        'http' => 422,
                        'message' => 'No active service zone found for this trip.',
                    ];
                }

                $pricingCity = $pricingZone->city;

                /*
                 * pickup -> stop -> destination
                 * OR
                 * pickup -> destination
                 */
                if (
                    $stopLat !== null &&
                    $stopLng !== null
                ) {
                    $distanceKm =
                        $this->calculateDistance(
                            $pickupLat,
                            $pickupLng,
                            $stopLat,
                            $stopLng
                        )
                        +
                        $this->calculateDistance(
                            $stopLat,
                            $stopLng,
                            $dropoffLat,
                            $dropoffLng
                        );
                } else {
                    $distanceKm =
                        $this->calculateDistance(
                            $pickupLat,
                            $pickupLng,
                            $dropoffLat,
                            $dropoffLng
                        );
                }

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
                        ? (float) (
                            $pricingZone->per_mile ?? 0
                        )
                        : (float) (
                            $pricingZone->per_km ?? 0
                        );

                $dispatchSettings =
                    DispatchSetting::current();

                $surgeZone =
                    $this->findDispatchSurgeZone(
                        $pickupLat,
                        $pickupLng
                    );

                $surgeMultiplier =
                    (float) (
                        $ride->surge_multiplier ?: 1
                    );

                /*
                 * Keep the originally accepted surge unless
                 * this is still an unassigned/searching ride.
                 */
                if (
                    in_array(
                        $currentStatus,
                        ['searching', 'pending'],
                        true
                    ) &&
                    $dispatchSettings->surge_enabled
                ) {
                    $surgeMultiplier = max(
                        (float) $dispatchSettings->surge_multiplier,
                        (float) (
                            $pricingZone->surge_multiplier ?: 1
                        ),
                        (float) (
                            $surgeZone?->surge_multiplier ?: 1
                        )
                    );
                }

                $vehicleCategory = 'standard';

                if ($ride->vehicle_type_id) {
                    $vehicleType =
                        Type::find($ride->vehicle_type_id);

                    if ($vehicleType) {
                        $vehicleCategory = match (
                            strtolower(
                                trim(
                                    $vehicleType->type_name
                                )
                            )
                        ) {
                            't-go' => 'standard',
                            't-comfort' => 'standard',
                            't-xl' => 'xl',
                            't-elite' => 'premium',
                            default => 'standard',
                        };
                    }
                }

                try {
                    $pricingResult = app(
                        PricingEngineService::class
                    )->estimate(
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
                        $pricingResult['total'];

                    $pricingSource =
                        $pricingResult['pricing_source'];

                } catch (\Throwable $e) {

                    \Log::warning(
                        'Pricing Engine fallback on updateTrip',
                        [
                            'ride_id' => $ride->id,
                            'message' => $e->getMessage(),
                        ]
                    );

                    $fare =
                        ((float) (
                            $pricingZone->base_fare ?? 0
                        ))
                        +
                        ($distanceValue * $distanceRate);

                    $fare =
                        $fare *
                        (float) (
                            $pricingZone->price_multiplier ?: 1
                        );

                    $fare =
                        $fare * $surgeMultiplier;

                    $minFare =
                        (float) (
                            $pricingZone->min_fare ?? 0
                        );

                    if (
                        $minFare > 0 &&
                        $fare < $minFare
                    ) {
                        $fare = $minFare;
                    }

                    $pricingSource =
                        'service_zone_fallback';
                }

                $previous = [
                    'stop_address' => $ride->stop_address,

                    'stop_lat' => $ride->stop_lat,

                    'stop_lng' => $ride->stop_lng,

                    'dropoff_address' => $ride->dropoff_address,

                    'dropoff_lat' => $ride->dropoff_lat,

                    'dropoff_lng' => $ride->dropoff_lng,

                    'fare' => (float) $ride->fare,
                ];

                $ride->update([
                    'stop_address' => $stopAddress,

                    'stop_lat' => $stopLat,

                    'stop_lng' => $stopLng,

                    'dropoff_address' => $dropoffAddress,

                    'dropoff_lat' => $dropoffLat,

                    'dropoff_lng' => $dropoffLng,

                    'fare' => round((float) $fare, 2),

                    'pricing_source' => $pricingSource,

                    'distance_unit' => $distanceUnit,

                    'distance_value' => round($distanceValue, 2),

                    'distance_rate' => round($distanceRate, 2),

                    'surge_multiplier' => round($surgeMultiplier, 2),
                ]);

                $ride = $ride->fresh([
                    'driver.user',
                    'vehicleType',
                ]);

                ActivityLogger::log(
                    Auth::id(),
                    'Rider',
                    'RIDE_UPDATED_BY_RIDER',
                    'Rider updated trip #'.$ride->id,
                    $ride->id,
                    'Ride',
                    [
                        'previous' => $previous,

                        'updated' => [
                            'stop_address' => $ride->stop_address,

                            'stop_lat' => $ride->stop_lat,

                            'stop_lng' => $ride->stop_lng,

                            'dropoff_address' => $ride->dropoff_address,

                            'dropoff_lat' => $ride->dropoff_lat,

                            'dropoff_lng' => $ride->dropoff_lng,

                            'fare' => (float) $ride->fare,
                        ],
                    ]
                );

                return [
                    'ok' => true,
                    'ride' => $ride,
                    'driver_id' => $ride->driver_id,
                    'previous' => $previous,
                ];
            }
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'status' => false,
                'message' => $result['message'],
            ], $result['http'] ?? 422);
        }

        /** @var Ride $ride */
        $ride = $result['ride'];

        /*
         * Firestore sync happens after DB commit.
         */
        try {
            app(
                FirestoreRideSyncService::class
            )->sync(
                $ride,
                strtolower(
                    (string) $ride->status
                )
            );
        } catch (\Throwable $e) {
            \Log::error(
                'Firestore sync after Rider trip update failed',
                [
                    'ride_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]
            );
        }

        /*
         * Notify the assigned Driver immediately.
         */
        if (! empty($result['driver_id'])) {
            try {
                $driver = Driver::with('user')
                    ->find($result['driver_id']);

                $token =
                    $driver?->user?->fcm_token;

                if (! empty($token)) {

                    $previous =
                        $result['previous'] ?? [];

                    $stopChanged =
                        (string) (
                            $previous['stop_address']
                            ?? ''
                        )
                        !==
                        (string) (
                            $ride->stop_address
                            ?? ''
                        );

                    $destinationChanged =
                        (string) (
                            $previous['dropoff_address']
                            ?? ''
                        )
                        !==
                        (string) (
                            $ride->dropoff_address
                            ?? ''
                        );

                    $body = match (true) {
                        $stopChanged &&
                        $destinationChanged => 'The rider changed the stop and destination.',

                        $stopChanged => $ride->stop_lat !== null
                                ? 'The rider added or changed a stop.'
                                : 'The rider removed the stop.',

                        $destinationChanged => 'The rider changed the destination.',

                        default => 'The rider updated the trip.',
                    };

                    app(
                        FcmNotificationService::class
                    )->sendToToken(
                        $token,
                        'Trip updated',
                        $body,
                        [
                            'type' => 'ride_updated',

                            'ride_id' => (string) $ride->id,

                            'ride_custom_id' => (string) (
                                $ride->ride_custom_id
                                ?? ''
                            ),

                            'status' => (string) $ride->status,

                            'stop_address' => (string) (
                                $ride->stop_address
                                ?? ''
                            ),

                            'stop_lat' => (string) (
                                $ride->stop_lat
                                ?? ''
                            ),

                            'stop_lng' => (string) (
                                $ride->stop_lng
                                ?? ''
                            ),

                            'dropoff_address' => (string) (
                                $ride->dropoff_address
                                ?? ''
                            ),

                            'dropoff_lat' => (string) (
                                $ride->dropoff_lat
                                ?? ''
                            ),

                            'dropoff_lng' => (string) (
                                $ride->dropoff_lng
                                ?? ''
                            ),

                            'fare' => (string) $ride->fare,
                        ]
                    );
                }
            } catch (\Throwable $e) {
                \Log::error(
                    'Driver FCM after Rider trip update failed',
                    [
                        'ride_id' => $ride->id,

                        'driver_id' => $result['driver_id'],

                        'error' => $e->getMessage(),
                    ]
                );
            }
        }

        return response()->json([
            'status' => true,
            'message' => 'Trip updated successfully.',
            'data' => [
                'ride' => $ride,
                'fare' => (float) $ride->fare,
                'distance_value' => (float) $ride->distance_value,
                'distance_unit' => $ride->distance_unit,
                'has_stop' => $ride->stop_lat !== null &&
                    $ride->stop_lng !== null,
            ],
        ]);
    }

    public function recentActivity(\Illuminate\Http\Request $request)
    {
        $riderId = Auth::id();
        if ($riderId === null) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate(['limit' => 'sometimes|integer|min:1|max:50']);
        $rides = Ride::query()
            ->where('rider_id', $riderId)
            ->whereIn('status', ['completed', 'cancelled', 'canceled', 'expired'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit((int) ($validated['limit'] ?? 15))
            ->get(['id', 'ride_custom_id', 'status', 'pickup_address', 'dropoff_address', 'created_at'])
            ->map(static fn (Ride $ride) => [
                'type' => 'ride',
                'id' => $ride->id,
                'reference' => $ride->ride_custom_id,
                'status' => $ride->status,
                'pickup' => $ride->pickup_address,
                'dropoff' => $ride->dropoff_address,
                'date' => $ride->created_at?->toIso8601String(),
            ]);

        return response()->json(['status' => true, 'data' => $rides])
            ->header('Cache-Control', 'private, no-store');
    }

    public function getActiveRide()
    {
        $ride = Ride::where('rider_id', Auth::id())
            ->whereIn('status', ['searching', 'assigned', 'accepted', 'arrived', 'in_progress'])
            ->with(['driver.user', 'vehicleType'])
            ->latest()
            ->first();

        if (! $ride) {
            return response()->json(['status' => false, 'message' => 'No active ride found']);
        }

        return response()->json([
            'status' => true,
            'data' => \App\Services\MaskedRideTrackingPayload::fromRide($ride),
        ]);
    }

    /**
     * Preview customer cancellation consequences.
     *
     * This endpoint does NOT cancel the ride and does NOT charge money.
     */
    public function cancellationPreview($id)
    {
        $ride = Ride::where('id', $id)
            ->where('rider_id', Auth::id())
            ->with(['driver.user'])
            ->first();

        if (! $ride) {
            return response()->json([
                'status' => false,
                'message' => 'Ride not found',
            ], 404);
        }

        $preview = app(
            \App\Services\CancellationPolicyService::class
        )->previewRide($ride);

        return response()->json([
            'status' => true,
            'message' => 'Cancellation preview calculated.',
            'data' => array_merge(
                [
                    'ride_id' => $ride->id,
                    'ride_custom_id' => $ride->ride_custom_id,
                    'ride_status' => $ride->status,
                    'driver_id' => $ride->driver_id,
                ],
                $preview
            ),
        ]);
    }

    /**
     * Execute a Rider cancellation using the current server-side policy.
     *
     * RC1 records the financial liability but DOES NOT charge
     * wallet/card yet.
     */
    public function executeCancellation(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $reason = trim((string) $request->input('reason'));

        $result = \Illuminate\Support\Facades\DB::transaction(
            function () use ($id, $reason) {

                /*
                 * Lock protects against double-tap / concurrent cancellation.
                 */
                $ride = Ride::where('id', $id)
                    ->where('rider_id', Auth::id())
                    ->lockForUpdate()
                    ->first();

                if (! $ride) {
                    return [
                        'ok' => false,
                        'http' => 404,
                        'message' => 'Ride not found',
                    ];
                }

                $ride->load(['driver.user']);

                $previousStatus = strtolower(
                    trim((string) $ride->status)
                );

                if (in_array(
                    $previousStatus,
                    ['completed', 'cancelled'],
                    true
                )) {
                    return [
                        'ok' => false,
                        'http' => 422,
                        'message' => 'Ride cannot be cancelled.',
                    ];
                }

                /*
                 * Never trust fee/stage values from the mobile app.
                 * Recalculate from live server state now.
                 */
                $preview = app(
                    \App\Services\CancellationPolicyService::class
                )->previewRide($ride);

                if (! ($preview['can_cancel'] ?? false)) {
                    return [
                        'ok' => false,
                        'http' => 422,
                        'message' => $preview['message']
                            ?? 'Ride cannot be cancelled.',
                        'preview' => $preview,
                    ];
                }

                $driverId = $ride->driver_id;

                /*
                 * Immutable cancellation snapshot.
                 */
                $record =
                    \App\Models\CancellationRecord::create([
                        'service_type' => 'ride',

                        'reference_id' => $ride->id,
                        'reference_code' => $ride->ride_custom_id,

                        'cancelled_by' => 'rider',

                        'customer_id' => $ride->rider_id,
                        'driver_id' => $driverId,

                        'reason' => $reason,

                        'stage_at_cancel' => $preview['stage'] ?? null,

                        'previous_status' => $previousStatus,

                        'fee_amount' => (float) ($preview['fee'] ?? 0),

                        'driver_compensation' => (float) (
                            $preview[
                                'driver_compensation'
                            ] ?? 0
                        ),

                        'platform_amount' => (float) (
                            $preview[
                                'platform_share'
                            ] ?? 0
                        ),

                        'currency' => $preview['currency'] ?? 'USD',

                        'distance_to_pickup_meters' => $preview[
                                'distance_to_pickup_meters'
                            ] ?? null,

                        /*
                         * IMPORTANT:
                         * financial execution is deliberately disabled
                         * in RC1.
                         */
                        'charged' => false,
                        'charged_at' => null,

                        'cancelled_at' => now(),

                        'metadata' => [
                            'ride_age_seconds' => $preview[
                                    'ride_age_seconds'
                                ] ?? null,

                            'policy' => $preview['policy'] ?? null,
                        ],
                    ]);

                /*
                 * The enum supports:
                 * pending, accepted, rejected, timeout.
                 *
                 * Rider cancellation therefore closes any outstanding
                 * offer as rejected.
                 */
                \App\Models\DispatchAttempt::where(
                    'order_type',
                    'ride'
                )
                    ->where('order_id', $ride->id)
                    ->whereIn(
                        'status',
                        ['pending', 'accepted']
                    )
                    ->update([
                        'status' => 'rejected',
                        'responded_at' => now(),
                        'updated_at' => now(),
                    ]);

                /*
                 * Rider cancellation really ends the request.
                 */
                $ride->status = 'cancelled';
                $ride->save();

                ActivityLogger::log(
                    Auth::id(),
                    'Rider',
                    'RIDE_CANCELLED',
                    'Rider cancelled ride #'.
                        $ride->id.
                        ': '.
                        $reason,
                    $ride->id,
                    'Ride',
                    [
                        'previous_status' => $previousStatus,

                        'driver_id' => $driverId,

                        'reason' => $reason,

                        'stage' => $preview['stage'] ?? null,

                        'fee' => (float) (
                            $preview['fee'] ?? 0
                        ),

                        'charged' => false,

                        'cancellation_record_id' => $record->id,
                    ]
                );

                return [
                    'ok' => true,

                    'ride_id' => $ride->id,

                    'ride_custom_id' => $ride->ride_custom_id,

                    'driver_id' => $driverId,

                    'reason' => $reason,

                    'record_id' => $record->id,

                    'preview' => $preview,
                ];
            }
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'status' => false,
                'message' => $result['message'],
                'data' => $result['preview'] ?? null,
            ], $result['http'] ?? 422);
        }

        /*
         * Push AFTER transaction commit.
         *
         * A Firebase failure must never undo a valid DB cancellation.
         */
        if (! empty($result['driver_id'])) {
            try {
                $driver = \App\Models\Driver::with('user')
                    ->find($result['driver_id']);

                $token = $driver?->user?->fcm_token;

                if (! empty($token)) {
                    app(
                        \App\Services\FcmNotificationService::class
                    )->sendToToken(
                        $token,
                        'Ride cancelled',
                        'The rider cancelled this ride.',
                        [
                            'type' => 'ride_cancelled_by_rider',

                            'ride_id' => (string) $result['ride_id'],

                            'ride_custom_id' => (string) (
                                $result['ride_custom_id']
                                ?? ''
                            ),

                            'reason' => (string) $result['reason'],
                        ]
                    );
                }
            } catch (\Throwable $e) {
                \Log::error(
                    'Driver FCM after rider cancellation failed',
                    [
                        'ride_id' => $result['ride_id'],
                        'driver_id' => $result['driver_id'],
                        'error' => $e->getMessage(),
                    ]
                );
            }
        }

        $preview = $result['preview'];

        return response()->json([
            'status' => true,

            'message' => 'Ride cancelled successfully.',

            'data' => [
                'ride_id' => $result['ride_id'],

                'ride_custom_id' => $result['ride_custom_id'],

                'cancellation_record_id' => $result['record_id'],

                'reason' => $result['reason'],

                'stage' => $preview['stage'] ?? null,

                'fee' => (float) ($preview['fee'] ?? 0),

                'currency' => $preview['currency'] ?? 'USD',

                'driver_compensation' => (float) (
                    $preview[
                        'driver_compensation'
                    ] ?? 0
                ),

                'platform_share' => (float) (
                    $preview[
                        'platform_share'
                    ] ?? 0
                ),

                'charged' => false,
            ],
        ]);
    }

    public function cancelRide($id)
    {
        $ride = Ride::where('id', $id)->where('rider_id', Auth::id())->first();

        if (! $ride) {
            return response()->json(['status' => false, 'message' => 'Ride not found'], 404);
        }

        if (in_array($ride->status, ['completed', 'cancelled'])) {
            return response()->json(['status' => false, 'message' => 'Ride cannot be cancelled'], 422);
        }

        $ride->update(['status' => 'cancelled']);

        ActivityLogger::log(
            Auth::id(),
            'Rider',
            'RIDE_CANCELLED',
            'Rider cancelled ride #'.$ride->id,
            $ride->id,
            'Ride',
            ['previous_status' => $ride->getOriginal('status')]
        );

        return response()->json([
            'status' => true,
            'message' => 'Ride cancelled successfully',
        ]);
    }

    public function rateRide(Request $request, $id)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string',
        ]);

        $ride = Ride::where('id', $id)->where('rider_id', Auth::id())->first();

        if (! $ride || $ride->status !== 'completed') {
            return response()->json(['status' => false, 'message' => 'Invalid ride'], 422);
        }

        $ride->update([
            'rating' => $request->rating,
            'comment' => $request->comment,
        ]);

        DriverReview::updateOrCreate(
            ['trip_id' => (string) $ride->id],
            [
                'driver_id' => $ride->driver_id,
                'user_id' => $ride->rider_id,
                'rating_rd' => $request->rating,
                'comment' => $request->comment,
                'is_flagged' => $request->rating <= 2,
                'status' => $request->rating <= 2 ? 'moderated' : 'active',
            ]
        );

        return response()->json([
            'status' => true,
            'message' => 'Rating submitted, thank you!',
        ]);
    }

    private function findDispatchSurgeZone(float $lat, float $lng): ?DispatchZone
    {
        $zones = DispatchZone::where('is_active', true)->get();
        $matched = null;

        foreach ($zones as $zone) {
            $distanceKm = $this->calculateDistance(
                $lat,
                $lng,
                (float) $zone->center_lat,
                (float) $zone->center_lng
            );

            $meters = $distanceKm * 1000;

            if ($meters <= (float) $zone->radius_meters) {
                if (! $matched || (float) $zone->surge_multiplier > (float) $matched->surge_multiplier) {
                    $matched = $zone;
                }
            }
        }

        return $matched;
    }

    private function normalizeRequestedProduct(?string $typeName): ?string
    {
        $name = strtolower(trim((string) $typeName));

        if ($name === '') {
            return null;
        }

        if (str_contains($name, 'courier')) {
            return 'Courier';
        }

        if (str_contains($name, 'delivery')) {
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

    private function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        $earth_radius = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earth_radius * $c;
    }

    /**
     * Prepare the authoritative card payment for a ride and
     * create/reuse its Stripe PaymentIntent.
     */
    public function createRidePaymentIntent(
        Request $request,
        $id,
        RidePaymentService $paymentService
    ) {
        $rider = $request->user();

        if (! $rider) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $ride = Ride::query()
            ->whereKey($id)
            ->where('rider_id', $rider->id)
            ->first();

        if (! $ride) {
            return response()->json([
                'status' => false,
                'message' => 'Ride not found.',
            ], 404);
        }

        try {
            /*
             * Amount is NEVER accepted from the request.
             * RidePaymentService derives it from the locked ride fare.
             */
            $transaction = $paymentService
                ->prepareCardPayment(
                    $ride,
                    $rider
                );

            $stripeResult = $paymentService
                ->createStripeIntent(
                    $transaction,
                    $rider
                );

            $transaction = $stripeResult['transaction'];

            $transaction->refresh();

            return response()->json([
                'status' => true,
                'message' => 'Ride payment intent ready.',
                'data' => [
                    'transaction_id' => $transaction->transaction_id,

                    'payment_intent_id' => $stripeResult['payment_intent_id'],

                    'client_secret' => $stripeResult['client_secret'],

                    'amount' => (float) $transaction->amount,

                    'amount_cents' => (int) round(
                        ((float) $transaction->amount) * 100
                    ),

                    'currency' => strtolower(
                        (string) $transaction->currency
                    ),

                    'publishable_key' => config('ride_card_capture.enabled', false) &&
                        ($transaction->metadata['capture_method'] ?? null) === 'manual'
                            ? config('ride_card_capture.stripe_key')
                            : config('services.stripe.key'),

                    'ride_id' => $transaction->ride_id,

                    'payment_status' => $transaction->status,
                ],
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
