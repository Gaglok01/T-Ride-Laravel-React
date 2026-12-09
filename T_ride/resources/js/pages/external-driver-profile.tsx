import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Props = {
    token: string;
};

type ProfileForm = {
    address: string;
    address_line2: string;
    city: string;
    state: string;
    postal_code: string;

    vehicle_make: string;
    vehicle_model: string;
    vehicle_year: string;
    vehicle_color: string;
    license_plate: string;
    plate_state: string;

    drivers_license_number: string;
    drivers_license_state: string;
    drivers_license_expiration: string;

    insurance_company: string;
    insurance_policy_number: string;
    insurance_expiration: string;
};

const emptyForm: ProfileForm = {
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
};

export default function ExternalDriverProfile({ token }: Props) {
    const [driverName, setDriverName] = useState('');
    const [form, setForm] = useState<ProfileForm>(emptyForm);

    const [loading, setLoading] = useState(true);
    const [working, setWorking] = useState(false);

    const [error, setError] = useState<string | null>(null);
    const [message, setMessage] = useState<string | null>(null);

    const [completed, setCompleted] = useState(false);

    const apiUrl = `/api/external-driver/profile/${token}`;

    const updateField = (field: keyof ProfileForm, value: string) => {
        setForm((current) => ({
            ...current,
            [field]: value,
        }));
    };

    useEffect(() => {
        const loadProfile = async () => {
            setLoading(true);
            setError(null);

            try {
                const response = await fetch(apiUrl, {
                    headers: {
                        Accept: 'application/json',
                    },
                });

                const json = await response.json();

                if (!response.ok || !json.status) {
                    throw new Error(
                        json.message ??
                            'This profile update link is invalid or has expired.',
                    );
                }

                const driver = json.data?.driver ?? {};

                setDriverName(driver.name ?? '');

                setForm({
                    address: driver.address ?? '',
                    address_line2: driver.address_line2 ?? '',
                    city: driver.city ?? '',
                    state: driver.state ?? '',
                    postal_code: driver.postal_code ?? '',

                    vehicle_make: driver.vehicle_make ?? '',
                    vehicle_model: driver.vehicle_model ?? '',
                    vehicle_year:
                        driver.vehicle_year != null
                            ? String(driver.vehicle_year)
                            : '',
                    vehicle_color: driver.vehicle_color ?? '',
                    license_plate: driver.license_plate ?? '',
                    plate_state: driver.plate_state ?? '',

                    drivers_license_number: driver.drivers_license_number ?? '',
                    drivers_license_state: driver.drivers_license_state ?? '',
                    drivers_license_expiration:
                        driver.drivers_license_expiration ?? '',

                    insurance_company: driver.insurance_company ?? '',
                    insurance_policy_number:
                        driver.insurance_policy_number ?? '',
                    insurance_expiration: driver.insurance_expiration ?? '',
                });
            } catch (e) {
                setError(
                    e instanceof Error
                        ? e.message
                        : 'Unable to load your driver profile.',
                );
            } finally {
                setLoading(false);
            }
        };

        void loadProfile();
    }, [token]);

    const saveProfile = async () => {
        if (working) {
            return;
        }

        setWorking(true);
        setError(null);
        setMessage(null);

        try {
            const response = await fetch(apiUrl, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    ...form,
                    vehicle_year: form.vehicle_year
                        ? Number(form.vehicle_year)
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
                    json.message ?? 'Unable to update your driver profile.',
                );
            }

            setCompleted(true);
            setMessage(
                'Your T-Ride driver profile has been updated successfully.',
            );
        } catch (e) {
            setError(
                e instanceof Error
                    ? e.message
                    : 'Unable to update your driver profile.',
            );
        } finally {
            setWorking(false);
        }
    };

    const inputClass =
        'w-full rounded-xl border border-neutral-700 bg-neutral-900 px-4 py-3 text-white outline-none transition focus:border-yellow-400';

    if (loading) {
        return (
            <>
                <Head title="T-Ride Driver Profile" />

                <main className="min-h-screen bg-neutral-950 px-4 py-12 text-white">
                    <div className="mx-auto max-w-2xl">
                        <div className="rounded-3xl border border-neutral-800 bg-neutral-900/60 p-8 text-center">
                            <p className="font-bold text-yellow-400">T-Ride</p>

                            <p className="mt-3 text-neutral-400">
                                Loading your secure driver profile...
                            </p>
                        </div>
                    </div>
                </main>
            </>
        );
    }

    if (completed) {
        return (
            <>
                <Head title="T-Ride Driver Profile Updated" />

                <main className="min-h-screen bg-neutral-950 px-4 py-12 text-white">
                    <div className="mx-auto max-w-2xl">
                        <div className="rounded-3xl border border-green-800 bg-neutral-900 p-8 text-center">
                            <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-green-900/50 text-2xl">
                                ✓
                            </div>

                            <p className="mt-5 text-xs font-black tracking-[0.25em] text-yellow-400 uppercase">
                                T-Ride
                            </p>

                            <h1 className="mt-2 text-2xl font-black">
                                Profile Updated
                            </h1>

                            <p className="mt-4 text-neutral-300">{message}</p>

                            <p className="mt-3 text-sm text-neutral-500">
                                This secure update link has now been closed and
                                cannot be reused.
                            </p>
                        </div>
                    </div>
                </main>
            </>
        );
    }

    if (error && !driverName) {
        return (
            <>
                <Head title="T-Ride Driver Profile" />

                <main className="min-h-screen bg-neutral-950 px-4 py-12 text-white">
                    <div className="mx-auto max-w-2xl">
                        <div className="rounded-3xl border border-red-900 bg-neutral-900 p-8">
                            <p className="text-xs font-black tracking-[0.25em] text-yellow-400 uppercase">
                                T-Ride
                            </p>

                            <h1 className="mt-2 text-2xl font-black">
                                Driver Profile
                            </h1>

                            <p className="mt-5 text-red-300">{error}</p>

                            <p className="mt-3 text-sm text-neutral-500">
                                Please contact T-Ride if you need a new secure
                                profile update link.
                            </p>
                        </div>
                    </div>
                </main>
            </>
        );
    }

    return (
        <>
            <Head title="T-Ride Driver Profile" />

            <main className="min-h-screen bg-neutral-950 px-4 py-8 text-white sm:py-12">
                <div className="mx-auto max-w-2xl">
                    <header className="mb-6 text-center">
                        <p className="text-xs font-black tracking-[0.25em] text-yellow-400 uppercase">
                            T-Ride Secure Driver Portal
                        </p>

                        <h1 className="mt-2 text-3xl font-black">
                            Update Your Driver Profile
                        </h1>

                        {driverName && (
                            <p className="mt-2 text-neutral-300">
                                {driverName}
                            </p>
                        )}

                        <p className="mt-3 text-sm text-neutral-500">
                            Please review and complete your current driver
                            information.
                        </p>
                    </header>

                    {error && (
                        <div className="mb-5 rounded-2xl border border-red-900 bg-red-950/40 p-4 text-sm text-red-200">
                            {error}
                        </div>
                    )}

                    <div className="space-y-6 rounded-3xl border border-neutral-800 bg-neutral-900/60 p-5 sm:p-7">
                        <section>
                            <h2 className="mb-3 font-black text-yellow-400">
                                Address
                            </h2>

                            <div className="grid gap-3">
                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="Street address"
                                    value={form.address}
                                    onChange={(e) =>
                                        updateField('address', e.target.value)
                                    }
                                />

                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="Apartment / Suite (optional)"
                                    value={form.address_line2}
                                    onChange={(e) =>
                                        updateField(
                                            'address_line2',
                                            e.target.value,
                                        )
                                    }
                                />

                                <div className="grid gap-3 sm:grid-cols-3">
                                    <input
                                        className={inputClass}
                                        type="text"
                                        placeholder="City"
                                        value={form.city}
                                        onChange={(e) =>
                                            updateField('city', e.target.value)
                                        }
                                    />

                                    <input
                                        className={inputClass}
                                        type="text"
                                        placeholder="State"
                                        value={form.state}
                                        onChange={(e) =>
                                            updateField('state', e.target.value)
                                        }
                                    />

                                    <input
                                        className={inputClass}
                                        type="text"
                                        placeholder="ZIP"
                                        value={form.postal_code}
                                        onChange={(e) =>
                                            updateField(
                                                'postal_code',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        </section>

                        <section className="border-t border-neutral-800 pt-6">
                            <h2 className="mb-3 font-black text-yellow-400">
                                Vehicle
                            </h2>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="Make"
                                    value={form.vehicle_make}
                                    onChange={(e) =>
                                        updateField(
                                            'vehicle_make',
                                            e.target.value,
                                        )
                                    }
                                />

                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="Model"
                                    value={form.vehicle_model}
                                    onChange={(e) =>
                                        updateField(
                                            'vehicle_model',
                                            e.target.value,
                                        )
                                    }
                                />

                                <input
                                    className={inputClass}
                                    type="number"
                                    min="1980"
                                    max={new Date().getFullYear() + 1}
                                    placeholder="Year"
                                    value={form.vehicle_year}
                                    onChange={(e) =>
                                        updateField(
                                            'vehicle_year',
                                            e.target.value,
                                        )
                                    }
                                />

                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="Color"
                                    value={form.vehicle_color}
                                    onChange={(e) =>
                                        updateField(
                                            'vehicle_color',
                                            e.target.value,
                                        )
                                    }
                                />

                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="License plate"
                                    value={form.license_plate}
                                    onChange={(e) =>
                                        updateField(
                                            'license_plate',
                                            e.target.value,
                                        )
                                    }
                                />

                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="Plate state"
                                    value={form.plate_state}
                                    onChange={(e) =>
                                        updateField(
                                            'plate_state',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                        </section>

                        <section className="border-t border-neutral-800 pt-6">
                            <h2 className="mb-3 font-black text-yellow-400">
                                Driver License
                            </h2>

                            <div className="grid gap-3">
                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="Driver license number"
                                    value={form.drivers_license_number}
                                    onChange={(e) =>
                                        updateField(
                                            'drivers_license_number',
                                            e.target.value,
                                        )
                                    }
                                />

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <input
                                        className={inputClass}
                                        type="text"
                                        placeholder="License state"
                                        value={form.drivers_license_state}
                                        onChange={(e) =>
                                            updateField(
                                                'drivers_license_state',
                                                e.target.value,
                                            )
                                        }
                                    />

                                    <div>
                                        <label className="mb-2 block text-xs font-semibold text-neutral-400">
                                            License expiration
                                        </label>

                                        <input
                                            className={inputClass}
                                            type="date"
                                            value={
                                                form.drivers_license_expiration
                                            }
                                            onChange={(e) =>
                                                updateField(
                                                    'drivers_license_expiration',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section className="border-t border-neutral-800 pt-6">
                            <h2 className="mb-3 font-black text-yellow-400">
                                Insurance
                            </h2>

                            <div className="grid gap-3">
                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="Insurance company"
                                    value={form.insurance_company}
                                    onChange={(e) =>
                                        updateField(
                                            'insurance_company',
                                            e.target.value,
                                        )
                                    }
                                />

                                <input
                                    className={inputClass}
                                    type="text"
                                    placeholder="Policy number"
                                    value={form.insurance_policy_number}
                                    onChange={(e) =>
                                        updateField(
                                            'insurance_policy_number',
                                            e.target.value,
                                        )
                                    }
                                />

                                <div>
                                    <label className="mb-2 block text-xs font-semibold text-neutral-400">
                                        Insurance expiration
                                    </label>

                                    <input
                                        className={inputClass}
                                        type="date"
                                        value={form.insurance_expiration}
                                        onChange={(e) =>
                                            updateField(
                                                'insurance_expiration',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        </section>

                        <button
                            type="button"
                            disabled={working}
                            onClick={() => void saveProfile()}
                            className="w-full rounded-2xl bg-yellow-400 px-5 py-4 text-lg font-black text-black transition hover:bg-yellow-300 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {working
                                ? 'Saving Profile...'
                                : 'Save Driver Profile'}
                        </button>

                        <p className="text-center text-xs text-neutral-500">
                            Your license, insurance, and home address are used
                            by T-Ride for driver verification and are not shown
                            to passengers.
                        </p>
                    </div>

                    <footer className="mt-6 text-center text-xs text-neutral-600">
                        T-Ride LLC · Secure Driver Profile
                    </footer>
                </div>
            </main>
        </>
    );
}
