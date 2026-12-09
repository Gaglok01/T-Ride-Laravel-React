import { PlacesAutocompleteInput } from '@/components/ui/places-autocomplete-input';
import { Head, Link } from '@inertiajs/react';
import axios from 'axios';
import {
    ArrowLeft,
    ArrowRight,
    Car,
    CircleDollarSign,
    Loader2,
    LocateFixed,
    MapPin,
    Navigation,
    Plus,
    ShieldCheck,
    WalletCards,
} from 'lucide-react';
import { useState } from 'react';

type Customer = {
    id: number;
    name: string;
    email?: string | null;
    phone_number?: string | null;
    address?: string | null;
    city?: string | null;
    lat?: number | null;
    lng?: number | null;
};

type Estimate = {
    type_id: number;
    name: string;
    image?: string | null;
    fare: number;
    distance: number;
    distance_unit: string;
    eta: string;
    surge_multiplier: number;
    surge_enabled: boolean;
    service_zone?: string | null;
    city?: string | null;
};

type Props = {
    customer?: Customer | null;
};

export default function Ride({ customer = null }: Props) {
    const [pickupAddress, setPickupAddress] = useState('');

    const [pickupLat, setPickupLat] = useState('');

    const [pickupLng, setPickupLng] = useState('');

    const [stopAddress, setStopAddress] = useState('');

    const [stopLat, setStopLat] = useState('');

    const [stopLng, setStopLng] = useState('');

    const [dropoffAddress, setDropoffAddress] = useState('');

    const [dropoffLat, setDropoffLat] = useState('');

    const [dropoffLng, setDropoffLng] = useState('');

    const [estimates, setEstimates] = useState<Estimate[]>([]);

    const [selectedTypeId, setSelectedTypeId] = useState<number | null>(null);

    const [paymentMethod, setPaymentMethod] = useState('Card');

    const [estimating, setEstimating] = useState(false);

    const [booking, setBooking] = useState(false);

    const [message, setMessage] = useState('');

    const [error, setError] = useState('');

    const canEstimate =
        pickupLat.trim() !== '' &&
        pickupLng.trim() !== '' &&
        dropoffLat.trim() !== '' &&
        dropoffLng.trim() !== '';

    const estimateRide = async () => {
        if (!canEstimate) {
            setError('Pickup and destination coordinates are required.');
            return;
        }

        setEstimating(true);
        setError('');
        setMessage('');

        try {
            const response = await axios.post('/ride/estimate', {
                pickup_lat: Number(pickupLat),
                pickup_lng: Number(pickupLng),

                stop_lat: stopLat.trim() !== '' ? Number(stopLat) : null,

                stop_lng: stopLng.trim() !== '' ? Number(stopLng) : null,

                dropoff_lat: Number(dropoffLat),
                dropoff_lng: Number(dropoffLng),
            });

            const items = response.data?.data ?? [];

            setEstimates(items);

            if (items.length > 0 && selectedTypeId === null) {
                setSelectedTypeId(items[0].type_id);
            }

            if (items.length === 0) {
                setError('No ride options are available for this route.');
            }
        } catch (err: any) {
            setError(
                err?.response?.data?.message ?? 'Unable to estimate this ride.',
            );
        } finally {
            setEstimating(false);
        }
    };

    const requestRide = async () => {
        if (!customer) {
            window.location.href = '/customer/login?redirect=/ride';
            return;
        }

        if (!selectedTypeId) {
            setError('Choose a ride option first.');
            return;
        }

        if (!pickupAddress.trim() || !dropoffAddress.trim()) {
            setError('Pickup and destination addresses are required.');
            return;
        }

        setBooking(true);
        setError('');
        setMessage('');

        try {
            const response = await axios.post('/ride/request', {
                pickup_address: pickupAddress.trim(),

                pickup_lat: Number(pickupLat),

                pickup_lng: Number(pickupLng),

                stop_address: stopAddress.trim() || null,

                stop_lat: stopLat.trim() !== '' ? Number(stopLat) : null,

                stop_lng: stopLng.trim() !== '' ? Number(stopLng) : null,

                dropoff_address: dropoffAddress.trim(),

                dropoff_lat: Number(dropoffLat),

                dropoff_lng: Number(dropoffLng),

                vehicle_type_id: selectedTypeId,

                payment_method: paymentMethod,
            });

            setMessage(response.data?.message ?? 'Ride requested.');
        } catch (err: any) {
            if (err?.response?.status === 401) {
                window.location.href = '/customer/login?redirect=/ride';
                return;
            }

            setError(err?.response?.data?.message ?? 'Unable to request ride.');
        } finally {
            setBooking(false);
        }
    };

    return (
        <>
            <Head title="Book a Ride | T-Ride" />

            <div className="min-h-screen bg-[#f7f7f5] text-black">
                <header className="border-b border-black/5 bg-white">
                    <div className="mx-auto flex max-w-7xl items-center justify-between px-5 py-4 lg:px-8">
                        <Link href="/" className="flex items-center gap-3">
                            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#ffb800]">
                                <Car className="h-6 w-6" />
                            </div>

                            <div>
                                <div className="text-xl font-black">T-Ride</div>

                                <div className="text-[11px] font-semibold text-black/45">
                                    Ride. Deliver. Move.
                                </div>
                            </div>
                        </Link>

                        <Link
                            href="/"
                            className="inline-flex items-center gap-2 rounded-xl bg-[#f7f7f5] px-4 py-2.5 text-sm font-bold"
                        >
                            <ArrowLeft className="h-4 w-4" />
                            Home
                        </Link>
                    </div>
                </header>

                <main className="mx-auto max-w-7xl px-5 py-10 lg:px-8">
                    <div className="grid gap-8 lg:grid-cols-[.88fr_1.12fr]">
                        <section>
                            <div className="rounded-[34px] bg-black p-7 text-white md:p-9">
                                <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#ffb800] text-black">
                                    <Navigation className="h-7 w-7" />
                                </div>

                                <h1 className="mt-6 text-4xl font-black tracking-tight">
                                    Where are you going?
                                </h1>

                                <p className="mt-3 max-w-xl leading-7 text-white/50">
                                    Enter your trip details and T-Ride will show
                                    the available ride options for your pickup
                                    zone.
                                </p>

                                <div className="mt-8 space-y-5">
                                    <LocationBlock
                                        title="Pickup"
                                        icon={<LocateFixed />}
                                        address={pickupAddress}
                                        setAddress={setPickupAddress}
                                        lat={pickupLat}
                                        setLat={setPickupLat}
                                        lng={pickupLng}
                                        setLng={setPickupLng}
                                    />

                                    <LocationBlock
                                        title="Stop (optional)"
                                        icon={<Plus />}
                                        address={stopAddress}
                                        setAddress={setStopAddress}
                                        lat={stopLat}
                                        setLat={setStopLat}
                                        lng={stopLng}
                                        setLng={setStopLng}
                                        optional
                                    />

                                    <LocationBlock
                                        title="Destination"
                                        icon={<MapPin />}
                                        address={dropoffAddress}
                                        setAddress={setDropoffAddress}
                                        lat={dropoffLat}
                                        setLat={setDropoffLat}
                                        lng={dropoffLng}
                                        setLng={setDropoffLng}
                                    />
                                </div>

                                <button
                                    type="button"
                                    onClick={estimateRide}
                                    disabled={estimating || !canEstimate}
                                    className="mt-7 flex w-full items-center justify-center gap-2 rounded-2xl bg-[#ffb800] px-5 py-4 font-black text-black disabled:opacity-40"
                                >
                                    {estimating ? (
                                        <>
                                            <Loader2 className="h-5 w-5 animate-spin" />
                                            Estimating...
                                        </>
                                    ) : (
                                        <>
                                            See ride options
                                            <ArrowRight className="h-5 w-5" />
                                        </>
                                    )}
                                </button>
                            </div>

                            <div className="mt-5 rounded-[28px] bg-white p-6 shadow-sm ring-1 ring-black/5">
                                <div className="flex items-center gap-3">
                                    <ShieldCheck className="h-6 w-6 text-[#b27f00]" />

                                    <div>
                                        <div className="font-black">
                                            Connected to T-Ride pricing
                                        </div>

                                        <div className="text-sm text-black/45">
                                            Service zones, pricing rules and
                                            surge settings come from the same
                                            engine used by the T-Ride app.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section>
                            <div className="rounded-[34px] bg-white p-7 shadow-sm ring-1 ring-black/5 md:p-9">
                                <div className="flex items-center justify-between gap-4">
                                    <div>
                                        <div className="text-xs font-black tracking-[0.18em] text-[#b27f00]">
                                            T-RIDE OPTIONS
                                        </div>

                                        <h2 className="mt-2 text-3xl font-black">
                                            Choose your ride.
                                        </h2>
                                    </div>

                                    {customer ? (
                                        <div className="rounded-full bg-green-100 px-4 py-2 text-xs font-black text-green-700">
                                            SIGNED IN
                                        </div>
                                    ) : (
                                        <Link
                                            href="/customer/login"
                                            className="rounded-full bg-black/5 px-4 py-2 text-xs font-black"
                                        >
                                            SIGN IN
                                        </Link>
                                    )}
                                </div>

                                {estimates.length > 0 ? (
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
                                                            : 'border-black/5 bg-[#fafaf8] hover:border-black/15'
                                                    }`}
                                                >
                                                    <div className="flex items-center gap-4">
                                                        <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-black text-[#ffb800]">
                                                            <Car className="h-7 w-7" />
                                                        </div>

                                                        <div>
                                                            <div className="text-lg font-black">
                                                                {estimate.name}
                                                            </div>

                                                            <div className="mt-1 text-sm text-black/45">
                                                                {estimate.eta}
                                                                {' • '}
                                                                {
                                                                    estimate.distance
                                                                }{' '}
                                                                {
                                                                    estimate.distance_unit
                                                                }
                                                            </div>

                                                            {estimate.surge_multiplier >
                                                                1 && (
                                                                <div className="mt-1 text-xs font-black text-[#b27f00]">
                                                                    Surge{' '}
                                                                    {estimate.surge_multiplier.toFixed(
                                                                        2,
                                                                    )}
                                                                    ×
                                                                </div>
                                                            )}
                                                        </div>
                                                    </div>

                                                    <div className="text-right">
                                                        <div className="text-xl font-black">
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
                                ) : (
                                    <div className="mt-8 rounded-[28px] border border-dashed border-black/10 bg-[#fafaf8] p-10 text-center">
                                        <Car className="mx-auto h-10 w-10 text-black/20" />

                                        <div className="mt-4 font-black">
                                            Your ride options will appear here.
                                        </div>

                                        <p className="mx-auto mt-2 max-w-sm text-sm leading-6 text-black/40">
                                            Enter a pickup and destination, then
                                            request an estimate.
                                        </p>
                                    </div>
                                )}

                                {estimates.length > 0 && (
                                    <>
                                        <div className="mt-8">
                                            <div className="text-sm font-black">
                                                Payment method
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
                                                                    : 'border-black/10 bg-white'
                                                            }`}
                                                        >
                                                            {method}
                                                        </button>
                                                    ),
                                                )}
                                            </div>
                                        </div>

                                        <button
                                            type="button"
                                            onClick={requestRide}
                                            disabled={booking}
                                            className="mt-7 flex w-full items-center justify-center gap-2 rounded-2xl bg-[#ffb800] px-5 py-4 font-black disabled:opacity-50"
                                        >
                                            {booking ? (
                                                <>
                                                    <Loader2 className="h-5 w-5 animate-spin" />
                                                    Requesting ride...
                                                </>
                                            ) : customer ? (
                                                <>
                                                    Request T-Ride
                                                    <ArrowRight className="h-5 w-5" />
                                                </>
                                            ) : (
                                                <>
                                                    Sign in to request
                                                    <ArrowRight className="h-5 w-5" />
                                                </>
                                            )}
                                        </button>
                                    </>
                                )}

                                {error && (
                                    <div className="mt-5 rounded-2xl bg-red-50 p-4 text-sm font-bold text-red-700">
                                        {error}
                                    </div>
                                )}

                                {message && (
                                    <div className="mt-5 rounded-2xl bg-green-50 p-4 text-sm font-bold text-green-700">
                                        {message}
                                    </div>
                                )}
                            </div>

                            <div className="mt-5 grid gap-3 sm:grid-cols-2">
                                <MiniInfo
                                    icon={<CircleDollarSign />}
                                    title="Real pricing"
                                    text="Calculated from your active T-Ride service zone."
                                />

                                <MiniInfo
                                    icon={<WalletCards />}
                                    title="Flexible payment"
                                    text="Card, Wallet or Cash according to the current ride flow."
                                />
                            </div>
                        </section>
                    </div>
                </main>
            </div>
        </>
    );
}

function LocationBlock({
    title,
    icon,
    address,
    setAddress,
    lat,
    setLat,
    lng,
    setLng,
    optional = false,
}: {
    title: string;
    icon: React.ReactNode;
    address: string;
    setAddress: (value: string) => void;
    lat: string;
    setLat: (value: string) => void;
    lng: string;
    setLng: (value: string) => void;
    optional?: boolean;
}) {
    const handleAddressChange = (value: string) => {
        setAddress(value);

        // A typed address is not considered geographically resolved until
        // the customer selects a Google Places suggestion.
        setLat('');
        setLng('');
    };

    return (
        <div>
            <div className="mb-2 flex items-center gap-2 text-sm font-black">
                <span className="text-[#ffb800]">{icon}</span>

                {title}

                {optional && (
                    <span className="font-semibold text-white/30">
                        Optional
                    </span>
                )}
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
            />

            {address.trim() !== '' && (lat === '' || lng === '') && (
                <div className="mt-2 text-xs font-semibold text-amber-300/80">
                    Select an address from the suggestions to confirm the
                    location.
                </div>
            )}
        </div>
    );
}

function MiniInfo({
    icon,
    title,
    text,
}: {
    icon: React.ReactNode;
    title: string;
    text: string;
}) {
    return (
        <div className="rounded-[24px] bg-white p-5 shadow-sm ring-1 ring-black/5">
            <div className="text-[#b27f00]">{icon}</div>

            <div className="mt-3 font-black">{title}</div>

            <div className="mt-1 text-sm leading-6 text-black/45">{text}</div>
        </div>
    );
}
