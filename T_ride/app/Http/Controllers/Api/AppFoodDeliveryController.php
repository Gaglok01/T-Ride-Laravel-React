<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Category;
use App\Models\Vendor;
use App\Models\Product;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\Promotion;
use App\Models\UserAddress;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Carbon\Carbon;

class AppFoodDeliveryController extends Controller
{
    /**
     * Get home data: categories and featured/nearby vendors
     */
    public function getHomeData(Request $request)
    {
        $categories = Category::where('status', 1)->get();

        $lat = $request->lat; // User's latitude
        $lng = $request->lng; // User's longitude

        $vendorsQuery = Vendor::where('status', 1)->where('is_open', 1);

        if ($lat && $lng) {
            // Filter by location if provided
            // Using Haversine formula for distance
            $distanceSql = '( 6371 * acos( cos( radians(?) ) * cos( radians( lat ) ) * cos( radians( lng ) - radians(?) ) + sin( radians(?) ) * sin( radians( lat ) ) ) )';

            $vendorsQuery->select('*')
                ->selectRaw($distanceSql . ' AS distance', [$lat, $lng, $lat])
                ->whereRaw($distanceSql . ' < delivery_range_km', [$lat, $lng, $lat])
                ->orderBy('distance');
        } else {
            // Just show top rated if no location
            $vendorsQuery->orderByDesc('rating');
        }

        $vendors = $vendorsQuery->limit(10)->get();

        $promotions = Promotion::with('vendor')
            ->where('status', 'active')
            ->where(function ($query) {
                $query->whereNull('service_type')
                    ->orWhere('service_type', 'delivery');
            })
            ->whereDate('valid_until', '>=', now()->toDateString())
            ->where(function ($query) {
                $query->whereNull('max_uses')
                    ->orWhereColumn('current_uses', '<', 'max_uses');
            })
            ->orderByDesc('is_featured')
            ->orderBy('valid_until')
            ->take(10)
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'categories' => $categories,
                'vendors' => $vendors,
                'promotions' => $promotions,
            ]
        ]);
    }

    /**
     * Get vendor details and menu
     */
    public function getVendorDetails($id)
    {
        $vendor = Vendor::with(['products' => function ($query) {
            $query->where('is_active', true);
        }])->find($id);

        if (!$vendor) {
            return response()->json(['status' => false, 'message' => 'Vendor not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $vendor
        ]);
    }

    /**
     * Place a delivery order
     */
    public function placeOrder(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'vendor_id' => 'required|exists:vendors,id',
            'delivery_address' => 'required|string',
            'delivery_lat' => 'required|numeric',
            'delivery_lng' => 'required|numeric',
            'contact_phone' => 'required|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.special_instructions' => 'nullable|string',
            'payment_method' => 'required|in:Cash,Wallet,Card',
            'delivery_instructions' => 'nullable|string',
            'coupon_code' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $vendor = Vendor::where('id', $request->vendor_id)
            ->where('status', 1)
            ->where('is_open', 1)
            ->where('is_available_for_delivery', 1)
            ->first();

        if (!$vendor) {
            return response()->json([
                'status' => false,
                'message' => 'Vendor is not available for delivery',
            ], 422);
        }

        try {
            $order = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $vendor) {
                $totalAmount = 0;
                $totalItems = 0;
                $orderItems = [];

                foreach ($request->items as $item) {
                    $product = Product::where('id', $item['product_id'])
                        ->where('vendor_id', $vendor->id)
                        ->where('is_active', 1)
                        ->lockForUpdate()
                        ->first();

                    if (!$product) {
                        throw new \RuntimeException('Invalid or inactive product for this vendor');
                    }

                    $quantity = (int) $item['quantity'];

                    if ((int) $product->stock < $quantity) {
                        throw new \RuntimeException(
                            'Insufficient stock for ' . $product->name
                        );
                    }

                    $price = (
                        $product->sale_price !== null &&
                        (float) $product->sale_price > 0
                    )
                        ? (float) $product->sale_price
                        : (float) $product->price;

                    $lineTotal = round($price * $quantity, 2);

                    $totalAmount += $lineTotal;
                    $totalItems += $quantity;

                    $orderItems[] = [
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'unit_price' => $price,
                        'quantity' => $quantity,
                        'total' => $lineTotal,
                        'special_instructions' => $item['special_instructions'] ?? null,
                    ];

                    $product->decrement('stock', $quantity);
                }

                $subtotal = round($totalAmount, 2);

                if ($subtotal < (float) $vendor->min_order_amount) {
                    throw new \RuntimeException(
                        'Minimum order amount is ' . $vendor->min_order_amount
                    );
                }

                $promotion = null;
                $discountAmount = 0.0;
                $deliveryFee = (float) ($vendor->delivery_fee ?? 0);

                $couponCode = strtoupper(trim((string) ($request->coupon_code ?? '')));

                if ($couponCode !== '') {
                    $promotion = Promotion::whereRaw('UPPER(code) = ?', [$couponCode])
                        ->lockForUpdate()
                        ->first();

                    if (!$promotion || !$promotion->isValid()) {
                        throw new \RuntimeException('Invalid or expired promotion code');
                    }

                    if (!$promotion->appliesToDeliveryVendor((int) $vendor->id)) {
                        throw new \RuntimeException(
                            'This promotion is not valid for this restaurant'
                        );
                    }

                    if (
                        $promotion->minimum_amount !== null &&
                        $subtotal < (float) $promotion->minimum_amount
                    ) {
                        throw new \RuntimeException(
                            'Minimum order amount for this promotion is ' .
                            number_format((float) $promotion->minimum_amount, 2)
                        );
                    }

                    if ($promotion->type === 'percentage') {
                        $discountAmount = round(
                            $subtotal * ((float) $promotion->value / 100),
                            2
                        );
                    } else {
                        $discountAmount = round(
                            min($subtotal, (float) $promotion->value),
                            2
                        );
                    }

                    if (
                        $promotion->maximum_discount !== null &&
                        $discountAmount > (float) $promotion->maximum_discount
                    ) {
                        $discountAmount = (float) $promotion->maximum_discount;
                    }

                    $discountAmount = min($discountAmount, $subtotal);

                    if ((bool) $promotion->free_delivery) {
                        $deliveryFee = 0.0;
                    }
                }

                $grandTotal = round(
                    max(0, $subtotal - $discountAmount) + $deliveryFee,
                    2
                );

                $order = DeliveryOrder::create([
                    'order_code' => 'ORD-' . strtoupper(Str::random(8)),
                    'customer_id' => Auth::id(),
                    'vendor_id' => $vendor->id,
                    'category_id' => $vendor->category_id,
                    'driver_id' => null,

                    'total_items' => $totalItems,
                    'subtotal' => $subtotal,
                    'discount_amount' => $discountAmount,
                    'promotion_id' => $promotion?->id,
                    'promo_code' => $promotion?->code,
                    'total_amount' => $grandTotal,
                    'delivery_fee' => $deliveryFee,

                    // Vendor must accept the order before preparation/dispatch.
                    'status' => 'pending',

                    'pickup_address' => $vendor->address,
                    'pickup_lat' => $vendor->lat,
                    'pickup_lng' => $vendor->lng,

                    'delivery_address' => $request->delivery_address,
                    'delivery_lat' => $request->delivery_lat,
                    'delivery_lng' => $request->delivery_lng,

                    'contact_phone' => $request->contact_phone,
                    'delivery_instructions' => $request->delivery_instructions,
                    'payment_method' => $request->payment_method,
                ]);

                foreach ($orderItems as $itemData) {
                    $itemData['order_id'] = $order->id;
                    DeliveryOrderItem::create($itemData);
                }

                if ($promotion) {
                    $promotion->increment('current_uses');

                    if ($discountAmount > 0) {
                        $promotion->increment(
                            'total_discount_given',
                            $discountAmount
                        );
                    }
                }

                return $order;
            });

            try {
                \Illuminate\Support\Facades\DB::afterCommit(static function () use ($order) {
                    try {
                        $vendor = \App\Models\Vendor::find($order->vendor_id);
                        $recipient = $vendor?->user_id
                            ? \App\Models\User::find($vendor->user_id)
                            : null;
                        if (!$recipient || empty($recipient->fcm_token)) {
                            \Log::warning('Vendor order push skipped: device token unavailable', [
                                'delivery_order_id' => $order->id,
                            ]);
                            return;
                        }

                        $sent = app(\App\Services\FcmNotificationService::class)
                            ->sendToToken(
                                $recipient->fcm_token,
                                'New T-Ride order',
                                'Open Orders to review your incoming requests.',
                                ['type' => 'vendor_new_order']
                            );
                        if (!$sent) {
                            \Log::warning('Vendor order push rejected by FCM', [
                                'delivery_order_id' => $order->id,
                            ]);
                        }
                    } catch (\Throwable $e) {
                        \Log::warning('Vendor order push failed', [
                            'delivery_order_id' => $order->id,
                            'exception_type' => get_class($e),
                        ]);
                    }
                });
            } catch (\Throwable $e) {
                \Log::warning('Could not register Vendor order push', [
                    'delivery_order_id' => $order->id,
                    'exception_type' => get_class($e),
                ]);
            }

            return response()->json([
                'status' => true,
                'message' => 'Order placed successfully',
                'data' => $order->load([
                    'vendor',
                    'items.product',
                ]),
            ], 201);

        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);

        } catch (\Throwable $e) {
            \Log::error('Delivery order placement failed', [
                'user_id' => Auth::id(),
                'vendor_id' => $request->vendor_id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Unable to place delivery order',
            ], 500);
        }
    }


    /**
     * Get User Addresses
     */
    public function getAddresses()
    {
        $addresses = UserAddress::where('user_id', Auth::id())->latest()->get();
        return response()->json(['status' => true, 'data' => $addresses]);
    }

    /**
     * Add User Address
     */
    public function addAddress(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'label' => 'required|string',
            'address' => 'required|string',
            'city' => 'required|string',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'is_default' => 'boolean'
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        if ($request->is_default) {
            UserAddress::where('user_id', Auth::id())->update(['is_default' => false]);
        }

        $address = UserAddress::create([
            'user_id' => Auth::id(),
            'label' => $request->label,
            'recipient_name' => $request->recipient_name ?? Auth::user()->name,
            'recipient_phone' => $request->recipient_phone ?? Auth::user()->identifier,
            'address' => $request->address,
            'city' => $request->city,
            'lat' => $request->lat,
            'lng' => $request->lng,
            'is_default' => $request->is_default ?? false
        ]);

        return response()->json(['status' => true, 'message' => 'Address added successfully', 'data' => $address]);
    }

    /**
     * Track Order
     */
    public function trackOrder($id)
    {
        $order = DeliveryOrder::where('id', $id)
            ->where('customer_id', Auth::id())
            ->with(['driver', 'vendor', 'items'])
            ->first();
        
        if (!$order) {
            return response()->json(['status' => false, 'message' => 'Order not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $order
        ]);
    }
}
