<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Stripe\StripeClient;

class DriverEmbeddedPayoutController extends Controller
{
    public function launch(Request $request)
    {
        $driver = Driver::query()->where('user_id', $request->user()->id)->firstOrFail();
        abort_unless((int) $driver->id === 35 && $driver->stripe_live_account_id, 403);

        $ticket = bin2hex(random_bytes(32));
        Cache::put('tride-payout-ticket:'.hash('sha256', $ticket), $driver->id, now()->addMinutes(3));

        return response()->json([
            'success' => true,
            'url' => 'https://order.t-ride.tech/api/tride-payout-profile#'.$ticket,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function page()
    {
        return response(<<<'HTML'
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="no-referrer">
<title>Payout methods · T-Ride</title>
<style>
body{margin:0;background:#f7f5ef;color:#17201e;font:16px system-ui,sans-serif}
main{max-width:42rem;margin:auto;padding:24px 18px}
h1{margin:0 0 8px;font-size:1.8rem}
p{color:#46514c}#stripe{background:white;border-radius:12px}
</style>
<script type="module" src="/tride-payout-profile.js"></script>
</head>
<body><main>
<h1>Payout methods</h1>
<p>Manage your bank account or debit card for T-Ride.</p>
<p id="status" role="status">Opening Stripe…</p>
<section id="stripe" aria-label="Stripe payout account settings"></section>
</main></body>
</html>
HTML
        )->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Frame-Options', 'DENY')
            ->header('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
    }

    public function session(Request $request)
    {
        $input = $request->validate(['ticket' => 'required|string|regex:/^[a-f0-9]{64}$/D']);
        $cacheKey = 'tride-payout-ticket:'.hash('sha256', $input['ticket']);
        $driverId = Cache::lock($cacheKey.':lock', 10)->block(
            2,
            fn () => Cache::pull($cacheKey)
        );
        abort_unless((int) $driverId === 35, 403);
        $driver = Driver::query()->findOrFail(35);
        abort_unless($driver->stripe_live_account_id, 403);

        $key = (string) config('services.stripe.connect_live_secret');
        $publishableKey = (string) config('services.stripe.connect_live_publishable_key');
        abort_unless(preg_match('/^(sk|rk)_live_/', $key) && str_starts_with($publishableKey, 'pk_live_'), 503);

        try {
            $session = (new StripeClient($key))->accountSessions->create([
                'account' => $driver->stripe_live_account_id,
                'components' => [
                    'account_management' => [
                        'enabled' => true,
                        'features' => [
                            'external_account_collection' => true,
                            'disable_stripe_user_authentication' => false,
                        ],
                    ],
                ],
            ]);
        } catch (\Stripe\Exception\ApiErrorException $exception) {
            return response()->json(['message' => 'Stripe session unavailable.'], 502)
                ->header('Cache-Control', 'private, no-store');
        }

        abort_unless($session->livemode === true, 503);
        return response()->json([
            'publishable_key' => $publishableKey,
            'client_secret' => $session->client_secret,
        ])->header('Cache-Control', 'private, no-store');
    }
}
