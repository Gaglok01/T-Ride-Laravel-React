<?php

namespace App\Services;

use App\Models\ManualBookingImport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ManualBookingGeoService
{
    /**
     * Resolve pickup/dropoff coordinates and pickup timezone.
     *
     * This method performs Google lookups only.
     * It does NOT write to the database.
     */
    public function resolve(
        ManualBookingImport $import
    ): array {
        return $this->resolveParsed(
            $import->parsed_data ?? []
        );
    }

    /**
     * Resolve geographic data directly from freshly parsed PO data.
     *
     * This allows the parser pipeline to enrich staging data before
     * parsed_data itself has been persisted to the import record.
     *
     * This method performs Google lookups only.
     * It does NOT write to the database.
     */
    public function resolveParsed(
        array $parsed
    ): array {
        $key = config(
            'services.google_maps.server_api_key'
        );

        if (!$key) {
            throw new RuntimeException(
                'Google Maps server API key is not configured.'
            );
        }

        $pickupAddress = data_get(
            $parsed,
            'trip.legs.0.pickup_address'
        );

        $dropoffAddress = data_get(
            $parsed,
            'trip.legs.0.dropoff_address'
        );

        if (!$pickupAddress) {
            throw new RuntimeException(
                'Parsed PO does not contain a pickup address.'
            );
        }

        if (!$dropoffAddress) {
            throw new RuntimeException(
                'Parsed PO does not contain a dropoff address.'
            );
        }

        $pickup = $this->geocode(
            $pickupAddress,
            $key
        );

        $dropoff = $this->geocode(
            $dropoffAddress,
            $key
        );

        /*
         * Use the actual trip date when possible so Google's
         * returned zone metadata reflects DST for that date.
         */
        $date = $this->resolveTripDate($parsed);

        $timezone = $this->timezone(
            $pickup['lat'],
            $pickup['lng'],
            $date,
            $key
        );

        if (
            !in_array(
                $timezone['id'],
                timezone_identifiers_list(),
                true
            )
        ) {
            throw new RuntimeException(
                'Google returned an invalid IANA timezone.'
            );
        }

        return [
            'pickup' => $pickup,
            'dropoff' => $dropoff,

            'timezone' => [
                'id' => $timezone['id'],
                'name' => $timezone['name'],
                'raw_offset' =>
                    $timezone['raw_offset'],
                'dst_offset' =>
                    $timezone['dst_offset'],
            ],
        ];
    }

    private function geocode(
        string $address,
        string $key
    ): array {
        $response = Http::timeout(15)
            ->retry(2, 300)
            ->get(
                'https://maps.googleapis.com/maps/api/geocode/json',
                [
                    'address' => $address,
                    'key' => $key,
                ]
            );

        if (!$response->successful()) {
            throw new RuntimeException(
                'Google Geocoding HTTP request failed.'
            );
        }

        $json = $response->json();

        if (($json['status'] ?? null) !== 'OK') {
            throw new RuntimeException(
                'Google Geocoding failed: ' .
                ($json['status'] ?? 'UNKNOWN')
            );
        }

        $result = $json['results'][0] ?? null;

        $lat = data_get(
            $result,
            'geometry.location.lat'
        );

        $lng = data_get(
            $result,
            'geometry.location.lng'
        );

        if ($lat === null || $lng === null) {
            throw new RuntimeException(
                'Google Geocoding returned no coordinates.'
            );
        }

        return [
            'input_address' => $address,

            'formatted_address' =>
                data_get(
                    $result,
                    'formatted_address'
                ),

            'place_id' =>
                data_get(
                    $result,
                    'place_id'
                ),

            'lat' => (float) $lat,
            'lng' => (float) $lng,
        ];
    }

    private function timezone(
        float $lat,
        float $lng,
        Carbon $date,
        string $key
    ): array {
        $response = Http::timeout(15)
            ->retry(2, 300)
            ->get(
                'https://maps.googleapis.com/maps/api/timezone/json',
                [
                    'location' =>
                        $lat . ',' . $lng,

                    'timestamp' =>
                        $date->timestamp,

                    'key' =>
                        $key,
                ]
            );

        if (!$response->successful()) {
            throw new RuntimeException(
                'Google Time Zone HTTP request failed.'
            );
        }

        $json = $response->json();

        if (($json['status'] ?? null) !== 'OK') {
            throw new RuntimeException(
                'Google Time Zone failed: ' .
                ($json['status'] ?? 'UNKNOWN')
            );
        }

        $id = $json['timeZoneId'] ?? null;

        if (!$id) {
            throw new RuntimeException(
                'Google Time Zone returned no timezone.'
            );
        }

        return [
            'id' => $id,

            'name' =>
                $json['timeZoneName'] ?? null,

            'raw_offset' =>
                $json['rawOffset'] ?? null,

            'dst_offset' =>
                $json['dstOffset'] ?? null,
        ];
    }

    private function resolveTripDate(
        array $parsed
    ): Carbon {
        $appointment = data_get(
            $parsed,
            'appointment.local_datetime'
        );

        if ($appointment) {
            try {
                return Carbon::createFromFormat(
                    'm/d/Y h:i A',
                    $appointment,
                    'UTC'
                );
            } catch (\Throwable) {
                // Fall through to PO date.
            }
        }

        $poDate = data_get(
            $parsed,
            'po_date'
        );

        if ($poDate) {
            try {
                return Carbon::createFromFormat(
                    'm/d/Y H:i:s',
                    $poDate . ' 12:00:00',
                    'UTC'
                );
            } catch (\Throwable) {
                // Fall through.
            }
        }

        return Carbon::now('UTC');
    }
}
