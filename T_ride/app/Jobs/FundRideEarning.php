<?php

namespace App\Jobs;

use App\Services\Payments\RideEarningFundingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FundRideEarning implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public int $timeout = 60;
    public array $backoff = [10, 30, 60, 120];

    public function __construct(public readonly int $fundingId)
    {
        $this->onQueue('cashouts');
    }

    public function handle(RideEarningFundingService $funding): void
    {
        $funding->fund($this->fundingId);
    }
}
