<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryOrder extends Model
{
    protected $fillable = [
        'order_code',
        'customer_id',
        'vendor_id',
        'driver_id',
        'category_id',
        'eligible_product_id',
        'total_items',
        'subtotal',
        'discount_amount',
        'promotion_id',
        'promo_code',
        'total_amount',
        'status',
        'pickup_address',
        'pickup_lat',
        'pickup_lng',
        'delivery_address',
        'delivery_lat',
        'delivery_lng',
        'contact_phone',
        'delivery_instructions',
        'payment_method',
        'delivery_fee',
        'package_photo',
        'proof_of_delivery',
        'assigned_at',
        'pickup_confirmed_at',
        'delivered_at'
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'assigned_at' => 'datetime',
        'pickup_confirmed_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(DeliveryOrderItem::class, 'order_id');
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function driver()
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function eligibleProduct()
    {
        return $this->belongsTo(
            \App\Models\EligibleProduct::class,
            'eligible_product_id'
        );
    }
}
