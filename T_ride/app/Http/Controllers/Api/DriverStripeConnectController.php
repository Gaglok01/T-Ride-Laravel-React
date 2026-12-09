<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Services\Payments\StripeConnectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class DriverStripeConnectController extends Controller
{
    public function __construct(
        private readonly StripeConnectService $stripeConnect,
    ) {}

    public function status(Request $request): JsonResponse
    {
        try {
            $driver = $this->authenticatedDriver($request);

            if (! $driver->stripe_account_id) {
                return response()->json([
                    'success' => true,
                    'connected' => false,
                'live_management_available' => $this->canManageLive($driver),
                    'details_submitted' => false,
                    'charges_enabled' => false,
                    'payouts_enabled' => false,
                ]);
            }

            $this->stripeConnect->refreshAccountStatus($driver);
            $driver->refresh();

            return response()->json([
                'success' => true,
                'connected' => true,
                'live_management_available' => $this->canManageLive($driver),
                'details_submitted' => (bool) $driver->stripe_details_submitted,
                'charges_enabled' => (bool) $driver->stripe_charges_enabled,
                'payouts_enabled' => (bool) $driver->stripe_payouts_enabled,
                'onboarding_completed_at' => $driver->stripe_onboarding_completed_at,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to retrieve payout account status.',
            ], 500);
        }
    }

    public function nativePayoutSetupSession(Request $request): JsonResponse
    {
        $driver = $this->authenticatedDriver($request);
        $secret = (string) config('services.stripe.secret');
        $publishableKey = (string) config('services.stripe.key');

        abort_unless(
            str_starts_with($secret, 'sk_test_') && str_starts_with($publishableKey, 'pk_test_'),
            503,
            'Embedded payout setup is available in Stripe test mode only.'
        );
        try {
            $stripe = new \Stripe\StripeClient($secret);
            $isolatedPilot = (int) $driver->id === 35;
            if ($isolatedPilot) {
                $account = $stripe->accounts->retrieve('acct_1UicZZArWW8kkM8a', []);
                abort_unless(
                    ($account->metadata->purpose ?? null) === 'tride_native_payout_no_redirect_test' &&
                    ($account->controller->requirement_collection ?? null) === 'application' &&
                    ($account->controller->stripe_dashboard->type ?? null) === 'none',
                    503, 'The isolated test account is unavailable.'
                );
            } else {
                $account = \Illuminate\Support\Facades\DB::transaction(function () use ($driver, $stripe) {
                    $locked = Driver::query()->whereKey($driver->id)
                        ->lockForUpdate()->firstOrFail();

                    return $this->stripeConnect->getOrCreateAccount($locked, $stripe);
                });
            }

            $session = $stripe->accountSessions->create([
                'account' => $account->id,
                'components' => [
                    'account_onboarding' => [
                        'enabled' => true,
                        'features' => [
                            'external_account_collection' => true,
                            'disable_stripe_user_authentication' => $isolatedPilot,
                        ],
                    ],
                ],
            ]);
        } catch (\Stripe\Exception\ApiErrorException $error) {
            return response()->json([
                'success' => false,
                'message' => 'Could not open the linked Stripe test account.',
            ], 502)->header('Cache-Control', 'private, no-store');
        }

        abort_unless($session->livemode === false && ! empty($session->client_secret), 503);

        return response()->json([
            'success' => true,
            'publishable_key' => $publishableKey,
            'client_secret' => $session->client_secret,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function onboarding(Request $request): JsonResponse
    {
        try {
            $driver = $this->authenticatedDriver($request);

            $baseUrl = rtrim(config('app.url'), '/');

            $url = $this->stripeConnect->createOnboardingLink(
                driver: $driver,
                refreshUrl: $baseUrl.'/stripe/connect/refresh',
                returnUrl: $baseUrl.'/stripe/connect/return',
            );

            return response()->json([
                'success' => true,
                'url' => $url,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to start payout account setup.',
            ], 500);
        }
    }

    public function manage(Request $request): JsonResponse
    {
        $driver = $this->authenticatedDriver($request);

        if ($request->boolean('live')) {
            abort_unless($this->canManageLive($driver), 403);

            try {
                $stripe = new \Stripe\StripeClient(
                    (string) config('services.stripe.connect_live_secret')
                );
                $link = $stripe->accounts->createLoginLink(
                    $driver->stripe_live_account_id, []
                );

                return response()->json(['success' => true, 'url' => $link->url])
                    ->header('Cache-Control', 'private, no-store');
            } catch (Throwable $e) {
                report($e);

                return response()->json([
                    'success' => false,
                    'message' => 'Unable to open Stripe LIVE payout settings.',
                ], 502);
            }
        }

        abort_unless($driver->stripe_account_id, 409, 'Set up your payout account first.');

        try {
            $url = $this->stripeConnect->createPayoutManagementLink($driver);

            return response()->json(['success' => true, 'url' => $url])
                ->header('Cache-Control', 'private, no-store');
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to open Stripe payout settings.',
            ], 502);
        }
    }

    private function canManageLive(Driver $driver): bool
    {
        return (int) $driver->id === 35
            && ! empty($driver->stripe_live_account_id)
            && preg_match('/^(sk|rk)_live_/', (string) config('services.stripe.connect_live_secret')) === 1;
    }

    private function authenticatedDriver(Request $request): Driver
    {
        $user = $request->user();

        abort_unless($user, 401, 'Unauthenticated.');

        return Driver::query()
            ->where('user_id', $user->id)
            ->firstOrFail();
    }
}
