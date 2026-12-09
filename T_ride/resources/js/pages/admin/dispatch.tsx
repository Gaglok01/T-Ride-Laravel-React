import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Modal,
    ModalButton,
    ModalError,
    ModalInput,
    ModalSelect,
} from '@/components/ui/modal';
import { AdminLayout } from '@/layouts/admin-layout';
import axios from '@/lib/axios';
import { useGoogleMaps } from '@/providers/GoogleMapsProvider';
import {
    Autocomplete,
    Circle,
    DirectionsRenderer,
    GoogleMap,
    Marker,
} from '@react-google-maps/api';
import {
    AlertTriangle,
    Car,
    CheckCircle2,
    ChevronRight,
    Clock,
    Eye,
    FileText,
    Gauge,
    MapPin,
    Package,
    Phone,
    Plus,
    RefreshCw,
    Router,
    Search,
    Shield,
    Star,
    Target,
    Timer,
    TrendingUp,
    Truck,
    Upload,
    User,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

// ==================== INTERFACES ====================

interface DispatchStats {
    active_rides: number;
    active_deliveries: number;
    active_couriers: number;
    online_drivers: number;
    pending_assignment: number;
    trends: {
        rides_trend: string;
        deliveries_trend: string;
        couriers_trend: string;
        drivers_trend: string;
        pending_trend: string;
    };
    zone_stats?: Record<string, number>;
}

interface PendingOrder {
    id: number;
    order_id: string;
    type: string;
    status: string;
    time_ago: string;
    pickup: string;
    dropoff: string;
    source_type: string;
    source_id: number;
    fare: string;
}

interface ActiveOrder {
    id: number;
    order_id: string;
    type: string;
    driver: string;
    status: string;
    eta: string;
    dist: string;
    dur: string;
    fare: string;
}

interface DispatchMonitorDriver {
    driver_id: number;
    name: string | null;
    email: string | null;
    is_online: boolean;
    status: string;
    last_attempt_status: string | null;
    last_order_type: string | null;
    last_order_id: number | null;
    last_attempt_at: string | null;
    cooldown_until: string | null;
    cooldown_seconds_remaining: number;
    city: string | null;
    vehicle: string | null;
    rating: string | number | null;
}

interface AvailableDriver {
    id: number;
    name: string;
    phone: string;
    vehicle_type: string;
    service_type: string;
    rating: number;
    photo: string | null;
    location: string;
    trips_count: number;
}


interface ManualBroadcastRecipient {
    key: string;
    source: 'registered' | 'external';
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    city: string | null;
    state: string | null;
    sms_available: boolean;
    email_available: boolean;
    contactable: boolean;
    locality_match: boolean;
    city_match?: boolean;
    state_match?: boolean;
    location_reliable?: boolean;
    profile_complete?: boolean | null;
}

function DetailItem({
    label,
    value,
}: {
    label: string;
    value: React.ReactNode;
}) {
    return (
        <div className="min-w-0">
            <p className="mb-1 text-[10px] tracking-wide text-tride-text-muted uppercase">
                {label}
            </p>
            <p className="text-sm font-medium break-words text-tride-text capitalize">
                {value || '—'}
            </p>
        </div>
    );
}

// ==================== MAIN COMPONENT ====================

export default function DispatchPage() {
    const [stats, setStats] = useState<DispatchStats | null>(null);
    const [pendingOrders, setPendingOrders] = useState<PendingOrder[]>([]);
    const [activeOrders, setActiveOrders] = useState<ActiveOrder[]>([]);
    const [manualBookings, setManualBookings] = useState<any[]>([]);

    // Compact Manual Booking browser
    const [manualBookingSearch, setManualBookingSearch] = useState('');
    const [manualBookingStatusFilter, setManualBookingStatusFilter] =
        useState('all');
    const [selectedManualBooking, setSelectedManualBooking] = useState<
        any | null
    >(null);

    // Manual Booking edit
    const [editManualBooking, setEditManualBooking] = useState<any | null>(
        null,
    );
    const [editManualBookingSaving, setEditManualBookingSaving] =
        useState(false);
    const [editManualBookingError, setEditManualBookingError] = useState('');
    const [deletingManualBookingId, setDeletingManualBookingId] =
        useState<number | null>(null);

    const [payingExternalBookingId, setPayingExternalBookingId] = useState<
        number | null
    >(null);
    const [availableDrivers, setAvailableDrivers] = useState<AvailableDriver[]>(
        [],
    );
    const [dispatchMonitorDrivers, setDispatchMonitorDrivers] = useState<
        DispatchMonitorDriver[]
    >([]);
    const [heatZones, setHeatZones] = useState<any[]>([]);
    const [dispatchZones, setDispatchZones] = useState<any[]>([]);
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const dispatchMapRef = useRef<google.maps.Map | null>(null);
    const [center, setCenter] = useState({
        lat: 41.2565,
        lng: -95.9345,
    });

    // Modal states
    const [isBookingModalOpen, setIsBookingModalOpen] = useState(false);
    const [isApprovalModalOpen, setIsApprovalModalOpen] = useState(false);
    const [approvalBooking, setApprovalBooking] = useState<any | null>(null);
    const [approvalDriverPay, setApprovalDriverPay] = useState('');
    const [approvalNotes, setApprovalNotes] = useState('');
    const [isApprovingBooking, setIsApprovingBooking] = useState(false);
    const [approvalError, setApprovalError] = useState('');

    // Manual Booking driver assignment
    const [isManualDriverModalOpen, setIsManualDriverModalOpen] =
        useState(false);
    const [manualDriverBooking, setManualDriverBooking] = useState<any | null>(
        null,
    );
    const [manualDriverMode, setManualDriverMode] = useState<
        'registered' | 'external'
    >('registered');
    const [manualDriverId, setManualDriverId] = useState('');
    const [externalDriverName, setExternalDriverName] = useState('');
    const [externalDriverPhone, setExternalDriverPhone] = useState('');
    const [externalDriverEmail, setExternalDriverEmail] = useState('');

    // Existing reusable ExternalDriver registry.
    // We reuse the Broadcast preview endpoint because it already returns
    // active ExternalDriver profiles safely and performs no writes.
    const [selectedExternalDriverId, setSelectedExternalDriverId] =
        useState<number | null>(null);
    const [externalDriverRegistry, setExternalDriverRegistry] = useState<
        ManualBroadcastRecipient[]
    >([]);
    const [externalDriverRegistryLoading, setExternalDriverRegistryLoading] =
        useState(false);
    const [externalDriverRegistryLoaded, setExternalDriverRegistryLoaded] =
        useState(false);
    const [externalDriverSearch, setExternalDriverSearch] = useState('');
    const [showOneOffExternalDriver, setShowOneOffExternalDriver] =
        useState(false);
    const [isAssigningManualDriver, setIsAssigningManualDriver] =
        useState(false);
    const [manualDriverError, setManualDriverError] = useState('');

    // Manual Booking Broadcast preview.
    // This is intentionally separate from availableDrivers because scheduled
    // broadcasts must not depend on the driver's current online status.
    const [manualAssignmentTab, setManualAssignmentTab] = useState<
        'direct' | 'broadcast'
    >('direct');
    const [broadcastIncludeRegistered, setBroadcastIncludeRegistered] =
        useState(true);
    const [broadcastIncludeExternal, setBroadcastIncludeExternal] =
        useState(true);
    const [broadcastCity, setBroadcastCity] = useState('');
    const [broadcastState, setBroadcastState] = useState('');
    const [broadcastSearch, setBroadcastSearch] = useState('');
    const [broadcastRecipients, setBroadcastRecipients] = useState<
        ManualBroadcastRecipient[]
    >([]);
    const [selectedBroadcastRecipients, setSelectedBroadcastRecipients] =
        useState<string[]>([]);
    const [broadcastPreviewLoading, setBroadcastPreviewLoading] =
        useState(false);
    const [broadcastPreviewLoaded, setBroadcastPreviewLoaded] =
        useState(false);
    const [broadcastPreviewSummary, setBroadcastPreviewSummary] =
        useState<any | null>(null);

    const [isAssignModalOpen, setIsAssignModalOpen] = useState(false);
    const [selectedOrder, setSelectedOrder] = useState<PendingOrder | null>(
        null,
    );
    const [routeDirections, setRouteDirections] =
        useState<google.maps.DirectionsResult | null>(null);
    const [routeInfo, setRouteInfo] = useState<any | null>(null);
    const [isAssigning, setIsAssigning] = useState(false);

    const [activeTab, setActiveTab] = useState('Pending Assignment');
    const [driverSearch, setDriverSearch] = useState('');
    const [dispatchSettings, setDispatchSettings] = useState<any | null>(null);
    const [savingSettings, setSavingSettings] = useState(false);
    const [commissionSettings, setCommissionSettings] = useState<any[]>([]);
    const [savingCommissions, setSavingCommissions] = useState(false);

    const { isLoaded } = useGoogleMaps();

    const mapContainerStyle = {
        width: '100%',
        height: '100%',
        borderRadius: '1.5rem',
    };

    useEffect(() => {
        fetchAllData();
    }, []);

    const fetchAllData = async () => {
        if (!stats) setLoading(true);
        try {
            const heatmapResponse = await axios.get('/public/driver/heat-map');
            if (heatmapResponse.data?.status) {
                const zones = heatmapResponse.data.data || [];
                setHeatZones(zones);

                if (zones.length > 0) {
                    const bounds = new google.maps.LatLngBounds();
                    zones.forEach((zone: any) => {
                        bounds.extend({
                            lat: Number(zone.lat),
                            lng: Number(zone.lng),
                        });
                    });

                    if (dispatchMapRef.current) {
                        // // dispatchMapRef.current.fitBounds(bounds)
                    } else {
                        setCenter({
                            lat: Number(zones[0].lat),
                            lng: Number(zones[0].lng),
                        });
                    }
                }
            }

            const results = await Promise.allSettled([
                axios.get('/admin/dispatch/stats'),
                axios.get('/admin/dispatch/pending-orders'),
                axios.get('/admin/dispatch/active-orders'),
                axios.get('/admin/dispatch/manual-bookings'),
                axios.get('/admin/dispatch/available-drivers'),
                axios.get('/admin/dispatch/settings'),
                axios.get('/admin/dispatch/zones'),
                axios.get('/admin/dispatch/commission-settings'),
                axios.get('/admin/dispatch-monitor'),
            ]);

            const [
                statsRes,
                ordersRes,
                activeRes,
                manualBookingsRes,
                driversRes,
                settingsRes,
                zonesRes,
                commissionRes,
            ] = results;

            if (statsRes.status === 'fulfilled' && statsRes.value.data.status) {
                setStats(statsRes.value.data.data);
            }

            if (
                ordersRes.status === 'fulfilled' &&
                ordersRes.value.data.status
            ) {
                setPendingOrders(ordersRes.value.data.data);
            }

            if (
                activeRes.status === 'fulfilled' &&
                activeRes.value.data.status
            ) {
                setActiveOrders(activeRes.value.data.data);
            } else {
                console.warn('Active orders endpoint failed', activeRes);
                setActiveOrders([]);
            }

            if (
                manualBookingsRes.status === 'fulfilled' &&
                manualBookingsRes.value.data?.status
            ) {
                const payload = manualBookingsRes.value.data.data;
                setManualBookings(
                    Array.isArray(payload)
                        ? payload
                        : Array.isArray(payload?.data)
                          ? payload.data
                          : [],
                );
            } else {
                console.warn(
                    'Manual bookings endpoint failed',
                    manualBookingsRes,
                );
                setManualBookings([]);
            }

            if (
                driversRes.status === 'fulfilled' &&
                driversRes.value.data.status
            ) {
                setAvailableDrivers(driversRes.value.data.data);
            }

            if (
                settingsRes?.status === 'fulfilled' &&
                settingsRes.value.data.status
            ) {
                setDispatchSettings(settingsRes.value.data.data);
            }

            if (
                zonesRes?.status === 'fulfilled' &&
                zonesRes.value.data.status
            ) {
                setDispatchZones(zonesRes.value.data.data);
            }

            if (
                commissionRes?.status === 'fulfilled' &&
                commissionRes.value.data.status
            ) {
                setCommissionSettings(commissionRes.value.data.data);
            }
        } catch (error) {
            console.error('Failed to fetch dispatch data:', error);
        } finally {
            setLoading(false);
        }
    };

    const handleRefresh = async () => {
        setRefreshing(true);
        await fetchAllData();
        setRefreshing(false);
    };

    const openAssignModal = (order: PendingOrder) => {
        setSelectedOrder(order);
        setIsAssignModalOpen(true);
    };

    const showOrderRoute = (order: any) => {
        if (!window.google || !availableDrivers.length) return;

        const pickupLat = Number(
            order.pickup_lat ?? order.pickup_latitude ?? order.lat,
        );
        const pickupLng = Number(
            order.pickup_lng ?? order.pickup_longitude ?? order.lng,
        );
        const dropoffLat = Number(order.dropoff_lat ?? order.dropoff_latitude);
        const dropoffLng = Number(order.dropoff_lng ?? order.dropoff_longitude);

        if (
            !Number.isFinite(pickupLat) ||
            !Number.isFinite(pickupLng) ||
            !Number.isFinite(dropoffLat) ||
            !Number.isFinite(dropoffLng)
        )
            return;

        const nearestDriver = availableDrivers
            .map((driver: any) => {
                const lat = Number(
                    driver.current_lat ?? driver.lat ?? driver.latitude,
                );
                const lng = Number(
                    driver.current_lng ?? driver.lng ?? driver.longitude,
                );
                const score =
                    Math.abs(lat - pickupLat) + Math.abs(lng - pickupLng);
                return { ...driver, lat, lng, score };
            })
            .filter(
                (driver: any) =>
                    Number.isFinite(driver.lat) && Number.isFinite(driver.lng),
            )
            .sort((a: any, b: any) => a.score - b.score)[0];

        if (!nearestDriver) return;

        new google.maps.DirectionsService().route(
            {
                origin: { lat: nearestDriver.lat, lng: nearestDriver.lng },
                destination: { lat: dropoffLat, lng: dropoffLng },
                waypoints: [
                    {
                        location: { lat: pickupLat, lng: pickupLng },
                        stopover: true,
                    },
                ],
                travelMode: google.maps.TravelMode.DRIVING,
            },
            (result, status) => {
                if (status === google.maps.DirectionsStatus.OK && result) {
                    const legs = result.routes?.[0]?.legs || [];

                    setSelectedOrder(order);
                    setRouteDirections(result);
                    setRouteInfo({
                        orderId: order.order_id,
                        driverName: nearestDriver.name,
                        toPickupEta: legs[0]?.duration?.text || 'N/A',
                        toPickupDistance: legs[0]?.distance?.text || 'N/A',
                        tripEta: legs[1]?.duration?.text || 'N/A',
                        tripDistance: legs[1]?.distance?.text || 'N/A',
                    });
                }
            },
        );
    };

    const updateDispatchSetting = (key: string, value: any) => {
        setDispatchSettings((prev: any) => ({ ...(prev || {}), [key]: value }));
    };

    const saveDispatchSettings = async () => {
        if (!dispatchSettings) return;
        setSavingSettings(true);
        try {
            const res = await axios.post(
                '/admin/dispatch/settings',
                dispatchSettings,
            );
            if (res.data?.status) {
                setDispatchSettings(res.data.data);
            }
        } catch (error) {
            console.error('Failed to save dispatch settings:', error);
            window.alert('Failed to save dispatch settings.');
        } finally {
            setSavingSettings(false);
        }
    };

    const updateCommissionSetting = (serviceType: string, value: number) => {
        setCommissionSettings((prev: any[]) =>
            prev.map((item: any) =>
                item.service_type === serviceType
                    ? { ...item, commission_percent: value }
                    : item,
            ),
        );
    };

    const saveCommissionSettings = async () => {
        setSavingCommissions(true);
        try {
            const res = await axios.post(
                '/admin/dispatch/commission-settings',
                {
                    commissions: commissionSettings,
                },
            );
            if (res.data?.status) setCommissionSettings(res.data.data);
        } catch (error) {
            console.error('Failed to save commission settings:', error);
            window.alert('Failed to save commission settings.');
        } finally {
            setSavingCommissions(false);
        }
    };

    const handleAssignDriver = async (driverId: number) => {
        if (!selectedOrder) return;

        setIsAssigning(true);
        try {
            await axios.post('/admin/dispatch/assign-driver', {
                order_type: selectedOrder.source_type,
                order_id: selectedOrder.source_id,
                driver_id: driverId,
            });
            setIsAssignModalOpen(false);
            setSelectedOrder(null);
            fetchAllData();
        } catch (error) {
            console.error('Failed to assign driver:', error);
        } finally {
            setIsAssigning(false);
        }
    };

    /*
     * Manual Booking date display contract
     *
     * Scheduled/appointment/return values from the current legacy
     * booking flow represent the local wall-clock time entered by
     * dispatch. Do NOT run those values through new Date(), because
     * the API may serialize them with a trailing Z even though the
     * stored DB value is intended as local booking time.
     *
     * Operational timestamps (completed_at, admin_approved_at, etc.)
     * are real server timestamps and are formatted in the booking's
     * explicit IANA timezone.
     */
    const formatManualBookingWallClock = (
        value?: string | null,
        timezone?: string | null,
    ) => {
        if (!value) return '—';

        const match = String(value).match(
            /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/,
        );

        if (!match) return String(value);

        const [, year, month, day, hour, minute] = match;

        const wallClock = new Date(
            Number(year),
            Number(month) - 1,
            Number(day),
            Number(hour),
            Number(minute),
        );

        const formatted = new Intl.DateTimeFormat('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
        }).format(wallClock);

        return timezone ? `${formatted} · ${timezone}` : formatted;
    };

    const formatManualBookingInstant = (
        value?: string | null,
        timezone?: string | null,
    ) => {
        if (!value) return '—';

        const raw = String(value);

        /*
         * Laravel API timestamps normally arrive with Z/offset.
         * If an operational timestamp arrives without one, interpret
         * it as UTC because Laravel/server timestamps are authoritative.
         */
        const normalized = /(?:Z|[+-]\d{2}:\d{2})$/i.test(raw)
            ? raw
            : `${raw.replace(' ', 'T')}Z`;

        const date = new Date(normalized);

        if (Number.isNaN(date.getTime())) {
            return raw;
        }

        try {
            return new Intl.DateTimeFormat('en-US', {
                timeZone: timezone || 'UTC',
                month: 'short',
                day: 'numeric',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
                hour12: true,
                timeZoneName: 'short',
            }).format(date);
        } catch {
            return new Intl.DateTimeFormat('en-US', {
                timeZone: 'UTC',
                month: 'short',
                day: 'numeric',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
                hour12: true,
                timeZoneName: 'short',
            }).format(date);
        }
    };

    const openManualBookingApproval = (booking: any) => {
        setApprovalBooking(booking);
        setApprovalDriverPay(
            booking.driver_pay != null
                ? Number(booking.driver_pay).toFixed(2)
                : '',
        );
        setApprovalNotes(booking.admin_review_notes || '');
        setApprovalError('');
        setIsApprovalModalOpen(true);
    };

    const closeManualBookingApproval = () => {
        if (isApprovingBooking) return;

        setIsApprovalModalOpen(false);
        setApprovalBooking(null);
        setApprovalDriverPay('');
        setApprovalNotes('');
        setApprovalError('');
    };

    const openManualDriverAssignment = (booking: any) => {
        setManualDriverBooking(booking);
        setManualAssignmentTab('direct');
        setManualDriverMode(
            booking.assigned_driver_id ? 'registered' : 'external',
        );
        setManualDriverId(
            booking.assigned_driver_id
                ? String(booking.assigned_driver_id)
                : '',
        );
        setExternalDriverName(booking.external_driver_name || '');
        setExternalDriverPhone(booking.external_driver_phone || '');
        setExternalDriverEmail(booking.external_driver_email || '');

        setSelectedExternalDriverId(
            booking.external_driver_id
                ? Number(booking.external_driver_id)
                : null,
        );
        setExternalDriverRegistry([]);
        setExternalDriverRegistryLoaded(false);
        setExternalDriverSearch('');
        setShowOneOffExternalDriver(false);

        setBroadcastIncludeRegistered(true);
        setBroadcastIncludeExternal(true);
        setBroadcastCity('');
        setBroadcastState('');
        setBroadcastSearch('');
        setBroadcastRecipients([]);
        setSelectedBroadcastRecipients([]);
        setBroadcastPreviewSummary(null);
        setBroadcastPreviewLoaded(false);

        setManualDriverError('');
        setIsManualDriverModalOpen(true);
    };

    const closeManualDriverAssignment = () => {
        if (isAssigningManualDriver || broadcastPreviewLoading) return;

        setIsManualDriverModalOpen(false);
        setManualDriverBooking(null);
        setManualDriverId('');
        setExternalDriverName('');
        setExternalDriverPhone('');
        setExternalDriverEmail('');
        setSelectedExternalDriverId(null);
        setExternalDriverRegistry([]);
        setExternalDriverRegistryLoaded(false);
        setExternalDriverSearch('');
        setShowOneOffExternalDriver(false);

        setManualAssignmentTab('direct');
        setBroadcastRecipients([]);
        setSelectedBroadcastRecipients([]);
        setBroadcastPreviewSummary(null);
        setBroadcastPreviewLoaded(false);
        setBroadcastSearch('');

        setManualDriverError('');
    };

    const loadExternalDriverRegistry = async () => {
        if (!manualDriverBooking) return;

        setManualDriverError('');
        setExternalDriverRegistryLoading(true);

        try {
            const response = await axios.get(
                '/admin/dispatch/external-drivers',
            );

            const payload = response.data?.data || response.data || {};
            const drivers = Array.isArray(payload.drivers)
                ? payload.drivers
                : [];

            setExternalDriverRegistry(
                drivers.map((driver: any) => ({
                    key: `external:${driver.id}`,
                    source: 'external' as const,
                    id: driver.id,
                    driver_id: null,
                    external_driver_id: driver.id,
                    name: driver.name,
                    phone: driver.phone,
                    email: driver.email,
                    city: driver.city,
                    state: driver.state,
                    sms_available: driver.sms_available,
                    email_available: driver.email_available,
                    contactable:
                        driver.sms_available ||
                        driver.email_available,
                    locality_match: false,
                    location_reliable:
                        Boolean(driver.city) &&
                        Boolean(driver.state),
                    profile_complete:
                        driver.profile_complete,
                })),
            );
            setExternalDriverRegistryLoaded(true);
        } catch (error: any) {
            setExternalDriverRegistry([]);
            setExternalDriverRegistryLoaded(false);

            const status = error?.response?.status;
            const serverMessage =
                error?.response?.data?.message ||
                error?.response?.data?.error;

            setManualDriverError(
                [
                    'Unable to load registered external drivers.',
                    status ? `HTTP ${status}.` : null,
                    serverMessage || error?.message || null,
                ]
                    .filter(Boolean)
                    .join(' '),
            );

            console.error(
                'External Driver registry failed',
                {
                    status,
                    url: error?.config?.url,
                    baseURL: error?.config?.baseURL,
                    response: error?.response?.data,
                },
            );
        } finally {
            setExternalDriverRegistryLoading(false);
        }
    };

    const previewManualBookingBroadcast = async () => {
        if (!manualDriverBooking) return;

        if (!broadcastIncludeRegistered && !broadcastIncludeExternal) {
            setManualDriverError(
                'Select at least one driver source for the broadcast.',
            );
            return;
        }

        setManualDriverError('');
        setBroadcastPreviewLoading(true);

        try {
            const response = await axios.get(
                '/admin/dispatch/broadcast-drivers',
            )

            const body = response.data || {};
            const payload = body.data || body;

            let recipients: ManualBroadcastRecipient[] =
                Array.isArray(payload.drivers)
                    ? payload.drivers
                    : [];

            // Respect source toggles locally.
            recipients = recipients.filter((recipient) => {
                if (
                    recipient.source === 'registered' &&
                    !broadcastIncludeRegistered
                ) {
                    return false;
                }

                if (
                    recipient.source === 'external' &&
                    !broadcastIncludeExternal
                ) {
                    return false;
                }

                return true;
            });

            const cityNeedle =
                broadcastCity.trim().toLowerCase();

            const normalizeState = (value: string) => {
                const raw = value.trim().toLowerCase();

                const states: Record<string, string> = {
                    tx: 'texas',
                    ne: 'nebraska',
                    va: 'virginia',
                    md: 'maryland',
                    ga: 'georgia',
                    ia: 'iowa',
                    ny: 'new york',
                    fl: 'florida',
                    mo: 'missouri',
                };

                return states[raw] || raw;
            };

            const stateNeedle =
                normalizeState(broadcastState);

            recipients = recipients.map((recipient) => {
                const cityMatch =
                    !cityNeedle ||
                    String(recipient.city || '')
                        .trim()
                        .toLowerCase() === cityNeedle;

                const stateMatch =
                    !stateNeedle ||
                    normalizeState(
                        String(recipient.state || ''),
                    ) === stateNeedle;

                // Registered historical state is not reliable.
                // Exact city match is enough to recommend it.
                const localityMatch =
                    recipient.source === 'registered'
                        ? Boolean(cityNeedle && cityMatch) ||
                          Boolean(
                              !cityNeedle &&
                                  stateNeedle &&
                                  stateMatch,
                          )
                        : Boolean(
                              (cityNeedle || stateNeedle) &&
                                  cityMatch &&
                                  stateMatch,
                          );

                return {
                    ...recipient,
                    city_match: cityMatch,
                    state_match: stateMatch,
                    locality_match: localityMatch,
                };
            });

            recipients.sort((a, b) => {
                if (
                    a.locality_match !== b.locality_match
                ) {
                    return a.locality_match ? -1 : 1;
                }

                return a.name.localeCompare(b.name);
            });

            setBroadcastRecipients(recipients);

            setBroadcastPreviewSummary({
                registered: recipients.filter(
                    (r) => r.source === 'registered',
                ).length,
                external: recipients.filter(
                    (r) => r.source === 'external',
                ).length,
                total: recipients.length,
                contactable: recipients.filter(
                    (r) => r.contactable,
                ).length,
                locality_matches: recipients.filter(
                    (r) => r.locality_match,
                ).length,
            });

            setSelectedBroadcastRecipients(
                recipients
                    .filter(
                        (r) =>
                            r.contactable &&
                            r.locality_match,
                    )
                    .map((r) => r.key),
            );

            setBroadcastPreviewLoaded(true);

            // Safe default: recommend locality matches only.
            // Admin can explicitly add/remove recipients before the future send step.
            setSelectedBroadcastRecipients(
                recipients
                    .filter(
                        (recipient: ManualBroadcastRecipient) =>
                            recipient.contactable &&
                            recipient.locality_match,
                    )
                    .map(
                        (recipient: ManualBroadcastRecipient) =>
                            recipient.key,
                    ),
            );
        } catch (error: any) {
            setBroadcastRecipients([]);
            setSelectedBroadcastRecipients([]);
            setBroadcastPreviewSummary(null);
            setBroadcastPreviewLoaded(false);

            const status = error?.response?.status;
            const serverMessage =
                error?.response?.data?.message ||
                error?.response?.data?.error;

            setManualDriverError(
                [
                    'Unable to preview broadcast recipients.',
                    status ? `HTTP ${status}.` : null,
                    serverMessage || error?.message || null,
                ]
                    .filter(Boolean)
                    .join(' '),
            );

            console.error(
                'Manual Booking Broadcast preview failed',
                {
                    status,
                    url: error?.config?.url,
                    baseURL: error?.config?.baseURL,
                    response: error?.response?.data,
                },
            );
        } finally {
            setBroadcastPreviewLoading(false);
        }
    };

    const assignManualBookingDriver = async () => {
        if (!manualDriverBooking) return;

        setManualDriverError('');
        setIsAssigningManualDriver(true);

        try {
            let response;

            if (manualDriverMode === 'registered') {
                if (!manualDriverId) {
                    setManualDriverError('Select an active T-Ride driver.');
                    return;
                }

                response = await axios.post('/admin/dispatch/assign-driver', {
                    order_type: 'manual_booking',
                    order_id: manualDriverBooking.id,
                    driver_id: Number(manualDriverId),
                });
            } else {
                if (selectedExternalDriverId) {
                    response = await axios.post(
                        `/admin/dispatch/manual-bookings/${manualDriverBooking.id}/assign-external`,
                        {
                            external_driver_id:
                                selectedExternalDriverId,
                        },
                    );
                } else {
                    if (
                        !showOneOffExternalDriver ||
                        !externalDriverName.trim() ||
                        !externalDriverPhone.trim()
                    ) {
                        setManualDriverError(
                            'Select a registered external driver or use Add / Become a Driver.',
                        );
                        return;
                    }

                    response = await axios.post(
                        `/admin/dispatch/manual-bookings/${manualDriverBooking.id}/assign-external`,
                        {
                            name: externalDriverName.trim(),
                            phone: externalDriverPhone.trim(),
                            email:
                                externalDriverEmail.trim() || null,
                        },
                    );
                }
            }

            if (response.data?.status === false) {
                throw new Error(
                    response.data?.message || 'Driver assignment failed.',
                );
            }

            await fetchAllData();
            closeManualDriverAssignment();
        } catch (error: any) {
            const validationErrors = error?.response?.data?.errors;

            const firstValidationError = validationErrors
                ? Object.values(validationErrors).flat().find(Boolean)
                : null;

            setManualDriverError(
                String(
                    firstValidationError ||
                        error?.response?.data?.message ||
                        error?.message ||
                        'Unable to assign driver.',
                ),
            );
        } finally {
            setIsAssigningManualDriver(false);
        }
    };

    const payExternalManualBooking = async (booking: any) => {
        if (!booking || payingExternalBookingId !== null) {
            return;
        }

        if (
            booking.status !== 'approved' ||
            booking.payout_status !== 'payable' ||
            booking.assigned_driver_id != null ||
            !booking.external_driver_id
        ) {
            return;
        }

        const amount = Number(
            booking.driver_total_pay ?? booking.driver_pay ?? 0,
        );

        if (!Number.isFinite(amount) || amount <= 0) {
            window.alert('This booking does not have a valid payable amount.');
            return;
        }

        const driverName =
            booking.external_driver_name || 'this external driver';

        const confirmed = window.confirm(
            `Pay ${driverName} $${amount.toFixed(2)} now?\n\n` +
                `This will initiate the external driver payout through the configured payout provider.`,
        );

        if (!confirmed) {
            return;
        }

        setPayingExternalBookingId(booking.id);

        try {
            const response = await axios.post(
                `/admin/dispatch/manual-bookings/${booking.id}/pay-external`,
                {
                    method: 'standard',
                },
            );

            if (!response.data?.status) {
                throw new Error(
                    response.data?.message || 'External driver payment failed.',
                );
            }

            await fetchAllData();

            window.alert(
                response.data?.message ||
                    'External driver payment posted successfully.',
            );
        } catch (error: any) {
            console.error('External driver payment failed:', error);

            window.alert(
                error?.response?.data?.message ||
                    error?.message ||
                    'Unable to process external driver payment.',
            );

            /*
             * Refresh even after an uncertain network failure.
             * The backend settlement ledger remains authoritative.
             */
            await fetchAllData();
        } finally {
            setPayingExternalBookingId(null);
        }
    };

    const approveManualBooking = async () => {
        if (!approvalBooking || isApprovingBooking) return;

        const amount = Number(approvalDriverPay);

        if (!Number.isFinite(amount) || amount <= 0) {
            setApprovalError('Driver pay must be greater than $0.00.');
            return;
        }

        setIsApprovingBooking(true);
        setApprovalError('');

        try {
            const res = await axios.post(
                `/admin/dispatch/manual-bookings/${approvalBooking.id}/approve`,
                {
                    driver_pay: amount.toFixed(2),
                    admin_review_notes: approvalNotes.trim() || null,
                },
            );

            if (!res.data?.status) {
                throw new Error(res.data?.message || 'Approval failed.');
            }

            setIsApprovalModalOpen(false);
            setApprovalBooking(null);
            setApprovalDriverPay('');
            setApprovalNotes('');

            await fetchAllData();
        } catch (error: any) {
            console.error('Manual booking approval failed:', error);

            setApprovalError(
                error?.response?.data?.message ||
                    error?.message ||
                    'Unable to approve this booking.',
            );
        } finally {
            setIsApprovingBooking(false);
        }
    };

    return (
        <AdminLayout
            title="Dispatch Command Center"
            description="AI-powered dispatch, geo-fencing, and real-time fleet management"
            actions={
                <div className="flex items-center gap-3">
                    <Button
                        variant="secondary"
                        onClick={handleRefresh}
                        disabled={refreshing}
                    >
                        <RefreshCw
                            size={18}
                            className={refreshing ? 'animate-spin' : ''}
                        />
                        Refresh
                    </Button>
                    <Button onClick={() => setIsBookingModalOpen(true)}>
                        <Plus size={18} />
                        Manual Booking
                    </Button>
                </div>
            }
        >
            {/* Stats Overview - Referral Program Style */}
            <div className="mb-8 grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                <StatsCard
                    label="Pending"
                    value={String(stats?.pending_assignment || 0)}
                    trend={stats?.trends?.pending_trend || '+0'}
                    trendUp={!stats?.trends?.pending_trend?.startsWith('-')}
                    icon={<Clock size={20} className="text-blue-500" />}
                    iconBg="bg-blue-500/10"
                />
                <StatsCard
                    label="Active Drivers"
                    value={String(stats?.online_drivers || 0)}
                    trend={stats?.trends?.drivers_trend || '+0'}
                    trendUp={true}
                    icon={<Users size={20} className="text-blue-500" />}
                    iconBg="bg-blue-500/10"
                />
                <StatsCard
                    label="In Progress"
                    value={String(stats?.active_rides || 0)}
                    trend={stats?.trends?.rides_trend || '+0'}
                    trendUp={true}
                    icon={<Car size={20} className="text-blue-500" />}
                    iconBg="bg-blue-500/10"
                />
                <StatsCard
                    label="Avg Wait"
                    value="3.2min"
                    trend="-0.5"
                    trendUp={true}
                    icon={<Timer size={20} className="text-blue-500" />}
                    iconBg="bg-blue-500/10"
                />
                <StatsCard
                    label="Auto-Assigned"
                    value="92%"
                    trend="+3%"
                    trendUp={true}
                    icon={<Target size={20} className="text-blue-500" />}
                    iconBg="bg-blue-500/10"
                />
                <StatsCard
                    label="ETA Accuracy"
                    value="94%"
                    trend="+1.2%"
                    trendUp={true}
                    icon={<Gauge size={20} className="text-blue-500" />}
                    iconBg="bg-blue-500/10"
                />
            </div>

            {/* Map & Zone Status Grid */}
            <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
                {/* Live Dispatch Map (2/3) */}
                <div className="flex h-[720px] flex-col rounded-3xl border border-tride-border bg-tride-card p-6 lg:col-span-2">
                    <div className="mb-4 flex items-center justify-between">
                        <h3 className="text-lg font-bold text-tride-text">
                            Live Dispatch Map
                        </h3>
                        <div className="flex gap-2">
                            <div className="flex items-center gap-1.5 rounded-full border border-emerald-500/20 bg-emerald-500/10 px-3 py-1 text-xs font-medium text-emerald-400">
                                <div className="h-2 w-2 animate-pulse rounded-full bg-emerald-500" />
                                {stats?.online_drivers || 0} Online
                            </div>
                            <div className="flex items-center gap-1.5 rounded-full border border-amber-500/20 bg-amber-500/10 px-3 py-1 text-xs font-medium text-amber-400">
                                <div className="h-2 w-2 rounded-full bg-amber-500" />
                                {stats?.pending_assignment || 0} Pending
                            </div>
                            <div className="flex items-center gap-1.5 rounded-full border border-blue-500/20 bg-blue-500/10 px-3 py-1 text-xs font-medium text-blue-400">
                                <div className="h-2 w-2 rounded-full bg-blue-500" />
                                {stats?.active_rides || 0} Active
                            </div>
                        </div>
                    </div>
                    <div className="relative flex-1 overflow-hidden rounded-2xl bg-tride-hover">
                        {isLoaded ? (
                            <GoogleMap
                                mapContainerStyle={mapContainerStyle}
                                center={center}
                                onLoad={(map) => {
                                    dispatchMapRef.current = map;
                                }}
                                zoom={12}
                                options={{
                                    styles: darkMapStyles,
                                    disableDefaultUI: true,
                                    zoomControl: true,
                                }}
                            >
                                {routeDirections && (
                                    <>
                                        <DirectionsRenderer
                                            directions={routeDirections}
                                            options={{
                                                preserveViewport: false,
                                            }}
                                        />
                                        <div className="absolute top-4 right-4 z-20">
                                            <Button
                                                variant="secondary"
                                                size="sm"
                                                className="border border-tride-border bg-tride-card/90 backdrop-blur"
                                                onClick={() => {
                                                    setRouteDirections(null);
                                                    setRouteInfo(null);
                                                    setSelectedOrder(null);
                                                }}
                                            >
                                                Clear Route
                                            </Button>
                                        </div>
                                    </>
                                )}

                                {dispatchZones.map((zone: any) => (
                                    <Circle
                                        key={`zone-${zone.id}`}
                                        center={{
                                            lat: Number(zone.center_lat),
                                            lng: Number(zone.center_lng),
                                        }}
                                        radius={Number(zone.radius_meters)}
                                        options={{
                                            fillColor:
                                                zone.heat_level === 'high'
                                                    ? '#ef4444'
                                                    : zone.heat_level ===
                                                        'medium'
                                                      ? '#f59e0b'
                                                      : '#22c55e',
                                            fillOpacity:
                                                zone.heat_level === 'high'
                                                    ? 0.18
                                                    : 0.1,
                                            strokeColor:
                                                zone.heat_level === 'high'
                                                    ? '#ef4444'
                                                    : zone.heat_level ===
                                                        'medium'
                                                      ? '#f59e0b'
                                                      : '#22c55e',
                                            strokeOpacity: 0.65,
                                            strokeWeight: 2,
                                            clickable: false,
                                        }}
                                    />
                                ))}

                                {availableDrivers
                                    .filter((driver: any) => {
                                        const lat = Number(
                                            driver.current_lat ??
                                                driver.lat ??
                                                driver.latitude,
                                        );
                                        const lng = Number(
                                            driver.current_lng ??
                                                driver.lng ??
                                                driver.longitude,
                                        );
                                        return (
                                            Number.isFinite(lat) &&
                                            Number.isFinite(lng) &&
                                            lat !== 0 &&
                                            lng !== 0
                                        );
                                    })
                                    .map((driver: any, index: number) => {
                                        const lat = Number(
                                            driver.current_lat ??
                                                driver.lat ??
                                                driver.latitude,
                                        );
                                        const lng = Number(
                                            driver.current_lng ??
                                                driver.lng ??
                                                driver.longitude,
                                        );

                                        const driverStatus = String(
                                            driver.status ??
                                                driver.availability_status ??
                                                'available',
                                        ).toLowerCase();
                                        const driverIcon =
                                            driverStatus.includes('busy') ||
                                            driverStatus.includes('trip') ||
                                            driverStatus.includes('ride')
                                                ? 'https://maps.google.com/mapfiles/ms/icons/blue-dot.png'
                                                : driverStatus.includes(
                                                        'offline',
                                                    ) ||
                                                    driverStatus.includes(
                                                        'inactive',
                                                    )
                                                  ? 'https://maps.google.com/mapfiles/ms/icons/red-dot.png'
                                                  : 'https://maps.google.com/mapfiles/ms/icons/green-dot.png';

                                        return (
                                            <Marker
                                                key={`driver-${driver.id}`}
                                                position={{
                                                    lat:
                                                        lat +
                                                        (index + 1) * 0.00012,
                                                    lng:
                                                        lng +
                                                        (index + 1) * 0.00012,
                                                }}
                                                icon={{ url: driverIcon }}
                                                title={`DRIVER: ${driver.name} • ${driverStatus}`}
                                            />
                                        );
                                    })}

                                {pendingOrders
                                    .filter((order: any) => {
                                        const lat = Number(
                                            order.pickup_lat ??
                                                order.pickup_latitude ??
                                                order.lat,
                                        );
                                        const lng = Number(
                                            order.pickup_lng ??
                                                order.pickup_longitude ??
                                                order.lng,
                                        );
                                        return (
                                            Number.isFinite(lat) &&
                                            Number.isFinite(lng) &&
                                            lat !== 0 &&
                                            lng !== 0
                                        );
                                    })
                                    .map((order: any, index: number) => {
                                        const lat = Number(
                                            order.pickup_lat ??
                                                order.pickup_latitude ??
                                                order.lat,
                                        );
                                        const lng = Number(
                                            order.pickup_lng ??
                                                order.pickup_longitude ??
                                                order.lng,
                                        );

                                        return (
                                            <Marker
                                                key={`pending-${order.source_type}-${order.source_id}`}
                                                onClick={() =>
                                                    showOrderRoute(order)
                                                }
                                                position={{
                                                    lat:
                                                        lat -
                                                        (index + 1) * 0.00012,
                                                    lng:
                                                        lng -
                                                        (index + 1) * 0.00012,
                                                }}
                                                icon={{
                                                    url: 'https://maps.google.com/mapfiles/ms/icons/yellow-dot.png',
                                                }}
                                                title={`ORDER: ${order.order_id}`}
                                            />
                                        );
                                    })}
                            </GoogleMap>
                        ) : (
                            <div className="flex h-full w-full items-center justify-center text-tride-text-muted">
                                <MapPin size={48} className="mx-auto mb-3" />
                                <p>Loading map...</p>
                            </div>
                        )}
                        {routeInfo && (
                            <div className="absolute top-4 left-4 z-20 w-[280px] rounded-2xl border border-tride-border bg-tride-card/95 p-4 text-xs shadow-xl backdrop-blur">
                                <div className="mb-3 flex items-start justify-between">
                                    <div>
                                        <h4 className="font-bold text-tride-text">
                                            Dispatch Intelligence
                                        </h4>
                                        <p className="text-tride-text-muted">
                                            Order {routeInfo.orderId}
                                        </p>
                                    </div>
                                    <button
                                        className="text-tride-text-muted hover:text-white"
                                        onClick={() => {
                                            setRouteInfo(null);
                                            setRouteDirections(null);
                                        }}
                                    >
                                        ✕
                                    </button>
                                </div>

                                <div className="mb-2 rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-3">
                                    <p className="font-semibold text-emerald-400">
                                        Nearest Driver
                                    </p>
                                    <p className="font-bold text-tride-text">
                                        {routeInfo.driverName}
                                    </p>
                                </div>

                                <div className="grid grid-cols-2 gap-2">
                                    <div className="rounded-xl border border-blue-500/20 bg-blue-500/10 p-3">
                                        <p className="font-semibold text-blue-400">
                                            To Pickup
                                        </p>
                                        <p className="font-bold text-tride-text">
                                            {routeInfo.toPickupEta}
                                        </p>
                                        <p className="text-tride-text-muted">
                                            {routeInfo.toPickupDistance}
                                        </p>
                                    </div>

                                    <div className="rounded-xl border border-amber-500/20 bg-amber-500/10 p-3">
                                        <p className="font-semibold text-amber-400">
                                            Trip
                                        </p>
                                        <p className="font-bold text-tride-text">
                                            {routeInfo.tripEta}
                                        </p>
                                        <p className="text-tride-text-muted">
                                            {routeInfo.tripDistance}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        )}

                        <div className="absolute bottom-4 left-4 space-y-1 rounded-xl border border-tride-border bg-tride-card/90 p-3 text-xs backdrop-blur">
                            <h4 className="mb-1 font-semibold">Legend</h4>
                            <div className="flex items-center gap-2">
                                <div className="h-2 w-2 rounded-full bg-emerald-500" />{' '}
                                Available Drivers
                            </div>
                            <div className="flex items-center gap-2">
                                <div className="h-2 w-2 rounded-full bg-blue-500" />{' '}
                                On Trip
                            </div>
                            <div className="flex items-center gap-2">
                                <div className="h-2 w-2 rounded-full bg-amber-500" />{' '}
                                Pending Orders
                            </div>
                        </div>
                    </div>
                </div>

                {/* Dispatch Controls & Zone Status (1/3) */}
                <div className="space-y-6">
                    {/* Controls */}
                    <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                        <h3 className="mb-4 text-lg font-bold text-tride-text">
                            Dispatch Controls
                        </h3>

                        <div className="mb-4 rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-4">
                            <div className="mb-2 flex items-center justify-between">
                                <span className="font-semibold text-emerald-400">
                                    Auto-Dispatch
                                </span>
                                <span className="rounded-full bg-emerald-500 px-2 py-0.5 text-[10px] font-bold text-white uppercase">
                                    Active
                                </span>
                            </div>
                            <p className="mb-3 text-xs text-emerald-400/80">
                                AI-powered order assignment is running
                            </p>
                            <div className="flex gap-2">
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    className="h-8 w-full border-white/10 bg-white/10 text-xs hover:bg-white/20"
                                >
                                    Pause
                                </Button>
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    className="h-8 w-full border-white/10 bg-white/10 text-xs hover:bg-white/20"
                                >
                                    Config
                                </Button>
                            </div>
                        </div>

                        <div className="space-y-2">
                            <div className="flex cursor-pointer items-center gap-3 rounded-xl border border-tride-border bg-tride-hover p-3 transition-colors hover:border-tride-yellow/50">
                                <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-tride-card">
                                    <Router size={16} />
                                </div>
                                <span className="text-sm font-medium">
                                    Broadcast to All Drivers
                                </span>
                            </div>
                            <div className="flex cursor-pointer items-center gap-3 rounded-xl border border-tride-border bg-tride-hover p-3 transition-colors hover:border-tride-yellow/50">
                                <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-tride-card">
                                    <RefreshCw size={16} />
                                </div>
                                <span className="text-sm font-medium">
                                    Re-assign Stale Orders
                                </span>
                            </div>
                            <div className="flex cursor-pointer items-center gap-3 rounded-xl border border-tride-border bg-tride-hover p-3 transition-colors hover:border-tride-yellow/50">
                                <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-tride-card">
                                    <TrendingUp size={16} />
                                </div>
                                <span className="text-sm font-medium">
                                    Surge Pricing Mode
                                </span>
                            </div>
                            <div className="flex cursor-pointer items-center gap-3 rounded-xl border border-red-500/20 bg-red-500/10 p-3 transition-colors hover:bg-red-500/20">
                                <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-red-500/20 text-red-400">
                                    <AlertTriangle size={16} />
                                </div>
                                <span className="text-sm font-medium text-red-400">
                                    Emergency Stop
                                </span>
                            </div>
                        </div>
                    </div>

                    {/* Zone Status */}
                    <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                        <h3 className="mb-4 text-lg font-bold text-tride-text">
                            Zone Status
                        </h3>
                        <div className="space-y-3">
                            {['North', 'South', 'East', 'West', 'Central'].map(
                                (zone) => {
                                    const driversInZoneCount =
                                        stats?.zone_stats?.[zone] || 0;
                                    const status =
                                        driversInZoneCount > 5
                                            ? 'Normal'
                                            : driversInZoneCount > 0
                                              ? 'Busy'
                                              : 'High Demand';
                                    const statusColor =
                                        driversInZoneCount > 5
                                            ? 'bg-emerald-500'
                                            : driversInZoneCount > 0
                                              ? 'bg-amber-500'
                                              : 'bg-red-500';

                                    return (
                                        <div
                                            key={zone}
                                            className="flex items-center justify-between rounded-lg p-2 text-sm transition-colors hover:bg-white/5"
                                        >
                                            <span className="font-medium text-tride-text-muted">
                                                {zone} Zone
                                            </span>
                                            <div className="flex items-center gap-3">
                                                <span className="font-mono font-bold text-tride-text">
                                                    {driversInZoneCount} drivers
                                                </span>
                                                <span
                                                    className={`rounded-full px-2 py-0.5 text-[10px] font-bold text-white uppercase shadow-sm ${statusColor}`}
                                                >
                                                    {status}
                                                </span>
                                            </div>
                                        </div>
                                    );
                                },
                            )}
                        </div>
                    </div>
                </div>
            </div>

            {/* Navigation Tabs - Referral Program Style */}
            <div className="mb-6 flex w-fit gap-1 overflow-x-auto rounded-2xl border border-tride-border bg-tride-card p-1">
                {[
                    `Pending Assignment (${pendingOrders.length})`,
                    `Manual Bookings (${manualBookings.length})`,
                    `Active Orders (${stats?.active_rides || 0})`,
                    `Online Drivers (${availableDrivers.length})`,
                    'Geo-Fencing Rules',
                    'AI Routing Config',
                    'Demand Heatmap',
                    'Assignment History',
                ].map((tab) => {
                    const tabKey = tab.replace(/\s*\(.*\)/, '');
                    return (
                        <Button
                            key={tab}
                            variant={activeTab === tabKey ? 'default' : 'ghost'}
                            onClick={() => setActiveTab(tabKey)}
                            className="rounded-xl whitespace-nowrap"
                        >
                            {tab}
                        </Button>
                    );
                })}
            </div>

            {/* Content Area */}
            <div className="animate-in space-y-6 duration-300 fade-in">
                {activeTab === 'Manual Bookings' &&
                    (() => {
                        const search = manualBookingSearch.trim().toLowerCase();

                        const filteredManualBookings = manualBookings.filter(
                            (booking: any) => {
                                const searchable = [
                                    booking.customer_name,
                                    booking.customer_phone,
                                    booking.reference_number,
                                    booking.booking_id,
                                ]
                                    .filter(Boolean)
                                    .join(' ')
                                    .toLowerCase();

                                const matchesSearch =
                                    !search || searchable.includes(search);

                                const status = String(booking.status || '');

                                let matchesStatus = true;

                                if (manualBookingStatusFilter === 'pending') {
                                    matchesStatus = status === 'pending';
                                } else if (
                                    manualBookingStatusFilter === 'assigned'
                                ) {
                                    matchesStatus = [
                                        'assigned',
                                        'accepted',
                                    ].includes(status);
                                } else if (
                                    manualBookingStatusFilter === 'in_progress'
                                ) {
                                    matchesStatus = [
                                        'en_route',
                                        'arrived_pickup',
                                        'passenger_onboard',
                                        'arrived_destination',
                                        'wait_started',
                                        'wait_ended',
                                        'returning_back',
                                        'in_progress',
                                    ].includes(status);
                                } else if (
                                    manualBookingStatusFilter === 'completed'
                                ) {
                                    matchesStatus = [
                                        'completed',
                                        'pending_admin_approval',
                                        'approved',
                                    ].includes(status);
                                }

                                return matchesSearch && matchesStatus;
                            },
                        );

                        const filterOptions = [
                            { key: 'all', label: 'All' },
                            { key: 'pending', label: 'Pending' },
                            { key: 'assigned', label: 'Assigned' },
                            { key: 'in_progress', label: 'In Progress' },
                            { key: 'completed', label: 'Completed' },
                        ];

                        return (
                            <div className="rounded-3xl border border-tride-border bg-tride-card p-4 md:p-5">
                                <div className="mb-4 flex flex-col justify-between gap-4 xl:flex-row xl:items-center">
                                    <div>
                                        <h3 className="text-lg font-bold text-tride-text">
                                            Manual Bookings
                                        </h3>

                                        <p className="mt-0.5 text-xs text-tride-text-muted">
                                            {manualBookings.length} bookings
                                            {' • '}
                                            {
                                                manualBookings.filter(
                                                    (booking: any) =>
                                                        booking.status ===
                                                        'pending_admin_approval',
                                                ).length
                                            }{' '}
                                            awaiting approval
                                        </p>
                                    </div>

                                    <div className="relative w-full xl:w-[420px]">
                                        <Search
                                            size={15}
                                            className="absolute top-1/2 left-3 -translate-y-1/2 text-tride-text-muted"
                                        />

                                        <Input
                                            value={manualBookingSearch}
                                            onChange={(e) =>
                                                setManualBookingSearch(
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Search name, phone, PO or Booking ID..."
                                            className="h-9 pr-9 pl-9"
                                        />

                                        {manualBookingSearch && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setManualBookingSearch('')
                                                }
                                                className="absolute top-1/2 right-3 -translate-y-1/2 text-tride-text-muted hover:text-tride-text"
                                                aria-label="Clear search"
                                            >
                                                <X size={14} />
                                            </button>
                                        )}
                                    </div>
                                </div>

                                <div className="mb-1 flex items-center gap-1.5 overflow-x-auto pb-3">
                                    {filterOptions.map((filter) => (
                                        <button
                                            key={filter.key}
                                            type="button"
                                            onClick={() =>
                                                setManualBookingStatusFilter(
                                                    filter.key,
                                                )
                                            }
                                            className={`h-7 rounded-full border px-3 text-[11px] font-semibold whitespace-nowrap transition-colors ${
                                                manualBookingStatusFilter ===
                                                filter.key
                                                    ? 'bg-tride-primary border-tride-primary text-black'
                                                    : 'border-tride-border text-tride-text-muted hover:bg-tride-hover hover:text-tride-text'
                                            }`}
                                        >
                                            {filter.label}
                                        </button>
                                    ))}
                                </div>

                                {manualBookings.length === 0 ? (
                                    <div className="py-10 text-center text-sm text-tride-text-muted">
                                        No manual bookings found.
                                    </div>
                                ) : filteredManualBookings.length === 0 ? (
                                    <div className="py-10 text-center text-sm text-tride-text-muted">
                                        No booking matches this search or
                                        filter.
                                    </div>
                                ) : (
                                    <div className="divide-y divide-tride-border/70 overflow-hidden rounded-2xl border border-tride-border">
                                        {filteredManualBookings.map(
                                            (booking: any) => {
                                                const status = String(
                                                    booking.status || 'unknown',
                                                );

                                                const statusLabel = status
                                                    .replace(/_/g, ' ')
                                                    .replace(/\b\w/g, (c) =>
                                                        c.toUpperCase(),
                                                    );

                                                const needsApproval =
                                                    status ===
                                                    'pending_admin_approval';

                                                const isCompleted = [
                                                    'completed',
                                                    'pending_admin_approval',
                                                    'approved',
                                                ].includes(status);

                                                return (
                                                    <button
                                                        key={booking.id}
                                                        type="button"
                                                        onClick={() =>
                                                            setSelectedManualBooking(
                                                                booking,
                                                            )
                                                        }
                                                        className={`flex min-h-[54px] w-full items-center gap-3 px-3 py-2.5 text-left transition-colors md:px-4 ${
                                                            needsApproval
                                                                ? 'bg-amber-500/5 hover:bg-amber-500/10'
                                                                : 'bg-tride-card hover:bg-tride-hover/60'
                                                        }`}
                                                    >
                                                        <div className="grid min-w-0 flex-1 grid-cols-1 gap-0.5 md:grid-cols-[minmax(150px,1.2fr)_minmax(120px,0.9fr)_minmax(110px,0.8fr)_minmax(130px,1fr)] md:items-center md:gap-3">
                                                            <div className="min-w-0">
                                                                <p className="truncate text-sm font-semibold text-tride-text">
                                                                    {booking.customer_name ||
                                                                        'Unnamed customer'}
                                                                </p>

                                                                <p className="truncate text-[11px] text-tride-text-muted md:hidden">
                                                                    {booking.customer_phone ||
                                                                        'No phone'}
                                                                    {booking.reference_number
                                                                        ? ` • ${booking.reference_number}`
                                                                        : ''}
                                                                </p>
                                                            </div>

                                                            <div className="hidden min-w-0 md:block">
                                                                <p className="truncate text-xs text-tride-text-muted">
                                                                    {booking.customer_phone ||
                                                                        'No phone'}
                                                                </p>
                                                            </div>

                                                            <div className="hidden min-w-0 md:block">
                                                                <p className="truncate font-mono text-xs text-tride-text-muted">
                                                                    {booking.reference_number ||
                                                                        booking.booking_id}
                                                                </p>
                                                            </div>

                                                            <div className="hidden min-w-0 md:block">
                                                                <p className="truncate text-xs text-tride-text-muted">
                                                                    {formatManualBookingWallClock(
                                                                        booking.scheduled_at,
                                                                        booking.timezone,
                                                                    )}
                                                                </p>
                                                            </div>
                                                        </div>

                                                        <span
                                                            className={`shrink-0 rounded-full border px-2 py-1 text-[9px] font-bold uppercase ${
                                                                needsApproval
                                                                    ? 'border-amber-500/30 bg-amber-500/15 text-amber-400'
                                                                    : status ===
                                                                        'approved'
                                                                      ? 'border-emerald-500/30 bg-emerald-500/15 text-emerald-400'
                                                                      : isCompleted
                                                                        ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-400'
                                                                        : 'border-blue-500/20 bg-blue-500/10 text-blue-400'
                                                            }`}
                                                        >
                                                            {statusLabel}
                                                        </span>

                                                        <ChevronRight
                                                            size={16}
                                                            className="shrink-0 text-tride-text-muted"
                                                        />
                                                    </button>
                                                );
                                            },
                                        )}
                                    </div>
                                )}
                            </div>
                        );
                    })()}

                {selectedManualBooking &&
                    !editManualBooking &&
                    (() => {
                        const booking = selectedManualBooking;

                        const driverName =
                            booking.driver?.name ||
                            booking.external_driver_name ||
                            'Not assigned';

                        const status = String(booking.status || 'unknown');

                        const statusLabel = status
                            .replace(/_/g, ' ')
                            .replace(/\b\w/g, (c) => c.toUpperCase());

                        const needsApproval =
                            status === 'pending_admin_approval';

                        const canAssign = ![
                            'completed',
                            'pending_admin_approval',
                            'approved',
                            'cancelled',
                        ].includes(status);

                        return (
                            <div
                                className="fixed inset-0 z-[80] flex items-center justify-center bg-black/60 p-3 backdrop-blur-sm md:p-6"
                                onMouseDown={(e) => {
                                    if (e.target === e.currentTarget) {
                                        setSelectedManualBooking(null);
                                    }
                                }}
                            >
                                <div className="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded-3xl border border-tride-border bg-tride-card shadow-2xl">
                                    <div className="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-tride-border bg-tride-card/95 px-5 py-4 backdrop-blur">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="truncate text-xl font-bold text-tride-text">
                                                    {booking.customer_name ||
                                                        'Manual Booking'}
                                                </h3>

                                                <span
                                                    className={`rounded-full border px-2 py-1 text-[10px] font-bold uppercase ${
                                                        needsApproval
                                                            ? 'border-amber-500/30 bg-amber-500/15 text-amber-400'
                                                            : status ===
                                                                'approved'
                                                              ? 'border-emerald-500/30 bg-emerald-500/15 text-emerald-400'
                                                              : 'border-blue-500/20 bg-blue-500/10 text-blue-400'
                                                    }`}
                                                >
                                                    {statusLabel}
                                                </span>
                                            </div>

                                            <p className="mt-1 text-xs text-tride-text-muted">
                                                {booking.booking_id}
                                                {booking.reference_number
                                                    ? ` • PO ${booking.reference_number}`
                                                    : ''}
                                            </p>
                                        </div>

                                        <button
                                            type="button"
                                            onClick={() =>
                                                setSelectedManualBooking(null)
                                            }
                                            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-tride-border text-tride-text-muted hover:bg-tride-hover hover:text-tride-text"
                                            aria-label="Close booking details"
                                        >
                                            <X size={17} />
                                        </button>
                                    </div>

                                    <div className="space-y-5 p-5">
                                        <section>
                                            <h4 className="mb-2 text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                                Trip
                                            </h4>

                                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                                <div className="rounded-xl border border-tride-border p-3">
                                                    <p className="mb-1 text-[11px] text-tride-text-muted">
                                                        Pickup
                                                    </p>
                                                    <p className="text-sm text-tride-text">
                                                        {booking.pickup_address ||
                                                            '—'}
                                                    </p>
                                                </div>

                                                <div className="rounded-xl border border-tride-border p-3">
                                                    <p className="mb-1 text-[11px] text-tride-text-muted">
                                                        Destination
                                                    </p>
                                                    <p className="text-sm text-tride-text">
                                                        {booking.dropoff_address ||
                                                            '—'}
                                                    </p>
                                                </div>
                                            </div>

                                            <div className="mt-3 grid grid-cols-2 gap-3 md:grid-cols-4">
                                                <DetailItem
                                                    label="Trip Type"
                                                    value={String(
                                                        booking.trip_type ||
                                                            'one_way',
                                                    ).replace(/_/g, ' ')}
                                                />

                                                <DetailItem
                                                    label="Scheduled"
                                                    value={formatManualBookingWallClock(
                                                        booking.scheduled_at,
                                                        booking.timezone,
                                                    )}
                                                />

                                                <DetailItem
                                                    label="Appointment"
                                                    value={formatManualBookingWallClock(
                                                        booking.appointment_at,
                                                        booking.timezone,
                                                    )}
                                                />

                                                <DetailItem
                                                    label="Return"
                                                    value={
                                                        booking.scheduled_return_at
                                                            ? formatManualBookingWallClock(
                                                                  booking.scheduled_return_at,
                                                                  booking.timezone,
                                                              )
                                                            : '—'
                                                    }
                                                />
                                            </div>

                                            <p className="mt-2 text-[11px] text-tride-text-muted">
                                                Timezone:{' '}
                                                {booking.timezone || '—'}
                                            </p>
                                        </section>

                                        <section className="border-t border-tride-border pt-4">
                                            <h4 className="mb-2 text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                                Customer
                                            </h4>

                                            <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                                <DetailItem
                                                    label="Name"
                                                    value={
                                                        booking.customer_name ||
                                                        '—'
                                                    }
                                                />
                                                <DetailItem
                                                    label="Phone"
                                                    value={
                                                        booking.customer_phone ||
                                                        '—'
                                                    }
                                                />
                                                <DetailItem
                                                    label="Email"
                                                    value={
                                                        booking.customer_email ||
                                                        '—'
                                                    }
                                                />
                                            </div>
                                        </section>

                                        <section className="border-t border-tride-border pt-4">
                                            <h4 className="mb-2 text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                                Driver
                                            </h4>

                                            <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                                <DetailItem
                                                    label="Driver"
                                                    value={driverName}
                                                />

                                                <DetailItem
                                                    label="Driver Type"
                                                    value={
                                                        booking.assigned_driver_id
                                                            ? 'Registered T-Ride driver'
                                                            : booking.external_driver_name
                                                              ? 'External driver'
                                                              : 'Not assigned'
                                                    }
                                                />

                                                <DetailItem
                                                    label="Payout Status"
                                                    value={
                                                        booking.payout_status
                                                            ? String(
                                                                  booking.payout_status,
                                                              ).replace(
                                                                  /_/g,
                                                                  ' ',
                                                              )
                                                            : '—'
                                                    }
                                                />
                                            </div>
                                        </section>

                                        <section className="border-t border-tride-border pt-4">
                                            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                                <h4 className="text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                                    Driver Activity / Trip
                                                    Timeline
                                                </h4>

                                                <span className="text-[10px] text-tride-text-muted">
                                                    {booking.timezone || 'UTC'}
                                                </span>
                                            </div>

                                            {(() => {
                                                const events = [
                                                    {
                                                        label: 'Assigned',
                                                        value: booking.assigned_at,
                                                    },
                                                    {
                                                        label: 'Accepted',
                                                        value: booking.accepted_at,
                                                    },
                                                    {
                                                        label: 'En Route',
                                                        value: booking.en_route_at,
                                                    },
                                                    {
                                                        label: 'Arrived at Pickup',
                                                        value: booking.arrived_pickup_at,
                                                    },
                                                    {
                                                        label: 'No Show',
                                                        value: booking.no_show_at,
                                                    },
                                                    {
                                                        label: 'Passenger On Board',
                                                        value: booking.passenger_onboard_at,
                                                    },
                                                    {
                                                        label: 'Arrived at Destination',
                                                        value: booking.arrived_destination_at,
                                                    },
                                                    {
                                                        label: 'Wait Started',
                                                        value: booking.wait_started_at,
                                                    },
                                                    {
                                                        label: 'Wait Ended',
                                                        value: booking.wait_ended_at,
                                                    },
                                                    {
                                                        label: 'Return Started',
                                                        value: booking.return_started_at,
                                                    },
                                                    {
                                                        label: 'Final Dropoff',
                                                        value: booking.final_dropoff_at,
                                                    },
                                                    {
                                                        label: 'Completed',
                                                        value: booking.completed_at,
                                                    },
                                                    {
                                                        label: 'Admin Approved',
                                                        value: booking.admin_approved_at,
                                                    },
                                                ].filter((event) =>
                                                    Boolean(event.value),
                                                );

                                                const waitSeconds =
                                                    booking.wait_duration_seconds !=
                                                    null
                                                        ? Number(
                                                              booking.wait_duration_seconds,
                                                          )
                                                        : booking.wait_started_at &&
                                                            booking.wait_ended_at
                                                          ? Math.max(
                                                                0,
                                                                Math.round(
                                                                    (new Date(
                                                                        String(
                                                                            booking.wait_ended_at,
                                                                        ).replace(
                                                                            ' ',
                                                                            'T',
                                                                        ) +
                                                                            (/[zZ]|[+-]\d{2}:\d{2}$/.test(
                                                                                String(
                                                                                    booking.wait_ended_at,
                                                                                ),
                                                                            )
                                                                                ? ''
                                                                                : 'Z'),
                                                                    ).getTime() -
                                                                        new Date(
                                                                            String(
                                                                                booking.wait_started_at,
                                                                            ).replace(
                                                                                ' ',
                                                                                'T',
                                                                            ) +
                                                                                (/[zZ]|[+-]\d{2}:\d{2}$/.test(
                                                                                    String(
                                                                                        booking.wait_started_at,
                                                                                    ),
                                                                                )
                                                                                    ? ''
                                                                                    : 'Z'),
                                                                        ).getTime()) /
                                                                        1000,
                                                                ),
                                                            )
                                                          : null;

                                                const formatDuration = (
                                                    seconds: number | null,
                                                ) => {
                                                    if (
                                                        seconds == null ||
                                                        !Number.isFinite(
                                                            seconds,
                                                        )
                                                    ) {
                                                        return '—';
                                                    }

                                                    const totalMinutes =
                                                        Math.floor(
                                                            seconds / 60,
                                                        );
                                                    const hours = Math.floor(
                                                        totalMinutes / 60,
                                                    );
                                                    const minutes =
                                                        totalMinutes % 60;

                                                    if (hours > 0) {
                                                        return `${hours}h ${minutes}m`;
                                                    }

                                                    if (totalMinutes > 0) {
                                                        return `${totalMinutes} min`;
                                                    }

                                                    return `${Math.max(
                                                        0,
                                                        Math.floor(seconds),
                                                    )} sec`;
                                                };

                                                return (
                                                    <div className="space-y-3">
                                                        {events.length === 0 ? (
                                                            <div className="rounded-xl border border-tride-border p-3">
                                                                <p className="text-sm text-tride-text-muted">
                                                                    No driver
                                                                    activity
                                                                    recorded
                                                                    yet.
                                                                </p>
                                                            </div>
                                                        ) : (
                                                            <div className="overflow-hidden rounded-xl border border-tride-border">
                                                                {events.map(
                                                                    (
                                                                        event,
                                                                        index,
                                                                    ) => (
                                                                        <div
                                                                            key={
                                                                                event.label
                                                                            }
                                                                            className={`flex items-center justify-between gap-4 px-3 py-3 ${
                                                                                index !==
                                                                                events.length -
                                                                                    1
                                                                                    ? 'border-b border-tride-border'
                                                                                    : ''
                                                                            }`}
                                                                        >
                                                                            <div className="flex min-w-0 items-center gap-3">
                                                                                <span className="h-2.5 w-2.5 shrink-0 rounded-full bg-tride-yellow" />

                                                                                <span className="text-sm font-medium text-tride-text">
                                                                                    {
                                                                                        event.label
                                                                                    }
                                                                                </span>
                                                                            </div>

                                                                            <span className="text-right text-xs text-tride-text-muted">
                                                                                {formatManualBookingInstant(
                                                                                    event.value,
                                                                                    booking.timezone,
                                                                                )}
                                                                            </span>
                                                                        </div>
                                                                    ),
                                                                )}
                                                            </div>
                                                        )}

                                                        {(booking.wait_started_at ||
                                                            booking.wait_ended_at ||
                                                            booking.wait_duration_seconds !=
                                                                null) && (
                                                            <div className="rounded-xl border border-tride-border p-3">
                                                                <p className="mb-3 text-[11px] font-bold tracking-wider text-tride-text-muted uppercase">
                                                                    Wait Time
                                                                </p>

                                                                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                                                    <DetailItem
                                                                        label="Started"
                                                                        value={formatManualBookingInstant(
                                                                            booking.wait_started_at,
                                                                            booking.timezone,
                                                                        )}
                                                                    />

                                                                    <DetailItem
                                                                        label="Ended"
                                                                        value={formatManualBookingInstant(
                                                                            booking.wait_ended_at,
                                                                            booking.timezone,
                                                                        )}
                                                                    />

                                                                    <DetailItem
                                                                        label="Total Wait"
                                                                        value={formatDuration(
                                                                            waitSeconds,
                                                                        )}
                                                                    />
                                                                </div>
                                                            </div>
                                                        )}
                                                    </div>
                                                );
                                            })()}
                                        </section>

                                        <section className="border-t border-tride-border pt-4">
                                            <h4 className="mb-2 text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                                Financial
                                            </h4>

                                            <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                                                <DetailItem
                                                    label="Customer Fare"
                                                    value={
                                                        booking.fare != null
                                                            ? `$${Number(
                                                                  booking.fare,
                                                              ).toFixed(2)}`
                                                            : '—'
                                                    }
                                                />

                                                <DetailItem
                                                    label="Driver Pay"
                                                    value={
                                                        booking.driver_pay !=
                                                        null
                                                            ? `$${Number(
                                                                  booking.driver_pay,
                                                              ).toFixed(2)}`
                                                            : '—'
                                                    }
                                                />

                                                <DetailItem
                                                    label="Wait Rate"
                                                    value={
                                                        booking.wait_rate !=
                                                        null
                                                            ? `$${Number(
                                                                  booking.wait_rate,
                                                              ).toFixed(2)}/hr`
                                                            : '—'
                                                    }
                                                />

                                                <DetailItem
                                                    label="Total Driver Pay"
                                                    value={
                                                        booking.driver_total_pay !=
                                                        null
                                                            ? `$${Number(
                                                                  booking.driver_total_pay,
                                                              ).toFixed(2)}`
                                                            : '—'
                                                    }
                                                />
                                            </div>
                                        </section>

                                        {(booking.reference_number ||
                                            booking.notes) && (
                                            <section className="border-t border-tride-border pt-4">
                                                <h4 className="mb-2 text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                                    Reference & Notes
                                                </h4>

                                                {booking.reference_number && (
                                                    <p className="text-sm text-tride-text">
                                                        PO / Reference:{' '}
                                                        <span className="font-mono font-semibold">
                                                            {
                                                                booking.reference_number
                                                            }
                                                        </span>
                                                    </p>
                                                )}

                                                {booking.notes && (
                                                    <p className="mt-2 text-sm whitespace-pre-wrap text-tride-text-muted">
                                                        {booking.notes}
                                                    </p>
                                                )}
                                            </section>
                                        )}

                                        {needsApproval && (
                                            <div className="rounded-xl border border-amber-500/20 bg-amber-500/10 p-3">
                                                <p className="text-sm font-semibold text-amber-400">
                                                    Trip completed — awaiting
                                                    T-Ride approval
                                                </p>

                                                <p className="mt-1 text-xs text-tride-text-muted">
                                                    No driver earnings are
                                                    released until an
                                                    administrator approves this
                                                    booking.
                                                </p>
                                            </div>
                                        )}

                                        {booking.status === 'approved' &&
                                            booking.payout_status ===
                                                'payable' &&
                                            booking.assigned_driver_id ==
                                                null &&
                                            booking.external_driver_id && (
                                                <div className="rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-3">
                                                    <p className="text-sm font-semibold text-emerald-400">
                                                        External driver payment
                                                        ready
                                                    </p>

                                                    <p className="mt-1 text-xs text-tride-text-muted">
                                                        Approved amount:{' '}
                                                        <span className="font-semibold text-tride-text">
                                                            $
                                                            {Number(
                                                                booking.driver_total_pay ??
                                                                    booking.driver_pay ??
                                                                    0,
                                                            ).toFixed(2)}
                                                        </span>
                                                    </p>
                                                </div>
                                            )}

                                        {booking.status === 'approved' &&
                                            booking.payout_status ===
                                                'posted' &&
                                            booking.assigned_driver_id ==
                                                null &&
                                            booking.external_driver_id && (
                                                <div className="rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-3">
                                                    <p className="text-sm font-semibold text-emerald-400">
                                                        External driver payment
                                                        posted
                                                    </p>
                                                    <p className="mt-1 text-xs text-tride-text-muted">
                                                        T-Ride has completed the
                                                        external driver payout
                                                        workflow for this
                                                        booking.
                                                    </p>
                                                </div>
                                            )}
                                    </div>

                                    <div className="sticky bottom-0 flex flex-wrap items-center justify-end gap-2 border-t border-tride-border bg-tride-card/95 px-5 py-3 backdrop-blur">
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            disabled={
                                                deletingManualBookingId ===
                                                booking.id
                                            }
                                            className="border-red-500/40 text-red-400 hover:bg-red-500/10 hover:text-red-300"
                                            onClick={async () => {
                                                const confirmed = window.confirm(
                                                    `Permanently delete Manual Booking ${booking.booking_id || booking.id}?\n\nThis action cannot be undone.`,
                                                );

                                                if (!confirmed) {
                                                    return;
                                                }

                                                setDeletingManualBookingId(
                                                    booking.id,
                                                );

                                                try {
                                                    const response =
                                                        await axios.delete(
                                                            `/admin/dispatch/manual-bookings/${booking.id}`,
                                                        );

                                                    if (
                                                        !response.data?.status
                                                    ) {
                                                        throw new Error(
                                                            response.data
                                                                ?.message ||
                                                                'Unable to delete booking.',
                                                        );
                                                    }

                                                    setManualBookings(
                                                        (current) =>
                                                            current.filter(
                                                                (
                                                                    item: any,
                                                                ) =>
                                                                    item.id !==
                                                                    booking.id,
                                                            ),
                                                    );

                                                    setSelectedManualBooking(
                                                        null,
                                                    );
                                                } catch (error: any) {
                                                    window.alert(
                                                        error?.response?.data
                                                            ?.message ||
                                                            error?.message ||
                                                            'Unable to delete booking.',
                                                    );
                                                } finally {
                                                    setDeletingManualBookingId(
                                                        null,
                                                    );
                                                }
                                            }}
                                        >
                                            {deletingManualBookingId ===
                                            booking.id
                                                ? 'Deleting...'
                                                : 'Delete Booking'}
                                        </Button>

                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            onClick={() => {
                                                setEditManualBookingError('');
                                                setEditManualBooking({
                                                    ...booking,
                                                    type:
                                                        booking.type || 'ride',
                                                    trip_type:
                                                        booking.trip_type ||
                                                        'one_way',
                                                    customer_name:
                                                        booking.customer_name ||
                                                        '',
                                                    customer_phone:
                                                        booking.customer_phone ||
                                                        '',
                                                    customer_email:
                                                        booking.customer_email ||
                                                        '',
                                                    pickup_address:
                                                        booking.pickup_address ||
                                                        '',
                                                    dropoff_address:
                                                        booking.dropoff_address ||
                                                        '',
                                                    scheduled_at:
                                                        toDateTimeLocal(
                                                            booking.scheduled_at,
                                                        ),
                                                    appointment_at:
                                                        toDateTimeLocal(
                                                            booking.appointment_at,
                                                        ),
                                                    scheduled_return_at:
                                                        toDateTimeLocal(
                                                            booking.scheduled_return_at,
                                                        ),
                                                    timezone:
                                                        booking.timezone || '',
                                                    fare: booking.fare ?? '',
                                                    driver_pay:
                                                        booking.driver_pay ??
                                                        '',
                                                    wait_rate:
                                                        booking.wait_rate ?? '',
                                                    payment_terms_days:
                                                        booking.payment_terms_days ??
                                                        30,
                                                    reference_number:
                                                        booking.reference_number ||
                                                        '',
                                                    notes: booking.notes || '',
                                                });
                                            }}
                                        >
                                            Edit Booking
                                        </Button>

                                        {canAssign && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() => {
                                                    setSelectedManualBooking(
                                                        null,
                                                    );
                                                    openManualDriverAssignment(
                                                        booking,
                                                    );
                                                }}
                                            >
                                                {booking.assigned_driver_id ||
                                                booking.external_driver_name
                                                    ? 'Reassign Driver'
                                                    : 'Assign Driver'}
                                            </Button>
                                        )}

                                        {needsApproval && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() => {
                                                    setSelectedManualBooking(
                                                        null,
                                                    );
                                                    openManualBookingApproval(
                                                        booking,
                                                    );
                                                }}
                                            >
                                                Review & Approve
                                            </Button>
                                        )}

                                        {booking.status === 'approved' &&
                                            booking.payout_status ===
                                                'payable' &&
                                            booking.assigned_driver_id ==
                                                null &&
                                            booking.external_driver_id && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    onClick={() =>
                                                        payExternalManualBooking(
                                                            booking,
                                                        )
                                                    }
                                                    disabled={
                                                        payingExternalBookingId !==
                                                        null
                                                    }
                                                >
                                                    {payingExternalBookingId ===
                                                    booking.id
                                                        ? 'Processing...'
                                                        : `Pay External Driver $${Number(
                                                              booking.driver_total_pay ??
                                                                  booking.driver_pay ??
                                                                  0,
                                                          ).toFixed(2)}`}
                                                </Button>
                                            )}
                                    </div>
                                </div>
                            </div>
                        );
                    })()}

                {editManualBooking && (
                    <div
                        className="fixed inset-0 z-[95] flex items-center justify-center bg-black/70 p-3 backdrop-blur-sm md:p-6"
                        onMouseDown={(e) => {
                            if (
                                e.target === e.currentTarget &&
                                !editManualBookingSaving
                            ) {
                                setEditManualBooking(null);
                            }
                        }}
                    >
                        <div className="max-h-[94vh] w-full max-w-4xl overflow-y-auto rounded-3xl border border-tride-border bg-tride-card shadow-2xl">
                            <div className="sticky top-0 z-10 flex items-center justify-between border-b border-tride-border bg-tride-card/95 px-5 py-4 backdrop-blur">
                                <div>
                                    <h3 className="text-lg font-bold text-tride-text">
                                        Edit Booking
                                    </h3>

                                    <p className="mt-1 text-xs text-tride-text-muted">
                                        {editManualBooking.booking_id}
                                        {editManualBooking.reference_number
                                            ? ` • ${editManualBooking.reference_number}`
                                            : ''}
                                    </p>
                                </div>

                                <button
                                    type="button"
                                    disabled={editManualBookingSaving}
                                    onClick={() => setEditManualBooking(null)}
                                    className="flex h-9 w-9 items-center justify-center rounded-xl border border-tride-border text-tride-text-muted hover:bg-tride-hover hover:text-tride-text disabled:opacity-50"
                                >
                                    <X size={17} />
                                </button>
                            </div>

                            <div className="space-y-5 p-5">
                                {editManualBookingError && (
                                    <div className="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-400">
                                        {editManualBookingError}
                                    </div>
                                )}

                                <section>
                                    <h4 className="mb-3 text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                        Customer
                                    </h4>

                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Name
                                            </label>
                                            <Input
                                                value={
                                                    editManualBooking.customer_name
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        customer_name:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>

                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Phone
                                            </label>
                                            <Input
                                                value={
                                                    editManualBooking.customer_phone
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        customer_phone:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>

                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Email
                                            </label>
                                            <Input
                                                type="email"
                                                value={
                                                    editManualBooking.customer_email
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        customer_email:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                    </div>
                                </section>

                                <section className="border-t border-tride-border pt-4">
                                    <h4 className="mb-3 text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                        Trip
                                    </h4>

                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Service Type
                                            </label>

                                            <select
                                                value={editManualBooking.type}
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        type: e.target.value,
                                                    })
                                                }
                                                className="h-10 w-full rounded-md border border-tride-border bg-tride-card px-3 text-sm text-tride-text"
                                            >
                                                <option value="ride">
                                                    Ride
                                                </option>
                                                <option value="delivery">
                                                    Delivery
                                                </option>
                                                <option value="courier">
                                                    Courier
                                                </option>
                                            </select>
                                        </div>

                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Trip Type
                                            </label>

                                            <select
                                                value={
                                                    editManualBooking.trip_type
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        trip_type:
                                                            e.target.value,
                                                        scheduled_return_at:
                                                            e.target.value ===
                                                            'one_way'
                                                                ? ''
                                                                : editManualBooking.scheduled_return_at,
                                                    })
                                                }
                                                className="h-10 w-full rounded-md border border-tride-border bg-tride-card px-3 text-sm text-tride-text"
                                            >
                                                <option value="one_way">
                                                    One Way
                                                </option>
                                                <option value="round_trip">
                                                    Round Trip
                                                </option>
                                                <option value="wait_and_return">
                                                    Wait & Return
                                                </option>
                                            </select>
                                        </div>
                                    </div>

                                    <div className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-2">
                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Pickup
                                            </label>
                                            <textarea
                                                value={
                                                    editManualBooking.pickup_address
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        pickup_address:
                                                            e.target.value,
                                                    })
                                                }
                                                rows={2}
                                                className="w-full rounded-xl border border-tride-border bg-tride-card px-3 py-2 text-sm text-tride-text"
                                            />
                                        </div>

                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Destination
                                            </label>
                                            <textarea
                                                value={
                                                    editManualBooking.dropoff_address
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        dropoff_address:
                                                            e.target.value,
                                                    })
                                                }
                                                rows={2}
                                                className="w-full rounded-xl border border-tride-border bg-tride-card px-3 py-2 text-sm text-tride-text"
                                            />
                                        </div>
                                    </div>
                                </section>

                                <section className="border-t border-tride-border pt-4">
                                    <h4 className="mb-3 text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                        Schedule
                                    </h4>

                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Pickup Time
                                            </label>
                                            <Input
                                                type="datetime-local"
                                                value={
                                                    editManualBooking.scheduled_at
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        scheduled_at:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>

                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Appointment
                                            </label>
                                            <Input
                                                type="datetime-local"
                                                value={
                                                    editManualBooking.appointment_at
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        appointment_at:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>

                                        {editManualBooking.trip_type !==
                                            'one_way' && (
                                            <div>
                                                <label className="text-xs text-tride-text-muted">
                                                    Return
                                                </label>
                                                <Input
                                                    type="datetime-local"
                                                    value={
                                                        editManualBooking.scheduled_return_at
                                                    }
                                                    onChange={(e) =>
                                                        setEditManualBooking({
                                                            ...editManualBooking,
                                                            scheduled_return_at:
                                                                e.target.value,
                                                        })
                                                    }
                                                />
                                            </div>
                                        )}
                                    </div>

                                    <div className="mt-3">
                                        <label className="text-xs text-tride-text-muted">
                                            IANA Timezone
                                        </label>
                                        <Input
                                            value={editManualBooking.timezone}
                                            onChange={(e) =>
                                                setEditManualBooking({
                                                    ...editManualBooking,
                                                    timezone: e.target.value,
                                                })
                                            }
                                            placeholder="America/New_York"
                                        />
                                    </div>
                                </section>

                                <section className="border-t border-tride-border pt-4">
                                    <h4 className="mb-3 text-xs font-bold tracking-wider text-tride-text-muted uppercase">
                                        Financial
                                    </h4>

                                    <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Customer Fare
                                            </label>
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={editManualBooking.fare}
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        fare: e.target.value,
                                                    })
                                                }
                                            />
                                        </div>

                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Driver Pay
                                            </label>
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={
                                                    editManualBooking.driver_pay
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        driver_pay:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>

                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Wait Rate / hr
                                            </label>
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={
                                                    editManualBooking.wait_rate
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        wait_rate:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>

                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Payment Terms
                                            </label>
                                            <Input
                                                type="number"
                                                min="0"
                                                max="365"
                                                value={
                                                    editManualBooking.payment_terms_days
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        payment_terms_days:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                    </div>
                                </section>

                                <section className="border-t border-tride-border pt-4">
                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                PO / Reference Number
                                            </label>
                                            <Input
                                                value={
                                                    editManualBooking.reference_number
                                                }
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        reference_number:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>

                                        <div>
                                            <label className="text-xs text-tride-text-muted">
                                                Notes
                                            </label>
                                            <textarea
                                                value={editManualBooking.notes}
                                                onChange={(e) =>
                                                    setEditManualBooking({
                                                        ...editManualBooking,
                                                        notes: e.target.value,
                                                    })
                                                }
                                                rows={2}
                                                className="w-full rounded-xl border border-tride-border bg-tride-card px-3 py-2 text-sm text-tride-text"
                                            />
                                        </div>
                                    </div>
                                </section>

                                <div className="rounded-xl border border-tride-border bg-tride-hover/30 p-3">
                                    <p className="text-xs text-tride-text-muted">
                                        Driver assignment, trip status, payout
                                        status, approval and completed-trip
                                        history are protected and cannot be
                                        changed from Edit Booking.
                                    </p>
                                </div>
                            </div>

                            <div className="sticky bottom-0 flex justify-end gap-2 border-t border-tride-border bg-tride-card/95 px-5 py-3 backdrop-blur">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    disabled={editManualBookingSaving}
                                    onClick={() => setEditManualBooking(null)}
                                >
                                    Cancel
                                </Button>

                                <Button
                                    type="button"
                                    disabled={editManualBookingSaving}
                                    onClick={async () => {
                                        setEditManualBookingError('');

                                        /*
                                         * V9D.6:
                                         * prove immediately that Save Changes
                                         * reached its click handler.
                                         */
                                        const saveDebug = [
                                            `trip=${editManualBooking.trip_type || 'NULL'}`,
                                            `pickup=${editManualBooking.scheduled_at || 'NULL'}`,
                                            `appointment=${editManualBooking.appointment_at || 'NULL'}`,
                                            `return=${editManualBooking.scheduled_return_at || 'NULL'}`,
                                            `timezone=${editManualBooking.timezone || 'NULL'}`,
                                        ].join(' | ');

                                        if (
                                            !editManualBooking.customer_name?.trim() ||
                                            !editManualBooking.customer_phone?.trim() ||
                                            !editManualBooking.pickup_address?.trim() ||
                                            !editManualBooking.dropoff_address?.trim()
                                        ) {
                                            setEditManualBookingError(
                                                `Required field validation blocked Save. ${saveDebug}`,
                                            );
                                            return;
                                        }

                                        if (
                                            editManualBooking.trip_type !==
                                                'one_way' &&
                                            editManualBooking.scheduled_return_at &&
                                            editManualBooking.appointment_at &&
                                            editManualBooking.scheduled_return_at <
                                                editManualBooking.appointment_at
                                        ) {
                                            setEditManualBookingError(
                                                `Schedule validation blocked Save. ${saveDebug}`,
                                            );
                                            return;
                                        }

                                        setEditManualBookingSaving(true);

                                        try {
                                            const payload = {
                                                type:
                                                    editManualBooking.type ||
                                                    'ride',

                                                trip_type:
                                                    editManualBooking.trip_type ||
                                                    'one_way',

                                                customer_name:
                                                    editManualBooking.customer_name.trim(),

                                                customer_phone:
                                                    editManualBooking.customer_phone.trim(),

                                                customer_email:
                                                    editManualBooking.customer_email?.trim() ||
                                                    null,

                                                pickup_address:
                                                    editManualBooking.pickup_address.trim(),

                                                pickup_lat:
                                                    editManualBooking.pickup_lat ??
                                                    null,

                                                pickup_lng:
                                                    editManualBooking.pickup_lng ??
                                                    null,

                                                dropoff_address:
                                                    editManualBooking.dropoff_address.trim(),

                                                dropoff_lat:
                                                    editManualBooking.dropoff_lat ??
                                                    null,

                                                dropoff_lng:
                                                    editManualBooking.dropoff_lng ??
                                                    null,

                                                scheduled_at:
                                                    editManualBooking.scheduled_at ||
                                                    null,

                                                appointment_at:
                                                    editManualBooking.appointment_at ||
                                                    null,

                                                scheduled_return_at:
                                                    editManualBooking.trip_type ===
                                                    'one_way'
                                                        ? null
                                                        : editManualBooking.scheduled_return_at ||
                                                          null,

                                                timezone:
                                                    editManualBooking.timezone ||
                                                    null,

                                                fare:
                                                    editManualBooking.fare ===
                                                    ''
                                                        ? null
                                                        : Number(
                                                              editManualBooking.fare,
                                                          ),

                                                driver_pay:
                                                    editManualBooking.driver_pay ===
                                                    ''
                                                        ? null
                                                        : Number(
                                                              editManualBooking.driver_pay,
                                                          ),

                                                wait_rate:
                                                    editManualBooking.wait_rate ===
                                                    ''
                                                        ? null
                                                        : Number(
                                                              editManualBooking.wait_rate,
                                                          ),

                                                payment_terms_days:
                                                    editManualBooking.payment_terms_days ===
                                                    ''
                                                        ? 30
                                                        : Number(
                                                              editManualBooking.payment_terms_days,
                                                          ),

                                                reference_number:
                                                    editManualBooking.reference_number?.trim() ||
                                                    null,

                                                notes:
                                                    editManualBooking.notes?.trim() ||
                                                    null,
                                            };

                                            setEditManualBookingError(
                                                `Sending update... ${saveDebug}`,
                                            );

                                            const response = await axios.put(
                                                `/admin/dispatch/manual-bookings/${editManualBooking.id}`,
                                                payload,
                                            );

                                            const updated = response.data?.data;

                                            if (
                                                !response.data?.status ||
                                                !updated
                                            ) {
                                                throw new Error(
                                                    response.data?.message ||
                                                        'Unable to update booking.',
                                                );
                                            }

                                            setManualBookings((current) =>
                                                current.map((booking: any) =>
                                                    booking.id === updated.id
                                                        ? updated
                                                        : booking,
                                                ),
                                            );

                                            setSelectedManualBooking(updated);
                                            setEditManualBooking(null);
                                        } catch (error: any) {
                                            const errors =
                                                error?.response?.data?.errors;

                                            const firstValidationError =
                                                errors &&
                                                Object.values(errors)
                                                    .flat()
                                                    .find(Boolean);

                                            setEditManualBookingError(
                                                String(
                                                    firstValidationError ||
                                                        error?.response?.data
                                                            ?.message ||
                                                        error?.message ||
                                                        'Unable to update booking.',
                                                ),
                                            );
                                        } finally {
                                            setEditManualBookingSaving(false);
                                        }
                                    }}
                                >
                                    {editManualBookingSaving
                                        ? 'Saving...'
                                        : 'Save Changes'}
                                </Button>
                            </div>
                        </div>
                    </div>
                )}

                {activeTab === 'Pending Assignment' && (
                    <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                        <div className="mb-6 flex items-center justify-between">
                            <h3 className="text-lg font-bold text-tride-text">
                                Orders Awaiting Assignment
                            </h3>
                            <div className="flex gap-2">
                                <Button variant="secondary" size="sm">
                                    <RefreshCw size={14} className="mr-2" />{' '}
                                    Refresh
                                </Button>
                                <Button size="sm">
                                    <div className="mr-2 h-2 w-2 animate-pulse rounded-full bg-white" />
                                    Auto-Assign All
                                </Button>
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-tride-border bg-tride-hover/50 text-xs text-tride-text-muted uppercase">
                                    <tr>
                                        <th className="rounded-l-xl px-4 py-3">
                                            Order ID
                                        </th>
                                        <th className="px-4 py-3">Type</th>
                                        <th className="px-4 py-3">Customer</th>
                                        <th className="px-4 py-3">Pickup</th>
                                        <th className="px-4 py-3">
                                            Destination
                                        </th>
                                        <th className="px-4 py-3">Wait Time</th>
                                        <th className="px-4 py-3">
                                            Nearby Drivers
                                        </th>
                                        <th className="px-4 py-3">Priority</th>
                                        <th className="rounded-r-xl px-4 py-3 text-right">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {loading ? (
                                        <tr>
                                            <td
                                                colSpan={9}
                                                className="py-8 text-center"
                                            >
                                                Loading...
                                            </td>
                                        </tr>
                                    ) : pendingOrders.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={9}
                                                className="py-8 text-center text-tride-text-muted"
                                            >
                                                No pending orders
                                            </td>
                                        </tr>
                                    ) : (
                                        pendingOrders.map((order) => (
                                            <tr
                                                key={`${order.source_type}-${order.source_id}`}
                                                onClick={() =>
                                                    showOrderRoute(order)
                                                }
                                                className="group cursor-pointer border-b border-tride-border/50 transition-colors hover:bg-tride-hover/30"
                                            >
                                                <td className="px-4 py-4 font-mono font-medium">
                                                    {order.order_id}
                                                </td>
                                                <td className="px-4 py-4">
                                                    <span
                                                        className={`flex w-fit items-center gap-1 rounded-full border px-2 py-1 text-xs font-bold ${
                                                            order.type ===
                                                            'Ride'
                                                                ? 'border-blue-500/20 bg-blue-500/10 text-blue-400'
                                                                : order.type ===
                                                                    'Delivery'
                                                                  ? 'border-green-500/20 bg-green-500/10 text-green-400'
                                                                  : 'border-purple-500/20 bg-purple-500/10 text-purple-400'
                                                        }`}
                                                    >
                                                        {order.type ===
                                                        'Ride' ? (
                                                            <Car size={10} />
                                                        ) : order.type ===
                                                          'Delivery' ? (
                                                            <Truck size={10} />
                                                        ) : (
                                                            <Package
                                                                size={10}
                                                            />
                                                        )}
                                                        {order.type}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-4 text-tride-text">
                                                    {order.customer_name ||
                                                        order.rider_name ||
                                                        'Customer'}
                                                </td>
                                                <td
                                                    className="max-w-[150px] truncate px-4 py-4 text-xs text-tride-text-muted"
                                                    title={order.pickup}
                                                >
                                                    {order.pickup}
                                                </td>
                                                <td
                                                    className="max-w-[150px] truncate px-4 py-4 text-xs text-tride-text-muted"
                                                    title={order.dropoff}
                                                >
                                                    {order.dropoff}
                                                </td>
                                                <td className="px-4 py-4">
                                                    <span className="rounded bg-tride-hover px-2 py-0.5 font-mono text-xs text-tride-text">
                                                        {order.time_ago}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-4 text-xs text-tride-text-muted">
                                                    <div className="flex items-center gap-1">
                                                        <Users size={12} />{' '}
                                                        {Math.floor(
                                                            Math.random() * 10,
                                                        )}{' '}
                                                        available
                                                    </div>
                                                </td>
                                                <td className="px-4 py-4">
                                                    <span className="rounded-full bg-blue-600 px-2 py-0.5 text-[10px] font-bold text-white uppercase">
                                                        High
                                                    </span>
                                                </td>
                                                <td className="px-4 py-4 text-right">
                                                    <div className="flex justify-end gap-2">
                                                        <Button
                                                            variant="secondary"
                                                            size="sm"
                                                            className="h-7 text-xs"
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                showOrderRoute(
                                                                    order,
                                                                );
                                                            }}
                                                        >
                                                            Route
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            className="h-7 bg-blue-600 text-xs hover:bg-blue-700"
                                                            onClick={() =>
                                                                openAssignModal(
                                                                    order,
                                                                )
                                                            }
                                                        >
                                                            Assign
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {activeTab === 'Active Orders' && (
                    <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                        <div className="mb-6 flex items-center justify-between">
                            <h3 className="text-lg font-semibold text-tride-text">
                                Active Orders — Live Tracking
                            </h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-tride-hover/50 text-xs text-tride-text-muted uppercase">
                                    <tr>
                                        <th className="rounded-l-xl px-4 py-3">
                                            Order
                                        </th>
                                        <th className="px-4 py-3">Type</th>
                                        <th className="px-4 py-3">Driver</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3">ETA</th>
                                        <th className="px-4 py-3">
                                            Distance Left
                                        </th>
                                        <th className="px-4 py-3">Duration</th>
                                        <th className="px-4 py-3">Fare</th>
                                        <th className="rounded-r-xl px-4 py-3 text-right">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {activeOrders.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={9}
                                                className="py-8 text-center text-tride-text-muted"
                                            >
                                                No active orders
                                            </td>
                                        </tr>
                                    ) : (
                                        activeOrders.map((o) => (
                                            <tr
                                                key={o.order_id}
                                                className="border-b border-tride-border/50 transition-colors last:border-0 hover:bg-tride-hover/30"
                                            >
                                                <td className="px-4 py-4 font-mono font-medium text-tride-text">
                                                    {o.order_id}
                                                </td>
                                                <td className="px-4 py-4">
                                                    <span
                                                        className={`rounded-full border px-2.5 py-1 text-xs font-bold ${o.type === 'Ride' ? 'border-blue-500/20 bg-blue-500/10 text-blue-400' : o.type === 'Delivery' ? 'border-green-500/20 bg-green-500/10 text-green-400' : 'border-purple-500/20 bg-purple-500/10 text-purple-400'}`}
                                                    >
                                                        {o.type}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-4 text-tride-text">
                                                    {o.driver}
                                                </td>
                                                <td className="px-4 py-4">
                                                    <span
                                                        className={`rounded px-2 py-1 text-xs font-medium ${o.status === 'En Route to Pickup' ? 'bg-blue-500/10 text-blue-400' : o.status === 'Delivering' ? 'bg-green-500/10 text-green-400' : o.status === 'Picked Up' ? 'bg-purple-500/10 text-purple-400' : o.status === 'In Trip' ? 'bg-orange-500/10 text-orange-400' : 'bg-yellow-500/10 text-yellow-500'}`}
                                                    >
                                                        {o.status}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-4 text-tride-text-muted">
                                                    {o.eta}
                                                </td>
                                                <td className="px-4 py-4 text-tride-text-muted">
                                                    {o.dist}
                                                </td>
                                                <td className="px-4 py-4 text-tride-text-muted">
                                                    {o.dur}
                                                </td>
                                                <td className="px-4 py-4 font-bold text-tride-text">
                                                    {o.fare}
                                                </td>
                                                <td className="px-4 py-4 text-right">
                                                    <div className="flex justify-end gap-2 text-tride-text-muted">
                                                        <Eye
                                                            size={16}
                                                            className="cursor-pointer hover:text-blue-500"
                                                        />
                                                        <Phone
                                                            size={16}
                                                            className="cursor-pointer hover:text-blue-500"
                                                        />
                                                        <span className="cursor-pointer text-xs font-medium text-blue-500">
                                                            Reassign
                                                        </span>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {activeTab === 'Online Drivers' && (
                    <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                        <div className="mb-6 flex items-center justify-between">
                            <h3 className="text-lg font-semibold text-tride-text">
                                Online Drivers
                            </h3>
                            <div className="relative">
                                <Search
                                    size={16}
                                    className="absolute top-1/2 left-3 -translate-y-1/2 text-tride-text-muted"
                                />
                                <Input
                                    placeholder="Search drivers..."
                                    className="w-64 pl-9"
                                    value={driverSearch}
                                    onChange={(e) =>
                                        setDriverSearch(e.target.value)
                                    }
                                />
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-tride-border bg-tride-hover/50 text-xs text-tride-text-muted uppercase">
                                    <tr>
                                        <th className="rounded-l-xl px-4 py-3">
                                            Driver
                                        </th>
                                        <th className="px-4 py-3">Type</th>
                                        <th className="px-4 py-3">Vehicle</th>
                                        <th className="px-4 py-3">Location</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3">
                                            Current Order
                                        </th>
                                        <th className="px-4 py-3">
                                            Today's Trips
                                        </th>
                                        <th className="px-4 py-3">Rating</th>
                                        <th className="rounded-r-xl px-4 py-3 text-right">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {routeDirections && (
                                        <DirectionsRenderer
                                            directions={routeDirections}
                                            options={{
                                                preserveViewport: false,
                                            }}
                                        />
                                    )}

                                    {availableDrivers.map((driver) => (
                                        <tr
                                            key={driver.id}
                                            className="border-b border-tride-border/50 transition-colors hover:bg-tride-hover/30"
                                        >
                                            <td className="px-4 py-4">
                                                <div className="flex items-center gap-3">
                                                    <div className="flex h-8 w-8 items-center justify-center overflow-hidden rounded-full bg-tride-hover">
                                                        {driver.photo ? (
                                                            <img
                                                                src={
                                                                    driver.photo
                                                                }
                                                                className="h-full w-full object-cover"
                                                            />
                                                        ) : (
                                                            <User
                                                                size={16}
                                                                className="text-tride-text-muted"
                                                            />
                                                        )}
                                                    </div>
                                                    <div>
                                                        <div className="font-bold text-tride-text">
                                                            {driver.name}
                                                        </div>
                                                        <div className="text-xs text-tride-text-muted">
                                                            ID: DRV-{driver.id}
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <span className="rounded-full border border-tride-border px-2 py-0.5 text-xs text-tride-text-muted">
                                                    {driver.service_type}
                                                </span>
                                            </td>
                                            <td className="px-4 py-4 text-tride-text-muted">
                                                {driver.vehicle_type}
                                            </td>
                                            <td className="flex items-center gap-1 px-4 py-4 text-tride-text">
                                                <MapPin
                                                    size={12}
                                                    className="text-tride-text-muted"
                                                />{' '}
                                                {driver.location || 'Unknown'}
                                            </td>
                                            <td className="px-4 py-4">
                                                <span className="rounded-full bg-blue-600 px-2 py-0.5 text-[10px] font-bold text-white uppercase">
                                                    Available
                                                </span>
                                            </td>
                                            <td className="px-4 py-4 text-tride-text-muted">
                                                -
                                            </td>
                                            <td className="px-4 py-4 font-mono text-tride-text">
                                                {driver.trips_count}
                                            </td>
                                            <td className="flex items-center gap-1 px-4 py-4 font-bold text-yellow-500">
                                                <Star
                                                    size={12}
                                                    fill="currentColor"
                                                />{' '}
                                                {driver.rating}
                                            </td>
                                            <td className="px-4 py-4 text-right">
                                                <div className="flex justify-end gap-2 text-tride-text-muted">
                                                    <Eye
                                                        size={16}
                                                        className="cursor-pointer hover:text-white"
                                                    />
                                                    <Phone
                                                        size={16}
                                                        className="cursor-pointer hover:text-white"
                                                    />
                                                    <MapPin
                                                        size={16}
                                                        className="cursor-pointer hover:text-white"
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {activeTab === 'Geo-Fencing Rules' && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                            <div className="mb-6 flex items-center justify-between">
                                <h3 className="text-lg font-semibold text-tride-text">
                                    Active Geo-Fences
                                </h3>
                                <Button size="sm">
                                    <Plus size={14} className="mr-1" /> Create
                                    New
                                </Button>
                            </div>
                            <div className="space-y-4">
                                {[
                                    {
                                        name: 'Airport Pickup Zone',
                                        radius: '300m',
                                        drivers: 45,
                                        type: 'Pickup Only',
                                        rule: 'Queue Management',
                                        status: 'Active',
                                    },
                                    {
                                        name: 'CBD Peak Hours',
                                        radius: '2km',
                                        drivers: 89,
                                        type: 'Surge Zone',
                                        rule: 'Auto Surge 1.5x',
                                        status: 'Active',
                                    },
                                    {
                                        name: 'University Campus',
                                        radius: '1km',
                                        drivers: 12,
                                        type: 'Restricted',
                                        rule: 'Speed Limit 20km/h',
                                        status: 'Active',
                                    },
                                    {
                                        name: 'Industrial Area',
                                        radius: '3km',
                                        drivers: 8,
                                        type: 'No-Go Zone',
                                        rule: 'Block All',
                                        status: 'Active',
                                    },
                                    {
                                        name: 'Stadium Event Zone',
                                        radius: '1.5km',
                                        drivers: 34,
                                        type: 'Event',
                                        rule: 'Special Pricing',
                                        status: 'Scheduled',
                                    },
                                    {
                                        name: 'Construction Zone',
                                        radius: '800m',
                                        drivers: 0,
                                        type: 'Avoid',
                                        rule: 'Route Around',
                                        status: 'Active',
                                    },
                                ].map((zone, i) => (
                                    <div
                                        key={i}
                                        className="rounded-2xl border border-tride-border p-4 transition-colors hover:border-blue-500/30"
                                    >
                                        <div className="mb-2 flex items-start justify-between">
                                            <div>
                                                <h4 className="font-semibold text-tride-text">
                                                    {zone.name}
                                                </h4>
                                                <p className="text-xs text-tride-text-muted">
                                                    {zone.radius} radius ·{' '}
                                                    {zone.drivers} drivers
                                                    inside
                                                </p>
                                            </div>
                                            <span
                                                className={`rounded-full px-2 py-0.5 text-[10px] font-bold ${zone.status === 'Active' ? 'bg-green-500/10 text-green-500' : 'bg-blue-500/10 text-blue-400'}`}
                                            >
                                                {zone.status}
                                            </span>
                                        </div>
                                        <div className="mb-3 flex items-center gap-2">
                                            <span className="rounded bg-tride-hover px-2 py-0.5 text-xs text-tride-text-muted">
                                                {zone.type}
                                            </span>
                                            <span className="text-xs text-tride-text-muted">
                                                → {zone.rule}
                                            </span>
                                        </div>
                                        <div className="flex gap-2 text-xs">
                                            <span className="cursor-pointer text-blue-500 hover:underline">
                                                Edit
                                            </span>
                                            <span className="cursor-pointer text-blue-500 hover:underline">
                                                View on Map
                                            </span>
                                            <span className="cursor-pointer text-red-400 hover:underline">
                                                Disable
                                            </span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                        <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                            <h3 className="mb-6 text-lg font-semibold text-tride-text">
                                Geo-Fence Rules Engine
                            </h3>
                            <p className="mb-6 text-sm text-tride-text-muted">
                                Automated actions when drivers/riders enter or
                                exit zones
                            </p>
                            <div className="space-y-4">
                                {[
                                    {
                                        title: 'Driver enters Airport Zone',
                                        sub: 'Entry → Add to airport queue',
                                        on: true,
                                    },
                                    {
                                        title: 'Driver exits service area',
                                        sub: 'Exit → Send return notification',
                                        on: true,
                                    },
                                    {
                                        title: 'Order placed in No-Go Zone',
                                        sub: 'Order → Auto-reject + suggest alternative',
                                        on: true,
                                    },
                                    {
                                        title: 'Driver speed > 120km/h',
                                        sub: 'Speed → Send warning + log incident',
                                        on: true,
                                    },
                                    {
                                        title: 'Driver idle > 30min in Surge Zone',
                                        sub: 'Idle → Notify dispatch for relocation',
                                        on: false,
                                    },
                                    {
                                        title: 'Customer pickup in Restricted Area',
                                        sub: 'Pickup → Suggest nearest safe point',
                                        on: true,
                                    },
                                    {
                                        title: '5+ drivers cluster in low-demand area',
                                        sub: 'Cluster → Send relocation notice',
                                        on: true,
                                    },
                                    {
                                        title: 'Event zone activated',
                                        sub: 'Schedule → Apply event pricing + deploy drivers',
                                        on: true,
                                    },
                                ].map((rule, i) => (
                                    <div
                                        key={i}
                                        className="flex items-center justify-between rounded-xl border border-tride-border p-3 transition-colors hover:border-blue-500/30"
                                    >
                                        <div>
                                            <p className="text-sm font-medium text-tride-text">
                                                {rule.title}
                                            </p>
                                            <p className="text-xs text-tride-text-muted">
                                                {rule.sub}
                                            </p>
                                        </div>
                                        <div
                                            className={`relative h-5 w-10 cursor-pointer rounded-full ${rule.on ? 'bg-blue-600' : 'bg-tride-hover'}`}
                                        >
                                            <div
                                                className={`absolute top-1 h-3 w-3 rounded-full bg-white transition-all ${rule.on ? 'right-1' : 'left-1'}`}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                )}

                {activeTab === 'AI Routing Config' && (
                    <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                        <div className="mb-6 flex items-center justify-between">
                            <div>
                                <h3 className="text-lg font-semibold text-tride-text">
                                    AI Routing Config
                                </h3>
                                <p className="text-sm text-tride-text-muted">
                                    Real backend settings from dispatch_settings
                                    table
                                </p>
                            </div>
                            <Button
                                size="sm"
                                onClick={saveDispatchSettings}
                                disabled={savingSettings || !dispatchSettings}
                            >
                                {savingSettings ? 'Saving...' : 'Save Config'}
                            </Button>
                        </div>

                        {!dispatchSettings ? (
                            <div className="text-tride-text-muted">
                                Loading dispatch settings...
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Max Search Radius Miles
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.max_search_radius_miles ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'max_search_radius_miles',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Accept Timeout Seconds
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.accept_timeout_seconds ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'accept_timeout_seconds',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Driver Batch Size
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.driver_batch_size ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'driver_batch_size',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Stale Order Minutes
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.stale_order_minutes ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'stale_order_minutes',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Distance Weight
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.distance_weight ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'distance_weight',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Rating Weight
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.rating_weight ?? ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'rating_weight',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Vehicle Match Weight
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.vehicle_match_weight ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'vehicle_match_weight',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Acceptance Rate Weight
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.acceptance_rate_weight ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'acceptance_rate_weight',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Surge Multiplier
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.surge_multiplier ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'surge_multiplier',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Dispatch Mode
                                    </label>
                                    <select
                                        value={
                                            dispatchSettings.dispatch_mode ??
                                            'balanced'
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'dispatch_mode',
                                                e.target.value,
                                            )
                                        }
                                        className="mt-2 w-full rounded-xl border border-tride-border bg-tride-hover px-3 py-2 text-sm text-tride-text"
                                    >
                                        <option value="nearest">
                                            Nearest Driver
                                        </option>
                                        <option value="balanced">
                                            Balanced Score
                                        </option>
                                        <option value="rating_priority">
                                            Rating Priority
                                        </option>
                                    </select>
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Max Retry Attempts
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.max_retry_attempts ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'max_retry_attempts',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="rounded-xl border border-tride-border p-4">
                                    <label className="text-sm font-medium text-tride-text">
                                        Driver Reject Cooldown Seconds
                                    </label>
                                    <Input
                                        type="number"
                                        value={
                                            dispatchSettings.driver_reject_cooldown_seconds ??
                                            ''
                                        }
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'driver_reject_cooldown_seconds',
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                </div>

                                <div className="flex items-center justify-between rounded-xl border border-tride-border p-4">
                                    <div>
                                        <p className="text-sm font-medium text-tride-text">
                                            Auto Dispatch Enabled
                                        </p>
                                        <p className="text-xs text-tride-text-muted">
                                            Allow the dispatch engine to assign
                                            orders automatically.
                                        </p>
                                    </div>
                                    <input
                                        type="checkbox"
                                        checked={Boolean(
                                            dispatchSettings.auto_dispatch_enabled,
                                        )}
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'auto_dispatch_enabled',
                                                e.target.checked,
                                            )
                                        }
                                        className="h-5 w-5"
                                    />
                                </div>

                                <div className="flex items-center justify-between rounded-xl border border-tride-border p-4">
                                    <div>
                                        <p className="text-sm font-medium text-tride-text">
                                            Surge Enabled
                                        </p>
                                        <p className="text-xs text-tride-text-muted">
                                            Enable surge multiplier logic.
                                        </p>
                                    </div>
                                    <input
                                        type="checkbox"
                                        checked={Boolean(
                                            dispatchSettings.surge_enabled,
                                        )}
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'surge_enabled',
                                                e.target.checked,
                                            )
                                        }
                                        className="h-5 w-5"
                                    />
                                </div>

                                <div className="flex items-center justify-between rounded-xl border border-red-500/30 bg-red-500/5 p-4">
                                    <div>
                                        <p className="text-sm font-medium text-red-400">
                                            Emergency Stop
                                        </p>
                                        <p className="text-xs text-tride-text-muted">
                                            Stop all auto-dispatch activity
                                            immediately.
                                        </p>
                                    </div>
                                    <input
                                        type="checkbox"
                                        checked={Boolean(
                                            dispatchSettings.emergency_stop,
                                        )}
                                        onChange={(e) =>
                                            updateDispatchSetting(
                                                'emergency_stop',
                                                e.target.checked,
                                            )
                                        }
                                        className="h-5 w-5"
                                    />
                                </div>
                            </div>
                        )}
                        <div className="mt-6 rounded-3xl border border-tride-border bg-tride-card p-6">
                            <div className="mb-6 flex items-center justify-between">
                                <div>
                                    <h3 className="text-lg font-semibold text-tride-text">
                                        Platform Commission Settings
                                    </h3>
                                    <p className="text-sm text-tride-text-muted">
                                        Controls T-Ride share and driver payout.
                                    </p>
                                </div>
                                <Button
                                    size="sm"
                                    onClick={saveCommissionSettings}
                                    disabled={
                                        savingCommissions ||
                                        commissionSettings.length === 0
                                    }
                                >
                                    {savingCommissions
                                        ? 'Saving...'
                                        : 'Save Commission'}
                                </Button>
                            </div>

                            <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                                {commissionSettings.map((item: any) => (
                                    <div
                                        key={item.service_type}
                                        className="rounded-xl border border-tride-border p-4"
                                    >
                                        <label className="text-sm font-medium text-tride-text capitalize">
                                            {item.service_type} Commission %
                                        </label>
                                        <Input
                                            type="number"
                                            value={
                                                item.commission_percent ?? ''
                                            }
                                            onChange={(e) =>
                                                updateCommissionSetting(
                                                    item.service_type,
                                                    Number(e.target.value),
                                                )
                                            }
                                        />
                                        <p className="mt-2 text-xs text-tride-text-muted">
                                            Driver gets{' '}
                                            {100 -
                                                Number(
                                                    item.commission_percent ||
                                                        0,
                                                )}
                                            %
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                )}

                {activeTab === 'Demand Heatmap' && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                            <h3 className="mb-1 text-lg font-semibold text-tride-text">
                                Demand Heatmap
                            </h3>
                            <p className="mb-6 text-sm text-tride-text-muted">
                                Real-time demand intensity across service zones
                            </p>
                            <div className="h-[350px] overflow-hidden rounded-2xl">
                                <GoogleMap
                                    mapContainerStyle={{
                                        width: '100%',
                                        height: '350px',
                                    }}
                                    center={{ lat: 41.2565, lng: -95.9345 }}
                                    zoom={11}
                                    options={{
                                        streetViewControl: false,
                                        mapTypeControl: false,
                                        fullscreenControl: false,
                                    }}
                                >
                                    {dispatchZones.map((zone: any) => (
                                        <Circle
                                            key={`heat-zone-${zone.id}`}
                                            center={{
                                                lat: Number(zone.center_lat),
                                                lng: Number(zone.center_lng),
                                            }}
                                            radius={Number(zone.radius_meters)}
                                            options={{
                                                fillColor:
                                                    zone.heat_level === 'high'
                                                        ? '#ef4444'
                                                        : zone.heat_level ===
                                                            'medium'
                                                          ? '#f59e0b'
                                                          : '#22c55e',
                                                fillOpacity:
                                                    zone.heat_level === 'high'
                                                        ? 0.22
                                                        : zone.heat_level ===
                                                            'medium'
                                                          ? 0.16
                                                          : 0.1,
                                                strokeColor:
                                                    zone.heat_level === 'high'
                                                        ? '#ef4444'
                                                        : zone.heat_level ===
                                                            'medium'
                                                          ? '#f59e0b'
                                                          : '#22c55e',
                                                strokeOpacity: 0.7,
                                                strokeWeight: 2,
                                            }}
                                        />
                                    ))}
                                </GoogleMap>
                            </div>
                        </div>
                        <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                            <h3 className="mb-6 text-lg font-semibold text-tride-text">
                                Hot Zones (Live)
                            </h3>
                            <div className="space-y-3">
                                {dispatchZones.length === 0 && (
                                    <div className="rounded-2xl border border-tride-border p-4 text-tride-text-muted">
                                        No dispatch zones found.
                                    </div>
                                )}
                                {dispatchZones.map((z: any) => (
                                    <div
                                        key={z.id}
                                        className={`rounded-2xl border p-4 ${
                                            z.heat_level === 'high'
                                                ? 'border-red-500/30 bg-red-500/5'
                                                : z.heat_level === 'medium'
                                                  ? 'border-orange-500/20 bg-orange-500/5'
                                                  : 'border-emerald-500/20 bg-emerald-500/5'
                                        }`}
                                    >
                                        <div className="flex items-start justify-between">
                                            <div>
                                                <h4 className="font-semibold text-tride-text">
                                                    {z.name}
                                                </h4>
                                                <p className="text-xs text-tride-text-muted">
                                                    {z.heat_level} demand ·{' '}
                                                    {z.pending_orders_count}{' '}
                                                    orders · {z.drivers_count}{' '}
                                                    drivers
                                                </p>
                                            </div>
                                            <span
                                                className={`rounded-full px-2 py-0.5 text-xs font-bold ${
                                                    z.heat_level === 'high'
                                                        ? 'bg-red-500 text-white'
                                                        : z.heat_level ===
                                                            'medium'
                                                          ? 'bg-orange-500 text-white'
                                                          : 'bg-emerald-500 text-white'
                                                }`}
                                            >
                                                {z.heat_level}
                                            </span>
                                        </div>
                                        <p className="mt-1 text-xs font-medium text-orange-400">
                                            Radius: {z.radius_meters}m · Surge{' '}
                                            {z.surge_multiplier}x · Score{' '}
                                            {z.heat_score}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                )}

                {activeTab === 'Assignment History' && (
                    <div className="rounded-3xl border border-tride-border bg-tride-card p-6">
                        <div className="mb-6 flex items-center justify-between">
                            <h3 className="text-lg font-semibold text-tride-text">
                                Assignment History
                            </h3>
                            <div className="relative">
                                <Search
                                    size={16}
                                    className="absolute top-1/2 left-3 -translate-y-1/2 text-tride-text-muted"
                                />
                                <Input
                                    placeholder="Search history..."
                                    className="w-64 pl-9"
                                />
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-tride-hover/50 text-xs text-tride-text-muted uppercase">
                                    <tr>
                                        <th className="rounded-l-xl px-4 py-3">
                                            Order
                                        </th>
                                        <th className="px-4 py-3">Driver</th>
                                        <th className="px-4 py-3">Method</th>
                                        <th className="px-4 py-3">
                                            Match Time
                                        </th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="rounded-r-xl px-4 py-3">
                                            Date
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {[
                                        {
                                            order: 'RID-7990',
                                            driver: 'Ali K.',
                                            method: 'AI Auto',
                                            time: '1.2s',
                                            status: 'Completed',
                                            date: 'Feb 13, 2:30 PM',
                                        },
                                        {
                                            order: 'DEL-7989',
                                            driver: 'Sara M.',
                                            method: 'AI Auto',
                                            time: '0.8s',
                                            status: 'Completed',
                                            date: 'Feb 13, 2:15 PM',
                                        },
                                        {
                                            order: 'PKG-7988',
                                            driver: 'Omar R.',
                                            method: 'Manual',
                                            time: '5 min',
                                            status: 'Completed',
                                            date: 'Feb 13, 1:45 PM',
                                        },
                                        {
                                            order: 'RID-7987',
                                            driver: 'Zain A.',
                                            method: 'AI Auto',
                                            time: '2.1s',
                                            status: 'Cancelled',
                                            date: 'Feb 13, 1:20 PM',
                                        },
                                        {
                                            order: 'DEL-7986',
                                            driver: 'Hina P.',
                                            method: 'Broadcast',
                                            time: '45s',
                                            status: 'Completed',
                                            date: 'Feb 13, 12:50 PM',
                                        },
                                    ].map((h, i) => (
                                        <tr
                                            key={i}
                                            className="border-b border-tride-border/50 transition-colors last:border-0 hover:bg-tride-hover/30"
                                        >
                                            <td className="px-4 py-4 font-mono font-medium text-tride-text">
                                                {h.order}
                                            </td>
                                            <td className="px-4 py-4 text-tride-text">
                                                {h.driver}
                                            </td>
                                            <td className="px-4 py-4">
                                                <span
                                                    className={`rounded px-2 py-0.5 text-xs font-medium ${h.method === 'AI Auto' ? 'bg-blue-500/10 text-blue-400' : h.method === 'Manual' ? 'bg-orange-500/10 text-orange-400' : 'bg-purple-500/10 text-purple-400'}`}
                                                >
                                                    {h.method}
                                                </span>
                                            </td>
                                            <td className="px-4 py-4 font-mono text-tride-text-muted">
                                                {h.time}
                                            </td>
                                            <td className="px-4 py-4">
                                                <span
                                                    className={`rounded-full px-2 py-0.5 text-[10px] font-bold ${h.status === 'Completed' ? 'bg-green-500/10 text-green-500' : 'bg-red-500/10 text-red-400'}`}
                                                >
                                                    {h.status}
                                                </span>
                                            </td>
                                            <td className="px-4 py-4 text-tride-text-muted">
                                                {h.date}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </div>

            {/* Manual Booking Driver Assignment Modal */}
            <Modal
                isOpen={isManualDriverModalOpen}
                onClose={closeManualDriverAssignment}
                title="Assign Manual Booking"
                description={
                    manualDriverBooking
                        ? `Driver assignment for ${manualDriverBooking.booking_id}`
                        : 'Manual booking driver assignment'
                }
                icon={<Car size={20} />}
                size="lg"
                footer={
                    <>
                        <ModalButton
                            variant="secondary"
                            onClick={closeManualDriverAssignment}
                            disabled={isAssigningManualDriver}
                        >
                            Cancel
                        </ModalButton>

                        {manualAssignmentTab === 'direct' ? (
                            <ModalButton
                                variant="primary"
                                onClick={assignManualBookingDriver}
                                isLoading={isAssigningManualDriver}
                                disabled={
                                    !manualDriverBooking ||
                                    (manualDriverMode === 'registered'
                                        ? !manualDriverId
                                        : !selectedExternalDriverId &&
                                          (!showOneOffExternalDriver ||
                                              !externalDriverName.trim() ||
                                              !externalDriverPhone.trim()))
                                }
                            >
                                Assign & Send
                            </ModalButton>
                        ) : (
                            <ModalButton
                                variant="primary"
                                onClick={previewManualBookingBroadcast}
                                isLoading={broadcastPreviewLoading}
                                disabled={
                                    !manualDriverBooking ||
                                    (!broadcastIncludeRegistered &&
                                        !broadcastIncludeExternal)
                                }
                            >
                                Review Recipients
                            </ModalButton>
                        )}
                    </>
                }
            >
                {manualDriverBooking && (
                    <div className="space-y-5">
                        {manualDriverError && (
                            <ModalError>{manualDriverError}</ModalError>
                        )}

                        <div className="rounded-2xl border border-tride-border bg-tride-hover/40 p-4">
                            <div className="font-semibold text-tride-text">
                                {manualDriverBooking.booking_id}
                            </div>

                            <div className="mt-1 text-sm text-tride-text-muted">
                                {manualDriverBooking.pickup_address || '—'}
                                {' → '}
                                {manualDriverBooking.dropoff_address || '—'}
                            </div>

                            <div className="mt-3 flex flex-wrap gap-4 text-xs text-tride-text-muted">
                                <span>
                                    Driver Pay:{' '}
                                    {manualDriverBooking.driver_pay != null
                                        ? `$${Number(manualDriverBooking.driver_pay).toFixed(2)}`
                                        : '—'}
                                </span>

                                <span>
                                    Scheduled:{' '}
                                    {formatManualBookingWallClock(
                                        manualDriverBooking.scheduled_at,
                                        manualDriverBooking.timezone,
                                    )}
                                </span>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-2 rounded-xl border border-tride-border bg-tride-hover/50 p-1">
                            <button
                                type="button"
                                onClick={() => {
                                    setManualAssignmentTab('direct');
                                    setManualDriverError('');
                                }}
                                disabled={
                                    isAssigningManualDriver ||
                                    broadcastPreviewLoading
                                }
                                className={`rounded-lg px-3 py-2.5 text-sm font-semibold transition ${
                                    manualAssignmentTab === 'direct'
                                        ? 'bg-tride-yellow text-black'
                                        : 'text-tride-text-muted hover:text-tride-text'
                                }`}
                            >
                                Direct Assignment
                            </button>

                            <button
                                type="button"
                                onClick={() => {
                                    setManualAssignmentTab('broadcast');
                                    setManualDriverError('');

                                    // Load the complete driver pool immediately.
                                    // City/state remain recommendation filters,
                                    // never a requirement to display the list.
                                    setTimeout(() => {
                                        void previewManualBookingBroadcast();
                                    }, 0);
                                }}
                                disabled={
                                    isAssigningManualDriver ||
                                    broadcastPreviewLoading
                                }
                                className={`rounded-lg px-3 py-2.5 text-sm font-semibold transition ${
                                    manualAssignmentTab === 'broadcast'
                                        ? 'bg-tride-yellow text-black'
                                        : 'text-tride-text-muted hover:text-tride-text'
                                }`}
                            >
                                Broadcast
                            </button>
                        </div>

                        {manualAssignmentTab === 'direct' ? (
                            <>
                        <div className="grid grid-cols-2 gap-2 rounded-xl bg-tride-hover/50 p-1">
                            <button
                                type="button"
                                onClick={() => {
                                    setManualDriverMode('registered');
                                    setManualDriverError('');
                                }}
                                disabled={isAssigningManualDriver}
                                className={`rounded-lg px-3 py-2.5 text-sm font-semibold transition ${
                                    manualDriverMode === 'registered'
                                        ? 'bg-tride-yellow text-black'
                                        : 'text-tride-text-muted hover:text-tride-text'
                                }`}
                            >
                                T-Ride Active Driver
                            </button>

                            <button
                                type="button"
                                onClick={() => {
                                    setManualDriverMode('external');
                                    setManualDriverError('');

                                    if (!externalDriverRegistryLoaded) {
                                        void loadExternalDriverRegistry();
                                    }
                                }}
                                disabled={isAssigningManualDriver}
                                className={`rounded-lg px-3 py-2.5 text-sm font-semibold transition ${
                                    manualDriverMode === 'external'
                                        ? 'bg-tride-yellow text-black'
                                        : 'text-tride-text-muted hover:text-tride-text'
                                }`}
                            >
                                External Driver
                            </button>
                        </div>

                        {manualDriverMode === 'registered' ? (
                            <div>
                                <label className="mb-2 block text-sm font-semibold text-tride-text">
                                    Active T-Ride Driver
                                </label>

                                <select
                                    value={manualDriverId}
                                    onChange={(e) =>
                                        setManualDriverId(e.target.value)
                                    }
                                    disabled={isAssigningManualDriver}
                                    className="w-full rounded-xl border border-tride-border bg-tride-card px-4 py-3 text-sm text-tride-text outline-none focus:border-tride-yellow disabled:opacity-60"
                                >
                                    <option value="">Select driver...</option>

                                    {availableDrivers.map((driver) => (
                                        <option
                                            key={driver.id}
                                            value={driver.id}
                                        >
                                            {driver.name}
                                            {driver.phone
                                                ? ` — ${driver.phone}`
                                                : ''}
                                            {driver.vehicle_type
                                                ? ` — ${driver.vehicle_type}`
                                                : ''}
                                        </option>
                                    ))}
                                </select>

                                {availableDrivers.length === 0 && (
                                    <p className="mt-2 text-xs text-amber-400">
                                        No active T-Ride drivers are currently
                                        available.
                                    </p>
                                )}
                            </div>
                        ) : (
                            <div className="space-y-4">
                                <div>
                                    <div className="mb-2 flex items-center justify-between gap-3">
                                        <label className="block text-sm font-semibold text-tride-text">
                                            Registered External Drivers
                                        </label>

                                        <button
                                            type="button"
                                            onClick={() =>
                                                void loadExternalDriverRegistry()
                                            }
                                            disabled={
                                                externalDriverRegistryLoading
                                            }
                                            className="text-xs font-semibold text-tride-yellow hover:underline disabled:opacity-50"
                                        >
                                            {externalDriverRegistryLoading
                                                ? 'Loading...'
                                                : externalDriverRegistryLoaded
                                                  ? 'Refresh'
                                                  : 'Load Drivers'}
                                        </button>
                                    </div>

                                    {!externalDriverRegistryLoaded &&
                                        !externalDriverRegistryLoading && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    void loadExternalDriverRegistry()
                                                }
                                                className="w-full rounded-xl border border-tride-yellow/30 bg-tride-yellow/5 px-4 py-4 text-sm font-semibold text-tride-yellow"
                                            >
                                                Show Registered External Drivers
                                            </button>
                                        )}

                                    {externalDriverRegistryLoading && (
                                        <div className="rounded-xl border border-tride-border p-4 text-center text-sm text-tride-text-muted">
                                            Loading registered external drivers...
                                        </div>
                                    )}

                                    {externalDriverRegistryLoaded && (
                                        <div className="space-y-3">
                                            <Input
                                                value={externalDriverSearch}
                                                onChange={(e) =>
                                                    setExternalDriverSearch(
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Search external driver..."
                                            />

                                            <div className="max-h-64 space-y-2 overflow-y-auto pr-1">
                                                {externalDriverRegistry
                                                    .filter((driver) => {
                                                        const q =
                                                            externalDriverSearch
                                                                .trim()
                                                                .toLowerCase();

                                                        if (!q) return true;

                                                        return [
                                                            driver.name,
                                                            driver.city,
                                                            driver.state,
                                                            driver.phone,
                                                            driver.email,
                                                        ]
                                                            .filter(Boolean)
                                                            .some((value) =>
                                                                String(value)
                                                                    .toLowerCase()
                                                                    .includes(q),
                                                            );
                                                    })
                                                    .map((driver) => {
                                                        const id =
                                                            driver.external_driver_id ??
                                                            driver.id;

                                                        const selected =
                                                            selectedExternalDriverId ===
                                                            Number(id);

                                                        return (
                                                            <button
                                                                key={driver.key}
                                                                type="button"
                                                                onClick={() => {
                                                                    setSelectedExternalDriverId(
                                                                        Number(
                                                                            id,
                                                                        ),
                                                                    );
                                                                    setShowOneOffExternalDriver(
                                                                        false,
                                                                    );
                                                                    setManualDriverError(
                                                                        '',
                                                                    );
                                                                }}
                                                                className={`w-full rounded-xl border p-3 text-left transition ${
                                                                    selected
                                                                        ? 'border-tride-yellow bg-tride-yellow/10'
                                                                        : 'border-tride-border bg-tride-card hover:border-tride-yellow/40'
                                                                }`}
                                                            >
                                                                <div className="flex items-start gap-3">
                                                                    <div
                                                                        className={`mt-1 h-4 w-4 shrink-0 rounded-full border ${
                                                                            selected
                                                                                ? 'border-4 border-tride-yellow'
                                                                                : 'border-tride-border'
                                                                        }`}
                                                                    />

                                                                    <div className="min-w-0 flex-1">
                                                                        <div className="font-semibold text-tride-text">
                                                                            {
                                                                                driver.name
                                                                            }
                                                                        </div>

                                                                        <div className="mt-1 text-xs text-tride-text-muted">
                                                                            {driver.city ||
                                                                                'Location not completed'}
                                                                            {driver.state
                                                                                ? `, ${driver.state}`
                                                                                : ''}
                                                                        </div>

                                                                        <div className="mt-2 flex flex-wrap gap-3 text-[11px] text-tride-text-muted">
                                                                            <span>
                                                                                SMS:{' '}
                                                                                {driver.sms_available
                                                                                    ? 'Yes'
                                                                                    : 'No'}
                                                                            </span>
                                                                            <span>
                                                                                Email:{' '}
                                                                                {driver.email_available
                                                                                    ? 'Yes'
                                                                                    : 'No'}
                                                                            </span>
                                                                            <span>
                                                                                Profile:{' '}
                                                                                {driver.profile_complete
                                                                                    ? 'Complete'
                                                                                    : 'Incomplete'}
                                                                            </span>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </button>
                                                        );
                                                    })}

                                                {externalDriverRegistry.length ===
                                                    0 && (
                                                    <div className="rounded-xl border border-tride-border p-4 text-center text-sm text-tride-text-muted">
                                                        No registered external drivers found.
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    )}
                                </div>

                                <div className="rounded-xl border border-tride-border bg-tride-hover/30 p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <div className="text-sm font-semibold text-tride-text">
                                                Driver not listed?
                                            </div>
                                            <div className="mt-1 text-xs text-tride-text-muted">
                                                Register the driver first, or use a one-off assignment when necessary.
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap gap-2">
                                            <a
                                                href="/become-a-driver"
                                                target="_blank"
                                                rel="noreferrer"
                                                className="rounded-lg bg-tride-yellow px-3 py-2 text-xs font-semibold text-black"
                                            >
                                                Become a Driver
                                            </a>

                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setShowOneOffExternalDriver(
                                                        (current) => !current,
                                                    );
                                                    setSelectedExternalDriverId(
                                                        null,
                                                    );
                                                    setManualDriverError('');
                                                }}
                                                className="rounded-lg border border-tride-border px-3 py-2 text-xs font-semibold text-tride-text"
                                            >
                                                {showOneOffExternalDriver
                                                    ? 'Hide One-Off Form'
                                                    : 'One-Off External Driver'}
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                {showOneOffExternalDriver && (
                                    <div className="space-y-4 rounded-xl border border-tride-border p-4">
                                        <div>
                                            <label className="mb-2 block text-sm font-semibold text-tride-text">
                                                Driver Name *
                                            </label>
                                            <Input
                                                value={externalDriverName}
                                                onChange={(e) =>
                                                    setExternalDriverName(
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Full name"
                                                disabled={
                                                    isAssigningManualDriver
                                                }
                                            />
                                        </div>

                                        <div>
                                            <label className="mb-2 block text-sm font-semibold text-tride-text">
                                                Phone *
                                            </label>
                                            <Input
                                                value={externalDriverPhone}
                                                onChange={(e) =>
                                                    setExternalDriverPhone(
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="+1..."
                                                disabled={
                                                    isAssigningManualDriver
                                                }
                                            />
                                        </div>

                                        <div>
                                            <label className="mb-2 block text-sm font-semibold text-tride-text">
                                                Email
                                            </label>
                                            <Input
                                                type="email"
                                                value={externalDriverEmail}
                                                onChange={(e) =>
                                                    setExternalDriverEmail(
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="driver@example.com"
                                                disabled={
                                                    isAssigningManualDriver
                                                }
                                            />
                                        </div>
                                    </div>
                                )}

                                <p className="text-xs text-tride-text-muted">
                                    Selecting a registered external driver reuses
                                    the existing driver profile. Assignment-time
                                    contact details are preserved on the booking.
                                </p>
                            </div>
                        )}
                            </>
                        ) : (
                            <div className="space-y-4">
                                <div className="rounded-xl border border-tride-border bg-tride-hover/30 p-4">
                                    <div className="mb-3 text-sm font-semibold text-tride-text">
                                        Driver Sources
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="flex cursor-pointer items-center gap-3 rounded-xl border border-tride-border bg-tride-card p-3">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    broadcastIncludeRegistered
                                                }
                                                onChange={(e) => {
                                                    setBroadcastIncludeRegistered(
                                                        e.target.checked,
                                                    );
                                                    // Keep the current list visible.
                                                    // Review Recipients refreshes recommendations.
                                                }}
                                                disabled={
                                                    broadcastPreviewLoading
                                                }
                                            />
                                            <span>
                                                <span className="block text-sm font-semibold text-tride-text">
                                                    Registered T-Ride Drivers
                                                </span>
                                                <span className="block text-xs text-tride-text-muted">
                                                    Scheduled driver pool
                                                </span>
                                            </span>
                                        </label>

                                        <label className="flex cursor-pointer items-center gap-3 rounded-xl border border-tride-border bg-tride-card p-3">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    broadcastIncludeExternal
                                                }
                                                onChange={(e) => {
                                                    setBroadcastIncludeExternal(
                                                        e.target.checked,
                                                    );
                                                    // Keep the current list visible.
                                                    // Review Recipients refreshes recommendations.
                                                }}
                                                disabled={
                                                    broadcastPreviewLoading
                                                }
                                            />
                                            <span>
                                                <span className="block text-sm font-semibold text-tride-text">
                                                    External Drivers
                                                </span>
                                                <span className="block text-xs text-tride-text-muted">
                                                    Registered partner pool
                                                </span>
                                            </span>
                                        </label>
                                    </div>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label className="mb-2 block text-xs font-semibold text-tride-text">
                                            City
                                        </label>
                                        <Input
                                            value={broadcastCity}
                                            onChange={(e) => {
                                                setBroadcastCity(
                                                    e.target.value,
                                                );
                                                // Keep the current list visible.
                                                // Review Recipients refreshes recommendations.
                                            }}
                                            placeholder="e.g. Denton"
                                            disabled={
                                                broadcastPreviewLoading
                                            }
                                        />
                                    </div>

                                    <div>
                                        <label className="mb-2 block text-xs font-semibold text-tride-text">
                                            State
                                        </label>
                                        <Input
                                            value={broadcastState}
                                            onChange={(e) => {
                                                setBroadcastState(
                                                    e.target.value,
                                                );
                                                // Keep the current list visible.
                                                // Review Recipients refreshes recommendations.
                                            }}
                                            placeholder="e.g. TX or Texas"
                                            disabled={
                                                broadcastPreviewLoading
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="rounded-xl border border-amber-500/20 bg-amber-500/5 p-3 text-xs text-amber-300">
                                    Location is a recommendation only. Registered
                                    driver state data is not yet reliable enough
                                    to automatically exclude drivers.
                                </div>

                                {broadcastPreviewLoading &&
                                    broadcastRecipients.length === 0 && (
                                        <div className="rounded-xl border border-tride-border p-5 text-center text-sm text-tride-text-muted">
                                            Loading available drivers...
                                        </div>
                                    )}

                                {(broadcastPreviewLoaded ||
                                    broadcastRecipients.length > 0) && (
                                    <>
                                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                            <div className="rounded-xl border border-tride-border p-3">
                                                <div className="text-lg font-bold text-tride-text">
                                                    {broadcastPreviewSummary?.total ??
                                                        broadcastRecipients.length}
                                                </div>
                                                <div className="text-[10px] uppercase text-tride-text-muted">
                                                    Available
                                                </div>
                                            </div>

                                            <div className="rounded-xl border border-tride-border p-3">
                                                <div className="text-lg font-bold text-tride-text">
                                                    {broadcastPreviewSummary?.contactable ??
                                                        0}
                                                </div>
                                                <div className="text-[10px] uppercase text-tride-text-muted">
                                                    Contactable
                                                </div>
                                            </div>

                                            <div className="rounded-xl border border-tride-border p-3">
                                                <div className="text-lg font-bold text-tride-text">
                                                    {broadcastPreviewSummary?.locality_matches ??
                                                        0}
                                                </div>
                                                <div className="text-[10px] uppercase text-tride-text-muted">
                                                    Recommended
                                                </div>
                                            </div>

                                            <div className="rounded-xl border border-tride-yellow/30 p-3">
                                                <div className="text-lg font-bold text-tride-yellow">
                                                    {
                                                        selectedBroadcastRecipients.length
                                                    }
                                                </div>
                                                <div className="text-[10px] uppercase text-tride-text-muted">
                                                    Selected
                                                </div>
                                            </div>
                                        </div>

                                        <Input
                                            value={broadcastSearch}
                                            onChange={(e) =>
                                                setBroadcastSearch(
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Search driver name, city, state..."
                                        />

                                        <div className="max-h-72 space-y-2 overflow-y-auto pr-1">
                                            {broadcastRecipients
                                                .filter((recipient) => {
                                                    const q =
                                                        broadcastSearch
                                                            .trim()
                                                            .toLowerCase();

                                                    if (!q) return true;

                                                    return [
                                                        recipient.name,
                                                        recipient.city,
                                                        recipient.state,
                                                        recipient.phone,
                                                        recipient.email,
                                                    ]
                                                        .filter(Boolean)
                                                        .some((value) =>
                                                            String(value)
                                                                .toLowerCase()
                                                                .includes(q),
                                                        );
                                                })
                                                .sort((a, b) => {
                                                    if (
                                                        a.locality_match !==
                                                        b.locality_match
                                                    ) {
                                                        return a.locality_match
                                                            ? -1
                                                            : 1;
                                                    }

                                                    return a.name.localeCompare(
                                                        b.name,
                                                    );
                                                })
                                                .map((recipient) => {
                                                    const selected =
                                                        selectedBroadcastRecipients.includes(
                                                            recipient.key,
                                                        );

                                                    return (
                                                        <label
                                                            key={
                                                                recipient.key
                                                            }
                                                            className={`flex cursor-pointer gap-3 rounded-xl border p-3 ${
                                                                recipient.locality_match
                                                                    ? 'border-tride-yellow/40 bg-tride-yellow/5'
                                                                    : 'border-tride-border bg-tride-card'
                                                            } ${
                                                                !recipient.contactable
                                                                    ? 'opacity-50'
                                                                    : ''
                                                            }`}
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                className="mt-1"
                                                                checked={
                                                                    selected
                                                                }
                                                                disabled={
                                                                    !recipient.contactable
                                                                }
                                                                onChange={() => {
                                                                    setSelectedBroadcastRecipients(
                                                                        (
                                                                            current,
                                                                        ) =>
                                                                            selected
                                                                                ? current.filter(
                                                                                      (
                                                                                          key,
                                                                                      ) =>
                                                                                          key !==
                                                                                          recipient.key,
                                                                                  )
                                                                                : [
                                                                                      ...current,
                                                                                      recipient.key,
                                                                                  ],
                                                                    );
                                                                }}
                                                            />

                                                            <div className="min-w-0 flex-1">
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <span className="font-semibold text-tride-text">
                                                                        {
                                                                            recipient.name
                                                                        }
                                                                    </span>

                                                                    <span className="rounded-full bg-tride-hover px-2 py-0.5 text-[10px] uppercase text-tride-text-muted">
                                                                        {
                                                                            recipient.source
                                                                        }
                                                                    </span>

                                                                    {recipient.locality_match && (
                                                                        <span className="rounded-full bg-tride-yellow px-2 py-0.5 text-[10px] font-bold text-black">
                                                                            Recommended
                                                                        </span>
                                                                    )}
                                                                </div>

                                                                <div className="mt-1 text-xs text-tride-text-muted">
                                                                    {recipient.city ||
                                                                        'Unknown city'}
                                                                    {recipient.state
                                                                        ? `, ${recipient.state}`
                                                                        : ''}
                                                                </div>

                                                                <div className="mt-1 flex flex-wrap gap-3 text-[11px] text-tride-text-muted">
                                                                    <span>
                                                                        SMS:{' '}
                                                                        {recipient.sms_available
                                                                            ? 'Yes'
                                                                            : 'No'}
                                                                    </span>
                                                                    <span>
                                                                        Email:{' '}
                                                                        {recipient.email_available
                                                                            ? 'Yes'
                                                                            : 'No'}
                                                                    </span>
                                                                    {recipient.source ===
                                                                        'external' && (
                                                                        <span>
                                                                            Profile:{' '}
                                                                            {recipient.profile_complete
                                                                                ? 'Complete'
                                                                                : 'Incomplete'}
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </label>
                                                    );
                                                })}

                                            {broadcastRecipients.length ===
                                                0 && (
                                                <div className="rounded-xl border border-tride-border p-5 text-center text-sm text-tride-text-muted">
                                                    No recipients found.
                                                </div>
                                            )}
                                        </div>

                                        <div className="rounded-xl border border-tride-border bg-tride-hover/30 p-3 text-xs text-tride-text-muted">
                                            Preview only. Nothing has been sent.
                                            The selected recipients will be used
                                            by the Broadcast send step after
                                            review.
                                        </div>
                                    </>
                                )}
                            </div>
                        )}
                    </div>
                )}
            </Modal>

            {/* Manual Booking Approval Modal */}
            <Modal
                isOpen={isApprovalModalOpen}
                onClose={closeManualBookingApproval}
                title="Review & Approve Manual Booking"
                description={
                    approvalBooking
                        ? `Final administrative review for ${approvalBooking.booking_id}`
                        : 'Final administrative review'
                }
                icon={<Shield size={20} />}
                size="lg"
                footer={
                    <>
                        <ModalButton
                            variant="secondary"
                            onClick={closeManualBookingApproval}
                            disabled={isApprovingBooking}
                        >
                            Cancel
                        </ModalButton>

                        <ModalButton
                            variant="primary"
                            onClick={approveManualBooking}
                            isLoading={isApprovingBooking}
                            disabled={
                                !approvalBooking ||
                                !approvalDriverPay ||
                                Number(approvalDriverPay) <= 0
                            }
                        >
                            {approvalBooking
                                ? `Approve & Post $${(
                                      Number(approvalDriverPay || 0) +
                                      Number(approvalBooking.wait_amount || 0)
                                  ).toFixed(2)}`
                                : 'Confirm Approval'}
                        </ModalButton>
                    </>
                }
            >
                {approvalBooking && (
                    <div className="space-y-5">
                        {approvalError && (
                            <ModalError>{approvalError}</ModalError>
                        )}

                        <div className="rounded-2xl border border-tride-border bg-tride-hover/40 p-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p className="text-xs text-tride-text-muted">
                                        Booking
                                    </p>
                                    <p className="font-bold text-tride-text">
                                        {approvalBooking.booking_id}
                                    </p>
                                </div>

                                <span className="rounded-full border border-amber-500/30 bg-amber-500/15 px-2.5 py-1 text-[10px] font-bold text-amber-400 uppercase">
                                    Pending Admin Approval
                                </span>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div className="rounded-xl border border-tride-border p-4">
                                <p className="mb-1 text-xs text-tride-text-muted">
                                    Driver
                                </p>
                                <p className="font-semibold text-tride-text">
                                    {approvalBooking.driver?.name ||
                                        approvalBooking.external_driver_name ||
                                        'Unknown'}
                                </p>
                                <p className="mt-1 text-xs text-tride-text-muted">
                                    {approvalBooking.assigned_driver_id
                                        ? 'Registered T-Ride driver'
                                        : 'External driver'}
                                </p>
                            </div>

                            <div className="rounded-xl border border-tride-border p-4">
                                <p className="mb-1 text-xs text-tride-text-muted">
                                    Completed
                                </p>
                                <p className="font-semibold text-tride-text">
                                    {formatManualBookingInstant(
                                        approvalBooking.completed_at,
                                        approvalBooking.timezone,
                                    )}
                                </p>
                            </div>
                        </div>

                        <div className="space-y-2 rounded-xl border border-tride-border p-4">
                            <p className="text-xs text-tride-text-muted">
                                Route
                            </p>
                            <p className="text-sm text-tride-text">
                                <span className="font-semibold">Pickup:</span>{' '}
                                {approvalBooking.pickup_address || '—'}
                            </p>
                            <p className="text-sm text-tride-text">
                                <span className="font-semibold">
                                    Destination:
                                </span>{' '}
                                {approvalBooking.dropoff_address || '—'}
                            </p>
                        </div>

                        <div>
                            <label className="mb-2 block text-sm font-semibold text-tride-text">
                                Base Driver Pay
                            </label>

                            <Input
                                type="number"
                                min="0.01"
                                step="0.01"
                                value={approvalDriverPay}
                                onChange={(e) =>
                                    setApprovalDriverPay(e.target.value)
                                }
                                disabled={isApprovingBooking}
                            />

                            <p className="mt-2 text-xs text-tride-text-muted">
                                Adjust the base driver compensation if needed.
                                Server-calculated wait charges are added
                                separately.
                            </p>

                            <div className="mt-4 space-y-3 rounded-2xl border border-tride-border bg-tride-hover/40 p-4">
                                <div className="flex items-center justify-between gap-4 text-sm">
                                    <span className="text-tride-text-muted">
                                        Base Driver Pay
                                    </span>
                                    <span className="font-semibold text-tride-text">
                                        $
                                        {Number(approvalDriverPay || 0).toFixed(
                                            2,
                                        )}
                                    </span>
                                </div>

                                <div className="flex items-center justify-between gap-4 text-sm">
                                    <span className="text-tride-text-muted">
                                        Wait Time
                                    </span>
                                    <span className="font-semibold text-tride-text">
                                        {approvalBooking.wait_duration_seconds !=
                                        null
                                            ? `${Math.floor(Number(approvalBooking.wait_duration_seconds) / 60)}m ${Number(approvalBooking.wait_duration_seconds) % 60}s`
                                            : '—'}
                                    </span>
                                </div>

                                <div className="flex items-center justify-between gap-4 text-sm">
                                    <span className="text-tride-text-muted">
                                        Wait Rate
                                    </span>
                                    <span className="font-semibold text-tride-text">
                                        {approvalBooking.wait_rate != null
                                            ? `$${Number(approvalBooking.wait_rate).toFixed(2)}/hr`
                                            : '—'}
                                    </span>
                                </div>

                                <div className="flex items-center justify-between gap-4 text-sm">
                                    <span className="text-tride-text-muted">
                                        Wait Charge
                                    </span>
                                    <span className="font-semibold text-tride-text">
                                        {approvalBooking.wait_amount != null
                                            ? `$${Number(approvalBooking.wait_amount).toFixed(2)}`
                                            : '$0.00'}
                                    </span>
                                </div>

                                <div className="flex items-center justify-between gap-4 border-t border-tride-border pt-3">
                                    <span className="font-bold text-tride-text">
                                        Final Driver Pay
                                    </span>

                                    <span className="text-lg font-bold text-tride-text">
                                        $
                                        {(
                                            Number(approvalDriverPay || 0) +
                                            Number(
                                                approvalBooking.wait_amount ||
                                                    0,
                                            )
                                        ).toFixed(2)}
                                    </span>
                                </div>
                            </div>

                            <p className="mt-3 text-xs text-tride-text-muted">
                                {approvalBooking.assigned_driver_id
                                    ? "Approval will post the final driver pay shown above to the registered driver's T-Ride wallet."
                                    : 'External driver: approval will mark the final driver pay shown above as payable. No T-Ride wallet earning will be created.'}
                            </p>
                        </div>

                        <div>
                            <label className="mb-2 block text-sm font-semibold text-tride-text">
                                Admin Review Notes
                            </label>

                            <textarea
                                value={approvalNotes}
                                onChange={(e) =>
                                    setApprovalNotes(e.target.value)
                                }
                                disabled={isApprovingBooking}
                                rows={4}
                                maxLength={2000}
                                placeholder="Optional notes about trip verification, wait time, driver pay, or exceptions..."
                                className="w-full rounded-xl border border-tride-border bg-tride-card px-4 py-3 text-sm text-tride-text outline-none focus:border-tride-yellow disabled:opacity-60"
                            />
                        </div>

                        <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4">
                            <p className="font-semibold text-amber-400">
                                Final approval
                            </p>

                            <p className="mt-1 text-xs text-tride-text-muted">
                                Confirm that the trip was completed and that the
                                driver pay shown above is correct.
                            </p>

                            {!approvalBooking.assigned_driver_id && (
                                <p className="mt-2 text-xs text-tride-text-muted">
                                    This is an external driver. The payment will
                                    become payable for administrative
                                    settlement, but it will not enter the
                                    registered-driver wallet/cashout pipeline.
                                </p>
                            )}
                        </div>
                    </div>
                )}
            </Modal>

            {/* Manual Booking Modal */}
            <ManualBookingModal
                isOpen={isBookingModalOpen}
                onClose={() => setIsBookingModalOpen(false)}
                onSave={fetchAllData}
                isLoaded={isLoaded}
            />

            {/* Assign Driver Modal */}
            <AssignDriverModal
                isOpen={isAssignModalOpen}
                onClose={() => {
                    setIsAssignModalOpen(false);
                    setSelectedOrder(null);
                }}
                order={selectedOrder}
                drivers={availableDrivers}
                onAssign={handleAssignDriver}
                isAssigning={isAssigning}
            />
        </AdminLayout>
    );
}

// ==================== COMPONENTS ====================

function StatsCard({
    label,
    value,
    trend,
    trendUp,
    icon,
    iconBg,
}: {
    label: string;
    value: string;
    trend: string;
    trendUp: boolean;
    icon: React.ReactNode;
    iconBg: string;
}) {
    return (
        <div className="flex items-start justify-between rounded-3xl border border-tride-border bg-tride-card p-5 shadow-sm">
            <div>
                <p className="mb-1 text-xs font-medium text-tride-text-muted">
                    {label}
                </p>
                <div className="mb-2 text-2xl font-bold text-tride-text">
                    {value}
                </div>
                <div
                    className={`text-xs font-medium ${trendUp ? 'text-green-500' : 'text-red-500'} flex items-center gap-1`}
                >
                    <span className="text-sm">{trendUp ? '↗' : '↘'}</span>{' '}
                    {trend}
                </div>
            </div>
            <div
                className={`h-10 w-10 ${iconBg} flex items-center justify-center rounded-xl text-tride-text`}
            >
                {icon}
            </div>
        </div>
    );
}

function OrderCard({
    order,
    onAssign,
}: {
    order: PendingOrder;
    onAssign: () => void;
}) {
    const getTypeColor = (type: string) => {
        switch (type.toLowerCase()) {
            case 'ride':
                return 'bg-blue-500/20 text-blue-400 border-blue-500/30';
            case 'delivery':
                return 'bg-green-500/20 text-green-400 border-green-500/30';
            case 'courier':
                return 'bg-purple-500/20 text-purple-400 border-purple-500/30';
            default:
                return 'bg-white/10 text-white/70 border-white/20';
        }
    };

    return (
        <div className="rounded-2xl border border-tride-border bg-tride-hover p-4">
            <div className="mb-3 flex items-start justify-between">
                <span
                    className={`rounded-full border px-2.5 py-0.5 text-xs font-medium ${getTypeColor(order.type)}`}
                >
                    {order.type}
                </span>
                <span className="text-xs text-tride-text-muted">
                    {order.time_ago}
                </span>
            </div>
            <p className="mb-1 font-bold text-tride-text">
                Order #{order.order_id}
            </p>
            <p className="mb-3 text-sm text-tride-text-muted">{order.status}</p>
            <Button
                variant="secondary"
                size="sm"
                className="w-full justify-center"
                onClick={onAssign}
            >
                Assign Driver
            </Button>
        </div>
    );
}

// ==================== MODALS ====================

function ManualBookingModal({
    isOpen,
    onClose,
    onSave,
    isLoaded,
}: {
    isOpen: boolean;
    onClose: () => void;
    onSave: () => void;
    isLoaded: boolean;
}) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    // PO import staging.
    // Uploading a PO does NOT create a ManualBooking.
    const [poUploading, setPoUploading] = useState(false);
    const [poParsing, setPoParsing] = useState(false);
    const [poUploadError, setPoUploadError] = useState('');
    const [poImport, setPoImport] = useState<any | null>(null);
    const poFileInputRef = useRef<HTMLInputElement | null>(null);

    const [type, setType] = useState('ride');
    const [tripType, setTripType] = useState('one_way');

    const [customerName, setCustomerName] = useState('');
    const [customerPhone, setCustomerPhone] = useState('');
    const [customerEmail, setCustomerEmail] = useState('');

    const [pickupAddress, setPickupAddress] = useState('');
    const [dropoffAddress, setDropoffAddress] = useState('');

    const [pickupLat, setPickupLat] = useState<number | null>(null);
    const [pickupLng, setPickupLng] = useState<number | null>(null);
    const [dropoffLat, setDropoffLat] = useState<number | null>(null);
    const [dropoffLng, setDropoffLng] = useState<number | null>(null);

    const [scheduledAt, setScheduledAt] = useState('');
    const [appointmentAt, setAppointmentAt] = useState('');
    const [scheduledReturnAt, setScheduledReturnAt] = useState('');

    const [fare, setFare] = useState('');
    const [driverPay, setDriverPay] = useState('');
    const [waitRate, setWaitRate] = useState('');
    const [referenceNumber, setReferenceNumber] = useState('');
    const [paymentTermsDays, setPaymentTermsDays] = useState('30');
    const [notes, setNotes] = useState('');

    const [bookingTimezone, setBookingTimezone] = useState<string>(
        Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC',
    );

    const [pickupAutocomplete, setPickupAutocomplete] =
        useState<google.maps.places.Autocomplete | null>(null);

    const [dropoffAutocomplete, setDropoffAutocomplete] =
        useState<google.maps.places.Autocomplete | null>(null);

    const onPickupPlaceChanged = () => {
        if (!pickupAutocomplete) return;

        const place = pickupAutocomplete.getPlace();

        if (place.formatted_address) {
            setPickupAddress(place.formatted_address);
        }

        const location = place.geometry?.location;

        if (location) {
            setPickupLat(location.lat());
            setPickupLng(location.lng());
        } else {
            setPickupLat(null);
            setPickupLng(null);
        }
    };

    const onDropoffPlaceChanged = () => {
        if (!dropoffAutocomplete) return;

        const place = dropoffAutocomplete.getPlace();

        if (place.formatted_address) {
            setDropoffAddress(place.formatted_address);
        }

        const location = place.geometry?.location;

        if (location) {
            setDropoffLat(location.lat());
            setDropoffLng(location.lng());
        } else {
            setDropoffLat(null);
            setDropoffLng(null);
        }
    };

    useEffect(() => {
        if (!isOpen) return;

        setType('ride');
        setTripType('one_way');
        setCustomerName('');
        setCustomerPhone('');
        setCustomerEmail('');
        setPickupAddress('');
        setDropoffAddress('');
        setPickupLat(null);
        setPickupLng(null);
        setDropoffLat(null);
        setDropoffLng(null);
        setScheduledAt('');
        setAppointmentAt('');
        setScheduledReturnAt('');
        setFare('');
        setDriverPay('');
        setWaitRate('');
        setReferenceNumber('');
        setPaymentTermsDays('30');
        setNotes('');
        setBookingTimezone(
            Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC',
        );
        setError('');
        setPoUploading(false);
        setPoParsing(false);
        setPoUploadError('');
        setPoImport(null);

        if (poFileInputRef.current) {
            poFileInputRef.current.value = '';
        }
    }, [isOpen]);

    const toDateTimeLocal = (dateTime: string | null | undefined): string => {
        if (!dateTime) return '';

        const match = dateTime.match(
            /^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{1,2}):(\d{2})\s+(AM|PM)$/i,
        );

        if (!match) return '';

        const [, month, day, year, rawHour, minute, meridiem] = match;

        let hour = Number(rawHour);

        if (meridiem.toUpperCase() === 'AM') {
            if (hour === 12) hour = 0;
        } else if (hour !== 12) {
            hour += 12;
        }

        return `${year}-${month}-${day}T${String(hour).padStart(2, '0')}:${minute}`;
    };

    const combinePoDateAndTime = (
        appointmentLocal: string | null | undefined,
        time: string | null | undefined,
    ): string => {
        if (!appointmentLocal || !time) return '';

        const dateMatch = appointmentLocal.match(/^(\d{2}\/\d{2}\/\d{4})\s+/);

        if (!dateMatch) return '';

        return toDateTimeLocal(`${dateMatch[1]} ${time}`);
    };

    const applyPoImportToForm = (importData: any) => {
        const parsed = importData?.parsed_data;

        if (!parsed) {
            throw new Error('Parsed PO data is not available.');
        }

        const passenger = parsed.passenger || {};
        const appointment = parsed.appointment || {};
        const trip = parsed.trip || {};
        const pricing = parsed.pricing || {};
        const legs = Array.isArray(trip.legs) ? trip.legs : [];

        const firstLeg = legs[0] || {};
        const secondLeg = legs[1] || {};

        const appointmentLocal = appointment.local_datetime || '';

        const pickupLocal = combinePoDateAndTime(
            appointmentLocal,
            firstLeg?.pickup_time?.time,
        );

        const returnLocal = combinePoDateAndTime(
            appointmentLocal,
            secondLeg?.pickup_time?.time,
        );

        const appointmentValue = toDateTimeLocal(appointmentLocal);

        /*
         * The PO trip type is authoritative.
         *
         * Do not infer One Way / Round Trip from the number of
         * detected legs. A Round Trip PO may contain a repeated
         * address structure that the parser does not fully detect.
         *
         * Multi Leg is intentionally not converted silently because
         * T-Ride does not yet expose a native multi_leg workflow.
         */
        const poTripType = String(trip.type || '')
            .trim()
            .toLowerCase()
            .replace(/[_-]+/g, ' ')
            .replace(/\s+/g, ' ');

        let normalizedTripType = 'one_way';

        if (
            poTripType === 'round' ||
            poTripType === 'round trip' ||
            poTripType === 'roundtrip'
        ) {
            normalizedTripType = 'round_trip';
        } else if (poTripType === 'one way' || poTripType === 'oneway') {
            normalizedTripType = 'one_way';
        } else if (
            poTripType === 'wait and return' ||
            poTripType === 'wait & return'
        ) {
            normalizedTripType = 'wait_and_return';
        }

        setType('ride');
        setTripType(normalizedTripType);

        setCustomerName(String(passenger.name || ''));

        setCustomerPhone(String(passenger.phone || ''));

        setCustomerEmail(String(passenger.email || ''));

        setReferenceNumber(
            String(
                parsed.reference_number || importData.reference_number || '',
            ),
        );

        setPickupAddress(String(firstLeg.pickup_address || ''));

        setDropoffAddress(String(firstLeg.dropoff_address || ''));

        setPickupLat(
            importData.pickup_lat != null
                ? Number(importData.pickup_lat)
                : null,
        );

        setPickupLng(
            importData.pickup_lng != null
                ? Number(importData.pickup_lng)
                : null,
        );

        setDropoffLat(
            importData.dropoff_lat != null
                ? Number(importData.dropoff_lat)
                : null,
        );

        setDropoffLng(
            importData.dropoff_lng != null
                ? Number(importData.dropoff_lng)
                : null,
        );

        setScheduledAt(pickupLocal);
        setAppointmentAt(appointmentValue);

        setScheduledReturnAt(
            normalizedTripType === 'one_way' ? '' : returnLocal,
        );

        if (importData.detected_timezone) {
            setBookingTimezone(String(importData.detected_timezone));
        }

        /*
         * PO total = agency/customer charge.
         * Do NOT infer driver compensation from PO total.
         */
        setFare(pricing.po_total != null ? String(pricing.po_total) : '');

        setDriverPay('');

        setWaitRate(
            pricing?.wait_time?.rate_per_hour != null
                ? String(pricing.wait_time.rate_per_hour)
                : '',
        );

        const noteParts = [
            parsed.agency ? `Agency: ${parsed.agency}` : null,

            trip.vehicle_type ? `Vehicle: ${trip.vehicle_type}` : null,

            trip.estimated_wait_hours != null
                ? `Estimated wait: ${trip.estimated_wait_hours} hour(s)`
                : null,

            parsed?.notes?.po_notes && parsed.notes.po_notes !== 'NA'
                ? `PO Notes: ${parsed.notes.po_notes}`
                : null,

            parsed?.notes?.special_instruction &&
            parsed.notes.special_instruction !== 'NA'
                ? `Special Instructions: ${parsed.notes.special_instruction}`
                : null,
        ].filter(Boolean);

        setNotes(noteParts.join('\n'));

        setPoImport(importData);
        setError('');
    };

    const handlePoUpload = async (
        event: React.ChangeEvent<HTMLInputElement>,
    ) => {
        const file = event.target.files?.[0];

        if (!file) return;

        setPoUploadError('');
        setPoImport(null);

        const allowedTypes = ['application/pdf', 'image/jpeg', 'image/png'];

        if (!allowedTypes.includes(file.type)) {
            setPoUploadError('PO must be a PDF, JPG, JPEG or PNG file.');
            event.target.value = '';
            return;
        }

        const maxBytes = 15 * 1024 * 1024;

        if (file.size > maxBytes) {
            setPoUploadError('PO file must not exceed 15 MB.');
            event.target.value = '';
            return;
        }

        const formData = new FormData();
        formData.append('po', file);

        setPoUploading(true);

        try {
            const response = await axios.post(
                '/admin/dispatch/manual-booking-imports',
                formData,
                {
                    headers: {
                        'Content-Type': 'multipart/form-data',
                    },
                },
            );

            const payload = response.data;

            if (!payload?.status || !payload?.data) {
                throw new Error(payload?.message || 'PO upload failed.');
            }

            let importData = {
                ...payload.data,
                duplicate: Boolean(payload.duplicate),
            };

            /*
             * New upload:
             * uploaded -> parse -> geo/timezone -> pending_review.
             *
             * Duplicate pending_review:
             * reuse the existing staging import directly.
             */
            if (importData.status === 'uploaded') {
                setPoParsing(true);

                const parseResponse = await axios.post(
                    `/admin/dispatch/manual-booking-imports/${importData.id}/parse`,
                );

                const parsePayload = parseResponse.data;

                if (!parsePayload?.status || !parsePayload?.data) {
                    throw new Error(
                        parsePayload?.message || 'PO parsing failed.',
                    );
                }

                importData = {
                    ...parsePayload.data,
                    duplicate: Boolean(payload.duplicate),
                };
            }

            if (importData.status === 'pending_review') {
                applyPoImportToForm(importData);
            } else {
                setPoImport(importData);

                if (payload.duplicate) {
                    throw new Error(
                        `Existing PO import is in status "${importData.status}" and is not ready for review.`,
                    );
                }
            }
        } catch (err: any) {
            const validationErrors = err?.response?.data?.errors;

            const firstValidationError = validationErrors
                ? Object.values(validationErrors).flat().find(Boolean)
                : null;

            setPoUploadError(
                String(
                    firstValidationError ||
                        err?.response?.data?.message ||
                        err?.message ||
                        'Unable to upload PO.',
                ),
            );
        } finally {
            setPoUploading(false);
            setPoParsing(false);
            event.target.value = '';
        }
    };

    const handleSubmit = async () => {
        if (
            !customerName.trim() ||
            !customerPhone.trim() ||
            !pickupAddress.trim() ||
            !dropoffAddress.trim() ||
            !scheduledAt
        ) {
            setError(
                'Customer name, phone, pickup, destination and scheduled pickup are required.',
            );
            return;
        }

        if (tripType !== 'one_way' && !scheduledReturnAt) {
            setError('Scheduled return is required for return trips.');
            return;
        }

        if (appointmentAt && scheduledAt && appointmentAt < scheduledAt) {
            setError('Appointment time cannot be before scheduled pickup.');
            return;
        }

        if (
            scheduledReturnAt &&
            scheduledAt &&
            scheduledReturnAt < scheduledAt
        ) {
            setError('Scheduled return cannot be before scheduled pickup.');
            return;
        }

        if (
            scheduledReturnAt &&
            appointmentAt &&
            scheduledReturnAt < appointmentAt
        ) {
            setError('Scheduled return cannot be before appointment time.');
            return;
        }

        setLoading(true);
        setError('');

        try {
            await axios.post('/admin/dispatch/manual-booking', {
                type,
                trip_type: tripType,

                manual_booking_import_id:
                    poImport?.status === 'pending_review' ? poImport.id : null,

                customer_name: customerName.trim(),
                customer_phone: customerPhone.trim(),
                customer_email: customerEmail.trim() || null,

                pickup_address: pickupAddress.trim(),
                pickup_lat: pickupLat,
                pickup_lng: pickupLng,

                dropoff_address: dropoffAddress.trim(),
                dropoff_lat: dropoffLat,
                dropoff_lng: dropoffLng,

                scheduled_at: scheduledAt,
                appointment_at: appointmentAt || null,
                scheduled_return_at:
                    tripType === 'one_way' ? null : scheduledReturnAt || null,

                timezone: bookingTimezone,

                fare: fare ? Number(fare) : null,
                driver_pay: driverPay ? Number(driverPay) : null,
                wait_rate: waitRate ? Number(waitRate) : null,

                reference_number: referenceNumber.trim() || null,
                payment_terms_days: Number(paymentTermsDays || 30),

                notes: notes.trim() || null,
            });

            await onSave();
            onClose();
        } catch (err: any) {
            const validationErrors = err?.response?.data?.errors;

            const firstValidationError = validationErrors
                ? Object.values(validationErrors).flat().find(Boolean)
                : null;

            setError(
                String(
                    firstValidationError ||
                        err?.response?.data?.message ||
                        'Unable to create manual booking.',
                ),
            );
        } finally {
            setLoading(false);
        }
    };

    return (
        <Modal
            isOpen={isOpen}
            onClose={onClose}
            title="Manual Booking V2"
            description="Create a scheduled or contract transportation assignment"
            icon={<Plus size={20} />}
            size="lg"
            footer={
                <>
                    <ModalButton
                        variant="secondary"
                        onClick={onClose}
                        disabled={loading}
                    >
                        Cancel
                    </ModalButton>

                    <ModalButton
                        variant="primary"
                        onClick={handleSubmit}
                        isLoading={loading}
                    >
                        Create Scheduled Booking
                    </ModalButton>
                </>
            }
        >
            <div className="space-y-6">
                <div className="rounded-2xl border border-tride-border bg-tride-hover/40 p-5">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="min-w-0">
                            <div className="flex items-center gap-2">
                                <FileText
                                    size={18}
                                    className="text-tride-yellow"
                                />

                                <p className="font-semibold text-tride-text">
                                    Import PO / Trip Assignment
                                </p>
                            </div>

                            <p className="mt-1 text-xs text-tride-text-muted">
                                Upload a PDF or image. The document is stored
                                privately for review and does not create or
                                dispatch a booking.
                            </p>
                        </div>

                        <input
                            ref={poFileInputRef}
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                            className="hidden"
                            onChange={handlePoUpload}
                            disabled={poUploading || poParsing}
                        />

                        <Button
                            type="button"
                            variant="secondary"
                            className="shrink-0"
                            disabled={poUploading || poParsing}
                            onClick={() => poFileInputRef.current?.click()}
                        >
                            {poUploading || poParsing ? (
                                <>
                                    <RefreshCw
                                        size={16}
                                        className="mr-2 animate-spin"
                                    />
                                    {poParsing
                                        ? 'Parsing PO...'
                                        : 'Uploading...'}
                                </>
                            ) : (
                                <>
                                    <Upload size={16} className="mr-2" />
                                    Upload PO
                                </>
                            )}
                        </Button>
                    </div>

                    {poUploadError && (
                        <div className="mt-4">
                            <ModalError message={poUploadError} />
                        </div>
                    )}

                    {poImport && (
                        <div className="mt-4 rounded-xl border border-green-500/30 bg-green-500/10 p-4">
                            <div className="flex items-start gap-3">
                                <CheckCircle2
                                    size={18}
                                    className="mt-0.5 shrink-0 text-green-400"
                                />

                                <div className="min-w-0">
                                    <p className="text-sm font-semibold text-green-400">
                                        {poImport.duplicate
                                            ? 'PO loaded for review'
                                            : poImport.status ===
                                                'pending_review'
                                              ? 'PO parsed — ready for review'
                                              : 'PO uploaded securely'}
                                    </p>

                                    <p className="mt-1 text-xs break-all text-tride-text-muted">
                                        {poImport.original_filename}
                                    </p>

                                    <p className="mt-1 text-xs text-tride-text-muted">
                                        Import #{poImport.id} · Status:{' '}
                                        {poImport.status}
                                    </p>

                                    {Array.isArray(poImport.parse_warnings) &&
                                        poImport.parse_warnings.length > 0 && (
                                            <div className="mt-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3">
                                                <p className="text-xs font-semibold text-amber-400">
                                                    Needs Review
                                                </p>

                                                {poImport.parse_warnings.map(
                                                    (
                                                        warning: string,
                                                        index: number,
                                                    ) => (
                                                        <p
                                                            key={index}
                                                            className="mt-1 text-xs text-tride-text-muted"
                                                        >
                                                            {warning}
                                                        </p>
                                                    ),
                                                )}
                                            </div>
                                        )}

                                    <p className="mt-2 text-xs text-tride-text-muted">
                                        No booking has been created yet. Review
                                        and correct the fields below, then
                                        create the booking only when ready.
                                    </p>
                                </div>
                            </div>
                        </div>
                    )}
                </div>
                <ModalError message={error} />

                <div>
                    <h4 className="mb-3 text-sm font-bold text-tride-text">
                        Trip
                    </h4>

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <ModalSelect
                            label="Booking Type"
                            value={type}
                            onChange={setType}
                            options={[
                                { label: 'Ride', value: 'ride' },
                                { label: 'Delivery', value: 'delivery' },
                                { label: 'Courier', value: 'courier' },
                            ]}
                            required
                        />

                        <ModalSelect
                            label="Trip Type"
                            value={tripType}
                            onChange={setTripType}
                            options={[
                                { label: 'One Way', value: 'one_way' },
                                { label: 'Round Trip', value: 'round_trip' },
                                {
                                    label: 'Wait & Return',
                                    value: 'wait_and_return',
                                },
                            ]}
                            required
                        />
                    </div>
                </div>

                <div>
                    <h4 className="mb-3 text-sm font-bold text-tride-text">
                        Customer
                    </h4>

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <ModalInput
                            label="Customer Name"
                            value={customerName}
                            onChange={setCustomerName}
                            placeholder="John Doe"
                            icon={<User size={16} />}
                            required
                        />

                        <ModalInput
                            label="Customer Phone"
                            value={customerPhone}
                            onChange={setCustomerPhone}
                            placeholder="+14025551234"
                            icon={<Phone size={16} />}
                            required
                        />

                        <ModalInput
                            label="Customer Email"
                            value={customerEmail}
                            onChange={setCustomerEmail}
                            placeholder="customer@example.com"
                        />

                        <ModalInput
                            label="Reference / PO"
                            value={referenceNumber}
                            onChange={setReferenceNumber}
                            placeholder="PO-12345 / File Number"
                        />
                    </div>
                </div>

                <div>
                    <h4 className="mb-3 text-sm font-bold text-tride-text">
                        Route
                    </h4>

                    <div className="space-y-4">
                        <div className="space-y-1">
                            <label className="ml-1 text-sm font-medium text-white/70">
                                Pickup Address *
                            </label>

                            {isLoaded ? (
                                <Autocomplete
                                    onLoad={setPickupAutocomplete}
                                    onPlaceChanged={onPickupPlaceChanged}
                                >
                                    <input
                                        type="text"
                                        value={pickupAddress}
                                        onChange={(e) => {
                                            setPickupAddress(e.target.value);
                                            setPickupLat(null);
                                            setPickupLng(null);
                                        }}
                                        placeholder="Pickup address"
                                        className="w-full rounded-xl border border-tride-border bg-tride-hover px-4 py-3 text-tride-text transition-all focus:border-tride-yellow focus:outline-none"
                                    />
                                </Autocomplete>
                            ) : (
                                <ModalInput
                                    label=""
                                    value={pickupAddress}
                                    onChange={setPickupAddress}
                                    placeholder="Pickup address"
                                    required
                                />
                            )}
                        </div>

                        <div className="space-y-1">
                            <label className="ml-1 text-sm font-medium text-white/70">
                                Destination *
                            </label>

                            {isLoaded ? (
                                <Autocomplete
                                    onLoad={setDropoffAutocomplete}
                                    onPlaceChanged={onDropoffPlaceChanged}
                                >
                                    <input
                                        type="text"
                                        value={dropoffAddress}
                                        onChange={(e) => {
                                            setDropoffAddress(e.target.value);
                                            setDropoffLat(null);
                                            setDropoffLng(null);
                                        }}
                                        placeholder="Destination address"
                                        className="w-full rounded-xl border border-tride-border bg-tride-hover px-4 py-3 text-tride-text transition-all focus:border-tride-yellow focus:outline-none"
                                    />
                                </Autocomplete>
                            ) : (
                                <ModalInput
                                    label=""
                                    value={dropoffAddress}
                                    onChange={setDropoffAddress}
                                    placeholder="Destination address"
                                    required
                                />
                            )}
                        </div>
                    </div>
                </div>

                <div>
                    <h4 className="mb-3 text-sm font-bold text-tride-text">
                        Schedule
                    </h4>

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <ModalInput
                            label="Scheduled Pickup"
                            type="datetime-local"
                            value={scheduledAt}
                            onChange={setScheduledAt}
                            required
                        />

                        <ModalInput
                            label="Appointment Time"
                            type="datetime-local"
                            value={appointmentAt}
                            onChange={setAppointmentAt}
                        />

                        {tripType !== 'one_way' && (
                            <ModalInput
                                label="Scheduled Return"
                                type="datetime-local"
                                value={scheduledReturnAt}
                                onChange={setScheduledReturnAt}
                                required
                            />
                        )}

                        <ModalInput
                            label="Timezone"
                            value={bookingTimezone}
                            onChange={setBookingTimezone}
                            placeholder="America/Chicago"
                            required
                        />
                    </div>

                    <p className="mt-2 text-xs text-tride-text-muted">
                        Timezone is stored with the booking. Verify it when
                        dispatching outside your local region.
                    </p>
                </div>

                <div>
                    <h4 className="mb-3 text-sm font-bold text-tride-text">
                        Pricing
                    </h4>

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <ModalInput
                            label="Customer Fare"
                            type="number"
                            value={fare}
                            onChange={setFare}
                            placeholder="100.00"
                        />

                        <ModalInput
                            label="Driver Pay"
                            type="number"
                            value={driverPay}
                            onChange={setDriverPay}
                            placeholder="60.00"
                        />

                        <ModalInput
                            label="Wait Rate / Hour"
                            type="number"
                            value={waitRate}
                            onChange={setWaitRate}
                            placeholder="20.00"
                        />

                        <ModalInput
                            label="Payment Terms (Days)"
                            type="number"
                            value={paymentTermsDays}
                            onChange={setPaymentTermsDays}
                            placeholder="30"
                        />
                    </div>

                    {fare && driverPay && (
                        <div className="mt-3 rounded-xl border border-tride-border bg-tride-hover/40 px-4 py-3">
                            <div className="flex justify-between text-sm">
                                <span className="text-tride-text-muted">
                                    Estimated T-Ride margin
                                </span>

                                <span className="font-bold text-tride-text">
                                    $
                                    {(Number(fare) - Number(driverPay)).toFixed(
                                        2,
                                    )}
                                </span>
                            </div>
                        </div>
                    )}
                </div>

                <div>
                    <h4 className="mb-3 text-sm font-bold text-tride-text">
                        Dispatch Notes
                    </h4>

                    <textarea
                        value={notes}
                        onChange={(e) => setNotes(e.target.value)}
                        rows={4}
                        maxLength={2000}
                        placeholder="Passenger instructions, wait instructions, agency notes, mobility requirements, etc."
                        className="w-full rounded-xl border border-tride-border bg-tride-hover px-4 py-3 text-sm text-tride-text outline-none focus:border-tride-yellow"
                    />
                </div>
            </div>
        </Modal>
    );
}

function AssignDriverModal({
    isOpen,
    onClose,
    order,
    drivers,
    onAssign,
    isAssigning,
}: {
    isOpen: boolean;
    onClose: () => void;
    order: PendingOrder | null;
    drivers: AvailableDriver[];
    onAssign: (driverId: number) => void;
    isAssigning: boolean;
}) {
    const [selectedDriverId, setSelectedDriverId] = useState<string>('');

    useEffect(() => {
        if (isOpen) {
            setSelectedDriverId('');
        }
    }, [isOpen]);

    // Filter drivers based on order type
    const filteredDrivers = drivers.filter((driver) => {
        if (!order) return false;
        const orderType = order.type.toLowerCase();
        return driver.service_type === orderType;
    });

    const driverOptions = filteredDrivers.map((driver) => ({
        label: `${driver.name} (${driver.vehicle_type}) - ⭐ ${driver.rating}`,
        value: driver.id.toString(),
    }));

    return (
        <Modal
            isOpen={isOpen}
            onClose={onClose}
            title="Assign Driver"
            description={
                order
                    ? `Assign a driver to ${order.type} Order #${order.order_id}`
                    : 'Select a driver'
            }
            icon={<Users size={20} />}
            size="md"
            footer={
                <>
                    <ModalButton
                        variant="secondary"
                        onClick={onClose}
                        disabled={isAssigning}
                    >
                        Cancel
                    </ModalButton>
                    <ModalButton
                        variant="primary"
                        onClick={() =>
                            selectedDriverId &&
                            onAssign(parseInt(selectedDriverId))
                        }
                        isLoading={isAssigning}
                        disabled={!selectedDriverId}
                    >
                        Confirm Assignment
                    </ModalButton>
                </>
            }
        >
            <div className="space-y-4 py-2">
                <ModalSelect
                    label="Select Active Driver"
                    value={selectedDriverId}
                    onChange={setSelectedDriverId}
                    options={driverOptions}
                    required
                />

                {selectedDriverId && (
                    <div className="flex items-center gap-4 rounded-xl border border-tride-border bg-tride-hover p-4">
                        {drivers.find(
                            (d) => d.id.toString() === selectedDriverId,
                        )?.photo ? (
                            <img
                                src={
                                    drivers.find(
                                        (d) =>
                                            d.id.toString() ===
                                            selectedDriverId,
                                    )?.photo || ''
                                }
                                alt="Driver"
                                className="h-12 w-12 rounded-full object-cover"
                            />
                        ) : (
                            <div className="flex h-12 w-12 items-center justify-center rounded-full bg-tride-card">
                                <User
                                    size={24}
                                    className="text-tride-text-muted"
                                />
                            </div>
                        )}
                        <div>
                            <p className="font-semibold text-tride-text">
                                {
                                    drivers.find(
                                        (d) =>
                                            d.id.toString() ===
                                            selectedDriverId,
                                    )?.name
                                }
                            </p>
                            <p className="text-sm text-tride-text-muted">
                                {
                                    drivers.find(
                                        (d) =>
                                            d.id.toString() ===
                                            selectedDriverId,
                                    )?.phone
                                }
                            </p>
                        </div>
                    </div>
                )}
            </div>
        </Modal>
    );
}

// ==================== CONSTANTS ====================

const darkMapStyles = [
    { elementType: 'geometry', stylers: [{ color: '#242f3e' }] },
    { elementType: 'labels.text.stroke', stylers: [{ color: '#242f3e' }] },
    { elementType: 'labels.text.fill', stylers: [{ color: '#746855' }] },
    {
        featureType: 'administrative.locality',
        elementType: 'labels.text.fill',
        stylers: [{ color: '#d59563' }],
    },
    {
        featureType: 'poi',
        elementType: 'labels.text.fill',
        stylers: [{ color: '#d59563' }],
    },
    {
        featureType: 'poi.park',
        elementType: 'geometry',
        stylers: [{ color: '#263c3f' }],
    },
    {
        featureType: 'poi.park',
        elementType: 'labels.text.fill',
        stylers: [{ color: '#6b9a76' }],
    },
    {
        featureType: 'road',
        elementType: 'geometry',
        stylers: [{ color: '#38414e' }],
    },
    {
        featureType: 'road',
        elementType: 'geometry.stroke',
        stylers: [{ color: '#212a37' }],
    },
    {
        featureType: 'road',
        elementType: 'labels.text.fill',
        stylers: [{ color: '#9ca5b9' }],
    },
    {
        featureType: 'road.highway',
        elementType: 'geometry',
        stylers: [{ color: '#746855' }],
    },
    {
        featureType: 'road.highway',
        elementType: 'geometry.stroke',
        stylers: [{ color: '#1f2835' }],
    },
    {
        featureType: 'road.highway',
        elementType: 'labels.text.fill',
        stylers: [{ color: '#f3d19c' }],
    },
    {
        featureType: 'transit',
        elementType: 'geometry',
        stylers: [{ color: '#2f3948' }],
    },
    {
        featureType: 'transit.station',
        elementType: 'labels.text.fill',
        stylers: [{ color: '#d59563' }],
    },
    {
        featureType: 'water',
        elementType: 'geometry',
        stylers: [{ color: '#17263c' }],
    },
    {
        featureType: 'water',
        elementType: 'labels.text.fill',
        stylers: [{ color: '#515c6d' }],
    },
    {
        featureType: 'water',
        elementType: 'labels.text.stroke',
        stylers: [{ color: '#17263c' }],
    },
];
