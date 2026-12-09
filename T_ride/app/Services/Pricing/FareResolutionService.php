<?php

namespace App\Services\Pricing;

use App\Models\City;
use App\Models\PricingRule;
use App\Models\ServiceZone;
use App\Models\CityPricingRule;
use App\Models\ServiceZonePricingRule;
use RuntimeException;

class FareResolutionService
{
    public function resolve(
        City $city,
        ?ServiceZone $zone,
        string $product = 'ride',
        string $vehicleType = 'standard'
    ): PricingRule {
        if ($zone && !$zone->use_city_pricing) {
            $zoneRule = ServiceZonePricingRule::with('pricingRule')
                ->where('service_zone_id', $zone->id)
                ->where('product', $product)
                ->where('vehicle_type', $vehicleType)
                ->first();

            if ($zoneRule?->pricingRule) {
                return $zoneRule->pricingRule;
            }
        }

        $cityRule = CityPricingRule::with('pricingRule')
            ->where('city_id', $city->id)
            ->where('product', $product)
            ->where('vehicle_type', $vehicleType)
            ->first();

        if ($cityRule?->pricingRule) {
            return $cityRule->pricingRule;
        }

        $countryRule = PricingRule::where('status', 'active')
            ->where('country_code', $city->country_code)
            ->where('product', $product)
            ->where('vehicle_category', $vehicleType)
            ->first();

        if ($countryRule) {
            return $countryRule;
        }

        $companyRule = PricingRule::where('status', 'active')
            ->where('product', $product)
            ->where('vehicle_category', $vehicleType)
            ->orderBy('id')
            ->first();

        if ($companyRule) {
            return $companyRule;
        }

        throw new RuntimeException("No pricing rule found for {$product}/{$vehicleType}");
    }
}
