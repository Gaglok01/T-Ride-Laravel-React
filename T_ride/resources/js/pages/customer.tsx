import axios from 'axios';
import { Head, Link, router } from '@inertiajs/react';
import {
    Car,
    KeyRound,
    ChevronRight,
    LogOut,
    PackageCheck,
    ShoppingBag,
    UserRound,
} from 'lucide-react';

type Customer = {
    id: number;
    name: string;
    email: string;
    phone_number?: string | null;
    address?: string | null;
    city?: string | null;
};

type Props = {
    customer: Customer;
};

export default function CustomerDashboard({ customer }: Props) {
    const firstName = customer.name?.split(' ')[0] || 'there';

    const logout = async () => {
        const xsrfCookie = document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.split('=')
            .slice(1)
            .join('=');

        try {
            await axios.post(
                '/customer/logout',
                {},
                {
                    withCredentials: true,
                    headers: xsrfCookie
                        ? {
                              'X-XSRF-TOKEN': decodeURIComponent(xsrfCookie),
                              'X-Requested-With': 'XMLHttpRequest',
                          }
                        : {},
                },
            );

            window.location.assign('/');
        } catch {
            router.visit('/');
        }
    };

    return (
        <>
            <Head title="My T-Ride" />

            <div className="min-h-screen bg-[#f7f7f5] text-black">
                <header className="border-b border-black/5 bg-white">
                    <div className="mx-auto flex max-w-7xl items-center justify-between px-5 py-4 lg:px-8">
                        <Link href="/" className="flex items-center gap-3">
                            <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#ffb800]">
                                <Car className="h-6 w-6" />
                            </div>

                            <div>
                                <div className="text-xl font-black">
                                    T-Ride
                                </div>
                                <div className="text-[11px] font-semibold text-black/45">
                                    Ride. Deliver. Move.
                                </div>
                            </div>
                        </Link>

                        <div className="flex items-center gap-3">
                            <div className="hidden text-right sm:block">
                                <div className="text-sm font-black">
                                    {customer.name}
                                </div>
                                <div className="text-xs text-black/45">
                                    Customer
                                </div>
                            </div>

                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-black text-sm font-black text-white">
                                {customer.name
                                    ?.split(' ')
                                    .map((part) => part[0])
                                    .join('')
                                    .slice(0, 2)
                                    .toUpperCase()}
                            </div>
                        </div>
                    </div>
                </header>

                <main className="mx-auto max-w-7xl px-5 py-10 lg:px-8">
                    <section className="rounded-[36px] bg-black p-8 text-white md:p-12">
                        <div className="max-w-2xl">
                            <div className="text-sm font-bold text-[#ffb800]">
                                MY T-RIDE
                            </div>

                            <h1 className="mt-3 text-4xl font-black tracking-tight md:text-5xl">
                                Welcome back, {firstName}.
                            </h1>

                            <p className="mt-4 max-w-xl text-white/55">
                                Where do you want to go, what do you want
                                delivered, or what can we move for you today?
                            </p>
                        </div>
                    </section>

                    <section className="mt-8">
                        <h2 className="text-xl font-black">
                            What would you like to do?
                        </h2>

                        <div className="mt-4 grid gap-4 md:grid-cols-3">
                            <ActionCard
                                href="/ride"
                                icon={<Car className="h-6 w-6" />}
                                title="Book a Ride"
                                text="Request T-Go, Comfort, XL or Elite."
                            />

                            <ActionCard
                                href="/vendors"
                                icon={<ShoppingBag className="h-6 w-6" />}
                                title="Order Food"
                                text="Browse restaurants and local vendors."
                            />

                            <ActionCard
                                href="/courier"
                                icon={<PackageCheck className="h-6 w-6" />}
                                title="Send a Package"
                                text="Send documents, parcels and local deliveries."
                            />

                            <ActionCard
                                href="/rental/owner"
                                icon={<KeyRound className="h-6 w-6" />}
                                title="Rental Owner"
                                text="Register as an owner or manage your rental vehicles."
                            />
                        </div>
                    </section>

                    <section className="mt-8 grid gap-5 lg:grid-cols-[1.4fr_.6fr]">
                        <div className="rounded-[28px] bg-white p-6 shadow-sm ring-1 ring-black/5">
                            <div className="flex items-center gap-3">
                                <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#ffb800]/15">
                                    <UserRound className="h-5 w-5" />
                                </div>

                                <div>
                                    <h2 className="font-black">
                                        Your T-Ride account
                                    </h2>
                                    <p className="text-sm text-black/45">
                                        Account used across T-Ride services.
                                    </p>
                                </div>
                            </div>

                            <div className="mt-6 grid gap-4 sm:grid-cols-2">
                                <AccountField
                                    label="Name"
                                    value={customer.name}
                                />
                                <AccountField
                                    label="Email"
                                    value={customer.email}
                                />
                                <AccountField
                                    label="Phone"
                                    value={customer.phone_number || 'Not set'}
                                />
                                <AccountField
                                    label="City"
                                    value={customer.city || 'Not set'}
                                />
                            </div>
                        </div>

                        <div className="rounded-[28px] bg-[#ffb800] p-6">
                            <h2 className="text-xl font-black">
                                Ready to move?
                            </h2>

                            <p className="mt-2 text-sm leading-6 text-black/60">
                                Access rides, marketplace and courier services
                                from one account.
                            </p>

                            <Link
                                href="/"
                                className="mt-6 flex items-center justify-between rounded-2xl bg-black px-5 py-4 font-black text-white"
                            >
                                Explore T-Ride
                                <ChevronRight className="h-5 w-5" />
                            </Link>
                        </div>
                    </section>

                    <div className="mt-8 flex justify-end">
                        <button
                            type="button"
                            onClick={logout}
                            className="inline-flex items-center gap-2 rounded-xl px-4 py-3 text-sm font-bold text-red-600 transition hover:bg-red-50"
                        >
                            <LogOut className="h-4 w-4" />
                            Sign out
                        </button>
                    </div>
                </main>
            </div>
        </>
    );
}

function ActionCard({
    href,
    icon,
    title,
    text,
}: {
    href: string;
    icon: React.ReactNode;
    title: string;
    text: string;
}) {
    return (
        <Link
            href={href}
            className="group rounded-[28px] bg-white p-6 shadow-sm ring-1 ring-black/5 transition hover:-translate-y-1 hover:shadow-lg"
        >
            <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#ffb800]">
                {icon}
            </div>

            <div className="mt-5 flex items-center justify-between">
                <h3 className="text-lg font-black">{title}</h3>
                <ChevronRight className="h-5 w-5 text-black/25 transition group-hover:translate-x-1" />
            </div>

            <p className="mt-2 text-sm leading-6 text-black/45">
                {text}
            </p>
        </Link>
    );
}

function AccountField({
    label,
    value,
}: {
    label: string;
    value: string;
}) {
    return (
        <div className="rounded-2xl bg-[#f7f7f5] p-4">
            <div className="text-xs font-bold uppercase tracking-wide text-black/35">
                {label}
            </div>
            <div className="mt-1 font-bold">{value}</div>
        </div>
    );
}
