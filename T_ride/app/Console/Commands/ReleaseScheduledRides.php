<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReleaseScheduledRides extends Command
{
    protected $signature = 'rides:release-scheduled
        {--limit=50 : Maximum rows to inspect}
        {--live : Release and dispatch due reservations}';

    protected $description =
        'Inspect or dispatch scheduled rides due for release.';

    public function handle(): int
    {
        $limit = filter_var(
            $this->option('limit'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 500]]
        );

        if ($limit === false) {
            $this->error('Limit must be between 1 and 500.');
            return self::FAILURE;
        }

        if ($this->option('live')) {
            return $this->runLive($limit);
        }

        $now = now('UTC')->format('Y-m-d H:i:s');

        $query = DB::table('rides')
            ->where('status', 'scheduled')
            ->whereNull('driver_id')
            ->whereNull('scheduled_released_at')
            ->whereNotNull('scheduled_at')
            ->whereNotNull('scheduled_dispatch_at')
            ->where('scheduled_dispatch_at', '<=', $now);

        $dueCount = (clone $query)->count();

        $rows = $query
            ->orderBy('scheduled_dispatch_at')
            ->orderBy('id')
            ->limit($limit)
            ->get([
                'id',
                'ride_custom_id',
                'status',
                'scheduled_at',
                'scheduled_timezone',
                'scheduled_dispatch_at',
            ]);

        $this->info('T-RIDE SCHEDULED RELEASE — INSPECTION ONLY');
        $this->line('UTC now: '.$now);
        $this->line('Due rides: '.$dueCount);
        $this->line('Rows inspected: '.$rows->count());

        $this->table(
            [
                'ID',
                'Ride',
                'Status',
                'Pickup UTC',
                'Timezone',
                'Dispatch UTC',
            ],
            $rows->map(fn ($ride) => [
                $ride->id,
                $ride->ride_custom_id,
                $ride->status,
                $ride->scheduled_at,
                $ride->scheduled_timezone,
                $ride->scheduled_dispatch_at,
            ])->all()
        );

        $this->info('READ ONLY — NO RIDES RELEASED');

        return self::SUCCESS;
    }

    private function runLive(int $limit): int
    {
        if (!config('scheduled_rides.enabled') || !config('scheduled_rides.release_enabled')) {
            return self::SUCCESS;
        }

        $lock = \Illuminate\Support\Facades\Cache::lock('t_ride:scheduled_dispatch', 600);
        if (!$lock->get()) {
            return self::SUCCESS;
        }

        try {
            $settings = \App\Models\DispatchSetting::current();
            if (!$settings->auto_dispatch_enabled || $settings->emergency_stop) {
                $this->warn('Auto-dispatch paused. No reservations released.');
                return self::SUCCESS;
            }

            $now = now('UTC')->format('Y-m-d H:i:s');
            $release = app(\App\Services\Ride\ScheduledRideReleaseService::class);
            $inspection = app(\App\Services\Ride\ScheduledRideDispatchService::class);

            $scheduled = DB::table('rides')
                ->where('status', 'scheduled')
                ->whereNull('driver_id')
                ->whereNull('scheduled_released_at')
                ->where('scheduled_at', '>', $now)
                ->where('scheduled_dispatch_at', '<=', $now)
                ->orderBy('scheduled_dispatch_at')
                ->orderBy('id')
                ->limit($limit)
                ->pluck('id');

            foreach ($scheduled as $id) {
                try {
                    $release->releaseOne((int) $id);
                } catch (\Throwable $error) {
                    report($error);
                }
            }

            $pending = DB::table('scheduled_ride_releases as releases')
                ->join('rides', 'rides.id', '=', 'releases.ride_id')
                ->whereIn('releases.state', ['pending', 'retry'])
                ->whereNull('releases.completed_at')
                ->where('rides.scheduled_at', '>', $now)
                ->where(function ($query) use ($now) {
                    $query->whereNull('releases.next_attempt_at')
                        ->orWhere('releases.next_attempt_at', '<=', $now);
                })
                ->orderBy('releases.next_attempt_at')
                ->orderBy('releases.id')
                ->limit($limit)
                ->pluck('releases.ride_id');

            foreach ($pending as $id) {
                try {
                    $decision = $inspection->inspect((int) $id)['decision'];
                    $tracking = DB::table('scheduled_ride_releases')
                        ->where('ride_id', $id)
                        ->whereNull('completed_at');

                    if (in_array($decision, ['cancelled', 'already_assigned'], true)) {
                        $tracking->update([
                            'completed_at' => now('UTC'),
                            'updated_at' => now('UTC'),
                        ]);
                        continue;
                    }

                    if (!in_array($decision, ['eligible_for_targeted_dispatch', 'wait_for_offer'], true)) {
                        $tracking->update([
                            'next_attempt_at' => now('UTC')->addMinutes(5),
                            'updated_at' => now('UTC'),
                        ]);
                        continue;
                    }

                    $stillDue = DB::table('rides')
                        ->where('id', $id)
                        ->where('status', 'searching')
                        ->whereNull('driver_id')
                        ->where('scheduled_at', '>', now('UTC'))
                        ->exists();
                    if (!$stillDue) {
                        continue;
                    }

                    $tracking->update([
                        'next_attempt_at' => now('UTC')->addMinute(),
                        'last_attempt_at' => now('UTC'),
                        'attempt_count' => DB::raw('attempt_count + 1'),
                        'updated_at' => now('UTC'),
                    ]);

                    $response = app(\App\Http\Controllers\Api\DispatchController::class)
                        ->autoAssign(new \Illuminate\Http\Request([
                            'order_type' => 'ride',
                            'order_id' => (int) $id,
                            'dry_run' => false,
                        ]));

                    if ($response->getStatusCode() >= 400) {
                        $this->warn('Dispatch deferred for reservation '.$id.'.');
                    }
                } catch (\Throwable $error) {
                    report($error);
                }
            }

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
