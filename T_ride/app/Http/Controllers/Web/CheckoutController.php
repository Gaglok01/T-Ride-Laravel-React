<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function placeOrder(Request $request)
    {
        if (!auth()->check()) {
            return redirect()->guest(
                route('customer.login')
            );
        }

        $user = auth()->user();

        $canUseStorefront = $user->roles()
            ->where('guard_name', 'api')
            ->whereIn('name', ['customer', 'rider'])
            ->exists();

        if (!$canUseStorefront) {
            abort(403, 'Customer account required.');
        }

        $validated = $request->validate([
            'vendor_id' => [
                'required',
                'integer',
                'exists:vendors,id',
            ],

            'delivery_address' => [
                'required',
                'string',
                'max:1000',
            ],

            'delivery_lat' => [
                'required',
                'numeric',
                'between:-90,90',
            ],

            'delivery_lng' => [
                'required',
                'numeric',
                'between:-180,180',
            ],

            'contact_phone' => [
                'required',
                'string',
                'max:50',
            ],

            'delivery_instructions' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'payment_method' => [
                'required',
                'in:Cash,Wallet,Card',
            ],

            'items' => [
                'required',
                'array',
                'min:1',
                'max:100',
            ],

            'items.*.product_id' => [
                'required',
                'integer',
                'exists:products,id',
            ],

            'items.*.quantity' => [
                'required',
                'integer',
                'min:1',
                'max:100',
            ],

            'items.*.special_instructions' => [
                'nullable',
                'string',
                'max:500',
            ],
        ]);

        $order = DB::transaction(
            function () use ($validated, $user) {

                $vendor = Vendor::query()
                    ->whereKey($validated['vendor_id'])
                    ->where('status', 1)
                    ->first();

                if (!$vendor) {
                    throw ValidationException::withMessages([
                        'vendor_id' =>
                            'This vendor is not currently available.',
                    ]);
                }

                if (!$vendor->is_available_for_delivery) {
                    throw ValidationException::withMessages([
                        'vendor_id' =>
                            'This vendor is not currently available for delivery.',
                    ]);
                }

                $totalAmount = 0.0;
                $totalItems = 0;
                $orderItems = [];

                foreach ($validated['items'] as $item) {

                    $product = Product::query()
                        ->lockForUpdate()
                        ->find($item['product_id']);

                    if (
                        !$product ||
                        !$product->is_active ||
                        (int) $product->vendor_id !==
                            (int) $vendor->id
                    ) {
                        throw ValidationException::withMessages([
                            'items' =>
                                'One or more products are no longer available from this vendor.',
                        ]);
                    }

                    $quantity = (int) $item['quantity'];

                    if (
                        $product->stock !== null &&
                        (int) $product->stock < $quantity
                    ) {
                        throw ValidationException::withMessages([
                            'items' =>
                                "{$product->name} does not have enough stock.",
                        ]);
                    }

                    // Match existing mobile placeOrder behavior.
                    $price =
                        $product->sale_price ??
                        $product->price;

                    $price = (float) $price;
                    $lineTotal =
                        $price * $quantity;

                    $totalAmount += $lineTotal;
                    $totalItems += $quantity;

                    $orderItems[] = [
                        'product_id' =>
                            $product->id,

                        'product_name' =>
                            $product->name,

                        'unit_price' =>
                            $price,

                        'quantity' =>
                            $quantity,

                        'total' =>
                            $lineTotal,

                        'special_instructions' =>
                            $item['special_instructions']
                                ?? null,
                    ];
                }

                /*
                 * Keep current mobile business rule:
                 * delivery fee is included before the
                 * minimum-order comparison.
                 */
                $deliveryFee =
                    (float) ($vendor->delivery_fee ?? 0);

                $totalAmount += $deliveryFee;

                if (
                    $totalAmount <
                    (float) $vendor->min_order_amount
                ) {
                    throw ValidationException::withMessages([
                        'items' =>
                            'Minimum order amount is ' .
                            number_format(
                                (float) $vendor->min_order_amount,
                                2
                            ),
                    ]);
                }

                $order = DeliveryOrder::create([
                    'order_code' =>
                        'ORD-' .
                        strtoupper(Str::random(8)),

                    'customer_id' =>
                        $user->id,

                    'vendor_id' =>
                        $vendor->id,

                    'category_id' =>
                        $vendor->category_id,

                    'total_items' =>
                        $totalItems,

                    'total_amount' =>
                        $totalAmount,

                    /*
                     * Vendor must accept/prepare before
                     * delivery dispatch begins.
                     */
                    'status' =>
                        'pending',

                    'pickup_address' =>
                        $vendor->address,

                    'pickup_lat' =>
                        $vendor->lat,

                    'pickup_lng' =>
                        $vendor->lng,

                    'delivery_address' =>
                        $validated['delivery_address'],

                    'delivery_lat' =>
                        $validated['delivery_lat'],

                    'delivery_lng' =>
                        $validated['delivery_lng'],

                    'contact_phone' =>
                        $validated['contact_phone'],

                    'delivery_instructions' =>
                        $validated['delivery_instructions']
                            ?? null,

                    'payment_method' =>
                        $validated['payment_method'],

                    'delivery_fee' =>
                        $deliveryFee,
                ]);

                foreach ($orderItems as $itemData) {
                    $itemData['order_id'] =
                        $order->id;

                    DeliveryOrderItem::create(
                        $itemData
                    );
                }

                return $order;
            }
        );

        return redirect()->route(
            'public.order.confirmation',
            ['order' => $order->id]
        );
    }

    public function confirmation(
        DeliveryOrder $order
    ) {
        if (!auth()->check()) {
            return redirect()->guest(
                route('customer.login')
            );
        }

        if (
            (int) $order->customer_id !==
            (int) auth()->id()
        ) {
            abort(404);
        }

        $order->load([
            'vendor',
            'items',
        ]);

        return inertia(
            'order-confirmation',
            [
                'order' => [
                    'id' =>
                        $order->id,

                    'order_code' =>
                        $order->order_code,

                    'status' =>
                        $order->status,

                    'vendor_name' =>
                        $order->vendor?->name,

                    'total_items' =>
                        $order->total_items,

                    'total_amount' =>
                        (float) $order->total_amount,

                    'delivery_fee' =>
                        (float) ($order->delivery_fee ?? 0),

                    'delivery_address' =>
                        $order->delivery_address,

                    'payment_method' =>
                        $order->payment_method,

                    'created_at' =>
                        optional($order->created_at)
                            ->toIso8601String(),

                    'items' =>
                        $order->items
                            ->map(
                                fn ($item) => [
                                    'id' =>
                                        $item->id,

                                    'product_name' =>
                                        $item->product_name,

                                    'quantity' =>
                                        $item->quantity,

                                    'unit_price' =>
                                        (float) $item->unit_price,

                                    'total' =>
                                        (float) $item->total,
                                ]
                            )
                            ->values(),
                ],
            ]
        );
    }
}
