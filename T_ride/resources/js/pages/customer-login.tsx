import { Head, Link, useForm } from '@inertiajs/react';
import { Car, Lock, LogIn, Mail, ShoppingBag } from 'lucide-react';

export default function CustomerLogin() {
    const redirect =
        typeof window !== 'undefined'
            ? new URLSearchParams(window.location.search).get('redirect') || '/customer'
            : '/customer';

    const safeRedirect = [
        '/ride',
        '/courier',
        '/checkout',
        '/products',
        '/vendors',
          '/customer',
        '/',
    ].includes(redirect)
        ? redirect
        : '/customer';

    const form = useForm({
        identifier: '',
        password: '',
        remember: false,
        redirect: safeRedirect,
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
                'identifier',
                'Your secure session could not be initialized. Refresh the page and try again.',
            );
            return;
        }

        try {
            const response = await fetch('/customer/login', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': decodeURIComponent(xsrfCookie),
                },
                body: JSON.stringify({
                    identifier: form.data.identifier,
                    password: form.data.password,
                    remember: form.data.remember,
                    redirect: form.data.redirect,
                }),
            });

            if (response.ok || response.redirected) {
                window.location.assign(form.data.redirect || '/customer');
                return;
            }

            const data = await response.json().catch(() => ({}));

            if (response.status === 419) {
                form.setError(
                    'identifier',
                    'Your session expired. Refresh the page and try again.',
                );
                return;
            }

            if (data?.errors?.identifier?.[0]) {
                form.setError('identifier', data.errors.identifier[0]);
            }

            if (data?.errors?.password?.[0]) {
                form.setError('password', data.errors.password[0]);
            }

            if (!data?.errors || Object.keys(data.errors).length === 0) {
                form.setError(
                    'identifier',
                    data?.message || 'Unable to sign in.',
                );
            }
        } catch {
            form.setError(
                'identifier',
                'Unable to connect. Please try again.',
            );
        }
    };

    return (
        <>
            <Head title="Sign in | T-Ride" />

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
                            href="/cart"
                            className="inline-flex items-center gap-2 rounded-xl bg-[#f7f7f5] px-4 py-2.5 text-sm font-bold"
                        >
                            <ShoppingBag className="h-4 w-4" />
                            Back to cart
                        </Link>
                    </div>
                </header>

                <main className="mx-auto flex min-h-[calc(100vh-80px)] max-w-6xl items-center justify-center px-5 py-12 lg:px-8">
                    <div className="w-full max-w-md rounded-[32px] bg-white p-7 shadow-xl ring-1 ring-black/5 md:p-8">
                        <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#ffb800]">
                            <LogIn className="h-6 w-6" />
                        </div>

                        <h1 className="mt-6 text-3xl font-black">
                            Welcome back.
                        </h1>

                        <p className="mt-2 text-sm leading-6 text-black/45">
                            Sign in with the same T-Ride customer account you
                            use in the app.
                        </p>

                        <form onSubmit={submit} className="mt-7 space-y-5">
                            <div>
                                <label className="mb-2 block text-sm font-bold">
                                    Email or phone number
                                </label>

                                <div className="relative">
                                    <Mail className="absolute top-1/2 left-4 h-5 w-5 -translate-y-1/2 text-black/30" />

                                    <input
                                        value={form.data.identifier}
                                        onChange={(e) =>
                                            form.setData(
                                                'identifier',
                                                e.target.value,
                                            )
                                        }
                                        className="w-full rounded-2xl border border-black/10 bg-[#fafaf8] py-3.5 pr-4 pl-12 outline-none focus:border-[#ffb800]"
                                        placeholder="Email or phone"
                                        autoComplete="username"
                                    />
                                </div>

                                {form.errors.identifier && (
                                    <div className="mt-2 text-sm font-semibold text-red-600">
                                        {form.errors.identifier}
                                    </div>
                                )}
                            </div>

                            <div>
                                <label className="mb-2 block text-sm font-bold">
                                    Password
                                </label>

                                <div className="relative">
                                    <Lock className="absolute top-1/2 left-4 h-5 w-5 -translate-y-1/2 text-black/30" />

                                    <input
                                        type="password"
                                        value={form.data.password}
                                        onChange={(e) =>
                                            form.setData(
                                                'password',
                                                e.target.value,
                                            )
                                        }
                                        className="w-full rounded-2xl border border-black/10 bg-[#fafaf8] py-3.5 pr-4 pl-12 outline-none focus:border-[#ffb800]"
                                        placeholder="Password"
                                        autoComplete="current-password"
                                    />
                                </div>

                                {form.errors.password && (
                                    <div className="mt-2 text-sm font-semibold text-red-600">
                                        {form.errors.password}
                                    </div>
                                )}
                            </div>

                            <label className="flex items-center gap-3 text-sm font-semibold text-black/60">
                                <input
                                    type="checkbox"
                                    checked={form.data.remember}
                                    onChange={(e) =>
                                        form.setData(
                                            'remember',
                                            e.target.checked,
                                        )
                                    }
                                    className="h-4 w-4"
                                />
                                Keep me signed in
                            </label>

                            <button
                                type="submit"
                                disabled={form.processing}
                                className="w-full rounded-2xl bg-[#ffb800] px-5 py-4 font-black disabled:opacity-50"
                            >
                                {form.processing
                                    ? 'Signing in...'
                                    : 'Sign in & continue'}
                            </button>
                        </form>

                        <div className="mt-6 border-t border-black/5 pt-5">
                            <p className="text-center text-sm text-black/45">
                                New to T-Ride?{' '}
                                <Link
                                    href={`/customer/register?redirect=${encodeURIComponent(safeRedirect)}`}
                                    className="font-black text-black"
                                >
                                    Create an account
                                </Link>
                            </p>
                        </div>
                    </div>
                </main>
            </div>
        </>
    );
}
