<?php

namespace App\Services;

use Aws\Textract\TextractClient;
use Illuminate\Support\Facades\Storage;

class DocumentParserService
{
    protected TextractClient $textract;

    public function __construct()
    {
        $this->textract = new TextractClient([
            'version' => 'latest',
            'region' => env('AWS_TEXTRACT_REGION', 'us-east-2'),
            'credentials' => [
                'key' => env('AWS_ACCESS_KEY_ID'),
                'secret' => env('AWS_SECRET_ACCESS_KEY'),
            ],
        ]);
    }

    public function extractTextFromStoragePath(string $path): string
    {
        $fullPath = Storage::disk('public')->path($path);

        if (!file_exists($fullPath)) {
            return '';
        }

        $result = $this->textract->detectDocumentText([
            'Document' => [
                'Bytes' => file_get_contents($fullPath),
            ],
        ]);

        $text = '';

        foreach (($result['Blocks'] ?? []) as $block) {
            if (($block['BlockType'] ?? '') === 'LINE') {
                $text .= ' ' . ($block['Text'] ?? '');
            }
        }

        return strtoupper($text);
    }

    public function parseText(string $text, ?string $documentType = null): array
    {
        $data = [];
        $text = strtoupper(trim($text));

        if (strlen($text) < 30) {
            return [
                '_document_rejected' => true,
                '_rejection_reason' => 'Document is unreadable. Please upload a clearer photo.',
            ];
        }

        // Reject obvious app screenshots
        $suspiciousWords = [
            'GO ONLINE',
            'EARNINGS TODAY',
            'READY TO ROLL',
            'WAITING FOR NEW REQUESTS',
            'COURIER REQUESTS',
            'OFFLINE',
            'HELLO, DRIVER',
        ];

        foreach ($suspiciousWords as $word) {
            if (stripos($text, $word) !== false) {
                return [
                    '_document_rejected' => true,
                    '_rejection_reason' => 'Screenshot detected instead of real document',
                ];
            }
        }


        // VIN
        if (preg_match('/\b([A-HJ-NPR-Z0-9]{17})\b/', $text, $m)) {
            $data['vehicle_vin'] = $m[1];
        }

        // Nebraska plate, keeps spaces like YUF 639
        if (preg_match('/PLATE\s*#\s*([A-Z0-9]{2,4}\s*[A-Z0-9]{2,4})/i', $text, $m)) {
            $data['vehicle_plate_number'] = trim(preg_replace('/\s+/', ' ', $m[1]));
        }

        // Driver license number from Nebraska DLN
        if (preg_match('/\bDLN\s+([A-Z0-9]{5,20})\b/i', $text, $m)) {
            $data['license_number'] = $m[1];
        }

        // DOB
        if (preg_match('/\bDOB\s+([0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4})/i', $text, $m)) {
            $data['date_of_birth'] = date('Y-m-d', strtotime($m[1]));
        }

        // License expiration: Nebraska field 4B EXP
        if (preg_match('/\b4B\s+EXP\s+([0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4})/i', $text, $m)) {
            $data['license_expiration'] = date('Y-m-d', strtotime($m[1]));
        }

        // Generic expiration text such as: EXPIRES MAY 2026.
        // Keep registration expiry internal to parsing. Driver currently has
        // no dedicated vehicle_registration_expiration DB column.
        if (preg_match('/EXPIRES\s+([A-Z]+)\s+(20[0-9]{2})/i', $text, $m)) {
            $date = date('Y-m-d', strtotime('last day of ' . $m[1] . ' ' . $m[2]));

            if ($date && $documentType === 'vehicle_registration') {
                $data['_vehicle_registration_expiration'] = $date;
            } elseif ($date && $documentType === 'insurance') {
                $data['insurance_expiration'] = $date;
            }
        }

        // Vehicle details: 2012 HONDA CR-V
        if (preg_match('/\b(19[8-9][0-9]|20[0-3][0-9])\s+(HONDA|TOYOTA|FORD|CHEVROLET|CHEVY|NISSAN|HYUNDAI|KIA|BMW|MERCEDES|LEXUS|MAZDA|DODGE|JEEP|SUBARU|VOLKSWAGEN)\s+([A-Z0-9\-\s]{1,30})/i', $text, $m)) {
            $data['vehicle_year'] = $m[1];
            $data['vehicle_make'] = ucfirst(strtolower($m[2]));
            $model = trim($m[3]);
            $model = preg_replace('/\b(MSRP|SPORT|UTILITY|VEHICLE|SUV|SEDAN|GASOLINE|REGISTRATION).*$/i', '', $model);
            $data['vehicle_model'] = trim($model);
        }

        // Vehicle color
        if (preg_match('/\|\s*(BLACK|WHITE|GRAY|GREY|BLUE|RED|GREEN|SILVER|GOLD|YELLOW)\s*\|/i', $text, $m)
            || preg_match('/\b(BLACK|WHITE|GRAY|GREY|BLUE|RED|GREEN|SILVER|GOLD|YELLOW)\b/i', $text, $m)) {
            $data['vehicle_color'] = ucfirst(strtolower($m[1]));
        }

        // Insurance policy number only if real policy wording exists
        if (preg_match('/(?:POLICY\s*(?:NUMBER|NO\.?)?)\s*[:#-]?\s*([A-Z0-9\-]{5,30})/i', $text, $m)) {
            $data['insurance_policy_number'] = $m[1];
        }

        if ($documentType === 'license_front' || $documentType === 'license_back') {
            if (!str_contains($text, 'LICENSE') && !str_contains($text, 'DLN') && !str_contains($text, 'EXP')) {
                return $this->reject('This does not appear to be a valid driver license.');
            }

            if ($missing = $this->requireFields(
                $data,
                ['license_number', 'license_expiration'],
                'Driver license could not be verified. Please upload a clear photo showing the license number and expiration date.'
            )) {
                return $missing;
            }

            if (strtotime($data['license_expiration']) < strtotime(date('Y-m-d'))) {
                return $this->reject('Driver license is expired. Please upload a valid license.');
            }
        }

        if ($documentType === 'insurance') {
            if (!str_contains($text, 'INSURANCE') && !str_contains($text, 'POLICY')) {
                return $this->reject('This does not appear to be a valid insurance document.');
            }

            if ($missing = $this->requireFields(
                $data,
                ['insurance_policy_number', 'insurance_expiration'],
                'Insurance could not be verified. Please upload a clear document showing policy number and expiration date.'
            )) {
                return $missing;
            }

            if (strtotime($data['insurance_expiration']) < strtotime(date('Y-m-d'))) {
                return $this->reject('Insurance document is expired. Please upload current insurance.');
            }
        }

        if ($documentType === 'vehicle_registration') {
            if (!str_contains($text, 'REGISTRATION') && !str_contains($text, 'VIN') && !str_contains($text, 'PLATE')) {
                return $this->reject('This does not appear to be a valid vehicle registration.');
            }

            if ($missing = $this->requireFields(
                $data,
                ['vehicle_vin', 'vehicle_plate_number'],
                'Vehicle registration could not be verified. Please upload a clear photo showing VIN and plate number.'
            )) {
                return $missing;
            }

            if (
                !empty($data['_vehicle_registration_expiration']) &&
                strtotime($data['_vehicle_registration_expiration']) < strtotime(date('Y-m-d'))
            ) {
                return $this->reject('Vehicle registration is expired. Please upload a current registration.');
            }
        }

        if (empty($data)) {
            return [
                '_document_rejected' => true,
                '_rejection_reason' => 'Document could not be verified. Please upload a clear photo of the full document.',
            ];
        }

        return $data;
    }
    private function reject(string $reason): array
    {
        return [
            '_document_rejected' => true,
            '_rejection_reason' => $reason,
        ];
    }

    private function requireFields(array $data, array $fields, string $reason): ?array
    {
        foreach ($fields as $field) {
            if (empty($data[$field])) {
                return $this->reject($reason);
            }
        }

        return null;
    }

}
