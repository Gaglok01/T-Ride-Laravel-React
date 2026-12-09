<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->is('api/admin', 'api/admin/*')) {
            return $next($request);
        }

        $user = $request->user('api');

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated.'
            ], 401);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'message' => 'Account inactive or suspended.'
            ], 403);
        }

        // T-RIDE V2-C11B: require password change before admin access.
        // The password-change endpoint is outside /api/admin/*.
        if ((bool) $user->must_change_password) {
            return response()->json([
                'message' => 'Password change required before admin access.',
                'must_change_password' => true,
                'next' => 'change_password',
            ], 403);
        }

        return $next($request);
    }
}
