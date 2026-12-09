<?php

use App\Http\Controllers\Api\TrustComplianceController;
use App\Http\Controllers\Web\CheckoutController;
use App\Http\Controllers\Web\CourierController;
use App\Http\Controllers\Web\CustomerAuthController;
use App\Http\Controllers\Web\PartnerApplicationController;
use App\Http\Controllers\Web\RideController;
use App\Http\Controllers\Web\VendorAuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ExternalDriverPayoutOnboardingController;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Public Manual Booking Driver Assignment
|--------------------------------------------------------------------------
|
| The token itself is not resolved here. The React page passes it to the
| existing public API, which remains the single authority for token
| validation and assignment state.
|
*/
/*
|--------------------------------------------------------------------------
| External Driver Payout Browser Callbacks
|--------------------------------------------------------------------------
|
| Never place a manual-booking assignment token in these URLs.
| The refresh endpoint is authorized by a short-lived Laravel signature.
| The return endpoint is intentionally generic and performs no action.
|
*/

Route::get(
    '/manual-bookings/payout/{externalDriver}/refresh',
    [
        ExternalDriverPayoutOnboardingController::class,
        'refresh',
    ]
)
    ->middleware('signed')
    ->name('external-driver.payout.refresh');

Route::get(
    '/manual-bookings/payout/return',
    [
        ExternalDriverPayoutOnboardingController::class,
        'returned',
    ]
)->name('external-driver.payout.return');


Route::get(
    '/manual-bookings/assignment/{token}',
    function (string $token) {
        abort_unless(
            preg_match('/^[A-Za-z0-9]{64}$/', $token) === 1,
            404
        );

        return Inertia::render(
            'manual-booking-assignment',
            [
                'token' => $token,
            ]
        );
    }
)->name('manual-bookings.assignment');



// R1.21E — Public rental navigation hub.
Route::get('/rental', function () {
    return Inertia::render('rental/index');
})->name('rental.hub');

// R1.20C — Public read-only rental catalog.
// Booking operations remain disabled.
Route::get(
    '/rental/vehicles',
    [\App\Http\Controllers\Web\PublicRentalCatalogController::class, 'index']
)->name('rental.catalog');

// R1.21B: public vehicle details, approved listings only.
Route::get(
    '/rental/vehicles/{id}',
    [\App\Http\Controllers\Web\PublicRentalCatalogController::class, 'show']
)
    ->whereNumber('id')
    ->name('rental.vehicle.detail');

Route::get(
    '/rental/vehicles/{id}/photos/{photo}',
    [\App\Http\Controllers\Web\PublicRentalCatalogController::class, 'photo']
)
    ->whereNumber('id')
    ->where('photo', '[a-f0-9-]{36}\.webp')
    ->name('rental.catalog.photo');

Route::get('/', function () {
    $vendors = \App\Models\Vendor::query()
        ->where('status', 1)
        ->orderByDesc('is_open')
        ->orderByDesc('rating')
        ->limit(8)
        ->get()
        ->map(function ($vendor) {
            return [
                'id' => $vendor->id,
                'name' => $vendor->name,
                'city' => $vendor->city,
                'country' => $vendor->country,
                'rating' => (float) ($vendor->rating ?? 0),
                'is_open' => (bool) $vendor->is_open,
                'is_available_for_delivery' => (bool) $vendor->is_available_for_delivery,
                'delivery_fee' => (float) ($vendor->delivery_fee ?? 0),
                'min_order_amount' => (float) ($vendor->min_order_amount ?? 0),
            ];
        })
        ->values();

    $products = \App\Models\Product::query()
        ->limit(8)
        ->get()
        ->map(function ($product) {
            $attributes = $product->getAttributes();

            return [
                'id' => $attributes['id'] ?? null,
                'name' => $attributes['name']
                    ?? $attributes['title']
                    ?? 'Product',

                'price' => isset($attributes['price'])
                        ? (float) $attributes['price']
                        : null,

                'vendor_id' => $attributes['vendor_id'] ?? null,

                'is_active' => array_key_exists('is_active', $attributes)
                        ? (bool) $attributes['is_active']
                        : true,
            ];
        })
        ->filter(fn ($product) => $product['is_active'])
        ->values();

    return Inertia::render('home', [
        'vendors' => $vendors,
        'products' => $products,
    ]);
})->name('home');

Route::get(
    '/ride',
    [RideController::class, 'index']
)->name('public.ride');

Route::post(
    '/ride/estimate',
    [RideController::class, 'estimate']
)->name('public.ride.estimate');

Route::post(
    '/ride/request',
    [RideController::class, 'request']
)->name('public.ride.request');

Route::get(
    '/ride/active',
    [RideController::class, 'active']
)->name('public.ride.active');

Route::get(
    '/courier',
    [CourierController::class, 'index']
)->name('public.courier');

Route::post(
    '/courier/estimate',
    [CourierController::class, 'estimate']
)->name('public.courier.estimate');

Route::post(
    '/courier/request',
    [CourierController::class, 'request']
)->name('public.courier.request');

Route::get(
    '/courier/active',
    [CourierController::class, 'active']
)->name('public.courier.active');


/*
|--------------------------------------------------------------------------
| External Driver Secure Profile
|--------------------------------------------------------------------------
*/
Route::get(
    '/driver/profile/{token}',
    function (string $token) {
        abort_unless(
            strlen($token) === 64
            && ctype_xdigit($token),
            404
        );

        return Inertia::render(
            'external-driver-profile',
            [
                'token' => $token,
            ]
        );
    }
)
    ->where('token', '[A-Fa-f0-9]{64}')
    ->name('external-driver.profile');

Route::get('/cart', function () {
    return Inertia::render('cart');
})->name('public.cart');

Route::get('/products', function (\Illuminate\Http\Request $request) {
    $search = trim((string) $request->query('q', ''));
    $vendorId = $request->query('vendor');
    $filter = trim((string) $request->query('filter', 'all'));

    $query = \App\Models\Product::query()
        ->with('vendor')
        ->where('is_active', true)
        ->whereHas('vendor', function ($q) {
            $q->where('status', 1);
        });

    if ($search !== '') {
        $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%");
        });
    }

    if ($vendorId !== null && $vendorId !== '') {
        $query->where('vendor_id', (int) $vendorId);
    }

    if ($filter === 'featured') {
        $query->where('is_featured', true);
    }

    if ($filter === 'stock') {
        $query->where(function ($q) {
            $q->whereNull('stock')
                ->orWhere('stock', '>', 0);
        });
    }

    $products = $query
        ->orderByDesc('is_featured')
        ->orderBy('name')
        ->get()
        ->map(function ($product) {
            return [
                'id' => $product->id,
                'vendor_id' => $product->vendor_id,
                'vendor_name' => $product->vendor?->name,
                'vendor_delivery_fee' => (float) ($product->vendor?->delivery_fee ?? 0),
                'vendor_minimum_order' => (float) ($product->vendor?->min_order_amount ?? 0),

                'name' => $product->name,
                'description' => $product->description,

                'country' => $product->country,
                'city' => $product->city,

                'price' => (float) $product->price,

                'sale_price' => $product->sale_price !== null
                        ? (float) $product->sale_price
                        : null,

                'stock' => $product->stock,
                'sku' => $product->sku,

                'is_featured' => (bool) $product->is_featured,
            ];
        })
        ->values();

    $vendors = \App\Models\Vendor::query()
        ->where('status', 1)
        ->orderBy('name')
        ->get(['id', 'name'])
        ->map(fn ($vendor) => [
            'id' => $vendor->id,
            'name' => $vendor->name,
        ])
        ->values();

    return Inertia::render('products', [
        'products' => $products,
        'vendors' => $vendors,

        'filters' => [
            'q' => $search,
            'vendor' => $vendorId !== null && $vendorId !== ''
                    ? (string) $vendorId
                    : '',
            'filter' => $filter,
        ],
    ]);
})->name('public.products');

Route::get('/vendors', function (\Illuminate\Http\Request $request) {
    $search = trim((string) $request->query('q', ''));
    $status = trim((string) $request->query('status', 'all'));

    $query = \App\Models\Vendor::query()
        ->where('status', 1);

    if ($search !== '') {
        $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%")
                ->orWhere('country', 'like', "%{$search}%");
        });
    }

    if ($status === 'open') {
        $query->where('is_open', true);
    }

    if ($status === 'closed') {
        $query->where('is_open', false);
    }

    $vendors = $query
        ->orderByDesc('is_open')
        ->orderByDesc('rating')
        ->orderBy('name')
        ->get()
        ->map(function ($vendor) {
            return [
                'id' => $vendor->id,
                'name' => $vendor->name,
                'city' => $vendor->city,
                'country' => $vendor->country,
                'rating' => (float) ($vendor->rating ?? 0),
                'is_open' => (bool) $vendor->is_open,
                'is_available_for_delivery' => (bool) $vendor->is_available_for_delivery,
                'delivery_fee' => (float) ($vendor->delivery_fee ?? 0),
                'minimum_order' => (float) ($vendor->min_order_amount ?? 0),
            ];
        })
        ->values();

    return Inertia::render('vendors', [
        'vendors' => $vendors,
        'filters' => [
            'q' => $search,
            'status' => $status,
        ],
    ]);
})->name('public.vendors');

Route::get('/vendors/{vendor}', function (\App\Models\Vendor $vendor) {
    abort_unless((int) $vendor->status === 1, 404);

    $vendor->load([
        'category',
        'products' => function ($query) {
            $query
                ->where('is_active', true)
                ->orderByDesc('is_featured')
                ->orderBy('name');
        },
    ]);

    return Inertia::render('vendor', [
        'vendor' => [
            'id' => $vendor->id,
            'name' => $vendor->name,
            'contact' => $vendor->contact,
            'address' => $vendor->address,
            'city' => $vendor->city,
            'country' => $vendor->country,
            'rating' => (float) ($vendor->rating ?? 0),
            'is_open' => (bool) $vendor->is_open,
            'is_available_for_delivery' => (bool) $vendor->is_available_for_delivery,
            'delivery_range_km' => (float) ($vendor->delivery_range_km ?? 0),
            'minimum_order' => (float) ($vendor->min_order_amount ?? 0),
            'delivery_fee' => (float) ($vendor->delivery_fee ?? 0),
            'business_timings' => $vendor->business_timings,
            'category' => $vendor->category?->name,
            'products' => $vendor->products
                ->map(function ($product) {
                    return [
                        'id' => $product->id,
                        'name' => $product->name,
                        'description' => $product->description,
                        'price' => (float) $product->price,
                        'sale_price' => $product->sale_price !== null
                                ? (float) $product->sale_price
                                : null,
                        'stock' => $product->stock,
                        'sku' => $product->sku,
                        'is_featured' => (bool) $product->is_featured,
                    ];
                })
                ->values(),
        ],
    ]);
})->name('public.vendor');

Route::middleware('guest')->group(function () {
    Route::get('/customer/login', function () {
        return Inertia::render('customer-login');
    })->name('customer.login');

    Route::post(
        '/customer/login',
        [CustomerAuthController::class, 'login']
    )->name('customer.login.submit');

    Route::get('/customer/register', function () {
        return Inertia::render('customer-register');
    })->name('customer.register');

    Route::post(
        '/customer/register',
        [CustomerAuthController::class, 'register']
    )->name('customer.register.submit');
});

Route::post(
    '/customer/logout',
    [CustomerAuthController::class, 'logout']
)->middleware('auth')->name('customer.logout');

Route::get('/customer', function () {
    $user = auth()->user();

    $canUseStorefront = $user->roles()
        ->where('guard_name', 'api')
        ->whereIn('name', ['customer', 'rider'])
        ->exists();

    if (! $canUseStorefront) {
        abort(403, 'Customer account required.');
    }

    return Inertia::render('customer', [
        'customer' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'address' => $user->address,
            'city' => $user->city,
        ],
    ]);
})->middleware('auth')->name('customer.dashboard');

Route::get('/checkout', function () {
    if (! auth()->check()) {
        return redirect()->guest(
            route('customer.login')
        );
    }

    $user = auth()->user();

    return Inertia::render('checkout', [
        'customer' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'address' => $user->address,
            'city' => $user->city,
            'lat' => $user->lat,
            'lng' => $user->lng,
        ],
    ]);
})->name('public.checkout');

Route::post(
    '/checkout/place-order',
    [CheckoutController::class, 'placeOrder']
)->name('public.checkout.place');

Route::get(
    '/orders/{order}/confirmation',
    [CheckoutController::class, 'confirmation']
)->name('public.order.confirmation');

Route::get('/login', function () {
    return redirect()->route('admin.login');
})->name('login');

Route::get('/admin/login', function () {
    return Inertia::render('admin/login', [
        'portal' => 'admin',
    ]);
})->name('admin.login');

Route::get('/vendor/login', function () {
    return Inertia::render('admin/login', [
        'portal' => 'vendor',
    ]);
})->name('vendor.login');

Route::post(
    '/vendor/login',
    [VendorAuthController::class, 'login']
)->name('vendor.login.submit');

Route::post(
    '/vendor/logout',
    [VendorAuthController::class, 'logout']
)->name('vendor.logout');

Route::get('/admin/forgot-password', function () {
    return Inertia::render('admin/forgot-password');
})->name('admin.forgot-password');

Route::get('/admin/reset-password', function () {
    return Inertia::render('admin/reset-password');
})->name('admin.reset-password');

Route::get('/admin/register', function () {
    return Inertia::render('admin/register');
})->name('admin.register');

Route::get('/admin/otp', function () {
    return Inertia::render('admin/otp');
})->name('admin.otp');

Route::get('/admin', function () {
    return Inertia::render('admin');
})->name('admin');

Route::get('/admin/drivers', function () {
    return Inertia::render('admin/drivers');
})->name('admin.drivers');

Route::get('/admin/users', function () {
    return Inertia::render('admin/users');
})->name('admin.users');

Route::get('/admin/rides', function () {
    return Inertia::render('admin/rides');
})->name('admin.rides');

Route::get('/admin/rides/{id}', function ($id) {
    return Inertia::render('admin/view-ride', ['id' => $id]);
})->name('admin.view-ride');

Route::get('/admin/staff', function () {
    return Inertia::render('admin/staff');
})->name('admin.staff');

Route::get('/admin/roles', function () {
    return Inertia::render('admin/roles');
})->name('admin.roles');

Route::get('/admin/trust-compliance', function () {
    return Inertia::render('admin/trust-compliance');
})->name('admin.trust-compliance');

Route::get('/admin/driver-tiers', function () {
    return Inertia::render('admin/driver-tiers');
})->name('admin.driver-tiers');

Route::get('/admin/ride-pooling', function () {
    return Inertia::render('admin/ride-pooling');
})->name('admin.ride-pooling');

Route::get('/admin/ride-pooling/{id}', function ($id) {
    return Inertia::render('admin/view-ride-pool', ['id' => $id]);
})->name('admin.view-ride-pool');

Route::get('/admin/driver-ratings', function () {
    return Inertia::render('admin/driver-ratings');
})->name('admin.driver-ratings');

Route::get('/admin/driver-ratings/{id}', function ($id) {
    return Inertia::render('admin/view-review', ['id' => $id]);
})->name('admin.view-review');

Route::get('/admin/reports', function () {
    return Inertia::render('admin/reports');
})->name('admin.reports');

Route::get('/admin/vendors', function () {
    return Inertia::render('admin/vendors');
})->name('admin.vendors');

Route::get('/admin/rental-marketplace', function () {
    return Inertia::render('admin/rental-marketplace');
})->name('admin.rental-marketplace');

Route::get('/admin/partner-applications', function () {
    return Inertia::render('admin/partner-applications');
})->name('admin.partner-applications');

Route::get('/admin/orders', function () {
    return Inertia::render('admin/courier-orders');
})->name('admin.orders');

Route::get('/admin/orders/{id}', function ($id) {
    return Inertia::render('admin/view-courier-order', ['id' => $id]);
})->name('admin.view-courier-order');

Route::get(
    '/admin/settings/cancellation-policy',
    [\App\Http\Controllers\AdminCancellationPolicyController::class, 'index']
)->name('admin.settings.cancellation-policy');

Route::post(
    '/admin/settings/cancellation-policy/{serviceType}',
    [\App\Http\Controllers\AdminCancellationPolicyController::class, 'update']
)->name('admin.settings.cancellation-policy.update');

Route::get('/admin/settings', function () {
    $otpSettings = \App\Models\OtpSetting::current();

    return Inertia::render('admin/settings', [
        'otpSettings' => [
            'static_otp_enabled' => (bool) $otpSettings->static_otp_enabled,
            'static_otp_code' => (string) $otpSettings->static_otp_code,
        ],
    ]);
})->name('admin.settings');

Route::post('/admin/settings/otp', function (\Illuminate\Http\Request $request) {
    $validated = $request->validate([
        'static_otp_enabled' => ['required', 'boolean'],
        'static_otp_code' => ['required', 'digits_between:4,10'],
    ]);

    $settings = \App\Models\OtpSetting::current();
    $previouslyStatic = (bool) $settings->static_otp_enabled;

    $settings->update([
        'static_otp_enabled' => (bool) $validated['static_otp_enabled'],
        'static_otp_code' => (string) $validated['static_otp_code'],
    ]);

    if ($previouslyStatic && ! $settings->static_otp_enabled) {
        \App\Models\Otp::where('is_used', false)->delete();
    }

    return back()->with(
        'success',
        $settings->static_otp_enabled
            ? 'Static OTP mode enabled.'
            : 'Production OTP delivery enabled.'
    );
})->name('admin.settings.otp');

Route::get('/admin/types', function () {
    return Inertia::render('admin/types');
})->name('admin.types');

Route::get('/admin/categories', function () {
    return Inertia::render('admin/categories');
})->name('admin.categories');

Route::get('/admin/delivery-orders', function () {
    return Inertia::render('admin/delivery-orders');
})->name('admin.delivery-orders');

Route::get('/admin/delivery-orders/{id}', function ($id) {
    return Inertia::render('admin/view-delivery-order', ['id' => $id]);
})->name('admin.view-delivery-order');

Route::get('/admin/rents', function () {
    return Inertia::render('admin/rents');
})->name('admin.rents');

Route::get('/admin/rents/{id}', function ($id) {
    return Inertia::render('admin/view-rent', ['id' => $id]);
})->name('admin.view-rent');

Route::get('/admin/promotions', function () {
    return Inertia::render('admin/promotions');
})->name('admin.promotions');

Route::get('/admin/users/{id}', function ($id) {
    return Inertia::render('admin/view-user', ['id' => $id]);
})->name('admin.view-user');

Route::get('/admin/drivers/{id}', function ($id) {
    return Inertia::render('admin/view-driver', ['id' => $id]);
})->name('admin.view-driver');

Route::get('/admin/pricing', function () {
    return Inertia::render('admin/pricing');
})->name('admin.pricing');

Route::get('/admin/pricing-rules', function () {
    return Inertia::render('admin/pricing-rules/index');
})->name('admin.pricing-rules');

Route::get('/admin/dispatch', function () {
    return Inertia::render('admin/dispatch');
})->name('admin.dispatch');

Route::get('/admin/payment-gateway', function () {
    return Inertia::render('admin/payment-gateway');
})->name('admin.payment-gateway');

Route::get('/admin/payment-gateway/{id}', function ($id) {
    return Inertia::render('admin/view-payment-provider', ['id' => $id]);
})->name('admin.view-payment-provider');

Route::get('/admin/cities-zones/{id}', function ($id) {
    return Inertia::render('admin/view-city', ['id' => $id]);
})->name('admin.view-city');

Route::get('/admin/cities-zones', function () {
    return Inertia::render('admin/cities-zones');
})->name('admin.cities-zones');

Route::get('/admin/commission-management', function () {
    return Inertia::render('admin/commission-management');
})->name('admin.commission-management');

Route::get('/admin/referral-program', function () {
    return Inertia::render('admin/referral-program');
})->name('admin.referral-program');

Route::get('/admin/finance', function () {
    return Inertia::render('admin/finance');
})->name('admin.finance');

Route::get('/admin/analytics', function () {
    return Inertia::render('admin/analytics');
})->name('admin.analytics');

Route::get('/admin/referral-campaigns/{id}', function ($id) {
    return Inertia::render('admin/view-campaign', ['id' => $id]);
})->name('admin.view-campaign');

Route::get('/admin/referrers/{id}', function ($id) {
    return Inertia::render('admin/view-referrer', ['id' => $id]);
})->name('admin.view-referrer');

Route::get('/admin/referral-codes/{id}', function ($id) {
    return Inertia::render('admin/view-referral-code', ['id' => $id]);
})->name('admin.view-referral-code');

Route::get('/admin/vendors/{id}', function ($id) {
    return Inertia::render('admin/view-vendor', ['id' => $id]);
})->name('admin.view-vendor');

// Vendor Routes
Route::middleware('vendor')->group(function () {
    Route::get('/vendor/onboarding', function () {
        return Inertia::render('vendor/onboarding');
    })->name('vendor.onboarding');

    Route::middleware('vendor.onboarded')->group(function () {
        Route::get('/vendor', function () {
            return Inertia::render('vendor/dashboard');
        })->name('vendor.dashboard');

        Route::get('/vendor/products', function () {
            return Inertia::render('vendor/products');
        })->name('vendor.products');

        Route::get('/vendor/orders', function () {
            return Inertia::render('vendor/orders');
        })->name('vendor.orders');

        Route::get('/vendor/settings', function () {
            return Inertia::render('vendor/settings');
        })->name('vendor.settings');
    });
});

Route::middleware(['auth', 'verified'])->group(function () {
    // R1.15B: Customer-facing Rental Marketplace owner portal.
    Route::middleware(\App\Http\Middleware\EnsureRentalCustomer::class)->group(function () {
        Route::get('/rental/owner', function () {
            return Inertia::render('rental/owner');
        })->name('rental.owner');


        // R1.16B: Customer-session vehicle management.
        Route::get('/rental/owner/vehicles', function () {
            return Inertia::render('rental/vehicles');
        })->name('rental.owner.vehicles');



        // R1.17F: Private rental vehicle photos.
        Route::get('/rental/owner/vehicles/data/{id}/photos',
            [\App\Http\Controllers\Web\RentalVehiclePhotosController::class, 'index']
        )->whereNumber('id')->name('rental.owner.vehicle.photos.index');

        Route::post('/rental/owner/vehicles/data/{id}/photos',
            [\App\Http\Controllers\Web\RentalVehiclePhotosController::class, 'upload']
        )->whereNumber('id')->name('rental.owner.vehicle.photos.upload');

        Route::get('/rental/owner/vehicles/data/{id}/photos/{photo}',
            [\App\Http\Controllers\Web\RentalVehiclePhotosController::class, 'view']
        )->whereNumber('id')->name('rental.owner.vehicle.photos.view');

        Route::delete('/rental/owner/vehicles/data/{id}/photos/{photo}',
            [\App\Http\Controllers\Web\RentalVehiclePhotosController::class, 'remove']
        )->whereNumber('id')->name('rental.owner.vehicle.photos.remove');

        // R1.23A-R3: Private owner rental calendar.
        Route::get('/rental/owner/vehicles/data/{id}/calendar',
            [\App\Http\Controllers\Web\RentalCalendarController::class, 'index']
        )->whereNumber('id')->name('rental.owner.calendar.index');

        Route::post('/rental/owner/vehicles/data/{id}/calendar',
            [\App\Http\Controllers\Web\RentalCalendarController::class, 'store']
        )->whereNumber('id')->name('rental.owner.calendar.store');

        Route::delete('/rental/owner/vehicles/data/{id}/calendar/{block}',
            [\App\Http\Controllers\Web\RentalCalendarController::class, 'destroy']
        )->whereNumber('id')->whereNumber('block')
         ->name('rental.owner.calendar.destroy');

        // R1.17D: Private owner vehicle details.
        Route::get('/rental/owner/vehicles/data/{id}/details',
            [\App\Http\Controllers\Web\RentalVehicleDetailsController::class, 'show']
        )->whereNumber('id')->name('rental.owner.vehicle.details.show');

        Route::put('/rental/owner/vehicles/data/{id}/details',
            [\App\Http\Controllers\Web\RentalVehicleDetailsController::class, 'save']
        )->whereNumber('id')->name('rental.owner.vehicle.details.save');

        Route::get('/rental/owner/vehicles/data',
            [\App\Http\Controllers\Api\RentalOwnerItemController::class, 'index']
        )->name('rental.owner.vehicles.index');

        Route::post('/rental/owner/vehicles/data',
            [\App\Http\Controllers\Api\RentalOwnerItemController::class, 'store']
        )->name('rental.owner.vehicles.store');

        Route::get('/rental/owner/vehicles/data/{id}',
            [\App\Http\Controllers\Api\RentalOwnerItemController::class, 'show']
        )->whereNumber('id')->name('rental.owner.vehicles.show');

        Route::patch('/rental/owner/vehicles/data/{id}',
            [\App\Http\Controllers\Api\RentalOwnerItemController::class, 'update']
        )->whereNumber('id')->name('rental.owner.vehicles.update');

        Route::delete('/rental/owner/vehicles/data/{id}',
            [\App\Http\Controllers\Api\RentalOwnerItemController::class, 'destroy']
        )->whereNumber('id')->name('rental.owner.vehicles.withdraw');

        Route::get('/rental/owner/profile',
            [\App\Http\Controllers\Api\RentalOwnerController::class, 'show']
        )->name('rental.owner.profile.show');

        Route::post('/rental/owner/profile',
            [\App\Http\Controllers\Api\RentalOwnerController::class, 'store']
        )->name('rental.owner.profile.store');

        Route::patch('/rental/owner/profile',
            [\App\Http\Controllers\Api\RentalOwnerController::class, 'update']
        )->name('rental.owner.profile.update');
    });

    Route::get('/dashboard', function () {
        $user = auth()->user();

        if (
            $user->roles()
                ->where('guard_name', 'api')
                ->whereIn('name', ['customer', 'rider'])
                ->exists()
        ) {
            return redirect('/customer');
        }

        if (
            $user->roles()
                ->where('guard_name', 'api')
                ->where('name', 'vendor')
                ->exists()
        ) {
            return redirect('/vendor');
        }

        if (
            $user->roles()
                ->where('guard_name', 'api')
                ->where('name', 'admin')
                ->exists()
        ) {
            return redirect('/admin');
        }

        return redirect('/');
    })->name('dashboard');
});

Route::get('/api/clear', function () {
    abort(404);
});

Route::get('/cache-clear', function () {
    abort(404);
});

require __DIR__.'/settings.php';

Route::get('/admin/driver-opportunities', function () {
    return Inertia::render('admin/driver-opportunities');
})->name('admin.driver-opportunities');

Route::post('/admin/trust-compliance/toggle-admin-override/{id}', [TrustComplianceController::class, 'toggleAdminOverride'])
    ->middleware(['auth', 'verified', 'role:admin']);

// Admin access logs page
Route::get('/admin/access-logs', function () {
    return inertia('admin/access-logs');
})->name('admin.access-logs');

// Admin user access history page
Route::get('/admin/access-logs/user/{id}', function ($id) {
    return Inertia::render('admin/access-log-user', ['id' => $id]);
})->name('admin.access-log-user');

Route::get('/admin/dispatch-monitor', function () {
    return Inertia::render('admin/dispatch-monitor');
})->name('admin.dispatch-monitor');

/*
|--------------------------------------------------------------------------
| Public Partner Applications
|--------------------------------------------------------------------------
*/

Route::get('/become-a-driver', function () {
    return Inertia::render('partner-application', [
        'applicationType' => 'driver',
    ]);
})->name('partner.driver');

Route::get('/become-a-vendor', function () {
    return Inertia::render('partner-application', [
        'applicationType' => 'vendor',
    ]);
})->name('partner.vendor');

Route::get('/business-partners', function () {
    return Inertia::render('partner-application', [
        'applicationType' => 'business',
    ]);
})->name('partner.business');

Route::get('/fleet-partners', function () {
    return Inertia::render('partner-application', [
        'applicationType' => 'fleet',
    ]);
})->name('partner.fleet');

Route::post('/partner-applications', [PartnerApplicationController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('partner.applications.store');

/*
|--------------------------------------------------------------------------
| Stripe Connect Browser Return
|--------------------------------------------------------------------------
|
| These routes do not approve onboarding or payouts.
| The authenticated Driver API refreshes the authoritative Stripe state.
|
*/

Route::get('/stripe/connect/return', function () {
    return response(
        '<!doctype html>
        <html>
        <head>
            <meta name="viewport" content="width=device-width,initial-scale=1">
            <title>T-Ride Payout Setup</title>
        </head>
        <body style="font-family:Arial,sans-serif;text-align:center;padding:48px 20px">
            <h2>T-Ride payout setup</h2>
            <p>Your Stripe setup has been submitted.</p>
            <p>You can return to the T-Ride Driver app.</p>
        </body>
        </html>',
        200,
        ['Content-Type' => 'text/html']
    );
})->name('stripe.connect.return');

Route::get('/stripe/connect/refresh', function () {
    return response(
        '<!doctype html>
        <html>
        <head>
            <meta name="viewport" content="width=device-width,initial-scale=1">
            <title>T-Ride Payout Setup</title>
        </head>
        <body style="font-family:Arial,sans-serif;text-align:center;padding:48px 20px">
            <h2>T-Ride payout setup</h2>
            <p>Your Stripe setup link expired or needs to be refreshed.</p>
            <p>Return to the T-Ride Driver app and tap payout setup again.</p>
        </body>
        </html>',
        200,
        ['Content-Type' => 'text/html']
    );
})->name('stripe.connect.refresh');


Route::get('/admin/wait-rules', function () {
    return \Inertia\Inertia::render('admin/wait-rules');
})->name('admin.wait-rules');

\Illuminate\Support\Facades\Route::view('/sms-terms', 'sms-terms');
\Illuminate\Support\Facades\Route::view('/sms-privacy', 'sms-privacy');
