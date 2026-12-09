<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Vendor;
use App\Models\DeliveryOrder;
use App\Models\Product;
use App\Models\Category;
use App\Models\PartnerApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class AppVendorFoodController extends Controller
{
    /**
     * Get vendor onboarding information.
     */
    public function getOnboarding()
    {
        $user = Auth::user();

        $vendor = Vendor::where('user_id', $user->id)->first();

        $application = PartnerApplication::where('user_id', $user->id)
            ->where('type', 'vendor')
            ->where('status', 'approved')
            ->latest()
            ->first();

        $categories = Category::where('status', 1)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'status' => true,
            'data' => [
                'completed' => (bool) $vendor,
                'vendor' => $vendor,
                'application' => $application ? [
                    'id' => $application->id,
                    'name' => $application->name,
                    'company_name' => $application->company_name,
                    'email' => $application->email,
                    'phone' => $application->phone,
                    'city' => $application->city,
                    'state' => $application->state,
                    'country' => $application->country,
                ] : null,
                'categories' => $categories,
            ],
        ]);
    }

    /**
     * Complete the initial vendor store setup.
     */
    public function completeOnboarding(Request $request)
    {
        $user = Auth::user();

        $application = PartnerApplication::where('user_id', $user->id)
            ->where('type', 'vendor')
            ->where('status', 'approved')
            ->latest()
            ->first();

        if (!$application) {
            return response()->json([
                'status' => false,
                'message' => 'An approved vendor application is required.',
            ], 403);
        }

        $existingVendor = Vendor::where('user_id', $user->id)->first();

        if ($existingVendor) {
            return response()->json([
                'status' => true,
                'message' => 'Store setup is already complete.',
                'data' => $existingVendor,
            ]);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'category_id' => 'required|integer|exists:categories,id',
            'contact' => 'nullable|string|max:20',
            'address' => 'required|string|max:500',
            'city' => 'required|string|max:100',
            'country' => 'required|string|max:100',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'business_timings' => 'nullable|string|max:255',
            'delivery_range_km' => 'nullable|numeric|min:0|max:500',
            'min_order_amount' => 'nullable|numeric|min:0',
            'delivery_fee' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $categoryActive = Category::where('id', $request->category_id)
            ->where('status', 1)
            ->exists();

        if (!$categoryActive) {
            return response()->json([
                'status' => false,
                'message' => 'The selected category is not available.',
            ], 422);
        }

        $vendor = DB::transaction(function () use ($request, $user, $application) {
            $vendor = Vendor::create([
                'user_id' => $user->id,
                'category_id' => $request->category_id,
                'name' => $request->name,
                'contact' => $request->contact ?: $user->phone_number,
                'address' => $request->address,
                'city' => $request->city,
                'country' => $request->country,
                'lat' => $request->lat,
                'lng' => $request->lng,
                'business_timings' => $request->business_timings,

                'delivery_range_km' => $request->input('delivery_range_km', 10),
                'min_order_amount' => $request->input('min_order_amount', 0),
                'delivery_fee' => $request->input('delivery_fee', 0),

                // Commercial terms remain controlled by T-Ride/Admin.
                'commission_rate' => 0,

                // Approved by T-Ride, but vendor still controls open/closed state.
                'status' => 1,
                'is_open' => false,
                'is_available_for_delivery' => true,

                'total_orders' => 0,
                'total_revenue' => 0,
                'rating' => 0,
            ]);

            $application->onboarding_completed_at = now();

            $metadata = $application->metadata ?? [];
            $metadata['onboarding'] = array_merge(
                $metadata['onboarding'] ?? [],
                [
                    'account_provisioned' => true,
                    'store_setup_required' => false,
                    'store_setup_completed' => true,
                    'store_setup_completed_at' => now()->toIso8601String(),
                ]
            );

            $application->metadata = $metadata;
            $application->save();

            return $vendor;
        });

        return response()->json([
            'status' => true,
            'message' => 'Store setup completed successfully.',
            'data' => $vendor,
        ], 201);
    }

    /**
     * Get vendor profile
     */
    public function getProfile()
    {
        $vendor = Vendor::where('user_id', Auth::id())->first();

        if (!$vendor) {
            return response()->json(['status' => false, 'message' => 'Vendor not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $vendor
        ]);
    }

    /**
     * Update vendor profile
     */
    public function updateProfile(Request $request)
    {
        $vendor = Vendor::where('user_id', Auth::id())->first();

        if (!$vendor) {
            return response()->json(['status' => false, 'message' => 'Vendor not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'contact' => 'sometimes|string|max:20',
            'address' => 'sometimes|string|max:500',
            'city' => 'sometimes|string|max:100',
            'business_timings' => 'sometimes|string|max:255',
            'is_open' => 'sometimes|boolean',
            'is_available_for_delivery' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $vendor->update($validator->validated());

        return response()->json([
            'status' => true,
            'message' => 'Profile updated successfully',
            'data' => $vendor
        ]);
    }

    /**
     * Get vendor dashboard / explore data
     */
    public function getDashboard()
    {
        $vendor = Vendor::where('user_id', Auth::id())->first();

        if (!$vendor) {
            return response()->json(['status' => false, 'message' => 'Vendor not found'], 404);
        }

        $todayOrders = DeliveryOrder::where('vendor_id', $vendor->id)
            ->whereDate('created_at', today())
            ->count();

        $activeOrders = DeliveryOrder::where('vendor_id', $vendor->id)
            ->whereIn('status', ['pending', 'accepted', 'preparing', 'assigned', 'arrived_pickup', 'picked_up', 'on_the_way'])
            ->count();

        return response()->json([
            'status' => true,
            'data' => [
                'vendor_name' => $vendor->name,
                'today_orders' => $todayOrders,
                'active_orders' => $activeOrders,
                'is_open' => $vendor->is_open,
                'rating' => $vendor->rating,
                'total_revenue' => $vendor->total_revenue
            ]
        ]);
    }

    /**
     * Get vendor orders
     */
    public function getOrders(Request $request)
    {
        $vendor = Vendor::where('user_id', Auth::id())->first();

        if (!$vendor) {
            return response()->json(['status' => false, 'message' => 'Vendor not found'], 404);
        }

        $status = $request->status; // pending, ongoing, completed
        $query = DeliveryOrder::where('vendor_id', $vendor->id)->with(['items', 'customer']);

        if ($status == 'ongoing') {
            $query->whereIn('status', ['accepted', 'preparing', 'assigned', 'arrived_pickup', 'picked_up', 'on_the_way']);
        } elseif ($status == 'completed') {
            $query->where('status', 'delivered');
        } elseif ($status == 'cancelled') {
            $query->where('status', 'cancelled');
        } elseif ($status == 'pending') {
            $query->where('status', 'pending');
        }

        $orders = $query->latest()->get();

        return response()->json([
            'status' => true,
            'data' => $orders
        ]);
    }

    /**
     * Get vendor earnings
     */
    public function getEarnings()
    {
        $vendor = Vendor::where('user_id', Auth::id())->first();

        if (!$vendor) {
            return response()->json(['status' => false, 'message' => 'Vendor not found'], 404);
        }

        $totalEarnings = $vendor->total_revenue;
        $pendingPayments = DeliveryOrder::where('vendor_id', $vendor->id)
            ->where('status', '!=', 'delivered')
            ->sum('total_amount');
        
        $completedPayments = DeliveryOrder::where('vendor_id', $vendor->id)
            ->where('status', 'delivered')
            ->sum('total_amount');

        // Recently completed orders as transaction history
        $transactions = DeliveryOrder::where('vendor_id', $vendor->id)
            ->where('status', 'delivered')
            ->latest()
            ->limit(20)
            ->get(['id', 'order_code', 'total_amount', 'created_at', 'payment_method']);

        return response()->json([
            'status' => true,
            'data' => [
                'total_earnings' => $totalEarnings,
                'pending_payments' => $pendingPayments,
                'completed_payments' => $completedPayments,
                'transactions' => $transactions
            ]
        ]);
    }

    /**
     * Update order status
     */
    public function updateOrderStatus(Request $request, $id)
    {
        $vendor = Vendor::where('user_id', Auth::id())->first();

        if (!$vendor) {
            return response()->json([
                'status' => false,
                'message' => 'Vendor not found'
            ], 404);
        }

        $order = DeliveryOrder::where('id', $id)
            ->where('vendor_id', $vendor->id)
            ->first();

        if (!$order) {
            return response()->json(['status' => false, 'message' => 'Order not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:accepted,preparing,cancelled'
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $newStatus = $request->status;
        $previousStatus = $order->status;

        $allowedTransitions = [
            'pending' => [
                'accepted',
                'cancelled',
            ],
            'accepted' => [
                'preparing',
                'cancelled',
            ],
            'preparing' => [
                'cancelled',
            ],
        ];

        $allowedNext = $allowedTransitions[$previousStatus] ?? [];

        if (!in_array($newStatus, $allowedNext, true)) {
            return response()->json([
                'status' => false,
                'message' => "Invalid vendor delivery transition: {$previousStatus} -> {$newStatus}",
            ], 422);
        }

        $order->status = $newStatus;
        $order->save();

        // Dispatch begins only after the restaurant actually starts preparation.
        if ($newStatus === 'preparing' && !$order->driver_id) {
            try {
                app(DispatchController::class)->autoAssign(
                    Request::create(
                        '/api/admin/dispatch/auto-assign',
                        'POST',
                        [
                            'order_type' => 'delivery',
                            'order_id' => $order->id,
                        ]
                    )
                );
            } catch (\Throwable $e) {
                \Log::error('Auto dispatch after delivery preparation failed', [
                    'delivery_order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'status' => true,
            'message' => 'Order status updated successfully',
            'data' => $order
        ]);
    }

    /**
     * Get vendor menu
     */
    public function getMenu()
    {
        $vendor = Vendor::where('user_id', Auth::id())->first();

        if (!$vendor) {
            return response()->json(['status' => false, 'message' => 'Vendor not found'], 404);
        }

        $products = Product::where('vendor_id', $vendor->id)->get();

        return response()->json([
            'status' => true,
            'data' => $products
        ]);
    }
}
