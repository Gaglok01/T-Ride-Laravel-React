<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use App\Services\Courier\CourierBookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class CourierController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('courier', [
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
        CourierBookingService $booking
    ) {
        $validator = Validator::make(
            $request->all(),
            [
                'pickup_lat' => 'required|numeric',
                'pickup_lng' => 'required|numeric',
                'dropoff_lat' => 'required|numeric',
                'dropoff_lng' => 'required|numeric',
                'package_size' => 'nullable|string|max:50',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $result = $booking->estimate(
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

    public function request(
        Request $request,
        CourierBookingService $booking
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
                'sender_pickup_address' =>
                    'required|string|max:500',

                'sender_pickup_lat' =>
                    'required|numeric',

                'sender_pickup_lng' =>
                    'required|numeric',

                'sender_phone' =>
                    'nullable|string|max:50',

                'receiver_name' =>
                    'required|string|max:255',

                'receiver_phone' =>
                    'required|string|max:50',

                'receiver_dropoff_address' =>
                    'required|string|max:500',

                'receiver_dropoff_lat' =>
                    'required|numeric',

                'receiver_dropoff_lng' =>
                    'required|numeric',

                'package_size' =>
                    'required|string|max:50',

                'package_weight' =>
                    'nullable|numeric|min:0',

                'package_photo' =>
                    'nullable|string|max:1000',

                'vehicle_type_id' =>
                    'required|exists:types,id',

                'payment_method' =>
                    'required|in:Cash,Wallet,Card',

                'pickup_instructions' =>
                    'nullable|string|max:1000',

                'dropoff_instructions' =>
                    'nullable|string|max:1000',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $result = $booking->book(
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

    public function active(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Authentication required.',
            ], 401);
        }

        $delivery = Ride::query()
            ->where('rider_id', $user->id)
            ->where('service_type', 'courier')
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
            'data' => $delivery,
        ]);
    }
}
