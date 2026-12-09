<?php

namespace App\Services\Pricing;

use App\Models\PricingRule;

class FareCalculatorService
{
    public function calculate(
        PricingRule $rule,
        float $distanceMeters,
        int $durationSeconds,
        float $dynamicSurgeMultiplier = 1.0,
        float $discount = 0.0
    ): array {
        $distanceKm = $distanceMeters / 1000;
        $distanceMiles = $distanceMeters / 1609.344;
        $durationMinutes = $durationSeconds / 60;

        $unit = $rule->distance_unit ?: 'km';

        $billableDistance = $unit === 'mile' ? $distanceMiles : $distanceKm;
        $distanceRate = $unit === 'mile'
            ? (float) ($rule->per_mile ?? 0)
            : (float) ($rule->per_km ?? 0);

        $baseFare = (float) $rule->base_fare;
        $distanceFare = $billableDistance * $distanceRate;
        $timeFare = $durationMinutes * (float) $rule->per_minute;

        $subtotal = $baseFare + $distanceFare + $timeFare;

        $minFare = (float) $rule->min_fare;
        $subtotalAfterMinimum = max($subtotal, $minFare);

        $ruleMultiplier = (float) ($rule->price_multiplier ?: 1);
        $ruleSurge = (float) ($rule->surge_multiplier ?: 1);
        $effectiveMultiplier = max(1, $ruleMultiplier * $ruleSurge * $dynamicSurgeMultiplier);

        $totalBeforeDiscount = $subtotalAfterMinimum * $effectiveMultiplier;
        $finalTotal = max(0, $totalBeforeDiscount - $discount);

        $roundedTotal = $this->roundForCurrency($finalTotal, $rule->currency);

        return [
            'pricing_rule_id' => $rule->id,
            'pricing_rule_name' => $rule->name,
            'product' => $rule->product,
            'vehicle_category' => $rule->vehicle_category,
            'currency' => $rule->currency,
            'distance_unit' => $unit,

            'distance_meters' => round($distanceMeters, 2),
            'distance_km' => round($distanceKm, 3),
            'distance_miles' => round($distanceMiles, 3),
            'billable_distance' => round($billableDistance, 3),
            'duration_seconds' => $durationSeconds,
            'duration_minutes' => round($durationMinutes, 2),

            'base_fare' => round($baseFare, 2),
            'distance_rate' => round($distanceRate, 2),
            'distance_fare' => round($distanceFare, 2),
            'per_minute' => round((float) $rule->per_minute, 2),
            'time_fare' => round($timeFare, 2),
            'subtotal' => round($subtotal, 2),
            'minimum_fare' => round($minFare, 2),
            'subtotal_after_minimum' => round($subtotalAfterMinimum, 2),

            'price_multiplier' => round($ruleMultiplier, 2),
            'rule_surge_multiplier' => round($ruleSurge, 2),
            'dynamic_surge_multiplier' => round($dynamicSurgeMultiplier, 2),
            'effective_multiplier' => round($effectiveMultiplier, 2),
            'total_before_discount' => round($totalBeforeDiscount, 2),
            'discount' => round($discount, 2),

            'total' => $roundedTotal,
        ];
    }

    private function roundForCurrency(float $amount, ?string $currency): float
    {
        $zeroDecimalCurrencies = ['XOF', 'JPY', 'KRW'];

        if (in_array($currency, $zeroDecimalCurrencies, true)) {
            return round($amount, 0);
        }

        return round($amount, 2);
    }
}
