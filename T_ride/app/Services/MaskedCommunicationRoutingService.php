<?php

namespace App\Services;



class MaskedCommunicationRoutingService
{
    // T-RIDE V2-PM15B
    // Internal routing only. Never return this result to mobile clients.

    public function __construct(
        private MaskedRelayAuthorizationService $authorization,
        private MaskedParticipantPhoneProvider $phones
    ) {}

    public function resolve(
        string $from,
        string $to,
        string $channel = 'sms'
    ): ?array {
        if (!in_array($channel, ['sms', 'voice'], true)) {
            return null;
        }

        if (
            !preg_match('/^\+[1-9][0-9]{1,14}$/D', $from) ||
            !preg_match('/^\+[1-9][0-9]{1,14}$/D', $to) ||
            $from === $to
        ) {
            return null;
        }

        $association = $this->authorization->authorizeByRelay($to);

        if (!$association) {
            return null;
        }

        $riderId = (int) $association['rider_user_id'];
        $driverId = (int) $association['driver_user_id'];

        if (
            $riderId <= 0 ||
            $driverId <= 0 ||
            $riderId === $driverId
        ) {
            return null;
        }

        $phones = $this->phones->getPhones($riderId, $driverId);

        if (!is_array($phones)) {
            return null;
        }

        $riderPhone = $phones['rider'] ?? '';
        $driverPhone = $phones['driver'] ?? '';

        if (
            !preg_match('/^\+[1-9][0-9]{1,14}$/D', $riderPhone) ||
            !preg_match('/^\+[1-9][0-9]{1,14}$/D', $driverPhone) ||
            $riderPhone === $driverPhone
        ) {
            return null;
        }

        if ($from === $riderPhone) {
            $role = 'rider';
            $recipient = $driverPhone;
        } elseif ($from === $driverPhone) {
            $role = 'driver';
            $recipient = $riderPhone;
        } else {
            return null;
        }

        return [
            'ride_id' => (int) $association['ride_id'],
            'channel' => $channel,
            'sender_role' => $role,
            'relay_number' => $to,
            'recipient_number' => $recipient,
        ];
    }
}
