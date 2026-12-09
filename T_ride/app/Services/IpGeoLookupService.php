<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class IpGeoLookupService
{
    public function lookup(?string $ip): array
    {
        if (!$ip || in_array($ip, ['127.0.0.1', '::1'])) {
            return [];
        }

        return Cache::remember("ip_geo_lookup_{$ip}", now()->addDays(14), function () use ($ip) {
            try {
                $res = Http::timeout(3)->get("http://ip-api.com/json/{$ip}", [
                    'fields' => 'status,message,country,regionName,city,timezone,isp,query',
                ]);

                if (!$res->ok()) {
                    return [];
                }

                $data = $res->json();

                if (($data['status'] ?? null) !== 'success') {
                    return [];
                }

                return [
                    'city' => $data['city'] ?? null,
                    'region' => $data['regionName'] ?? null,
                    'country' => $data['country'] ?? null,
                    'timezone' => $data['timezone'] ?? null,
                    'isp' => $data['isp'] ?? null,
                ];
            } catch (\Throwable $e) {
                return [];
            }
        });
    }
}
