import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

type Specs = {
    make?: string | null;
    model?: string | null;
    year?: number | null;
    color?: string | null;
    mileage?: number | null;
    transmission?: string | null;
    fuel_type?: string | null;
    seats?: number | null;
};

type Vehicle = {
    id: number;
    name: string;
    description?: string | null;
    price: number | string;
    price_unit?: string | null;
    location?: string | null;
    photos: string[];
    specifications?: Specs | null;
};

export default function VehicleDetail({
    vehicle,
}: {
    vehicle: Vehicle;
}) {
    const [active, setActive] = useState(0);
    const specs = vehicle.specifications;
    const price = Number(vehicle.price);

    const fields: Array<[string, string | number | null | undefined]> = [
        ['Make', specs?.make],
        ['Model', specs?.model],
        ['Year', specs?.year],
        ['Color', specs?.color],
        ['Mileage', specs?.mileage == null
            ? null
            : `${Number(specs.mileage).toLocaleString()} miles`],
        ['Transmission', specs?.transmission],
        ['Fuel', specs?.fuel_type],
        ['Seats', specs?.seats],
    ];

    return (
        <>
            <Head title={vehicle.name} />

            <main className="min-h-screen bg-[#f8f7f3] text-gray-900">
                <header className="border-b bg-white">
                    <nav className="mx-auto flex max-w-6xl items-center justify-between px-5 py-5">
                        <Link href="/" className="text-xl font-black">
                            T-RIDE
                        </Link>
                        <Link
                            href="/rental/vehicles"
                            className="text-sm font-semibold"
                        >
                            All Rental Vehicles
                        </Link>
                    </nav>
                </header>

                <div className="mx-auto max-w-6xl px-5 py-10">
                    <Link
                        href="/rental/vehicles"
                        className="text-sm font-semibold text-amber-800"
                    >
                        ← Back to vehicles
                    </Link>

                    <h1 className="mt-7 text-3xl font-black md:text-4xl">
                        {vehicle.name}
                    </h1>

                    <p className="mt-3 text-gray-600">
                        {vehicle.location || 'Location coming soon'}
                    </p>

                    <div className="mt-8 grid gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
                        <div className="space-y-7">
                            <div className="overflow-hidden rounded-3xl bg-gray-200">
                                {vehicle.photos.length ? (
                                    <img
                                        src={vehicle.photos[active]}
                                        alt={`${vehicle.name} photo ${active + 1}`}
                                        className="aspect-[16/10] w-full object-cover"
                                    />
                                ) : (
                                    <div className="flex aspect-[16/10] items-center justify-center">
                                        Photo coming soon
                                    </div>
                                )}
                            </div>

                            {vehicle.photos.length > 1 && (
                                <div className="grid grid-cols-5 gap-3">
                                    {vehicle.photos.map((photo, index) => (
                                        <button
                                            key={photo}
                                            type="button"
                                            onClick={() => setActive(index)}
                                            aria-label={`View photo ${index + 1}`}
                                            aria-pressed={active === index}
                                            className={`overflow-hidden rounded-xl border-2 ${
                                                active === index
                                                    ? 'border-amber-600'
                                                    : 'border-transparent'
                                            }`}
                                        >
                                            <img
                                                src={photo}
                                                alt={`Vehicle thumbnail ${index + 1}`}
                                                className="aspect-square w-full object-cover"
                                            />
                                        </button>
                                    ))}
                                </div>
                            )}

                            <section className="rounded-3xl bg-white p-7">
                                <h2 className="text-2xl font-bold">
                                    Vehicle Specifications
                                </h2>

                                <dl className="mt-6 grid gap-5 sm:grid-cols-2">
                                    {fields
                                        .filter(([, value]) =>
                                            value !== null &&
                                            value !== undefined &&
                                            value !== ''
                                        )
                                        .map(([label, value]) => (
                                            <div key={label}>
                                                <dt className="text-sm text-gray-500">
                                                    {label}
                                                </dt>
                                                <dd className="mt-1 font-semibold">
                                                    {value}
                                                </dd>
                                            </div>
                                        ))}
                                </dl>
                            </section>

                            {vehicle.description && (
                                <section className="rounded-3xl bg-white p-7">
                                    <h2 className="text-2xl font-bold">
                                        About This Vehicle
                                    </h2>
                                    <p className="mt-4 whitespace-pre-line leading-7 text-gray-600">
                                        {vehicle.description}
                                    </p>
                                </section>
                            )}
                        </div>

                        <aside>
                            <div className="rounded-3xl border bg-white p-7 shadow-sm lg:sticky lg:top-8">
                                <p className="text-sm text-gray-500">
                                    Starting at
                                </p>

                                <p className="mt-2 text-4xl font-black">
                                    {Number.isFinite(price)
                                        ? `$${price.toFixed(2)}`
                                        : 'Contact us'}
                                </p>

                                <p className="mt-1 text-gray-500">
                                    {vehicle.price_unit || 'per day'}
                                </p>

                                <div className="mt-7 rounded-xl bg-amber-50 p-5 text-center">
                                    <p className="font-bold text-amber-900">
                                        Reservations Coming Soon
                                    </p>
                                    <p className="mt-2 text-sm text-amber-800">
                                        Online bookings are not yet available.
                                    </p>
                                </div>

                                <p className="mt-5 text-xs leading-5 text-gray-500">
                                    Listing approval does not indicate
                                    that rental operations are active.
                                </p>
                            </div>
                        </aside>
                    </div>
                </div>
            </main>
        </>
    );
}
