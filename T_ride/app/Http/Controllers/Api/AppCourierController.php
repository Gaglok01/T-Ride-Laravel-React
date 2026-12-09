<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ActivityLogger;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Ride;
use App\Models\PricingZone;
use App\Models\ServiceZone;
use App\Models\Type;
use App\Models\Driver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use App\Services\Pricing\PricingEngineService;
use App\Services\Courier\CourierBookingService;

class AppCourierController extends Controller
{
    /**
     * Get delivery estimates for courier services
     */
    public function getEstimates(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pickup_lat' => 'required|numeric',
            'pickup_lng' => 'required|numeric',
            'dropoff_lat' => 'required|numeric',
            'dropoff_lng' => 'required|numeric',
            'package_size' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $result = app(CourierBookingService::class)->estimate(
            $request->only([
                'pickup_lat',
                'pickup_lng',
                'dropoff_lat',
                'dropoff_lng',
                'package_size',
            ])
        );

        if (!($result['ok'] ?? false)) {
            return response()->json([
                'status' => false,
                'message' =>
                    $result['message']
                    ?? 'Unable to estimate courier delivery.',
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
            if ($radius <= 0) continue;

            $meters = $this->calculateDistance(
                $lat,
                $lng,
                (float) $zone->center_lat,
                (float) $zone->center_lng
            ) * 1000;

            if ($meters <= $radius) {
                if (!$matched || $meters < $matched['meters']) {
                    $matched = ['zone' => $zone, 'meters' => $meters];
                }
            }
        }

        return $matched['zone'] ?? null;
    }

    /**
     * Get nearby couriers
     */
    public function getNearbyCouriers(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pickup_lat' => 'required|numeric',
            'pickup_lng' => 'required|numeric',
            'vehicle_type_id' => 'required|exists:types,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $drivers = Driver::where('status', 'active')
            ->where('type_id', $request->vehicle_type_id)
            ->whereHas('user', function ($query) use ($request) {
                $query->whereNotNull('lat')->whereNotNull('lng');
            })
            // Ensure driver supports courier service? 
            // Assuming driver's vehicle type determines service.
            // But Type has service_type. So we are good if we check type_id.
            ->with(['user', 'type'])
            ->get();

        $availableDrivers = [];
        foreach ($drivers as $driver) {
            // Filter by service type 'courier' just in case, though vehicle_type_id should handle it
            if ($driver->type->service_type !== 'courier') {
                continue;
            }

            $dist = $this->calculateDistance(
                $request->pickup_lat,
                $request->pickup_lng,
                $driver->user->lat,
                $driver->user->lng
            );

            if ($dist <= 10) { // Larger radius for couriers?
                $availableDrivers[] = [
                    'id' => $driver->id,
                    'name' => $driver->name,
                    'rating' => $driver->rating ?? 5.0,
                    'vehicle' => $driver->vehicle_model,
                    'photo' => $driver->image_url,
                    'lat' => $driver->user->lat,
                    'lng' => $driver->user->lng,
                    'eta' => round(($dist / 30) * 60) . ' mins',
                    'distance' => round($dist, 2) . ' km'
                ];
            }
        }

        return response()->json([
            'status' => true,
            'data' => $availableDrivers
        ]);
    }

    /**
     * Request a courier
     */
    public function requestCourier(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'sender_pickup_address' => 'required|string',
            'sender_pickup_lat' => 'required|numeric',
            'sender_pickup_lng' => 'required|numeric',
            'sender_phone' => 'nullable|string',

            'receiver_name' => 'required|string',
            'receiver_phone' => 'required|string',

            'receiver_dropoff_address' => 'required|string',
            'receiver_dropoff_lat' => 'required|numeric',
            'receiver_dropoff_lng' => 'required|numeric',

            'package_size' => 'required|string',
            'package_weight' => 'nullable|numeric',
            'package_photo' => 'nullable|string',
            'package_description' => 'nullable|string',

            'vehicle_type_id' => 'required|exists:types,id',

            // Retained only for mobile backward compatibility.
            // CourierBookingService does NOT trust this client fare.
            'estimated_fare' => 'nullable|numeric',

            'payment_method' => 'required|in:Cash,Wallet,Card',

            'pickup_instructions' => 'nullable|string',
            'dropoff_instructions' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        $result = app(CourierBookingService::class)->book(
            $user,
            $request->only([
                'sender_pickup_address',
                'sender_pickup_lat',
                'sender_pickup_lng',
                'sender_phone',

                'receiver_name',
                'receiver_phone',

                'receiver_dropoff_address',
                'receiver_dropoff_lat',
                'receiver_dropoff_lng',

                'package_size',
                'package_weight',
                'package_photo',
                'package_description',

                'vehicle_type_id',
                'payment_method',

                'pickup_instructions',
                'dropoff_instructions',
            ])
        );

        if (!($result['ok'] ?? false)) {
            return response()->json([
                'status' => false,
                'message' =>
                    $result['message']
                    ?? 'Unable to create courier request.',
            ], $result['http'] ?? 422);
        }

        return response()->json([
            'status' => true,
            'message' => $result['message'],
            'data' => $result['data'],
        ], $result['http'] ?? 200);
    }

    /**
     * Upload package photo
     */
    public function uploadPackagePhoto(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'photo' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('package_photos', 'public');
            return response()->json([
                'status' => true,
                'message' => 'Photo uploaded successfully',
                'url' => asset('storage/' . $path),
                'path' => $path
            ]);
        }

        return response()->json(['status' => false, 'message' => 'File not found'], 400);
    }

    /**
     * Get active courier deliveries for the user
     */
    public function getActiveDeliveries()
    {
        $deliveries = Ride::where('rider_id', Auth::id())
            ->where('service_type', 'courier')
            ->whereIn('status', ['searching', 'accepted', 'arrived', 'in_progress'])
            ->with(['driver.user', 'vehicleType'])
            ->latest()
            ->get();

        return response()->json([
            'status' => true,
            'data' => $deliveries
        ]);
    }

    /**
     * Calculate distance helper
     */

    private function courierVehicleCategory(?Type $type): string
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
     * Get specific delivery details
     */
    public function getDeliveryDetails($id)
    {
        $delivery = Ride::where('id', $id)
            ->where('rider_id', Auth::id())
            ->where('service_type', 'courier')
            ->with(['driver.user', 'vehicleType'])
            ->first();

        if (!$delivery) {
            return response()->json(['status' => false, 'message' => 'Delivery not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $delivery
        ]);
    }

    /**
     * Cancel a courier request
     */
    public function cancelCourier($id)
    {
        $ride = Ride::where('id', $id)
            ->where('rider_id', Auth::id())
            ->where('service_type', 'courier')
            ->first();

        if (!$ride) {
            return response()->json(['status' => false, 'message' => 'Delivery not found'], 404);
        }

        if (in_array($ride->status, ['completed', 'cancelled', 'in_progress', 'arrived'])) {
            return response()->json(['status' => false, 'message' => 'Delivery cannot be cancelled at this stage'], 422);
        }

        $ride->update(['status' => 'cancelled']);

        ActivityLogger::log(
            Auth::id(),
            'Rider',
            'COURIER_CANCELLED',
            'Rider cancelled courier delivery #' . $ride->id,
            $ride->id,
            'Ride',
            ['service_type' => 'courier', 'previous_status' => $ride->getOriginal('status')]
        );

        return response()->json([
            'status' => true,
            'message' => 'Delivery cancelled successfully'
        ]);
    }

    /**
     * Rate a courier delivery
     */
    public function rateCourier(Request $request, $id)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string'
        ]);

        $ride = Ride::where('id', $id)
            ->where('rider_id', Auth::id())
            ->where('service_type', 'courier')
            ->first();

        if (!$ride || $ride->status !== 'completed') {
            return response()->json(['status' => false, 'message' => 'Invalid delivery or not completed yet'], 422);
        }

        $ride->update([
            'rating' => $request->rating,
            'comment' => $request->comment
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Rating submitted, thank you!'
        ]);
    }
}
