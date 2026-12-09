<?php

namespace App\Console\Commands;

use App\Models\ExternalDriver;
use App\Models\ExternalDriverProfileToken;
use App\Services\ManualBookingNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExternalDriverProfileCampaign extends Command
{
    protected $signature = 'external-drivers:profile-campaign
        {--live : Actually create tokens and send notifications}
        {--driver= : Send only to one external driver ID}
        {--expires=7 : Link expiration in days}';

    protected $description = 'Send secure profile-update links to incomplete external drivers';

    public function handle(ManualBookingNotificationService $notifications): int
    {
        $live = (bool) $this->option('live');
        $driverId = $this->option('driver');
        $expiresDays = max(1, min(30, (int) $this->option('expires')));

        $query = ExternalDriver::query()
            ->where('status', 'active')
            ->orderBy('id');

        if ($driverId !== null && $driverId !== '') {
            $query->whereKey((int) $driverId);
        }

        $drivers = $query->get()
            ->filter(fn (ExternalDriver $driver) => ! $driver->profileComplete())
            ->values();

        $this->newLine();
        $this->info($live ? 'MODE: LIVE' : 'MODE: DRY RUN');
        $this->line('Expiration: '.$expiresDays.' day(s)');
        $this->line('Eligible incomplete drivers: '.$drivers->count());
        $this->newLine();

        if ($drivers->isEmpty()) {
            $this->warn('No incomplete active external drivers found.');
            return self::SUCCESS;
        }

        foreach ($drivers as $driver) {
            $hasPhone = ! empty($driver->phone_normalized);
            $hasEmail = ! empty($driver->email_normalized);

            $this->line(
                sprintf(
                    'Driver ID=%d | name=%s | phone=%s | email=%s',
                    $driver->id,
                    $driver->name,
                    $hasPhone ? 'YES' : 'NO',
                    $hasEmail ? 'YES' : 'NO'
                )
            );

            if (! $live) {
                $this->line('  WOULD_CREATE_TOKEN=YES');
                $this->line('  WOULD_SEND_SMS='.($hasPhone ? 'YES' : 'NO'));
                $this->line('  WOULD_SEND_EMAIL='.($hasEmail ? 'YES' : 'NO'));
                continue;
            }

            $token = bin2hex(random_bytes(32));

            DB::transaction(function () use ($driver, $token, $expiresDays) {
                ExternalDriverProfileToken::where(
                    'external_driver_id',
                    $driver->id
                )->delete();

                ExternalDriverProfileToken::create([
                    'external_driver_id' => $driver->id,
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => now()->addDays($expiresDays),
                ]);
            });

            $url = url('/driver/profile/'.$token);

            $firstName = trim(
                preg_split('/\s+/', trim((string) $driver->name))[0] ?? 'Driver'
            );

            $sms =
                "T-Ride Driver Profile Update\n\n".
                "Hello {$firstName}, T-Ride has updated its driver profile requirements. ".
                "Please use the secure link below to complete or update your driver profile:\n\n".
                $url."\n\n".
                "For your security, do not send your license or insurance information by text or email. ".
                "Enter it only through the secure T-Ride form.";

            $email =
                "Hello {$firstName},\n\n".
                "T-Ride has updated its driver profile requirements. ".
                "Please complete or update your address, vehicle, driver license, and insurance information using the secure link below:\n\n".
                $url."\n\n".
                "This secure link expires in {$expiresDays} day(s) and becomes unusable after your profile is successfully submitted.\n\n".
                "For your security, please do not send your driver license, insurance information, or home address by text or email. ".
                "Enter this information only through the secure T-Ride form.\n\n".
                "Thank you,\n".
                "T-Ride";

            $smsSent = false;
            $emailSent = false;

            if ($hasPhone) {
                $smsSent = $notifications->sendSms(
                    $driver->phone_normalized,
                    $sms
                );
            }

            if ($hasEmail) {
                $emailSent = $notifications->sendEmail(
                    $driver->email_normalized,
                    'T-Ride Driver Profile Update Required',
                    $email
                );
            }

            $this->line('  TOKEN_CREATED=YES');
            $this->line('  SMS_SENT='.($smsSent ? 'YES' : 'NO'));
            $this->line('  EMAIL_SENT='.($emailSent ? 'YES' : 'NO'));
        }

        $this->newLine();

        if (! $live) {
            $this->warn('DRY RUN ONLY — no tokens created and no notifications sent.');
        } else {
            $this->info('LIVE campaign processing complete.');
        }

        return self::SUCCESS;
    }
}
