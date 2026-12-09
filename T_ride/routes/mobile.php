<?php

use App\Http\Controllers\Api\AppAuthController;
use App\Http\Controllers\Api\AppCourierController;
use App\Http\Controllers\Api\AppDriverController;
use App\Http\Controllers\Api\AppFoodDeliveryController;
use App\Http\Controllers\Api\AppRentalController;
use App\Http\Controllers\Api\RentalOwnerController;
use App\Http\Controllers\Api\RentalOwnerItemController;
use App\Http\Controllers\Api\AppRideController;
use App\Http\Controllers\Api\AppVendorFoodController;
use App\Http\Controllers\Api\AppWalletController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\DriverActivationController;
use App\Http\Controllers\Api\DriverStripeConnectController;
use App\Http\Controllers\Api\LanguageController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\VendorActivationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mobile App API Routes
|--------------------------------------------------------------------------
*/
Route::get('api/languages', [LanguageController::class, 'index']);
Route::get('api/roles', [RoleController::class, 'getRole']);

Route::prefix('api/app')->group(function () {
    Route::post('login', [AppAuthController::class, 'login']);
    Route::post('send-otp', [AppAuthController::class, 'sendOtp']);
    Route::post('verify-otp', [AppAuthController::class, 'verifyOtp']);

    // Vendor first-account activation
    Route::post(
        'vendor/activation/send-otp',
        [VendorActivationController::class, 'sendOtp']
    );

    Route::post(
        'vendor/activation/set-password',
        [VendorActivationController::class, 'setPassword']
    );

    // Driver first-account activation
    Route::post(
        'driver/activation/send-otp',
        [DriverActivationController::class, 'sendOtp']
    );

    Route::post(
        'driver/activation/set-password',
        [DriverActivationController::class, 'setPassword']
    );
    Route::post('register', [AppAuthController::class, 'register']);

    Route::middleware('auth:api')->group(function () {
        Route::post('save-location', [AppAuthController::class, 'saveLocation']);

        Route::get('masked-sms-consent', [\App\Http\Controllers\Api\MaskedRideSmsConsentController::class, 'show']);
        Route::put('masked-sms-consent', [\App\Http\Controllers\Api\MaskedRideSmsConsentController::class, 'update'])
            ->middleware('throttle:10,1');
        Route::get('get-profile', [AppAuthController::class, 'getProfile']);
        Route::post('update-profile', [AppAuthController::class, 'updateProfile']);
        Route::post('submit-feedback', [AppAuthController::class, 'submitFeedback']);
        Route::post('logout', [AppAuthController::class, 'logout']);
        Route::post('device-token', [DeviceTokenController::class, 'store']);
        Route::post('change-password', [AppAuthController::class, 'changePassword']);

        // Ride Flow Routes
        Route::get('recent-activity', [AppRideController::class, 'recentActivity']);
        Route::prefix('rides')->group(function () {
            Route::post('nearby-drivers', [AppRideController::class, 'getNearbyDrivers']);
            Route::post('estimate', [AppRideController::class, 'getEstimates']);
            Route::post('request', [AppRideController::class, 'requestRide']);


            Route::post('{id}/pickup-wait/extension', function (
                \Illuminate\Http\Request $request, string $id
            ) {
                $data = $request->validate(['minutes' => ['required', 'integer', 'min:1']]);
                $driver = \App\Models\Driver::query()
                    ->where('user_id', $request->user()->id)->firstOrFail();

                $extension = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $driver, $data) {
                    $ride = \App\Models\Ride::query()->whereKey($id)
                        ->where('driver_id', $driver->id)->lockForUpdate()->firstOrFail();

                    $arrival = $ride->getRawOriginal('pickup_arrived_at');
                    $snapshot = $ride->getRawOriginal('pickup_wait_rules');
                    abort_unless($ride->status === 'arrived' && ! $ride->started_at && $arrival && $snapshot, 409);

                    $rules = json_decode($snapshot, true, 512, JSON_THROW_ON_ERROR);
                    $wait = app(\App\Services\Ride\PickupWaitCalculator::class)->calculate(
                        \Illuminate\Support\Carbon::parse($arrival), now(), null, $rules
                    );

                    abort_unless($wait['decision_required'], 409, 'The pickup waiting limit has not been reached.');
                    abort_if((int) $data['minutes'] > $rules['max_billable_minutes'], 422, 'Extension exceeds the allowed duration.');

                    $table = \Illuminate\Support\Facades\DB::table('ride_pickup_wait_extensions');
                    $existing = (clone $table)->where('ride_id', $ride->id)->first();
                    if ($existing) {
                        abort_unless((int) $existing->requested_by_driver_id === (int) $driver->id, 409);
                        return $existing;
                    }

                    $id = $table->insertGetId([
                        'ride_id' => $ride->id,
                        'requested_by_driver_id' => $driver->id,
                        'offered_minutes' => (int) $data['minutes'],
                        'rate_cents_per_minute' => $rules['rate_cents_per_minute'],
                        'status' => 'pending',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return $table->where('id', $id)->first();
                }, 3);

                return response()->json(['status' => true, 'data' => $extension]);
            })->whereNumber('id');

            Route::post('{id}/pickup-wait/extension/respond', function (
                \Illuminate\Http\Request $request, string $id
            ) {
                $data = $request->validate(['decision' => ['required', 'in:accepted,declined']]);
                $riderId = $request->user()->id;

                $extension = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $riderId, $data) {
                    $ride = \App\Models\Ride::query()->whereKey($id)
                        ->where('rider_id', $riderId)->lockForUpdate()->firstOrFail();

                    $query = \Illuminate\Support\Facades\DB::table('ride_pickup_wait_extensions')
                        ->where('ride_id', $ride->id)
                        ->where('requested_by_driver_id', $ride->driver_id);
                    $extension = (clone $query)->first();
                    abort_unless($extension, 404);

                    if ($extension->status === $data['decision']) {
                        return $extension;
                    }

                    abort_unless(
                        $ride->status === 'arrived' && ! $ride->started_at && $extension->status === 'pending',
                        409, 'This extension is no longer available.'
                    );

                    $query->update([
                        'status' => $data['decision'],
                        'responded_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return $query->first();
                }, 3);

                return response()->json(['status' => true, 'data' => $extension]);
            })->whereNumber('id');

            Route::post('{id}/pickup-wait/no-show', [AppDriverController::class, 'markPickupNoShow'])
                ->whereNumber('id');
            Route::get('{id}/pickup-wait', function (\Illuminate\Http\Request $request, string $id) {
                $user = $request->user();
                abort_unless($user, 401);

                $ride = \App\Models\Ride::query()
                    ->whereKey($id)
                    ->where(function ($query) use ($user) {
                        $query->where('rider_id', $user->id)
                            ->orWhereIn('driver_id', \App\Models\Driver::query()
                                ->select('id')->where('user_id', $user->id));
                    })
                    ->firstOrFail();

                $arrival = $ride->getRawOriginal('pickup_arrived_at');
                $snapshot = $ride->getRawOriginal('pickup_wait_rules');
                $started = $ride->getRawOriginal('started_at');
                $status = strtolower((string) $ride->status);
                $isWaiting = $status === 'arrived' && ! $started;
                $hasStarted = $started && in_array(
                    $status, ['started', 'in_progress', 'completed'], true
                );

                if (! $arrival || ! $snapshot || (! $isWaiting && ! $hasStarted)) {
                    return response()->json(['status' => true, 'data' => null]);
                }

                $rules = json_decode($snapshot, true, 512, JSON_THROW_ON_ERROR);
                $now = now();
                $result = app(\App\Services\Ride\PickupWaitCalculator::class)->calculate(
                    \Illuminate\Support\Carbon::parse($arrival),
                    $now,
                    $started ? \Illuminate\Support\Carbon::parse($started) : null,
                    $rules,
                );

                $extension = \Illuminate\Support\Facades\DB::table('ride_pickup_wait_extensions')
                    ->where('ride_id', $ride->id)
                    ->where('requested_by_driver_id', $ride->driver_id)
                    ->first(['offered_minutes', 'rate_cents_per_minute', 'status', 'responded_at']);

                $result['initial_fee_cents'] = $result['fee_cents'];
                $result['extension_fee_cents'] = 0;
                $result['extension_seconds_remaining'] = 0;

                if ($extension && $extension->status === 'accepted' && $extension->responded_at) {
                    $pickupStart = \Illuminate\Support\Carbon::parse($arrival)->getTimestamp();
                    $initialEnd = $pickupStart
                        + ($rules['free_minutes'] + $rules['max_billable_minutes']) * 60;
                    $acceptedAt = \Illuminate\Support\Carbon::parse($extension->responded_at)->getTimestamp();
                    $extensionStart = max($initialEnd, $acceptedAt);
                    $end = $started
                        ? min(\Illuminate\Support\Carbon::parse($started)->getTimestamp(), $now->getTimestamp())
                        : $now->getTimestamp();
                    $limit = (int) $extension->offered_minutes * 60;
                    $seconds = min($limit, max(0, $end - $extensionStart));

                    $result['extension_fee_cents'] = intdiv(
                        $seconds * (int) $extension->rate_cents_per_minute,
                        60
                    );
                    $result['fee_cents'] += $result['extension_fee_cents'];
                    if ($isWaiting) {
                        $result['extension_seconds_remaining'] = max(0, $limit - $seconds);
                        $result['decision_required'] = $seconds >= $limit;
                    }
                }

                return response()->json([
                    'status' => true,
                    'data' => $result + [
                        'ride_id' => $ride->id,
                        'waiting_active' => $isWaiting,
                        'extension' => $extension,
                        'free_minutes' => $rules['free_minutes'],
                        'max_billable_minutes' => $rules['max_billable_minutes'],
                        'rate_cents_per_minute' => $rules['rate_cents_per_minute'],
                        'currency' => 'USD',
                        'server_time' => $now->toIso8601String(),
                    ],
                ])->header('Cache-Control', 'private, no-store');
            })->whereNumber('id');
            Route::get('active', [AppRideController::class, 'getActiveRide']);
            Route::post('{id}/update-trip', [AppRideController::class, 'updateTrip']);
            Route::post('{id}/cancellation-preview', [AppRideController::class, 'cancellationPreview']);
            Route::post('{id}/cancellation-confirm', [AppRideController::class, 'executeCancellation']);
            Route::post('{id}/cancel', [AppRideController::class, 'cancelRide']);
            Route::post('{id}/payment-intent', [AppRideController::class, 'createRidePaymentIntent']);


            Route::post('{id}/card-authorization/cancel', function (
                \Illuminate\Http\Request $request,
                string $id,
                \App\Services\Payments\StripeRidePaymentGateway $gateway
            ) {
                $liveEnabled = (bool) config('ride_card_capture.enabled', false);
                $key = (string) ($liveEnabled
                    ? config('ride_card_capture.stripe_secret')
                    : config('services.stripe.secret'));
                $live = $liveEnabled && str_starts_with($key, 'sk_live_');
                abort_unless(
                    $live || (!$liveEnabled && str_starts_with($key, 'sk_test_')),
                    403, 'Card authorization cancellation is unavailable.'
                );
                $user = $request->user();
                abort_unless($user, 401);

                try {
                    \Illuminate\Support\Facades\DB::transaction(function () use ($id, $user, $gateway, $live, $key) {
                        $payment = \App\Models\PaymentTransaction::query()
                            ->where('ride_id', $id)->where('user_id', $user->id)
                            ->where('purpose', 'ride_payment')->where('type', 'payment')
                            ->latest('id')->lockForUpdate()->first();
                        $ride = \App\Models\Ride::query()->whereKey($id)
                            ->where('rider_id', $user->id)->lockForUpdate()->firstOrFail();

                        abort_unless(
                            $payment && ($payment->metadata['capture_method'] ?? null) === 'manual',
                            409, 'Resume the reservation to initialize its payment first.'
                        );
                        if ($ride->status === 'cancelled' && $payment->status === 'cancelled') {
                            return;
                        }

                        abort_unless(
                            $ride->status === 'awaiting_payment' &&
                            ! $ride->driver_id && $ride->payment_status !== 'paid' &&
                            in_array($payment->status, ['pending', 'authorized'], true) &&
                            $payment->provider_payment_id,
                            409, 'The pending authorization cannot be canceled yet.'
                        );

                        $stripe = $live ? new \Stripe\StripeClient($key) : null;
                        $intent = $stripe
                            ? $stripe->paymentIntents->retrieve($payment->provider_payment_id, [])
                            : $gateway->retrieveCardAuthorization($payment->provider_payment_id);
                        abort_unless(
                            $intent->livemode === $live &&
                            (int) $intent->amount_received === 0 &&
                            $intent->capture_method === 'manual' &&
                            ($intent->metadata->purpose ?? null) === 'ride_payment' &&
                            (string) ($intent->metadata->ride_id ?? '') === (string) $ride->id &&
                            (string) ($intent->metadata->rider_id ?? '') === (string) $user->id &&
                            (string) ($intent->metadata->payment_transaction_id ?? '') === (string) $payment->id &&
                            in_array($intent->status, [
                                'requires_payment_method', 'requires_confirmation',
                                'requires_action', 'requires_capture', 'canceled',
                            ], true),
                            409, 'Stripe has no matching cancelable authorization.'
                        );

                        if ($intent->status !== 'canceled') {
                            $intent = $stripe
                                ? $stripe->paymentIntents->cancel(
                                    $intent->id,
                                    [],
                                    ['idempotency_key' => 'tride:live-release:'.$payment->id]
                                )
                                : $gateway->cancelCardAuthorization(
                                    $intent->id, 'tride:test-release:'.$payment->id
                                );
                        }
                        abort_unless($intent->status === 'canceled', 502);
                        $payment->forceFill(['status' => 'cancelled'])->save();
                        $ride->forceFill(['status' => 'cancelled'])->save();
                    }, 3);
                } catch (\Stripe\Exception\ApiErrorException $error) {
                    report($error);
                    return response()->json([
                        'status' => false,
                        'message' => 'Stripe could not confirm cancellation. Try again.',
                    ], 502);
                }

                return response()->json([
                    'status' => true,
                    'data' => ['ride_id' => (int) $id, 'ride_status' => 'cancelled'],
                ])->header('Cache-Control', 'private, no-store');
            })->whereNumber('id')->middleware('throttle:12,1');

            Route::post('{id}/card-authorization/confirm', function (
                \Illuminate\Http\Request $request,
                string $id,
                \App\Services\Payments\RidePaymentService $payments
            ) {
                $key = (string) (config('ride_card_capture.enabled', false)
                    ? config('ride_card_capture.stripe_secret')
                    : config('services.stripe.secret'));
                $live = str_starts_with($key, 'sk_live_') &&
                    config('ride_card_capture.enabled', false);
                abort_unless($live || str_starts_with($key, 'sk_test_'), 403,
                    'Card authorization is unavailable.');


                $rider = $request->user();
                abort_unless($rider, 401);
                abort_unless(!$live || (int) $rider->id === (int) config('ride_card_capture.pilot_rider_id'),
                    403, 'Live card authorization is restricted to the pilot rider.');
                $ride = \App\Models\Ride::query()
                    ->whereKey($id)
                    ->where('rider_id', $rider->id)
                    ->firstOrFail();

                try {
                    $transaction = $payments->recordCardAuthorization($ride, $rider);
                } catch (\Stripe\Exception\ApiErrorException $error) {
                    report($error);
                    return response()->json([
                        'status' => false,
                        'message' => 'Could not verify the card authorization with Stripe.',
                    ], 502);
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $error) {
                    return response()->json([
                        'status' => false,
                        'message' => 'Create a payment intent for this ride first.',
                    ], 409);
                } catch (\RuntimeException $error) {
                    return response()->json([
                        'status' => false,
                        'message' => 'A matching card authorization has not been confirmed.',
                    ], 409);
                }

                if ($live) {
                    $updated = \App\Models\Ride::query()
                        ->whereKey($ride->id)
                        ->where('rider_id', $rider->id)
                        ->where('status', 'awaiting_payment')
                        ->whereNull('driver_id')
                        ->whereNull('scheduled_at')
                        ->update(['status' => 'searching']);
                    abort_unless($updated === 1, 409, 'Ride is no longer awaiting release.');

                    try {
                        app(\App\Http\Controllers\Api\DispatchController::class)
                            ->autoAssign(new \Illuminate\Http\Request([
                                'dry_run' => false,
                                'order_type' => 'ride',
                                'order_id' => $ride->id,
                            ]));
                    } catch (\Throwable $error) {
                        \Illuminate\Support\Facades\Log::warning('Authorized ride dispatch needs follow-up', [
                            'ride_id' => $ride->id,
                            'exception' => get_class($error),
                        ]);
                    }
                }

                return response()->json([
                    'status' => true,
                    'data' => [
                        'ride_id' => $ride->id,
                        'ride_status' => $live ? 'searching' : 'awaiting_payment',
                        'authorization_status' => $transaction->status,
                        'dispatch_started' => $live,
                    ],
                ])->header('Cache-Control', 'private, no-store');
            })->whereNumber('id')->middleware('throttle:12,1');
            Route::post('{id}/rate', [AppRideController::class, 'rateRide']);
        });

        // Courier Flow Routes
        Route::prefix('courier')->group(function () {
            Route::post('nearby', [AppCourierController::class, 'getNearbyCouriers']);
            Route::post('estimate', [AppCourierController::class, 'getEstimates']);
            Route::post('request', [AppCourierController::class, 'requestCourier']);
            Route::get('active', [AppCourierController::class, 'getActiveDeliveries']);
            Route::get('{id}', [AppCourierController::class, 'getDeliveryDetails']); // Specific delivery
            Route::post('{id}/cancel', [AppCourierController::class, 'cancelCourier']);
            Route::post('{id}/rate', [AppCourierController::class, 'rateCourier']);
            Route::post('upload-photo', [AppCourierController::class, 'uploadPackagePhoto']);
        });

        // Food Delivery Flow Routes
        Route::prefix('food')->group(function () {
            Route::get('home', [AppFoodDeliveryController::class, 'getHomeData']);
            Route::get('vendor/{id}', [AppFoodDeliveryController::class, 'getVendorDetails']);
            Route::post('order/place', [AppFoodDeliveryController::class, 'placeOrder']);
            Route::get('order/{id}/track', [AppFoodDeliveryController::class, 'trackOrder']);
        });

        // Wallet Flow Routes
        Route::prefix('wallet')->group(function () {
            Route::get('data', [AppWalletController::class, 'getWalletData']);
            Route::post('add-money', [AppWalletController::class, 'addMoney']);
            Route::post('create-payment-intent', [AppWalletController::class, 'createPaymentIntent']);
            Route::post('confirm-payment', [AppWalletController::class, 'confirmPayment']);
            Route::post('withdraw', [AppWalletController::class, 'withdrawMoney']);
        });

        // Rental Flow Routes
        Route::prefix('rental')->group(function () {
            Route::get('items', [AppRentalController::class, 'getItems']);
            Route::get('item/{id}', [AppRentalController::class, 'getItemDetail']);
            Route::post('book', [AppRentalController::class, 'bookItem']);
            Route::get('my-bookings', [AppRentalController::class, 'getMyBookings']);

            // Rental Marketplace Owner
            Route::get('owner/profile', [RentalOwnerController::class, 'show']);
            Route::post('owner/profile', [RentalOwnerController::class, 'store']);
            Route::patch('owner/profile', [RentalOwnerController::class, 'update']);

            Route::get('owner/items', [RentalOwnerItemController::class, 'index']);
            Route::post('owner/items', [RentalOwnerItemController::class, 'store']);
            Route::get('owner/items/{id}', [RentalOwnerItemController::class, 'show'])
                ->whereNumber('id');
            Route::patch('owner/items/{id}', [RentalOwnerItemController::class, 'update'])
                ->whereNumber('id');
            Route::delete('owner/items/{id}', [RentalOwnerItemController::class, 'destroy'])
                ->whereNumber('id');


        });

        // Driver Flow Routes
        Route::prefix('driver')->group(function () {
            Route::post('phone-verification/send', [\App\Http\Controllers\Api\DriverPhoneVerificationController::class, 'send'])
                ->middleware(['auth:api', 'throttle:3,10']);
            Route::post('phone-verification/confirm', [\App\Http\Controllers\Api\DriverPhoneVerificationController::class, 'confirm'])
                ->middleware(['auth:api', 'throttle:5,10']);

            // Stripe Connect payout account
            Route::get('stripe-connect/status', [
                DriverStripeConnectController::class,
                'status',
            ]);

            Route::get('stripe-connect/payout-destinations', [
                \App\Http\Controllers\Api\DriverPayoutDestinationsController::class, 'index',
            ])->middleware('throttle:12,1');

            Route::post('stripe-connect/payout-destinations', [
                \App\Http\Controllers\Api\DriverPayoutDestinationsController::class, 'store',
            ])->middleware('throttle:6,1');

            Route::post('cashout-quote', function (
                \Illuminate\Http\Request $request,
                \App\Services\Payments\DriverCashoutService $cashouts,
                \App\Services\Payments\StripeConnectService $connect
            ) {
                $user = $request->user();
                abort_unless($user, 401);
                $driver = \App\Models\Driver::query()->where('user_id', $user->id)->firstOrFail();
                $input = $request->validate([
                    'amount' => ['required', 'string', 'regex:/\A\d{1,9}(?:\.\d{1,2})?\z/'],
                    'payout_method' => ['required', 'in:standard,instant'],
                ]);
                try {
                    $quote = $cashouts->quoteCashout($input['amount'], 'USD', $input['payout_method']);
                    $options = (int) $driver->id === 35 && config('direct_payouts.live_cashout_pilot', false)
                        ? $connect->livePilotCashoutOptions($driver)
                        : $connect->currentCashoutOptions($driver);
                    $destination = collect($options['options'])->firstWhere('method', $quote['payout_method']);
                    abort_unless($destination, 409, 'Payout destination unavailable.');
                    return response()->json(['status' => true, 'data' => $quote + [
                        'destination' => $destination,
                    ]])->header('Cache-Control', 'private, no-store');
                } catch (\InvalidArgumentException $error) {
                    return response()->json(['status' => false, 'message' => $error->getMessage()], 422);
                } catch (\Stripe\Exception\ApiErrorException $error) {
                    return response()->json(['status' => false, 'message' => 'Could not load payout destination.'], 502);
                }
            })->middleware('throttle:12,1');

            Route::get('cashout-options', function (\Illuminate\Http\Request $request) {
                $user = $request->user();
                abort_unless($user, 401);
                $driver = \App\Models\Driver::query()
                    ->where('user_id', $user->id)->firstOrFail();

                try {
                    $data = app(\App\Services\Payments\StripeConnectService::class)
                        ->{((int) $driver->id === 35 && config('direct_payouts.live_cashout_pilot', false)) ? 'livePilotCashoutOptions' : 'currentCashoutOptions'}($driver);
                } catch (\Stripe\Exception\ApiErrorException $error) {
                    return response()->json([
                        'status' => false,
                        'message' => 'Could not load cash-out options.',
                    ], 502)->header('Cache-Control', 'private, no-store');
                }

                return response()->json(['status' => true, 'data' => $data])
                    ->header('Cache-Control', 'private, no-store');
            })->middleware('throttle:12,1');

            Route::post('stripe-connect/native-session', [
                DriverStripeConnectController::class, 'nativePayoutSetupSession',
            ])->middleware('throttle:6,1');

            Route::post('stripe-connect/onboarding', [
                DriverStripeConnectController::class,
                'onboarding',
            ]);

            Route::post('profile-setup', [AppDriverController::class, 'setupProfile']);
            Route::post('upload-docs', [AppDriverController::class, 'uploadDocuments']);
            Route::get('status', [AppDriverController::class, 'getStatus']);
            Route::post('toggle-online', [AppDriverController::class, 'toggleOnline']);
            Route::post('stripe-connect/manage', [
                DriverStripeConnectController::class, 'manage',
            ])->middleware('throttle:6,1');
            Route::get('dashboard', [AppDriverController::class, 'getDashboard']);
            Route::get('earnings/history', [AppDriverController::class, 'getEarningsHistory']);
            Route::get('ride-requests', [AppDriverController::class, 'getRideRequests']);
            Route::get('dispatch-settings', [AppDriverController::class, 'getDispatchSettings']);
            Route::post('ride/{id}/respond', [AppDriverController::class, 'respondToRide']);
            Route::post('courier/{id}/accept', [AppDriverController::class, 'respondToRide']);
            Route::post('courier/{id}/proof', [AppDriverController::class, 'uploadCourierProof']);
            Route::post('ride/{id}/status', [AppDriverController::class, 'updateRideStatus']);
            Route::post('ride/{id}/rate-rider', [AppDriverController::class, 'rateRider']);

            // Driver App Compatibility Aliases
            Route::get('requests', [AppDriverController::class, 'getRideRequests']);
            Route::get('ride/active', [AppDriverController::class, 'getActiveRide']);
            Route::get('ride/history', [AppDriverController::class, 'getRideHistory']);
            Route::post('location', [AppAuthController::class, 'saveLocation']);

            Route::post('ride/{id}/decline', function ($id) {
                request()->merge(['status' => 'cancelled']);

                return app(AppDriverController::class)->updateRideStatus(request(), $id);
            });

            Route::post('ride/{id}/arrived', function ($id) {
                request()->merge(['status' => 'arrived']);

                return app(AppDriverController::class)->updateRideStatus(request(), $id);
            });

            Route::post('ride/{id}/start', function ($id) {
                request()->merge(['status' => 'in_progress']);

                return app(AppDriverController::class)->updateRideStatus(request(), $id);
            });

            Route::post('ride/{id}/bid', function ($id) {
                return response()->json([
                    'status' => true,
                    'message' => 'Bid received',
                    'ride_id' => $id,
                ]);
            });
        });
        // Vendor Food Delivery Routes
        Route::post('account/vendor-application', function (\Illuminate\Http\Request $request) {
            $user = $request->user();
            abort_unless($user, 401);
            abort_if($user->hasRole('vendor', 'api'), 409, 'Vendor access already exists.');
            abort_if(blank($user->email), 422, 'An account email is required.');
            $input = $request->validate([
                'company_name' => 'required|string|max:255',
                'website' => 'nullable|string|max:255',
                'message' => 'nullable|string|max:5000',
            ]);

            $application = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $input) {
                $account = \App\Models\User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                abort_if($account->hasRole('vendor', 'api'), 409, 'Vendor access already exists.');
                $pending = \App\Models\PartnerApplication::query()
                    ->where('user_id', $account->id)
                    ->where('type', 'vendor')->where('status', 'pending')->latest('id')->first();
                if ($pending) {
                    return $pending;
                }

                $application = new \App\Models\PartnerApplication();
                $application->forceFill([
                    'user_id' => $account->id,
                    'type' => 'vendor',
                    'status' => 'pending',
                    'name' => $account->name,
                    'email' => $account->email,
                    'phone' => $account->phone_number,
                    'company_name' => $input['company_name'],
                    'website' => $input['website'] ?? null,
                    'message' => $input['message'] ?? null,
                    'metadata' => ['source' => 'signed_in_account'],
                ])->saveOrFail();

                return $application;
            }, 3);

            return response()->json([
                'status' => true,
                'data' => ['application_id' => $application->id, 'status' => $application->status],
            ], $application->wasRecentlyCreated ? 201 : 200);
        })->middleware(['auth:api', 'throttle:5,10']);

        Route::prefix('vendor/food')->middleware('role:vendor')->group(function () {
            Route::get('onboarding', [AppVendorFoodController::class, 'getOnboarding']);
            Route::post('onboarding/complete', [AppVendorFoodController::class, 'completeOnboarding']);

            Route::get('profile', [AppVendorFoodController::class, 'getProfile']);
            Route::post('profile', [AppVendorFoodController::class, 'updateProfile']);
            Route::get('dashboard', [AppVendorFoodController::class, 'getDashboard']);
            Route::get('orders', [AppVendorFoodController::class, 'getOrders']);
            Route::post('order/{id}/status', [AppVendorFoodController::class, 'updateOrderStatus']);
            Route::get('earnings', [AppVendorFoodController::class, 'getEarnings']);
            Route::get('menu', [AppVendorFoodController::class, 'getMenu']);
            Route::post('menu/products', [\App\Http\Controllers\Api\AppVendorCatalogController::class, 'store']);
            Route::put('menu/products/{id}', [\App\Http\Controllers\Api\AppVendorCatalogController::class, 'update'])->whereNumber('id');
            Route::post('menu/products/{id}/photo', [\App\Http\Controllers\Api\AppVendorCatalogController::class, 'uploadPhoto'])->whereNumber('id');
        });

        // Address Management
        Route::get('user/addresses', [AppFoodDeliveryController::class, 'getAddresses']);
        Route::post('user/address', [AppFoodDeliveryController::class, 'addAddress']);
    });
});
