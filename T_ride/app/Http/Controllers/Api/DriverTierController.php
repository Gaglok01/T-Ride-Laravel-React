<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Driver;
use App\Models\DriverTier;
use App\Models\DriverTierMovement;
use App\Models\Ride;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DriverTierController extends Controller
{
    public function getStats()
    {
        $tiers = DriverTier::withCount('drivers')->get();
        
        $data = $tiers->map(function($tier) {
            return [
                'name' => $tier->name,
                'drivers' => $tier->drivers_count,
                'color' => $tier->color,
                'metrics' => [
                    'rating' => $tier->min_rating,
                    'completion' => $tier->min_completion_rate . '%',
                    'trips' => $tier->min_trips_30d,
                    'bonus' => $tier->bonus_multiplier > 1 ? '+' . (($tier->bonus_multiplier - 1) * 100) . '%' : 'None',
                    'multiplier' => $tier->bonus_multiplier . 'x'
                ]
            ];
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function getRules()
    {
        $rules = DriverTier::all();
        
        // Seed if empty
        if ($rules->isEmpty()) {
            $this->seedTiers();
            $rules = DriverTier::all();
        }

        return response()->json(['success' => true, 'data' => $rules]);
    }

    public function updateRule(Request $request, DriverTier $tier)
    {
        $data = $request->validate([
            'min_rating' => 'required|numeric|min:0|max:5',
            'min_completion_rate' => 'required|numeric|min:0|max:100',
            'min_trips_30d' => 'required|integer|min:0',
            'max_cancellations_30d' => 'required|integer|min:0',
            'bonus_multiplier' => 'required|numeric|min:0',
            'surge_access' => 'nullable|string|max:255',
            'is_stackable' => 'nullable|boolean',
        ]);

        $tier->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Tier rule updated.',
            'data' => $tier->fresh(),
        ]);
    }


    public function getMovements()
    {
        $movements = DriverTierMovement::with('driver')
            ->latest()
            ->take(20)
            ->get()
            ->map(function($m) {
                return [
                    'name' => $m->driver->name,
                    'from' => $m->from_tier,
                    'to' => $m->to_tier,
                    'reason' => $m->reason,
                    'date' => $m->created_at->diffForHumans(),
                    'dir' => $m->direction
                ];
            });

        return response()->json(['success' => true, 'data' => $movements]);
    }

    public function recalculate()
    {
        $tiers = DriverTier::orderByDesc('min_rating')
            ->orderByDesc('min_completion_rate')
            ->orderByDesc('min_trips_30d')
            ->get();

        $since = Carbon::now()->subDays(30);
        $updated = 0;
        $unchanged = 0;

        DB::transaction(function () use ($tiers, $since, &$updated, &$unchanged) {
            Driver::query()->chunkById(100, function ($drivers) use ($tiers, $since, &$updated, &$unchanged) {
                foreach ($drivers as $driver) {
                    $rating = Ride::where('driver_id', $driver->id)
                        ->whereNotNull('rating')
                        ->where('rating', '>', 0)
                        ->avg('rating');

                    $rating = $rating !== null
                        ? round((float) $rating, 2)
                        : round((float) ($driver->rating ?? 0), 2);

                    $completed30d = Ride::where('driver_id', $driver->id)
                        ->where('status', 'completed')
                        ->where('completed_at', '>=', $since)
                        ->count();

                    $accepted30d = Ride::where('driver_id', $driver->id)
                        ->whereIn('status', ['accepted', 'arrived', 'ongoing', 'completed'])
                        ->where('created_at', '>=', $since)
                        ->count();

                    $cancelled30d = Ride::where('driver_id', $driver->id)
                        ->where('status', 'cancelled')
                        ->where('created_at', '>=', $since)
                        ->count();

                    $outcome30d = $accepted30d + $cancelled30d;

                    $completionRate = $outcome30d > 0
                        ? round(($completed30d / $outcome30d) * 100, 2)
                        : 0;

                    $newTier = $tiers->first(function ($tier) use ($rating, $completionRate, $completed30d, $cancelled30d) {
                        return $rating >= (float) $tier->min_rating
                            && $completionRate >= (float) $tier->min_completion_rate
                            && $completed30d >= (int) $tier->min_trips_30d
                            && $cancelled30d <= (int) $tier->max_cancellations_30d;
                    });

                    if (!$newTier) {
                        $newTier = DriverTier::where('name', 'Silver')->first() ?? $tiers->last();
                    }

                    $oldTierId = $driver->driver_tier_id;

                    $driver->rating = $rating;
                    $driver->completion_rate = $completionRate;
                    $driver->trips = max((int) $driver->trips, (int) Ride::where('driver_id', $driver->id)->where('status', 'completed')->count());
                    $driver->driver_tier_id = $newTier?->id;
                    $driver->save();

                    if ((int) $oldTierId !== (int) $driver->driver_tier_id) {
                        DriverTierMovement::create([
                            'driver_id' => $driver->id,
                            'from_tier' => $oldTierId,
                            'to_tier' => $driver->driver_tier_id,
                            'direction' => $oldTierId ? 'neutral' : 'up',
                            'reason' => "Auto recalculated: rating {$rating}, completion {$completionRate}%, trips {$completed30d}, cancellations {$cancelled30d}",
                        ]);
                        $updated++;
                    } else {
                        $unchanged++;
                    }
                }
            });
        });

        return response()->json([
            'success' => true,
            'message' => 'Driver tiers recalculated.',
            'updated' => $updated,
            'unchanged' => $unchanged,
        ]);
    }

    private function seedTiers()
    {
        $tiers = [
            [
                'name' => 'Diamond',
                'color' => 'blue',
                'min_rating' => 4.9,
                'min_completion_rate' => 98.00,
                'min_trips_30d' => 500,
                'max_cancellations_30d' => 1,
                'surge_access' => 'All Zones',
                'is_stackable' => true,
                'bonus_multiplier' => 2.00,
            ],
            [
                'name' => 'Platinum',
                'color' => 'yellow',
                'min_rating' => 4.7,
                'min_completion_rate' => 95.00,
                'min_trips_30d' => 300,
                'max_cancellations_30d' => 3,
                'surge_access' => 'Priority',
                'is_stackable' => true,
                'bonus_multiplier' => 1.50,
            ],
            [
                'name' => 'Gold',
                'color' => 'orange',
                'min_rating' => 4.5,
                'min_completion_rate' => 90.00,
                'min_trips_30d' => 150,
                'max_cancellations_30d' => 5,
                'surge_access' => 'Standard',
                'is_stackable' => true,
                'bonus_multiplier' => 1.20,
            ],
            [
                'name' => 'Silver',
                'color' => 'silver',
                'min_rating' => 4.0,
                'min_completion_rate' => 85.00,
                'min_trips_30d' => 50,
                'max_cancellations_30d' => 8,
                'surge_access' => 'Limited',
                'is_stackable' => false,
                'bonus_multiplier' => 1.00,
            ],
        ];

        foreach ($tiers as $tier) {
            DriverTier::updateOrCreate(['name' => $tier['name']], $tier);
        }
    }
}
