<?php

namespace App\Jobs;

use App\Models\WithdrawalRequest;
use App\Services\Payments\DriverCashoutService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessDriverCashout implements ShouldQueue
{
    use Queueable;

    /**
     * Retry a cashout because Stripe transfer calls are protected
     * by a stable idempotency key in DriverCashoutService.
     */
    public int $tries = 5;

    /**
     * Maximum execution time for one attempt.
     */
    public int $timeout = 60;

    /**
     * Do not retry immediately after a network/provider failure.
     *
     * @var array<int, int>
     */
    public array $backoff = [
        10,
        30,
        60,
        120,
    ];

    public function __construct(
        public readonly int $withdrawalId,
    ) {
        $this->onQueue('cashouts');
    }

    public function handle(
        DriverCashoutService $cashouts,
    ): void {
        $withdrawal = WithdrawalRequest::query()
            ->findOrFail($this->withdrawalId);

        /*
         * Terminal states are intentionally idempotent.
         *
         * A duplicate queue delivery must never cause another
         * Stripe transfer or another wallet settlement.
         */
        if (
            $withdrawal->status === 'paid'
            || $withdrawal->paid_at !== null
        ) {
            return;
        }

        if (
            $withdrawal->status === 'released'
            || $withdrawal->released_at !== null
        ) {
            return;
        }

        /*
         * STAGE 1 — PLATFORM -> CONNECTED ACCOUNT
         *
         * executeTransfer() is idempotent and persists the Stripe
         * transfer ID before this job continues.
         */
        $processed = $cashouts->executeTransfer(
            $withdrawal
        );

        $processed->refresh();

        if ($processed->funding_mode !== 'connected_balance' && ! $processed->stripe_transfer_id) {
            throw new \RuntimeException(
                'Cashout cannot continue without a Stripe transfer ID.'
            );
        }

        /*
         * STAGE 2 — CONNECTED ACCOUNT -> EXTERNAL DESTINATION
         *
         * executePayout() creates either a standard or instant
         * payout according to payout_method.
         *
         * It is protected by its own stable Stripe idempotency key.
         */
        $processed = $cashouts->executePayout(
            $processed
        );

        $processed->refresh();

        /*
         * Never consume the wallet reservation until Stripe payout
         * evidence has been durably persisted.
         */
        if (! $processed->stripe_payout_id) {
            throw new \RuntimeException(
                'Cashout cannot be settled without a Stripe payout ID.'
            );
        }

        /*
         * STAGE 3 — LOCAL WALLET SETTLEMENT
         *
         * At this point we have durable evidence for both:
         *
         *   tr_* = platform -> connected account
         *   po_* = connected account -> external destination
         */
        $cashouts->settle(
            $processed
        );
    }

    public function failed(
        ?Throwable $exception,
    ): void {
        /*
         * IMPORTANT:
         *
         * Do NOT automatically release reserved funds here.
         *
         * A failed queue job does not prove Stripe did not create
         * the transfer. DriverCashoutService deliberately keeps an
         * uncertain transfer reserved to prevent double payment.
         *
         * Failed/uncertain cashouts will be reconciled separately.
         */
        report(
            $exception ?? new \RuntimeException(
                "Driver cashout job {$this->withdrawalId} failed."
            )
        );
    }
}
