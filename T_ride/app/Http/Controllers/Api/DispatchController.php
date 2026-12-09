<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ManualBooking;
use App\Models\ManualBookingImport;
use App\Models\DispatchLog;
use App\Models\Driver;
use App\Models\ExternalDriver;
use App\Models\Order;
use App\Models\Ride;
use App\Models\DeliveryOrder;
use App\Models\DispatchSetting;
use App\Models\DispatchZone;
use App\Models\PlatformCommissionSetting;
use App\Models\DispatchAttempt;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DispatchController extends Controller
{

    public function getSettings()
    {
        return response()->json([
            'status' => true,
            'message' => 'Dispatch settings fetched successfully',
            'data' => DispatchSetting::current(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $settings = DispatchSetting::current();

        $data = $request->validate([
            'auto_dispatch_enabled' => 'nullable|boolean',
            'max_search_radius_miles' => 'nullable|numeric|min:1|max:100',
            'accept_timeout_seconds' => 'nullable|integer|min:5|max:300',
            'driver_batch_size' => 'nullable|integer|min:1|max:20',
            'stale_order_minutes' => 'nullable|integer|min:1|max:120',
            'distance_weight' => 'nullable|integer|min:0|max:100',
            'rating_weight' => 'nullable|integer|min:0|max:100',
            'vehicle_match_weight' => 'nullable|integer|min:0|max:100',
            'acceptance_rate_weight' => 'nullable|integer|min:0|max:100',
            'surge_enabled' => 'nullable|boolean',
            'surge_multiplier' => 'nullable|numeric|min:1|max:5',
            'emergency_stop' => 'nullable|boolean',
            'dispatch_mode' => 'nullable|in:nearest,balanced,rating_priority',
            'max_retry_attempts' => 'nullable|integer|min:1|max:10',
            'driver_reject_cooldown_seconds' => 'nullable|integer|min:30|max:3600',
        ]);

        $settings->fill($data)->save();

        return response()->json([
            'status' => true,
            'message' => 'Dispatch settings updated successfully',
            'data' => $settings->fresh(),
        ]);
    }

    public function emergencyStop()
    {
        $settings = DispatchSetting::current();
        $settings->update([
            'auto_dispatch_enabled' => false,
            'emergency_stop' => true,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Emergency stop activated',
            'data' => $settings->fresh(),
        ]);
    }



    public function getZones()
    {
        $zones = DispatchZone::where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function ($zone) {
                $drivers = Driver::with('user')
                    ->whereIn('status', ['active', 'Active'])
                    ->where('is_online', 1)
                    ->where('account_status', 'approved')
                    ->get()
                    ->filter(function ($driver) use ($zone) {
                        $lat = $driver->current_lat ?? $driver->latitude ?? $driver->lat ?? $driver->user?->lat ?? null;
                        $lng = $driver->current_lng ?? $driver->longitude ?? $driver->lng ?? $driver->user?->lng ?? null;

                        if ($lat === null || $lng === null) {
                            return false;
                        }

                        $meters = $this->dispatchMilesBetween(
                            (float) $lat,
                            (float) $lng,
                            (float) $zone->center_lat,
                            (float) $zone->center_lng
                        ) * 1609.34;

                        return $meters <= (float) $zone->radius_meters;
                    })
                    ->count();

                $rides = Ride::with('vehicleType')->where('status', 'searching')
                    ->whereNull('driver_id')
                    ->whereNotNull('pickup_lat')
                    ->whereNotNull('pickup_lng')
                    ->get()
                    ->filter(function ($ride) use ($zone) {
                        $meters = $this->dispatchMilesBetween(
                            (float) $ride->pickup_lat,
                            (float) $ride->pickup_lng,
                            (float) $zone->center_lat,
                            (float) $zone->center_lng
                        ) * 1609.34;

                        return $meters <= (float) $zone->radius_meters;
                    })
                    ->count();

                $heatScore = $drivers > 0 ? round($rides / $drivers, 2) : ($rides > 0 ? $rides : 0);

                if ($rides >= 3 && ($drivers === 0 || $heatScore >= 2)) {
                    $heatLevel = 'high';
                } elseif ($rides >= 1 && ($drivers === 0 || $heatScore >= 1)) {
                    $heatLevel = 'medium';
                } else {
                    $heatLevel = 'low';
                }

                return [
                    'id' => $zone->id,
                    'name' => $zone->name,
                    'type' => $zone->type,
                    'center_lat' => (float) $zone->center_lat,
                    'center_lng' => (float) $zone->center_lng,
                    'radius_meters' => (int) $zone->radius_meters,
                    'surge_multiplier' => (float) $zone->surge_multiplier,
                    'is_active' => (bool) $zone->is_active,
                    'drivers_count' => $drivers,
                    'pending_orders_count' => $rides,
                    'heat_score' => $heatScore,
                    'heat_level' => $heatLevel,
                ];
            });

        return response()->json([
            'status' => true,
            'message' => 'Dispatch zones fetched successfully',
            'data' => $zones,
        ]);
    }



    public function getCommissionSettings()
    {
        foreach (['ride' => 20, 'courier' => 20, 'delivery' => 15] as $service => $percent) {
            PlatformCommissionSetting::firstOrCreate(
                ['service_type' => $service],
                ['commission_percent' => $percent, 'is_active' => true]
            );
        }

        return response()->json([
            'status' => true,
            'message' => 'Commission settings fetched successfully',
            'data' => PlatformCommissionSetting::orderBy('service_type')->get(),
        ]);
    }

    public function updateCommissionSettings(Request $request)
    {
        $data = $request->validate([
            'commissions' => 'required|array',
            'commissions.*.service_type' => 'required|in:ride,courier,delivery',
            'commissions.*.commission_percent' => 'required|numeric|min:0|max:50',
            'commissions.*.is_active' => 'nullable|boolean',
        ]);

        foreach ($data['commissions'] as $item) {
            PlatformCommissionSetting::updateOrCreate(
                ['service_type' => $item['service_type']],
                [
                    'commission_percent' => $item['commission_percent'],
                    'is_active' => $item['is_active'] ?? true,
                ]
            );
        }

        return response()->json([
            'status' => true,
            'message' => 'Commission settings updated successfully',
            'data' => PlatformCommissionSetting::orderBy('service_type')->get(),
        ]);
    }

    /**
     * Get dispatch dashboard stats
     */
    public function getStats()
    {
        \Log::info('DISPATCH getStats HIT');
        // Active Rides count
        $activeRides = Ride::whereIn('status', ['pending', 'accepted', 'in_progress'])->count();
        
        // Active Deliveries (from delivery_orders if exists)
        $activeDeliveries = 0;
        if (class_exists(DeliveryOrder::class)) {
            $activeDeliveries = DeliveryOrder::whereIn('status', ['preparing', 'on_the_way'])->count();
        }
        
        // Active Couriers (from orders table)
        $activeCouriers = Order::whereIn('status', ['Pending', 'In Transit'])->count();
        
        // Online Drivers
        $onlineDrivers = Driver::whereIn('status', ['active', 'Active'])->where('is_online', 1)->count();
        
        // Pending Assignment
        $pendingAssignment = 0;
        $pendingAssignment += Ride::where('status', 'searching')->whereNull('driver_id')->count();
        $pendingAssignment += Order::where('status', 'Pending')->count();
        $pendingAssignment += ManualBooking::where('status', 'pending')->count();
        if (class_exists(DeliveryOrder::class)) {
            $pendingAssignment += DeliveryOrder::where('status', 'preparing')->whereNull('driver_id')->count();
        }

        return response()->json([
            'status' => true,
            'message' => 'Dispatch stats fetched successfully',
            'data' => [
                'active_rides' => $activeRides,
                'active_deliveries' => $activeDeliveries,
                'active_couriers' => $activeCouriers,
                'online_drivers' => $onlineDrivers,
                'pending_assignment' => $pendingAssignment,
                'trends' => [
                    'rides_trend' => '+12',
                    'deliveries_trend' => '+8',
                    'couriers_trend' => '+3',
                    'drivers_trend' => '+24',
                    'pending_trend' => '-5'
                ],
                'zone_stats' => [
                    'North' => Driver::where('status', 'active')->where('location', 'like', '%North%')->count(),
                    'South' => Driver::where('status', 'active')->where('location', 'like', '%South%')->count(),
                    'East' => Driver::where('status', 'active')->where('location', 'like', '%East%')->count(),
                    'West' => Driver::where('status', 'active')->where('location', 'like', '%West%')->count(),
                    'Central' => Driver::where('status', 'active')->where('location', 'like', '%Central%')->count(),
                ]
            ]
        ]);
    }

    /**
     * Get pending orders for dispatch
     */
    public function getPendingOrders()
    {
        \Log::info('DISPATCH getPendingOrders HIT');
        $pendingOrders = collect();

        // Get pending rides only. Courier jobs are also stored in rides table,
        // so exclude service_type = courier here.
        $rides = Ride::where('status', 'searching')
            ->where(function ($q) {
                $q->whereNull('service_type')
                  ->orWhere('service_type', 'ride');
            })
            ->whereNull('driver_id')
            ->latest()
            ->get()
            ->map(function ($ride) {
                return [
                    'id' => $ride->id,
                    'order_id' => $ride->ride_custom_id ?? 'R-' . str_pad($ride->id, 5, '0', STR_PAD_LEFT),
                    'type' => 'Ride',
                    'vehicle_type_id' => $ride->vehicle_type_id,
                    'requested_product' => $ride->vehicleType?->type_name,
                    'status' => 'Waiting for driver',
                    'created_at' => $ride->created_at,
                    'time_ago' => $ride->created_at->diffForHumans(null, true) . ' ago',
                    'wait_minutes' => (int) $ride->created_at->diffInMinutes(now()),
                    'customer_name' => $ride->rider?->name ?? $ride->user?->name ?? 'Customer',
                    'rider_name' => $ride->rider?->name ?? $ride->user?->name ?? 'Customer',
                    'pickup_lat' => $ride->pickup_lat ?? $ride->pickup_latitude ?? $ride->origin_lat ?? null,
                    'pickup_lng' => $ride->pickup_lng ?? $ride->pickup_longitude ?? $ride->origin_lng ?? null,

                    'has_stop' =>
                        $ride->stop_lat !== null &&
                        $ride->stop_lng !== null,

                    'stop_address' => $ride->stop_address,
                    'stop_lat' => $ride->stop_lat,
                    'stop_lng' => $ride->stop_lng,

                    'dropoff_lat' => $ride->dropoff_lat ?? $ride->dropoff_latitude ?? $ride->destination_lat ?? null,
                    'dropoff_lng' => $ride->dropoff_lng ?? $ride->dropoff_longitude ?? $ride->destination_lng ?? null,
                    'pickup' => $ride->pickup_address ?? 'N/A',
                    'dropoff' => $ride->dropoff_address ?? 'N/A',
                    'source_type' => 'ride',
                    'source_id' => $ride->id
                ];
            });
        $pendingOrders = $pendingOrders->merge($rides);

        // Get pending courier jobs stored in rides table
        $rideCourierOrders = Ride::with('vehicleType')->where('status', 'searching')
            ->where('service_type', 'courier')
            ->whereNull('driver_id')
            ->latest()
            ->get()
            ->map(function ($ride) {
                return [
                    'id' => $ride->id,
                    'order_id' => $ride->ride_custom_id ?? 'C-' . str_pad($ride->id, 5, '0', STR_PAD_LEFT),
                    'type' => 'Courier',
                    'vehicle_type_id' => $ride->vehicle_type_id,
                    'requested_product' => $ride->vehicleType?->type_name ?? 'Courier',
                    'status' => 'Waiting for driver',
                    'created_at' => $ride->created_at,
                    'time_ago' => $ride->created_at->diffForHumans(null, true) . ' ago',
                    'wait_minutes' => (int) $ride->created_at->diffInMinutes(now()),
                    'customer_name' => $ride->rider?->name ?? $ride->user?->name ?? 'Customer',
                    'rider_name' => $ride->rider?->name ?? $ride->user?->name ?? 'Customer',
                    'pickup_lat' => $ride->pickup_lat ?? null,
                    'pickup_lng' => $ride->pickup_lng ?? null,
                    'dropoff_lat' => $ride->dropoff_lat ?? null,
                    'dropoff_lng' => $ride->dropoff_lng ?? null,
                    'pickup' => $ride->pickup_address ?? 'N/A',
                    'dropoff' => $ride->dropoff_address ?? 'N/A',
                    'source_type' => 'courier',
                    'source_id' => $ride->id
                ];
            });
        $pendingOrders = $pendingOrders->merge($rideCourierOrders);

        // Get pending courier orders
        $courierOrders = Order::where('status', 'Pending')
            ->latest()
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'order_id' => $order->order_id ?? 'C-' . str_pad($order->id, 5, '0', STR_PAD_LEFT),
                    'type' => 'Courier',
                    'status' => 'Waiting for driver',
                    'created_at' => $order->created_at,
                    'time_ago' => $order->created_at->diffForHumans(null, true) . ' ago',
                    'wait_minutes' => (int) $order->created_at->diffInMinutes(now()),
                    'customer_name' => $order->customer_name ?? $order->user?->name ?? 'Customer',
                    'pickup' => $order->pickup_address ?? 'N/A',
                    'dropoff' => $order->delivery_address ?? 'N/A',
                    'source_type' => 'courier',
                    'source_id' => $order->id
                ];
            });
        $pendingOrders = $pendingOrders->merge($courierOrders);

        // Get pending delivery orders
        if (class_exists(DeliveryOrder::class)) {
            $deliveryOrders = DeliveryOrder::where('status', 'preparing')
                ->whereNull('driver_id')
                ->latest()
                ->get()
                ->map(function ($order) {
                    return [
                        'id' => $order->id,
                        'order_id' => $order->order_code ?? 'D-' . str_pad($order->id, 5, '0', STR_PAD_LEFT),
                        'type' => 'Delivery',
                        'status' => 'Waiting for driver',
                        'created_at' => $order->created_at,
                        'time_ago' => $order->created_at->diffForHumans(null, true) . ' ago',
                    'wait_minutes' => (int) $order->created_at->diffInMinutes(now()),
                    'customer_name' => $order->customer_name ?? $order->user?->name ?? 'Customer',
                    'pickup_lat' => $order->pickup_lat,
                    'pickup_lng' => $order->pickup_lng,
                    'dropoff_lat' => $order->delivery_lat,
                    'dropoff_lng' => $order->delivery_lng,
                    'pickup' => $order->pickup_address ?? 'N/A',
                    'dropoff' => $order->delivery_address ?? 'N/A',
                    'source_type' => 'delivery',
                        'source_id' => $order->id
                    ];
                });
            $pendingOrders = $pendingOrders->merge($deliveryOrders);
        }

        // Get pending manual bookings
        $manualBookings = ManualBooking::where('status', 'pending')
            ->latest()
            ->get()
            ->map(function ($booking) {
                $typeLabel = ucfirst($booking->type);
                return [
                    'id' => $booking->id,
                    'order_id' => $booking->booking_id,
                    'type' => $typeLabel,
                    'status' => 'Waiting for driver',
                    'created_at' => $booking->created_at,
                    'time_ago' => $booking->created_at->diffForHumans(null, true) . ' ago',
                    'wait_minutes' => (int) $booking->created_at->diffInMinutes(now()),
                    'customer_name' => $booking->customer_name ?? 'Customer',
                    'pickup' => $booking->pickup_address,
                    'dropoff' => $booking->dropoff_address,
                    'source_type' => 'manual_booking',
                    'source_id' => $booking->id
                ];
            });
        $pendingOrders = $pendingOrders->merge($manualBookings);

        // Sort by created_at descending
        $sortedOrders = $pendingOrders->sortByDesc('created_at')->values();

        return response()->json([
            'status' => true,
            'message' => 'Pending orders fetched successfully',
            'data' => $sortedOrders
        ]);
    }

    /**
     * Get available drivers for assignment
     */
    public function getAvailableDrivers()
    {
        \Log::info('DISPATCH getAvailableDrivers HIT');
        $drivers = Driver::with('user')
            ->whereIn('status', ['active', 'Active'])
            ->where('is_online', 1)
            ->where('account_status', 'approved')
            ->whereHas('user', function ($q) {
                $q->whereNotNull('fcm_token')
                  ->where('fcm_token', '!=', '');
            })
            ->with(['type', 'user'])
            ->get()
            ->map(function ($driver) {
                return [
                    'id' => $driver->id,
                    'name' => $driver->name ?: optional($driver->user)->name,
                    'phone' => $driver->phone ?: optional($driver->user)->phone,
                    'vehicle_type' => $driver->type?->type_name ?? 'N/A',
                    'service_type' => $driver->type?->service_type ?? 'ride',
                    'eligible_products' => $driver->eligible_products ?? [],
                    'bid_enabled' => (bool) $driver->bid_enabled,
                    'pooling_enabled' => (bool) $driver->pooling_enabled,
                    'courier_enabled' => (bool) $driver->courier_enabled,
                    'delivery_enabled' => (bool) $driver->delivery_enabled,
                    'pet_friendly_enabled' => (bool) $driver->pet_friendly_enabled,
                    'rating' => $driver->rating ?? 4.5,
                    'location' => $driver->location,
                    'current_lat' => $driver->current_lat ?? $driver->latitude ?? $driver->lat ?? $driver->user?->lat ?? null,
                    'current_lng' => $driver->current_lng ?? $driver->longitude ?? $driver->lng ?? $driver->user?->lng ?? null,
                    'lat' => $driver->current_lat ?? $driver->latitude ?? $driver->lat ?? $driver->user?->lat ?? null,
                    'lng' => $driver->current_lng ?? $driver->longitude ?? $driver->lng ?? $driver->user?->lng ?? null,
                    'trips_count' => $driver->rides()->count() + $driver->deliveryOrders()->count(),
                    'photo' => $driver->image ? "/storage/" . $driver->image : null,
                ];
            });

        return response()->json([
            'status' => true,
            'message' => 'Available drivers fetched successfully',
            'data' => $drivers
        ]);
    }

    /**
     * Assign driver to an order
     */
    public function assignDriver(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_type' => 'required|in:ride,courier,delivery,manual_booking',
            'order_id' => 'required|integer',
            'driver_id' => 'required|exists:drivers,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => $validator->errors()
            ], 422);
        }

        $driver = Driver::find($request->driver_id);
        if (!$driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        DB::beginTransaction();
        try {
            switch ($request->order_type) {
                case 'ride':
                    $order = Ride::find($request->order_id);
                    if ($order) {
                        $order->driver_id = $request->driver_id;
                        $order->status = 'assigned';
                        $order->save();

                        try {
                            app(\App\Services\FirestoreRideSyncService::class)->sync($order, 'assigned');
                        } catch (\Throwable $e) {
                            \Log::error('Firestore assigned sync failed', [
                                'ride_id' => $order->id,
                                'driver_id' => $request->driver_id,
                                'error' => $e->getMessage()
                            ]);
                        }

                        try {
                            $token = optional($driver->user)->fcm_token;

                            if ($token) {
                                \Log::info('Dispatch assigned notification sending', [
                                    'ride_id' => $order->id,
                                    'driver_id' => $driver->id,
                                    'type' => 'ride_assigned',
                                ]);

                                app(\App\Services\FcmNotificationService::class)
                                    ->sendToToken(
                                        $token,
                                        'New ride assigned',
                                        'A dispatcher assigned a ride to you.',
                                        [
                                            'type' => 'ride_assigned',
                                            'ride_id' => (string)$order->id,
                                            'status' => 'assigned',
                                        ]
                                    );
                            }
                        } catch (\Throwable $e) {
                            \Log::error('Assigned ride FCM failed', [
                                'ride_id' => $order->id,
                                'driver_id' => $request->driver_id,
                                'error' => $e->getMessage()
                            ]);
                        }
                    }
                    break;

                case 'courier':
                    $order = Order::find($request->order_id);
                    if ($order) {
                        $order->courier = $driver->name;
                        $order->status = 'In Transit';
                        $order->save();
                    }
                    break;

                case 'delivery':
                    $order = DeliveryOrder::find($request->order_id);
                    if ($order) {
                        $eligibleProducts = $driver->eligible_products ?? [];
                        if (is_string($eligibleProducts)) {
                            $decodedProducts = json_decode($eligibleProducts, true);
                            $eligibleProducts = is_array($decodedProducts) ? $decodedProducts : [];
                        }
                        if (!is_array($eligibleProducts)) {
                            $eligibleProducts = [];
                        }

                        if (!$this->driverCanServeProduct($eligibleProducts, 'Delivery', [
                            'delivery_enabled' => (bool) $driver->delivery_enabled,
                        ])) {
                            DB::rollBack();

                            return response()->json([
                                'status' => false,
                                'message' => 'Driver is not eligible or not enabled for Delivery'
                            ], 422);
                        }

                        $order->driver_id = $request->driver_id;
                        $order->status = 'assigned';
                        $order->assigned_at = now();
                        $order->save();

                        try {
                            $token = optional($driver->user)->fcm_token;

                            if ($token) {
                                app(\App\Services\FcmNotificationService::class)
                                    ->sendToToken(
                                        $token,
                                        'New delivery assigned',
                                        'A dispatcher assigned a delivery order to you.',
                                        [
                                            'type' => 'delivery_assigned',
                                            'delivery_order_id' => (string) $order->id,
                                            'order_id' => (string) $order->id,
                                            'status' => 'assigned',
                                        ]
                                    );
                            }
                        } catch (\Throwable $e) {
                            \Log::error('Assigned delivery FCM failed', [
                                'delivery_order_id' => $order->id,
                                'driver_id' => $request->driver_id,
                                'error' => $e->getMessage()
                            ]);
                        }
                    }
                    break;

                case 'manual_booking':
                    $order = ManualBooking::find($request->order_id);

                    if (!$order) {
                        DB::rollBack();

                        return response()->json([
                            'status' => false,
                            'message' => 'Manual booking not found',
                        ], 404);
                    }

                    if (in_array($order->status, [
                        ManualBooking::STATUS_COMPLETED,
                        ManualBooking::STATUS_PENDING_ADMIN_APPROVAL,
                        ManualBooking::STATUS_APPROVED,
                        ManualBooking::STATUS_CANCELLED,
                    ], true)) {
                        DB::rollBack();

                        return response()->json([
                            'status' => false,
                            'message' => 'This manual booking can no longer be assigned.',
                        ], 422);
                    }

                    /*
                     * Registered T-Ride driver assignment.
                     *
                     * Clear any previous external-driver assignment so a
                     * booking can never simultaneously belong to both.
                     */
                    $order->assigned_driver_id = $driver->id;

                    $order->external_driver_name = null;
                    $order->external_driver_phone = null;
                    $order->external_driver_email = null;

                    /*
                     * Generate a fresh confirmation token every time the
                     * booking is assigned/reassigned.
                     */
                    $plainConfirmationToken = Str::random(64);
                    $order->confirmation_token = hash('sha256', $plainConfirmationToken);
                    /*
                     * Assignment link lifetime:
                     *
                     * - minimum 48 hours from assignment
                     * - if scheduled farther out, keep it valid through
                     *   the mission end plus 24 hours
                     */
                    $minimumTokenExpiry = now()->addHours(48);

                    $scheduledMissionEnd =
                        $order->scheduled_return_at
                        ?? $order->appointment_at
                        ?? $order->scheduled_at;

                    $scheduledTokenExpiry = $scheduledMissionEnd
                        ? $scheduledMissionEnd->copy()->addHours(24)
                        : null;

                    $order->confirmation_token_expires_at =
                        $scheduledTokenExpiry
                        && $scheduledTokenExpiry->greaterThan(
                            $minimumTokenExpiry
                        )
                            ? $scheduledTokenExpiry
                            : $minimumTokenExpiry;

                    $order->status = ManualBooking::STATUS_ASSIGNED;
                    $order->assigned_at = now();

                    /*
                     * Reset confirmation from any previous assignment.
                     */
                    $order->accepted_at = null;
                    $order->declined_at = null;
                    $order->assignment_notified_at = null;

                    $order->save();

                    /*
                     * Driver App notification.
                     *
                     * This is best-effort only. Assignment itself must not
                     * fail just because FCM is unavailable.
                     */
                    try {
                        $token = optional($driver->user)->fcm_token;

                        if ($token) {
                            app(\App\Services\FcmNotificationService::class)
                                ->sendToToken(
                                    $token,
                                    'Scheduled ride assigned',
                                    'A dispatcher assigned a scheduled ride to you.',
                                    [
                                        'type' => 'manual_booking_assigned',
                                        'manual_booking_id' => (string) $order->id,
                                        'booking_id' => (string) $order->booking_id,
                                        'status' => 'assigned',
                                        'assignment_url' =>
                                            rtrim(
                                                config('app.url'),
                                                '/'
                                            ) .
                                            '/manual-bookings/assignment/' .
                                            $plainConfirmationToken,
                                    ]
                                );

                            $order->assignment_notified_at = now();
                            $order->save();
                        }
                    } catch (\Throwable $e) {
                        \Log::error('Manual booking assignment FCM failed', [
                            'manual_booking_id' => $order->id,
                            'driver_id' => $driver->id,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    break;
            }

            // Log the dispatch action
            DispatchLog::create([
                'order_type' => $request->order_type,
                'order_id' => $request->order_id,
                'driver_id' => $request->driver_id,
                'dispatcher_id' => auth()->id(),
                'action' => 'assigned'
            ]);

            DB::commit();

            /*
             * Manual Booking operational delivery.
             *
             * Run only after the database transaction has committed.
             * Twilio/SMTP failure must never roll back the assignment.
             */
            if (
                $request->order_type === 'manual_booking'
                && isset($plainConfirmationToken)
            ) {
                try {
                    $assignmentUrl =
                        rtrim(config('app.url'), '/') .
                        '/manual-bookings/assignment/' .
                        $plainConfirmationToken;

                    $order->loadMissing('driver.user');

                    $driverUser = optional($order->driver)->user;

                    $delivery = app(
                        \App\Services\ManualBookingNotificationService::class
                    )->sendAssignment(
                        $order,
                        $assignmentUrl,
                        optional($driverUser)->phone_number,
                        optional($driverUser)->email
                    );

                    /*
                     * FCM may already have set this timestamp.
                     * If not, SMS/email can establish successful delivery.
                     */
                    if (
                        !$order->assignment_notified_at
                        && (
                            ($delivery['sms_sent'] ?? false)
                            || ($delivery['email_sent'] ?? false)
                        )
                    ) {
                        $order->assignment_notified_at = now();
                        $order->save();
                    }
                } catch (\Throwable $e) {
                    \Log::error(
                        'Manual booking assignment delivery failed',
                        [
                            'manual_booking_id' => $order->id,
                            'driver_id' => $driver->id,
                            'error' => $e->getMessage(),
                        ]
                    );
                }
            }

            $response = [
                'status' => true,
                'message' => 'Driver assigned successfully',
            ];

            /*
             * For Manual Booking only, expose the raw secret exactly
             * once to the authenticated dispatcher.
             */
            if (
                $request->order_type === 'manual_booking'
                && isset($plainConfirmationToken)
            ) {
                $response['data'] = [
                    'confirmation_token' =>
                        $plainConfirmationToken,

                    'assignment_url' =>
                        rtrim(config('app.url'), '/') .
                        '/manual-bookings/assignment/' .
                        $plainConfirmationToken,
                ];
            }

            return response()->json($response);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => false,
                'message' => 'Failed to assign driver',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reassign an active ride to another driver.
     */
    public function reassignRide(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ride_id' => 'required|integer|exists:rides,id',
            'driver_id' => 'required|integer|exists:drivers,id',
            'reason' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $ride = Ride::with(['driver.user', 'rider'])->find($request->ride_id);

        if (!$ride) {
            return response()->json([
                'status' => false,
                'message' => 'Ride not found',
            ], 404);
        }

        if (in_array(strtolower((string) $ride->status), ['completed', 'cancelled'], true)) {
            return response()->json([
                'status' => false,
                'message' => 'Completed or cancelled rides cannot be reassigned.',
            ], 422);
        }

        if (in_array(strtolower((string) $ride->status), ['in_progress', 'started'], true)) {
            return response()->json([
                'status' => false,
                'message' => 'A ride already in progress cannot be reassigned.',
            ], 422);
        }

        $newDriver = Driver::with('user')->find($request->driver_id);

        if (!$newDriver) {
            return response()->json([
                'status' => false,
                'message' => 'Driver not found',
            ], 404);
        }

        if (
            !in_array(strtolower((string) $newDriver->status), ['active'], true) ||
            !(bool) $newDriver->is_online ||
            strtolower((string) $newDriver->account_status) !== 'approved'
        ) {
            return response()->json([
                'status' => false,
                'message' => 'Selected driver is not currently available for assignment.',
            ], 422);
        }

        $oldDriver = $ride->driver;

        if ($oldDriver && (int) $oldDriver->id === (int) $newDriver->id) {
            return response()->json([
                'status' => false,
                'message' => 'This driver is already assigned to the ride.',
            ], 422);
        }

        DB::beginTransaction();

        try {
            $oldDriverId = $ride->driver_id;

            $ride->driver_id = $newDriver->id;
            $ride->status = 'assigned';
            $ride->save();

            DispatchLog::create([
                'order_type' => 'ride',
                'order_id' => $ride->id,
                'driver_id' => $newDriver->id,
                'dispatcher_id' => auth()->id(),
                'action' => $oldDriverId ? 'reassigned' : 'assigned',
                'notes' => json_encode([
                    'old_driver_id' => $oldDriverId,
                    'new_driver_id' => $newDriver->id,
                    'reason' => $request->reason,
                ]),
            ]);

            DB::commit();

            try {
                app(\App\Services\FirestoreRideSyncService::class)
                    ->sync($ride, 'assigned');
            } catch (\Throwable $e) {
                \Log::error('Firestore ride reassignment sync failed', [
                    'ride_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]);
            }

            if ($oldDriver) {
                try {
                    $oldToken = optional($oldDriver->user)->fcm_token;

                    if ($oldToken) {
                        app(\App\Services\FcmNotificationService::class)
                            ->sendToToken(
                                $oldToken,
                                'Ride reassigned',
                                'This ride has been reassigned by dispatch.',
                                [
                                    'type' => 'ride_reassigned',
                                    'ride_id' => (string) $ride->id,
                                    'status' => 'reassigned',
                                ]
                            );
                    }
                } catch (\Throwable $e) {
                    \Log::error('Old driver reassignment FCM failed', [
                        'ride_id' => $ride->id,
                        'driver_id' => $oldDriver->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            try {
                $newToken = optional($newDriver->user)->fcm_token;

                if ($newToken) {
                    app(\App\Services\FcmNotificationService::class)
                        ->sendToToken(
                            $newToken,
                            'New ride assigned',
                            'A dispatcher assigned a ride to you.',
                            [
                                'type' => 'ride_assigned',
                                'ride_id' => (string) $ride->id,
                                'status' => 'assigned',
                            ]
                        );
                }
            } catch (\Throwable $e) {
                \Log::error('New driver reassignment FCM failed', [
                    'ride_id' => $ride->id,
                    'driver_id' => $newDriver->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json([
                'status' => true,
                'message' => $oldDriverId
                    ? 'Ride reassigned successfully'
                    : 'Driver assigned successfully',
                'data' => $ride->fresh(['driver.user', 'rider']),
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();

            \Log::error('Ride reassignment failed', [
                'ride_id' => $ride->id,
                'driver_id' => $request->driver_id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to reassign ride',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create manual booking
     */
    /**
     * Reusable External Driver registry for Manual Booking assignment.
     *
     * Read only. This does not create an assignment and does not send
     * any notification.
     */
    /**
     * Driver pool available for scheduled Manual Booking broadcasts.
     *
     * Read only:
     * - approved registered T-Ride drivers
     * - active External Drivers
     *
     * Current online status is intentionally NOT required because these
     * are scheduled-trip opportunities.
     */
    public function getManualBroadcastDrivers(Request $request)
    {
        $registered = \App\Models\Driver::query()
            ->with('user')
            ->where('account_status', 'approved')
            ->get()
            ->map(function ($driver) {
                $user = $driver->user;

                $phone = $user?->phone_number;
                $email = $user?->email;

                return [
                    'key' => 'registered:' . $driver->id,
                    'source' => 'registered',
                    'driver_id' => $driver->id,
                    'external_driver_id' => null,
                    'name' => $driver->name ?: $user?->name ?: 'Driver',
                    'phone' => $phone,
                    'email' => $email,
                    'city' => $driver->city ?: $user?->city,
                    'state' => $driver->region ?: $user?->region,
                    'sms_available' =>
                        trim((string) $phone) !== '',
                    'email_available' =>
                        trim((string) $email) !== '',
                    'contactable' =>
                        trim((string) $phone) !== ''
                        || trim((string) $email) !== '',
                    'profile_complete' => null,
                    'location_reliable' => false,
                ];
            });

        $external = \App\Models\ExternalDriver::query()
            ->where('status', 'active')
            ->get()
            ->map(function ($driver) {
                $phone = $driver->phone;
                $email = $driver->email;

                return [
                    'key' => 'external:' . $driver->id,
                    'source' => 'external',
                    'driver_id' => null,
                    'external_driver_id' => $driver->id,
                    'name' => $driver->name,
                    'phone' => $phone,
                    'email' => $email,
                    'city' => $driver->city,
                    'state' => $driver->state,
                    'sms_available' =>
                        trim((string) $phone) !== '',
                    'email_available' =>
                        trim((string) $email) !== '',
                    'contactable' =>
                        trim((string) $phone) !== ''
                        || trim((string) $email) !== '',
                    'profile_complete' =>
                        method_exists($driver, 'profileComplete')
                            ? (bool) $driver->profileComplete()
                            : false,
                    'location_reliable' =>
                        trim((string) $driver->city) !== ''
                        && trim((string) $driver->state) !== '',
                ];
            });

        $drivers = $registered
            ->concat($external)
            ->values();

        return response()->json([
            'status' => true,
            'data' => [
                'summary' => [
                    'registered' => $registered->count(),
                    'external' => $external->count(),
                    'total' => $drivers->count(),
                    'contactable' =>
                        $drivers
                            ->where('contactable', true)
                            ->count(),
                ],
                'drivers' => $drivers,
            ],
        ]);
    }

    public function getExternalDrivers(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $query = \App\Models\ExternalDriver::query()
            ->where('status', 'active');

        if ($search !== '') {
            $like = '%' . $search . '%';

            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('city', 'like', $like)
                    ->orWhere('state', 'like', $like)
                    ->orWhere('postal_code', 'like', $like);
            });
        }

        $drivers = $query
            ->orderBy('name')
            ->get()
            ->map(function ($driver) {
                return [
                    'id' => $driver->id,
                    'name' => $driver->name,
                    'phone' => $driver->phone,
                    'email' => $driver->email,
                    'address' => $driver->address,
                    'city' => $driver->city,
                    'state' => $driver->state,
                    'postal_code' => $driver->postal_code,
                    'status' => $driver->status,

                    'profile_complete' =>
                        method_exists($driver, 'profileComplete')
                            ? (bool) $driver->profileComplete()
                            : false,

                    'sms_available' =>
                        trim((string) $driver->phone) !== '',

                    'email_available' =>
                        trim((string) $driver->email) !== '',
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data' => [
                'count' => $drivers->count(),
                'drivers' => $drivers,
            ],
        ]);
    }

    public function assignExternalDriver(Request $request, ManualBooking $manualBooking)
    {
        $validator = Validator::make($request->all(), [
            'external_driver_id' => 'nullable|integer|exists:external_drivers,id',

            /*
             * name/phone remain supported for one-off external drivers.
             * When external_driver_id is supplied, identity comes from the
             * approved ExternalDriver profile instead.
             */
            'name' => 'required_without:external_driver_id|nullable|string|max:255',
            'phone' => 'required_without:external_driver_id|nullable|string|max:30',
            'email' => 'nullable|email|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (in_array($manualBooking->status, [
            ManualBooking::STATUS_COMPLETED,
            ManualBooking::STATUS_PENDING_ADMIN_APPROVAL,
            ManualBooking::STATUS_APPROVED,
            ManualBooking::STATUS_CANCELLED,
        ], true)) {
            return response()->json([
                'status' => false,
                'message' => 'This manual booking can no longer be assigned.',
            ], 422);
        }

        $data = $validator->validated();

        $externalDriver = null;

        if (!empty($data['external_driver_id'])) {
            $externalDriver = ExternalDriver::findOrFail(
                $data['external_driver_id']
            );

            if ($externalDriver->status !== ExternalDriver::STATUS_ACTIVE) {
                return response()->json([
                    'status' => false,
                    'message' => 'This external driver is not active.',
                ], 422);
            }

            /*
             * Registered partner identity is authoritative.
             * Do not trust client-supplied name/phone/email when an
             * ExternalDriver ID has been selected.
             */
            $data['name'] = $externalDriver->name;
            $data['phone'] = $externalDriver->phone;
            $data['email'] = $externalDriver->email;
        }

        $plainConfirmationToken = Str::random(64);

        DB::transaction(function () use (
            $manualBooking,
            $data,
            $plainConfirmationToken,
            $externalDriver
        ) {
            /*
             * External assignment and registered assignment are mutually
             * exclusive.
             */
            $manualBooking->assigned_driver_id = null;

            /*
             * A registered partner keeps a permanent relationship through
             * external_driver_id. One-off external drivers remain supported
             * with a null external_driver_id.
             */
            $manualBooking->external_driver_id =
                $externalDriver?->id;

            /*
             * Keep assignment-time snapshots even for registered partners.
             * Historical bookings therefore retain the identity/contact used
             * for that specific mission if the profile changes later.
             */
            $manualBooking->external_driver_name = $data['name'];
            $manualBooking->external_driver_phone = $data['phone'];
            $manualBooking->external_driver_email = $data['email'] ?? null;

            /*
             * Only the SHA-256 digest is persisted.
             */
            $manualBooking->confirmation_token = hash(
                'sha256',
                $plainConfirmationToken
            );
            /*
             * Assignment link lifetime:
             *
             * - minimum 48 hours from assignment
             * - if scheduled farther out, keep it valid through
             *   the mission end plus 24 hours
             */
            $minimumTokenExpiry = now()->addHours(48);

            $scheduledMissionEnd =
                $manualBooking->scheduled_return_at
                ?? $manualBooking->appointment_at
                ?? $manualBooking->scheduled_at;

            $scheduledTokenExpiry = $scheduledMissionEnd
                ? $scheduledMissionEnd->copy()->addHours(24)
                : null;

            $manualBooking->confirmation_token_expires_at =
                $scheduledTokenExpiry
                && $scheduledTokenExpiry->greaterThan(
                    $minimumTokenExpiry
                )
                    ? $scheduledTokenExpiry
                    : $minimumTokenExpiry;

            $manualBooking->status = ManualBooking::STATUS_ASSIGNED;
            $manualBooking->assigned_at = now();

            $manualBooking->accepted_at = null;
            $manualBooking->declined_at = null;
            $manualBooking->assignment_notified_at = null;

            $manualBooking->save();

            DispatchLog::create([
                'order_type' => 'manual_booking',
                'order_id' => $manualBooking->id,
                'driver_id' => null,
                'dispatcher_id' => auth()->id(),
                'action' => 'assigned_external',
                'notes' => $externalDriver
                    ? 'Registered external driver assigned: '.$data['name'].
                        ' (ExternalDriver #'.$externalDriver->id.')'
                    : 'One-off external driver assigned: '.$data['name'],
            ]);
        });

        /*
         * Deliver assignment after the database transaction commits.
         * Notification failure must not undo the assignment.
         */
        try {
            $assignmentUrl =
                rtrim(config('app.url'), '/') .
                '/manual-bookings/assignment/' .
                $plainConfirmationToken;

            $delivery = app(
                \App\Services\ManualBookingNotificationService::class
            )->sendAssignment(
                $manualBooking,
                $assignmentUrl,
                $manualBooking->external_driver_phone,
                $manualBooking->external_driver_email
            );

            if (
                ($delivery['sms_sent'] ?? false)
                || ($delivery['email_sent'] ?? false)
            ) {
                $manualBooking->assignment_notified_at = now();
                $manualBooking->save();
            }
        } catch (\Throwable $e) {
            \Log::error(
                'External manual booking assignment delivery failed',
                [
                    'manual_booking_id' => $manualBooking->id,
                    'error' => $e->getMessage(),
                ]
            );
        }

        /*
         * Return the plain token exactly once.
         * It is never stored in plaintext.
         */
        return response()->json([
            'status' => true,
            'message' => 'External driver assigned successfully',
            'data' => [
                'booking' => $manualBooking->fresh([
                    'driver',
                    'externalDriver',
                ]),
                'confirmation_token' => $plainConfirmationToken,
                'assignment_url' =>
                    rtrim(config('app.url'), '/') .
                    '/manual-bookings/assignment/' .
                    $plainConfirmationToken,
            ],
        ]);
    }

    public function createManualBooking(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // Legacy + V2
            'type' => 'required|in:ride,delivery,courier',
            'trip_type' => 'nullable|in:one_way,round_trip,wait_and_return',

            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:30',
            'customer_email' => 'nullable|email|max:255',

            'pickup_address' => 'required|string|max:1000',
            'dropoff_address' => 'required|string|max:1000',

            'pickup_lat' => 'nullable|numeric|between:-90,90',
            'pickup_lng' => 'nullable|numeric|between:-180,180',
            'dropoff_lat' => 'nullable|numeric|between:-90,90',
            'dropoff_lng' => 'nullable|numeric|between:-180,180',

            'fare' => 'nullable|numeric|min:0',

            /*
             * Customer / agency billing terms.
             * Defaults to NET 30 when omitted.
             */
            'payment_terms_days' => 'nullable|integer|min:0|max:365',

            'driver_pay' => 'nullable|numeric|min:0',
            'wait_rate' => 'nullable|numeric|min:0',

            'reference_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string',

            /*
             * Optional PO staging record.
             * The import is locked and consumed atomically below.
             */
            'manual_booking_import_id' =>
                'nullable|integer|exists:manual_booking_imports,id',

            'scheduled_at' => 'nullable|date',
            'appointment_at' => 'nullable|date',
            'scheduled_return_at' => 'nullable|date',

            /*
             * IANA timezone identifier for the pickup / mission.
             * Example: America/Chicago, America/New_York.
             */
            'timezone' => [
                'nullable',
                'string',
                'max:100',
                function ($attribute, $value, $fail) {
                    if (
                        !in_array(
                            $value,
                            timezone_identifiers_list(),
                            true
                        )
                    ) {
                        $fail(
                            'The timezone must be a valid IANA timezone.'
                        );
                    }
                },
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $tripType = $data['trip_type'] ?? 'one_way';

        /*
         * Cross-field scheduling validation.
         *
         * Manual Booking scheduling fields intentionally remain local
         * wall-clock values in storage. The separate IANA timezone tells
         * reminders/notifications how to interpret those values.
         *
         * Parse all comparisons explicitly in the booking timezone so
         * validation never depends on the server/PHP timezone.
         */
        $bookingTimezone =
            $data['timezone']
            ?? config('app.timezone');

        try {
            $scheduledAt = !empty($data['scheduled_at'])
                ? Carbon::parse(
                    $data['scheduled_at'],
                    $bookingTimezone
                )
                : null;

            $appointmentAt = !empty($data['appointment_at'])
                ? Carbon::parse(
                    $data['appointment_at'],
                    $bookingTimezone
                )
                : null;

            $scheduledReturnAt =
                !empty($data['scheduled_return_at'])
                    ? Carbon::parse(
                        $data['scheduled_return_at'],
                        $bookingTimezone
                    )
                    : null;
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => [
                    'scheduled_at' => [
                        'Unable to interpret booking schedule in the selected timezone.',
                    ],
                ],
            ], 422);
        }

        if (
            $scheduledAt &&
            $appointmentAt &&
            $appointmentAt->lt($scheduledAt)
        ) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => [
                    'appointment_at' => [
                        'Appointment time cannot be before pickup time.',
                    ],
                ],
            ], 422);
        }

        if (
            $scheduledAt &&
            $scheduledReturnAt &&
            $scheduledReturnAt->lt($scheduledAt)
        ) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => [
                    'scheduled_return_at' => [
                        'Return time cannot be before pickup time.',
                    ],
                ],
            ], 422);
        }

        if (
            $appointmentAt &&
            $scheduledReturnAt &&
            $scheduledReturnAt->lt($appointmentAt)
        ) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => [
                    'scheduled_return_at' => [
                        'Return time cannot be before appointment time.',
                    ],
                ],
            ], 422);
        }

        /*
         * A one-way ride must not accidentally retain a return time.
         */
        if ($tripType === 'one_way') {
            $data['scheduled_return_at'] = null;
        }

        $booking = DB::transaction(function () use ($data, $tripType) {
            $bookingImport = null;

            if (!empty($data['manual_booking_import_id'])) {
                $bookingImport = ManualBookingImport::query()
                    ->whereKey($data['manual_booking_import_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
                 * Only a reviewed staging import may create a booking.
                 * Once linked, the import can never create another one.
                 */
                if (
                    $bookingImport->status
                        !== ManualBookingImport::STATUS_PENDING_REVIEW
                    || $bookingImport->manual_booking_id !== null
                ) {
                    abort(
                        409,
                        'This PO import has already been processed or is not ready for booking creation.'
                    );
                }
            }

            do {
                $bookingId = 'MB-' . strtoupper(Str::random(6));
            } while (
                ManualBooking::where('booking_id', $bookingId)->exists()
            );

            $booking = ManualBooking::create([
                'booking_id' => $bookingId,

                'type' => $data['type'],
                'trip_type' => $tripType,

                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,

                'pickup_address' => $data['pickup_address'],
                'pickup_lat' => $data['pickup_lat'] ?? null,
                'pickup_lng' => $data['pickup_lng'] ?? null,

                'dropoff_address' => $data['dropoff_address'],
                'dropoff_lat' => $data['dropoff_lat'] ?? null,
                'dropoff_lng' => $data['dropoff_lng'] ?? null,

                'fare' => $data['fare'] ?? null,

                /*
                 * Customer billing starts independently from driver payout.
                 * No receivable is considered invoiced until an admin
                 * explicitly issues/records the invoice.
                 */
                'payment_terms_days' => $data['payment_terms_days'] ?? 30,
                'invoice_status' => ManualBooking::INVOICE_NOT_INVOICED,
                'customer_amount_received' => '0.00',

                'driver_pay' => $data['driver_pay'] ?? null,
                'wait_rate' => $data['wait_rate'] ?? null,

                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,

                'scheduled_at' => $data['scheduled_at'] ?? null,
                'appointment_at' => $data['appointment_at'] ?? null,
                'scheduled_return_at' => $data['scheduled_return_at'] ?? null,
                'timezone' => $data['timezone'] ?? null,

                'status' => ManualBooking::STATUS_PENDING,
                'payout_status' => ManualBooking::PAYOUT_NOT_PAYABLE,
            ]);

            DispatchLog::create([
                'order_type' => 'manual_booking',
                'order_id' => $booking->id,
                'dispatcher_id' => auth()->id(),
                'action' => 'created',
                'notes' => 'Manual Booking V2 created',
            ]);

            if ($bookingImport) {
                $bookingImport->update([
                    'status' =>
                        ManualBookingImport::STATUS_APPROVED,
                    'manual_booking_id' => $booking->id,
                    'reviewed_by' => auth()->id(),
                    'reviewed_at' => now(),
                ]);
            }

            return $booking;
        });

        return response()->json([
            'status' => true,
            'message' => 'Manual booking created successfully',
            'data' => $booking->fresh(['driver']),
        ]);
    }

    /**
     * Get all manual bookings
     */
    /**
     * Get all active (in-progress) orders for live tracking
     */
    public function getActiveOrders()
    {
        \Log::info('DISPATCH getActiveOrders HIT');
        $activeOrders = collect();

        // Active Rides
        $rides = Ride::whereIn('status', ['accepted', 'in_progress'])
            ->with(['driver.user', 'rider'])
            ->latest()
            ->get()
            ->map(function ($ride) {
                return [
                    'id' => $ride->id,
                    'order_id' => $ride->ride_custom_id ?? 'RID-' . str_pad($ride->id, 5, '0', STR_PAD_LEFT),
                    'type' => 'Ride',
                    'driver' => $ride->driver?->name ?? 'Unassigned',
                    'status' => $ride->status === 'accepted' ? 'En Route to Pickup' : 'In Trip',
                    'eta' => 'Dynamic', // Would need real-time logic
                    'dist' => 'Dynamic',
                    'dur' => 'Dynamic',
                    'fare' => '$' . number_format((float)($ride->total_fare ?? $ride->fare ?? 0), 2),
                ];
            });
        $activeOrders = $activeOrders->merge($rides);

        // Active Courier Orders
        $couriers = Order::whereIn('status', ['In Transit'])
            ->latest()
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'order_id' => 'PKG-' . str_pad($order->id, 5, '0', STR_PAD_LEFT),
                    'type' => 'Courier',
                    'driver' => $order->courier ?? 'Unassigned',
                    'status' => 'In Transit',
                    'eta' => 'Dynamic',
                    'dist' => 'Dynamic',
                    'dur' => 'Dynamic',
                    'fare' => '$' . number_format((float)($order->price ?? 0), 2),
                ];
            });
        $activeOrders = $activeOrders->merge($couriers);

        // Active Delivery Orders (Legacy/Other table if exists)
        if (class_exists(DeliveryOrder::class)) {
            $deliveries = DeliveryOrder::whereIn('status', ['accepted', 'preparing', 'on_the_way'])
                ->with(['driver'])
                ->latest()
                ->get()
                ->map(function ($order) {
                    return [
                        'id' => $order->id,
                        'order_id' => 'DEL-' . str_pad($order->id, 5, '0', STR_PAD_LEFT),
                        'type' => 'Delivery',
                        'driver' => $order->courier ?? 'Unassigned',
                        'status' => $order->status === 'on_the_way' ? 'Delivering' : 'At Vendor',
                        'eta' => 'Dynamic',
                        'dist' => 'Dynamic',
                        'dur' => 'Dynamic',
                        'fare' => '$' . number_format($order->total_price, 2),
                    ];
                });
            $activeOrders = $activeOrders->merge($deliveries);
        }

        return response()->json([
            'status' => true,
            'message' => 'Active orders fetched successfully',
            'data' => $activeOrders
        ]);
    }

    /**
     * Mark a Manual Booking customer/agency invoice as issued.
     *
     * Customer billing is completely independent from driver payout.
     */
    public function markManualBookingInvoiced(
        Request $request,
        ManualBooking $manualBooking
    ) {
        $data = $request->validate([
            'invoice_number' => 'nullable|string|max:100',
            'payment_terms_days' => 'nullable|integer|min:0|max:365',
        ]);

        try {
            $booking = DB::transaction(function () use (
                $manualBooking,
                $data
            ) {
                $booking = ManualBooking::query()
                    ->whereKey($manualBooking->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
                 * Idempotent replay.
                 *
                 * Once an invoice has been issued, this endpoint does
                 * not regenerate the invoice number or move its due date.
                 */
                if (
                    in_array($booking->invoice_status, [
                        ManualBooking::INVOICE_OUTSTANDING,
                        ManualBooking::INVOICE_PARTIALLY_PAID,
                        ManualBooking::INVOICE_PAID,
                    ], true)
                    && $booking->invoiced_at !== null
                ) {
                    return $booking;
                }

                if (
                    $booking->invoice_status === ManualBooking::INVOICE_VOID
                ) {
                    throw new \RuntimeException(
                        'A void invoice cannot be issued again.'
                    );
                }

                if ($booking->fare === null) {
                    throw new \RuntimeException(
                        'Customer fare is required before invoicing.'
                    );
                }

                if (bccomp((string) $booking->fare, '0.00', 2) <= 0) {
                    throw new \RuntimeException(
                        'Customer fare must be greater than zero before invoicing.'
                    );
                }

                $terms = array_key_exists(
                    'payment_terms_days',
                    $data
                )
                    ? (int) $data['payment_terms_days']
                    : (int) ($booking->payment_terms_days ?? 30);

                $invoicedAt = now();

                $invoiceNumber =
                    !empty($data['invoice_number'])
                        ? trim($data['invoice_number'])
                        : 'INV-' . $booking->booking_id;

                /*
                 * Protect against accidentally assigning the same invoice
                 * number to two different Manual Bookings.
                 */
                $duplicateInvoice = ManualBooking::query()
                    ->where('invoice_number', $invoiceNumber)
                    ->whereKeyNot($booking->id)
                    ->exists();

                if ($duplicateInvoice) {
                    throw new \RuntimeException(
                        'Invoice number is already assigned to another booking.'
                    );
                }

                $booking->payment_terms_days = $terms;
                $booking->invoice_number = $invoiceNumber;
                $booking->invoiced_at = $invoicedAt;
                $booking->payment_due_at =
                    $invoicedAt->copy()->addDays($terms);

                /*
                 * Normally no payment exists before invoicing.
                 * If a legitimate prepayment was already recorded later
                 * through the ledger, preserve the correct billing state.
                 */
                $received = (string) (
                    $booking->customer_amount_received ?? '0.00'
                );

                if (bccomp($received, (string) $booking->fare, 2) >= 0) {
                    $booking->invoice_status =
                        ManualBooking::INVOICE_PAID;

                    $booking->customer_paid_at =
                        $booking->customer_paid_at ?? now();
                } elseif (bccomp($received, '0.00', 2) > 0) {
                    $booking->invoice_status =
                        ManualBooking::INVOICE_PARTIALLY_PAID;
                } else {
                    $booking->invoice_status =
                        ManualBooking::INVOICE_OUTSTANDING;
                }

                $booking->save();

                DispatchLog::create([
                    'order_type' => 'manual_booking',
                    'order_id' => $booking->id,
                    'dispatcher_id' => auth()->id(),
                    'action' => 'invoiced',
                    'notes' =>
                        'Invoice ' .
                        $booking->invoice_number .
                        ' issued; terms NET ' .
                        $booking->payment_terms_days .
                        '; due ' .
                        $booking->payment_due_at->toDateTimeString(),
                ]);

                return $booking;
            });

            return response()->json([
                'status' => true,
                'message' => 'Manual booking invoice issued successfully',
                'data' => $booking->fresh(['driver']),
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 409);
        }
    }


    /**
     * Record a customer/agency payment against a Manual Booking invoice.
     *
     * This Accounts Receivable flow is completely independent
     * from driver payout and cashout.
     */
    public function recordManualBookingPayment(
        Request $request,
        ManualBooking $manualBooking
    ) {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'nullable|string|max:50',
            'payment_reference' => 'nullable|string|max:191',
            'received_at' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'idempotency_key' => 'nullable|string|max:191',
        ]);

        try {
            $result = DB::transaction(function () use (
                $manualBooking,
                $data
            ) {
                $booking = ManualBooking::query()
                    ->whereKey($manualBooking->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    $booking->invoice_status ===
                    ManualBooking::INVOICE_NOT_INVOICED
                    || $booking->invoiced_at === null
                ) {
                    throw new \RuntimeException(
                        'Invoice must be issued before recording payment.'
                    );
                }

                if (
                    $booking->invoice_status ===
                    ManualBooking::INVOICE_VOID
                ) {
                    throw new \RuntimeException(
                        'Cannot record payment against a void invoice.'
                    );
                }

                if ($booking->fare === null) {
                    throw new \RuntimeException(
                        'Customer fare is missing.'
                    );
                }

                $amount = number_format(
                    (float) $data['amount'],
                    2,
                    '.',
                    ''
                );

                /*
                 * Optional request idempotency.
                 * Future ACH/webhook/import integrations can send
                 * the same stable key safely.
                 */
                $idempotencyKey =
                    !empty($data['idempotency_key'])
                        ? trim($data['idempotency_key'])
                        : null;

                if ($idempotencyKey !== null) {
                    $existing = \App\Models\ManualBookingPayment::query()
                        ->where(
                            'idempotency_key',
                            $idempotencyKey
                        )
                        ->first();

                    if ($existing) {
                        if (
                            (int) $existing->manual_booking_id !==
                            (int) $booking->id
                            ||
                            bccomp(
                                (string) $existing->amount,
                                $amount,
                                2
                            ) !== 0
                        ) {
                            throw new \RuntimeException(
                                'Idempotency key is already used by a different payment.'
                            );
                        }

                        return [
                            'booking' => $booking,
                            'payment' => $existing,
                            'replayed' => true,
                        ];
                    }
                }

                $alreadyReceived = (string) (
                    $booking->customer_amount_received ?? '0.00'
                );

                $fare = (string) $booking->fare;

                $remaining = bcsub(
                    $fare,
                    $alreadyReceived,
                    2
                );

                if (bccomp($remaining, '0.00', 2) <= 0) {
                    throw new \RuntimeException(
                        'Invoice is already fully paid.'
                    );
                }

                /*
                 * For now, do not silently create customer credits
                 * or overpayments. Exact/partial payments only.
                 */
                if (bccomp($amount, $remaining, 2) > 0) {
                    throw new \RuntimeException(
                        'Payment exceeds the outstanding invoice balance.'
                    );
                }

                $payment =
                    \App\Models\ManualBookingPayment::create([
                        'manual_booking_id' => $booking->id,
                        'amount' => $amount,
                        'currency' => 'USD',
                        'payment_method' =>
                            $data['payment_method'] ?? null,
                        'payment_reference' =>
                            $data['payment_reference'] ?? null,
                        'received_at' =>
                            !empty($data['received_at'])
                                ? \Carbon\Carbon::parse(
                                    $data['received_at']
                                )
                                : now(),
                        'recorded_by' => auth()->id(),
                        'notes' => $data['notes'] ?? null,
                        'idempotency_key' =>
                            $idempotencyKey,
                    ]);

                $newReceived = bcadd(
                    $alreadyReceived,
                    $amount,
                    2
                );

                $booking->customer_amount_received =
                    $newReceived;

                if (bccomp($newReceived, $fare, 2) >= 0) {
                    $booking->invoice_status =
                        ManualBooking::INVOICE_PAID;

                    $booking->customer_paid_at =
                        $payment->received_at;
                } else {
                    $booking->invoice_status =
                        ManualBooking::INVOICE_PARTIALLY_PAID;

                    $booking->customer_paid_at = null;
                }

                $booking->save();

                DispatchLog::create([
                    'order_type' => 'manual_booking',
                    'order_id' => $booking->id,
                    'dispatcher_id' => auth()->id(),
                    'action' => 'customer_payment',
                    'notes' =>
                        'Customer payment received: $' .
                        $amount .
                        '; total received: $' .
                        $newReceived .
                        '; invoice: ' .
                        ($booking->invoice_number ?? 'N/A'),
                ]);

                return [
                    'booking' => $booking,
                    'payment' => $payment,
                    'replayed' => false,
                ];
            });

            $booking = $result['booking']->fresh(['driver']);

            $balanceDue = bcsub(
                (string) ($booking->fare ?? '0.00'),
                (string) (
                    $booking->customer_amount_received ?? '0.00'
                ),
                2
            );

            return response()->json([
                'status' => true,
                'message' => $result['replayed']
                    ? 'Payment already recorded'
                    : 'Customer payment recorded successfully',
                'replayed' => $result['replayed'],
                'data' => [
                    'booking' => $booking,
                    'payment' => $result['payment'],
                    'balance_due' => $balanceDue,
                ],
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 409);
        }
    }


    public function approveManualBooking(
        Request $request,
        ManualBooking $manualBooking
    ) {
        $data = $request->validate([
            'driver_pay' => 'nullable|numeric|min:0.01',
            'admin_review_notes' => 'nullable|string|max:2000',
        ]);

        try {
            $result = DB::transaction(function () use (
                $manualBooking,
                $data
            ) {
                $booking = ManualBooking::query()
                    ->whereKey($manualBooking->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
                 * Fully idempotent replay.
                 *
                 * A second approval request must never create another
                 * wallet earning or another approval log.
                 */
                if (
                    $booking->status === ManualBooking::STATUS_APPROVED &&
                    $booking->admin_approved_at !== null
                ) {
                    return $booking->fresh('driver');
                }

                if (
                    $booking->status !==
                    ManualBooking::STATUS_PENDING_ADMIN_APPROVAL
                ) {
                    abort(
                        409,
                        'This booking is not awaiting admin approval.'
                    );
                }

                if (array_key_exists('driver_pay', $data)) {
                    $booking->driver_pay = number_format(
                        (float) $data['driver_pay'],
                        2,
                        '.',
                        ''
                    );
                }

                if (array_key_exists('admin_review_notes', $data)) {
                    $booking->admin_review_notes =
                        $data['admin_review_notes'];
                }

                /*
                 * Final driver compensation snapshot.
                 *
                 * driver_pay is the admin-approved base compensation.
                 * wait_amount was calculated server-side when END WAIT
                 * occurred. The final payable amount is their sum.
                 *
                 * Legacy bookings without a calculated wait amount keep
                 * the approved driver_pay as their final total.
                 */
                $approvedBasePay = number_format(
                    (float) $booking->driver_pay,
                    2,
                    '.',
                    ''
                );

                $approvedWaitAmount =
                    $booking->wait_amount !== null
                        ? number_format(
                            (float) $booking->wait_amount,
                            2,
                            '.',
                            ''
                        )
                        : '0.00';

                $booking->driver_total_pay = bcadd(
                    $approvedBasePay,
                    $approvedWaitAmount,
                    2
                );

                /*
                 * Registered T-Ride driver:
                 * post approved earnings to the authoritative driver
                 * earnings wallet.
                 */
                if ($booking->assigned_driver_id !== null) {
                    $driver = Driver::with('user')
                        ->find($booking->assigned_driver_id);

                    if (! $driver) {
                        abort(422, 'Assigned driver no longer exists.');
                    }

                    if (! $driver->user) {
                        abort(
                            422,
                            'Assigned driver has no linked user account.'
                        );
                    }

                    $amount = number_format(
                        (float) $booking->driver_total_pay,
                        2,
                        '.',
                        ''
                    );

                    if (bccomp($amount, '0.00', 2) <= 0) {
                        abort(
                            422,
                            'Driver pay must be greater than zero before approval.'
                        );
                    }

                    $walletAccount = app(
                        \App\Services\Payments\DriverWalletAccountService::class
                    )->resolveOrCreate($driver->user);

                    $idempotencyKey =
                        'manual_booking:' .
                        $booking->id .
                        ':driver_earning';

                    app(
                        \App\Services\Payments\DriverEarningService::class
                    )->creditEarning(
                        account: $walletAccount,
                        amount: $amount,
                        sourceType: 'manual_booking',
                        sourceId: (string) $booking->id,
                        idempotencyKey: $idempotencyKey,
                        description:
                            'Manual booking earnings - ' .
                            $booking->booking_id,
                        metadata: [
                            'manual_booking_id' => $booking->id,
                            'booking_id' => $booking->booking_id,
                            'driver_id' => $driver->id,
                            'approved_by' => auth()->id(),
                        ],
                    );

                    $booking->earnings_posted_at =
                        $booking->earnings_posted_at ?? now();

                    $booking->payout_status =
                        ManualBooking::PAYOUT_POSTED;
                } else {
                    /*
                     * External drivers are deliberately excluded from
                     * the registered-driver wallet/cashout pipeline.
                     */
                    if (blank($booking->external_driver_name)) {
                        abort(
                            422,
                            'Booking has no assigned driver.'
                        );
                    }

                    $booking->payout_status =
                        ManualBooking::PAYOUT_PAYABLE;
                }

                $booking->status = ManualBooking::STATUS_APPROVED;
                $booking->admin_approved_at = now();
                $booking->admin_approved_by = auth()->id();
                $booking->save();

                DispatchLog::create([
                    'order_type' => 'manual_booking',
                    'order_id' => $booking->id,
                    'driver_id' => $booking->assigned_driver_id,
                    'dispatcher_id' => auth()->id(),
                    'action' => 'admin_approved',
                    'notes' => $booking->assigned_driver_id !== null
                        ? 'Manual booking approved; driver earnings posted'
                        : 'Manual booking approved; external driver payment pending',
                ]);

                return $booking->fresh('driver');
            });

            return response()->json([
                'status' => true,
                'message' => 'Manual booking approved successfully.',
                'data' => $result,
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        }
    }


    public function payExternalManualBooking(
        Request $request,
        ManualBooking $manualBooking
    ) {
        $data = $request->validate([
            'method' =>
                'nullable|string|in:standard,instant',
        ]);

        try {
            $booking = ManualBooking::query()
                ->whereKey($manualBooking->id)
                ->firstOrFail();

            if (
                $booking->status !==
                ManualBooking::STATUS_APPROVED
            ) {
                return response()->json([
                    'status' => false,
                    'message' =>
                        'Only approved manual bookings can be paid.',
                ], 409);
            }

            if ($booking->assigned_driver_id !== null) {
                return response()->json([
                    'status' => false,
                    'message' =>
                        'Registered drivers use the wallet/cashout pipeline.',
                ], 409);
            }

            if (! $booking->external_driver_id) {
                return response()->json([
                    'status' => false,
                    'message' =>
                        'This booking has no external driver identity.',
                ], 422);
            }

            /*
             * PAYOUT_POSTED is deliberately allowed here.
             *
             * The settlement service treats it as an idempotent
             * replay and returns the already persisted settlement.
             */
            if (
                ! in_array(
                    $booking->payout_status,
                    [
                        ManualBooking::PAYOUT_PAYABLE,
                        ManualBooking::PAYOUT_POSTED,
                    ],
                    true
                )
            ) {
                return response()->json([
                    'status' => false,
                    'message' =>
                        'External-driver payment is not payable.',
                ], 409);
            }

            $settlement = app(
                \App\Services\Payments\ExternalDriverSettlementService::class
            )->settle(
                $booking,
                $data['method'] ?? 'standard'
            );

            return response()->json([
                'status' => true,
                'message' =>
                    $settlement->status ===
                    \App\Models\ExternalDriverSettlement::STATUS_POSTED
                        ? 'External driver payment posted successfully.'
                        : 'External driver payment processing.',
                'data' => [
                    'settlement_id' =>
                        $settlement->id,

                    'manual_booking_id' =>
                        $settlement->manual_booking_id,

                    'external_driver_id' =>
                        $settlement->external_driver_id,

                    'amount' =>
                        $settlement->amount,

                    'currency' =>
                        $settlement->currency,

                    'payout_method' =>
                        $settlement->payout_method,

                    'settlement_status' =>
                        $settlement->status,

                    'stripe_transfer_id' =>
                        $settlement->stripe_transfer_id,

                    'stripe_payout_id' =>
                        $settlement->stripe_payout_id,

                    'posted_at' =>
                        $settlement->posted_at,

                    'booking_payout_status' =>
                        $booking->fresh()->payout_status,
                ],
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 409);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to process external driver payment.',
            ], 500);
        }
    }


    public function updateManualBooking(
        Request $request,
        ManualBooking $manualBooking
    ) {
        /*
         * Administrative correction only.
         *
         * Workflow, assignment, approval, payout and operational timestamps
         * are intentionally NOT editable through this endpoint.
         */
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:ride,delivery,courier',
            'trip_type' => 'nullable|in:one_way,round_trip,wait_and_return',

            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:30',
            'customer_email' => 'nullable|email|max:255',

            'pickup_address' => 'required|string|max:1000',
            'dropoff_address' => 'required|string|max:1000',

            'pickup_lat' => 'nullable|numeric|between:-90,90',
            'pickup_lng' => 'nullable|numeric|between:-180,180',
            'dropoff_lat' => 'nullable|numeric|between:-90,90',
            'dropoff_lng' => 'nullable|numeric|between:-180,180',

            'fare' => 'nullable|numeric|min:0',
            'payment_terms_days' => 'nullable|integer|min:0|max:365',

            'driver_pay' => 'nullable|numeric|min:0',
            'wait_rate' => 'nullable|numeric|min:0',

            'reference_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string',

            'scheduled_at' => 'nullable|date',
            'appointment_at' => 'nullable|date',
            'scheduled_return_at' => 'nullable|date',

            'timezone' => [
                'nullable',
                'string',
                'max:100',
                function ($attribute, $value, $fail) {
                    if (
                        !in_array(
                            $value,
                            timezone_identifiers_list(),
                            true
                        )
                    ) {
                        $fail(
                            'The timezone must be a valid IANA timezone.'
                        );
                    }
                },
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $tripType = $data['trip_type'] ?? 'one_way';

        /*
         * Preserve the Manual Booking wall-clock contract:
         * values remain local wall-clock values and timezone remains separate.
         */
        $bookingTimezone =
            $data['timezone']
            ?? $manualBooking->timezone
            ?? config('app.timezone');

        try {
            $scheduledAt = !empty($data['scheduled_at'])
                ? Carbon::parse(
                    $data['scheduled_at'],
                    $bookingTimezone
                )
                : null;

            $appointmentAt = !empty($data['appointment_at'])
                ? Carbon::parse(
                    $data['appointment_at'],
                    $bookingTimezone
                )
                : null;

            $scheduledReturnAt =
                !empty($data['scheduled_return_at'])
                    ? Carbon::parse(
                        $data['scheduled_return_at'],
                        $bookingTimezone
                    )
                    : null;
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => [
                    'scheduled_at' => [
                        'Unable to interpret booking schedule in the selected timezone.',
                    ],
                ],
            ], 422);
        }

        if (
            $scheduledAt &&
            $appointmentAt &&
            $appointmentAt->lt($scheduledAt)
        ) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => [
                    'appointment_at' => [
                        'Appointment time cannot be before pickup time.',
                    ],
                ],
            ], 422);
        }

        if (
            $scheduledAt &&
            $scheduledReturnAt &&
            $scheduledReturnAt->lt($scheduledAt)
        ) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => [
                    'scheduled_return_at' => [
                        'Return time cannot be before pickup time.',
                    ],
                ],
            ], 422);
        }

        if (
            $appointmentAt &&
            $scheduledReturnAt &&
            $scheduledReturnAt->lt($appointmentAt)
        ) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => [
                    'scheduled_return_at' => [
                        'Return time cannot be before appointment time.',
                    ],
                ],
            ], 422);
        }

        if ($tripType === 'one_way') {
            $data['scheduled_return_at'] = null;
        }

        $booking = DB::transaction(function () use (
            $manualBooking,
            $data,
            $tripType
        ) {
            /*
             * Lock again inside the transaction so an operational status
             * transition cannot race an administrative edit.
             */
            $booking = ManualBooking::query()
                ->whereKey($manualBooking->id)
                ->lockForUpdate()
                ->firstOrFail();

            $booking->update([
                'type' => $data['type'],
                'trip_type' => $tripType,

                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,

                'pickup_address' => $data['pickup_address'],
                'pickup_lat' => $data['pickup_lat'] ?? null,
                'pickup_lng' => $data['pickup_lng'] ?? null,

                'dropoff_address' => $data['dropoff_address'],
                'dropoff_lat' => $data['dropoff_lat'] ?? null,
                'dropoff_lng' => $data['dropoff_lng'] ?? null,

                'fare' => $data['fare'] ?? null,

                'payment_terms_days' =>
                    $data['payment_terms_days']
                    ?? $booking->payment_terms_days
                    ?? 30,

                'driver_pay' => $data['driver_pay'] ?? null,
                'wait_rate' => $data['wait_rate'] ?? null,

                'reference_number' =>
                    $data['reference_number'] ?? null,

                'notes' => $data['notes'] ?? null,

                'scheduled_at' => $data['scheduled_at'] ?? null,
                'appointment_at' => $data['appointment_at'] ?? null,
                'scheduled_return_at' =>
                    $data['scheduled_return_at'] ?? null,

                'timezone' => $data['timezone'] ?? null,
            ]);

            DispatchLog::create([
                'order_type' => 'manual_booking',
                'order_id' => $booking->id,
                'dispatcher_id' => auth()->id(),
                'action' => 'updated',
                'notes' => 'Manual Booking V2 edited by administrator',
            ]);

            return $booking;
        });

        return response()->json([
            'status' => true,
            'message' => 'Manual booking updated successfully',
            'data' => $booking->fresh(['driver']),
        ]);
    }


    public function deleteManualBooking(
        Request $request,
        ManualBooking $manualBooking
    ) {
        /*
         * Permanent administrative deletion.
         *
         * Never silently destroy financial history. Both
         * manual_booking_payments and external_driver_settlements have
         * ON DELETE CASCADE foreign keys, so explicitly block deletion
         * whenever financial records already exist.
         */
        $paymentExists = DB::table('manual_booking_payments')
            ->where('manual_booking_id', $manualBooking->id)
            ->exists();

        $settlementExists = DB::table('external_driver_settlements')
            ->where('manual_booking_id', $manualBooking->id)
            ->exists();

        if ($paymentExists || $settlementExists) {
            return response()->json([
                'status' => false,
                'message' =>
                    'This booking cannot be deleted because financial records already exist. '
                    .'Preserve the booking for accounting history.',
            ], 409);
        }

        $bookingId = $manualBooking->id;
        $bookingCode = $manualBooking->booking_id;

        DB::transaction(function () use (
            $manualBooking,
            $bookingId,
            $bookingCode
        ) {
            /*
             * Preserve an administrative audit entry independently of
             * the ManualBooking record. DispatchLog uses order_type/order_id
             * rather than a ManualBooking foreign key.
             */
            DispatchLog::create([
                'order_type' => 'manual_booking',
                'order_id' => $bookingId,
                'dispatcher_id' => auth()->id(),
                'action' => 'deleted',
                'notes' =>
                    'Manual Booking deleted by administrator: '
                    .$bookingCode,
            ]);

            /*
             * If this booking was created from an imported PO, capture the
             * import before deleting the booking. The FK otherwise performs
             * SET NULL and leaves an orphaned import which blocks the same
             * PO from being imported again.
             */
            $bookingImport = DB::table('manual_booking_imports')
                ->where('manual_booking_id', $bookingId)
                ->first();

            $manualBooking->delete();

            if ($bookingImport) {
                /*
                 * Remove the database import record so its SHA/reference can
                 * no longer block a legitimate re-import after an admin
                 * permanently deleted the booking.
                 */
                DB::table('manual_booking_imports')
                    ->where('id', $bookingImport->id)
                    ->delete();

                /*
                 * Physical PO cleanup is intentionally performed only for
                 * the exact import that belonged to this booking.
                 */
                if (!empty($bookingImport->stored_path)) {
                    try {
                        \Illuminate\Support\Facades\Storage::disk('local')
                            ->delete($bookingImport->stored_path);
                    } catch (\Throwable $e) {
                        \Log::warning(
                            'Manual Booking deleted but imported PO file cleanup failed.',
                            [
                                'manual_booking_id' => $bookingId,
                                'manual_booking_import_id' => $bookingImport->id,
                                'stored_path' => $bookingImport->stored_path,
                                'error' => $e->getMessage(),
                            ]
                        );
                    }
                }
            }
        });

        return response()->json([
            'status' => true,
            'message' => 'Manual booking deleted successfully',
            'data' => [
                'id' => $bookingId,
                'booking_id' => $bookingCode,
            ],
        ]);
    }


    public function getManualBookings(Request $request)
    {
        $query = ManualBooking::with('driver')->latest();

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $bookings = $query->paginate(20);

        return response()->json([
            'status' => true,
            'message' => 'Manual bookings fetched successfully',
            'data' => $bookings
        ]);
    }

    public function autoAssign(Request $request)
    {
        $lock = \Illuminate\Support\Facades\Cache::lock(
            't_ride:auto_dispatch:engine',
            120
        );

        if (!$lock->get()) {
            return response()->json([
                'status' => true,
                'message' => 'Auto-dispatch already running; concurrent invocation skipped.',
                'data' => [
                    'skipped_concurrent_run' => true,
                ],
            ]);
        }

        try {
            return $this->runAutoAssignEngine($request);
        } finally {
            optional($lock)->release();
        }
    }

    private function runAutoAssignEngine(Request $request)
    {
        $settings = DispatchSetting::current();

        $dryRun = (bool) $request->boolean('dry_run', false);
        $targetOrderType = $request->input('order_type');
        $targetOrderId = $request->input('order_id');

        // A preview must never expire offers. Targeted runs only expire
        // stale offers for their own order.
        if (!$dryRun) {
            $timeoutSeconds = max(5, (int) ($settings->accept_timeout_seconds ?? 30));
            $expired = DispatchAttempt::where('status', 'pending')
                ->where('created_at', '<=', now()->subSeconds($timeoutSeconds));

            if ($targetOrderType && $targetOrderId) {
                $expired->where('order_type', $targetOrderType)
                    ->where('order_id', $targetOrderId);
            }

            $expired->update([
                'status' => 'timeout',
                'cooldown_until' => now()->addSeconds((int) ($settings->driver_reject_cooldown_seconds ?? 300)),
                'updated_at' => now(),
            ]);
        }

        if (!$settings->auto_dispatch_enabled || $settings->emergency_stop) {
            return response()->json([
                'status' => false,
                'message' => 'Auto-dispatch is paused or emergency stop is active.',
                'data' => [
                    'auto_dispatch_enabled' => $settings->auto_dispatch_enabled,
                    'emergency_stop' => $settings->emergency_stop,
                ],
            ], 409);
        }

        $pendingResponse = $this->getPendingOrders()->getData(true);
        $driverResponse = $this->getAvailableDrivers()->getData(true);

        $orders = collect($pendingResponse['data'] ?? []);

        // Optional targeted dispatch.
        //
        // A targeted order has just become dispatchable now
        // (for example a food order moving to "preparing").
        // Its original created_at age must NOT make it stale.
        if ($targetOrderType && $targetOrderId) {
            $orders = $orders
                ->filter(function ($order) use ($targetOrderType, $targetOrderId) {
                    return (string) ($order['source_type'] ?? '') === (string) $targetOrderType
                        && (int) ($order['source_id'] ?? 0) === (int) $targetOrderId;
                })
                ->values();
        } else {
            // Normal batch dispatch still respects stale-order protection.
            $orders = $orders
                ->filter(function ($order) use ($settings) {
                    return (int) ($order['wait_minutes'] ?? 0)
                        <= (int) $settings->stale_order_minutes;
                })
                ->take(max(1, (int) $settings->driver_batch_size))
                ->values();
        }

        $drivers = collect($driverResponse['data'] ?? [])
            ->filter(function ($driver) {
                $lat = (float) ($driver['current_lat'] ?? $driver['lat'] ?? 0);
                $lng = (float) ($driver['current_lng'] ?? $driver['lng'] ?? 0);
                return $lat !== 0.0 && $lng !== 0.0;
            })
            ->values();

        $results = [];

        foreach ($orders as $order) {
            $best = $this->bestDispatchDriverForOrder($order, $drivers, $settings);

            if (!$best) {
                $results[] = [
                    'order_id' => $order['order_id'] ?? null,
                    'source_type' => $order['source_type'] ?? null,
                    'source_id' => $order['source_id'] ?? null,
                    'assigned' => false,
                    'message' => 'No eligible driver found inside dispatch radius.',
                ];
                continue;
            }

            if ($dryRun) {
                $results[] = [
                    'order_id' => $order['order_id'] ?? null,
                    'source_type' => $order['source_type'] ?? null,
                    'source_id' => $order['source_id'] ?? null,
                    'assigned' => false,
                    'dry_run' => true,
                    'best_driver_id' => $best['id'],
                    'best_driver_name' => $best['name'] ?? 'Driver',
                    'distance_miles' => round($best['distance_miles'], 2),
                    'score' => round($best['dispatch_score'], 2),
                ];
                continue;
            }

            $existingPendingAttempt = DispatchAttempt::where('order_type', $order['source_type'])
                ->where('order_id', $order['source_id'])
                ->where('status', 'pending')
                ->first();

            if ($existingPendingAttempt) {
                $results[] = [
                    'order_id' => $order['order_id'] ?? null,
                    'source_type' => $order['source_type'] ?? null,
                    'source_id' => $order['source_id'] ?? null,
                    'assigned' => false,
                    'offer_created' => false,
                    'existing_attempt_id' => $existingPendingAttempt->id,
                    'best_driver_id' => $best['id'],
                    'best_driver_name' => $best['name'] ?? 'Driver',
                    'distance_miles' => round($best['distance_miles'], 2),
                    'score' => round($best['dispatch_score'], 2),
                    'message' => 'Pending dispatch offer already exists for this driver.',
                ];
                continue;
            }

            $attemptCount = DispatchAttempt::where('order_type', $order['source_type'])
                ->where('order_id', $order['source_id'])
                ->count();

            $attempt = DispatchAttempt::create([
                'order_type' => $order['source_type'],
                'order_id' => $order['source_id'],
                'driver_id' => $best['id'],
                'attempt_number' => $attemptCount + 1,
                'status' => 'pending',
            ]);

            try {
                $driverModel = Driver::with('user')->find($best['id']);
                $token = optional(optional($driverModel)->user)->fcm_token;

                if ($token) {
                    \Log::info('Beast dispatch FCM sending', [
                        'attempt_id' => $attempt->id,
                        'order_type' => $order['source_type'],
                        'order_id' => $order['source_id'],
                        'driver_id' => $best['id'],
                    ]);

                    \Log::info('TRIDE FCM ORDER DEBUG', [
                        'order' => $order,
                        'best' => $best,
                    ]);

                    app(\App\Services\FcmNotificationService::class)->sendToToken(
                        $token,
                        'New ride request',
                        'You have a new dispatch request.',
                        [
                            'type' => 'ride_request',
                            'attempt_id' => (string) $attempt->id,
                            'order_type' => (string) $order['source_type'],
                            'order_id' => (string) $order['source_id'],
                            'ride_id' => (string) $order['source_id'],
                            'status' => 'pending',

                            // Driver native notification details
                            'pickup_address' => (string) ($order['pickup_address'] ?? $order['pickup'] ?? ''),

                            'has_stop' => !empty($order['has_stop']) ? '1' : '0',
                            'stop_address' => (string) ($order['stop_address'] ?? ''),
                            'stop_lat' => (string) ($order['stop_lat'] ?? ''),
                            'stop_lng' => (string) ($order['stop_lng'] ?? ''),

                            'dropoff_address' => (string) ($order['dropoff_address'] ?? $order['dropoff'] ?? $order['destination_address'] ?? ''),
                            'estimated_fare' => (string) ($order['estimated_fare'] ?? $order['fare'] ?? ''),
                            'distance_miles' => (string) ($order['distance_miles'] ?? $order['distance'] ?? ''),
                            'duration_minutes' => (string) ($order['duration_minutes'] ?? $order['estimated_duration'] ?? ''),
                        ]
                    );
                } else {
                    \Log::warning('Beast dispatch FCM skipped: no token', [
                        'driver_id' => $best['id'],
                    ]);
                }
            } catch (\Throwable $e) {
                \Log::error('Beast dispatch FCM failed', [
                    'driver_id' => $best['id'],
                    'order_type' => $order['source_type'],
                    'order_id' => $order['source_id'],
                    'error' => $e->getMessage(),
                ]);
            }

            // Beast dispatch: do NOT assign the ride to the driver yet.
            // We only create a pending offer. The ride becomes accepted/assigned
            // only when the driver accepts in AppDriverController::respondToRide().
            $results[] = [
                'order_id' => $order['order_id'] ?? null,
                'source_type' => $order['source_type'] ?? null,
                'source_id' => $order['source_id'] ?? null,
                'assigned' => false,
                'offer_created' => true,
                'best_driver_id' => $best['id'],
                'best_driver_name' => $best['name'] ?? 'Driver',
                'distance_miles' => round($best['distance_miles'], 2),
                'score' => round($best['dispatch_score'], 2),
                'message' => 'Dispatch offer created. Waiting for driver acceptance.',
            ];
        }

        return response()->json([
            'status' => true,
            'message' => $dryRun ? 'Auto-dispatch dry run completed.' : 'Auto-dispatch completed.',
            'data' => [
                'settings' => $settings->fresh(),
                'orders_checked' => $orders->count(),
                'drivers_checked' => $drivers->count(),
                'results' => $results,
            ],
        ]);
    }

    private function bestDispatchDriverForOrder($order, $drivers, $settings): ?array
    {
        $pickupLat = (float) ($order['pickup_lat'] ?? $order['lat'] ?? 0);
        $pickupLng = (float) ($order['pickup_lng'] ?? $order['lng'] ?? 0);

        if ($pickupLat === 0.0 || $pickupLng === 0.0) {
            return null;
        }

        $maxRadius = max(1, (float) $settings->max_search_radius_miles);
        $orderType = strtolower((string) ($order['type'] ?? ''));
        $dispatchMode = $settings->dispatch_mode ?: 'balanced';

        $candidates = [];

        foreach ($drivers as $driver) {
            $driver = (array) $driver;

            $lat = (float) ($driver['current_lat'] ?? $driver['lat'] ?? 0);
            $lng = (float) ($driver['current_lng'] ?? $driver['lng'] ?? 0);

            if ($lat === 0.0 || $lng === 0.0) {
                continue;
            }

            $distanceMiles = $this->dispatchMilesBetween($lat, $lng, $pickupLat, $pickupLng);

            if ($distanceMiles > $maxRadius) {
                continue;
            }

            $requiredProduct = $this->requiredProductForOrder($order);
            $eligibleProducts = $driver['eligible_products'] ?? [];

            if (is_string($eligibleProducts)) {
                $decodedProducts = json_decode($eligibleProducts, true);
                $eligibleProducts = is_array($decodedProducts) ? $decodedProducts : [];
            }

            if ($requiredProduct && !$this->driverCanServeProduct($eligibleProducts, $requiredProduct, $driver)) {
                continue;
            }

            $attemptsForThisDriver = DispatchAttempt::where('order_type', $order['source_type'] ?? $order['type'] ?? 'ride')
                ->where('order_id', $order['source_id'] ?? $order['id'] ?? 0)
                ->where('driver_id', $driver['id'])
                ->count();

            if ($attemptsForThisDriver >= (int) $settings->max_retry_attempts) {
                continue;
            }

            // Do not send another offer to a driver who already has a pending offer
            // for an order that is still active/searching.
            $currentOrderType = $order['source_type'] ?? $order['type'] ?? 'ride';

            $driverHasPendingActiveOffer = DispatchAttempt::where('driver_id', $driver['id'])
                ->where('order_type', $currentOrderType)
                ->where('status', 'pending')
                ->whereHas('ride', function ($q) {
                    $q->whereIn('status', ['searching', 'accepted', 'arrived', 'started', 'in_progress']);
                })
                ->exists();

            if ($driverHasPendingActiveOffer) {
                continue;
            }

            $cooldownActive = DispatchAttempt::where('order_type', $order['source_type'] ?? $order['type'] ?? 'ride')
                ->where('order_id', $order['source_id'] ?? $order['id'] ?? 0)
                ->where('driver_id', $driver['id'])
                ->whereIn('status', ['rejected', 'timeout'])
                ->whereNotNull('cooldown_until')
                ->where('cooldown_until', '>', now())
                ->exists();

            if ($cooldownActive) {
                continue;
            }

            $rating = min(5, (float) ($driver['rating'] ?? 0));
            $serviceType = strtolower((string) ($driver['service_type'] ?? ''));
            $vehicleType = strtolower((string) ($driver['vehicle_type'] ?? ''));

            $distanceScore = max(0, 100 - (($distanceMiles / $maxRadius) * 100));
            $ratingScore = ($rating / 5) * 100;
            $vehicleScore = ($serviceType === $orderType || $vehicleType === $orderType) ? 100 : 50;
            $acceptanceScore = (float) ($driver['acceptance_rate'] ?? 80);

            $balancedScore =
                ($distanceScore * (int) $settings->distance_weight) +
                ($ratingScore * (int) $settings->rating_weight) +
                ($vehicleScore * (int) $settings->vehicle_match_weight) +
                ($acceptanceScore * (int) $settings->acceptance_rate_weight);

            if ($dispatchMode === 'nearest') {
                $score = 100000 - ($distanceMiles * 1000);
            } elseif ($dispatchMode === 'rating_priority') {
                $score = ($ratingScore * 1000) + $distanceScore + $vehicleScore;
            } else {
                $score = $balancedScore;
            }

            $driver['distance_miles'] = $distanceMiles;
            $driver['dispatch_score'] = $score;
            $driver['dispatch_mode'] = $dispatchMode;

            $candidates[] = $driver;
        }

        if (empty($candidates)) {
            return null;
        }

        usort($candidates, function ($a, $b) {
            return $b['dispatch_score'] <=> $a['dispatch_score'];
        });

        return $candidates[0];
    }


    private function driverCanServeProduct(array $eligibleProducts, string $requiredProduct, array $driver = []): bool
    {
        $eligibleProducts = array_values(array_unique(array_map('strval', $eligibleProducts)));

        if (in_array($requiredProduct, ['Courier', 'Delivery'], true)) {
            if (!in_array($requiredProduct, $eligibleProducts, true)) {
                return false;
            }

            if ($requiredProduct === 'Courier' && array_key_exists('courier_enabled', $driver) && !(bool) $driver['courier_enabled']) {
                return false;
            }

            if ($requiredProduct === 'Delivery' && array_key_exists('delivery_enabled', $driver) && !(bool) $driver['delivery_enabled']) {
                return false;
            }

            return true;
        }

        if (array_key_exists('bid_enabled', $driver) && !(bool) $driver['bid_enabled']) {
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

    private function requiredProductForOrder($order): ?string
    {
        $type = strtolower((string) ($order['requested_product'] ?? $order['type'] ?? $order['source_type'] ?? 'ride'));

        if (str_contains($type, 'courier')) {
            return 'Courier';
        }

        if (str_contains($type, 'delivery')) {
            return 'Delivery';
        }

        if (str_contains($type, 'xl')) {
            return 'T-XL';
        }

        if (str_contains($type, 'comfort')) {
            return 'T-Comfort';
        }

        if (str_contains($type, 'elite') || str_contains($type, 'premium')) {
            return 'Premium';
        }

        return 'T-Go';
    }

    private function dispatchMilesBetween($lat1, $lng1, $lat2, $lng2): float
    {
        $earthRadiusMiles = 3958.8;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) *
            cos(deg2rad($lat2)) *
            sin($dLng / 2) *
            sin($dLng / 2);

        return $earthRadiusMiles * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }



    public function markAttemptRejected($attemptId)
    {
        $settings = DispatchSetting::current();
        $attempt = DispatchAttempt::findOrFail($attemptId);

        $attempt->update([
            'status' => 'rejected',
            'cooldown_until' => now()->addSeconds((int) $settings->driver_reject_cooldown_seconds),
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Dispatch attempt marked rejected.',
            'data' => $attempt->fresh(),
        ]);
    }

    public function markAttemptTimeout($attemptId)
    {
        $settings = DispatchSetting::current();
        $attempt = DispatchAttempt::findOrFail($attemptId);

        $attempt->update([
            'status' => 'timeout',
            'cooldown_until' => now()->addSeconds((int) $settings->driver_reject_cooldown_seconds),
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Dispatch attempt marked timeout.',
            'data' => $attempt->fresh(),
        ]);
    }

    public function markAttemptAccepted($attemptId)
    {
        $attempt = DispatchAttempt::findOrFail($attemptId);

        $attempt->update([
            'status' => 'accepted',
            'cooldown_until' => null,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Dispatch attempt marked accepted.',
            'data' => $attempt->fresh(),
        ]);
    }



    private function monitorDistanceMiles($lat1, $lng1, $lat2, $lng2): float
    {
        $earthRadiusMiles = 3958.8;

        $dLat = deg2rad((float) $lat2 - (float) $lat1);
        $dLng = deg2rad((float) $lng2 - (float) $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad((float) $lat1)) * cos(deg2rad((float) $lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusMiles * $c;
    }

    public function adminDispatchMonitor()
    {
        $drivers = \App\Models\Driver::with('user')
            ->orderByDesc('is_online')
            ->get();

        $latestPendingRide = \App\Models\Ride::whereIn('status', ['pending', 'requested'])
            ->whereNotNull('pickup_lat')
            ->whereNotNull('pickup_lng')
            ->latest()
            ->first();

        $data = $drivers->map(function ($driver) use ($latestPendingRide) {
            $lastAttempt = \App\Models\DispatchAttempt::where('driver_id', $driver->id)
                ->latest()
                ->first();

            $cooldownActive = $lastAttempt
                && $lastAttempt->cooldown_until
                && $lastAttempt->cooldown_until->isFuture();

            $status = 'offline';

            if ($driver->is_online) {
                $status = 'idle';
            }

            if ($lastAttempt && $lastAttempt->status === 'pending') {
                $status = 'waiting_response';
            }

            if ($cooldownActive) {
                $status = 'cooldown';
            }

            $eligibleProducts = [];
            if (isset($driver->eligible_products) && is_array($driver->eligible_products)) {
                $eligibleProducts = $driver->eligible_products;
            } elseif (!empty($driver->service_type)) {
                $eligibleProducts = array_filter(array_map('trim', explode(',', $driver->service_type)));
            }

            $dispatchReason = 'Ready for next order';

            if (!$driver->is_online) {
                $dispatchReason = 'Driver is offline';
            } elseif ($cooldownActive) {
                $dispatchReason = 'Cooling down after ' . ($lastAttempt?->status ?? 'attempt');
            } elseif ($lastAttempt && $lastAttempt->status === 'pending') {
                $dispatchReason = 'Waiting for driver response';
            } elseif ($lastAttempt && $lastAttempt->status === 'timeout') {
                $dispatchReason = 'Last offer timed out';
            } elseif ($lastAttempt && $lastAttempt->status === 'rejected') {
                $dispatchReason = 'Last offer rejected';
            } elseif ($lastAttempt && $lastAttempt->status === 'accepted') {
                $dispatchReason = 'Last offer accepted';
            }

            $driverLat = optional($driver->user)->lat;
            $driverLng = optional($driver->user)->lng;

            $pickupDistanceMiles = null;
            $estimatedEtaMinutes = null;

            if ($driverLat && $driverLng && $latestPendingRide) {
                $pickupDistanceMiles = round($this->monitorDistanceMiles(
                    $driverLat,
                    $driverLng,
                    $latestPendingRide->pickup_lat,
                    $latestPendingRide->pickup_lng
                ), 2);

                $estimatedEtaMinutes = max(1, (int) ceil(($pickupDistanceMiles / 25) * 60));
            }

            $gpsAgeSeconds = optional($driver->user)->updated_at
                ? abs(now()->diffInSeconds($driver->user->updated_at))
                : null;

            return [
                'driver_id' => $driver->id,
                'name' => $driver->name ?? optional($driver->user)->name,
                'email' => optional($driver->user)->email,
                'phone' => $driver->phone ?? optional($driver->user)->phone ?? null,
                'is_online' => (bool) $driver->is_online,
                'status' => $status,
                'dispatch_reason' => $dispatchReason,

                'last_attempt_status' => $lastAttempt?->status,
                'last_order_type' => $lastAttempt?->order_type,
                'last_order_id' => $lastAttempt?->order_id,
                'last_attempt_at' => $lastAttempt?->created_at,

                'cooldown_until' => $lastAttempt?->cooldown_until,
                'cooldown_seconds_remaining' => $cooldownActive
                    ? now()->diffInSeconds($lastAttempt->cooldown_until)
                    : 0,

                'city' => $driver->city,
                'vehicle' => trim(($driver->vehicle_make ?? '') . ' ' . ($driver->vehicle_model ?? '')),
                'rating' => $driver->rating,

                'eligible_products' => array_values($eligibleProducts),
                'acceptance_rate' => $driver->acceptance_rate ?? null,
                'completion_rate' => $driver->completion_rate ?? $driver->completion_rate ?? null,
                'cancellation_rate' => $driver->cancellation_rate ?? null,

                'pickup_distance_miles' => $pickupDistanceMiles,
                'estimated_eta_minutes' => $estimatedEtaMinutes,
                'gps_age_seconds' => $gpsAgeSeconds,
                'current_trip' => null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
}
