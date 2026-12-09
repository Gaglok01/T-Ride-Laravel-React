<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\City;
use App\Models\CityPricingRule;
use App\Models\ServiceZonePricingRule;
use App\Models\PricingRule;
use App\Models\ServiceZone;
use App\Models\TransportationHub;
use App\Models\RestrictedArea;
use App\Models\ExpansionPlan;

class CityZoneController extends Controller
{
    // ==================== CITIES ====================

    public function getCities(Request $request)
    {
        $query = City::withCount(['serviceZones', 'transportationHubs', 'restrictedAreas']);

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('country', 'like', "%{$search}%");
            });
        }

        if ($request->has('status') && in_array($request->status, ['active', 'inactive'])) {
            $query->where('status', $request->status);
        }

        if ($request->has('country')) {
            $query->where('country', $request->country);
        }

        $stats = [
            'total_cities' => City::count(),
            'active_cities' => City::where('status', 'active')->count(),
            'total_zones' => ServiceZone::count(),
            'total_countries' => City::distinct('country')->count('country'),
        ];

        return response()->json([
            'status' => true,
            'stats' => $stats,
            'data' => $query->latest()->get()
        ]);
    }

    public function storeCity(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'country_code' => 'nullable|string|max:10',
            'state' => 'nullable|string|max:255',
            'state_code' => 'nullable|string|max:20',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'place_id' => 'nullable|string|max:255',
            'timezone' => 'nullable|string|max:100',
            'currency' => 'nullable|string|max:10',
            'distance_unit' => 'nullable|in:km,mile',
            'services' => 'nullable|array',
            'status' => 'required|in:active,inactive'
        ]);

        $city = City::create($request->all());

        return response()->json([
            'status' => true,
            'message' => 'City created successfully',
            'data' => $city
        ]);
    }

    public function showCity($id)
    {
        $city = City::with(['serviceZones', 'transportationHubs', 'restrictedAreas'])->find($id);

        if (!$city) {
            return response()->json(['status' => false, 'message' => 'City not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $city
        ]);
    }

    public function updateCity(Request $request, $id)
    {
        $city = City::find($id);
        if (!$city) {
            return response()->json(['status' => false, 'message' => 'City not found'], 404);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'country_code' => 'nullable|string|max:10',
            'state' => 'nullable|string|max:255',
            'state_code' => 'nullable|string|max:20',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'place_id' => 'nullable|string|max:255',
            'timezone' => 'nullable|string|max:100',
            'currency' => 'nullable|string|max:10',
            'distance_unit' => 'nullable|in:km,mile',
            'services' => 'nullable|array',
            'status' => 'required|in:active,inactive'
        ]);

        $city->update($request->all());

        return response()->json([
            'status' => true,
            'message' => 'City updated successfully',
            'data' => $city
        ]);
    }

    public function updateCityStatus(Request $request, $id)
    {
        $city = City::find($id);
        if (!$city) {
            return response()->json(['status' => false, 'message' => 'City not found'], 404);
        }

        $request->validate([
            'status' => 'required|in:active,inactive'
        ]);

        $city->status = $request->status;
        $city->save();

        return response()->json([
            'status' => true,
            'message' => 'City status updated successfully'
        ]);
    }

    public function destroyCity($id)
    {
        $city = City::find($id);
        if (!$city) {
            return response()->json(['status' => false, 'message' => 'City not found'], 404);
        }

        $city->delete();

        return response()->json([
            'status' => true,
            'message' => 'City deleted successfully'
        ]);
    }

    // ==================== SERVICE ZONES ====================

    public function getServiceZones(Request $request)
    {
        $query = ServiceZone::with('city');

        if ($request->has('city_id')) {
            $query->where('city_id', $request->city_id);
        }

        if ($request->has('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        if ($request->has('status') && in_array($request->status, ['active', 'inactive'])) {
            $query->where('status', $request->status);
        }

        return response()->json([
            'status' => true,
            'data' => $query->latest()->get()
        ]);
    }

    public function storeServiceZone(Request $request)
    {
        $request->validate([
            'city_id' => 'required|exists:cities,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'boundaries' => 'nullable|array',
            'center_lat' => 'nullable|numeric',
            'center_lng' => 'nullable|numeric',
            'radius_meters' => 'nullable|integer|min:100',
            'demand_level' => 'nullable|string|max:50',
            'price_multiplier' => 'required|numeric|min:0.1|max:10',
            'base_fare' => 'nullable|numeric|min:0',
            'per_km' => 'nullable|numeric|min:0',
            'per_mile' => 'nullable|numeric|min:0',
            'per_minute' => 'nullable|numeric|min:0',
            'min_fare' => 'nullable|numeric|min:0',
            'surge_multiplier' => 'nullable|numeric|min:1|max:10',
            'dispatch_radius_meters' => 'nullable|integer|min:100',
            'services' => 'nullable|array',
            'status' => 'required|in:active,inactive'
        ]);

        $zone = ServiceZone::create($request->all());

        return response()->json([
            'status' => true,
            'message' => 'Service zone created successfully',
            'data' => $zone->load('city')
        ]);
    }

    public function showServiceZone($id)
    {
        $zone = ServiceZone::with('city')->find($id);

        if (!$zone) {
            return response()->json(['status' => false, 'message' => 'Service zone not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $zone
        ]);
    }

    public function updateServiceZone(Request $request, $id)
    {
        $zone = ServiceZone::find($id);
        if (!$zone) {
            return response()->json(['status' => false, 'message' => 'Service zone not found'], 404);
        }

        $request->validate([
            'city_id' => 'required|exists:cities,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'boundaries' => 'nullable|array',
            'center_lat' => 'nullable|numeric',
            'center_lng' => 'nullable|numeric',
            'radius_meters' => 'nullable|integer|min:100',
            'demand_level' => 'nullable|string|max:50',
            'price_multiplier' => 'required|numeric|min:0.1|max:10',
            'base_fare' => 'nullable|numeric|min:0',
            'per_km' => 'nullable|numeric|min:0',
            'per_mile' => 'nullable|numeric|min:0',
            'per_minute' => 'nullable|numeric|min:0',
            'min_fare' => 'nullable|numeric|min:0',
            'surge_multiplier' => 'nullable|numeric|min:1|max:10',
            'dispatch_radius_meters' => 'nullable|integer|min:100',
            'services' => 'nullable|array',
            'status' => 'required|in:active,inactive'
        ]);

        $zone->update($request->all());

        return response()->json([
            'status' => true,
            'message' => 'Service zone updated successfully',
            'data' => $zone->load('city')
        ]);
    }

    public function updateServiceZoneStatus(Request $request, $id)
    {
        $zone = ServiceZone::find($id);
        if (!$zone) {
            return response()->json(['status' => false, 'message' => 'Service zone not found'], 404);
        }

        $request->validate([
            'status' => 'required|in:active,inactive'
        ]);

        $zone->status = $request->status;
        $zone->save();

        return response()->json([
            'status' => true,
            'message' => 'Service zone status updated successfully'
        ]);
    }

    public function destroyServiceZone($id)
    {
        $zone = ServiceZone::find($id);
        if (!$zone) {
            return response()->json(['status' => false, 'message' => 'Service zone not found'], 404);
        }

        $zone->delete();

        return response()->json([
            'status' => true,
            'message' => 'Service zone deleted successfully'
        ]);
    }

    // ==================== TRANSPORTATION HUBS ====================

    public function getTransportationHubs(Request $request)
    {
        $query = TransportationHub::with('city');

        if ($request->has('city_id')) {
            $query->where('city_id', $request->city_id);
        }

        if ($request->has('type') && in_array($request->type, ['airport', 'hub', 'station'])) {
            $query->where('type', $request->type);
        }

        if ($request->has('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        if ($request->has('status') && in_array($request->status, ['active', 'inactive'])) {
            $query->where('status', $request->status);
        }

        return response()->json([
            'status' => true,
            'data' => $query->latest()->get()
        ]);
    }

    public function storeTransportationHub(Request $request)
    {
        $request->validate([
            'city_id' => 'required|exists:cities,id',
            'name' => 'required|string|max:255',
            'type' => 'required|in:airport,hub,station',
            'pickup_fee' => 'required|numeric|min:0',
            'queue_capacity' => 'required|integer|min:1',
            'coordinates' => 'nullable|array',
            'status' => 'required|in:active,inactive'
        ]);

        $hub = TransportationHub::create($request->all());

        return response()->json([
            'status' => true,
            'message' => 'Transportation hub created successfully',
            'data' => $hub->load('city')
        ]);
    }

    public function showTransportationHub($id)
    {
        $hub = TransportationHub::with('city')->find($id);

        if (!$hub) {
            return response()->json(['status' => false, 'message' => 'Transportation hub not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $hub
        ]);
    }

    public function updateTransportationHub(Request $request, $id)
    {
        $hub = TransportationHub::find($id);
        if (!$hub) {
            return response()->json(['status' => false, 'message' => 'Transportation hub not found'], 404);
        }

        $request->validate([
            'city_id' => 'required|exists:cities,id',
            'name' => 'required|string|max:255',
            'type' => 'required|in:airport,hub,station',
            'pickup_fee' => 'required|numeric|min:0',
            'queue_capacity' => 'required|integer|min:1',
            'coordinates' => 'nullable|array',
            'status' => 'required|in:active,inactive'
        ]);

        $hub->update($request->all());

        return response()->json([
            'status' => true,
            'message' => 'Transportation hub updated successfully',
            'data' => $hub->load('city')
        ]);
    }

    public function updateTransportationHubStatus(Request $request, $id)
    {
        $hub = TransportationHub::find($id);
        if (!$hub) {
            return response()->json(['status' => false, 'message' => 'Transportation hub not found'], 404);
        }

        $request->validate([
            'status' => 'required|in:active,inactive'
        ]);

        $hub->status = $request->status;
        $hub->save();

        return response()->json([
            'status' => true,
            'message' => 'Transportation hub status updated successfully'
        ]);
    }

    public function destroyTransportationHub($id)
    {
        $hub = TransportationHub::find($id);
        if (!$hub) {
            return response()->json(['status' => false, 'message' => 'Transportation hub not found'], 404);
        }

        $hub->delete();

        return response()->json([
            'status' => true,
            'message' => 'Transportation hub deleted successfully'
        ]);
    }

    // ==================== RESTRICTED AREAS ====================

    public function getRestrictedAreas(Request $request)
    {
        $query = RestrictedArea::with('city');

        if ($request->has('city_id')) {
            $query->where('city_id', $request->city_id);
        }

        if ($request->has('restriction_type') && in_array($request->restriction_type, ['no_entry', 'time_based', 'pickup_only', 'dropoff_only'])) {
            $query->where('restriction_type', $request->restriction_type);
        }

        if ($request->has('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        if ($request->has('status') && in_array($request->status, ['active', 'inactive'])) {
            $query->where('status', $request->status);
        }

        return response()->json([
            'status' => true,
            'data' => $query->latest()->get()
        ]);
    }

    public function storeRestrictedArea(Request $request)
    {
        $request->validate([
            'city_id' => 'required|exists:cities,id',
            'name' => 'required|string|max:255',
            'restriction_type' => 'required|in:no_entry,time_based,pickup_only,dropoff_only',
            'reason' => 'nullable|string|max:255',
            'effective_period' => 'nullable|string|max:255',
            'boundaries' => 'nullable|array',
            'status' => 'required|in:active,inactive'
        ]);

        $area = RestrictedArea::create($request->all());

        return response()->json([
            'status' => true,
            'message' => 'Restricted area created successfully',
            'data' => $area->load('city')
        ]);
    }

    public function showRestrictedArea($id)
    {
        $area = RestrictedArea::with('city')->find($id);

        if (!$area) {
            return response()->json(['status' => false, 'message' => 'Restricted area not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $area
        ]);
    }

    public function updateRestrictedArea(Request $request, $id)
    {
        $area = RestrictedArea::find($id);
        if (!$area) {
            return response()->json(['status' => false, 'message' => 'Restricted area not found'], 404);
        }

        $request->validate([
            'city_id' => 'required|exists:cities,id',
            'name' => 'required|string|max:255',
            'restriction_type' => 'required|in:no_entry,time_based,pickup_only,dropoff_only',
            'reason' => 'nullable|string|max:255',
            'effective_period' => 'nullable|string|max:255',
            'boundaries' => 'nullable|array',
            'status' => 'required|in:active,inactive'
        ]);

        $area->update($request->all());

        return response()->json([
            'status' => true,
            'message' => 'Restricted area updated successfully',
            'data' => $area->load('city')
        ]);
    }

    public function updateRestrictedAreaStatus(Request $request, $id)
    {
        $area = RestrictedArea::find($id);
        if (!$area) {
            return response()->json(['status' => false, 'message' => 'Restricted area not found'], 404);
        }

        $request->validate([
            'status' => 'required|in:active,inactive'
        ]);

        $area->status = $request->status;
        $area->save();

        return response()->json([
            'status' => true,
            'message' => 'Restricted area status updated successfully'
        ]);
    }

    public function destroyRestrictedArea($id)
    {
        $area = RestrictedArea::find($id);
        if (!$area) {
            return response()->json(['status' => false, 'message' => 'Restricted area not found'], 404);
        }

        $area->delete();

        return response()->json([
            'status' => true,
            'message' => 'Restricted area deleted successfully'
        ]);
    }

    // ==================== EXPANSION PLANS ====================

    public function getExpansionPlans(Request $request)
    {
        $query = ExpansionPlan::query();

        if ($request->has('stage') && in_array($request->stage, ['research', 'partnerships', 'licensing', 'launch_prep', 'launched'])) {
            $query->where('stage', $request->stage);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('city_name', 'like', "%{$search}%")
                  ->orWhere('country', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'status' => true,
            'data' => $query->orderBy('progress', 'desc')->get()
        ]);
    }

    public function storeExpansionPlan(Request $request)
    {
        $request->validate([
            'city_name' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'stage' => 'required|in:research,partnerships,licensing,launch_prep,launched',
            'progress' => 'required|integer|min:0|max:100',
            'target_launch_date' => 'nullable|date',
            'notes' => 'nullable|string'
        ]);

        $plan = ExpansionPlan::create($request->all());

        return response()->json([
            'status' => true,
            'message' => 'Expansion plan created successfully',
            'data' => $plan
        ]);
    }

    public function showExpansionPlan($id)
    {
        $plan = ExpansionPlan::find($id);

        if (!$plan) {
            return response()->json(['status' => false, 'message' => 'Expansion plan not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $plan
        ]);
    }

    public function updateExpansionPlan(Request $request, $id)
    {
        $plan = ExpansionPlan::find($id);
        if (!$plan) {
            return response()->json(['status' => false, 'message' => 'Expansion plan not found'], 404);
        }

        $request->validate([
            'city_name' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'stage' => 'required|in:research,partnerships,licensing,launch_prep,launched',
            'progress' => 'required|integer|min:0|max:100',
            'target_launch_date' => 'nullable|date',
            'notes' => 'nullable|string'
        ]);

        $plan->update($request->all());

        return response()->json([
            'status' => true,
            'message' => 'Expansion plan updated successfully',
            'data' => $plan
        ]);
    }

    public function destroyExpansionPlan($id)
    {
        $plan = ExpansionPlan::find($id);
        if (!$plan) {
            return response()->json(['status' => false, 'message' => 'Expansion plan not found'], 404);
        }

        $plan->delete();

        return response()->json([
            'status' => true,
            'message' => 'Expansion plan deleted successfully'
        ]);
    }

    // ==================== DASHBOARD STATS ====================

    public function getDashboardStats()
    {
        $stats = [
            'active_cities' => City::where('status', 'active')->count(),
            'total_zones' => ServiceZone::count(),
            'total_countries' => City::distinct('country')->count('country'),
            'total_hubs' => TransportationHub::count(),
            'restricted_areas' => RestrictedArea::where('status', 'active')->count(),
            'expansion_pipeline' => ExpansionPlan::where('stage', '!=', 'launched')->count(),
        ];

        return response()->json([
            'status' => true,
            'data' => $stats
        ]);
    }


    public function pricingRules($cityId)
    {
        $city = City::findOrFail($cityId);

        $allRules = PricingRule::where('status', 'active')
            ->orderBy('country')
            ->orderBy('product')
            ->orderBy('vehicle_category')
            ->orderBy('name')
            ->get();

        $assigned = CityPricingRule::with('pricingRule')
            ->where('city_id', $city->id)
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'city' => $city,
                'pricing_rules' => $allRules,
                'assigned_rules' => $assigned,
            ],
        ]);
    }

    public function updatePricingRules(Request $request, $cityId)
    {
        $city = City::findOrFail($cityId);

        $data = $request->validate([
            'rules' => 'required|array',
            'rules.*.product' => 'required|string|max:100',
            'rules.*.vehicle_type' => 'required|string|max:100',
            'rules.*.pricing_rule_id' => 'required|exists:pricing_rules,id',
            'rules.*.is_default' => 'nullable|boolean',
        ]);

        foreach ($data['rules'] as $rule) {
            CityPricingRule::updateOrCreate(
                [
                    'city_id' => $city->id,
                    'product' => $rule['product'],
                    'vehicle_type' => $rule['vehicle_type'],
                ],
                [
                    'pricing_rule_id' => $rule['pricing_rule_id'],
                    'is_default' => $rule['is_default'] ?? true,
                ]
            );
        }

        return response()->json([
            'status' => true,
            'message' => 'City pricing rules updated successfully',
            'data' => CityPricingRule::with('pricingRule')
                ->where('city_id', $city->id)
                ->get(),
        ]);
    }



    public function serviceZonePricingRules($zoneId)
    {
        $zone = ServiceZone::with('city')->findOrFail($zoneId);

        $allRules = PricingRule::where('status', 'active')
            ->orderBy('country')
            ->orderBy('product')
            ->orderBy('vehicle_category')
            ->orderBy('name')
            ->get();

        $cityRules = CityPricingRule::with('pricingRule')
            ->where('city_id', $zone->city_id)
            ->get();

        $zoneRules = ServiceZonePricingRule::with('pricingRule')
            ->where('service_zone_id', $zone->id)
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'zone' => $zone,
                'use_city_pricing' => (bool) $zone->use_city_pricing,
                'pricing_rules' => $allRules,
                'city_rules' => $cityRules,
                'zone_rules' => $zoneRules,
            ],
        ]);
    }

    public function updateServiceZonePricingRules(Request $request, $zoneId)
    {
        $zone = ServiceZone::findOrFail($zoneId);

        $data = $request->validate([
            'use_city_pricing' => 'required|boolean',
            'rules' => 'nullable|array',
            'rules.*.product' => 'required|string|max:100',
            'rules.*.vehicle_type' => 'required|string|max:100',
            'rules.*.pricing_rule_id' => 'required|exists:pricing_rules,id',
        ]);

        $zone->update([
            'use_city_pricing' => $data['use_city_pricing'],
        ]);

        if ($data['use_city_pricing']) {
            ServiceZonePricingRule::where('service_zone_id', $zone->id)->delete();
        } else {
            foreach (($data['rules'] ?? []) as $rule) {
                ServiceZonePricingRule::updateOrCreate(
                    [
                        'service_zone_id' => $zone->id,
                        'product' => $rule['product'],
                        'vehicle_type' => $rule['vehicle_type'],
                    ],
                    [
                        'pricing_rule_id' => $rule['pricing_rule_id'],
                    ]
                );
            }
        }

        return response()->json([
            'status' => true,
            'message' => 'Service zone pricing rules updated successfully',
            'data' => ServiceZonePricingRule::with('pricingRule')
                ->where('service_zone_id', $zone->id)
                ->get(),
        ]);
    }

}
