import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import {
    ArrowLeft,
    Car,
    Lock,
    Mail,
    Phone,
    User,
    UserPlus,
} from 'lucide-react';

function getRedirect() {
    if (typeof window === 'undefined') return '/';

    const value = new URLSearchParams(window.location.search).get('redirect');

    return [
        '/ride',
        '/courier',
        '/checkout',
        '/products',
        '/vendors',
        '/',
    ].includes(value ?? '')
        ? value!
        : '/';
}

export default function CustomerRegister() {
    const redirect = getRedirect();

    const form = useForm({
        name: '',
        email: '',
        phone_number: '',
        password: '',
        password_confirmation: '',
        redirect,
    });

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();

        form.clearErrors();

        const xsrfCookie = document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.split('=')
            .slice(1)
            .join('=');

        if (!xsrfCookie) {
            form.setError(
                'email',
                'Your secure session could not be initialized. Refresh the page and try again.',
            );
            return;
        }

        try {
            await axios.post(
                '/customer/register',
                {
                    name: form.data.name,
                    email: form.data.email,
                    phone_number: form.data.phone_number,
                    password: form.data.password,
                    password_confirmation: form.data.password_confirmation,
                    redirect: form.data.redirect,
                },
                {
                    withCredentials: true,
                    headers: {
                        'X-XSRF-TOKEN': decodeURIComponent(xsrfCookie),
                        'X-Requested-With': 'XMLHttpRequest',
                        Accept: 'application/json',
                    },
                },
            );

            window.location.assign(form.data.redirect || '/');
        } catch (error: any) {
            if (error?.response?.status === 419) {
                form.setError(
                    'email',
                    'Your session expired. Refresh the page and try again.',
                );
                return;
            }

            const errors = error?.response?.data?.errors ?? {};

            for (const field of ['name', 'email', 'phone_number', 'password']) {
                if (errors?.[field]?.[0]) {
                    form.setError(
                        field as 'name' | 'email' | 'phone_number' | 'password',
                        errors[field][0],
                    );
                }
            }

            if (Object.keys(errors).length === 0) {
                form.setError(
                    'email',
                    error?.response?.data?.message ??
                        'Unable to create account.',
                );
            }
        }
    };

    return (
        <>
            <Head title="Create account | T-Ride" />

            <div className="min-h-screen bg-[#f7f7f5] text-black">
                <header className="border-b border-black/5 bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-4 lg:px-8">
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
                            href={redirect}
                            className="inline-flex items-center gap-2 text-sm font-bold"
                        >
                            <ArrowLeft className="h-4 w-4" />
                            Back
                        </Link>
                    </div>
                </header>

                <main className="mx-auto flex max-w-6xl justify-center px-5 py-12 lg:px-8">
                    <div className="w-full max-w-lg rounded-[32px] bg-white p-7 shadow-xl ring-1 ring-black/5 md:p-8">
                        <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#ffb800]">
                            <UserPlus className="h-6 w-6" />
                        </div>

                        <h1 className="mt-6 text-3xl font-black">
                            Create your T-Ride account.
                        </h1>

                        <p className="mt-2 text-sm leading-6 text-black/45">
                            One account for rides, courier delivery and the
                            T-Ride marketplace.
                        </p>

                        <form onSubmit={submit} className="mt-7 space-y-4">
                            <Field
                                label="Full name"
                                icon={<User className="h-5 w-5" />}
                                value={form.data.name}
                                onChange={(value) =>
                                    form.setData('name', value)
                                }
                                error={form.errors.name}
                                autoComplete="name"
                            />

                            <Field
                                label="Email"
                                type="email"
                                icon={<Mail className="h-5 w-5" />}
                                value={form.data.email}
                                onChange={(value) =>
                                    form.setData('email', value)
                                }
                                error={form.errors.email}
                                autoComplete="email"
                            />

                            <Field
                                label="Phone number (optional)"
                                icon={<Phone className="h-5 w-5" />}
                                value={form.data.phone_number}
                                onChange={(value) =>
                                    form.setData('phone_number', value)
                                }
                                error={form.errors.phone_number}
                                autoComplete="tel"
                            />

                            <Field
                                label="Password"
                                type="password"
                                icon={<Lock className="h-5 w-5" />}
                                value={form.data.password}
                                onChange={(value) =>
                                    form.setData('password', value)
                                }
                                error={form.errors.password}
                                autoComplete="new-password"
                            />

                            <Field
                                label="Confirm password"
                                type="password"
                                icon={<Lock className="h-5 w-5" />}
                                value={form.data.password_confirmation}
                                onChange={(value) =>
                                    form.setData('password_confirmation', value)
                                }
                                autoComplete="new-password"
                            />

                            <button
                                type="submit"
                                disabled={form.processing}
                                className="w-full rounded-2xl bg-[#ffb800] px-5 py-4 font-black disabled:opacity-50"
                            >
                                {form.processing
                                    ? 'Creating account...'
                                    : 'Create account & continue'}
                            </button>
                        </form>

                        <div className="mt-6 border-t border-black/5 pt-5 text-center text-sm text-black/50">
                            Already have an account?{' '}
                            <Link
                                href={`/customer/login?redirect=${encodeURIComponent(redirect)}`}
                                className="font-black text-black"
                            >
                                Sign in
                            </Link>
                        </div>
                    </div>
                </main>
            </div>
        </>
    );
}

function Field({
    label,
    type = 'text',
    icon,
    value,
    onChange,
    error,
    autoComplete,
}: {
    label: string;
    type?: string;
    icon: React.ReactNode;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    autoComplete?: string;
}) {
    return (
        <div>
            <label className="mb-2 block text-sm font-bold">{label}</label>

            <div className="relative">
                <div className="absolute top-1/2 left-4 -translate-y-1/2 text-black/30">
                    {icon}
                </div>

                <input
                    type={type}
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    autoComplete={autoComplete}
                    className="w-full rounded-2xl border border-black/10 bg-[#fafaf8] py-3.5 pr-4 pl-12 outline-none focus:border-[#ffb800]"
                />
            </div>

            {error && (
                <div className="mt-2 text-sm font-semibold text-red-600">
                    {error}
                </div>
            )}
        </div>
    );
}
