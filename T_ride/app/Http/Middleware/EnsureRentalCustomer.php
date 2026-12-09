<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRentalCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            return redirect()->guest(route('customer.login'));
        }

        $allowed = $user->status === 'active'
            && $user->roles()
                ->where('guard_name', 'api')
                ->whereIn('name', ['customer', 'rider'])
                ->exists();

        abort_unless($allowed, 403, 'Customer account required.');

        return $next($request);
    }
}
