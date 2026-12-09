<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


/*
|--------------------------------------------------------------------------
| T-Ride Manual Booking Reminders
|--------------------------------------------------------------------------
|
| Process scheduled ride reminders every five minutes.
| The command itself enforces the 24-hour / 2-hour windows and
| durable idempotency claims.
|
*/
\Illuminate\Support\Facades\Schedule::command(
    'manual-bookings:reminders --live'
)
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

\Illuminate\Support\Facades\Schedule::command(
    'rides:release-scheduled --live --limit=20'
)->everyMinute()->withoutOverlapping(10);

\Illuminate\Support\Facades\Artisan::command(
    'cashouts:reconcile-live-pilot {withdrawal}',
    function () {
        $id = (string) $this->argument('withdrawal');
        if (!ctype_digit($id) || (int) $id <= 0) {
            $this->error('A withdrawal ID is required.');
            return 1;
        }

        $withdrawal = \App\Models\WithdrawalRequest::query()
            ->whereKey($id)
            ->where('driver_id', 35)
            ->where('stripe_account_id', 'acct_1UjAotPTYdOR7Uca')
            ->whereNotNull('stripe_transfer_id')
            ->whereNotNull('stripe_payout_id')
            ->whereNotNull('stripe_destination_id')
            ->whereNull('released_at')
            ->first();

        if (!$withdrawal) {
            $this->error('No matching live pilot withdrawal with Stripe evidence.');
            return 1;
        }

        try {
            $settled = app(\App\Services\Payments\DriverCashoutService::class)->settle($withdrawal);
        } catch (\Throwable $error) {
            $this->warn('Stripe settlement was not confirmed. The reservation remains in place.');
            return 1;
        }

        $this->info('Withdrawal '.$settled->id.' is '.$settled->status.'.');
        return 0;
    },
);
