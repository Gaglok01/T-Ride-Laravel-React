<?php

namespace App\Services;

use App\Models\User;

class MaskedParticipantPhoneProvider
{
    public function getPhones(int $riderId, int $driverId): ?array
    {
        if ($riderId <= 0 || $driverId <= 0 || $riderId === $driverId) {
            return null;
        }

        $users = User::query()
            ->whereIn('id', [$riderId, $driverId])
            ->get(['id', 'phone_number']);

        if ($users->count() !== 2) {
            return null;
        }

        $rider = $users->firstWhere('id', $riderId);
        $driver = $users->firstWhere('id', $driverId);

        if (!$rider || !$driver) {
            return null;
        }

        return [
            'rider' => $this->relayPhone($rider->phone_number),
            'driver' => $this->relayPhone($driver->phone_number),
        ];
    }

    private function relayPhone(?string $value): string
    {
        $phone = trim((string) $value);

        if (preg_match('/^\+[1-9][0-9]{1,14}$/D', $phone) === 1) {
            return $phone;
        }

        // Interpret only common US/NANP phone formats.
        if (preg_match('/^\+?[0-9(). -]+$/D', $phone) !== 1) {
            return '';
        }

        $digits = preg_replace('/[^0-9]/', '', $phone);

        if (!str_starts_with($phone, '+') && strlen($digits) === 10) {
            $digits = '1'.$digits;
        }

        return preg_match('/^1[2-9][0-9]{9}$/D', $digits) === 1
            ? '+'.$digits
            : '';
    }
}
