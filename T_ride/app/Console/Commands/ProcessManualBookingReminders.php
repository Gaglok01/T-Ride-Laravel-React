<?php

namespace App\Console\Commands;

use App\Models\ManualBooking;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ProcessManualBookingReminders extends Command
{
    protected $signature =
        'manual-bookings:reminders
        {--dry-run : Show what would happen without sending notifications or writing timestamps}
        {--simulate : Exercise reminder workflow without SMS or email}
        {--live : Actually send reminder notifications}';

    protected $description =
        'Process 24-hour and 2-hour reminders for scheduled manual bookings';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $simulate = (bool) $this->option('simulate');
        $live = (bool) $this->option('live');

        $modeCount =
            ($dryRun ? 1 : 0)
            + ($simulate ? 1 : 0)
            + ($live ? 1 : 0);

        if ($modeCount > 1) {
            $this->error(
                'Choose only one of --dry-run, --simulate, or --live.'
            );

            return self::FAILURE;
        }

        $this->info(
            $dryRun
                ? 'MANUAL BOOKING REMINDERS — DRY RUN'
                : (
                    $simulate
                        ? 'MANUAL BOOKING REMINDERS — SIMULATION'
                        : (
                            $live
                                ? 'MANUAL BOOKING REMINDERS — LIVE'
                                : 'MANUAL BOOKING REMINDERS — SAFE MODE'
                        )
                )
        );

        /*
         * IMPORTANT:
         * scheduled_at currently follows the Manual Booking V2
         * wall-clock contract.
         *
         * We therefore compare "now" in the booking timezone
         * against the stored scheduled wall-clock value.
         *
         * We intentionally do NOT reinterpret scheduled_at as UTC.
         */
        $bookings = ManualBooking::query()
            ->whereNotNull('scheduled_at')
            ->whereNotIn('status', [
                ManualBooking::STATUS_DECLINED,
                ManualBooking::STATUS_CANCELLED,
                ManualBooking::STATUS_COMPLETED,
                ManualBooking::STATUS_PENDING_ADMIN_APPROVAL,
                ManualBooking::STATUS_APPROVED,
            ])
            ->orderBy('scheduled_at')
            ->get();

        $checked = 0;
        $due24 = 0;
        $due2 = 0;

        foreach ($bookings as $booking) {
            $checked++;

            $timezone = $booking->timezone ?: config('app.timezone');

            try {
                $now = Carbon::now($timezone);

                $rawScheduled =
                    $booking->getRawOriginal('scheduled_at');

                $pickup = Carbon::createFromFormat(
                    'Y-m-d H:i:s',
                    $rawScheduled,
                    $timezone
                );
            } catch (\Throwable $e) {
                $this->warn(
                    "SKIP {$booking->booking_id}: invalid timezone/date"
                );

                continue;
            }

            $minutesUntilPickup = $now->diffInMinutes(
                $pickup,
                false
            );

            /*
             * Durable reminder thresholds.
             *
             * > 24h before pickup:
             *     nothing due yet.
             *
             * <= 24h and > 2h:
             *     24h reminder is eligible if not already sent.
             *
             * <= 2h and > 0:
             *     2h reminder has priority if not already sent.
             *
             * <= 0:
             *     pickup time has passed; no reminder.
             *
             * This allows recovery after scheduler downtime while
             * preventing both reminders from becoming due in the
             * same execution.
             */
            $isFuture = $minutesUntilPickup > 0;

            $is2Due =
                $isFuture
                && $minutesUntilPickup <= (2 * 60)
                && $booking->reminder_2h_sent_at === null;

            $is24Due =
                $isFuture
                && $minutesUntilPickup <= (24 * 60)
                && $minutesUntilPickup > (2 * 60)
                && $booking->reminder_24h_sent_at === null;

            $state =
                $is2Due
                    ? 'DUE_2H'
                    : ($is24Due ? 'DUE_24H' : 'NOT_DUE');

            if ($is24Due) {
                $due24++;
            }

            if ($is2Due) {
                $due2++;
            }

            $contacts = app(
                \App\Services\ManualBookingNotificationService::class
            )->driverContacts($booking);

            $isDue = $is24Due || $is2Due;
            $isConfirmed = (bool) $booking->accepted_at;

            $policy = !$isDue
                ? 'NONE'
                : (
                    $isConfirmed
                        ? 'REMIND_ACCEPTED'
                        : 'REMIND_UNCONFIRMED'
                );

            $tokenAction = !$isDue
                ? 'NONE'
                : (
                    $isConfirmed
                        ? 'KEEP_EXISTING'
                        : 'ROTATE_ON_LIVE'
                );

            if (($simulate || $live) && $isDue) {
                $sentColumn = $is24Due
                    ? 'reminder_24h_sent_at'
                    : 'reminder_2h_sent_at';

                $claimColumn = $is24Due
                    ? 'reminder_24h_claimed_at'
                    : 'reminder_2h_claimed_at';

                /*
                 * Atomic claim:
                 * - sent reminder cannot be reclaimed
                 * - fresh claim blocks another worker
                 * - abandoned claim older than 10 minutes
                 *   can be recovered
                 */
                $claimed = ManualBooking::whereKey($booking->id)
                    ->whereNull($sentColumn)
                    ->where(function ($query) use ($claimColumn) {
                        $query
                            ->whereNull($claimColumn)
                            ->orWhere(
                                $claimColumn,
                                '<',
                                now()->subMinutes(10)
                            );
                    })
                    ->update([
                        $claimColumn => now(),
                    ]);

                $this->line(
                    'SIM_CLAIM=' .
                    ($claimed === 1 ? 'ACQUIRED' : 'BLOCKED') .
                    ' | BOOKING=' . $booking->booking_id .
                    ' | WINDOW=' . ($is24Due ? '24H' : '2H')
                );

                if ($claimed === 1) {
                    if ($simulate) {
                        $this->line(
                            'SIM_NEXT=' .
                            (
                                $isConfirmed
                                    ? 'KEEP_TOKEN_AND_BUILD_REMINDER'
                                    : 'ROTATE_TOKEN_ON_LIVE_AND_BUILD_REMINDER'
                            )
                        );
                    }

                    if ($live) {
                        $notificationService = app(
                            \App\Services\ManualBookingNotificationService::class
                        );

                        $assignmentUrl = null;

                        /*
                         * Accepted drivers keep the existing token because
                         * it powers the operational web console.
                         *
                         * Unconfirmed drivers receive a fresh secure link.
                         */
                        if (!$isConfirmed) {
                            try {
                                $assignmentUrl =
                                    $notificationService
                                        ->rotateReminderToken($booking);

                                $booking->refresh();
                            } catch (\Throwable $e) {
                                ManualBooking::whereKey($booking->id)
                                    ->update([
                                        $claimColumn => null,
                                    ]);

                                $this->error(
                                    'REMINDER_TOKEN_ROTATION_FAILED' .
                                    ' | BOOKING=' . $booking->booking_id
                                );

                                continue;
                            }
                        }

                        $label = $is2Due ? '2-Hour' : '24-Hour';

                        try {
                            $result =
                                $notificationService->sendReminder(
                                    $booking,
                                    $label,
                                    $assignmentUrl,
                                    $contacts['phone'] ?? null,
                                    $contacts['email'] ?? null
                                );
                        } catch (\Throwable $e) {
                            $result = [
                                'sms_sent' => false,
                                'email_sent' => false,
                            ];
                        }

                        $smsSent =
                            (bool) ($result['sms_sent'] ?? false);

                        $emailSent =
                            (bool) ($result['email_sent'] ?? false);

                        /*
                         * Cost-conscious finalization:
                         *
                         * If either channel succeeds, the reminder is
                         * considered processed. This prevents a successful
                         * Twilio SMS from being sent again merely because
                         * email failed.
                         *
                         * If both fail, release the claim immediately so
                         * the reminder can be retried.
                         */
                        if ($smsSent || $emailSent) {
                            ManualBooking::whereKey($booking->id)
                                ->whereNull($sentColumn)
                                ->whereNotNull($claimColumn)
                                ->update([
                                    $sentColumn => now(),
                                    $claimColumn => null,
                                ]);

                            $this->info(
                                'REMINDER_SENT' .
                                ' | BOOKING=' . $booking->booking_id .
                                ' | WINDOW=' .
                                    ($is2Due ? '2H' : '24H') .
                                ' | SMS=' .
                                    ($smsSent ? 'YES' : 'NO') .
                                ' | EMAIL=' .
                                    ($emailSent ? 'YES' : 'NO')
                            );
                        } else {
                            ManualBooking::whereKey($booking->id)
                                ->whereNull($sentColumn)
                                ->update([
                                    $claimColumn => null,
                                ]);

                            $this->warn(
                                'REMINDER_FAILED' .
                                ' | BOOKING=' . $booking->booking_id .
                                ' | WINDOW=' .
                                    ($is2Due ? '2H' : '24H') .
                                ' | CLAIM_RELEASED=YES'
                            );
                        }
                    }
                }
            }

            $this->line(
                implode(' | ', [
                    'ID=' . $booking->id,
                    'BOOKING=' . $booking->booking_id,
                    'STATUS=' . $booking->status,
                    'TZ=' . $timezone,
                    'NOW=' . $now->format('Y-m-d H:i:s T'),
                    'PICKUP=' . $pickup->format('Y-m-d H:i:s T'),
                    'MINUTES=' . round($minutesUntilPickup, 1),
                    'ACCEPTED=' .
                        ($booking->accepted_at ? 'YES' : 'NO'),
                    '24H_SENT=' .
                        ($booking->reminder_24h_sent_at ? 'YES' : 'NO'),
                    '2H_SENT=' .
                        ($booking->reminder_2h_sent_at ? 'YES' : 'NO'),
                    'HAS_PHONE=' .
                        (!empty($contacts['phone']) ? 'YES' : 'NO'),
                    'HAS_EMAIL=' .
                        (!empty($contacts['email']) ? 'YES' : 'NO'),
                    'ACTION=' . $state,
                    'POLICY=' . $policy,
                    'TOKEN_ACTION=' . $tokenAction,
                ])
            );
        }

        $this->newLine();

        $this->info(
            "SUMMARY checked={$checked} due_24h={$due24} due_2h={$due2}"
        );

        if ($dryRun) {
            $this->comment(
                'DRY RUN COMPLETE — NO SMS, NO EMAIL, NO DB WRITE'
            );
        } elseif ($simulate) {
            $this->comment(
                'SIMULATION MODE READY — DELIVERY STILL DISABLED'
            );
            $this->comment(
                'NO SMS / NO EMAIL SENT'
            );
        } elseif ($live) {
            $this->info(
                'LIVE REMINDER PROCESSING COMPLETE'
            );
        } else {
            $this->warn(
                'SAFE MODE — NOTHING SENT. Use --dry-run, --simulate, or --live.'
            );
        }

        return self::SUCCESS;
    }
}
