<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    protected $fillable = [
        'code',
        'service_type',
        'vendor_id',
        'type',
        'value',
        'minimum_amount',
        'maximum_discount',
        'free_delivery',
        'is_featured',
        'title',
        'description',
        'current_uses',
        'max_uses',
        'valid_until',
        'status',
        'total_discount_given',
    ];

    protected $casts = [
        'valid_until' => 'date',
        'value' => 'decimal:2',
        'minimum_amount' => 'decimal:2',
        'maximum_discount' => 'decimal:2',
        'total_discount_given' => 'decimal:2',
        'free_delivery' => 'boolean',
        'is_featured' => 'boolean',
    ];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function isValid(): bool
    {
        return $this->status === 'active'
            && $this->valid_until >= now()->startOfDay()
            && (
                $this->max_uses === null ||
                $this->current_uses < $this->max_uses
            );
    }

    public function appliesToDeliveryVendor(?int $vendorId = null): bool
    {
        if (!$this->isValid()) {
            return false;
        }

        if (
            $this->service_type !== null &&
            $this->service_type !== 'delivery'
        ) {
            return false;
        }

        if (
            $this->vendor_id !== null &&
            $vendorId !== null &&
            (int) $this->vendor_id !== (int) $vendorId
        ) {
            return false;
        }

        return true;
    }
}
