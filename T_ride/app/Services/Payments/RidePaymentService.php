<?php

namespace App\Services\Payments;

use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\Ride;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class RidePaymentService
{
    public function __construct(
        private readonly StripeRidePaymentGateway $stripe
    ) {}

    /**
     * Prepare the authoritative local ledger entry for a card ride.
     *
     * IMPORTANT:
     * This method does NOT contact Stripe and does NOT move money.
     */
    public function prepareCardPayment(
        Ride $ride,
        User $rider
    ): PaymentTransaction {
        if ((int) $ride->rider_id !== (int) $rider->id) {
            throw new RuntimeException(
                'Ride does not belong to this rider.'
            );
        }

        if (strcasecmp((string) $ride->payment_method, 'Card') !== 0) {
            throw new RuntimeException(
                'Ride is not configured for card payment.'
            );
        }

        $amount = (string) $ride->fare;

        if (
            $this->decimalToCents($amount) <= 0
        ) {
            throw new RuntimeException(
                'Ride fare must be greater than zero.'
            );
        }

        $provider = PaymentProvider::query()
            ->whereRaw('LOWER(name) = ?', ['stripe'])
            ->where('is_active', true)
            ->first();

        if (! $provider) {
            throw new RuntimeException(
                'Active Stripe payment provider not found.'
            );
        }

        return DB::transaction(function () use (
            $ride,
            $rider,
            $provider

        ) {
            /*
             * Serialize preparation for this ride.
             *
             * The database row lock prevents two simultaneous requests
             * from preparing two independent local payments.
             */
            $lockedRide = Ride::query()
                ->whereKey($ride->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedRide->rider_id !== (int) $rider->id) {
                throw new RuntimeException(
                    'Ride does not belong to this rider.'
                );
            }

            if (
                strcasecmp(
                    (string) $lockedRide->payment_method,
                    'Card'
                ) !== 0
            ) {
                throw new RuntimeException(
                    'Ride is not configured for card payment.'
                );
            }

            /*
             * Reuse the existing authoritative payment ledger row.
             *
             * Never trust an amount supplied by a client.
             */
            $existing = PaymentTransaction::query()
                ->where('ride_id', $lockedRide->id)
                ->where('purpose', 'ride_payment')
                ->where('type', 'payment')
                ->latest('id')
                ->first();

            if ($existing) {
                return $existing;
            }

            $tipCents = $lockedRide->status === 'awaiting_payment'
                ? (int) $lockedRide->getRawOriginal('card_tip_cents')
                : 0;
            $authoritativeAmount = bcadd(
                (string) $lockedRide->fare,
                bcdiv((string) $tipCents, '100', 2),
                2
            );

            if (
                $this->decimalToCents(
                    $authoritativeAmount
                ) <= 0
            ) {
                throw new RuntimeException(
                    'Ride fare must be greater than zero.'
                );
            }

            $uuid = (string) Str::uuid();

            return PaymentTransaction::create([
                /*
                 * These are LOCAL identifiers until Stripe creates
                 * the PaymentIntent.
                 */
                'transaction_id' => 'ride_local_'.$uuid,

                'reference' => 'TRIDE-RIDE-'.
                    $lockedRide->id.
                    '-'.
                    strtoupper(
                        Str::random(10)
                    ),

                'payment_provider_id' => $provider->id,

                'user_id' => $rider->id,

                'ride_id' => $lockedRide->id,

                'provider_payment_id' => null,

                'provider_charge_id' => null,

                'amount' => $authoritativeAmount,

                'currency' => 'USD',

                'type' => 'payment',

                'purpose' => 'ride_payment',

                'status' => 'pending',

                'description' => 'Card payment for ride #'.
                    $lockedRide->id,

                'payment_method' => 'Card',

                'metadata' => [
                    'ride_id' => $lockedRide->id,

                    'rider_id' => $rider->id,

                    'source' => 'ride_payment_service',

                    'stripe_created' => false,
                    'card_tip_cents' => $tipCents,
                    'capture_method' => $lockedRide->status === 'awaiting_payment'
                        ? 'manual' : 'automatic',
                ],
            ]);
        });
    }

    /**
     * Create or recover the Stripe PaymentIntent for an already
     * prepared authoritative ride-payment ledger transaction.
     *
     * The Stripe amount always comes from payment_transactions.amount,
     * never from the mobile client.
     */
    public function createStripeIntent(
        PaymentTransaction $transaction,
        User $rider
    ): array {
        if ((int) $transaction->user_id !== (int) $rider->id) {
            throw new RuntimeException(
                'Payment transaction does not belong to this rider.'
            );
        }

        if ($transaction->purpose !== 'ride_payment') {
            throw new RuntimeException(
                'Payment transaction is not a ride payment.'
            );
        }

        if ($transaction->type !== 'payment') {
            throw new RuntimeException(
                'Invalid ride payment transaction type.'
            );
        }

        /*
         * If Stripe already exists, do not create another PaymentIntent.
         *
         * The API/controller can retrieve it later if a fresh
         * client_secret is required.
         */
        $manualCapture = ($transaction->metadata['capture_method'] ?? null) === 'manual';

        if ($transaction->provider_payment_id) {
            $secret = null;
            if ($manualCapture && $transaction->status === 'pending') {
                $existingIntent = $this->stripe->retrieveCardAuthorization(
                    (string) $transaction->provider_payment_id
                );
                if ($existingIntent->capture_method !== 'manual') {
                    throw new RuntimeException('Unexpected Stripe capture method.');
                }
                $secret = $existingIntent->client_secret;
            }

            return [
                'transaction' => $transaction,
                'payment_intent_id' => $transaction->provider_payment_id,
                'client_secret' => $secret,
                'reused' => true,
            ];
        }

        /*
         * Exact decimal -> cents conversion.
         *
         * Example:
         * 17.42 -> 1742
         *
         * Avoid binary floating-point arithmetic for money.
         */
        $amountCents = $this->decimalToCents(
            (string) $transaction->amount
        );

        if ($amountCents <= 0) {
            throw new RuntimeException(
                'Ride payment amount must be greater than zero.'
            );
        }

        /*
         * Stable forever for this ledger transaction.
         *
         * If Stripe accepts the request but our response is lost,
         * retrying this exact operation cannot create a second
         * PaymentIntent.
         */
        $idempotencyKey =
            'tride:ride-payment:'.$transaction->id;

        $metadata = [
            'payment_transaction_id' => (string) $transaction->id,
            'ride_id' => (string) $transaction->ride_id,
            'rider_id' => (string) $transaction->user_id,
            'purpose' => 'ride_payment',
        ];

        $intent = $manualCapture
            ? $this->stripe->createCardAuthorization(
                $amountCents, (string) $transaction->currency, $idempotencyKey, $metadata
            )
            : $this->stripe->createPaymentIntent(
                $amountCents, (string) $transaction->currency, $idempotencyKey, $metadata
            );

        /*
         * Persist Stripe evidence only after Stripe returned
         * successfully.
         */
        $updated = DB::transaction(function () use (
            $transaction,
            $intent,
            $idempotencyKey
        ) {
            $locked = PaymentTransaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * Another request may have persisted Stripe evidence while
             * this request was in flight. Never overwrite it.
             */
            if ($locked->provider_payment_id) {
                return $locked;
            }

            $metadata = $locked->metadata ?? [];

            $metadata['stripe_created'] = true;
            $metadata['stripe_idempotency_key'] =
                $idempotencyKey;

            $locked->forceFill([
                'provider_payment_id' => $intent->id,
                'status' => 'pending',
                'metadata' => $metadata,
            ])->save();

            return $locked->fresh();
        });

        return [
            'transaction' => $updated,
            'payment_intent_id' => $updated->provider_payment_id,
            'client_secret' => $intent->client_secret,
            'reused' => false,
        ];
    }

    /**
     * Mark a ride payment completed from verified provider evidence.
     *
     * IMPORTANT:
     * The caller must verify the Stripe webhook signature before
     * invoking this method.
     */
    public function markStripePaymentSucceeded(
        string $paymentIntentId,
        ?string $chargeId = null,
        ?int $amountReceivedCents = null,
        ?string $currency = null,
        array $providerMetadata = []
    ): PaymentTransaction {
        return DB::transaction(function () use (
            $paymentIntentId,
            $chargeId,
            $amountReceivedCents,
            $currency,
            $providerMetadata
        ) {
            $transaction = PaymentTransaction::query()
                ->where('provider_payment_id', $paymentIntentId)
                ->where('purpose', 'ride_payment')
                ->where('type', 'payment')
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                throw new RuntimeException(
                    'Ride payment transaction not found.'
                );
            }

            /*
             * Stripe success evidence is mandatory on every delivery,
             * including duplicate webhook deliveries.
             *
             * Idempotence must never bypass evidence validation.
             */
            if ($amountReceivedCents === null) {
                throw new RuntimeException(
                    'Missing Stripe payment amount.'
                );
            }

            $expectedCents = $this->decimalToCents(
                (string) $transaction->amount
            );

            if ($amountReceivedCents !== $expectedCents) {
                throw new RuntimeException(
                    'Stripe payment amount mismatch.'
                );
            }

            if ($currency === null || trim($currency) === '') {
                throw new RuntimeException(
                    'Missing Stripe payment currency.'
                );
            }

            if (
                strtolower($currency) !==
                strtolower((string) $transaction->currency)
            ) {
                throw new RuntimeException(
                    'Stripe payment currency mismatch.'
                );
            }

            /*
             * A signed Stripe event must identify the exact local
             * transaction, ride, rider and payment purpose.
             * Missing evidence fails closed.
             */
            $requiredMetadata = [
                'payment_transaction_id',
                'ride_id',
                'rider_id',
                'purpose',
            ];

            foreach ($requiredMetadata as $key) {
                if (
                    ! array_key_exists($key, $providerMetadata) ||
                    $providerMetadata[$key] === null ||
                    $providerMetadata[$key] === ''
                ) {
                    throw new RuntimeException(
                        "Missing Stripe payment metadata: {$key}."
                    );
                }
            }

            if (
                (string) $providerMetadata['payment_transaction_id'] !==
                    (string) $transaction->id
            ) {
                throw new RuntimeException(
                    'Stripe payment transaction metadata mismatch.'
                );
            }

            if (
                (string) $providerMetadata['ride_id'] !==
                    (string) $transaction->ride_id
            ) {
                throw new RuntimeException(
                    'Stripe ride metadata mismatch.'
                );
            }

            if (
                (string) $providerMetadata['rider_id'] !==
                    (string) $transaction->user_id
            ) {
                throw new RuntimeException(
                    'Stripe rider metadata mismatch.'
                );
            }

            if (
                $providerMetadata['purpose'] !== 'ride_payment'
            ) {
                throw new RuntimeException(
                    'Stripe payment purpose mismatch.'
                );
            }

            /*
             * Only after every piece of signed Stripe evidence has been
             * validated may a duplicate completed event become a no-op.
             */
            if ($transaction->status === 'completed') {
                return $transaction;
            }

            if (! $transaction->ride_id) {
                throw new RuntimeException(
                    'Ride payment transaction has no ride.'
                );
            }

            $ride = Ride::query()
                ->whereKey($transaction->ride_id)
                ->lockForUpdate()
                ->first();

            if (! $ride) {
                throw new RuntimeException(
                    'Ride for payment transaction not found.'
                );
            }

            if ((int) $ride->rider_id !== (int) $transaction->user_id) {
                throw new RuntimeException(
                    'Ride payment ownership mismatch.'
                );
            }

            if (
                strcasecmp(
                    (string) $ride->payment_method,
                    'Card'
                ) !== 0
            ) {
                throw new RuntimeException(
                    'Ride is not configured for card payment.'
                );
            }

            $now = now();

            $metadata = $transaction->metadata ?? [];

            $metadata['stripe_succeeded'] = true;

            $transaction->forceFill([
                'provider_charge_id' => $chargeId ?: $transaction->provider_charge_id,

                'status' => 'completed',

                'processed_at' => $transaction->processed_at ?: $now,

                'captured_at' => $transaction->captured_at ?: $now,

                'failed_at' => null,

                'metadata' => $metadata,
            ])->save();

            /*
             * Stripe success is the authoritative evidence required
             * before a Card ride becomes paid.
             */
            if ($ride->payment_status !== 'paid') {
                $ride->forceFill([
                    'payment_status' => 'paid',
                ])->save();
            }

            return $transaction->fresh();
        });
    }

    public function captureCompletedLiveRide(Ride $ride): void
    {
        $key = (string) config('ride_card_capture.stripe_secret');
        if (!str_starts_with($key, 'sk_live_') ||
            $ride->status !== 'completed' ||
            strcasecmp((string) $ride->payment_method, 'Card') !== 0) {
            throw new RuntimeException('Live capture requires a completed card ride.');
        }

        $payments = PaymentTransaction::query()
            ->where('ride_id', $ride->id)
            ->where('purpose', 'ride_payment')
            ->where('type', 'payment')
            ->whereIn('status', ['authorized', 'completed'])
            ->whereNotNull('provider_payment_id')
            ->limit(2)
            ->get();

        if ($payments->count() !== 1) {
            throw new RuntimeException('Expected one authorized ride payment.');
        }

        $payment = $payments->first();
        $amount = $this->decimalToCents((string) $payment->amount);
        $tip = (int) ($payment->metadata['card_tip_cents'] ?? 0);
        if ($amount <= 0 || $tip < 0 ||
            $amount !== $this->decimalToCents((string) $ride->fare) + $tip ||
            strtolower((string) $payment->currency) !== 'usd' ||
            ($payment->metadata['capture_method'] ?? null) !== 'manual') {
            throw new RuntimeException('Final fare differs from the authorized total or is unsupported.');
        }

        $intent = $this->stripe->retrieveCardAuthorization((string) $payment->provider_payment_id);
        if ($intent->livemode !== true ||
            $intent->capture_method !== 'manual' ||
            $intent->id !== $payment->provider_payment_id ||
            (int) $intent->amount !== $amount ||
            $intent->currency !== 'usd' ||
            ($intent->metadata->purpose ?? null) !== 'ride_payment' ||
            (string) ($intent->metadata->ride_id ?? '') !== (string) $ride->id ||
            (string) ($intent->metadata->rider_id ?? '') !== (string) $ride->rider_id ||
            (string) ($intent->metadata->payment_transaction_id ?? '') !== (string) $payment->id) {
            throw new RuntimeException('Stripe authorization does not match the ride.');
        }

        if ($intent->status === 'succeeded' && (int) $intent->amount_received === $amount) {
            return;
        }

        if ($payment->status !== 'authorized' ||
            $intent->status !== 'requires_capture' ||
            (int) $intent->amount_capturable !== $amount) {
            throw new RuntimeException('Stripe authorization is not capturable.');
        }

        $this->stripe->captureCardAuthorization(
            $intent->id,
            $amount,
            'tride:ride-capture:'.$payment->id,
        );
    }

    /**
     * Convert an authoritative two-decimal database amount to cents
     * without passing through binary floating-point arithmetic.
     *
     * Examples:
     * 0.01  -> 1
     * 17.42 -> 1742
     * 25.00 -> 2500
     */
    public function recordCardAuthorization(
        Ride $ride,
        User $rider
    ): PaymentTransaction {
        if ((int) $ride->rider_id !== (int) $rider->id ||
            strcasecmp((string) $ride->payment_method, 'Card') !== 0 ||
            $ride->status !== 'awaiting_payment') {
            throw new RuntimeException('Ride is not awaiting card authorization.');
        }

        $transaction = PaymentTransaction::query()
            ->where('ride_id', $ride->id)
            ->where('user_id', $rider->id)
            ->where('purpose', 'ride_payment')
            ->where('type', 'payment')
            ->latest('id')
            ->firstOrFail();

        if (! $transaction->provider_payment_id) {
            throw new RuntimeException('Card authorization has not been created.');
        }

        $intent = $this->stripe->retrieveCardAuthorization(
            (string) $transaction->provider_payment_id
        );

        return DB::transaction(function () use ($ride, $rider, $transaction, $intent) {
            $locked = PaymentTransaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentRide = Ride::query()
                ->whereKey($ride->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $currentRide->rider_id !== (int) $rider->id ||
                strcasecmp((string) $currentRide->payment_method, 'Card') !== 0 ||
                $currentRide->status !== 'awaiting_payment' ||
                (int) $locked->ride_id !== (int) $currentRide->id ||
                (int) $locked->user_id !== (int) $rider->id ||
                ! in_array($locked->status, ['pending', 'authorized'], true)) {
                throw new RuntimeException('Ride or payment state changed.');
            }

            $amount = $this->decimalToCents((string) $locked->amount);
            $tipCents = (int) $currentRide->getRawOriginal('card_tip_cents');
            if ($amount <= 0 ||
                $tipCents !== (int) ($locked->metadata['card_tip_cents'] ?? 0) ||
                $amount !== $this->decimalToCents((string) $currentRide->fare) + $tipCents ||
                $intent->id !== $locked->provider_payment_id ||
                $intent->capture_method !== 'manual' ||
                $intent->status !== 'requires_capture' ||
                (int) $intent->amount !== $amount ||
                (int) $intent->amount_capturable !== $amount ||
                strtolower((string) $intent->currency) !== strtolower((string) $locked->currency) ||
                (string) ($intent->metadata->payment_transaction_id ?? '') !== (string) $locked->id ||
                (string) ($intent->metadata->ride_id ?? '') !== (string) $currentRide->id ||
                (string) ($intent->metadata->rider_id ?? '') !== (string) $rider->id ||
                ($intent->metadata->purpose ?? null) !== 'ride_payment') {
                throw new RuntimeException('Stripe did not confirm the expected authorization.');
            }

            if ($locked->authorized_at === null || $locked->status !== 'authorized') {
                $locked->forceFill([
                    'status' => 'authorized',
                    'authorized_at' => $locked->authorized_at ?? now(),
                ])->save();
            }

            return $locked;
        }, 3);
    }

    private function decimalToCents(string $amount): int
    {
        $amount = trim($amount);

        if (! preg_match(
            '/^\d+(?:\.\d{1,2})?$/',
            $amount
        )) {
            throw new RuntimeException(
                'Invalid ride payment decimal amount.'
            );
        }

        [$whole, $fraction] = array_pad(
            explode('.', $amount, 2),
            2,
            ''
        );

        $fraction = str_pad(
            $fraction,
            2,
            '0'
        );

        /*
         * Guard the integer conversion before multiplication.
         * Stripe amounts for rides should never approach this limit,
         * but financial conversion should still fail closed.
         */
        $maxWhole = intdiv(PHP_INT_MAX - 99, 100);

        if (
            strlen($whole) > strlen((string) $maxWhole) ||
            (
                strlen($whole) === strlen((string) $maxWhole) &&
                strcmp($whole, (string) $maxWhole) > 0
            )
        ) {
            throw new RuntimeException(
                'Ride payment amount exceeds supported range.'
            );
        }

        return ((int) $whole * 100) + (int) $fraction;
    }
}
