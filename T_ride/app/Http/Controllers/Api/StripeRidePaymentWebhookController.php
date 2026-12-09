<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\RideDriverSettlementService;
use App\Services\Payments\RidePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeRidePaymentWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        RidePaymentService $payments,
        RideDriverSettlementService $settlements
    ): JsonResponse {
        $secrets = [
            'test' => config('services.stripe.webhook_secret'),
            'live' => config('ride_webhooks.live_secret'),
        ];

        if (!array_filter($secrets)) {
            return response()->json(['received' => false, 'message' => 'Stripe webhook is not configured.'], 503);
        }

        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');
        if (!$signature) {
            return response()->json(['received' => false, 'message' => 'Missing Stripe signature.'], 400);
        }

        $event = null;
        foreach ($secrets as $mode => $secret) {
            if (!is_string($secret) || $secret === '') {
                continue;
            }
            try {
                $verified = Webhook::constructEvent($payload, $signature, $secret);
            } catch (UnexpectedValueException | SignatureVerificationException $error) {
                continue;
            }

            if ($verified->livemode === ($mode === 'live')) {
                $event = $verified;
                break;
            }
        }

        if ($event === null) {
            return response()->json(['received' => false, 'message' => 'Invalid Stripe webhook.'], 400);
        }

        /*
         * We only mutate ride payment state from an authenticated
         * payment_intent.succeeded Stripe event.
         *
         * All other Stripe event types are acknowledged without
         * touching the ride ledger.
         */
        if ($event->type !== 'payment_intent.succeeded') {
            return response()->json([
                'received' => true,
                'handled' => false,
            ]);
        }

        $intent = $event->data->object;

        /*
         * Ignore PaymentIntents that are clearly not T-Ride ride
         * payments. This prevents wallet or unrelated Stripe flows
         * from entering the ride-payment handler.
         */
        $purpose = $intent->metadata->purpose ?? null;

        if ($purpose !== 'ride_payment') {
            return response()->json([
                'received' => true,
                'handled' => false,
            ]);
        }

        $chargeId = null;

        if (isset($intent->latest_charge)) {
            if (is_string($intent->latest_charge)) {
                $chargeId = $intent->latest_charge;
            } elseif (
                is_object($intent->latest_charge) &&
                isset($intent->latest_charge->id)
            ) {
                $chargeId = $intent->latest_charge->id;
            }
        }

        try {
            /*
             * Stripe metadata is a StripeObject. Read the exact
             * fields explicitly instead of relying on foreach.
             */
            $providerMetadata = [
                'payment_transaction_id' => isset($intent->metadata->payment_transaction_id)
                        ? (string) $intent->metadata->payment_transaction_id
                        : null,

                'ride_id' => isset($intent->metadata->ride_id)
                        ? (string) $intent->metadata->ride_id
                        : null,

                'rider_id' => isset($intent->metadata->rider_id)
                        ? (string) $intent->metadata->rider_id
                        : null,

                'purpose' => isset($intent->metadata->purpose)
                        ? (string) $intent->metadata->purpose
                        : null,
            ];

            $amountReceivedCents = isset($intent->amount_received)
                ? (int) $intent->amount_received
                : null;

            $currency = isset($intent->currency)
                ? (string) $intent->currency
                : null;

            $transaction = $payments->markStripePaymentSucceeded(
                $intent->id,
                $chargeId,
                $amountReceivedCents,
                $currency,
                $providerMetadata
            );

            /*
             * Stripe may succeed before or after operational completion.
             * If the ride is already completed this settles immediately;
             * otherwise driver completion will call the same idempotent
             * settlement service later.
             */
            if ($transaction->ride_id) {
                $ride = \App\Models\Ride::query()
                    ->find($transaction->ride_id);

                if ($ride) {
                    $settlements->settleIfEligible($ride);
                }
            }
        } catch (RuntimeException $e) {
            /*
             * Return 500 so Stripe can retry a legitimate event.
             * This also covers the small race where Stripe delivers
             * success before provider_payment_id has been persisted.
             */
            report($e);

            return response()->json([
                'received' => false,
                'message' => 'Ride payment could not be finalized.',
            ], 500);
        }

        return response()->json([
            'received' => true,
            'handled' => true,
            'transaction_id' => $transaction->transaction_id,
        ]);
    }
}
