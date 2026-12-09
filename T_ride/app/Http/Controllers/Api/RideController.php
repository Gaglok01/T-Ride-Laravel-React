<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use Illuminate\Http\Request;

class RideController extends Controller
{
    public function getStats(Request $request)
    {
        $query = Ride::query();

        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('created_at', [$request->start_date, $request->end_date]);
        }

        $totalRides = (clone $query)->count();
        $completedRides = (clone $query)->where('status', 'completed')->count();
        $inProgressRides = (clone $query)->where('status', 'in_progress')->count();
        $cancelledRides = (clone $query)->where('status', 'cancelled')->count();
        $revenue = (clone $query)->where('status', 'completed')->sum('fare');

        return response()->json([
            'status' => true,
            'data' => [
                'total_rides' => $totalRides,
                'completed' => $completedRides,
                'in_progress' => $inProgressRides,
                'cancelled' => $cancelledRides,
                'revenue' => number_format($revenue, 2, '.', ''),
                'trends' => [
                    'total' => '+8.2%',
                    'completed' => '+7.1%',
                    'in_progress' => '+2.3%',
                    'cancelled' => '-12.5%',
                    'revenue' => '+15.8%',
                ],
            ],
        ]);
    }

    public function index(Request $request)
    {
        $query = Ride::with(['rider:id,name', 'driver:id,name']);

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('ride_custom_id', 'like', "%$search%")
                    ->orWhereHas('rider', function ($q2) use ($search) {
                        $q2->where('name', 'like', "%$search%");
                    })
                    ->orWhereHas('driver', function ($q3) use ($search) {
                        $q3->where('name', 'like', "%$search%");
                    });
            });
        }

        if ($request->has('status') && $request->status != 'all') {
            $query->where('status', $request->status);
        }

        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('created_at', [$request->start_date, $request->end_date]);
        }

        $rides = $query->orderBy('created_at', 'desc')->paginate(10);

        return response()->json(['status' => true, 'message' => 'Rides retrieved successfully', 'data' => $rides]);
    }

    public function updateStatus(Request $request, $id)
    {
        $ride = Ride::find($id);
        if (! $ride) {
            return response()->json(['status' => false, 'message' => 'Ride not found'], 404);
        }

        $request->validate([
            'status' => 'required|in:in_progress,completed,cancelled',
        ]);

        $ride->status = $request->status;

        if ($request->status == 'completed') {
            $ride->completed_at = now();

            /*
             * Admin completion is operational state only.
             * A Card ride becomes paid only after verified Stripe
             * confirmation through RidePaymentService.
             */
            if (strcasecmp((string) $ride->payment_method, 'Card') !== 0) {
                $ride->payment_status = 'paid';
            }
        }

        $ride->save();

        /*
         * Stripe success and operational completion may arrive in
         * either order. Admin completion must therefore enter the
         * same idempotent Card settlement path as driver completion.
         *
         * Cash and Wallet remain on their historical earning flow.
         */
        if (
            $request->status === 'completed' &&
            strcasecmp((string) $ride->payment_method, 'Card') === 0
        ) {
            app(
                \App\Services\Payments\RideDriverSettlementService::class
            )->settleIfEligible($ride->fresh());
        }

        return response()->json(['status' => true, 'message' => 'Ride status updated', 'data' => $ride]);
    }

    /**
     * Cancel a ride from the admin/dispatcher console.
     */
    public function cancelByAdmin(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $ride = Ride::with(['driver.user', 'rider'])->find($id);

        if (! $ride) {
            return response()->json([
                'status' => false,
                'message' => 'Ride not found',
            ], 404);
        }

        if ($ride->status === 'completed') {
            return response()->json([
                'status' => false,
                'message' => 'A completed ride cannot be cancelled.',
            ], 422);
        }

        if ($ride->status === 'cancelled') {
            return response()->json([
                'status' => false,
                'message' => 'This ride is already cancelled.',
            ], 422);
        }

        $oldStatus = $ride->status;
        $driver = $ride->driver;
        $rider = $ride->rider;

        \DB::beginTransaction();

        try {
            $ride->status = 'cancelled';
            $ride->save();

            \App\Models\DispatchLog::create([
                'order_type' => 'ride',
                'order_id' => $ride->id,
                'driver_id' => $ride->driver_id,
                'dispatcher_id' => auth()->id(),
                'action' => 'cancelled',
                'notes' => json_encode([
                    'reason' => $request->reason,
                    'old_status' => $oldStatus,
                    'cancelled_by' => 'admin',
                ]),
            ]);

            \App\Models\ActivityLog::create([
                'user_id' => auth()->id(),
                'user_type' => 'admin',
                'event' => 'admin_ride_cancelled',
                'description' => 'Admin cancelled ride '.$ride->id,
                'reference_id' => $ride->id,
                'reference_type' => 'ride',
                'ip_address' => $request->ip(),
                'platform' => 'admin_panel',
                'metadata' => [
                    'reason' => $request->reason,
                    'old_status' => $oldStatus,
                    'driver_id' => $ride->driver_id,
                    'rider_id' => $ride->rider_id,
                ],
            ]);

            \DB::commit();

        } catch (\Throwable $e) {
            \DB::rollBack();

            \Log::error('Admin ride cancellation failed', [
                'ride_id' => $ride->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to cancel ride',
                'error' => $e->getMessage(),
            ], 500);
        }

        /*
         * External services run after the DB transaction.
         * A Firebase/FCM failure must not roll back a valid cancellation.
         */
        try {
            app(\App\Services\FirestoreRideSyncService::class)
                ->sync($ride, 'cancelled');
        } catch (\Throwable $e) {
            \Log::error('Firestore admin cancellation sync failed', [
                'ride_id' => $ride->id,
                'error' => $e->getMessage(),
            ]);
        }

        if ($driver) {
            try {
                $token = optional($driver->user)->fcm_token;

                if ($token) {
                    app(\App\Services\FcmNotificationService::class)
                        ->sendToToken(
                            $token,
                            'Ride cancelled',
                            'This ride was cancelled by dispatch.',
                            [
                                'type' => 'ride_cancelled',
                                'ride_id' => (string) $ride->id,
                                'status' => 'cancelled',
                                'reason' => (string) $request->reason,
                            ]
                        );
                }
            } catch (\Throwable $e) {
                \Log::error('Driver admin cancellation FCM failed', [
                    'ride_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        try {
            $riderToken = optional($rider)->fcm_token;

            if ($riderToken) {
                app(\App\Services\FcmNotificationService::class)
                    ->sendToToken(
                        $riderToken,
                        'Ride cancelled',
                        'Your ride was cancelled by T-Ride dispatch.',
                        [
                            'type' => 'ride_cancelled',
                            'ride_id' => (string) $ride->id,
                            'status' => 'cancelled',
                            'reason' => (string) $request->reason,
                        ]
                    );
            }
        } catch (\Throwable $e) {
            \Log::error('Rider admin cancellation FCM failed', [
                'ride_id' => $ride->id,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Ride cancelled successfully',
            'data' => $ride->fresh(['driver.user', 'rider']),
        ]);
    }

    /**
     * Admin/Dispatcher: update ride route.
     *
     * Pickup may only change before arrival/start.
     * Stop and destination may be changed while the trip is active.
     */
    public function updateRouteByAdmin(Request $request, $id)
    {
        $validator = \Illuminate\Support\Facades\Validator::make(
            $request->all(),
            [
                'pickup_address' => 'required|string|max:500',
                'pickup_lat' => 'required|numeric|between:-90,90',
                'pickup_lng' => 'required|numeric|between:-180,180',

                'stop_address' => 'nullable|string|max:500',
                'stop_lat' => 'nullable|numeric|between:-90,90',
                'stop_lng' => 'nullable|numeric|between:-180,180',

                'dropoff_address' => 'required|string|max:500',
                'dropoff_lat' => 'required|numeric|between:-90,90',
                'dropoff_lng' => 'required|numeric|between:-180,180',

                'remove_stop' => 'sometimes|boolean',
                'reason' => 'required|string|max:500',
            ]
        );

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
                ->filter(fn ($value) => $value !== null && $value !== '')
                ->count();

            if ($providedStopParts > 0 && $providedStopParts < 3) {
                return response()->json([
                    'status' => false,
                    'message' => 'Stop address, latitude and longitude must be provided together.',
                ], 422);
            }
        }

        $result = \Illuminate\Support\Facades\DB::transaction(
            function () use ($request, $id, $removeStop) {
                $ride = Ride::where('id', $id)
                    ->lockForUpdate()
                    ->first();

                if (! $ride) {
                    return [
                        'ok' => false,
                        'http' => 404,
                        'message' => 'Ride not found.',
                    ];
                }

                $currentStatus = strtolower(trim((string) $ride->status));

                $editableStatuses = [
                    'searching',
                    'pending',
                    'assigned',
                    'accepted',
                    'arrived',
                    'started',
                    'in_progress',
                ];

                if (! in_array($currentStatus, $editableStatuses, true)) {
                    return [
                        'ok' => false,
                        'http' => 422,
                        'message' => 'This ride can no longer be edited.',
                    ];
                }

                $previous = [
                    'pickup_address' => $ride->pickup_address,
                    'pickup_lat' => $ride->pickup_lat,
                    'pickup_lng' => $ride->pickup_lng,
                    'stop_address' => $ride->stop_address,
                    'stop_lat' => $ride->stop_lat,
                    'stop_lng' => $ride->stop_lng,
                    'dropoff_address' => $ride->dropoff_address,
                    'dropoff_lat' => $ride->dropoff_lat,
                    'dropoff_lng' => $ride->dropoff_lng,
                    'fare' => (float) $ride->fare,
                    'pickup_city_id' => $ride->pickup_city_id,
                    'pickup_zone_id' => $ride->pickup_zone_id,
                ];

                $pickupChanged =
                    (float) $ride->pickup_lat !== (float) $request->pickup_lat ||
                    (float) $ride->pickup_lng !== (float) $request->pickup_lng ||
                    trim((string) $ride->pickup_address) !== trim((string) $request->pickup_address);

                if (
                    $pickupChanged &&
                    in_array($currentStatus, ['arrived', 'started', 'in_progress'], true)
                ) {
                    return [
                        'ok' => false,
                        'http' => 422,
                        'message' => 'Pickup cannot be changed after the driver has arrived or the ride has started.',
                    ];
                }

                $pickupAddress = trim((string) $request->pickup_address);
                $pickupLat = (float) $request->pickup_lat;
                $pickupLng = (float) $request->pickup_lng;

                $dropoffAddress = trim((string) $request->dropoff_address);
                $dropoffLat = (float) $request->dropoff_lat;
                $dropoffLng = (float) $request->dropoff_lng;

                $stopAddress = null;
                $stopLat = null;
                $stopLng = null;

                if (
                    ! $removeStop &&
                    $request->filled('stop_lat') &&
                    $request->filled('stop_lng')
                ) {
                    $stopAddress = trim((string) $request->stop_address);
                    $stopLat = (float) $request->stop_lat;
                    $stopLng = (float) $request->stop_lng;
                }

                /*
                 * If pickup changed, resolve the new pricing zone.
                 * Otherwise keep the original pickup zone if available.
                 */
                if ($pickupChanged) {
                    $pricingZone = \App\Models\ServiceZone::with('city')
                        ->where('status', 'active')
                        ->get()
                        ->first(function ($zone) use ($pickupLat, $pickupLng) {
                            if (
                                ! empty($zone->lat) &&
                                ! empty($zone->lng) &&
                                ! empty($zone->radius_meters)
                            ) {
                                $earthRadius = 6371000;

                                $latFrom = deg2rad((float) $zone->lat);
                                $lonFrom = deg2rad((float) $zone->lng);
                                $latTo = deg2rad($pickupLat);
                                $lonTo = deg2rad($pickupLng);

                                $latDelta = $latTo - $latFrom;
                                $lonDelta = $lonTo - $lonFrom;

                                $angle = 2 * asin(sqrt(
                                    pow(sin($latDelta / 2), 2) +
                                    cos($latFrom) *
                                    cos($latTo) *
                                    pow(sin($lonDelta / 2), 2)
                                ));

                                return ($angle * $earthRadius) <= (float) $zone->radius_meters;
                            }

                            return false;
                        });
                } else {
                    $pricingZone = $ride->pickup_zone_id
                        ? \App\Models\ServiceZone::with('city')->find($ride->pickup_zone_id)
                        : null;
                }

                if (! $pricingZone) {
                    return [
                        'ok' => false,
                        'http' => 422,
                        'message' => 'No active service zone found for pickup location.',
                    ];
                }

                $pricingCity = $pricingZone->city;

                if ($stopLat !== null && $stopLng !== null) {
                    $distanceKm =
                        $this->adminDistanceKm(
                            $pickupLat,
                            $pickupLng,
                            $stopLat,
                            $stopLng
                        )
                        +
                        $this->adminDistanceKm(
                            $stopLat,
                            $stopLng,
                            $dropoffLat,
                            $dropoffLng
                        );
                } else {
                    $distanceKm = $this->adminDistanceKm(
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
                        ? (float) ($pricingZone->per_mile ?? 0)
                        : (float) ($pricingZone->per_km ?? 0);

                $dispatchSettings = \App\Models\DispatchSetting::current();

                $surgeMultiplier = (float) ($ride->surge_multiplier ?: 1);

                /*
                 * Preserve accepted surge after assignment.
                 * For searching/pending rides, current dispatch surge may apply.
                 */
                if (
                    in_array($currentStatus, ['searching', 'pending'], true) &&
                    $dispatchSettings->surge_enabled
                ) {
                    $surgeMultiplier = max(
                        (float) $dispatchSettings->surge_multiplier,
                        (float) ($pricingZone->surge_multiplier ?: 1)
                    );
                }

                $vehicleCategory = 'standard';

                if ($ride->vehicle_type_id) {
                    $vehicleType = \App\Models\Type::find($ride->vehicle_type_id);

                    if ($vehicleType) {
                        $vehicleCategory = match (
                            strtolower(trim($vehicleType->type_name))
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
                        \App\Services\Pricing\PricingEngineService::class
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

                    $fare = $pricingResult['total'];
                    $pricingSource = $pricingResult['pricing_source'];

                } catch (\Throwable $e) {
                    \Log::warning('Pricing Engine fallback on admin route update', [
                        'ride_id' => $ride->id,
                        'message' => $e->getMessage(),
                    ]);

                    $fare =
                        ((float) ($pricingZone->base_fare ?? 0))
                        +
                        ($distanceValue * $distanceRate);

                    $fare *= (float) ($pricingZone->price_multiplier ?: 1);
                    $fare *= $surgeMultiplier;

                    $minFare = (float) ($pricingZone->min_fare ?? 0);

                    if ($minFare > 0 && $fare < $minFare) {
                        $fare = $minFare;
                    }

                    $pricingSource = 'service_zone_fallback';
                }

                $ride->update([
                    'pickup_address' => $pickupAddress,
                    'pickup_lat' => $pickupLat,
                    'pickup_lng' => $pickupLng,

                    'stop_address' => $stopAddress,
                    'stop_lat' => $stopLat,
                    'stop_lng' => $stopLng,

                    'dropoff_address' => $dropoffAddress,
                    'dropoff_lat' => $dropoffLat,
                    'dropoff_lng' => $dropoffLng,

                    'pickup_city_id' => $pricingCity?->id,
                    'pickup_zone_id' => $pricingZone->id,

                    'fare' => round((float) $fare, 2),
                    'pricing_source' => $pricingSource,
                    'distance_unit' => $distanceUnit,
                    'distance_value' => round($distanceValue, 2),
                    'distance_rate' => round($distanceRate, 2),
                    'surge_multiplier' => round($surgeMultiplier, 2),
                ]);

                \App\Models\DispatchLog::create([
                    'order_type' => 'ride',
                    'order_id' => $ride->id,
                    'driver_id' => $ride->driver_id,
                    'dispatcher_id' => auth()->id(),
                    'action' => 'route_updated',
                    'notes' => json_encode([
                        'reason' => $request->reason,
                        'previous' => $previous,
                        'updated' => [
                            'pickup_address' => $ride->pickup_address,
                            'pickup_lat' => $ride->pickup_lat,
                            'pickup_lng' => $ride->pickup_lng,
                            'stop_address' => $ride->stop_address,
                            'stop_lat' => $ride->stop_lat,
                            'stop_lng' => $ride->stop_lng,
                            'dropoff_address' => $ride->dropoff_address,
                            'dropoff_lat' => $ride->dropoff_lat,
                            'dropoff_lng' => $ride->dropoff_lng,
                            'fare' => (float) $ride->fare,
                        ],
                    ]),
                ]);

                \App\Models\ActivityLog::create([
                    'user_id' => auth()->id(),
                    'user_type' => 'admin',
                    'event' => 'admin_ride_route_updated',
                    'description' => 'Admin updated route for ride '.$ride->id,
                    'reference_id' => $ride->id,
                    'reference_type' => 'ride',
                    'ip_address' => $request->ip(),
                    'platform' => 'admin_panel',
                    'metadata' => [
                        'reason' => $request->reason,
                        'previous' => $previous,
                        'new_fare' => (float) $ride->fare,
                    ],
                ]);

                return [
                    'ok' => true,
                    'ride' => $ride->fresh(['driver.user', 'rider']),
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

        try {
            app(\App\Services\FirestoreRideSyncService::class)
                ->sync($ride, strtolower((string) $ride->status));
        } catch (\Throwable $e) {
            \Log::error('Firestore sync after admin route update failed', [
                'ride_id' => $ride->id,
                'error' => $e->getMessage(),
            ]);
        }

        /*
         * Notify assigned driver.
         */
        if ($ride->driver_id) {
            try {
                $driver = \App\Models\Driver::with('user')
                    ->find($ride->driver_id);

                $token = $driver?->user?->fcm_token;

                if ($token) {
                    app(\App\Services\FcmNotificationService::class)
                        ->sendToToken(
                            $token,
                            'Ride route updated',
                            'Dispatch updated the route for your current ride.',
                            [
                                'type' => 'ride_route_updated',
                                'ride_id' => (string) $ride->id,
                                'status' => (string) $ride->status,
                            ]
                        );
                }
            } catch (\Throwable $e) {
                \Log::error('Driver admin route update FCM failed', [
                    'ride_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        /*
         * Notify rider.
         */
        try {
            $riderToken = $ride->rider?->fcm_token;

            if ($riderToken) {
                app(\App\Services\FcmNotificationService::class)
                    ->sendToToken(
                        $riderToken,
                        'Ride updated',
                        'T-Ride dispatch updated your trip route.',
                        [
                            'type' => 'ride_route_updated',
                            'ride_id' => (string) $ride->id,
                            'status' => (string) $ride->status,
                        ]
                    );
            }
        } catch (\Throwable $e) {
            \Log::error('Rider admin route update FCM failed', [
                'ride_id' => $ride->id,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Ride route updated successfully',
            'data' => $ride,
        ]);
    }

    /**
     * Haversine distance helper for admin route editing.
     */
    private function adminDistanceKm(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2
    ): float {
        $earthRadius = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a =
            sin($dLat / 2) * sin($dLat / 2)
            +
            cos(deg2rad($lat1))
            *
            cos(deg2rad($lat2))
            *
            sin($dLng / 2)
            *
            sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    public function show($id)
    {
        $ride = Ride::with(['rider', 'driver', 'vehicleType'])->find($id);

        if (! $ride) {
            // Try Custom ID
            $ride = Ride::with(['rider', 'driver', 'vehicleType'])->where('ride_custom_id', $id)->first();
        }

        if (! $ride) {
            return response()->json(['status' => false, 'message' => 'Ride not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $ride]);
    }

    public function getLiveRides()
    {
        $rides = Ride::with(['rider:id,name', 'driver:id,name', 'vehicleType:id,name'])
            ->whereIn('status', ['pending', 'in_progress'])
            ->get();

        return response()->json([
            'status' => true,
            'data' => $rides,
        ]);
    }
}
