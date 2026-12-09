<?php

namespace App\Observers;

use App\Models\Ride;
use App\Services\MaskedRideRelayLifecycleService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class MaskedRideRelayObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Ride $ride): void
    {
        $this->dispatch($ride);
    }

    public function updated(Ride $ride): void
    {
        if (
            !$ride->wasChanged('status') &&
            !$ride->wasChanged('driver_id') &&
            !$ride->wasChanged('rider_id')
        ) {
            return;
        }

        $this->dispatch($ride);
    }

    private function dispatch(Ride $ride): void
    {
        $terminal = in_array(
            strtolower((string) $ride->status),
            ['completed', 'cancelled'],
            true
        );

        // Always revoke terminal rides when the relay is enabled.
        if (!$terminal && !config('masked_relay.lifecycle_observer_enabled', false)) {
            return;
        }

        if (!config('masked_relay.enabled', false)) {
            return;
        }

        // Do not swallow synchronization exceptions.
        // This is not an atomic revocation guarantee after commit.
        app(MaskedRideRelayLifecycleService::class)
            ->synchronize((int) $ride->getKey());
    }
}
