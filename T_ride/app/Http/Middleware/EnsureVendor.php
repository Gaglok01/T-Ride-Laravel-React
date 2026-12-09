<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVendor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('vendor.login');
        }

        $isVendor = $user->roles()
            ->where('guard_name', 'api')
            ->where('name', 'vendor')
            ->exists();

        if (!$isVendor) {
            abort(403, 'Vendor access required.');
        }

        return $next($request);
    }
}
