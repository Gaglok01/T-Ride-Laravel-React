<?php

namespace App\Http\Controllers\Api;

use Illuminate\Support\Facades\URL;

use App\Http\Controllers\Controller;
use App\Models\DispatchLog;
use App\Models\ManualBooking;
use App\Services\ManualBookingNotificationService;
use App\Services\Payments\ExternalDriverStripeConnectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManualBookingAssignmentController extends Controller
{
    /**
     * Resolve a plaintext public token to its booking.
     *
     * Only the SHA-256 digest exists in the database.
     */
    private function findBookingByToken(string $token): ?ManualBooking
    {
        if (strlen($token) !== 64) {
            return null;
        }

        return ManualBooking::with([
            'driver.user',
            'externalDriver',
        ])
            ->where(
                'confirmation_token',
                hash('sha256', $token)
            )
            ->first();
    }

    /**
     * Common token validity checks.
     */
    private function tokenError(?ManualBooking $booking)
    {
        if (!$booking) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid assignment link.',
            ], 404);
        }

        if (
            !$booking->confirmation_token_expires_at ||
            $booking->confirmation_token_expires_at->isPast()
        ) {
            return response()->json([
                'status' => false,
                'message' => 'This assignment link has expired.',
            ], 410);
        }

        return null;
    }

    /**
     * Display minimum necessary assignment information.
     */
    public function show(string $token)
    {
        $booking = $this->findBookingByToken($token);

        if ($error = $this->tokenError($booking)) {
            return $error;
        }

        return response()->json([
            'status' => true,
            'data' => [
                'booking_id' => $booking->booking_id,
                'type' => $booking->type,
                'trip_type' => $booking->trip_type,
                'status' => $booking->status,

                'pickup_address' => $booking->pickup_address,
                'pickup_lat' => $booking->pickup_lat,
                'pickup_lng' => $booking->pickup_lng,

                'dropoff_address' => $booking->dropoff_address,
                'dropoff_lat' => $booking->dropoff_lat,
                'dropoff_lng' => $booking->dropoff_lng,

                'scheduled_at' => $booking->scheduled_at,
                'appointment_at' => $booking->appointment_at,
                'scheduled_return_at' => $booking->scheduled_return_at,
                'timezone' => $booking->timezone,

                'driver_pay' => $booking->driver_pay,
                'wait_rate' => $booking->wait_rate,

                'accepted_at' => $booking->accepted_at,
                'declined_at' => $booking->declined_at,

                /*
                 * Operational timeline.
                 * Server timestamps remain authoritative.
                 */
                'en_route_at' => $booking->en_route_at,
                'arrived_pickup_at' =>
                    $booking->arrived_pickup_at,
                'no_show_at' =>
                    $booking->no_show_at,
                'passenger_onboard_at' =>
                    $booking->passenger_onboard_at,
                'arrived_destination_at' =>
                    $booking->arrived_destination_at,
                'wait_started_at' =>
                    $booking->wait_started_at,
                'wait_ended_at' =>
                    $booking->wait_ended_at,
                'return_started_at' =>
                    $booking->return_started_at,
                'final_dropoff_at' =>
                    $booking->final_dropoff_at,
                'completed_at' =>
                    $booking->completed_at,

                'payout_status' =>
                    $booking->payout_status,

                'token_expires_at' =>
                    $booking->confirmation_token_expires_at,

                /*
                 * Registered external drivers must complete their
                 * operational profile before accepting a trip.
                 *
                 * Never expose license numbers, insurance policy
                 * numbers, or home address through this response.
                 */
                'profile_required' =>
                    $booking->isExternalDriver()
                    && !empty($booking->external_driver_id),

                'profile_complete' =>
                    !$booking->isExternalDriver()
                    || empty($booking->external_driver_id)
                    || (
                        $booking->externalDriver
                        && $booking->externalDriver->profileComplete()
                    ),

                'missing_profile_fields' =>
                    (
                        $booking->isExternalDriver()
                        && !empty($booking->external_driver_id)
                        && $booking->externalDriver
                    )
                        ? $booking->externalDriver
                            ->missingProfileFields()
                        : [],
            ],
        ]);
    }

    /**
     * Return only the payout-onboarding state needed by the
     * external-driver assignment portal.
     */
    /**
     * Update the registered external driver's operational profile
     * through this assignment's secure bearer token.
     *
     * The token may update only the ExternalDriver attached to this
     * exact booking.
     */
    public function updateProfile(Request $request, string $token)
    {
        $booking = $this->findBookingByToken($token);

        if ($error = $this->tokenError($booking)) {
            return $error;
        }

        if (
            !$booking->isExternalDriver()
            || empty($booking->external_driver_id)
        ) {
            return response()->json([
                'status' => false,
                'message' =>
                    'Driver profile setup is not available for this assignment.',
            ], 403);
        }

        $driver = $booking->externalDriver;

        if (!$driver) {
            return response()->json([
                'status' => false,
                'message' =>
                    'External driver profile could not be resolved.',
            ], 409);
        }

        $data = $request->validate([
            'address' =>
                'required|string|max:255',
            'address_line2' =>
                'nullable|string|max:255',
            'city' =>
                'required|string|max:120',
            'state' =>
                'required|string|max:120',
            'postal_code' =>
                'required|string|max:20',

            'vehicle_make' =>
                'required|string|max:100',
            'vehicle_model' =>
                'required|string|max:100',
            'vehicle_year' =>
                'required|integer|min:1980|max:' . (now()->year + 1),
            'vehicle_color' =>
                'required|string|max:60',
            'license_plate' =>
                'required|string|max:30',
            'plate_state' =>
                'required|string|max:60',

            'drivers_license_number' =>
                'required|string|max:100',
            'drivers_license_state' =>
                'required|string|max:60',
            'drivers_license_expiration' =>
                'required|date|after_or_equal:today',

            'insurance_company' =>
                'required|string|max:150',
            'insurance_policy_number' =>
                'required|string|max:100',
            'insurance_expiration' =>
                'required|date|after_or_equal:today',
        ]);

        DB::transaction(function () use ($driver, $data) {
            /*
             * Lock the profile row so simultaneous updates cannot
             * overwrite one another unpredictably.
             */
            $lockedDriver = $driver->newQuery()
                ->whereKey($driver->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedDriver->fill($data);
            $lockedDriver->save();
        });

        $driver->refresh();

        return response()->json([
            'status' => true,
            'message' =>
                'Driver profile updated successfully.',
            'data' => [
                'profile_complete' =>
                    $driver->profileComplete(),

                'missing_profile_fields' =>
                    $driver->missingProfileFields(),

                /*
                 * Only non-sensitive operational vehicle data is
                 * returned to the public assignment portal.
                 */
                'vehicle' => [
                    'make' => $driver->vehicle_make,
                    'model' => $driver->vehicle_model,
                    'year' => $driver->vehicle_year,
                    'color' => $driver->vehicle_color,
                    'license_plate' => $driver->license_plate,
                    'plate_state' => $driver->plate_state,
                ],
            ],
        ]);
    }

    public function payoutStatus(
        string $token,
        ExternalDriverStripeConnectService $stripeConnect
    ) {
        $booking = $this->findBookingByToken($token);

        if ($error = $this->tokenError($booking)) {
            return $error;
        }

        if (
            !$booking->isExternalDriver() ||
            !$booking->external_driver_id
        ) {
            return response()->json([
                'status' => false,
                'message' =>
                    'Payout setup is not available for this assignment.',
            ], 403);
        }

        $driver = $booking->externalDriver;

        if (!$driver) {
            return response()->json([
                'status' => false,
                'message' =>
                    'External driver identity could not be resolved.',
            ], 409);
        }

        try {
            /*
             * Stripe remains authoritative once an account exists.
             * No Stripe API call is necessary before onboarding starts.
             */
            if ($driver->activeStripeAccountId()) {
                $stripeConnect->refreshAccountStatus($driver);
                $driver->refresh();
            }

            return response()->json([
                'status' => true,
                'data' => [
                    'connected' =>
                        !empty($driver->activeStripeAccountId()),

                    'details_submitted' =>
                        (bool) $driver->activeStripeDetailsSubmitted(),

                    'charges_enabled' =>
                        (bool) $driver->activeStripeChargesEnabled(),

                    'payouts_enabled' =>
                        (bool) $driver->activeStripePayoutsEnabled(),

                    'ready' =>
                        $driver->payoutReady(),

                    'onboarding_completed_at' =>
                        $driver->activeStripeOnboardingCompletedAt(),
                ],
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to retrieve payout account status.',
            ], 500);
        }
    }

    /**
     * Start or continue provider-hosted payout onboarding for the
     * external identity attached to this exact assignment.
     */
    public function payoutOnboarding(
        string $token,
        ExternalDriverStripeConnectService $stripeConnect
    ) {
        $booking = $this->findBookingByToken($token);

        if ($error = $this->tokenError($booking)) {
            return $error;
        }

        if (
            !$booking->isExternalDriver() ||
            !$booking->external_driver_id
        ) {
            return response()->json([
                'status' => false,
                'message' =>
                    'Payout setup is not available for this assignment.',
            ], 403);
        }

        $driver = $booking->externalDriver;

        if (!$driver) {
            return response()->json([
                'status' => false,
                'message' =>
                    'External driver identity could not be resolved.',
            ], 409);
        }

        try {
            /*
             * Never disclose the assignment bearer token to the
             * payout provider.
             *
             * Refresh authorization uses a short-lived Laravel signed
             * URL scoped only to this ExternalDriver. Return is a
             * generic T-Ride page with no sensitive capability.
             */
            $refreshUrl = URL::temporarySignedRoute(
                'external-driver.payout.refresh',
                now()->addMinutes(60),
                [
                    'externalDriver' => $driver->id,
                ]
            );

            $returnUrl = route(
                'external-driver.payout.return'
            );

            $url = $stripeConnect->createOnboardingLink(
                driver: $driver,
                refreshUrl: $refreshUrl,
                returnUrl: $returnUrl,
            );

            return response()->json([
                'status' => true,
                'url' => $url,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to start payout account setup.',
            ], 500);
        }
    }

    /**
     * Accept an assignment.
     */
    public function accept(Request $request, string $token)
    {
        $booking = $this->findBookingByToken($token);

        if ($error = $this->tokenError($booking)) {
            return $error;
        }

        try {
            $booking = DB::transaction(function () use ($booking) {
                /*
                 * Lock the row so ACCEPT and DECLINE cannot win
                 * simultaneously.
                 */
                $locked = ManualBooking::whereKey($booking->id)
                    ->lockForUpdate()
                    ->first();

                if (!$locked) {
                    abort(404, 'Manual booking not found.');
                }

                /*
                 * Re-check expiration after acquiring the lock.
                 */
                if (
                    !$locked->confirmation_token_expires_at ||
                    $locked->confirmation_token_expires_at->isPast()
                ) {
                    abort(410, 'This assignment link has expired.');
                }

                /*
                 * Idempotent ACCEPT.
                 */
                if (
                    $locked->status === ManualBooking::STATUS_ACCEPTED &&
                    $locked->accepted_at
                ) {
                    return $locked;
                }

                /*
                 * A decision cannot be reversed using the same link.
                 */
                if ($locked->status === ManualBooking::STATUS_DECLINED) {
                    abort(
                        409,
                        'This assignment has already been declined.'
                    );
                }

                if ($locked->status !== ManualBooking::STATUS_ASSIGNED) {
                    abort(
                        409,
                        'This assignment is no longer awaiting confirmation.'
                    );
                }

                /*
                 * Registered external partners must have a complete
                 * operational profile before accepting an assignment.
                 *
                 * One-off external drivers remain supported because
                 * they do not have an external_driver_id.
                 */
                if (
                    $locked->isExternalDriver()
                    && !empty($locked->external_driver_id)
                ) {
                    $externalDriver = $locked->externalDriver;

                    if (!$externalDriver) {
                        abort(
                            409,
                            'External driver profile could not be resolved.'
                        );
                    }

                    if (!$externalDriver->profileComplete()) {
                        abort(
                            422,
                            'Please complete your T-Ride driver profile before accepting this assignment.'
                        );
                    }
                }

                $locked->status = ManualBooking::STATUS_ACCEPTED;
                $locked->accepted_at = now();
                $locked->declined_at = null;
                $locked->save();

                DispatchLog::create([
                    'order_type' => 'manual_booking',
                    'order_id' => $locked->id,
                    'driver_id' => $locked->assigned_driver_id,
                    'dispatcher_id' => null,
                    'action' => 'accepted',
                    'notes' => $locked->isExternalDriver()
                        ? 'External driver accepted assignment'
                        : 'Registered driver accepted assignment',
                ]);

                return $locked;
            });

            return response()->json([
                'status' => true,
                'message' => 'Assignment accepted successfully.',
                'data' => [
                    'booking_id' => $booking->booking_id,
                    'status' => $booking->status,
                    'accepted_at' => $booking->accepted_at,
                ],
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        }
    }

    /**
     * Decline an assignment.
     */
    public function decline(Request $request, string $token)
    {
        $booking = $this->findBookingByToken($token);

        if ($error = $this->tokenError($booking)) {
            return $error;
        }

        try {
            $booking = DB::transaction(function () use ($booking) {
                $locked = ManualBooking::whereKey($booking->id)
                    ->lockForUpdate()
                    ->first();

                if (!$locked) {
                    abort(404, 'Manual booking not found.');
                }

                if (
                    !$locked->confirmation_token_expires_at ||
                    $locked->confirmation_token_expires_at->isPast()
                ) {
                    abort(410, 'This assignment link has expired.');
                }

                /*
                 * Idempotent DECLINE.
                 */
                if (
                    $locked->status === ManualBooking::STATUS_DECLINED &&
                    $locked->declined_at
                ) {
                    return $locked;
                }

                /*
                 * A decision cannot be reversed using the same link.
                 */
                if ($locked->status === ManualBooking::STATUS_ACCEPTED) {
                    abort(
                        409,
                        'This assignment has already been accepted.'
                    );
                }

                if ($locked->status !== ManualBooking::STATUS_ASSIGNED) {
                    abort(
                        409,
                        'This assignment is no longer awaiting confirmation.'
                    );
                }

                $locked->status = ManualBooking::STATUS_DECLINED;
                $locked->declined_at = now();
                $locked->accepted_at = null;
                $locked->save();

                DispatchLog::create([
                    'order_type' => 'manual_booking',
                    'order_id' => $locked->id,
                    'driver_id' => $locked->assigned_driver_id,
                    'dispatcher_id' => null,
                    'action' => 'declined',
                    'notes' => $locked->isExternalDriver()
                        ? 'External driver declined assignment'
                        : 'Registered driver declined assignment',
                ]);

                return $locked;
            });

            return response()->json([
                'status' => true,
                'message' => 'Assignment declined successfully.',
                'data' => [
                    'booking_id' => $booking->booking_id,
                    'status' => $booking->status,
                    'declined_at' => $booking->declined_at,
                ],
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        }
    }

    /**
     * Advance an accepted assignment through its operational workflow.
     *
     * All operational timestamps are generated server-side.
     */
    public function progress(Request $request, string $token)
    {
        $validator = validator($request->all(), [
            'action' => 'required|string|in:'.
                'en_route,'.
                'arrived_pickup,'.
                'no_show,'.
                'passenger_onboard,'.
                'arrived_destination,'.
                'start_wait,'.
                'end_wait,'.
                'return_started,'.
                'final_dropoff,'.
                'complete',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation Error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $booking = $this->findBookingByToken($token);

        if ($error = $this->tokenError($booking)) {
            return $error;
        }

        $action = $validator->validated()['action'];

        try {
            $booking = DB::transaction(function () use (
                $booking,
                $action
            ) {
                $locked = ManualBooking::whereKey($booking->id)
                    ->lockForUpdate()
                    ->first();

                if (!$locked) {
                    abort(404, 'Manual booking not found.');
                }

                if (
                    !$locked->confirmation_token_expires_at ||
                    $locked->confirmation_token_expires_at->isPast()
                ) {
                    abort(
                        410,
                        'This assignment link has expired.'
                    );
                }

                /*
                 * Workflow definition:
                 *
                 * one_way:
                 * accepted
                 * -> en_route
                 * -> arrived_pickup
                 * -> passenger_onboard
                 * -> arrived_destination
                 * -> complete
                 *
                 * round_trip / wait_and_return:
                 * accepted
                 * -> en_route
                 * -> arrived_pickup
                 * -> passenger_onboard
                 * -> arrived_destination
                 * -> start_wait
                 * -> return_started
                 * -> final_dropoff
                 * -> complete
                 */
                $transitions = [
                    'en_route' => [
                        'from' => ManualBooking::STATUS_ACCEPTED,
                        'to' => ManualBooking::STATUS_EN_ROUTE,
                        'timestamp' => 'en_route_at',
                        'log' => 'en_route',
                    ],

                    'arrived_pickup' => [
                        'from' => ManualBooking::STATUS_EN_ROUTE,
                        'to' => ManualBooking::STATUS_ARRIVED_PICKUP,
                        'timestamp' => 'arrived_pickup_at',
                        'log' => 'arrived_pickup',
                    ],

                    'no_show' => [
                        'from' => ManualBooking::STATUS_ARRIVED_PICKUP,
                        'to' => ManualBooking::STATUS_NO_SHOW,
                        'timestamp' => 'no_show_at',
                        'log' => 'no_show',
                    ],

                    'passenger_onboard' => [
                        'from' => ManualBooking::STATUS_ARRIVED_PICKUP,
                        'to' => ManualBooking::STATUS_PASSENGER_ONBOARD,
                        'timestamp' => 'passenger_onboard_at',
                        'log' => 'passenger_onboard',
                    ],

                    'arrived_destination' => [
                        'from' => ManualBooking::STATUS_PASSENGER_ONBOARD,
                        'to' => ManualBooking::STATUS_ARRIVED_DESTINATION,
                        'timestamp' => 'arrived_destination_at',
                        'log' => 'arrived_destination',
                    ],

                    'start_wait' => [
                        'from' => ManualBooking::STATUS_ARRIVED_DESTINATION,
                        'to' => ManualBooking::STATUS_WAITING,
                        'timestamp' => 'wait_started_at',
                        'log' => 'wait_started',
                        'return_only' => true,
                    ],

                    'end_wait' => [
                        'from' => ManualBooking::STATUS_WAITING,
                        'to' => ManualBooking::STATUS_WAIT_ENDED,
                        'timestamp' => 'wait_ended_at',
                        'log' => 'wait_ended',
                        'return_only' => true,
                    ],

                    'return_started' => [
                        'from' => ManualBooking::STATUS_WAIT_ENDED,
                        'to' => ManualBooking::STATUS_RETURN_STARTED,
                        'timestamp' => 'return_started_at',
                        'log' => 'return_started',
                        'return_only' => true,
                    ],

                    'final_dropoff' => [
                        'from' => ManualBooking::STATUS_RETURN_STARTED,
                        'to' => ManualBooking::STATUS_FINAL_DROPOFF,
                        'timestamp' => 'final_dropoff_at',
                        'log' => 'final_dropoff',
                        'return_only' => true,
                    ],
                ];

                /*
                 * Completion has different valid previous states depending
                 * on the trip type.
                 */
                if ($action === 'complete') {
                    $expectedStatus = $locked->requiresReturn()
                        ? ManualBooking::STATUS_FINAL_DROPOFF
                        : ManualBooking::STATUS_ARRIVED_DESTINATION;

                    /*
                     * Idempotent COMPLETE.
                     */
                    if (
                        $locked->status ===
                            ManualBooking::STATUS_PENDING_ADMIN_APPROVAL &&
                        $locked->completed_at
                    ) {
                        return $locked;
                    }

                    if ($locked->status !== $expectedStatus) {
                        abort(
                            409,
                            'Complete is not allowed from the current status.'
                        );
                    }

                    $locked->status =
                        ManualBooking::STATUS_PENDING_ADMIN_APPROVAL;

                    $locked->completed_at = now();

                    /*
                     * Completion still does NOT make earnings payable.
                     */
                    $locked->payout_status =
                        ManualBooking::PAYOUT_PENDING_APPROVAL;

                    $locked->save();

                    DispatchLog::create([
                        'order_type' => 'manual_booking',
                        'order_id' => $locked->id,
                        'driver_id' => $locked->assigned_driver_id,
                        'dispatcher_id' => null,
                        'action' => 'completed',
                        'notes' => $locked->isExternalDriver()
                            ? 'External driver completed assignment; awaiting admin approval'
                            : 'Registered driver completed assignment; awaiting admin approval',
                    ]);

                    return $locked;
                }

                $transition = $transitions[$action] ?? null;

                if (!$transition) {
                    abort(422, 'Unsupported workflow action.');
                }

                if (
                    !empty($transition['return_only']) &&
                    !$locked->requiresReturn()
                ) {
                    abort(
                        409,
                        'This action is only available for return trips.'
                    );
                }

                /*
                 * Idempotency:
                 * repeating the immediately completed action is harmless.
                 */
                if (
                    $locked->status === $transition['to'] &&
                    $locked->{$transition['timestamp']}
                ) {
                    return $locked;
                }

                if ($locked->status !== $transition['from']) {
                    abort(
                        409,
                        'This action is not allowed from the current status.'
                    );
                }

                $locked->status = $transition['to'];
                $locked->{$transition['timestamp']} = now();

                /*
                 * END WAIT financial snapshot.
                 *
                 * The server timestamps are authoritative.
                 * Driver pay remains the agreed base amount.
                 * Wait amount is calculated separately from the hourly
                 * wait rate, and driver_total_pay is the auditable sum.
                 *
                 * This does NOT release earnings or make the booking
                 * payable. Admin approval remains mandatory.
                 */
                if (
                    $action === 'end_wait' &&
                    $locked->wait_started_at &&
                    $locked->wait_ended_at
                ) {
                    $waitSeconds = max(
                        0,
                        $locked->wait_started_at->diffInSeconds(
                            $locked->wait_ended_at
                        )
                    );

                    $locked->wait_duration_seconds = $waitSeconds;

                    if ($locked->wait_rate !== null) {
                        /*
                         * Calculate with 4 intermediate decimal places,
                         * then round only the resulting wait charge
                         * to currency precision.
                         */
                        $waitHours = bcdiv(
                            (string) $waitSeconds,
                            '3600',
                            8
                        );

                        $rawWaitAmount = bcmul(
                            (string) $locked->wait_rate,
                            $waitHours,
                            8
                        );

                        $locked->wait_amount = number_format(
                            round((float) $rawWaitAmount, 2),
                            2,
                            '.',
                            ''
                        );
                    } else {
                        $locked->wait_amount = null;
                    }

                    if (
                        $locked->driver_pay !== null &&
                        $locked->wait_amount !== null
                    ) {
                        $locked->driver_total_pay = bcadd(
                            (string) $locked->driver_pay,
                            (string) $locked->wait_amount,
                            2
                        );
                    } else {
                        $locked->driver_total_pay = null;
                    }
                }

                $locked->save();

                DispatchLog::create([
                    'order_type' => 'manual_booking',
                    'order_id' => $locked->id,
                    'driver_id' => $locked->assigned_driver_id,
                    'dispatcher_id' => null,
                    'action' => $transition['log'],
                    'notes' => 'Driver workflow action: '.$action,
                ]);

                return $locked;
            });

            /*
             * Customer arrival notification is intentionally outside
             * the workflow transaction. SMS/email failure must never
             * roll back a successful ARRIVED transition.
             */
            if (
                $action === 'arrived_pickup' &&
                $booking->arrived_pickup_at &&
                !$booking->customer_arrival_notified_at
            ) {
                try {
                    $notificationService =
                        app(ManualBookingNotificationService::class);

                    $delivery =
                        $notificationService->sendCustomerArrival(
                            $booking
                        );

                    if (
                        !empty($delivery['sms_sent']) ||
                        !empty($delivery['email_sent'])
                    ) {
                        ManualBooking::whereKey($booking->id)
                            ->whereNull(
                                'customer_arrival_notified_at'
                            )
                            ->update([
                                'customer_arrival_notified_at' =>
                                    now(),
                            ]);

                        $booking->refresh();
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error(
                        'Manual booking customer arrival notification failed',
                        [
                            'booking_id' => $booking->id,
                            'message' => $e->getMessage(),
                        ]
                    );
                }
            }

            return response()->json([
                'status' => true,
                'message' => 'Assignment updated successfully.',
                'data' => [
                    'booking_id' => $booking->booking_id,
                    'trip_type' => $booking->trip_type,
                    'status' => $booking->status,

                    'en_route_at' => $booking->en_route_at,
                    'arrived_pickup_at' =>
                        $booking->arrived_pickup_at,
                    'no_show_at' =>
                        $booking->no_show_at,
                    'passenger_onboard_at' =>
                        $booking->passenger_onboard_at,
                    'arrived_destination_at' =>
                        $booking->arrived_destination_at,
                    'wait_started_at' =>
                        $booking->wait_started_at,
                    'wait_ended_at' =>
                        $booking->wait_ended_at,
                    'return_started_at' =>
                        $booking->return_started_at,
                    'final_dropoff_at' =>
                        $booking->final_dropoff_at,
                    'completed_at' =>
                        $booking->completed_at,

                    'payout_status' =>
                        $booking->payout_status,
                ],
            ]);
        } catch (
            \Symfony\Component\HttpKernel\Exception\HttpException $e
        ) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        }
    }

}
