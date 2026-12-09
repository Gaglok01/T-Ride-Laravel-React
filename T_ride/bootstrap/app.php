<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('api')
                ->group(base_path('routes/mobile.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // TRIDE_RENTAL_R118C_AUTH_REDIRECT
        // Customer and rental-owner web pages use the customer login.
        // Other protected pages retain Laravel's existing login route.
        $middleware->redirectGuestsTo(function ($request) {
            if (
                $request->is('customer') ||
                $request->is('customer/*') ||
                $request->is('rental/owner') ||
                $request->is('rental/owner/*')
            ) {
                return route('customer.login');
            }

            return route('login');
        });

        

        app()->booted(function () {
            foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
                if (str_starts_with($route->uri(), 'api/admin/')) {
                    $route->middleware('active.staff');
                }
            }
        });

        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'vendor' => \App\Http\Middleware\EnsureVendor::class,
            'vendor.onboarded' => \App\Http\Middleware\EnsureVendorOnboarded::class,
            'active.staff' => \App\Http\Middleware\EnsureActiveStaff::class,
        ]);

        

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
