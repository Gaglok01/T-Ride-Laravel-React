<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PricingRule;
use Illuminate\Http\Request;

class PricingRuleController extends Controller
{
    public function index(Request $request)
    {
        $query = PricingRule::query();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('country_code')) {
            $query->where('country_code', $request->country_code);
        }

        if ($request->filled('distance_unit')) {
            $query->where('distance_unit', $request->distance_unit);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('country', 'like', "%{$search}%")
                  ->orWhere('currency', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'status' => true,
            'data' => $query->orderBy('country')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedData($request);

        $rule = PricingRule::create($data);

        return response()->json([
            'status' => true,
            'message' => 'Pricing rule created successfully',
            'data' => $rule,
        ], 201);
    }

    public function show(string $id)
    {
        $rule = PricingRule::find($id);

        if (!$rule) {
            return response()->json(['status' => false, 'message' => 'Pricing rule not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $rule,
        ]);
    }

    public function update(Request $request, string $id)
    {
        $rule = PricingRule::find($id);

        if (!$rule) {
            return response()->json(['status' => false, 'message' => 'Pricing rule not found'], 404);
        }

        $rule->update($this->validatedData($request));

        return response()->json([
            'status' => true,
            'message' => 'Pricing rule updated successfully',
            'data' => $rule->fresh(),
        ]);
    }

    public function destroy(string $id)
    {
        $rule = PricingRule::find($id);

        if (!$rule) {
            return response()->json(['status' => false, 'message' => 'Pricing rule not found'], 404);
        }

        $inUseByCities = $rule->cities()->exists();
        $inUseByZones = $rule->overrideZones()->exists();

        if ($inUseByCities || $inUseByZones) {
            return response()->json([
                'status' => false,
                'message' => 'This pricing rule is in use and cannot be deleted.',
            ], 422);
        }

        $rule->delete();

        return response()->json([
            'status' => true,
            'message' => 'Pricing rule deleted successfully',
        ]);
    }

    private function validatedData(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'country' => 'nullable|string|max:255',
            'country_code' => 'nullable|string|max:10',
            'currency' => 'required|string|max:10',
            'distance_unit' => 'required|in:km,mile',
            'base_fare' => 'required|numeric|min:0',
            'per_km' => 'nullable|numeric|min:0',
            'per_mile' => 'nullable|numeric|min:0',
            'per_minute' => 'required|numeric|min:0',
            'min_fare' => 'required|numeric|min:0',
            'price_multiplier' => 'required|numeric|min:0.1|max:10',
            'surge_multiplier' => 'required|numeric|min:1|max:10',
            'status' => 'required|in:active,inactive',
        ]);
    }
}
