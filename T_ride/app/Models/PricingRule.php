<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PricingRule extends Model
{
    protected $fillable = [
        'name',
        'country',
        'country_code',
        'currency',
        'distance_unit',
        'base_fare',
        'per_km',
        'per_mile',
        'per_minute',
        'min_fare',
        'price_multiplier',
        'surge_multiplier',
        'status',
    ];

    protected $casts = [
        'base_fare' => 'decimal:2',
        'per_km' => 'decimal:2',
        'per_mile' => 'decimal:2',
        'per_minute' => 'decimal:2',
        'min_fare' => 'decimal:2',
        'price_multiplier' => 'decimal:2',
        'surge_multiplier' => 'decimal:2',
    ];

    public function cities(): HasMany
    {
        return $this->hasMany(City::class, 'default_pricing_rule_id');
    }

    public function overrideZones(): HasMany
    {
        return $this->hasMany(ServiceZone::class, 'override_pricing_rule_id');
    }
}
