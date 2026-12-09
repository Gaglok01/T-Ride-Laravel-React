<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\ExternalDriver;
use App\Models\ManualBooking;
use Illuminate\Http\Request;

class ManualBookingBroadcastController extends Controller
{
    /**
     * Normalize US state names/abbreviations for comparison only.
     *
     * This NEVER modifies a driver profile.
     */
    private function normalizeState(?string $value): string
    {
        $value = strtolower(trim((string) $value));

        if ($value === '') {
            return '';
        }

        $states = [
            'al' => 'alabama',
            'ak' => 'alaska',
            'az' => 'arizona',
            'ar' => 'arkansas',
            'ca' => 'california',
            'co' => 'colorado',
            'ct' => 'connecticut',
            'de' => 'delaware',
            'fl' => 'florida',
            'ga' => 'georgia',
            'hi' => 'hawaii',
            'id' => 'idaho',
            'il' => 'illinois',
            'in' => 'indiana',
            'ia' => 'iowa',
            'ks' => 'kansas',
            'ky' => 'kentucky',
            'la' => 'louisiana',
            'me' => 'maine',
            'md' => 'maryland',
            'ma' => 'massachusetts',
            'mi' => 'michigan',
            'mn' => 'minnesota',
            'ms' => 'mississippi',
            'mo' => 'missouri',
            'mt' => 'montana',
            'ne' => 'nebraska',
            'nv' => 'nevada',
            'nh' => 'new hampshire',
            'nj' => 'new jersey',
            'nm' => 'new mexico',
            'ny' => 'new york',
            'nc' => 'north carolina',
            'nd' => 'north dakota',
            'oh' => 'ohio',
            'ok' => 'oklahoma',
            'or' => 'oregon',
            'pa' => 'pennsylvania',
            'ri' => 'rhode island',
            'sc' => 'south carolina',
            'sd' => 'south dakota',
            'tn' => 'tennessee',
            'tx' => 'texas',
            'ut' => 'utah',
            'vt' => 'vermont',
            'va' => 'virginia',
            'wa' => 'washington',
            'wv' => 'west virginia',
            'wi' => 'wisconsin',
            'wy' => 'wyoming',
            'dc' => 'district of columbia',
        ];

        return $states[$value] ?? $value;
    }

    private function sameCity(
        ?string $actual,
        ?string $requested
    ): bool {
        $actual = strtolower(trim((string) $actual));
        $requested = strtolower(trim((string) $requested));

        return $requested === ''
            || ($actual !== '' && $actual === $requested);
    }

    private function sameState(
        ?string $actual,
        ?string $requested
    ): bool {
        $requested = $this->normalizeState($requested);

        return $requested === ''
            || (
                $this->normalizeState($actual) !== ''
                && $this->normalizeState($actual) === $requested
            );
    }
    /**
     * Preview possible Manual Booking broadcast recipients.
     *
     * IMPORTANT:
     * - read only
     * - does not create a broadcast
     * - does not create recipient records
     * - does not send SMS/email
     *
     * Geographic information is informational for now because some
     * historical registered-driver region values are not reliable.
     */
    public function previewRecipients(
        Request $request,
        ManualBooking $manualBooking
    ) {
        $data = $request->validate([
            'include_registered' => 'sometimes|boolean',
            'include_external' => 'sometimes|boolean',
            'search' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
        ]);

        $includeRegistered =
            $data['include_registered'] ?? true;

        $includeExternal =
            $data['include_external'] ?? true;

        $search = trim((string) ($data['search'] ?? ''));
        $city = trim((string) ($data['city'] ?? ''));
        $state = trim((string) ($data['state'] ?? ''));

        $registered = collect();

        if ($includeRegistered) {
            $registered = Driver::query()
                ->with('user')
                ->where('account_status', 'approved')
                ->orderBy('name')
                ->get()
                ->map(function (Driver $driver) use (
                    $search,
                    $city,
                    $state
                ) {
                    $user = $driver->user;

                    $name =
                        $driver->name
                        ?: $user?->name
                        ?: 'Driver';

                    $phone = trim(
                        (string) ($user?->phone_number ?? '')
                    );

                    $email = trim(
                        (string) ($user?->email ?? '')
                    );

                    $driverCity = trim(
                        (string) ($driver->city ?? '')
                    );

                    $driverState = trim(
                        (string) ($driver->region ?? '')
                    );

                    $searchable = strtolower(
                        implode(' ', [
                            $name,
                            $phone,
                            $email,
                            $driver->address,
                            $driverCity,
                            $driverState,
                        ])
                    );

                    $searchMatch =
                        $search === ''
                        || str_contains(
                            $searchable,
                            strtolower($search)
                        );

                    /*
                     * Geographic values are used only to rank/recommend,
                     * never to remove a driver from the preview.
                     *
                     * Some historical Driver.region values are known
                     * to be inaccurate.
                     */
                    $cityMatch =
                        $this->sameCity(
                            $driverCity,
                            $city
                        );

                    $stateMatch =
                        $this->sameState(
                            $driverState,
                            $state
                        );

                    /*
                     * Historical Driver.region values are not yet
                     * reliable enough to veto an exact city match.
                     *
                     * Examples already observed:
                     * Denton + NE, Henrico + NE, Bronx + NE.
                     *
                     * Therefore:
                     * - when admin asks for a city, exact city match
                     *   is enough for recommendation;
                     * - when only state is supplied, state can still
                     *   be used as a weak recommendation.
                     *
                     * location_reliable remains false so the UI can
                     * clearly distinguish this from verified locality.
                     */
                    $localityMatch =
                        $city !== ''
                            ? $cityMatch
                            : (
                                $state !== ''
                                    ? $stateMatch
                                    : false
                            );

                    $smsAvailable = $phone !== '';

                    $emailAvailable =
                        $email !== ''
                        && filter_var(
                            $email,
                            FILTER_VALIDATE_EMAIL
                        ) !== false;

                    return [
                        'key' => 'registered:'.$driver->id,
                        'source' => 'registered',
                        'driver_id' => $driver->id,
                        'external_driver_id' => null,

                        'name' => $name,
                        'phone' =>
                            $smsAvailable ? $phone : null,
                        'email' =>
                            $emailAvailable ? $email : null,

                        'address' => $driver->address,
                        'city' => $driverCity ?: null,
                        'state' => $driverState ?: null,
                        'postal_code' => null,

                        'account_status' =>
                            $driver->account_status,

                        'profile_complete' => null,

                        'sms_available' => $smsAvailable,
                        'email_available' => $emailAvailable,

                        'contactable' =>
                            $smsAvailable || $emailAvailable,

                        'search_match' => $searchMatch,
                        'city_match' => $cityMatch,
                        'state_match' => $stateMatch,
                        'locality_match' => $localityMatch,

                        /*
                         * Registered-driver geographic data needs
                         * normalization before strict filtering.
                         */
                        'location_reliable' => false,
                    ];
                })
                ->filter(
                    fn (array $driver) =>
                        $driver['search_match']
                )
                ->values();
        }

        $external = collect();

        if ($includeExternal) {
            $external = ExternalDriver::query()
                ->where('status', ExternalDriver::STATUS_ACTIVE)
                ->orderBy('name')
                ->get()
                ->map(function (ExternalDriver $driver) use (
                    $search,
                    $city,
                    $state
                ) {
                    $name =
                        trim((string) $driver->name)
                        ?: 'External Driver';

                    $phone = trim(
                        (string) ($driver->phone ?? '')
                    );

                    $email = trim(
                        (string) ($driver->email ?? '')
                    );

                    $driverCity = trim(
                        (string) ($driver->city ?? '')
                    );

                    $driverState = trim(
                        (string) ($driver->state ?? '')
                    );

                    $searchable = strtolower(
                        implode(' ', [
                            $name,
                            $phone,
                            $email,
                            $driver->address,
                            $driverCity,
                            $driverState,
                            $driver->postal_code,
                        ])
                    );

                    $searchMatch =
                        $search === ''
                        || str_contains(
                            $searchable,
                            strtolower($search)
                        );

                    $cityMatch =
                        $this->sameCity(
                            $driverCity,
                            $city
                        );

                    $stateMatch =
                        $this->sameState(
                            $driverState,
                            $state
                        );

                    /*
                     * External profile has explicit city/state.
                     * State names and abbreviations are normalized,
                     * e.g. TX == Texas, VA == Virginia.
                     */
                    $localityMatch =
                        (
                            $city === ''
                            || $cityMatch
                        )
                        && (
                            $state === ''
                            || $stateMatch
                        )
                        && (
                            $city !== ''
                            || $state !== ''
                        );

                    $smsAvailable = $phone !== '';

                    $emailAvailable =
                        $email !== ''
                        && filter_var(
                            $email,
                            FILTER_VALIDATE_EMAIL
                        ) !== false;

                    $profileComplete =
                        method_exists(
                            $driver,
                            'profileComplete'
                        )
                        ? $driver->profileComplete()
                        : false;

                    return [
                        'key' => 'external:'.$driver->id,
                        'source' => 'external',
                        'driver_id' => null,
                        'external_driver_id' => $driver->id,

                        'name' => $name,
                        'phone' =>
                            $smsAvailable ? $phone : null,
                        'email' =>
                            $emailAvailable ? $email : null,

                        'address' => $driver->address,
                        'city' => $driverCity ?: null,
                        'state' => $driverState ?: null,
                        'postal_code' =>
                            $driver->postal_code,

                        'account_status' =>
                            $driver->status,

                        'profile_complete' =>
                            $profileComplete,

                        'sms_available' =>
                            $smsAvailable,

                        'email_available' =>
                            $emailAvailable,

                        'contactable' =>
                            $smsAvailable
                            || $emailAvailable,

                        'search_match' =>
                            $searchMatch,

                        'city_match' =>
                            $cityMatch,

                        'state_match' =>
                            $stateMatch,

                        'locality_match' =>
                            $localityMatch,

                        /*
                         * A completed external profile has explicit
                         * city/state fields and can be trusted for
                         * locality recommendations.
                         */
                        'location_reliable' =>
                            $profileComplete
                            && $driverCity !== ''
                            && $driverState !== '',
                    ];
                })
                ->filter(
                    fn (array $driver) =>
                        $driver['search_match']
                )
                ->values();
        }

        $all = $registered
            ->concat($external)
            ->sortBy([
                [
                    fn (array $a, array $b) =>
                        ($b['locality_match'] ? 1 : 0)
                        <=>
                        ($a['locality_match'] ? 1 : 0)
                ],
                [
                    fn (array $a, array $b) =>
                        ($b['contactable'] ? 1 : 0)
                        <=>
                        ($a['contactable'] ? 1 : 0)
                ],
                [
                    fn (array $a, array $b) =>
                        strcasecmp(
                            $a['name'],
                            $b['name']
                        )
                ],
            ])
            ->values();

        return response()->json([
            'status' => true,

            'data' => [
                'booking' => [
                    'id' => $manualBooking->id,
                    'booking_id' =>
                        $manualBooking->booking_id,
                    'status' =>
                        $manualBooking->status,
                    'pickup_address' =>
                        $manualBooking->pickup_address,
                    'dropoff_address' =>
                        $manualBooking->dropoff_address,
                    'scheduled_at' =>
                        $manualBooking->scheduled_at,
                    'timezone' =>
                        $manualBooking->timezone,
                    'driver_pay' =>
                        $manualBooking->driver_pay,
                ],

                'requested_filters' => [
                    'search' =>
                        $search !== '' ? $search : null,
                    'city' =>
                        $city !== '' ? $city : null,
                    'state' =>
                        $state !== '' ? $state : null,
                ],

                'summary' => [
                    'registered' =>
                        $registered->count(),

                    'external' =>
                        $external->count(),

                    'total' =>
                        $all->count(),

                    'contactable' =>
                        $all->where(
                            'contactable',
                            true
                        )->count(),

                    'locality_matches' =>
                        $all->where(
                            'locality_match',
                            true
                        )->count(),
                ],

                'recipients' => $all,
            ],
        ]);
    }
}
