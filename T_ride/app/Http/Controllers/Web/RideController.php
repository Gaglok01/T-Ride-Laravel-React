<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use App\Services\Ride\RideBookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class RideController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('ride', [
            'customer' => $request->user()
                ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'phone_number' => $request->user()->phone_number,
                    'address' => $request->user()->address,
                    'city' => $request->user()->city,
                    'lat' => $request->user()->lat,
                    'lng' => $request->user()->lng,
                ]
                : null,
        ]);
    }

    public function estimate(
        Request $request,
        RideBookingService $booking
    ) {
        $validator = Validator::make(
            $request->all(),
            [
                'pickup_lat' => 'required|numeric',
                'pickup_lng' => 'required|numeric',
                'stop_lat' => 'nullable|numeric',
                'stop_lng' => 'nullable|numeric',
                'dropoff_lat' => 'required|numeric',
                'dropoff_lng' => 'required|numeric',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' =>
                    $validator->errors()->first(),
            ], 422);
        }

        $result = $booking->estimate(
            $request->only([
                'pickup_lat',
                'pickup_lng',
                'stop_lat',
                'stop_lng',
                'dropoff_lat',
                'dropoff_lng',
            ])
        );

        if (!($result['ok'] ?? false)) {
            return response()->json([
                'status' => false,
                'message' =>
                    $result['message']
                    ?? 'Unable to estimate ride.',
            ], $result['http'] ?? 422);
        }

        return response()->json([
            'status' => true,
            'data' => $result['data'] ?? [],
        ]);
    }

    public function request(
        Request $request,
        RideBookingService $booking
    ) {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Authentication required.',
                'login_url' => route('customer.login'),
            ], 401);
        }

        $validator = Validator::make(
            $request->all(),
            [
                'pickup_address' =>
                    'required|string|max:500',

                'pickup_lat' =>
                    'required|numeric',

                'pickup_lng' =>
                    'required|numeric',

                'stop_address' =>
                    'nullable|string|max:500',

                'stop_lat' =>
                    'nullable|numeric',

                'stop_lng' =>
                    'nullable|numeric',

                'dropoff_address' =>
                    'required|string|max:500',

                'dropoff_lat' =>
                    'required|numeric',

                'dropoff_lng' =>
                    'required|numeric',

                'vehicle_type_id' =>
                    'nullable|exists:types,id',

                'payment_method' =>
                    'required|in:Cash,Wallet,Card',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' =>
                    $validator->errors()->first(),
            ], 422);
        }

        $result = $booking->book(
            $user,
            $request->only([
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
            ])
        );

        if (!($result['ok'] ?? false)) {
            return response()->json([
                'status' => false,
                'message' =>
                    $result['message']
                    ?? 'Unable to request ride.',
            ], $result['http'] ?? 422);
        }

        return response()->json([
            'status' => true,
            'message' => $result['message'],
            'data' => $result['data'],
        ], $result['http'] ?? 200);
    }

    public function active(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Authentication required.',
            ], 401);
        }

        $ride = Ride::query()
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
            ->with([
                'driver.user',
                'vehicleType',
            ])
            ->latest()
            ->first();

        return response()->json([
            'status' => true,
            'data' => $ride,
        ]);
    }
}
