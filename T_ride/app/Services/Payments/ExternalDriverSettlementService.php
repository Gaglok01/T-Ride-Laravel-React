<?php

namespace App\Services\Payments;

use App\Models\ExternalDriver;
use App\Models\ExternalDriverSettlement;
use App\Models\ManualBooking;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ExternalDriverSettlementService
{
    public function __construct(
        private ExternalDriverStripeConnectService $stripe
    ) {
    }

    /**
     * Pay one approved/payable external-driver manual booking.
     *
     * Safe to replay:
     * - one settlement per booking
     * - stable Stripe idempotency keys
     * - persisted transfer ID before payout
     * - persisted payout ID before booking becomes posted
     */
    public function settle(
        ManualBooking $manualBooking,
        string $method = 'standard'
    ): ExternalDriverSettlement {
        $method = strtolower($method);

        $stripeMode = $this->stripe->mode();

        if (! in_array(
            $stripeMode,
            ['test', 'live'],
            true
        )) {
            throw new RuntimeException(
                'Invalid Stripe Connect settlement mode.'
            );
        }

        if (! in_array(
            $method,
            ['standard', 'instant'],
            true
        )) {
            throw new RuntimeException(
                "Unsupported external-driver payout method: {$method}"
            );
        }

        /*
         * STEP 1:
         * Validate authoritative booking/driver state and create
         * or recover the durable settlement record.
         *
         * No Stripe API call occurs inside this transaction.
         */
        $settlement = DB::transaction(function () use (
            $manualBooking,
            $method,
            $stripeMode
        ) {
            $booking = ManualBooking::query()
                ->whereKey($manualBooking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $booking->status !==
                ManualBooking::STATUS_APPROVED
            ) {
                throw new RuntimeException(
                    'External-driver payout requires an approved booking.'
                );
            }

            /*
             * A completed replay is successful and must never
             * create another settlement or Stripe operation.
             */
            $existing = ExternalDriverSettlement::query()
                ->where(
                    'manual_booking_id',
                    $booking->id
                )
                ->lockForUpdate()
                ->first();

            if (
                $booking->payout_status ===
                ManualBooking::PAYOUT_POSTED
            ) {
                if (
                    ! $existing ||
                    ! $existing->stripe_transfer_id ||
                    ! $existing->stripe_payout_id
                ) {
                    throw new RuntimeException(
                        'Booking is posted but durable external payout evidence is missing.'
                    );
                }

                return $existing;
            }

            if (
                $booking->payout_status !==
                ManualBooking::PAYOUT_PAYABLE
            ) {
                throw new RuntimeException(
                    'External-driver booking is not payable.'
                );
            }

            if ($booking->assigned_driver_id !== null) {
                throw new RuntimeException(
                    'Registered drivers must use the internal wallet/cashout pipeline.'
                );
            }

            if (! $booking->external_driver_id) {
                throw new RuntimeException(
                    'External-driver identity is missing.'
                );
            }

            $driver = ExternalDriver::query()
                ->whereKey($booking->external_driver_id)
                ->lockForUpdate()
                ->first();

            if (! $driver) {
                throw new RuntimeException(
                    'External driver no longer exists.'
                );
            }

            if (! $driver->payoutReady()) {
                throw new RuntimeException(
                    'External driver payout account is not ready.'
                );
            }

            $activeStripeAccountId =
                $driver->activeStripeAccountId();

            if (! $activeStripeAccountId) {
                throw new RuntimeException(
                    'External driver Stripe account is missing.'
                );
            }

            if ($booking->driver_total_pay === null) {
                throw new RuntimeException(
                    'Final driver total pay is missing.'
                );
            }

            $rawAmount = trim(
                (string) $booking->driver_total_pay
            );

            if (
                ! preg_match(
                    '/^\\d+(?:\\.\\d{1,2})?$/D',
                    $rawAmount
                )
            ) {
                throw new RuntimeException(
                    'Final driver total pay must be a valid amount with at most 2 decimals.'
                );
            }

            $amount = bcadd($rawAmount, '0', 2);

            if (bccomp($amount, '0.00', 2) <= 0) {
                throw new RuntimeException(
                    'Final driver total pay must be greater than zero.'
                );
            }

            $baseKey =
                'manual_booking_external:' .
                $stripeMode .
                ':' .
                $booking->id;

            if ($existing) {
                /*
                 * Immutable financial snapshot protection.
                 */
                if (
                    $existing->stripe_mode !==
                    $stripeMode
                ) {
                    throw new RuntimeException(
                        'Settlement Stripe mode does not match active Connect mode.'
                    );
                }
                if (
                    (int) $existing->external_driver_id !==
                    (int) $driver->id
                ) {
                    throw new RuntimeException(
                        'Settlement external driver does not match booking.'
                    );
                }

                if (
                    bccomp(
                        (string) $existing->amount,
                        $amount,
                        2
                    ) !== 0
                ) {
                    throw new RuntimeException(
                        'Settlement amount does not match approved booking total.'
                    );
                }

                if (
                    $existing->stripe_account_id !==
                    $activeStripeAccountId
                ) {
                    throw new RuntimeException(
                        'Settlement Stripe account does not match external driver.'
                    );
                }

                if (
                    $existing->payout_method !== $method
                ) {
                    throw new RuntimeException(
                        'Settlement payout method cannot be changed after creation.'
                    );
                }

                return $existing;
            }

            return ExternalDriverSettlement::create([
                'manual_booking_id' =>
                    $booking->id,

                'external_driver_id' =>
                    $driver->id,

                'amount' =>
                    $amount,

                'currency' =>
                    'USD',

                'stripe_mode' =>
                    $stripeMode,

                'status' =>
                    ExternalDriverSettlement::STATUS_PENDING,

                'stripe_account_id' =>
                    $activeStripeAccountId,

                'idempotency_key' =>
                    $baseKey,

                'payout_method' =>
                    $method,

                'attempt_count' =>
                    0,
            ]);
        });

        /*
         * Already completely settled.
         */
        if (
            $settlement->status ===
                ExternalDriverSettlement::STATUS_POSTED &&
            $settlement->stripe_transfer_id &&
            $settlement->stripe_payout_id
        ) {
            return $settlement;
        }

        /*
         * Record this execution attempt.
         */
        $settlement = DB::transaction(function () use (
            $settlement
        ) {
            $locked = ExternalDriverSettlement::query()
                ->whereKey($settlement->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->attempt_count =
                (int) $locked->attempt_count + 1;

            $locked->last_error = null;
            $locked->failed_at = null;
            $locked->save();

            return $locked;
        });

        $driver = ExternalDriver::findOrFail(
            $settlement->external_driver_id
        );

        /*
         * Refresh Stripe's authoritative readiness immediately
         * before moving money.
         */
        $this->stripe->refreshAccountStatus($driver);

        $driver->refresh();

        if (! $driver->payoutReady()) {
            throw new RuntimeException(
                'External driver payout account is no longer ready.'
            );
        }

        /*
         * FINAL ENVIRONMENT GUARD:
         *
         * The durable settlement snapshot must still match the
         * currently active Stripe Connect environment immediately
         * before any money-moving Stripe operation.
         */
        $currentStripeMode = $this->stripe->mode();
        $currentStripeAccountId =
            $driver->activeStripeAccountId();

        if (
            $settlement->stripe_mode !==
            $currentStripeMode
        ) {
            throw new RuntimeException(
                'Settlement Stripe mode changed before payout execution.'
            );
        }

        if (
            ! $currentStripeAccountId ||
            $settlement->stripe_account_id !==
                $currentStripeAccountId
        ) {
            throw new RuntimeException(
                'Settlement Stripe account changed before payout execution.'
            );
        }

        $metadata = [
            'manual_booking_id' =>
                (string) $settlement->manual_booking_id,

            'external_driver_id' =>
                (string) $settlement->external_driver_id,

            'settlement_id' =>
                (string) $settlement->id,
        ];

        /*
         * STEP 2:
         * Platform -> connected account.
         *
         * If a prior execution already persisted tr_*, never
         * request another transfer.
         */
        try {
            if (! $settlement->stripe_transfer_id) {
                $transfer = $this->stripe
                    ->transferToExternalDriver(
                        driver: $driver,
                        amount: (string) $settlement->amount,
                        currency: (string) $settlement->currency,
                        idempotencyKey:
                            $settlement->idempotency_key .
                            ':transfer',
                        metadata: $metadata,
                    );

                if (
                    ! isset($transfer->id) ||
                    ! is_string($transfer->id) ||
                    ! str_starts_with(
                        $transfer->id,
                        'tr_'
                    )
                ) {
                    throw new RuntimeException(
                        'Stripe transfer did not return a valid transfer ID.'
                    );
                }

                $settlement = DB::transaction(
                    function () use (
                        $settlement,
                        $transfer
                    ) {
                        $locked =
                            ExternalDriverSettlement::query()
                            ->whereKey($settlement->id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if (
                            $locked->stripe_transfer_id &&
                            $locked->stripe_transfer_id !==
                                $transfer->id
                        ) {
                            throw new RuntimeException(
                                'A different Stripe transfer is already recorded.'
                            );
                        }

                        $locked->stripe_transfer_id =
                            $transfer->id;

                        $locked->transfer_created_at =
                            $locked->transfer_created_at
                            ?? now();

                        $locked->status =
                            ExternalDriverSettlement::
                                STATUS_TRANSFER_CREATED;

                        $locked->last_error = null;
                        $locked->failed_at = null;
                        $locked->save();

                        return $locked;
                    }
                );
            }

            /*
             * STEP 3:
             * Connected account -> bank/card.
             *
             * Stable payout idempotency key means an uncertain
             * network retry asks Stripe for the same operation.
             */
            if (! $settlement->stripe_payout_id) {
                $payout = $this->stripe
                    ->createExternalDriverPayout(
                        driver: $driver,
                        amount: (string) $settlement->amount,
                        currency: (string) $settlement->currency,
                        method:
                            (string) $settlement->payout_method,
                        idempotencyKey:
                            $settlement->idempotency_key .
                            ':payout',
                        metadata: $metadata,
                    );

                if (
                    ! isset($payout->id) ||
                    ! is_string($payout->id) ||
                    ! str_starts_with(
                        $payout->id,
                        'po_'
                    )
                ) {
                    throw new RuntimeException(
                        'Stripe payout did not return a valid payout ID.'
                    );
                }

                $settlement = DB::transaction(
                    function () use (
                        $settlement,
                        $payout
                    ) {
                        $locked =
                            ExternalDriverSettlement::query()
                            ->whereKey($settlement->id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if (
                            ! $locked->stripe_transfer_id
                        ) {
                            throw new RuntimeException(
                                'Cannot record payout without durable transfer evidence.'
                            );
                        }

                        if (
                            $locked->stripe_payout_id &&
                            $locked->stripe_payout_id !==
                                $payout->id
                        ) {
                            throw new RuntimeException(
                                'A different Stripe payout is already recorded.'
                            );
                        }

                        $locked->stripe_payout_id =
                            $payout->id;

                        $locked->payout_created_at =
                            $locked->payout_created_at
                            ?? now();

                        $locked->status =
                            ExternalDriverSettlement::
                                STATUS_PAYOUT_CREATED;

                        $locked->last_error = null;
                        $locked->failed_at = null;
                        $locked->save();

                        return $locked;
                    }
                );
            }

            /*
             * STEP 4:
             * Only after both provider IDs are durable may the
             * booking become POSTED.
             */
            return DB::transaction(
                function () use ($settlement) {
                    $locked =
                        ExternalDriverSettlement::query()
                        ->whereKey($settlement->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $booking = ManualBooking::query()
                        ->whereKey(
                            $locked->manual_booking_id
                        )
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (
                        ! $locked->stripe_transfer_id ||
                        ! $locked->stripe_payout_id
                    ) {
                        throw new RuntimeException(
                            'Cannot post settlement without Stripe transfer and payout evidence.'
                        );
                    }

                    if (
                        $booking->payout_status !==
                            ManualBooking::PAYOUT_PAYABLE &&
                        $booking->payout_status !==
                            ManualBooking::PAYOUT_POSTED
                    ) {
                        throw new RuntimeException(
                            'Booking payout state changed before settlement posting.'
                        );
                    }

                    $locked->status =
                        ExternalDriverSettlement::
                            STATUS_POSTED;

                    $locked->posted_at =
                        $locked->posted_at ?? now();

                    $locked->last_error = null;
                    $locked->failed_at = null;
                    $locked->save();

                    $booking->payout_status =
                        ManualBooking::PAYOUT_POSTED;

                    $booking->earnings_posted_at =
                        $booking->earnings_posted_at
                        ?? now();

                    $booking->save();

                    return $locked->fresh();
                }
            );
        } catch (Throwable $e) {
            /*
             * Preserve any durable tr_* / po_* already obtained.
             * A retry will resume from the missing stage.
             */
            DB::transaction(function () use (
                $settlement,
                $e
            ) {
                $locked =
                    ExternalDriverSettlement::query()
                    ->whereKey($settlement->id)
                    ->lockForUpdate()
                    ->first();

                if (! $locked) {
                    return;
                }

                if (
                    $locked->status !==
                    ExternalDriverSettlement::STATUS_POSTED
                ) {
                    $locked->status =
                        ExternalDriverSettlement::
                            STATUS_FAILED;

                    $locked->failed_at = now();

                    $locked->last_error =
                        mb_substr(
                            $e->getMessage(),
                            0,
                            4000
                        );

                    $locked->save();
                }
            });

            throw $e;
        }
    }
}
