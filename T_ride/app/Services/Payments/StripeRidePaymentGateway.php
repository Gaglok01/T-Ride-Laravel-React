<?php

namespace App\Services\Payments;

use RuntimeException;
use Stripe\PaymentIntent;
use Stripe\Stripe;

class StripeRidePaymentGateway
{
    public function createPaymentIntent(
        int $amountCents,
        string $currency,
        string $idempotencyKey,
        array $metadata = []
    ): PaymentIntent {
        if ($amountCents <= 0) {
            throw new RuntimeException(
                'Stripe payment amount must be greater than zero.'
            );
        }

        $secret = config('services.stripe.secret');

        if (! $secret) {
            throw new RuntimeException(
                'Stripe secret key is not configured.'
            );
        }

        Stripe::setApiKey($secret);

        return PaymentIntent::create(
            [
                'amount' => $amountCents,
                'currency' => strtolower($currency),

                'automatic_payment_methods' => [
                    'enabled' => true,
                ],

                'metadata' => $metadata,
            ],
            [
                'idempotency_key' => $idempotencyKey,
            ]
        );
    }

    public function createCardAuthorization(
        int $amountCents, string $currency, string $idempotencyKey, array $metadata
    ): PaymentIntent {
        if ($amountCents <= 0) {
            throw new RuntimeException('Authorization amount must be greater than zero.');
        }

        return $this->cardAuthorizationClient()->paymentIntents->create([
            'amount' => $amountCents,
            'currency' => strtolower($currency),
            'payment_method_types' => ['card'],
            'capture_method' => 'manual',
            'metadata' => $metadata,
        ], ['idempotency_key' => $idempotencyKey]);
    }

    public function retrieveCardAuthorization(string $intentId): PaymentIntent
    {
        return $this->cardAuthorizationClient()->paymentIntents->retrieve($intentId);
    }

    public function captureCardAuthorization(
        string $intentId, int $amountCents, string $idempotencyKey
    ): PaymentIntent {
        if ($amountCents <= 0) {
            throw new RuntimeException('Capture amount must be greater than zero.');
        }

        return $this->cardAuthorizationClient()->paymentIntents->capture(
            $intentId,
            ['amount_to_capture' => $amountCents],
            ['idempotency_key' => $idempotencyKey]
        );
    }

    public function cancelCardAuthorization(string $intentId, string $idempotencyKey): PaymentIntent
    {
        return $this->cardAuthorizationClient()->paymentIntents->cancel(
            $intentId, [], ['idempotency_key' => $idempotencyKey]
        );
    }

    private function cardAuthorizationClient(): \Stripe\StripeClient
    {
        $secret = config('ride_card_capture.enabled', false)
            ? config('ride_card_capture.stripe_secret')
            : config('services.stripe.secret');
        if (! $secret) {
            throw new RuntimeException('Stripe secret key is not configured.');
        }

        return new \Stripe\StripeClient($secret);
    }
}
