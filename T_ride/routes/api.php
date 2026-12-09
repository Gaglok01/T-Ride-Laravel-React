<?php
use App\Http\Controllers\Api\ManualBookingBroadcastController;

use App\Http\Controllers\Api\ExternalDriverProfileController;

use App\Http\Controllers\Api\ManualBookingImportController;

use App\Http\Controllers\Api\ManualBookingAssignmentController;

use App\Http\Controllers\Api\AdminAccessLogController;
use App\Http\Controllers\Api\AdminChallengeProgressController;
use App\Http\Controllers\Api\AdminDriverChallengeController;
use App\Http\Controllers\Api\AdminDriverPromotionController;
use App\Http\Controllers\Api\AdminPartnerApplicationController;
use App\Http\Controllers\Api\AppDriverController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CityZoneController;
use App\Http\Controllers\Api\CommissionController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeliveryOrderController;
use App\Http\Controllers\Api\DispatchController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\DriverJobQueueController;
use App\Http\Controllers\Api\DriverOpportunityController;
use App\Http\Controllers\Api\DriverRatingController;
use App\Http\Controllers\Api\DriverTierController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentGatewayController;
use App\Http\Controllers\Api\PricingController;
use App\Http\Controllers\Api\PricingRuleController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\RentController;
use App\Http\Controllers\Api\RideController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\StripeRidePaymentWebhookController;
use App\Http\Controllers\Api\TrustComplianceController;
use App\Http\Controllers\Api\TypeController;
use App\Http\Controllers\Api\UserManagementController;
use App\Http\Controllers\Api\VendorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stripe Ride Payment Webhook
|--------------------------------------------------------------------------
|
| Public by design. Authenticity is established cryptographically using
| the Stripe-Signature header, not application authentication.
|
*/
Route::post(
    '/stripe/ride-payments/webhook',
    StripeRidePaymentWebhookController::class
)->name('stripe.ride-payments.webhook');

Route::post('register', [AuthController::class, 'register']);
Route::post('login', [AuthController::class, 'login']);


/*
|--------------------------------------------------------------------------
| Public Manual Booking Assignment
|--------------------------------------------------------------------------
|
| Secure token-based endpoints for registered or external drivers.
| These routes intentionally do not require driver authentication.
|
*/


/*
|--------------------------------------------------------------------------
| External Driver Secure Profile Update
|--------------------------------------------------------------------------
|
| The raw token is never stored in the database. These endpoints are
| intentionally public because possession of a valid expiring token is
| the authorization mechanism.
|
*/
Route::get(
    '/external-driver/profile/{token}',
    [ExternalDriverProfileController::class, 'show']
)->where('token', '[A-Fa-f0-9]{64}');

Route::patch(
    '/external-driver/profile/{token}',
    [ExternalDriverProfileController::class, 'update']
)->where('token', '[A-Fa-f0-9]{64}');

Route::get(
    '/manual-bookings/assignment/{token}',
    [ManualBookingAssignmentController::class, 'show']
)->where('token', '[A-Za-z0-9]{64}');

Route::patch(
    '/manual-bookings/assignment/{token}/profile',
    [ManualBookingAssignmentController::class, 'updateProfile']
)->where('token', '[A-Za-z0-9]{64}');

Route::get(
    '/manual-bookings/assignment/{token}/payout-status',
    [ManualBookingAssignmentController::class, 'payoutStatus']
)->where('token', '[A-Za-z0-9]{64}');

Route::post(
    '/manual-bookings/assignment/{token}/payout-onboarding',
    [ManualBookingAssignmentController::class, 'payoutOnboarding']
)->where('token', '[A-Za-z0-9]{64}');

Route::post(
    '/manual-bookings/assignment/{token}/accept',
    [ManualBookingAssignmentController::class, 'accept']
)->where('token', '[A-Za-z0-9]{64}');

Route::post(
    '/manual-bookings/assignment/{token}/decline',
    [ManualBookingAssignmentController::class, 'decline']
)->where('token', '[A-Za-z0-9]{64}');

Route::post(
    '/manual-bookings/assignment/{token}/progress',
    [ManualBookingAssignmentController::class, 'progress']
)->where('token', '[A-Za-z0-9]{64}');

Route::middleware('auth:api')->prefix('app/driver')->group(function () {

    Route::get('/job-queue/next', [DriverJobQueueController::class, 'next']);
    Route::post('/job-queue/{id}/accept', [DriverJobQueueController::class, 'accept']);
    Route::post('/job-queue/{id}/decline', [DriverJobQueueController::class, 'decline']);
    Route::get('/opportunities', [DriverOpportunityController::class, 'index']);
    Route::post('/challenges/{id}/join', [DriverOpportunityController::class, 'joinChallenge']);
    Route::post('/challenges/{id}/claim', [DriverOpportunityController::class, 'claimChallenge']);
    Route::post('/preferences', [AppDriverController::class, 'updatePreferences']);
});

Route::post('verify-otp', [AuthController::class, 'verifyOtp']);
Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('reset-password', [AuthController::class, 'resetPassword']);

Route::middleware('auth:api')->group(function () {
    // T-RIDE RBAC V2-C2B-R2: permission-scoped read routes
    Route::prefix('admin')->group(function () {
        Route::get('/dispatch/stats', [DispatchController::class, 'getStats'])->middleware('permission:view_dispatch,api');
        Route::get('/dispatch/active-orders', [DispatchController::class, 'getActiveOrders'])->middleware('permission:view_dispatch,api');
        Route::get('/rides', [RideController::class, 'index'])->middleware('permission:view_rides,api');
        Route::get('/rides/stats', [RideController::class, 'getStats'])->middleware('permission:view_rides,api');
    });
    // T-RIDE RBAC V2-C2C: Finance read-only permissions
    Route::prefix('admin/finance')->group(function () {
        Route::get('/stats', [\App\Http\Controllers\Api\FinanceController::class, 'getStats'])->middleware('permission:view_finance,api');
        Route::get('/service-revenue', [\App\Http\Controllers\Api\FinanceController::class, 'getServiceRevenue'])->middleware('permission:view_finance,api');
        Route::get('/revenue-trend', [\App\Http\Controllers\Api\FinanceController::class, 'getRevenueTrend'])->middleware('permission:view_finance,api');
        Route::get('/revenue-distribution', [\App\Http\Controllers\Api\FinanceController::class, 'getRevenueDistribution'])->middleware('permission:view_finance,api');
        Route::get('/quick-stats', [\App\Http\Controllers\Api\FinanceController::class, 'getQuickStats'])->middleware('permission:view_finance,api');
        Route::get('/payment-methods', [\App\Http\Controllers\Api\FinanceController::class, 'getPaymentMethods'])->middleware('permission:view_finance,api');
        Route::get('/pending-actions', [\App\Http\Controllers\Api\FinanceController::class, 'getPendingActions'])->middleware('permission:view_finance,api');
        Route::get('/transactions', [\App\Http\Controllers\Api\FinanceController::class, 'getTransactions'])->middleware('permission:view_finance,api');
        Route::get('/cashout-stats', [\App\Http\Controllers\Api\FinanceController::class, 'getCashoutStats'])->middleware('permission:view_finance,api');
        Route::get('/cashout-settings', [\App\Http\Controllers\Api\FinanceController::class, 'getCashoutSettings'])->middleware('permission:view_finance,api');
        Route::get('/driver-payouts', [\App\Http\Controllers\Api\FinanceController::class, 'getDriverPayouts'])->middleware('permission:view_finance,api');
        Route::get('/vendor-settlements', [\App\Http\Controllers\Api\FinanceController::class, 'getVendorSettlements'])->middleware('permission:view_finance,api');
        Route::get('/wallet-stats', [\App\Http\Controllers\Api\FinanceController::class, 'getWalletStats'])->middleware('permission:view_finance,api');
        Route::get('/wallet-transactions', [\App\Http\Controllers\Api\FinanceController::class, 'getWalletTransactions'])->middleware('permission:view_finance,api');
    });
    // T-RIDE RBAC V2-C2D-R2: Dispatch read permissions
    Route::prefix('admin')->group(function () {
        Route::get('/dispatch/available-drivers', [DispatchController::class, 'getAvailableDrivers'])->middleware('permission:view_dispatch,api');
        Route::get('/dispatch/broadcast-drivers', [DispatchController::class, 'getManualBroadcastDrivers'])->middleware('permission:view_dispatch,api');
        Route::get('/dispatch/external-drivers', [DispatchController::class, 'getExternalDrivers'])->middleware('permission:view_dispatch,api');
        Route::get('/dispatch/pending-orders', [DispatchController::class, 'getPendingOrders'])->middleware('permission:view_dispatch,api');
        Route::get('/dispatch/manual-bookings', [DispatchController::class, 'getManualBookings'])->middleware('permission:view_dispatch,api');
        Route::get('/dispatch/zones', [DispatchController::class, 'getZones'])->middleware('permission:view_dispatch,api');
        Route::get('/dispatch/settings', [DispatchController::class, 'getSettings'])->middleware('permission:view_dispatch,api');
        Route::get('/dispatch/manual-booking-imports', [ManualBookingImportController::class, 'index'])->middleware('permission:view_dispatch,api');
    });

    // T-RIDE RBAC V2-C2E: Driver assignment permissions
    Route::prefix('admin')->group(function () {
        Route::post('/dispatch/auto-assign', [DispatchController::class, 'autoAssign'])->middleware('permission:assign_drivers,api');
        Route::post('/dispatch/assign-driver', [DispatchController::class, 'assignDriver'])->middleware('permission:assign_drivers,api');
        Route::post('/dispatch/reassign-ride', [DispatchController::class, 'reassignRide'])->middleware('permission:assign_drivers,api');
    });

    // T-RIDE RBAC V2-C3B: Super Admin role management
    Route::prefix('admin')->group(function () {
        Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:manage_roles,api');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:manage_roles,api');
        Route::get('/roles/{id}', [RoleController::class, 'show'])->middleware('permission:manage_roles,api');
        Route::put('/roles/{id}', [RoleController::class, 'update'])->middleware('permission:manage_roles,api');
        Route::delete('/roles/{id}', [RoleController::class, 'destroy'])->middleware('permission:manage_roles,api');
        Route::get('/permissions', [RoleController::class, 'getAllPermissions'])->middleware('permission:manage_roles,api');
    });


    // T-RIDE RENTAL MARKETPLACE R1.6
    Route::prefix('admin/rental')
        ->middleware('role:admin|super_admin,api')
        ->group(function () {

            Route::get(
                'owners',
                [\App\Http\Controllers\Api\AdminRentalMarketplaceController::class, 'owners']
            );

            Route::patch(
                'owners/{id}/review',
                [\App\Http\Controllers\Api\AdminRentalMarketplaceController::class, 'reviewOwner']
            )->whereNumber('id');

            Route::get(
                'items',
                [\App\Http\Controllers\Api\AdminRentalMarketplaceController::class, 'items']
            );


            // R1.17H: Admin-only vehicle inspection.
            Route::get(
                'items/{id}/details',
                [\App\Http\Controllers\Api\AdminRentalMarketplaceController::class, 'vehicleDetails']
            )->whereNumber('id');

            Route::get(
                'items/{id}/photos/{photo}',
                [\App\Http\Controllers\Api\AdminRentalMarketplaceController::class, 'vehiclePhoto']
            )->whereNumber('id');

            Route::patch(
                'items/{id}/review',
                [\App\Http\Controllers\Api\AdminRentalMarketplaceController::class, 'reviewItem']
            )->whereNumber('id');
        });

    Route::prefix('admin')->middleware('role:admin|super_admin')->group(function () {
        // Partner Applications
        Route::get('/partner-applications/stats', [AdminPartnerApplicationController::class, 'stats']);
        Route::get('/partner-applications', [AdminPartnerApplicationController::class, 'index']);
        Route::get('/partner-applications/{partnerApplication}', [AdminPartnerApplicationController::class, 'show']);
        Route::patch('/partner-applications/{id}/status', [AdminPartnerApplicationController::class, 'updateStatus']);

        // Dashboard Stats
        Route::get('/dashboard/stats', [DashboardController::class, 'getStats']);
        // T-Ride production dashboard: verified real manual bookings only
        Route::get('/dashboard/production', [
            \App\Http\Controllers\Api\AdminProductionDashboardController::class,
            'index'
        ]);


        // Role Management

        // Type Management
        Route::get('/types', [TypeController::class, 'index']);
        Route::post('/types', [TypeController::class, 'store']);
        Route::get('/types/{id}', [TypeController::class, 'show']);
        Route::put('/types/{id}', [TypeController::class, 'update']);
        Route::delete('/types/{id}', [TypeController::class, 'destroy']);

        // Driver Management
        Route::get('/drivers', [DriverController::class, 'index']);
        Route::post('/drivers', [DriverController::class, 'store']);
        Route::get('/drivers/{id}', [DriverController::class, 'show']);
        Route::put('/drivers/{id}', [DriverController::class, 'update']);
        Route::post('/drivers/{id}/temporary-password', [DriverController::class, 'setTemporaryPassword']);
        Route::patch('/drivers/{id}/status', [DriverController::class, 'updateStatus']);
        Route::delete('/drivers/{id}', [DriverController::class, 'destroy']);
        Route::get('/drivers/{id}/background-check', [DriverController::class, 'checkBackgroundStatus']);

        // Order Management
        Route::get('/orders', [OrderController::class, 'index']);
        Route::post('/orders', [OrderController::class, 'create']);
        Route::get('/orders/{id}', [OrderController::class, 'show']);
        Route::put('/orders/{id}', [OrderController::class, 'update']);
        Route::patch('/orders/{id}/status', [OrderController::class, 'updateStatus']);
        Route::delete('/orders/{id}', [OrderController::class, 'destroy']);

        // T-RIDE V2-C7 STAFF MANAGEMENT
        Route::prefix('staff')->middleware('role:super_admin,api')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\StaffManagementController::class, 'index']);
            Route::get('/roles', [\App\Http\Controllers\Api\StaffManagementController::class, 'roles']);
            Route::post('/', [\App\Http\Controllers\Api\StaffManagementController::class, 'store']);
            Route::put('/{id}', [\App\Http\Controllers\Api\StaffManagementController::class, 'update']);
            Route::patch('/{id}/status', [\App\Http\Controllers\Api\StaffManagementController::class, 'updateStatus']);
            Route::post('/{id}/temporary-password', [\App\Http\Controllers\Api\StaffManagementController::class, 'setTemporaryPassword']);
        });

        // User Management
        Route::get('/users', [UserManagementController::class, 'index'])->middleware('permission:view_users,api');
        Route::post('/users', [UserManagementController::class, 'store'])->middleware('permission:create_users,api');
        Route::get('/users/{id}', [UserManagementController::class, 'show'])->middleware('permission:view_users,api');
        Route::put('/users/{id}', [UserManagementController::class, 'update'])->middleware('permission:edit_users,api');
        Route::post('/users/{id}/temporary-password', [UserManagementController::class, 'setTemporaryPassword'])->middleware('permission:edit_users,api');
        Route::delete('/users/{id}', [UserManagementController::class, 'destroy'])->middleware('permission:delete_users,api');
        Route::patch('/users/{id}/status', [UserManagementController::class, 'toggleStatus'])->middleware('permission:suspend_users,api');

        // Category Management
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{id}', [CategoryController::class, 'update']);
        Route::get('/categories/{id}', [CategoryController::class, 'show']);
        Route::patch('/categories/{id}/status', [CategoryController::class, 'toggleStatus']);
        Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);

        // Vendor Management
        Route::get('/vendors', [VendorController::class, 'index']);
        Route::post('/vendors', [VendorController::class, 'store']);
        Route::get('/vendors/{id}', [VendorController::class, 'show']);
        Route::put('/vendors/{id}', [VendorController::class, 'update']);
        Route::patch('/vendors/{id}/status', [VendorController::class, 'toggleStatus']);
        Route::delete('/vendors/{id}', [VendorController::class, 'destroy']);

        // Rent Management
        Route::get('/fleet-vehicles', [RentController::class, 'vehicleIndex']);
        Route::post('/fleet-vehicles', [RentController::class, 'vehicleStore']);
        Route::get('/fleet-vehicles/{id}', [RentController::class, 'vehicleShow']);
        Route::put('/fleet-vehicles/{id}', [RentController::class, 'vehicleUpdate']);
        Route::patch('/fleet-vehicles/{id}/status', [RentController::class, 'vehicleUpdateStatus']);
        Route::delete('/fleet-vehicles/{id}', [RentController::class, 'vehicleDestroy']);
        Route::get('/active-rentals', [RentController::class, 'activeRentals']);
        Route::get('/rent-payments', [RentController::class, 'payments']);
        Route::get('/contracts', [RentController::class, 'allContracts']);
        Route::get('/maintenance', [RentController::class, 'maintenanceIndex']);

        Route::get('/driver-promotions', [AdminDriverPromotionController::class, 'index']);
        Route::post('/driver-promotions', [AdminDriverPromotionController::class, 'store']);
        Route::put('/driver-promotions/{id}', [AdminDriverPromotionController::class, 'update']);
        Route::delete('/driver-promotions/{id}', [AdminDriverPromotionController::class, 'destroy']);

        Route::get('/driver-challenges', [AdminDriverChallengeController::class, 'index']);
        Route::get('/driver-challenges/{id}/progress', [AdminChallengeProgressController::class, 'show']);
        Route::post('/driver-challenges', [AdminDriverChallengeController::class, 'store']);
        Route::put('/driver-challenges/{id}', [AdminDriverChallengeController::class, 'update']);
        Route::delete('/driver-challenges/{id}', [AdminDriverChallengeController::class, 'destroy']);

        // Promotion Management
        Route::get('/promotions/stats', [PromotionController::class, 'getStats']);
        Route::get('/promotions', [PromotionController::class, 'index']);
        Route::post('/promotions', [PromotionController::class, 'store']);
        Route::get('/promotions/{id}', [PromotionController::class, 'show']);
        Route::put('/promotions/{id}', [PromotionController::class, 'update']);
        Route::patch('/promotions/{id}/status', [PromotionController::class, 'toggleStatus']);
        Route::delete('/promotions/{id}', [PromotionController::class, 'destroy']);

        // Ride Management

        Route::get('/rides/live', [RideController::class, 'getLiveRides']);

        Route::get('/rides/{id}', [RideController::class, 'show']);
        Route::put('/rides/{id}/status', [RideController::class, 'updateStatus']);
        Route::post('/rides/{id}/cancel', [RideController::class, 'cancelByAdmin']);
        Route::put('/rides/{id}/route', [RideController::class, 'updateRouteByAdmin']);

        // Delivery Order Management
        Route::get('/delivery-orders/stats', [DeliveryOrderController::class, 'getStats']);
        Route::get('/delivery-orders', [DeliveryOrderController::class, 'index']);
        Route::get('/delivery-orders/{id}', [DeliveryOrderController::class, 'show']);

        // Pricing Management
        Route::get('/wait-rules', function () {
            $rules = \Illuminate\Support\Facades\DB::table('ride_wait_rules')
                ->where('id', 1)->first();
            abort_unless($rules, 503);
            return response()->json(['data' => $rules]);
        });

        Route::put('/wait-rules', function (\Illuminate\Http\Request $request) {
            $data = $request->validate([
                'free_minutes' => ['required', 'integer', 'between:0,60'],
                'max_billable_minutes' => ['required', 'integer', 'between:1,120'],
                'rate_cents_per_minute' => ['required', 'integer', 'between:0,9999'],
            ]);

            $query = \Illuminate\Support\Facades\DB::table('ride_wait_rules')->where('id', 1);
            abort_unless($query->exists(), 503);
            $query->update([
                'free_minutes' => (int) $data['free_minutes'],
                'max_billable_minutes' => (int) $data['max_billable_minutes'],
                'rate_cents_per_minute' => (int) $data['rate_cents_per_minute'],
                'updated_at' => now(),
            ]);

            return response()->json(['data' => $query->first()]);
        });

        Route::get('/pricing-rules', [PricingRuleController::class, 'index']);
        Route::post('/pricing-rules', [PricingRuleController::class, 'store']);
        Route::get('/pricing-rules/{id}', [PricingRuleController::class, 'show']);
        Route::put('/pricing-rules/{id}', [PricingRuleController::class, 'update']);
        Route::delete('/pricing-rules/{id}', [PricingRuleController::class, 'destroy']);

        Route::get('/pricing-zones', [PricingController::class, 'getPricingZones']);
        Route::post('/pricing-zones', [PricingController::class, 'storePricingZone']);
        Route::put('/pricing-zones/{id}', [PricingController::class, 'updatePricingZone']);
        Route::delete('/pricing-zones/{id}', [PricingController::class, 'deletePricingZone']);

        Route::get('/package-pricing', [PricingController::class, 'getPackagePricing']);
        Route::post('/package-pricing', [PricingController::class, 'storePackagePricing']);
        Route::put('/package-pricing/{id}', [PricingController::class, 'updatePackagePricing']);

        Route::get('/delivery-fees', [PricingController::class, 'getDeliveryFees']);
        Route::post('/delivery-fees', [PricingController::class, 'storeDeliveryFee']);
        Route::put('/delivery-fees/{id}', [PricingController::class, 'updateDeliveryFee']);
        Route::delete('/delivery-fees/{id}', [PricingController::class, 'deleteDeliveryFee']);

        Route::get('/surge-rules', [PricingController::class, 'getSurgeRules']);
        Route::post('/surge-rules', [PricingController::class, 'storeSurgeRule']);
        Route::put('/surge-rules/{id}', [PricingController::class, 'updateSurgeRule']);
        Route::patch('/surge-rules/{id}/status', [PricingController::class, 'toggleSurgeRuleStatus']);
        Route::delete('/surge-rules/{id}', [PricingController::class, 'deleteSurgeRule']);

        // Dispatch Management
        Route::get('/dispatch/commission-settings', [DispatchController::class, 'getCommissionSettings']);
        Route::post('/dispatch/commission-settings', [DispatchController::class, 'updateCommissionSettings']);
        Route::post('/dispatch/settings', [DispatchController::class, 'updateSettings']);
        Route::post('/dispatch/emergency-stop', [DispatchController::class, 'emergencyStop']);


        Route::post('/dispatch/attempts/{attempt}/reject', [DispatchController::class, 'markAttemptRejected']);
        Route::post('/dispatch/attempts/{attempt}/timeout', [DispatchController::class, 'markAttemptTimeout']);
        Route::post('/dispatch/attempts/{attempt}/accept', [DispatchController::class, 'markAttemptAccepted']);

        Route::post('/dispatch/manual-booking-imports', [ManualBookingImportController::class, 'store']);
        Route::post('/dispatch/manual-booking-imports/{manualBookingImport}/parse', [ManualBookingImportController::class, 'parse']);
        Route::get('/dispatch/manual-booking-imports/{manualBookingImport}', [ManualBookingImportController::class, 'show']);

        Route::post('/dispatch/manual-booking', [DispatchController::class, 'createManualBooking']);
        Route::put('/dispatch/manual-bookings/{manualBooking}', [DispatchController::class, 'updateManualBooking']);
        Route::delete('/dispatch/manual-bookings/{manualBooking}', [DispatchController::class, 'deleteManualBooking']);
        Route::post('/dispatch/manual-bookings/{manualBooking}/assign-external', [DispatchController::class, 'assignExternalDriver']);
        Route::get(
            '/dispatch/manual-bookings/{manualBooking}/broadcast/recipients',
            [ManualBookingBroadcastController::class, 'previewRecipients']
        );

        Route::post('/dispatch/manual-bookings/{manualBooking}/mark-invoiced', [DispatchController::class, 'markManualBookingInvoiced']);
        Route::post('/dispatch/manual-bookings/{manualBooking}/record-payment', [DispatchController::class, 'recordManualBookingPayment']);
        Route::post('/dispatch/manual-bookings/{manualBooking}/approve', [DispatchController::class, 'approveManualBooking']);
        Route::post('/dispatch/manual-bookings/{manualBooking}/pay-external', [DispatchController::class, 'payExternalManualBooking']);

        // Payment Gateway Management
        Route::get('/payment-gateway/dashboard', [PaymentGatewayController::class, 'getDashboardStats']);

        // Payment Providers
        Route::get('/payment-gateway/providers', [PaymentGatewayController::class, 'getProviders']);
        Route::get('/payment-gateway/providers/{id}', [PaymentGatewayController::class, 'getProvider']);
        Route::post('/payment-gateway/providers', [PaymentGatewayController::class, 'storeProvider']);
        Route::put('/payment-gateway/providers/{id}', [PaymentGatewayController::class, 'updateProvider']);
        Route::patch('/payment-gateway/providers/{id}/configure', [PaymentGatewayController::class, 'configureProvider']);

        // Mobile Money Providers
        Route::get('/payment-gateway/mobile-money', [PaymentGatewayController::class, 'getMobileMoneyProviders']);
        Route::post('/payment-gateway/mobile-money', [PaymentGatewayController::class, 'storeMobileMoneyProvider']);

        // Transaction Limits
        Route::get('/payment-gateway/transaction-limits', [PaymentGatewayController::class, 'getTransactionLimits']);
        Route::put('/payment-gateway/transaction-limits/{id}', [PaymentGatewayController::class, 'updateTransactionLimit']);

        // Card Processing Settings
        Route::get('/payment-gateway/card-settings', [PaymentGatewayController::class, 'getCardSettings']);
        Route::put('/payment-gateway/card-settings', [PaymentGatewayController::class, 'updateCardSettings']);

        // Fraud Prevention Settings
        Route::get('/payment-gateway/fraud-settings', [PaymentGatewayController::class, 'getFraudSettings']);
        Route::put('/payment-gateway/fraud-settings', [PaymentGatewayController::class, 'updateFraudSettings']);

        // Webhooks
        Route::get('/payment-gateway/webhooks', [PaymentGatewayController::class, 'getWebhooks']);
        Route::post('/payment-gateway/webhooks', [PaymentGatewayController::class, 'storeWebhook']);
        Route::put('/payment-gateway/webhooks/{id}', [PaymentGatewayController::class, 'updateWebhook']);
        Route::delete('/payment-gateway/webhooks/{id}', [PaymentGatewayController::class, 'deleteWebhook']);

        // Transactions
        Route::get('/payment-gateway/transactions', [PaymentGatewayController::class, 'getTransactions']);
        Route::post('/payment-gateway/transactions', [PaymentGatewayController::class, 'processTransaction']);

        // Cities & Service Zones Management
        Route::get('/cities-zones/stats', [CityZoneController::class, 'getDashboardStats']);

        // Cities
        Route::get('/cities/{city}/pricing-rules', [CityZoneController::class, 'pricingRules']);
        Route::put('/cities/{city}/pricing-rules', [CityZoneController::class, 'updatePricingRules']);
        Route::get('/cities', [CityZoneController::class, 'getCities']);
        Route::post('/cities', [CityZoneController::class, 'storeCity']);
        Route::get('/cities/{id}', [CityZoneController::class, 'showCity']);
        Route::put('/cities/{id}', [CityZoneController::class, 'updateCity']);
        Route::patch('/cities/{id}/status', [CityZoneController::class, 'updateCityStatus']);
        Route::delete('/cities/{id}', [CityZoneController::class, 'destroyCity']);

        // Service Zones
        Route::get('/service-zones/{zone}/pricing-rules', [CityZoneController::class, 'serviceZonePricingRules']);
        Route::put('/service-zones/{zone}/pricing-rules', [CityZoneController::class, 'updateServiceZonePricingRules']);
        Route::get('/service-zones', [CityZoneController::class, 'getServiceZones']);
        Route::post('/service-zones', [CityZoneController::class, 'storeServiceZone']);
        Route::get('/service-zones/{id}', [CityZoneController::class, 'showServiceZone']);
        Route::put('/service-zones/{id}', [CityZoneController::class, 'updateServiceZone']);
        Route::patch('/service-zones/{id}/status', [CityZoneController::class, 'updateServiceZoneStatus']);
        Route::delete('/service-zones/{id}', [CityZoneController::class, 'destroyServiceZone']);

        // Transportation Hubs (Airports, Stations, etc.)
        Route::get('/transportation-hubs', [CityZoneController::class, 'getTransportationHubs']);
        Route::post('/transportation-hubs', [CityZoneController::class, 'storeTransportationHub']);
        Route::get('/transportation-hubs/{id}', [CityZoneController::class, 'showTransportationHub']);
        Route::put('/transportation-hubs/{id}', [CityZoneController::class, 'updateTransportationHub']);
        Route::patch('/transportation-hubs/{id}/status', [CityZoneController::class, 'updateTransportationHubStatus']);
        Route::delete('/transportation-hubs/{id}', [CityZoneController::class, 'destroyTransportationHub']);

        // Restricted Areas
        Route::get('/restricted-areas', [CityZoneController::class, 'getRestrictedAreas']);
        Route::post('/restricted-areas', [CityZoneController::class, 'storeRestrictedArea']);
        Route::get('/restricted-areas/{id}', [CityZoneController::class, 'showRestrictedArea']);
        Route::put('/restricted-areas/{id}', [CityZoneController::class, 'updateRestrictedArea']);
        Route::patch('/restricted-areas/{id}/status', [CityZoneController::class, 'updateRestrictedAreaStatus']);
        Route::delete('/restricted-areas/{id}', [CityZoneController::class, 'destroyRestrictedArea']);

        // Expansion Plans
        Route::get('/expansion-plans', [CityZoneController::class, 'getExpansionPlans']);
        Route::post('/expansion-plans', [CityZoneController::class, 'storeExpansionPlan']);
        Route::get('/expansion-plans/{id}', [CityZoneController::class, 'showExpansionPlan']);
        Route::put('/expansion-plans/{id}', [CityZoneController::class, 'updateExpansionPlan']);
        Route::delete('/expansion-plans/{id}', [CityZoneController::class, 'destroyExpansionPlan']);

        // Commission Management
        Route::get('/commissions/stats', [CommissionController::class, 'getDashboardStats']);
        Route::post('/commissions/projections', [CommissionController::class, 'calculateProjections']);

        // Commission Rules (Ride, Delivery, Courier, Vendor)
        Route::get('/commission-rules', [CommissionController::class, 'getRules']);
        Route::post('/commission-rules', [CommissionController::class, 'storeRule']);
        Route::get('/commission-rules/{id}', [CommissionController::class, 'showRule']);
        Route::put('/commission-rules/{id}', [CommissionController::class, 'updateRule']);
        Route::patch('/commission-rules/{id}/status', [CommissionController::class, 'updateRuleStatus']);
        Route::delete('/commission-rules/{id}', [CommissionController::class, 'deleteRule']);

        // Commission Tiers (Driver, Vendor)
        Route::get('/commission-tiers', [CommissionController::class, 'getTiers']);
        Route::post('/commission-tiers', [CommissionController::class, 'storeTier']);
        Route::get('/commission-tiers/{id}', [CommissionController::class, 'showTier']);
        Route::put('/commission-tiers/{id}', [CommissionController::class, 'updateTier']);
        Route::delete('/commission-tiers/{id}', [CommissionController::class, 'deleteTier']);

        // Commission Earnings History
        Route::get('/commission-earnings', [CommissionController::class, 'getEarnings']);
        Route::post('/commission-earnings', [CommissionController::class, 'storeEarning']);
        Route::delete('/commission-earnings/{id}', [CommissionController::class, 'deleteEarning']);

        // Referral Program Management
        Route::get('/referrals/stats', [ReferralController::class, 'getStats']);

        // Campaigns
        Route::get('/referral-campaigns', [ReferralController::class, 'getCampaigns']);
        Route::get('/referral-campaigns/{id}', [ReferralController::class, 'showCampaign']);
        Route::post('/referral-campaigns', [ReferralController::class, 'storeCampaign']);

        // Single View Routes
        Route::get('/referrers/{id}', [ReferralController::class, 'showReferrer']);
        Route::get('/referral-codes/{id}', [ReferralController::class, 'showReferralCode']);
        Route::put('/referral-campaigns/{id}', [ReferralController::class, 'updateCampaign']);
        Route::delete('/referral-campaigns/{id}', [ReferralController::class, 'deleteCampaign']);

        // Rules
        Route::get('/referral-rules', [ReferralController::class, 'getRules']);
        Route::post('/referral-rules', [ReferralController::class, 'storeRule']);
        Route::put('/referral-rules/{id}', [ReferralController::class, 'updateRule']);
        Route::patch('/referral-rules/{id}/status', [ReferralController::class, 'toggleRuleStatus']);
        Route::delete('/referral-rules/{id}', [ReferralController::class, 'deleteRule']);

        // Tiers
        Route::get('/referrer-tiers', [ReferralController::class, 'getTiers']);
        Route::post('/referrer-tiers', [ReferralController::class, 'storeTier']);
        Route::put('/referrer-tiers/{id}', [ReferralController::class, 'updateTier']);
        Route::delete('/referrer-tiers/{id}', [ReferralController::class, 'deleteTier']);

        // Top Referrers & Recent
        Route::get('/top-referrers', [ReferralController::class, 'getTopReferrers']);
        Route::get('/recent-referrals', [ReferralController::class, 'getRecentReferrals']);

        // Referral Codes
        Route::get('/referral-codes', [ReferralController::class, 'getReferralCodes']);
        Route::post('/referral-codes', [ReferralController::class, 'generateReferralCode']);

        // Analytics
        Route::get('/referral-analytics', [ReferralController::class, 'getAnalytics']);
        Route::get('/referral-performance', [ReferralController::class, 'getPerformanceData']);
        Route::get('/referral-funnel', [ReferralController::class, 'getConversionFunnel']);

        // Settings
        Route::get('/referral-settings', [ReferralController::class, 'getSettings']);
        Route::put('/referral-settings', [ReferralController::class, 'updateSettings']);
        Route::patch('/referral-settings/limit', [ReferralController::class, 'updateLimit']);

        // Product Management (Admin)
        Route::get('/products', [ProductController::class, 'index']);
        Route::post('/products', [ProductController::class, 'store']);
        Route::get('/products/{id}', [ProductController::class, 'show']);
        Route::put('/products/{id}', [ProductController::class, 'update']);
        Route::patch('/products/{id}/status', [ProductController::class, 'toggleStatus']);
        Route::delete('/products/{id}', [ProductController::class, 'destroy']);

        // Finance Dashboard
        Route::prefix('finance')->group(function () {










            Route::put('/cashout-settings', [App\Http\Controllers\Api\FinanceController::class, 'updateCashoutSettings']);

            Route::post('/driver-payouts/{id}/retry', [App\Http\Controllers\Api\FinanceController::class, 'retryDriverCashout']);
            Route::post('/driver-payouts/{id}/release', [App\Http\Controllers\Api\FinanceController::class, 'releaseDriverCashout']);



        });

        // Trust & Compliance
        Route::prefix('trust-compliance')->group(function () {
            Route::get('/stats', [TrustComplianceController::class, 'getDashboardStats']);
            Route::get('/drivers', [TrustComplianceController::class, 'getDrivers']);
            Route::get('/document-queue', [TrustComplianceController::class, 'getDocumentQueue']);
            Route::get('/city-rules', [TrustComplianceController::class, 'getCityRules']);
            Route::get('/enforcement-rules', [TrustComplianceController::class, 'getEnforcementRules']);
            Route::patch('/enforcement-rules/{id}/toggle', [TrustComplianceController::class, 'toggleEnforcementRule']);
            Route::post('/process-document/{id}', [TrustComplianceController::class, 'processDocument']);
            Route::post('/approve-driver/{id}', [TrustComplianceController::class, 'approveDriverForTesting']);
            Route::post('/suspend-driver/{id}', [TrustComplianceController::class, 'suspendDriverForTesting']);
            Route::post('/toggle-admin-override/{id}', [TrustComplianceController::class, 'toggleAdminOverride']);
        });

        // Driver Tiers & Rewards
        Route::prefix('driver-tiers')->group(function () {
            Route::get('/stats', [DriverTierController::class, 'getStats']);
            Route::get('/rules', [DriverTierController::class, 'getRules']);
            Route::get('/movements', [DriverTierController::class, 'getMovements']);
            Route::post('/recalculate', [DriverTierController::class, 'recalculate']);
            Route::put('/{tier}', [DriverTierController::class, 'updateRule']);
        });

        // Driver Ratings & Analytics
        Route::prefix('driver-ratings')->group(function () {
            Route::get('/analytics', [DriverRatingController::class, 'getAnalytics']);
            Route::get('/reviews', [DriverRatingController::class, 'getReviews']);
            Route::get('/reviews/{id}', [DriverRatingController::class, 'show']);
            Route::patch('/reviews/{id}/moderate', [DriverRatingController::class, 'moderateReview']);
            Route::delete('/reviews/{id}', [DriverRatingController::class, 'destroy']);
        });

        // Ride Pooling
        Route::prefix('ride-pooling')->group(function () {
            Route::get('/dashboard', [App\Http\Controllers\Api\RidePoolController::class, 'getDashboardData']);
            Route::get('/{id}', [App\Http\Controllers\Api\RidePoolController::class, 'show']);
            Route::patch('/settings', [App\Http\Controllers\Api\RidePoolController::class, 'updateSettings']);
        });
    });

    // Vendor Routes
    Route::prefix('vendor')->middleware('role:vendor')->group(function () {
        // Dashboard
        Route::get('/dashboard', [ProductController::class, 'getVendorDashboardStats']);

        // Products
        Route::get('/products', [ProductController::class, 'index']);
        Route::post('/products', [ProductController::class, 'store']);
        Route::get('/products/{id}', [ProductController::class, 'show']);
        Route::put('/products/{id}', [ProductController::class, 'update']);
        Route::patch('/products/{id}/status', [ProductController::class, 'toggleStatus']);
        Route::delete('/products/{id}', [ProductController::class, 'destroy']);
    });

    Route::post('/logout', [AuthController::class, 'logout']);
});

/*
|--------------------------------------------------------------------------
| DRIVER APP REALTIME ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware('auth:api')->group(function () {

    Route::get('/app/driver/heat-map', [AppDriverController::class, 'getHeatMap']);
    Route::get('/app/driver/delivery/{id}', [AppDriverController::class, 'getDeliveryDetails']);

    Route::post('/app/driver/delivery/{id}/accept', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['action' => 'accept']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->acceptDeliveryOrder($request, $id);
    });

    Route::post('/app/driver/delivery/{id}/decline', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['action' => 'reject']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->acceptDeliveryOrder($request, $id);
    });

    Route::post('/app/driver/delivery/{id}/arrived', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['status' => 'arrived_pickup']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->updateDeliveryStatus($request, $id);
    });

    Route::post('/app/driver/delivery/{id}/pickup', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['status' => 'picked_up']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->updateDeliveryStatus($request, $id);
    });

    Route::post('/app/driver/delivery/{id}/start', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['status' => 'on_the_way']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->updateDeliveryStatus($request, $id);
    });

    Route::post('/app/driver/delivery/{id}/complete', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['status' => 'delivered']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->updateDeliveryStatus($request, $id);
    });

    Route::post('/app/driver/delivery/{id}/cancel', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['status' => 'cancelled']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->updateDeliveryStatus($request, $id);
    });

    Route::post('/app/driver/delivery/{id}/proof', [AppDriverController::class, 'uploadDeliveryProof']);

    Route::post('/app/driver/ride/{id}/accept', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['action' => 'accept']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->respondToRide($request, $id);
    });

    Route::post('/app/driver/ride/{id}/decline', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['action' => 'reject']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->respondToRide($request, $id);
    });

    Route::post(
        '/app/driver/ride/{id}/cancel-assignment',
        [AppDriverController::class, 'cancelRideAssignment']
    );

    Route::post('/app/driver/ride/{id}/arrived', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['status' => 'arrived']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->updateRideStatus($request, $id);
    });

    Route::post('/app/driver/ride/{id}/start', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['status' => 'started']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->updateRideStatus($request, $id);
    });

    Route::post('/app/driver/ride/{id}/complete', function (\Illuminate\Http\Request $request, $id) {
        $request->merge(['status' => 'completed']);

        return app(\App\Http\Controllers\Api\AppDriverController::class)
            ->updateRideStatus($request, $id);
    });

    Route::post('/app/driver/ride/{id}/bid', function (\Illuminate\Http\Request $request, $id) {
        return response()->json([
            'status' => true,
            'message' => 'Bid submitted',
            'amount' => $request->amount,
        ]);
    });

});

Route::get('/public/driver/heat-map', [App\Http\Controllers\Api\AppDriverController::class, 'getHeatMap']);

Route::middleware(['auth:api', 'permission:view_courier_orders,api'])->get('/admin/courier-orders', function (\Illuminate\Http\Request $request) {
    $query = \App\Models\Ride::query()
        ->where('service_type', 'courier');

    if ($request->filled('status') && $request->status !== 'All Orders') {
        $query->where('status', $request->status);
    }

    if ($request->filled('package_type') && $request->package_type !== 'All Package Types') {
        $query->where('package_size', $request->package_type);
    }

    if ($request->filled('order_id')) {
        $query->where(function ($q) use ($request) {
            $q->where('ride_custom_id', 'like', '%'.$request->order_id.'%')
                ->orWhere('id', $request->order_id);
        });
    }

    $orders = $query->latest()->paginate(10);

    $orders->getCollection()->transform(function ($order) {
        return [
            'id' => $order->id,
            'order_id' => $order->ride_custom_id ?? $order->order_id ?? ('DEL-'.$order->id),
            'sender' => $order->sender ?? $order->customer_name ?? $order->rider_name ?? 'N/A',
            'recipient' => $order->recipient ?? $order->receiver_name ?? 'N/A',
            'receiver_name' => $order->receiver_name,
            'receiver_phone' => $order->receiver_phone,
            'package_type' => $order->package_type ?? $order->package_size ?? 'N/A',
            'package_size' => $order->package_size,
            'package_weight' => $order->package_weight,
            'courier' => $order->driver_name ?? $order->courier ?? 'N/A',
            'fee' => $order->fare ?? $order->fee ?? 0,
            'status' => $order->status,
            'pickup_address' => $order->pickup_address,
            'dropoff_address' => $order->dropoff_address,
            'pickup_instructions' => $order->pickup_instructions,
            'dropoff_instructions' => $order->dropoff_instructions,
            'package_photo' => $order->package_photo,
            'proof_of_delivery' => $order->proof_of_delivery,
            'package_photo_url' => $order->package_photo ? url('storage/'.$order->package_photo) : null,
            'proof_of_delivery_url' => $order->proof_of_delivery ? url('storage/'.$order->proof_of_delivery) : null,
            'created_at' => optional($order->created_at)->format('Y-m-d H:i:s'),
            'updated_at' => optional($order->updated_at)->format('Y-m-d H:i:s'),
        ];
    });

    return response()->json([
        'success' => true,
        'data' => $orders,
    ]);
});

Route::middleware(['auth:api', 'permission:view_courier_orders,api'])->get('/admin/courier-orders/{id}', function ($id) {
    $ride = \App\Models\Ride::with(['rider', 'driver'])
        ->where('id', $id)
        ->orWhere('ride_custom_id', $id)
        ->first();

    if (! $ride || $ride->service_type !== 'courier') {
        return response()->json([
            'success' => false,
            'message' => 'Courier order not found',
        ], 404);
    }

    return response()->json([
        'success' => true,
        'data' => [
            'id' => $ride->id,
            'order_id' => $ride->ride_custom_id ?? ('DEL-'.$ride->id),
            'sender' => optional($ride->rider)->name ?? 'Customer',
            'recipient' => $ride->receiver_name ?? 'Receiver',
            'receiver_name' => $ride->receiver_name,
            'receiver_phone' => $ride->receiver_phone,
            'package_type' => $ride->package_size ?? 'Package',
            'package_size' => $ride->package_size,
            'package_weight' => $ride->package_weight,
            'courier' => optional($ride->driver)->name ?? 'Assigned Driver',
            'fee' => $ride->fare ?? $ride->estimated_fare ?? 0,
            'status' => $ride->status,
            'pickup_address' => $ride->pickup_address,
            'dropoff_address' => $ride->dropoff_address,
            'pickup_instructions' => $ride->pickup_instructions,
            'dropoff_instructions' => $ride->dropoff_instructions,
            'package_photo' => $ride->package_photo,
            'proof_of_delivery' => $ride->proof_of_delivery,
            'package_photo_url' => $ride->package_photo ? asset('storage/'.$ride->package_photo) : null,
            'proof_of_delivery_url' => $ride->proof_of_delivery ? asset('storage/'.$ride->proof_of_delivery) : null,
            'created_at' => optional($ride->created_at)->toDateTimeString(),
            'updated_at' => optional($ride->updated_at)->toDateTimeString(),
        ],
    ]);
});

Route::get('/app/courier/{id}/status', function ($id) {
    $ride = \App\Models\Ride::where('id', $id)
        ->orWhere('ride_custom_id', $id)
        ->first();

    if (! $ride || $ride->service_type !== 'courier') {
        return response()->json([
            'status' => false,
            'message' => 'Courier not found',
        ], 404);
    }

    return response()->json([
        'status' => true,
        'data' => [
            'id' => $ride->id,
            'courier_id' => $ride->id,
            'ride_custom_id' => $ride->ride_custom_id,
            'service_type' => $ride->service_type,
            'driver_id' => $ride->driver_id,
            'receiver_name' => $ride->receiver_name,
            'receiver_phone' => $ride->receiver_phone,
            'package_size' => $ride->package_size,
            'package_weight' => $ride->package_weight,
            'pickup_address' => $ride->pickup_address,
            'dropoff_address' => $ride->dropoff_address,
            'pickup_instructions' => $ride->pickup_instructions,
            'dropoff_instructions' => $ride->dropoff_instructions,
            'fare' => $ride->fare,
            'payment_method' => $ride->payment_method,
            'payment_status' => $ride->payment_status,
            'status' => $ride->status,
            'package_photo' => $ride->package_photo,
            'proof_of_delivery' => $ride->proof_of_delivery,
            'package_photo_url' => $ride->package_photo ? url('storage/'.$ride->package_photo) : null,
            'proof_of_delivery_url' => $ride->proof_of_delivery ? url('storage/'.$ride->proof_of_delivery) : null,
            'created_at' => optional($ride->created_at)->format('Y-m-d H:i:s'),
            'updated_at' => optional($ride->updated_at)->format('Y-m-d H:i:s'),
            'completed_at' => optional($ride->completed_at)->format('Y-m-d H:i:s'),
        ],
    ]);
});

// Admin access/login logs
Route::get('/admin/access-logs', [AdminAccessLogController::class, 'index'])->middleware(['auth:api', 'permission:view_access_logs,api']);

// Admin access history by user
Route::get('/admin/access-logs/user/{id}', [AdminAccessLogController::class, 'userHistory'])->middleware(['auth:api', 'permission:view_access_logs,api']);

Route::get('/admin/dispatch-monitor', [DispatchController::class, 'adminDispatchMonitor'])->middleware(['auth:api', 'permission:view_dispatch,api']);


// T-RIDE RBAC V2-A-R2 VERIFIED IDENTITY
Route::middleware('auth:api')->get(
    '/admin/me',
    \App\Http\Controllers\Api\AdminIdentityController::class
);


// T-RIDE V2-PM2 MASKED CALL AUTHORIZATION
Route::middleware('auth:api')->post(
    '/app/rides/{id}/masked-call',
    [\App\Http\Controllers\Api\MaskedRideCallController::class, 'authorizeCall']
);


// T-RIDE V2-PM3 TWILIO VOICE WEBHOOK
Route::post(
    '/twilio/masked-calls/voice',
    [\App\Http\Controllers\Api\MaskedCallWebhookController::class, 'handle']
);


// T-RIDE V2-PM10 MASKED SMS WEBHOOK
Route::post(
    '/twilio/masked-calls/sms',
    [\App\Http\Controllers\Api\MaskedSmsWebhookController::class, 'handle']
);

\Illuminate\Support\Facades\Route::post('/app/driver/stripe-connect/embedded-launch', [
    \App\Http\Controllers\Api\DriverEmbeddedPayoutController::class, 'launch',
])->middleware(['auth:api', 'throttle:6,1']);

\Illuminate\Support\Facades\Route::get('/tride-payout-profile', [
    \App\Http\Controllers\Api\DriverEmbeddedPayoutController::class, 'page',
]);

\Illuminate\Support\Facades\Route::post('/tride-payout-profile/session', [
    \App\Http\Controllers\Api\DriverEmbeddedPayoutController::class, 'session',
])->middleware('throttle:15,1');
