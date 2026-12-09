<?php

namespace App\Http\Controllers;

use App\Models\CancellationPolicySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AdminCancellationPolicyController extends Controller
{
    public function index()
    {
        $services = ['ride', 'courier', 'delivery', 'rental'];

        foreach ($services as $service) {
            CancellationPolicySetting::forService($service);
        }

        return Inertia::render('admin/cancellation-policy', [
            'policies' => CancellationPolicySetting::query()
                ->whereIn('service_type', $services)
                ->orderByRaw(
                    "FIELD(service_type, 'ride', 'courier', 'delivery', 'rental')"
                )
                ->get(),
        ]);
    }

    public function update(Request $request, string $serviceType)
    {
        $serviceType = strtolower(trim($serviceType));

        if (!in_array(
            $serviceType,
            ['ride', 'courier', 'delivery', 'rental'],
            true
        )) {
            abort(404);
        }

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],

            'grace_period_seconds' => [
                'required',
                'integer',
                'min:0',
                'max:3600',
            ],

            'before_assignment_fee' => ['required', 'numeric', 'min:0'],
            'after_assignment_fee' => ['required', 'numeric', 'min:0'],
            'en_route_fee' => ['required', 'numeric', 'min:0'],
            'near_pickup_fee' => ['required', 'numeric', 'min:0'],
            'arrived_fee' => ['required', 'numeric', 'min:0'],
            'no_show_fee' => ['required', 'numeric', 'min:0'],

            'near_pickup_radius_meters' => [
                'required',
                'integer',
                'min:10',
                'max:5000',
            ],

            'no_show_wait_minutes' => [
                'required',
                'integer',
                'min:1',
                'max:120',
            ],

            'minimum_fee' => ['required', 'numeric', 'min:0'],
            'maximum_fee' => ['required', 'numeric', 'min:0'],

            'driver_share_percent' => [
                'required',
                'numeric',
                'min:0',
                'max:100',
            ],

            'platform_share_percent' => [
                'required',
                'numeric',
                'min:0',
                'max:100',
            ],

            'charge_method' => [
                'required',
                Rule::in(['flat', 'percentage']),
            ],

            'driver_cancellation_penalty_enabled' => [
                'required',
                'boolean',
            ],
        ]);

        if (
            ((float) $validated['driver_share_percent'] +
             (float) $validated['platform_share_percent']) !== 100.0
        ) {
            return back()->withErrors([
                'driver_share_percent' =>
                    'Driver share and platform share must total 100%.',
            ]);
        }

        if (
            (float) $validated['maximum_fee'] <
            (float) $validated['minimum_fee']
        ) {
            return back()->withErrors([
                'maximum_fee' =>
                    'Maximum fee cannot be lower than minimum fee.',
            ]);
        }

        DB::transaction(function () use (
            $serviceType,
            $validated
        ) {
            $policy =
                CancellationPolicySetting::forService($serviceType);

            $policy->update($validated);
        });

        return back()->with(
            'success',
            ucfirst($serviceType) .
            ' cancellation policy updated.'
        );
    }
}
