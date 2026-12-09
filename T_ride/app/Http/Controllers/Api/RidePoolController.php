<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\RidePool;
use App\Models\PoolingSetting;
use App\Models\Driver;

class RidePoolController extends Controller
{
    public function getDashboardData()
    {
        $settings = PoolingSetting::first();

        $demoIds = [
            'POOL-001',
            'POOL-002',
            'POOL-003',
            'POOL-004',
        ];

        $query = RidePool::query()
            ->whereNotIn('pool_custom_id', $demoIds);

        $realPools = (clone $query)
            ->with('driver')
            ->orderByDesc('id')
            ->get();

        $pools = $realPools->map(function ($pool) {
            $riders = is_array($pool->riders)
                ? $pool->riders
                : [];

            return [
                'id' => $pool->pool_custom_id,
                'db_id' => $pool->id,
                'riders' => $riders,
                'driver' => optional($pool->driver)->name,
                'overlap' => $pool->route_overlap . '%',
                'detour' => $pool->detour_distance . ' km',
                'savings' => '$' .
                    number_format($pool->savings_per_rider, 2) .
                    ' ea',
                'eta' => $pool->eta_minutes . ' min',
                'status' => $pool->status,
                'capacity' => count($riders) .
                    '/' . $pool->total_seats,
                'strategy' => $pool->allocation_strategy,
                'is_smart' => (bool) $pool->capacity_confirmed,
            ];
        });

        $active = $realPools->filter(function ($pool) {
            return !in_array(
                strtolower(trim((string) $pool->status)),
                ['completed', 'cancelled', 'canceled'],
                true
            );
        });

        $stats = [
            'active_pools' => $active->count(),
            'match_rate' => null,
            'rider_savings' => $realPools->sum(function ($pool) {
                return (float) $pool->savings_per_rider *
                    count(is_array($pool->riders)
                        ? $pool->riders
                        : []);
            }),
            'avg_overlap' => $realPools->count()
                ? round($realPools->avg('route_overlap'), 2)
                : null,
            'avg_detour' => $realPools->count()
                ? round($realPools->avg('detour_distance'), 2)
                : null,
            'wait_match' => null,
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'stats' => $stats,
                'pools' => $pools,
                'settings' => $settings,
            ],
        ]);
    }

    public function show($id)
    {
        $pool = RidePool::with('driver')->where('id', $id)->orWhere('pool_custom_id', $id)->firstOrFail();
        
        return response()->json([
            'success' => true,
            'data' => $pool
        ]);
    }

    public function updateSettings(Request $request)
    {
        $settings = PoolingSetting::first();
        if (!$settings) {
            $settings = new PoolingSetting();
        }
        
        $settings->fill($request->all());
        $settings->save();

        return response()->json([
            'success' => true,
            'message' => 'Settings updated successfully',
            'data' => $settings
        ]);
    }
}
