<?php

namespace App\Services;

use App\Models\ManualBookingImport;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ManualBookingPoParserService
{
    /**
     * Parse a privately stored PO.
     *
     * SAFETY:
     * - does NOT create a ManualBooking
     * - does NOT dispatch
     * - does NOT notify
     * - does NOT perform financial operations
     */
    public function parse(ManualBookingImport $import): array
    {
        if ($import->mime_type !== 'application/pdf') {
            throw new RuntimeException(
                'V4 text parser currently supports PDF files only.'
            );
        }

        $disk = Storage::disk('manual_booking_pos');

        if (!$disk->exists($import->stored_path)) {
            throw new RuntimeException(
                'PO source file is missing from private storage.'
            );
        }

        $absolutePath = $disk->path($import->stored_path);

        $actualSha = hash_file('sha256', $absolutePath);

        if (
            !$actualSha ||
            !hash_equals((string) $import->sha256, $actualSha)
        ) {
            throw new RuntimeException(
                'PO source file fingerprint does not match import record.'
            );
        }

        $text = $this->extractPdfText($absolutePath);

        if (mb_strlen(trim($text)) < 50) {
            throw new RuntimeException(
                'PDF contains insufficient extractable text.'
            );
        }

        return $this->parseAvoPurchaseOrder($text);
    }

    private function extractPdfText(string $absolutePath): string
    {
        $binary = '/usr/bin/pdftotext';

        if (!is_executable($binary)) {
            throw new RuntimeException(
                'pdftotext executable is unavailable.'
            );
        }

        $command = [
            $binary,
            '-layout',
            '-nopgbrk',
            $absolutePath,
            '-',
        ];

        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open(
            $command,
            $descriptorSpec,
            $pipes,
            null,
            null,
            ['bypass_shell' => true]
        );

        if (!is_resource($process)) {
            throw new RuntimeException(
                'Unable to start local PDF text extraction.'
            );
        }

        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            throw new RuntimeException(
                'PDF text extraction failed: ' .
                trim($stderr ?: 'unknown pdftotext error')
            );
        }

        return str_replace(["\r\n", "\r"], "\n", $stdout);
    }

    private function parseAvoPurchaseOrder(string $text): array
    {
        $warnings = [];

        $poNumber = $this->match(
            '/\bPO\s*#\s*:\s*([A-Z0-9\-]+)/i',
            $text
        );

        $poDate = $this->match(
            '/\bDate\s*:\s*(\d{1,2}\/\d{1,2}\/\d{4})/i',
            $text
        );

        /*
         * AVO uses a two-column PDF layout here:
         *
         * To: ... Recipient:
         * T-Ride ... MICHEAL AKERS
         * ...        Phone: ...
         *
         * Anchor extraction to the right-hand Recipient column.
         */
        $recipient = null;
        $recipientPhone = null;

        if (
            preg_match(
                '/Recipient\s*:\s*\R' .
                '.*?\s{2,}([^\r\n]+)\R' .
                '.*?\s{2,}Phone\s*:\s*([0-9()+.\-\s]+)/i',
                $text,
                $recipientBlock
            )
        ) {
            $recipient = trim($recipientBlock[1]);
            $recipientPhone = trim($recipientBlock[2]);
        }

        /*
         * Appointment is also in the right-hand column. Allow arbitrary
         * horizontal spacing after the heading but do not consume lines
         * beyond the actual date/time value.
         */
        $appointment = $this->match(
            '/Appointment Date\s*&\s*Time\s*:\s*\R' .
            '[^\r\n]*?' .
            '(\d{1,2}\/\d{1,2}\/\d{4}\s+' .
            '\d{1,2}:\d{2}\s*[AP]M)\s*' .
            '\(([^)]+)\)/i',
            $text,
            true
        );

        $tripType = $this->match(
            '/Appointment Trip Type\s*:\s*([^\r\n]+)/i',
            $text
        );

        $authorizedWait = $this->match(
            '/Authorized Wait Time\s*:\s*([^\r\n]+)/i',
            $text
        );

        $estimatedWait = $this->match(
            '/Estimated Wait Time\s*:\s*([0-9.]+)/i',
            $text
        );

        $vehicleType = $this->match(
            '/Vehicle Type\s*:\s*([^\r\n]+)/i',
            $text
        );

        $transportRate = $this->match(
            '/Transportation Price Per Mile.*?\$\s*([0-9.]+)' .
            '\s+([0-9.]+)\s+\$\s*([0-9.]+)/i',
            $text,
            true
        );

        $waitRate = $this->match(
            '/Wait Time Price Per Hour.*?\$\s*([0-9.]+)' .
            '\s+([0-9.]+)\s+\$\s*([0-9.]+)/i',
            $text,
            true
        );

        $deadMiles = $this->match(
            '/Dead Miles.*?\$\s*([0-9.]+)' .
            '\s+([0-9.]+)\s+\$\s*([0-9.]+)/i',
            $text,
            true
        );

        $poTotal = $this->match(
            '/Purchase Order Total\s*:\s*\$\s*([0-9.]+)/i',
            $text
        );

        $poNotes = $this->match(
            '/PO Notes\s*:\s*([^\r\n]+)/i',
            $text
        );

        $specialInstruction = $this->match(
            '/Special Instruction\s*:\s*([^\r\n]+)/i',
            $text
        );

        /*
         * AVO Multi Leg structure:
         *
         * Pickup #1 + pickup time
         * Dropoff #1
         * Pickup #2 + pickup time
         * Dropoff #2
         */
        $legs = $this->parseTripLegs($text);

        if (!$poNumber) {
            $warnings[] = 'PO number was not detected.';
        }

        if (!$recipient) {
            $warnings[] = 'Recipient name was not detected.';
        }

        if (!$appointment) {
            $warnings[] = 'Appointment date/time was not detected.';
        }

        if (count($legs) < 2) {
            $warnings[] =
                'Expected multi-leg trip structure was not fully detected.';
        }

        if (!$poTotal) {
            $warnings[] = 'Purchase order total was not detected.';
        }

        $data = [
            'vendor_format' => 'avo_purchase_order',

            'agency' => 'avo T&L, LLC',

            'reference_number' =>
                $poNumber ? trim($poNumber) : null,

            'po_date' =>
                $poDate ? trim($poDate) : null,

            'passenger' => [
                'name' =>
                    $recipient ? trim($recipient) : null,

                'phone' =>
                    $recipientPhone
                        ? preg_replace('/\D+/', '', $recipientPhone)
                        : null,

                'email' => null,
            ],

            'appointment' => [
                'local_datetime' =>
                    is_array($appointment)
                        ? trim($appointment[0] ?? '')
                        : null,

                'source_timezone_label' =>
                    is_array($appointment)
                        ? trim($appointment[1] ?? '')
                        : null,
            ],

            'trip' => [
                'type' =>
                    $tripType ? trim($tripType) : null,

                'vehicle_type' =>
                    $vehicleType ? trim($vehicleType) : null,

                'authorized_wait' =>
                    $authorizedWait
                        ? strtolower(trim($authorizedWait)) === 'yes'
                        : null,

                'estimated_wait_hours' =>
                    $estimatedWait !== null
                        ? (float) $estimatedWait
                        : null,

                'legs' => $legs,
            ],

            'pricing' => [
                'transportation' => [
                    'rate_per_mile' =>
                        is_array($transportRate)
                            ? (float) ($transportRate[0] ?? 0)
                            : null,

                    'miles' =>
                        is_array($transportRate)
                            ? (float) ($transportRate[1] ?? 0)
                            : null,

                    'total' =>
                        is_array($transportRate)
                            ? (float) ($transportRate[2] ?? 0)
                            : null,
                ],

                'wait_time' => [
                    'rate_per_hour' =>
                        is_array($waitRate)
                            ? (float) ($waitRate[0] ?? 0)
                            : null,

                    'hours' =>
                        is_array($waitRate)
                            ? (float) ($waitRate[1] ?? 0)
                            : null,

                    'total' =>
                        is_array($waitRate)
                            ? (float) ($waitRate[2] ?? 0)
                            : null,
                ],

                'dead_miles' => [
                    'rate_per_mile' =>
                        is_array($deadMiles)
                            ? (float) ($deadMiles[0] ?? 0)
                            : null,

                    'miles' =>
                        is_array($deadMiles)
                            ? (float) ($deadMiles[1] ?? 0)
                            : null,

                    'total' =>
                        is_array($deadMiles)
                            ? (float) ($deadMiles[2] ?? 0)
                            : null,
                ],

                'po_total' =>
                    $poTotal !== null
                        ? (float) $poTotal
                        : null,
            ],

            'notes' => [
                'po_notes' =>
                    $poNotes ? trim($poNotes) : null,

                'special_instruction' =>
                    $specialInstruction
                        ? trim($specialInstruction)
                        : null,
            ],
        ];

        $confidence = [
            'reference_number' =>
                $poNumber ? 1.0 : 0.0,

            'passenger_name' =>
                $recipient ? 1.0 : 0.0,

            'passenger_phone' =>
                $recipientPhone ? 1.0 : 0.0,

            'appointment' =>
                $appointment ? 1.0 : 0.0,

            'trip_type' =>
                $tripType ? 1.0 : 0.0,

            'vehicle_type' =>
                $vehicleType ? 1.0 : 0.0,

            'trip_legs' =>
                count($legs) >= 2 ? 1.0 : 0.5,

            'pricing' =>
                $poTotal ? 1.0 : 0.5,
        ];

        return [
            'data' => $data,
            'confidence' => $confidence,
            'warnings' => $warnings,
        ];
    }

    private function parseTripLegs(string $text): array
    {
        $start = strpos($text, 'Trip Details');

        if ($start === false) {
            return [];
        }

        $end = strpos($text, 'Item', $start);

        $section = $end === false
            ? substr($text, $start)
            : substr($text, $start, $end - $start);

        /*
         * Keep physical lines first. In AVO PDFs, pickup time may be placed
         * in a right-hand column and may continue on the next physical line.
         */
        $lines = preg_split('/\R/', $section);

        $stops = [];
        $current = null;

        foreach ($lines as $line) {
            if (
                preg_match(
                    '/^\s*#\s*(Pickup|Drop\s*off)\s*:\s*(.*)$/i',
                    $line,
                    $marker
                )
            ) {
                if ($current !== null) {
                    $stops[] = $this->finalizeTripStop($current);
                }

                $current = [
                    'type' =>
                        strtolower(
                            preg_replace('/\s+/', '', $marker[1])
                        ) === 'pickup'
                            ? 'pickup'
                            : 'dropoff',

                    'parts' => [
                        trim($marker[2]),
                    ],
                ];

                continue;
            }

            if ($current !== null && trim($line) !== '') {
                $current['parts'][] = trim($line);
            }
        }

        if ($current !== null) {
            $stops[] = $this->finalizeTripStop($current);
        }

        $legs = [];

        for ($i = 0; $i < count($stops); $i++) {
            if ($stops[$i]['type'] !== 'pickup') {
                continue;
            }

            $next = $stops[$i + 1] ?? null;

            if (!$next || $next['type'] !== 'dropoff') {
                continue;
            }

            $legs[] = [
                'sequence' => count($legs) + 1,
                'pickup_address' => $stops[$i]['address_text'],
                'dropoff_address' => $next['address_text'],
                'pickup_time' => $stops[$i]['pickup_time'],
            ];
        }

        return $legs;
    }

    private function finalizeTripStop(array $stop): array
    {
        $body = trim(
            preg_replace(
                '/\s+/',
                ' ',
                implode(' ', $stop['parts'])
            )
        );

        $pickupTime = null;

        /*
         * Handles both:
         * Pickup Time : 03:15 PM (EST)
         *
         * and AVO's split layout:
         * Pickup Time : 05:00
         * Virginia, 23111 PM (EST)
         */
        if (
            preg_match(
                '/Pickup Time\s*:\s*' .
                '(\d{1,2}:\d{2})' .
                '(?:\s*([AP]M))?' .
                '(?:\s*\(([^)]+)\))?/i',
                $body,
                $time
            )
        ) {
            $clock = trim($time[1]);
            $ampm = isset($time[2]) && $time[2] !== ''
                ? strtoupper(trim($time[2]))
                : null;

            $zone = isset($time[3]) && $time[3] !== ''
                ? trim($time[3])
                : null;

            /*
             * If AM/PM + zone were wrapped after address continuation,
             * recover the trailing "PM (EST)" separately.
             */
            if (!$ampm) {
                if (
                    preg_match(
                        '/\b([AP]M)\s*\(([^)]+)\)\s*$/i',
                        $body,
                        $tail
                    )
                ) {
                    $ampm = strtoupper(trim($tail[1]));
                    $zone = trim($tail[2]);
                }
            }

            $pickupTime = [
                'time' =>
                    $ampm
                        ? $clock . ' ' . $ampm
                        : $clock,

                'source_timezone_label' => $zone,
            ];

            /*
             * Remove time-column fragments without removing address text.
             */
            $body = preg_replace(
                '/\s*Pickup Time\s*:\s*' .
                '\d{1,2}:\d{2}' .
                '(?:\s*[AP]M)?' .
                '(?:\s*\([^)]+\))?/i',
                ' ',
                $body
            );

            if ($ampm && $zone) {
                $body = preg_replace(
                    '/\s+\b' .
                    preg_quote($ampm, '/') .
                    '\s*\(' .
                    preg_quote($zone, '/') .
                    '\)\s*$/i',
                    '',
                    $body
                );
            }
        }

        $body = trim(
            preg_replace('/\s+/', ' ', $body)
        );

        return [
            'type' => $stop['type'],
            'address_text' => $body,
            'pickup_time' => $pickupTime,
        ];
    }

    /**
     * Return first capture, or all captures after group 0.
     */
    private function match(
        string $pattern,
        string $text,
        bool $multiple = false
    ): string|array|null {
        if (!preg_match($pattern, $text, $matches)) {
            return null;
        }

        if ($multiple) {
            return array_values(
                array_slice($matches, 1)
            );
        }

        return isset($matches[1])
            ? trim($matches[1])
            : null;
    }
}
