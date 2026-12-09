<?php

namespace App\Http\Middleware;

use App\Models\PartnerApplication;
use App\Models\Vendor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVendorOnboarded
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('vendor.login');
        }

        $vendor = Vendor::where('user_id', $user->id)->first();

        $application = PartnerApplication::where('user_id', $user->id)
            ->where('type', 'vendor')
            ->where('status', 'approved')
            ->latest()
            ->first();

        $completed =
            $vendor !== null &&
            $application !== null &&
            $application->onboarding_completed_at !== null;

        if (!$completed) {
            return redirect()->route('vendor.onboarding');
        }

        return $next($request);
    }
}
