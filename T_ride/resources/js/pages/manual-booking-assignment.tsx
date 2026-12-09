import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Assignment = {
    booking_id: string;
    type: string;
    trip_type: string;
    status: string;

    pickup_address: string;
    pickup_lat: string | number | null;
    pickup_lng: string | number | null;

    dropoff_address: string;
    dropoff_lat: string | number | null;
    dropoff_lng: string | number | null;

    scheduled_at: string | null;
    appointment_at: string | null;
    scheduled_return_at: string | null;
    timezone: string | null;

    driver_pay: string | number | null;
    wait_rate: string | number | null;

    accepted_at: string | null;
    declined_at: string | null;

    en_route_at: string | null;
    arrived_pickup_at: string | null;
    no_show_at: string | null;
    passenger_onboard_at: string | null;
    arrived_destination_at: string | null;
    wait_started_at: string | null;
    wait_ended_at: string | null;
    return_started_at: string | null;
    final_dropoff_at: string | null;
    completed_at: string | null;

    payout_status: string | null;
    token_expires_at: string | null;

    profile_required: boolean;
    profile_complete: boolean;
    missing_profile_fields: string[];
};

type Props = {
    token: string;
};

type PayoutStatus = {
    connected: boolean;
    details_submitted: boolean;
    charges_enabled: boolean;
    payouts_enabled: boolean;
    ready: boolean;
    onboarding_completed_at: string | null;
};

type ProgressAction =
    | 'en_route'
    | 'arrived_pickup'
    | 'no_show'
    | 'passenger_onboard'
    | 'arrived_destination'
    | 'start_wait'
    | 'end_wait'
    | 'return_started'
    | 'final_dropoff'
    | 'complete';

const statusLabels: Record<string, string> = {
    assigned: 'Awaiting Confirmation',
    accepted: 'Accepted',
    declined: 'Declined',
    en_route: 'En Route',
    arrived_pickup: 'At Pickup',
    no_show: 'No Show',
    passenger_onboard: 'Passenger On Board',
    arrived_destination: 'At Destination',
    waiting: 'Waiting',
    wait_ended: 'Wait Ended',
    return_started: 'Return In Progress',
    final_dropoff: 'Final Dropoff',
    pending_admin_approval: 'Awaiting T-Ride Approval',
    approved: 'Approved',
    cancelled: 'Cancelled',
};

export default function ManualBookingAssignment({ token }: Props) {
    const [assignment, setAssignment] = useState<Assignment | null>(null);

    const [loading, setLoading] = useState(true);
    const [working, setWorking] = useState(false);

    const [error, setError] = useState<string | null>(null);

    const [message, setMessage] = useState<string | null>(null);

    const [profileWorking, setProfileWorking] = useState(false);

    const [profileError, setProfileError] = useState<string | null>(null);

    const [profileForm, setProfileForm] = useState({
        address: '',
        address_line2: '',
        city: '',
        state: '',
        postal_code: '',

        vehicle_make: '',
        vehicle_model: '',
        vehicle_year: '',
        vehicle_color: '',
        license_plate: '',
        plate_state: '',

        drivers_license_number: '',
        drivers_license_state: '',
        drivers_license_expiration: '',

        insurance_company: '',
        insurance_policy_number: '',
        insurance_expiration: '',
    });

    const [payoutStatus, setPayoutStatus] = useState<PayoutStatus | null>(null);

    const [payoutLoading, setPayoutLoading] = useState(false);

    const [payoutWorking, setPayoutWorking] = useState(false);

    const [payoutError, setPayoutError] = useState<string | null>(null);

    const apiBase = `/api/manual-bookings/assignment/${token}`;

    const loadAssignment = async () => {
        setLoading(true);
        setError(null);

        try {
            const response = await fetch(apiBase, {
                headers: {
                    Accept: 'application/json',
                },
            });

            const json = await response.json();

            if (!response.ok || !json.status) {
                throw new Error(json.message ?? 'Unable to load assignment.');
            }

            setAssignment(json.data);
        } catch (e) {
            setError(
                e instanceof Error ? e.message : 'Unable to load assignment.',
            );
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        void loadAssignment();
    }, [token]);

    const loadPayoutStatus = async () => {
        setPayoutLoading(true);
        setPayoutError(null);

        try {
            const response = await fetch(`${apiBase}/payout-status`, {
                headers: {
                    Accept: 'application/json',
                },
            });

            const json = await response.json();

            if (!response.ok || !json.status) {
                throw new Error(
                    json.message ?? 'Unable to load payout status.',
                );
            }

            setPayoutStatus(json.data);
        } catch (e) {
            setPayoutError(
                e instanceof Error
                    ? e.message
                    : 'Unable to load payout status.',
            );
        } finally {
            setPayoutLoading(false);
        }
    };

    const startPayoutSetup = async () => {
        if (payoutWorking) {
            return;
        }

        setPayoutWorking(true);
        setPayoutError(null);

        try {
            const response = await fetch(`${apiBase}/payout-onboarding`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({}),
            });

            const json = await response.json();

            if (!response.ok || !json.status || typeof json.url !== 'string') {
                throw new Error(
                    json.message ?? 'Unable to start payout setup.',
                );
            }

            const payoutWindow = window.open(
                json.url,
                '_blank',
                'noopener,noreferrer',
            );

            if (!payoutWindow) {
                window.location.href = json.url;
            }
        } catch (e) {
            setPayoutError(
                e instanceof Error
                    ? e.message
                    : 'Unable to start payout setup.',
            );
        } finally {
            setPayoutWorking(false);
        }
    };

    useEffect(() => {
        if (!assignment) {
            return;
        }

        void loadPayoutStatus();
    }, [assignment?.booking_id, token]);

    useEffect(() => {
        const refreshPayoutStatus = () => {
            if (document.visibilityState === 'visible' && assignment) {
                void loadPayoutStatus();
            }
        };

        window.addEventListener('focus', refreshPayoutStatus);

        document.addEventListener('visibilitychange', refreshPayoutStatus);

        return () => {
            window.removeEventListener('focus', refreshPayoutStatus);

            document.removeEventListener(
                'visibilitychange',
                refreshPayoutStatus,
            );
        };
    }, [assignment?.booking_id, token]);

    /*
     * Scheduled Manual Booking values currently represent
     * booking-local wall-clock values in the database.
     *
     * Do NOT feed these through new Date(), because that would
     * reinterpret them as UTC and shift the displayed time.
     */
    const formatScheduledDate = (value: string | null): string => {
        if (!value) {
            return 'To be confirmed';
        }

        const match = value.match(
            /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/,
        );

        if (!match) {
            return value;
        }

        const [, year, month, day, hour, minute] = match;

        const localDate = new Date(
            Number(year),
            Number(month) - 1,
            Number(day),
            Number(hour),
            Number(minute),
        );

        return localDate.toLocaleString('en-US', {
            dateStyle: 'medium',
            timeStyle: 'short',
        });
    };

    /*
     * Operational timestamps are generated by the server.
     * These can be treated as real timestamps.
     */
    const formatOperationalDate = (value: string | null): string | null => {
        if (!value) {
            return null;
        }

        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return value;
        }

        try {
            return date.toLocaleString('en-US', {
                dateStyle: 'medium',
                timeStyle: 'short',
                ...(assignment?.timezone
                    ? {
                          timeZone: assignment.timezone,
                      }
                    : {}),
            });
        } catch {
            return date.toLocaleString('en-US', {
                dateStyle: 'medium',
                timeStyle: 'short',
            });
        }
    };

    const money = (value: string | number | null): string | null => {
        if (value === null || value === undefined || value === '') {
            return null;
        }

        const amount = Number(value);

        if (Number.isNaN(amount)) {
            return null;
        }

        return amount.toLocaleString('en-US', {
            style: 'currency',
            currency: 'USD',
        });
    };

    const updateProfileField = (
        field: keyof typeof profileForm,
        value: string,
    ) => {
        setProfileForm((current) => ({
            ...current,
            [field]: value,
        }));
    };

    const saveProfile = async () => {
        if (profileWorking) {
            return;
        }

        setProfileWorking(true);
        setProfileError(null);
        setMessage(null);

        try {
            const response = await fetch(`${apiBase}/profile`, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    ...profileForm,
                    vehicle_year: profileForm.vehicle_year
                        ? Number(profileForm.vehicle_year)
                        : null,
                }),
            });

            const json = await response.json();

            if (!response.ok || !json.status) {
                if (response.status === 422 && json.errors) {
                    const firstError = Object.values(json.errors)
                        .flat()
                        .find((value) => typeof value === 'string');

                    throw new Error(
                        typeof firstError === 'string'
                            ? firstError
                            : 'Please check your profile information.',
                    );
                }

                throw new Error(
                    json.message ?? 'Unable to update driver profile.',
                );
            }

            setMessage(
                'Driver profile completed successfully. You may now accept the assignment.',
            );

            await loadAssignment();
        } catch (e) {
            setProfileError(
                e instanceof Error
                    ? e.message
                    : 'Unable to update driver profile.',
            );
        } finally {
            setProfileWorking(false);
        }
    };

    const decide = async (decision: 'accept' | 'decline') => {
        if (working) {
            return;
        }

        setWorking(true);
        setError(null);
        setMessage(null);

        try {
            const response = await fetch(`${apiBase}/${decision}`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({}),
            });

            const json = await response.json();

            if (!response.ok || !json.status) {
                throw new Error(json.message ?? 'Unable to update assignment.');
            }

            setMessage(
                decision === 'accept'
                    ? 'Assignment accepted.'
                    : 'Assignment declined.',
            );

            await loadAssignment();
        } catch (e) {
            setError(
                e instanceof Error ? e.message : 'Unable to update assignment.',
            );
        } finally {
            setWorking(false);
        }
    };

    const progress = async (action: ProgressAction) => {
        if (working) {
            return;
        }

        setWorking(true);
        setError(null);
        setMessage(null);

        try {
            const response = await fetch(`${apiBase}/progress`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    action,
                }),
            });

            const json = await response.json();

            if (!response.ok || !json.status) {
                throw new Error(json.message ?? 'Unable to update trip.');
            }

            setMessage('Trip status updated successfully.');

            await loadAssignment();
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Unable to update trip.');
        } finally {
            setWorking(false);
        }
    };

    const navigationUrl = (
        address: string,
        lat: string | number | null,
        lng: string | number | null,
    ) => {
        let destination = address;

        const parsedLat = lat === null ? NaN : Number(lat);
        const parsedLng = lng === null ? NaN : Number(lng);

        if (Number.isFinite(parsedLat) && Number.isFinite(parsedLng)) {
            destination = `${parsedLat},${parsedLng}`;
        }

        return (
            'https://www.google.com/maps/dir/?api=1' +
            '&travelmode=driving' +
            '&destination=' +
            encodeURIComponent(destination)
        );
    };

    const openNavigation = (
        address: string,
        lat: string | number | null,
        lng: string | number | null,
    ) => {
        window.location.href = navigationUrl(address, lat, lng);
    };

    const isReturnTrip =
        assignment?.trip_type === 'round_trip' ||
        assignment?.trip_type === 'wait_and_return';

    const canDecide = assignment?.status === 'assigned';

    const profileMustBeCompleted = Boolean(
        assignment?.profile_required && !assignment?.profile_complete,
    );

    const canAccept = canDecide && !profileMustBeCompleted;

    const actionForStatus = (): {
        action: ProgressAction;
        label: string;
    } | null => {
        if (!assignment) {
            return null;
        }

        switch (assignment.status) {
            case 'accepted':
                return {
                    action: 'en_route',
                    label: 'Start Trip / En Route',
                };

            case 'en_route':
                return {
                    action: 'arrived_pickup',
                    label: "I've Arrived at Pickup",
                };

            case 'arrived_pickup':
                return {
                    action: 'passenger_onboard',
                    label: 'Passenger On Board',
                };

            case 'passenger_onboard':
                return {
                    action: 'arrived_destination',
                    label: 'Arrived at Destination',
                };

            case 'arrived_destination':
                if (isReturnTrip) {
                    return {
                        action: 'start_wait',
                        label: 'Start Waiting',
                    };
                }

                return {
                    action: 'complete',
                    label: 'Complete Assignment',
                };

            case 'waiting':
                return {
                    action: 'end_wait',
                    label: 'End Wait',
                };

            case 'wait_ended':
                return {
                    action: 'return_started',
                    label: 'Returning Back',
                };

            case 'return_started':
                return {
                    action: 'final_dropoff',
                    label: 'Final Dropoff',
                };

            case 'final_dropoff':
                return {
                    action: 'complete',
                    label: 'Complete Assignment',
                };

            default:
                return null;
        }
    };

    const currentAction = actionForStatus();

    const timeline = assignment
        ? [
              {
                  label: 'Accepted',
                  value: assignment.accepted_at,
              },
              {
                  label: 'En Route',
                  value: assignment.en_route_at,
              },
              {
                  label: 'Arrived at Pickup',
                  value: assignment.arrived_pickup_at,
              },
              {
                  label: 'Passenger On Board',
                  value: assignment.passenger_onboard_at,
              },
              {
                  label: 'Arrived at Destination',
                  value: assignment.arrived_destination_at,
              },
              ...(isReturnTrip
                  ? [
                        {
                            label: 'Waiting Started',
                            value: assignment.wait_started_at,
                        },
                        {
                            label: 'Return Started',
                            value: assignment.return_started_at,
                        },
                        {
                            label: 'Final Dropoff',
                            value: assignment.final_dropoff_at,
                        },
                    ]
                  : []),
              {
                  label: 'Completed',
                  value: assignment.completed_at,
              },
          ]
        : [];

    const showPickupNavigation =
        assignment &&
        ['accepted', 'en_route', 'arrived_pickup'].includes(assignment.status);

    const showDestinationNavigation =
        assignment &&
        ['passenger_onboard', 'arrived_destination'].includes(
            assignment.status,
        );

    const showReturnNavigation =
        assignment &&
        isReturnTrip &&
        ['waiting', 'return_started', 'final_dropoff'].includes(
            assignment.status,
        );

    return (
        <>
            <Head title="T-Ride Driver Assignment" />

            <main className="min-h-screen bg-neutral-950 px-4 py-8 text-white">
                <div className="mx-auto max-w-lg">
                    <div className="mb-6 text-center">
                        <div className="text-3xl font-black tracking-tight">
                            <span className="text-yellow-400">T-</span>
                            Ride
                        </div>

                        <p className="mt-2 text-sm text-neutral-400">
                            Driver Assignment
                        </p>
                    </div>

                    <div className="overflow-hidden rounded-3xl border border-neutral-800 bg-neutral-900 shadow-2xl">
                        <div className="border-b border-neutral-800 bg-yellow-400 px-6 py-5 text-black">
                            <p className="text-xs font-bold tracking-widest uppercase">
                                Scheduled Transportation
                            </p>

                            <h1 className="mt-1 text-2xl font-black">
                                Driver Trip Console
                            </h1>
                        </div>

                        <div className="p-6">
                            {loading && (
                                <div className="py-12 text-center text-neutral-400">
                                    Loading assignment...
                                </div>
                            )}

                            {!loading && error && (
                                <div className="mb-5 rounded-2xl border border-red-900 bg-red-950/40 p-4 text-sm text-red-200">
                                    {error}
                                </div>
                            )}

                            {!loading && assignment && (
                                <>
                                    <div className="mb-6 flex items-start justify-between gap-4">
                                        <div>
                                            <p className="text-xs tracking-wider text-neutral-500 uppercase">
                                                Booking
                                            </p>

                                            <p className="font-bold">
                                                {assignment.booking_id}
                                            </p>
                                        </div>

                                        <div className="rounded-full bg-neutral-800 px-3 py-1 text-right text-xs font-bold uppercase">
                                            {statusLabels[assignment.status] ??
                                                assignment.status}
                                        </div>
                                    </div>

                                    <div className="space-y-5">
                                        <section className="rounded-2xl border border-neutral-800 bg-neutral-950 p-4">
                                            <p className="text-xs font-bold tracking-wider text-yellow-400 uppercase">
                                                Pickup
                                            </p>

                                            <p className="mt-2 text-lg font-semibold">
                                                {assignment.pickup_address}
                                            </p>

                                            <p className="mt-2 text-sm text-neutral-400">
                                                {formatScheduledDate(
                                                    assignment.scheduled_at,
                                                )}
                                            </p>
                                        </section>

                                        <section className="rounded-2xl border border-neutral-800 bg-neutral-950 p-4">
                                            <p className="text-xs font-bold tracking-wider text-yellow-400 uppercase">
                                                Destination
                                            </p>

                                            <p className="mt-2 text-lg font-semibold">
                                                {assignment.dropoff_address}
                                            </p>

                                            {assignment.appointment_at && (
                                                <p className="mt-2 text-sm text-neutral-400">
                                                    Appointment:{' '}
                                                    {formatScheduledDate(
                                                        assignment.appointment_at,
                                                    )}
                                                </p>
                                            )}
                                        </section>

                                        {assignment.scheduled_return_at && (
                                            <section className="rounded-2xl border border-neutral-800 bg-neutral-950 p-4">
                                                <p className="text-xs font-bold tracking-wider text-neutral-400 uppercase">
                                                    Scheduled Return
                                                </p>

                                                <p className="mt-2 font-semibold">
                                                    {formatScheduledDate(
                                                        assignment.scheduled_return_at,
                                                    )}
                                                </p>
                                            </section>
                                        )}

                                        {assignment.timezone && (
                                            <p className="text-xs text-neutral-500">
                                                Trip timezone:{' '}
                                                {assignment.timezone}
                                            </p>
                                        )}

                                        {money(assignment.driver_pay) && (
                                            <section className="rounded-2xl bg-neutral-800 p-4">
                                                <p className="text-xs font-bold tracking-wider text-neutral-400 uppercase">
                                                    Driver Pay
                                                </p>

                                                <p className="mt-1 text-2xl font-black text-yellow-400">
                                                    {money(
                                                        assignment.driver_pay,
                                                    )}
                                                </p>

                                                {money(
                                                    assignment.wait_rate,
                                                ) && (
                                                    <p className="mt-1 text-sm text-neutral-400">
                                                        Wait rate:{' '}
                                                        {money(
                                                            assignment.wait_rate,
                                                        )}
                                                        /hr
                                                    </p>
                                                )}
                                            </section>
                                        )}
                                    </div>

                                    <section className="mt-6 rounded-2xl border border-neutral-800 bg-neutral-950 p-5">
                                        <div className="flex items-start justify-between gap-4">
                                            <div>
                                                <p className="text-xs font-bold tracking-wider text-yellow-400 uppercase">
                                                    Payout Setup
                                                </p>

                                                <p className="mt-2 text-lg font-black">
                                                    {payoutLoading &&
                                                    !payoutStatus
                                                        ? 'Checking payout account...'
                                                        : payoutStatus?.ready
                                                          ? 'Payout account ready'
                                                          : payoutStatus?.connected
                                                            ? 'Finish payout setup'
                                                            : 'Set up payouts'}
                                                </p>
                                            </div>

                                            {payoutStatus?.ready && (
                                                <span className="rounded-full bg-green-950 px-3 py-1 text-xs font-bold text-green-300">
                                                    Ready
                                                </span>
                                            )}
                                        </div>

                                        <p className="mt-2 text-sm text-neutral-400">
                                            {payoutStatus?.ready
                                                ? 'Your payout account is ready to receive approved T-Ride payments.'
                                                : 'Complete payout setup so approved T-Ride payments can be sent to you.'}
                                        </p>

                                        {payoutError && (
                                            <div className="mt-4 rounded-xl border border-red-900 bg-red-950/40 p-3 text-sm text-red-200">
                                                {payoutError}
                                            </div>
                                        )}

                                        {!payoutStatus?.ready && (
                                            <button
                                                type="button"
                                                disabled={
                                                    payoutLoading ||
                                                    payoutWorking
                                                }
                                                onClick={() =>
                                                    void startPayoutSetup()
                                                }
                                                className="mt-4 w-full rounded-2xl bg-yellow-400 px-5 py-3 font-black text-black transition hover:bg-yellow-300 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                {payoutWorking
                                                    ? 'Opening payout setup...'
                                                    : payoutStatus?.connected
                                                      ? 'Finish payout setup'
                                                      : 'Set up payouts'}
                                            </button>
                                        )}

                                        {payoutStatus?.ready && (
                                            <p className="mt-4 text-xs text-neutral-500">
                                                Trip payments are released only
                                                after T-Ride approval.
                                            </p>
                                        )}
                                    </section>

                                    {message && (
                                        <div className="mt-6 rounded-2xl border border-green-800 bg-green-950/40 p-4 text-sm text-green-200">
                                            {message}
                                        </div>
                                    )}

                                    {canDecide && profileMustBeCompleted && (
                                        <section className="mt-7 rounded-2xl border border-yellow-500/40 bg-yellow-950/20 p-5">
                                            <div className="mb-5">
                                                <p className="text-xs font-bold tracking-wider text-yellow-400 uppercase">
                                                    Required Before Acceptance
                                                </p>

                                                <h2 className="mt-1 text-xl font-black">
                                                    Complete Your Driver Profile
                                                </h2>

                                                <p className="mt-2 text-sm text-neutral-400">
                                                    T-Ride needs your current
                                                    address, vehicle, driver
                                                    license, and insurance
                                                    information before you can
                                                    accept this assignment.
                                                </p>
                                            </div>

                                            {profileError && (
                                                <div className="mb-4 rounded-xl border border-red-900 bg-red-950/40 p-3 text-sm text-red-200">
                                                    {profileError}
                                                </div>
                                            )}

                                            <div className="space-y-5">
                                                <div>
                                                    <p className="mb-3 text-sm font-black text-yellow-400">
                                                        Address
                                                    </p>

                                                    <div className="grid gap-3">
                                                        <input
                                                            type="text"
                                                            placeholder="Street address"
                                                            value={
                                                                profileForm.address
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'address',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <input
                                                            type="text"
                                                            placeholder="Apartment / Suite (optional)"
                                                            value={
                                                                profileForm.address_line2
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'address_line2',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <div className="grid gap-3 sm:grid-cols-3">
                                                            <input
                                                                type="text"
                                                                placeholder="City"
                                                                value={
                                                                    profileForm.city
                                                                }
                                                                onChange={(e) =>
                                                                    updateProfileField(
                                                                        'city',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                            />

                                                            <input
                                                                type="text"
                                                                placeholder="State"
                                                                value={
                                                                    profileForm.state
                                                                }
                                                                onChange={(e) =>
                                                                    updateProfileField(
                                                                        'state',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                            />

                                                            <input
                                                                type="text"
                                                                placeholder="ZIP"
                                                                value={
                                                                    profileForm.postal_code
                                                                }
                                                                onChange={(e) =>
                                                                    updateProfileField(
                                                                        'postal_code',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>

                                                <div>
                                                    <p className="mb-3 text-sm font-black text-yellow-400">
                                                        Vehicle
                                                    </p>

                                                    <div className="grid gap-3 sm:grid-cols-2">
                                                        <input
                                                            type="text"
                                                            placeholder="Make"
                                                            value={
                                                                profileForm.vehicle_make
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'vehicle_make',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <input
                                                            type="text"
                                                            placeholder="Model"
                                                            value={
                                                                profileForm.vehicle_model
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'vehicle_model',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <input
                                                            type="number"
                                                            placeholder="Year"
                                                            min="1980"
                                                            max={
                                                                new Date().getFullYear() +
                                                                1
                                                            }
                                                            value={
                                                                profileForm.vehicle_year
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'vehicle_year',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <input
                                                            type="text"
                                                            placeholder="Color"
                                                            value={
                                                                profileForm.vehicle_color
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'vehicle_color',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <input
                                                            type="text"
                                                            placeholder="License plate"
                                                            value={
                                                                profileForm.license_plate
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'license_plate',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <input
                                                            type="text"
                                                            placeholder="Plate state"
                                                            value={
                                                                profileForm.plate_state
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'plate_state',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />
                                                    </div>
                                                </div>

                                                <div>
                                                    <p className="mb-3 text-sm font-black text-yellow-400">
                                                        Driver License
                                                    </p>

                                                    <div className="grid gap-3">
                                                        <input
                                                            type="text"
                                                            placeholder="Driver license number"
                                                            value={
                                                                profileForm.drivers_license_number
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'drivers_license_number',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <div className="grid gap-3 sm:grid-cols-2">
                                                            <input
                                                                type="text"
                                                                placeholder="License state"
                                                                value={
                                                                    profileForm.drivers_license_state
                                                                }
                                                                onChange={(e) =>
                                                                    updateProfileField(
                                                                        'drivers_license_state',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                            />

                                                            <input
                                                                type="date"
                                                                value={
                                                                    profileForm.drivers_license_expiration
                                                                }
                                                                onChange={(e) =>
                                                                    updateProfileField(
                                                                        'drivers_license_expiration',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>

                                                <div>
                                                    <p className="mb-3 text-sm font-black text-yellow-400">
                                                        Insurance
                                                    </p>

                                                    <div className="grid gap-3">
                                                        <input
                                                            type="text"
                                                            placeholder="Insurance company"
                                                            value={
                                                                profileForm.insurance_company
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'insurance_company',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <input
                                                            type="text"
                                                            placeholder="Policy number"
                                                            value={
                                                                profileForm.insurance_policy_number
                                                            }
                                                            onChange={(e) =>
                                                                updateProfileField(
                                                                    'insurance_policy_number',
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                        />

                                                        <div>
                                                            <label className="mb-2 block text-xs font-semibold text-neutral-400">
                                                                Insurance
                                                                expiration
                                                            </label>

                                                            <input
                                                                type="date"
                                                                value={
                                                                    profileForm.insurance_expiration
                                                                }
                                                                onChange={(e) =>
                                                                    updateProfileField(
                                                                        'insurance_expiration',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                className="w-full rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none focus:border-yellow-400"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>

                                                <button
                                                    type="button"
                                                    disabled={profileWorking}
                                                    onClick={() =>
                                                        void saveProfile()
                                                    }
                                                    className="w-full rounded-2xl bg-yellow-400 px-5 py-4 text-lg font-black text-black transition hover:bg-yellow-300 disabled:cursor-not-allowed disabled:opacity-50"
                                                >
                                                    {profileWorking
                                                        ? 'Saving Profile...'
                                                        : 'Save & Continue'}
                                                </button>

                                                <p className="text-center text-xs text-neutral-500">
                                                    Your license, insurance, and
                                                    home address are used by
                                                    T-Ride for driver
                                                    verification and are not
                                                    shown to passengers.
                                                </p>
                                            </div>
                                        </section>
                                    )}

                                    {canDecide && (
                                        <div className="mt-7 grid gap-3">
                                            <button
                                                type="button"
                                                disabled={working || !canAccept}
                                                onClick={() =>
                                                    void decide('accept')
                                                }
                                                className="w-full rounded-2xl bg-yellow-400 px-5 py-4 text-lg font-black text-black transition hover:bg-yellow-300 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                {working
                                                    ? 'Please wait...'
                                                    : profileMustBeCompleted
                                                      ? 'Complete Profile to Accept'
                                                      : 'Accept Assignment'}
                                            </button>

                                            <button
                                                type="button"
                                                disabled={working}
                                                onClick={() =>
                                                    void decide('decline')
                                                }
                                                className="w-full rounded-2xl border border-neutral-700 bg-neutral-950 px-5 py-4 font-bold text-neutral-300 transition hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                Decline
                                            </button>
                                        </div>
                                    )}

                                    {showPickupNavigation && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                openNavigation(
                                                    assignment.pickup_address,
                                                    assignment.pickup_lat,
                                                    assignment.pickup_lng,
                                                )
                                            }
                                            className="mt-7 w-full rounded-2xl border border-yellow-400 bg-neutral-950 px-5 py-4 text-lg font-black text-yellow-400"
                                        >
                                            Navigate to Pickup
                                        </button>
                                    )}

                                    {showDestinationNavigation && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                openNavigation(
                                                    assignment.dropoff_address,
                                                    assignment.dropoff_lat,
                                                    assignment.dropoff_lng,
                                                )
                                            }
                                            className="mt-7 w-full rounded-2xl border border-yellow-400 bg-neutral-950 px-5 py-4 text-lg font-black text-yellow-400"
                                        >
                                            Navigate to Destination
                                        </button>
                                    )}

                                    {showReturnNavigation && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                openNavigation(
                                                    assignment.pickup_address,
                                                    assignment.pickup_lat,
                                                    assignment.pickup_lng,
                                                )
                                            }
                                            className="mt-7 w-full rounded-2xl border border-yellow-400 bg-neutral-950 px-5 py-4 text-lg font-black text-yellow-400"
                                        >
                                            Navigate Back to Pickup
                                        </button>
                                    )}

                                    {currentAction && (
                                        <button
                                            type="button"
                                            disabled={working}
                                            onClick={() =>
                                                void progress(
                                                    currentAction.action,
                                                )
                                            }
                                            className="mt-3 w-full rounded-2xl bg-yellow-400 px-5 py-4 text-lg font-black text-black transition hover:bg-yellow-300 disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            {working
                                                ? 'Updating...'
                                                : currentAction.label}
                                        </button>
                                    )}

                                    {assignment.status === 'arrived_pickup' && (
                                        <button
                                            type="button"
                                            disabled={working}
                                            onClick={() => {
                                                const confirmed =
                                                    window.confirm(
                                                        'Confirm No Show? Use this only if the passenger did not appear at the pickup location.',
                                                    );

                                                if (confirmed) {
                                                    void progress('no_show');
                                                }
                                            }}
                                            className="mt-3 w-full rounded-2xl border border-red-700 bg-neutral-950 px-5 py-4 text-lg font-black text-red-400 transition hover:bg-red-950/40 disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            {working
                                                ? 'Updating...'
                                                : 'No Show'}
                                        </button>
                                    )}

                                    {assignment.status ===
                                        'pending_admin_approval' && (
                                        <div className="mt-7 rounded-2xl border border-blue-800 bg-blue-950/40 p-5 text-center">
                                            <p className="text-lg font-black text-blue-200">
                                                Trip Completed
                                            </p>

                                            <p className="mt-2 text-sm text-blue-200/70">
                                                This trip is awaiting T-Ride
                                                administrative approval.
                                            </p>
                                        </div>
                                    )}

                                    {assignment.status === 'approved' && (
                                        <div className="mt-7 rounded-2xl border border-green-800 bg-green-950/40 p-5 text-center">
                                            <p className="text-lg font-black text-green-300">
                                                Trip Approved
                                            </p>
                                        </div>
                                    )}

                                    {assignment.status === 'declined' && (
                                        <div className="mt-7 rounded-2xl border border-neutral-700 bg-neutral-800 p-5 text-center">
                                            <p className="text-lg font-black">
                                                Assignment Declined
                                            </p>
                                        </div>
                                    )}

                                    {![
                                        'assigned',
                                        'declined',
                                        'cancelled',
                                    ].includes(assignment.status) && (
                                        <section className="mt-8 border-t border-neutral-800 pt-6">
                                            <h2 className="text-lg font-black">
                                                Trip Timeline
                                            </h2>

                                            <div className="mt-4 space-y-3">
                                                {timeline.map((item) => {
                                                    const formatted =
                                                        formatOperationalDate(
                                                            item.value,
                                                        );

                                                    return (
                                                        <div
                                                            key={item.label}
                                                            className="flex items-center justify-between gap-4 rounded-xl bg-neutral-950 px-4 py-3"
                                                        >
                                                            <span className="text-sm text-neutral-300">
                                                                {item.label}
                                                            </span>

                                                            <span
                                                                className={
                                                                    formatted
                                                                        ? 'text-right text-xs font-semibold text-green-300'
                                                                        : 'text-xs text-neutral-600'
                                                                }
                                                            >
                                                                {formatted ??
                                                                    'Pending'}
                                                            </span>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        </section>
                                    )}
                                </>
                            )}
                        </div>
                    </div>

                    <p className="mt-6 text-center text-xs text-neutral-600">
                        T-Ride LLC · Secure Driver Assignment
                    </p>
                </div>
            </main>
        </>
    );
}
