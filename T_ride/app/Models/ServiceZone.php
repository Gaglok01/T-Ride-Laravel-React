<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceZone extends Model
{
    protected $fillable = [
        'city_id',
        'use_city_pricing',
        'override_pricing_rule_id',
        'name',
        'place_id',
        'formatted_address',
        'description',
        'boundaries',
        'center_lat',
        'center_lng',
        'radius_meters',
        'demand_level',
        'surge_multiplier',
        'dispatch_radius_meters',
        'services',
        'price_multiplier',
        'base_fare',
        'per_km',
        'per_mile',
        'per_minute',
        'min_fare',
        'status'
    ];

    protected $casts = [
        'use_city_pricing' => 'boolean',
        'boundaries' => 'array',
        'center_lat' => 'float',
        'center_lng' => 'float',
        'radius_meters' => 'integer',
        'surge_multiplier' => 'decimal:2',
        'dispatch_radius_meters' => 'integer',
        'services' => 'array',
        'price_multiplier' => 'decimal:2',
        'base_fare' => 'decimal:2',
        'per_km' => 'decimal:2',
        'per_mile' => 'decimal:2',
        'per_minute' => 'decimal:2',
        'min_fare' => 'decimal:2',
    ];

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function overridePricingRule(): BelongsTo
    {
        return $this->belongsTo(PricingRule::class, 'override_pricing_rule_id');
    }

    public function zonePricingRules(): HasMany
    {
        return $this->hasMany(ServiceZonePricingRule::class);
    }

    public function effectivePricingRule(): ?PricingRule
    {
        if (!$this->use_city_pricing && $this->overridePricingRule) {
            return $this->overridePricingRule;
        }

        return $this->city?->defaultPricingRule;
    }
}
