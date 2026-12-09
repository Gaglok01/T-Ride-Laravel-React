<?php

namespace App\Services\Pricing;

use App\Models\City;
use App\Models\ServiceZone;

class PricingEngineService
{
    public function __construct(
        protected FareResolutionService $resolver,
        protected FareCalculatorService $calculator,
    ) {}

    public function estimate(
        City $city,
        ?ServiceZone $zone,
        string $product,
        string $vehicleCategory,
        float $distanceMeters,
        int $durationSeconds,
        float $surgeMultiplier = 1.0,
        float $discount = 0.0
    ): array {
        $rule = $this->resolver->resolve(
            $city,
            $zone,
            $product,
            $vehicleCategory
        );

        $breakdown = $this->calculator->calculate(
            $rule,
            $distanceMeters,
            $durationSeconds,
            $surgeMultiplier,
            $discount
        );

        return [
            'rule' => $rule,
            'breakdown' => $breakdown,
            'total' => $breakdown['total'],
            'pricing_source' => 'pricing_engine',
        ];
    }
}
