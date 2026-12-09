import { Head, Link } from '@inertiajs/react';
import { ArrowRight, CarFront, KeyRound } from 'lucide-react';

export default function RentalHub() {
    return (
        <>
            <Head title="Rental | T-Ride" />

            <main className="min-h-screen bg-[#f8f7f3] text-gray-900">
                <header className="border-b bg-white">
                    <nav className="mx-auto flex max-w-6xl items-center justify-between px-5 py-5">
                        <Link href="/" className="text-xl font-black">
                            T-RIDE
                        </Link>
                        <Link href="/" className="text-sm font-semibold text-amber-800">
                            Back to Home
                        </Link>
                    </nav>
                </header>

                <section className="mx-auto max-w-6xl px-5 py-14 md:py-20">
                    <p className="text-sm font-black uppercase tracking-widest text-amber-700">
                        T-Ride Rental Marketplace
                    </p>

                    <h1 className="mt-4 text-4xl font-black md:text-5xl">
                        What would you like to do?
                    </h1>

                    <p className="mt-5 max-w-2xl text-lg leading-8 text-gray-600">
                        Browse rental vehicles or manage your own
                        vehicle listings through T-Ride.
                    </p>

                    <div className="mt-12 grid gap-6 md:grid-cols-2">
                        <Link
                            href="/rental/vehicles"
                            className="group flex flex-col rounded-3xl border border-gray-200 bg-white p-8 shadow-sm transition hover:border-amber-500 hover:shadow-lg md:p-10"
                        >
                            <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-amber-100 text-amber-800">
                                <CarFront className="h-8 w-8" />
                            </div>

                            <h2 className="mt-8 text-3xl font-black">
                                Browse Vehicles
                            </h2>

                            <p className="mt-4 flex-1 leading-7 text-gray-600">
                                View approved rental vehicles, photos,
                                daily rates and vehicle specifications.
                            </p>

                            <span className="mt-8 inline-flex items-center gap-2 font-bold text-amber-800">
                                Explore Vehicle Catalog
                                <ArrowRight className="h-5 w-5 transition group-hover:translate-x-1" />
                            </span>
                        </Link>

                        <Link
                            href="/rental/owner"
                            className="group flex flex-col rounded-3xl border border-gray-200 bg-white p-8 shadow-sm transition hover:border-amber-500 hover:shadow-lg md:p-10"
                        >
                            <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-amber-100 text-amber-800">
                                <KeyRound className="h-8 w-8" />
                            </div>

                            <h2 className="mt-8 text-3xl font-black">
                                Rent Out Your Vehicle
                            </h2>

                            <p className="mt-4 flex-1 leading-7 text-gray-600">
                                Manage your rental owner profile,
                                vehicle details, photos and approvals.
                            </p>

                            <span className="mt-8 inline-flex items-center gap-2 font-bold text-amber-800">
                                Open Owner Portal
                                <ArrowRight className="h-5 w-5 transition group-hover:translate-x-1" />
                            </span>
                        </Link>
                    </div>

                    <div className="mt-10 rounded-2xl border border-amber-200 bg-amber-50 p-6">
                        <h2 className="font-bold text-amber-900">
                            Reservations Coming Soon
                        </h2>
                        <p className="mt-2 text-sm text-amber-800">
                            Rental bookings are not yet available.
                            Vehicle listings are for browsing only.
                        </p>
                    </div>
                </section>
            </main>
        </>
    );
}
