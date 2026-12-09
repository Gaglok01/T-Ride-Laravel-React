<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class VinDecoderService
{
    public function decode(?string $vin): array
    {
        $vin = strtoupper(trim((string) $vin));

        if (strlen($vin) !== 17) {
            return [];
        }

        try {
            $url = "https://vpic.nhtsa.dot.gov/api/vehicles/DecodeVinValues/{$vin}?format=json";
            $response = Http::timeout(8)->get($url);

            if (!$response->successful()) {
                return [];
            }

            $data = $response->json();
            $row = $data['Results'][0] ?? [];

            return [
                'make' => $row['Make'] ?? null,
                'model' => $row['Model'] ?? null,
                'year' => $row['ModelYear'] ?? null,
                'body_class' => $row['BodyClass'] ?? null,
                'vehicle_type' => $row['VehicleType'] ?? null,
            ];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
