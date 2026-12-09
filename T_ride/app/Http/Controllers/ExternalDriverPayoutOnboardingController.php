<?php

namespace App\Http\Controllers;

use App\Models\ExternalDriver;
use App\Services\Payments\ExternalDriverStripeConnectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class ExternalDriverPayoutOnboardingController extends Controller
{
    /**
     * Stripe sends the browser here when an Account Link expires
     * or must be regenerated.
     *
     * Authorization is provided only by Laravel's temporary signed URL.
     * No manual-booking assignment token is involved.
     */
    public function refresh(
        Request $request,
        ExternalDriver $externalDriver,
        ExternalDriverStripeConnectService $stripeConnect
    ) {
        $refreshUrl = URL::temporarySignedRoute(
            'external-driver.payout.refresh',
            now()->addMinutes(60),
            [
                'externalDriver' => $externalDriver->id,
            ]
        );

        $returnUrl = route(
            'external-driver.payout.return'
        );

        try {
            $url = $stripeConnect->createOnboardingLink(
                driver: $externalDriver,
                refreshUrl: $refreshUrl,
                returnUrl: $returnUrl,
            );

            return redirect()->away($url);
        } catch (\Throwable $e) {
            report($e);

            return response(
                $this->messagePage(
                    'Payout setup unavailable',
                    'We could not refresh your payout setup link. Return to your T-Ride assignment and try again.'
                ),
                500
            )->header('Content-Type', 'text/html; charset=UTF-8');
        }
    }

    /**
     * Generic browser landing page after provider-hosted onboarding.
     *
     * This route performs no authorization and no payout action.
     * The original assignment portal remains responsible for querying
     * the authoritative payout status.
     */
    public function returned()
    {
        return response(
            $this->messagePage(
                'Payout setup updated',
                'You may close this window and return to your T-Ride assignment.'
            )
        )->header('Content-Type', 'text/html; charset=UTF-8');
    }

    private function messagePage(
        string $title,
        string $message
    ): string {
        $safeTitle = e($title);
        $safeMessage = e($message);

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$safeTitle} | T-Ride</title>
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: #0a0a0a;
            color: #ffffff;
            font-family: Arial, sans-serif;
        }
        .card {
            width: min(420px, calc(100% - 40px));
            box-sizing: border-box;
            padding: 32px;
            border: 1px solid #262626;
            border-radius: 24px;
            background: #171717;
            text-align: center;
        }
        .brand {
            margin-bottom: 24px;
            font-size: 30px;
            font-weight: 900;
        }
        .brand span {
            color: #facc15;
        }
        h1 {
            margin: 0 0 12px;
            font-size: 22px;
        }
        p {
            margin: 0;
            color: #a3a3a3;
            line-height: 1.5;
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="brand"><span>T-</span>Ride</div>
        <h1>{$safeTitle}</h1>
        <p>{$safeMessage}</p>
    </main>
</body>
</html>
HTML;
    }
}
