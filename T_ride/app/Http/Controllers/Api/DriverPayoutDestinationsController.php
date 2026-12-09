<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

final class DriverPayoutDestinationsController extends Controller
{
    private const TEST_DRIVER = 35;
    private const TEST_ACCOUNT = 'acct_1UicZZArWW8kkM8a';

    public function index(Request $request): JsonResponse
    {
        try {
            [$stripe, $account, $key] = $this->resolveAccount($request);
            $destinations = [];
            foreach (['bank_account', 'card'] as $type) {
                $rows = $stripe->accounts->allExternalAccounts($account->id, [
                    'object' => $type, 'limit' => 100,
                ]);
                foreach ($rows->autoPagingIterator() as $row) {
                    $destinations[] = $this->masked($row);
                }
            }

            return $this->send(['data' => [
                'publishable_key' => $key,
                'payouts_enabled' => (bool) $account->payouts_enabled,
                'destinations' => $destinations,
            ]]);
        } catch (ApiErrorException $error) {
            return $this->send(['message' => 'Could not load payout methods.'], 502);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            [$stripe, $account, , $live] = $this->resolveAccount($request);

            if ($request->input('action') === 'onboarding_session') {
                abort_unless($live, 403);
                $session = $stripe->accountSessions->create([
                    'account' => $account->id,
                    'components' => [
                        'account_onboarding' => [
                            'enabled' => true,
                            'features' => [
                                'external_account_collection' => false,
                                'disable_stripe_user_authentication' => true,
                            ],
                        ],
                    ],
                ]);
                return $this->send(['data' => ['client_secret' => $session->client_secret]])
                    ->header('Cache-Control', 'private, no-store');
            }

            $data = $request->validate([
                'type' => ['required', 'in:bank_account,card'],
                'token' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9_]+\z/'],
            ]);
            $token = $stripe->tokens->retrieve($data['token']);
            abort_unless($token->livemode === $live && $token->type === $data['type'], 422);
            if ($data['type'] === 'card') {
                abort_unless(($token->card->funding ?? null) === 'debit', 422, 'Use a debit card.');
            }

            $destination = $stripe->accounts->createExternalAccount(
                $account->id,
                ['external_account' => $token->id],
                ['idempotency_key' => 'tride:destination:'.hash('sha256', $account->id.':'.$token->id)],
            );

            return $this->send(['data' => $this->masked($destination)], 201);
        } catch (ApiErrorException $error) {
            if (($live ?? false) && ($account->id ?? null) === 'acct_1UjAotPTYdOR7Uca') {
                \Illuminate\Support\Facades\Log::warning('TRIDE_PAYOUT_DESTINATION_REJECTED', [
                    'http' => $error->getHttpStatus(),
                    'stripe_code' => $error->getStripeCode(),
                    'request_id' => $error->getRequestId(),
                ]);
            }
            return $this->send(['message' => 'Stripe could not add this destination.'], 422);
        }
    }

    private function resolveAccount(Request $request): array
    {
        $user = $request->user();
        abort_unless($user, 401);
        $driver = Driver::query()->where('user_id', $user->id)->firstOrFail();
        $mode = $request->header('X-T-Ride-Payout-Mode', 'test');
        abort_unless(in_array($mode, ['test', 'live'], true), 422);
        $live = $mode === 'live';

        if ($live) {
            abort_unless((int) $driver->id === self::TEST_DRIVER, 403);
            $accountId = 'acct_1UjAotPTYdOR7Uca';
            $secret = (string) config('services.stripe.connect_live_secret');
            $key = (string) config('services.stripe.connect_live_publishable_key');
            abort_unless(preg_match('/^(sk|rk)_live_/', $secret) && str_starts_with($key, 'pk_live_'), 503);
        } else {
            abort_unless((int) $driver->id === self::TEST_DRIVER, 403);
            $accountId = self::TEST_ACCOUNT;
            $secret = (string) config('services.stripe.secret');
            $key = (string) config('services.stripe.key');
            abort_unless(str_starts_with($secret, 'sk_test_') && str_starts_with($key, 'pk_test_'), 503);
        }

        $stripe = new StripeClient($secret);
        $account = $stripe->accounts->retrieve($accountId);
        if ($live) {
            abort_unless(
                ($account->metadata->purpose ?? null) === 'tride_native_payout_live_pilot_v1' &&
                ($account->metadata->t_ride_driver_id ?? null) === (string) $driver->id,
                503
            );
        }

        if (!$live) {
            abort_unless(
                ($account->metadata->purpose ?? null) === 'tride_native_payout_no_redirect_test',
                503
            );
        }
        abort_unless(
            ($account->controller->requirement_collection ?? null) === 'application' &&
            ($account->controller->is_controller ?? false) === true &&
            ($account->controller->stripe_dashboard->type ?? null) === 'none' &&
            ($account->country ?? null) === 'US',
            409, 'Your payout account does not support this setup yet.'
        );

        return [$stripe, $account, $key, $live];
    }

    private function masked(object $row): array
    {
        return [
            'type' => $row->object,
            'label' => $row->object === 'card' ? ($row->brand ?? 'Debit card') : ($row->bank_name ?? 'Bank account'),
            'last4' => $row->last4,
            'instant_eligible' => in_array('instant', (array) ($row->available_payout_methods ?? []), true),
        ];
    }

    private function send(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
