<?php

namespace App\Services;

use App\Models\Driver;

class DriverEligibilityService
{
    public function calculate(Driver $driver): array
    {
        $vinData = app(VinDecoderService::class)->decode($driver->vehicle_vin ?? null);

        $make = strtolower((string) ($vinData['make'] ?? $driver->vehicle_make ?? ''));
        $model = strtolower((string) ($vinData['model'] ?? $driver->vehicle_model ?? ''));
        $year = (int) ($vinData['year'] ?? $driver->vehicle_year ?? 0);
        $bodyClass = strtolower((string) ($vinData['body_class'] ?? ''));

        $products = [];

        $products[] = 'Courier';
        $products[] = 'Delivery';

        if ($year >= 2012) {
            $products[] = 'T-Go';
        }

        if ($year >= 2014 && $this->isXL($bodyClass, $model)) {
            $products[] = 'T-XL';
        }

        if ($year >= 2017) {
            $products[] = 'T-Comfort';
        }

        if ($year >= 2018 && $this->isPremium($make)) {
            $products[] = 'T-Elite';
        }

        return array_values(array_unique($products));
    }

    private function isXL(string $bodyClass, string $model): bool
    {
        if (
            str_contains($bodyClass, 'suv') ||
            str_contains($bodyClass, 'mpv') ||
            str_contains($bodyClass, 'van') ||
            str_contains($bodyClass, 'minivan') ||
            str_contains($bodyClass, 'multipurpose')
        ) {
            return true;
        }

        $xlModels = [
            'suburban', 'tahoe', 'expedition', 'navigator',
            'yukon', 'sequoia', 'pilot', 'highlander',
            'explorer', 'pathfinder', 'durango', 'traverse',
            'telluride', 'palisade', 'odyssey', 'sienna',
            'pacifica', 'carnival', 'armada', 'escalade',
            'gle', 'gls', 'x7', 'qx60', 'qx80', 'cr-v'
        ];

        foreach ($xlModels as $xl) {
            if (str_contains($model, $xl)) {
                return true;
            }
        }

        return false;
    }

    private function isPremium(string $make): bool
    {
        $premiumMakes = [
            'lexus', 'mercedes', 'bmw', 'audi',
            'tesla', 'cadillac', 'lincoln',
            'genesis', 'infiniti', 'volvo',
            'porsche', 'land rover'
        ];

        foreach ($premiumMakes as $premium) {
            if (str_contains($make, $premium)) {
                return true;
            }
        }

        return false;
    }
}
