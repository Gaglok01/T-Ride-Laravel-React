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
    price: string | number;
    price_unit?: string | null;
    location?: string | null;
    photos: string[];
    specifications?: Specs | null;
};

function VehicleCard({ vehicle }: { vehicle: Vehicle }) {
    const [photoIndex, setPhotoIndex] = useState(0);
    const specs = vehicle.specifications;
    const price = Number(vehicle.price);

    const specifications = [
        specs?.year,
        specs?.make,
        specs?.model,
        specs?.transmission,
        specs?.fuel_type,
        specs?.seats ? `${specs.seats} seats` : null,
    ].filter(Boolean).join(' · ');

    return (
        <article className="overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-sm">
            <div className="relative aspect-[16/10] bg-gray-100">
                {vehicle.photos.length > 0 ? (
                    <img
                        src={vehicle.photos[photoIndex]}
                        alt={vehicle.name}
                        loading="lazy"
                        className="h-full w-full object-cover"
                    />
                ) : (
                    <div className="flex h-full items-center justify-center text-gray-500">
                        Photo coming soon
                    </div>
                )}

                {vehicle.photos.length > 1 && (
                    <div className="absolute bottom-3 right-3 flex items-center gap-3 rounded-full bg-black/75 px-4 py-2 text-white">
                        <button
                            type="button"
                            aria-label="Previous photo"
                            onClick={() => setPhotoIndex(
                                (photoIndex - 1 + vehicle.photos.length)
                                % vehicle.photos.length
                            )}
                        >
                            &#8249;
                        </button>

                        <span className="text-xs">
                            {photoIndex + 1}/{vehicle.photos.length}
                        </span>

                        <button
                            type="button"
                            aria-label="Next photo"
                            onClick={() => setPhotoIndex(
                                (photoIndex + 1) % vehicle.photos.length
                            )}
                        >
                            &#8250;
                        </button>
                    </div>
                )}
            </div>

            <div className="space-y-4 p-6">
                <div className="flex items-start justify-between gap-4">
                    <h2 className="text-xl font-bold">
                        {vehicle.name}
                    </h2>

                    <div className="shrink-0 text-right">
                        <div className="text-xl font-black">
                            {Number.isFinite(price)
                                ? `$${price.toFixed(2)}`
                                : 'Contact us'}
                        </div>

                        <div className="text-xs text-gray-500">
                            {vehicle.price_unit || 'per day'}
                        </div>
                    </div>
                </div>

                {vehicle.location && (
                    <p className="text-sm text-gray-600">
                        📍 {vehicle.location}
                    </p>
                )}

                {specifications && (
                    <p className="text-sm text-gray-700">
                        {specifications}
                    </p>
                )}

                {vehicle.description && (
                    <p className="text-sm leading-6 text-gray-600">
                        {vehicle.description}
                    </p>
                )}

                <Link
                    href={`/rental/vehicles/${vehicle.id}`}
                    className="block rounded-xl border border-gray-200 px-4 py-3 text-center font-bold hover:border-amber-600"
                >
                    View Vehicle Details
                </Link>

                <div className="rounded-xl bg-amber-50 px-4 py-3 text-center text-sm font-semibold text-amber-900">
                    Reservations Coming Soon
                </div>
            </div>
        </article>
    );
}

export default function RentalCatalog({
    vehicles,
}: {
    vehicles: Vehicle[];
}) {
    return (
        <>
            <Head title="Rental Vehicles" />

            <main className="min-h-screen bg-[#f8f7f3] text-gray-900">
                <header className="border-b border-gray-200 bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-5">
                        <Link href="/" className="text-xl font-black">
                            T-RIDE
                        </Link>

                        <Link
                            href="/rental/owner"
                            className="text-sm font-semibold"
                        >
                            Rent Out Your Vehicle
                        </Link>
                    </div>
                </header>

                <section className="mx-auto max-w-6xl px-5 py-12">
                    <p className="text-sm font-bold uppercase tracking-widest text-amber-700">
                        T-Ride Rental Marketplace
                    </p>

                    <h1 className="mt-3 text-4xl font-black">
                        Explore Rental Vehicles
                    </h1>

                    <p className="mt-4 max-w-2xl text-gray-600">
                        Discover approved rental vehicles.
                        Online reservations are coming soon.
                    </p>

                    {vehicles.length > 0 ? (
                        <div className="mt-10 grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                            {vehicles.map((vehicle) => (
                                <VehicleCard
                                    key={vehicle.id}
                                    vehicle={vehicle}
                                />
                            ))}
                        </div>
                    ) : (
                        <div className="mt-10 rounded-2xl border bg-white p-10 text-center text-gray-600">
                            No approved vehicles available for display yet.
                        </div>
                    )}
                </section>
            </main>
        </>
    );
}
