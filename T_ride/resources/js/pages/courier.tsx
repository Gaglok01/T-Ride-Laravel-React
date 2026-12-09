import { PlacesAutocompleteInput } from '@/components/ui/places-autocomplete-input';
import { Head, Link } from '@inertiajs/react';
import axios from 'axios';
import {
    ArrowLeft,
    ArrowRight,
    Box,
    CheckCircle2,
    Clock3,
    CreditCard,
    Loader2,
    MapPin,
    PackageCheck,
    Phone,
    RefreshCw,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';

type Customer = {
    id: number;
    name: string;
    email?: string | null;
    phone_number?: string | null;
};

type Estimate = {
    type_id: number;
    name: string;
    description?: string | null;
    fare: number;
    distance: number;
    distance_unit: string;
    eta: string;
    capacity?: string | null;
    max_weight?: string | null;
    service_zone?: string | null;
    city?: string | null;
    surge_multiplier?: number;
};

type ActiveDelivery = {
    id: number;
    ride_custom_id?: string | null;
    status: string;
    pickup_address?: string | null;
    dropoff_address?: string | null;
    receiver_name?: string | null;
    receiver_phone?: string | null;
    package_size?: string | null;
    fare?: number | string | null;
    payment_method?: string | null;
};

type Props = {
    customer?: Customer | null;
};

export default function Courier({ customer = null }: Props) {
    const [step, setStep] = useState(1);

    const [pickupAddress, setPickupAddress] = useState('');

    const [pickupLat, setPickupLat] = useState('');

    const [pickupLng, setPickupLng] = useState('');

    const [dropoffAddress, setDropoffAddress] = useState('');

    const [dropoffLat, setDropoffLat] = useState('');

    const [dropoffLng, setDropoffLng] = useState('');

    const [senderPhone, setSenderPhone] = useState(
        customer?.phone_number ?? '',
    );

    const [receiverName, setReceiverName] = useState('');

    const [receiverPhone, setReceiverPhone] = useState('');

    const [packageSize, setPackageSize] = useState('small');

    const [packageWeight, setPackageWeight] = useState('');

    const [pickupInstructions, setPickupInstructions] = useState('');

    const [dropoffInstructions, setDropoffInstructions] = useState('');

    const [estimates, setEstimates] = useState<Estimate[]>([]);

    const [selectedTypeId, setSelectedTypeId] = useState<number | null>(null);

    const [paymentMethod, setPaymentMethod] = useState('Card');

    const [estimating, setEstimating] = useState(false);

    const [booking, setBooking] = useState(false);

    const [activeDelivery, setActiveDelivery] = useState<ActiveDelivery | null>(
        null,
    );

    const [checkingActive, setCheckingActive] = useState(false);

    const [error, setError] = useState('');

    const [message, setMessage] = useState('');

    const routeReady =
        pickupAddress.trim() !== '' &&
        pickupLat.trim() !== '' &&
        pickupLng.trim() !== '' &&
        dropoffAddress.trim() !== '' &&
        dropoffLat.trim() !== '' &&
        dropoffLng.trim() !== '';

    const packageReady =
        receiverName.trim() !== '' &&
        receiverPhone.trim() !== '' &&
        packageSize.trim() !== '';

    const estimateCourier = async () => {
        if (!routeReady) {
            setError('Complete pickup and delivery locations first.');
            return;
        }

        setEstimating(true);
        setError('');
        setMessage('');

        try {
            const response = await axios.post('/courier/estimate', {
                pickup_lat: Number(pickupLat),
                pickup_lng: Number(pickupLng),

                dropoff_lat: Number(dropoffLat),

                dropoff_lng: Number(dropoffLng),

                package_size: packageSize,
            });

            const items = response.data?.data ?? [];

            setEstimates(items);

            if (items.length > 0) {
                setSelectedTypeId(items[0].type_id);

                setStep(3);
            } else {
                setError('No courier options are available for this route.');
            }
        } catch (err: any) {
            setError(
                err?.response?.data?.message ??
                    'Unable to estimate this delivery.',
            );
        } finally {
            setEstimating(false);
        }
    };

    const requestCourier = async () => {
        if (!customer) {
            window.location.href = '/customer/login?redirect=/courier';
            return;
        }

        if (!selectedTypeId) {
            setError('Choose a courier option first.');
            return;
        }

        setBooking(true);
        setError('');
        setMessage('');

        try {
            const response = await axios.post('/courier/request', {
                sender_pickup_address: pickupAddress.trim(),

                sender_pickup_lat: Number(pickupLat),

                sender_pickup_lng: Number(pickupLng),

                sender_phone: senderPhone.trim() || null,

                receiver_name: receiverName.trim(),

                receiver_phone: receiverPhone.trim(),

                receiver_dropoff_address: dropoffAddress.trim(),

                receiver_dropoff_lat: Number(dropoffLat),

                receiver_dropoff_lng: Number(dropoffLng),

                package_size: packageSize,

                package_weight:
                    packageWeight.trim() !== '' ? Number(packageWeight) : null,

                vehicle_type_id: selectedTypeId,

                payment_method: paymentMethod,

                pickup_instructions: pickupInstructions.trim() || null,

                dropoff_instructions: dropoffInstructions.trim() || null,
            });

            setMessage(response.data?.message ?? 'Courier request created.');

            setActiveDelivery(response.data?.data ?? null);
        } catch (err: any) {
            if (err?.response?.status === 401) {
                window.location.href = '/customer/login?redirect=/courier';
                return;
            }

            setError(
                err?.response?.data?.message ??
                    'Unable to create courier request.',
            );
        } finally {
            setBooking(false);
        }
    };

    const checkActive = async () => {
        if (!customer) {
            window.location.href = '/customer/login?redirect=/courier';
            return;
        }

        setCheckingActive(true);
        setError('');

        try {
            const response = await axios.get('/courier/active');

            setActiveDelivery(response.data?.data ?? null);

            if (!response.data?.data) {
                setMessage(
                    'You do not currently have an active courier delivery.',
                );
            }
        } catch (err: any) {
            setError(
                err?.response?.data?.message ??
                    'Unable to check active delivery.',
            );
        } finally {
            setCheckingActive(false);
        }
    };

    return (
        <>
            <Head title="Courier | T-Ride" />

            <div className="min-h-screen bg-[#f7f7f5] text-black">
                <header className="border-b border-black/5 bg-white">
                    <div className="mx-auto flex max-w-7xl items-center justify-between px-5 py-4 lg:px-8">
                        <Link href="/" className="flex items-center gap-3">
                            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#ffb800]">
                                <PackageCheck className="h-6 w-6" />
                            </div>

                            <div>
                                <div className="text-xl font-black">
                                    T-Ride Courier
                                </div>

                                <div className="text-[11px] font-semibold text-black/45">
                                    Send it across town.
                                </div>
                            </div>
                        </Link>

                        <div className="flex items-center gap-2">
                            {customer ? (
                                <button
                                    type="button"
                                    onClick={checkActive}
                                    disabled={checkingActive}
                                    className="hidden items-center gap-2 rounded-xl bg-[#ffb800] px-4 py-2.5 text-sm font-black sm:flex"
                                >
                                    {checkingActive ? (
                                        <Loader2 className="h-4 w-4 animate-spin" />
                                    ) : (
                                        <RefreshCw className="h-4 w-4" />
                                    )}
                                    Active delivery
                                </button>
                            ) : (
                                <Link
                                    href="/customer/login"
                                    className="hidden rounded-xl bg-[#ffb800] px-4 py-2.5 text-sm font-black sm:block"
                                >
                                    Sign in
                                </Link>
                            )}

                            <Link
                                href="/"
                                className="inline-flex items-center gap-2 rounded-xl bg-black px-4 py-2.5 text-sm font-black text-white"
                            >
                                <ArrowLeft className="h-4 w-4" />
                                Home
                            </Link>
                        </div>
                    </div>
                </header>

                <main className="mx-auto max-w-7xl px-5 py-10 lg:px-8">
                    <section className="mb-8 overflow-hidden rounded-[34px] bg-black px-7 py-8 text-white md:px-10">
                        <div className="grid gap-8 lg:grid-cols-[1fr_auto] lg:items-center">
                            <div>
                                <div className="text-xs font-black tracking-[0.2em] text-[#ffb800]">
                                    T-RIDE COURIER
                                </div>

                                <h1 className="mt-3 text-4xl font-black tracking-tight md:text-5xl">
                                    Send packages with the T-Ride network.
                                </h1>

                                <p className="mt-4 max-w-2xl leading-7 text-white/50">
                                    Enter the route, tell us about the package
                                    and choose the delivery option that works
                                    for you.
                                </p>
                            </div>

                            <div className="grid grid-cols-3 gap-2">
                                <StepBadge
                                    number={1}
                                    label="Route"
                                    active={step === 1}
                                    complete={step > 1}
                                />

                                <StepBadge
                                    number={2}
                                    label="Package"
                                    active={step === 2}
                                    complete={step > 2}
                                />

                                <StepBadge
                                    number={3}
                                    label="Delivery"
                                    active={step === 3}
                                    complete={false}
                                />
                            </div>
                        </div>
                    </section>

                    {activeDelivery && (
                        <section className="mb-7 rounded-[30px] border border-green-200 bg-green-50 p-6">
                            <div className="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
                                <div className="flex items-start gap-4">
                                    <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-green-600 text-white">
                                        <PackageCheck className="h-6 w-6" />
                                    </div>

                                    <div>
                                        <div className="text-xs font-black tracking-wider text-green-700">
                                            ACTIVE DELIVERY
                                        </div>

                                        <div className="mt-1 text-xl font-black">
                                            {activeDelivery.ride_custom_id ??
                                                `Delivery #${activeDelivery.id}`}
                                        </div>

                                        <div className="mt-1 text-sm text-green-800/70">
                                            {activeDelivery.pickup_address}
                                            {' → '}
                                            {activeDelivery.dropoff_address}
                                        </div>
                                    </div>
                                </div>

                                <div className="rounded-full bg-green-600 px-4 py-2 text-sm font-black text-white uppercase">
                                    {activeDelivery.status}
                                </div>
                            </div>
                        </section>
                    )}

                    <div className="grid gap-7 lg:grid-cols-[1fr_.72fr]">
                        <section className="rounded-[34px] bg-white p-7 shadow-sm ring-1 ring-black/5 md:p-9">
                            {step === 1 && (
                                <>
                                    <SectionHeading
                                        eyebrow="STEP 1"
                                        title="Where is it going?"
                                        text="Enter pickup and delivery locations."
                                    />

                                    <div className="mt-8 grid gap-7">
                                        <LocationFields
                                            title="Pickup"
                                            icon={<PackageCheck />}
                                            address={pickupAddress}
                                            setAddress={setPickupAddress}
                                            lat={pickupLat}
                                            setLat={setPickupLat}
                                            lng={pickupLng}
                                            setLng={setPickupLng}
                                        />

                                        <LocationFields
                                            title="Delivery destination"
                                            icon={<MapPin />}
                                            address={dropoffAddress}
                                            setAddress={setDropoffAddress}
                                            lat={dropoffLat}
                                            setLat={setDropoffLat}
                                            lng={dropoffLng}
                                            setLng={setDropoffLng}
                                        />

                                        <TextField
                                            label="Sender phone"
                                            value={senderPhone}
                                            setValue={setSenderPhone}
                                            placeholder="Optional sender phone"
                                            icon={<Phone />}
                                        />
                                    </div>

                                    <button
                                        type="button"
                                        disabled={!routeReady}
                                        onClick={() => {
                                            setError('');
                                            setStep(2);
                                        }}
                                        className="mt-8 flex w-full items-center justify-center gap-2 rounded-2xl bg-black px-5 py-4 font-black text-white disabled:opacity-35"
                                    >
                                        Package details
                                        <ArrowRight className="h-5 w-5" />
                                    </button>
                                </>
                            )}

                            {step === 2 && (
                                <>
                                    <SectionHeading
                                        eyebrow="STEP 2"
                                        title="Tell us about the package."
                                        text="Add recipient and package information."
                                    />

                                    <div className="mt-8 grid gap-5 sm:grid-cols-2">
                                        <TextField
                                            label="Recipient name"
                                            value={receiverName}
                                            setValue={setReceiverName}
                                            placeholder="Full name"
                                            icon={<UserRound />}
                                        />

                                        <TextField
                                            label="Recipient phone"
                                            value={receiverPhone}
                                            setValue={setReceiverPhone}
                                            placeholder="Phone number"
                                            icon={<Phone />}
                                        />
                                    </div>

                                    <div className="mt-6">
                                        <div className="text-sm font-black">
                                            Package size
                                        </div>

                                        <div className="mt-3 grid grid-cols-3 gap-3">
                                            {[
                                                ['small', 'Small'],
                                                ['medium', 'Medium'],
                                                ['large', 'Large'],
                                            ].map(([value, label]) => (
                                                <button
                                                    key={value}
                                                    type="button"
                                                    onClick={() =>
                                                        setPackageSize(value)
                                                    }
                                                    className={`rounded-2xl border p-4 font-black transition ${
                                                        packageSize === value
                                                            ? 'border-[#ffb800] bg-[#ffb800]'
                                                            : 'border-black/10 bg-[#fafaf8]'
                                                    }`}
                                                >
                                                    <Box className="mx-auto mb-2 h-6 w-6" />
                                                    {label}
                                                </button>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="mt-6">
                                        <label className="text-sm font-black">
                                            Weight (lb)
                                        </label>

                                        <input
                                            value={packageWeight}
                                            onChange={(e) =>
                                                setPackageWeight(e.target.value)
                                            }
                                            inputMode="decimal"
                                            placeholder="Optional"
                                            className="mt-2 w-full rounded-2xl border border-black/10 bg-[#fafaf8] px-4 py-3.5 outline-none focus:border-[#ffb800]"
                                        />
                                    </div>

                                    <div className="mt-6 grid gap-4 sm:grid-cols-2">
                                        <TextArea
                                            label="Pickup instructions"
                                            value={pickupInstructions}
                                            setValue={setPickupInstructions}
                                            placeholder="Gate, unit, front desk..."
                                        />

                                        <TextArea
                                            label="Delivery instructions"
                                            value={dropoffInstructions}
                                            setValue={setDropoffInstructions}
                                            placeholder="Leave with recipient, call on arrival..."
                                        />
                                    </div>

                                    <div className="mt-8 flex gap-3">
                                        <button
                                            type="button"
                                            onClick={() => setStep(1)}
                                            className="rounded-2xl border border-black/10 px-5 py-4 font-black"
                                        >
                                            Back
                                        </button>

                                        <button
                                            type="button"
                                            disabled={
                                                estimating || !packageReady
                                            }
                                            onClick={estimateCourier}
                                            className="flex flex-1 items-center justify-center gap-2 rounded-2xl bg-[#ffb800] px-5 py-4 font-black disabled:opacity-40"
                                        >
                                            {estimating ? (
                                                <>
                                                    <Loader2 className="h-5 w-5 animate-spin" />
                                                    Pricing delivery...
                                                </>
                                            ) : (
                                                <>
                                                    See delivery options
                                                    <ArrowRight className="h-5 w-5" />
                                                </>
                                            )}
                                        </button>
                                    </div>
                                </>
                            )}

                            {step === 3 && (
                                <>
                                    <SectionHeading
                                        eyebrow="STEP 3"
                                        title="Choose your delivery."
                                        text="Pricing comes directly from the T-Ride courier engine."
                                    />

                                    <div className="mt-8 space-y-3">
                                        {estimates.map((estimate) => {
                                            const selected =
                                                selectedTypeId ===
                                                estimate.type_id;

                                            return (
                                                <button
                                                    key={estimate.type_id}
                                                    type="button"
                                                    onClick={() =>
                                                        setSelectedTypeId(
                                                            estimate.type_id,
                                                        )
                                                    }
                                                    className={`flex w-full items-center justify-between gap-4 rounded-[24px] border p-5 text-left transition ${
                                                        selected
                                                            ? 'border-[#ffb800] bg-[#ffb800]/10'
                                                            : 'border-black/5 bg-[#fafaf8]'
                                                    }`}
                                                >
                                                    <div className="flex items-center gap-4">
                                                        <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-black text-[#ffb800]">
                                                            <PackageCheck className="h-7 w-7" />
                                                        </div>

                                                        <div>
                                                            <div className="text-lg font-black">
                                                                {estimate.name}
                                                            </div>

                                                            <div className="mt-1 text-sm text-black/45">
                                                                {
                                                                    estimate.description
                                                                }
                                                            </div>

                                                            <div className="mt-1 flex items-center gap-2 text-xs font-bold text-black/40">
                                                                <Clock3 className="h-3.5 w-3.5" />
                                                                {estimate.eta}
                                                                {' • '}
                                                                {
                                                                    estimate.distance
                                                                }{' '}
                                                                {
                                                                    estimate.distance_unit
                                                                }
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div className="text-right">
                                                        <div className="text-2xl font-black">
                                                            $
                                                            {Number(
                                                                estimate.fare,
                                                            ).toFixed(2)}
                                                        </div>

                                                        <div className="mt-1 text-xs font-semibold text-black/40">
                                                            {estimate.city ??
                                                                'T-Ride'}
                                                        </div>
                                                    </div>
                                                </button>
                                            );
                                        })}
                                    </div>

                                    <div className="mt-8">
                                        <div className="flex items-center gap-2 text-sm font-black">
                                            <CreditCard className="h-4 w-4" />
                                            Payment
                                        </div>

                                        <div className="mt-3 grid grid-cols-3 gap-2">
                                            {['Card', 'Wallet', 'Cash'].map(
                                                (method) => (
                                                    <button
                                                        key={method}
                                                        type="button"
                                                        onClick={() =>
                                                            setPaymentMethod(
                                                                method,
                                                            )
                                                        }
                                                        className={`rounded-2xl border px-4 py-3 text-sm font-black ${
                                                            paymentMethod ===
                                                            method
                                                                ? 'border-black bg-black text-white'
                                                                : 'border-black/10'
                                                        }`}
                                                    >
                                                        {method}
                                                    </button>
                                                ),
                                            )}
                                        </div>
                                    </div>

                                    <div className="mt-8 flex gap-3">
                                        <button
                                            type="button"
                                            onClick={() => setStep(2)}
                                            className="rounded-2xl border border-black/10 px-5 py-4 font-black"
                                        >
                                            Back
                                        </button>

                                        <button
                                            type="button"
                                            disabled={booking}
                                            onClick={requestCourier}
                                            className="flex flex-1 items-center justify-center gap-2 rounded-2xl bg-[#ffb800] px-5 py-4 font-black disabled:opacity-50"
                                        >
                                            {booking ? (
                                                <>
                                                    <Loader2 className="h-5 w-5 animate-spin" />
                                                    Creating delivery...
                                                </>
                                            ) : customer ? (
                                                <>
                                                    Send with T-Ride
                                                    <ArrowRight className="h-5 w-5" />
                                                </>
                                            ) : (
                                                <>
                                                    Sign in to send
                                                    <ArrowRight className="h-5 w-5" />
                                                </>
                                            )}
                                        </button>
                                    </div>
                                </>
                            )}

                            {error && (
                                <div className="mt-6 rounded-2xl bg-red-50 p-4 text-sm font-bold text-red-700">
                                    {error}
                                </div>
                            )}

                            {message && (
                                <div className="mt-6 flex items-start gap-3 rounded-2xl bg-green-50 p-4 text-sm font-bold text-green-700">
                                    <CheckCircle2 className="h-5 w-5 shrink-0" />
                                    {message}
                                </div>
                            )}
                        </section>

                        <aside className="space-y-4">
                            <div className="rounded-[30px] bg-[#ffb800] p-7">
                                <ShieldCheck className="h-9 w-9" />

                                <h3 className="mt-5 text-2xl font-black">
                                    One T-Ride network.
                                </h3>

                                <p className="mt-3 text-sm leading-6 text-black/60">
                                    Courier requests use the same service zones,
                                    pricing architecture and dispatch operation
                                    as the T-Ride platform.
                                </p>
                            </div>

                            <div className="rounded-[30px] bg-black p-7 text-white">
                                <PackageCheck className="h-9 w-9 text-[#ffb800]" />

                                <h3 className="mt-5 text-xl font-black">
                                    Package information
                                </h3>

                                <div className="mt-5 space-y-3 text-sm text-white/50">
                                    <SummaryLine
                                        label="Size"
                                        value={packageSize}
                                    />

                                    <SummaryLine
                                        label="Weight"
                                        value={
                                            packageWeight
                                                ? `${packageWeight} lb`
                                                : 'Not specified'
                                        }
                                    />

                                    <SummaryLine
                                        label="Receiver"
                                        value={receiverName || 'Not entered'}
                                    />

                                    <SummaryLine
                                        label="Payment"
                                        value={paymentMethod}
                                    />
                                </div>
                            </div>
                        </aside>
                    </div>
                </main>
            </div>
        </>
    );
}

function StepBadge({
    number,
    label,
    active,
    complete,
}: {
    number: number;
    label: string;
    active: boolean;
    complete: boolean;
}) {
    return (
        <div
            className={`rounded-2xl px-4 py-3 text-center ${
                active
                    ? 'bg-[#ffb800] text-black'
                    : complete
                      ? 'bg-green-500/20 text-green-300'
                      : 'bg-white/10 text-white/45'
            }`}
        >
            <div className="text-xs font-black">{complete ? '✓' : number}</div>

            <div className="mt-1 text-xs font-bold">{label}</div>
        </div>
    );
}

function SectionHeading({
    eyebrow,
    title,
    text,
}: {
    eyebrow: string;
    title: string;
    text: string;
}) {
    return (
        <div>
            <div className="text-xs font-black tracking-[0.18em] text-[#b27f00]">
                {eyebrow}
            </div>

            <h2 className="mt-2 text-3xl font-black">{title}</h2>

            <p className="mt-2 text-sm leading-6 text-black/45">{text}</p>
        </div>
    );
}

function LocationFields({
    title,
    icon,
    address,
    setAddress,
    lat,
    setLat,
    lng,
    setLng,
}: {
    title: string;
    icon: React.ReactNode;
    address: string;
    setAddress: (value: string) => void;
    lat: string;
    setLat: (value: string) => void;
    lng: string;
    setLng: (value: string) => void;
}) {
    const handleAddressChange = (value: string) => {
        setAddress(value);

        // Coordinates must always correspond to the currently displayed address.
        setLat('');
        setLng('');
    };

    return (
        <div>
            <div className="flex items-center gap-2 text-sm font-black">
                <span className="text-[#b27f00]">{icon}</span>

                {title}
            </div>

            <PlacesAutocompleteInput
                value={address}
                onChange={handleAddressChange}
                onPlaceSelect={(place) => {
                    setAddress(place.address);

                    if (
                        typeof place.lat === 'number' &&
                        typeof place.lng === 'number'
                    ) {
                        setLat(String(place.lat));
                        setLng(String(place.lng));
                    } else {
                        setLat('');
                        setLng('');
                    }
                }}
                placeholder={`${title} address`}
                types={['geocode']}
                icon={icon}
                className="mt-3"
            />

            {address.trim() !== '' && (lat === '' || lng === '') && (
                <div className="mt-2 text-xs font-semibold text-[#8a6500]">
                    Select an address from the suggestions to confirm the
                    location.
                </div>
            )}
        </div>
    );
}

function TextField({
    label,
    value,
    setValue,
    placeholder,
    icon,
}: {
    label: string;
    value: string;
    setValue: (value: string) => void;
    placeholder: string;
    icon: React.ReactNode;
}) {
    return (
        <label>
            <div className="flex items-center gap-2 text-sm font-black">
                <span className="text-[#b27f00]">{icon}</span>
                {label}
            </div>

            <input
                value={value}
                onChange={(e) => setValue(e.target.value)}
                placeholder={placeholder}
                className="mt-2 w-full rounded-2xl border border-black/10 bg-[#fafaf8] px-4 py-3.5 outline-none focus:border-[#ffb800]"
            />
        </label>
    );
}

function TextArea({
    label,
    value,
    setValue,
    placeholder,
}: {
    label: string;
    value: string;
    setValue: (value: string) => void;
    placeholder: string;
}) {
    return (
        <label>
            <div className="text-sm font-black">{label}</div>

            <textarea
                value={value}
                onChange={(e) => setValue(e.target.value)}
                rows={4}
                placeholder={placeholder}
                className="mt-2 w-full resize-none rounded-2xl border border-black/10 bg-[#fafaf8] px-4 py-3.5 outline-none focus:border-[#ffb800]"
            />
        </label>
    );
}

function SummaryLine({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-center justify-between gap-4 border-b border-white/10 pb-3 last:border-0">
            <span>{label}</span>
            <span className="font-black text-white">{value}</span>
        </div>
    );
}
