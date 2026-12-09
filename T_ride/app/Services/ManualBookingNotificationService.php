<?php

namespace App\Services;

use App\Models\ManualBooking;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Twilio\Rest\Client;

class ManualBookingNotificationService
{
    /**
     * Send an SMS through the existing T-Ride Twilio account.
     */
    public function sendSms(string $to, string $message): bool
    {
        $to = trim($to);

        if ($to === '') {
            return false;
        }

        try {
            $sid = config('services.twilio.sid');
            $token = config('services.twilio.token');
            $from = config('services.twilio.from');

            if (!$sid || !$token || !$from) {
                Log::warning(
                    'Manual booking SMS configuration missing'
                );

                return false;
            }

            $client = new Client($sid, $token);

            $client->messages->create(
                $to,
                [
                    'from' => $from,
                    'body' => $message,
                ]
            );

            return true;

        } catch (\Throwable $e) {
            Log::error(
                'Manual booking SMS delivery failed',
                [
                    'to' => $to,
                    'message' => $e->getMessage(),
                ]
            );

            return false;
        }
    }

    /**
     * Send a simple operational email using T-Ride's
     * existing Laravel SMTP configuration.
     */
    public function sendEmail(
        string $to,
        string $subject,
        string $message
    ): bool {
        $to = trim($to);

        if (
            $to === ''
            || !filter_var($to, FILTER_VALIDATE_EMAIL)
        ) {
            return false;
        }

        try {
            Mail::raw(
                $message,
                function ($mail) use ($to, $subject) {
                    $mail->to($to)
                        ->subject($subject);
                }
            );

            return true;

        } catch (\Throwable $e) {
            Log::error(
                'Manual booking email delivery failed',
                [
                    'to' => $to,
                    'message' => $e->getMessage(),
                ]
            );

            return false;
        }
    }

    /**
     * Build the initial driver assignment message.
     */
    public function assignmentMessage(
        ManualBooking $booking,
        string $assignmentUrl
    ): string {
        $pickupTime = $booking->scheduled_at
            ? $booking->scheduled_at->format(
                'M j, Y g:i A'
            )
            : 'To be confirmed';

        $lines = [
            'T-Ride scheduled ride assignment',
            '',
            'Pickup: ' . $pickupTime,
            'From: ' . $booking->pickup_address,
            'To: ' . $booking->dropoff_address,
        ];

        if ($booking->appointment_at) {
            $lines[] =
                'Appointment: ' .
                $booking->appointment_at->format(
                    'M j, Y g:i A'
                );
        }

        if ($booking->requiresReturn()) {
            $returnTime = $booking->scheduled_return_at
                ? $booking->scheduled_return_at->format(
                    'M j, Y g:i A'
                )
                : 'To be confirmed';

            $lines[] = 'Return: ' . $returnTime;
        }

        if (
            $booking->driver_pay !== null
            && (float) $booking->driver_pay > 0
        ) {
            $lines[] =
                'Driver pay: $' .
                number_format(
                    (float) $booking->driver_pay,
                    2
                );
        }

        /*
         * Registered external partners with an incomplete
         * operational profile must complete it before ACCEPT.
         *
         * The same secure assignment URL opens the profile form.
         * Never place license, insurance, or address details in
         * SMS/email.
         */
        if (
            $booking->isExternalDriver()
            && !empty($booking->external_driver_id)
        ) {
            $booking->loadMissing('externalDriver');

            if (
                $booking->externalDriver
                && !$booking->externalDriver->profileComplete()
            ) {
                $lines[] = '';
                $lines[] =
                    'ACTION REQUIRED: Complete your T-Ride driver profile before accepting this assignment.';
                $lines[] =
                    'Open the secure assignment link below to complete your profile.';
            }
        }

        $lines[] = '';
        $lines[] =
            'Accept or decline this assignment:';
        $lines[] = $assignmentUrl;

        return implode(PHP_EOL, $lines);
    }

    /**
     * Deliver an assignment through all available
     * contact channels.
     *
     * Failure of one channel does not block the other.
     */
    /**
     * Resolve contact information for either a registered
     * T-Ride driver or an external driver.
     */
    public function driverContacts(ManualBooking $booking): array
    {
        if ($booking->isExternalDriver()) {
            return [
                'phone' => $booking->external_driver_phone,
                'email' => $booking->external_driver_email,
                'name' => $booking->external_driver_name,
            ];
        }

        $booking->loadMissing('driver.user');

        $driver = $booking->driver;
        $user = $driver?->user;

        return [
            'phone' => $user?->phone_number,
            'email' => $user?->email,
            'name' =>
                $driver?->name
                ?? $user?->name
                ?? 'Driver',
        ];
    }

    /**
     * Build a 24-hour or 2-hour operational reminder.
     *
     * The assignment URL is included only while the driver
     * is still awaiting confirmation.
     */
    public function reminderMessage(
        ManualBooking $booking,
        string $label,
        ?string $assignmentUrl = null
    ): string {
        $pickupTime = $booking->scheduled_at
            ? $booking->scheduled_at->format('M j, Y g:i A')
            : 'To be confirmed';

        $lines = [
            "T-Ride {$label} ride reminder",
            '',
            'Pickup: ' . $pickupTime,
            'From: ' . $booking->pickup_address,
            'To: ' . $booking->dropoff_address,
        ];

        if ($booking->appointment_at) {
            $lines[] =
                'Appointment: ' .
                $booking->appointment_at->format(
                    'M j, Y g:i A'
                );
        }

        if ($booking->requiresReturn()) {
            $returnTime = $booking->scheduled_return_at
                ? $booking->scheduled_return_at->format(
                    'M j, Y g:i A'
                )
                : 'To be confirmed';

            $lines[] = 'Return: ' . $returnTime;
        }

        if (
            $booking->driver_pay !== null
            && (float) $booking->driver_pay > 0
        ) {
            $lines[] =
                'Driver pay: $' .
                number_format(
                    (float) $booking->driver_pay,
                    2
                );
        }

        $lines[] = '';

        if ($booking->accepted_at) {
            $lines[] = 'Status: Confirmed / Accepted';
        } else {
            $lines[] = 'Status: Confirmation required';

            if ($assignmentUrl) {
                $lines[] = 'Accept or decline:';
                $lines[] = $assignmentUrl;
            }
        }

        return implode(PHP_EOL, $lines);
    }

    /**
     * Deliver a scheduled ride reminder through the available
     * driver contact channels.
     *
     * This method performs delivery only. Reminder idempotency
     * remains the responsibility of the reminder command.
     */
    /**
     * Generate a fresh secure assignment URL for an unconfirmed
     * driver reminder.
     *
     * Only the SHA-256 digest is persisted. The plaintext token
     * exists only long enough to build the returned URL.
     *
     * IMPORTANT:
     * Never call this for an already accepted assignment because
     * the existing token powers the operational driver console.
     */
    public function rotateReminderToken(
        ManualBooking $booking
    ): string {
        if ($booking->accepted_at) {
            throw new \LogicException(
                'Cannot rotate token for an accepted assignment.'
            );
        }

        $rawToken = bin2hex(random_bytes(32));

        $timezone =
            $booking->timezone
            ?: config('app.timezone');

        $now = \Carbon\Carbon::now($timezone);

        $missionEndRaw =
            $booking->getRawOriginal('scheduled_return_at')
            ?: $booking->getRawOriginal('appointment_at')
            ?: $booking->getRawOriginal('scheduled_at');

        $minimumExpiry = $now->copy()->addHours(48);

        $missionExpiry = null;

        if ($missionEndRaw) {
            try {
                $missionExpiry =
                    \Carbon\Carbon::createFromFormat(
                        'Y-m-d H:i:s',
                        $missionEndRaw,
                        $timezone
                    )->addHours(24);
            } catch (\Throwable $e) {
                $missionExpiry = null;
            }
        }

        $expiresAt =
            $missionExpiry
            && $missionExpiry->greaterThan($minimumExpiry)
                ? $missionExpiry
                : $minimumExpiry;

        $booking->confirmation_token =
            hash('sha256', $rawToken);

        /*
         * Store the expiry as an absolute instant compatible with
         * the existing timestamp column.
         */
        $booking->confirmation_token_expires_at =
            $expiresAt->copy()->utc();

        $booking->save();

        return url(
            '/manual-booking/assignment/' . $rawToken
        );
    }

    public function sendReminder(
        ManualBooking $booking,
        string $label,
        ?string $assignmentUrl,
        ?string $phone,
        ?string $email
    ): array {
        $message = $this->reminderMessage(
            $booking,
            $label,
            $assignmentUrl
        );

        $smsSent = false;
        $emailSent = false;

        if (!empty($phone)) {
            $smsSent = $this->sendSms(
                $phone,
                $message
            );
        }

        if (!empty($email)) {
            $emailSent = $this->sendEmail(
                $email,
                "T-Ride {$label} Ride Reminder",
                $message
            );
        }

        return [
            'sms_sent' => $smsSent,
            'email_sent' => $emailSent,
        ];
    }

    /**
     * Notify the customer that the assigned driver has arrived
     * at the pickup location.
     */
    public function sendCustomerArrival(
        ManualBooking $booking
    ): array {
        $contacts = $this->driverContacts($booking);

        $driverName = trim(
            (string) ($contacts['name'] ?? 'Your driver')
        );

        $driverPhone = trim(
            (string) ($contacts['phone'] ?? '')
        );

        $lines = [
            'T-Ride: Your driver has arrived at the pickup location.',
            '',
            'Driver: ' . $driverName,
        ];

        if ($driverPhone !== '') {
            $lines[] = 'Driver phone: ' . $driverPhone;
        }

        $lines[] = '';
        $lines[] = 'Please meet your driver when ready.';

        $message = implode(PHP_EOL, $lines);

        $smsSent = false;
        $emailSent = false;

        if (!empty($booking->customer_phone)) {
            $smsSent = $this->sendSms(
                $booking->customer_phone,
                $message
            );
        }

        if (!empty($booking->customer_email)) {
            $emailSent = $this->sendEmail(
                $booking->customer_email,
                'Your T-Ride Driver Has Arrived',
                $message
            );
        }

        return [
            'sms_sent' => $smsSent,
            'email_sent' => $emailSent,
        ];
    }

    public function sendAssignment(
        ManualBooking $booking,
        string $assignmentUrl,
        ?string $phone,
        ?string $email
    ): array {
        $message = $this->assignmentMessage(
            $booking,
            $assignmentUrl
        );

        $smsSent = false;
        $emailSent = false;

        if (!empty($phone)) {
            $smsSent = $this->sendSms(
                $phone,
                $message
            );
        }

        if (!empty($email)) {
            $emailSent = $this->sendEmail(
                $email,
                'T-Ride Scheduled Ride Assignment',
                $message
            );
        }

        return [
            'sms_sent' => $smsSent,
            'email_sent' => $emailSent,
        ];
    }
}
