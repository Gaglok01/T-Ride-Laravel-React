import { FormEvent, useMemo, useState } from 'react'
import { Head, Link } from '@inertiajs/react'
import {
  ArrowLeft,
  Building2,
  CheckCircle2,
  Crown,
  Send,
  UserRound,
  UsersRound,
} from 'lucide-react'

type ApplicationType = 'driver' | 'vendor' | 'business' | 'fleet'

interface Props {
  applicationType: ApplicationType
}

const configs = {
  driver: {
    title: 'Become a T-Ride Driver',
    subtitle: 'Drive with T-Ride and help move people, packages and opportunities.',
    icon: UserRound,
  },

  vendor: {
    title: 'Become a T-Ride Vendor',
    subtitle: 'Bring your restaurant, store or local business to the T-Ride marketplace.',
    icon: Building2,
  },

  business: {
    title: 'Business Partners',
    subtitle: 'Build transportation and mobility solutions together with T-Ride.',
    icon: UsersRound,
  },

  fleet: {
    title: 'Fleet Partners',
    subtitle: 'Connect your fleet and transportation operations to the T-Ride network.',
    icon: Crown,
  },
}

export default function PartnerApplication({ applicationType }: Props) {
  const config = configs[applicationType]
  const Icon = config.icon

  const requiresCompany =
    applicationType === 'vendor' ||
    applicationType === 'business' ||
    applicationType === 'fleet'

  const [form, setForm] = useState({
    name: '',
    email: '',
    phone: '',
    company_name: '',
    website: '',
    city: '',
    state: '',
    country: 'United States',
    fleet_size: '',
    message: '',

    // Lightweight external-driver application fields.
    address: '',
    address_line2: '',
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
  })

  const [submitting, setSubmitting] = useState(false)
  const [success, setSuccess] = useState(false)
  const [error, setError] = useState('')

  const xsrfToken = useMemo(() => {
    if (typeof document === 'undefined') return ''

    const cookie = document.cookie
      .split('; ')
      .find(row => row.startsWith('XSRF-TOKEN='))

    if (!cookie) return ''

    return decodeURIComponent(
      cookie.split('=').slice(1).join('=')
    )
  }, [])

  const updateField = (field: string, value: string) => {
    setForm(current => ({
      ...current,
      [field]: value,
    }))
  }

  const submit = async (event: FormEvent) => {
    event.preventDefault()

    setSubmitting(true)
    setError('')

    try {
      const response = await fetch('/partner-applications', {
        method: 'POST',
        credentials: 'same-origin',

        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': xsrfToken,
        },

        body: JSON.stringify({
          type: applicationType,
          ...form,
          fleet_size:
            applicationType === 'fleet' && form.fleet_size
              ? Number(form.fleet_size)
              : null,
        }),
      })

      const data = await response.json()

      if (!response.ok) {
        const validationErrors = data?.errors as
          | Record<string, string[]>
          | undefined

        const firstValidationError = validationErrors
          ? Object.values(validationErrors)[0]?.[0]
          : undefined

        throw new Error(
          data?.message ||
          firstValidationError ||
          'Unable to submit application.'
        )
      }

      setSuccess(true)
    } catch (e: any) {
      setError(e?.message || 'Unable to submit application.')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <>
      <Head title={config.title} />

      <main className="min-h-screen bg-[#090909] text-white">
        <div className="mx-auto max-w-6xl px-5 py-8 lg:px-8">

          <Link
            href="/"
            className="inline-flex items-center gap-2 text-sm text-white/50 transition hover:text-white"
          >
            <ArrowLeft className="h-4 w-4" />
            Back to T-Ride
          </Link>

          <div className="mt-10 grid overflow-hidden rounded-[32px] border border-white/10 bg-white/[0.04] lg:grid-cols-[0.85fr_1.15fr]">

            <section className="bg-[#ffb800] p-8 text-black md:p-12">
              <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-black text-[#ffb800]">
                <Icon className="h-7 w-7" />
              </div>

              <h1 className="mt-8 text-4xl font-black tracking-tight md:text-5xl">
                {config.title}
              </h1>

              <p className="mt-5 max-w-lg text-lg leading-8 text-black/60">
                {config.subtitle}
              </p>

              <div className="mt-10 space-y-4 text-sm font-bold">
                <div className="flex gap-3">
                  <CheckCircle2 className="h-5 w-5 shrink-0" />
                  Submit your information securely
                </div>

                <div className="flex gap-3">
                  <CheckCircle2 className="h-5 w-5 shrink-0" />
                  T-Ride reviews every application
                </div>

                <div className="flex gap-3">
                  <CheckCircle2 className="h-5 w-5 shrink-0" />
                  Approved applicants receive onboarding instructions
                </div>
              </div>
            </section>

            <section className="p-6 md:p-10 lg:p-12">
              {success ? (
                <div className="flex min-h-[520px] flex-col items-center justify-center text-center">

                  <div className="flex h-20 w-20 items-center justify-center rounded-full bg-green-500/10 text-green-400">
                    <CheckCircle2 className="h-10 w-10" />
                  </div>

                  <h2 className="mt-6 text-3xl font-black">
                    Application received
                  </h2>

                  <p className="mt-3 max-w-md leading-7 text-white/50">
                    Thank you. Your application has been submitted to T-Ride for review.
                  </p>

                  <Link
                    href="/"
                    className="mt-8 rounded-2xl bg-[#ffb800] px-6 py-3 font-black text-black"
                  >
                    Return home
                  </Link>
                </div>
              ) : (
                <form onSubmit={submit} className="space-y-5">

                  <div>
                    <h2 className="text-2xl font-black">
                      Tell us about you
                    </h2>

                    <p className="mt-2 text-sm text-white/40">
                      Fields marked with * are required.
                    </p>
                  </div>

                  {error && (
                    <div className="rounded-xl border border-red-500/20 bg-red-500/10 p-4 text-sm text-red-400">
                      {error}
                    </div>
                  )}

                  <div className="grid gap-5 md:grid-cols-2">

                    <Field
                      label="Full Name *"
                      value={form.name}
                      onChange={value => updateField('name', value)}
                      required
                    />

                    <Field
                      label="Email *"
                      type="email"
                      value={form.email}
                      onChange={value => updateField('email', value)}
                      required
                    />

                    <Field
                      label="Phone"
                      value={form.phone}
                      onChange={value => updateField('phone', value)}
                    />

                    {requiresCompany && (
                      <Field
                        label="Business / Company Name *"
                        value={form.company_name}
                        onChange={value =>
                          updateField('company_name', value)
                        }
                        required
                      />
                    )}

                    {requiresCompany && (
                      <Field
                        label="Website"
                        value={form.website}
                        onChange={value =>
                          updateField('website', value)
                        }
                      />
                    )}

                    {applicationType === 'fleet' && (
                      <Field
                        label="Fleet Size"
                        type="number"
                        value={form.fleet_size}
                        onChange={value =>
                          updateField('fleet_size', value)
                        }
                      />
                    )}

                    {applicationType === 'driver' && (
                      <>
                        <div className="md:col-span-2 mt-2">
                          <h3 className="text-lg font-black text-[#ffb800]">
                            Address
                          </h3>
                        </div>

                        <div className="md:col-span-2">
                          <Field
                            label="Street Address *"
                            value={form.address}
                            onChange={value =>
                              updateField('address', value)
                            }
                            required
                          />
                        </div>

                        <Field
                          label="Apt / Unit"
                          value={form.address_line2}
                          onChange={value =>
                            updateField('address_line2', value)
                          }
                        />

                        <Field
                          label="ZIP Code *"
                          value={form.postal_code}
                          onChange={value =>
                            updateField('postal_code', value)
                          }
                          required
                        />
                      </>
                    )}

                    <Field
                      label={applicationType === 'driver' ? 'City *' : 'City'}
                      value={form.city}
                      onChange={value => updateField('city', value)}
                      required={applicationType === 'driver'}
                    />

                    <Field
                      label={
                        applicationType === 'driver'
                          ? 'State *'
                          : 'State / Region'
                      }
                      value={form.state}
                      onChange={value => updateField('state', value)}
                      required={applicationType === 'driver'}
                    />

                    {applicationType === 'driver' && (
                      <>
                        <div className="md:col-span-2 mt-4">
                          <h3 className="text-lg font-black text-[#ffb800]">
                            Vehicle Information
                          </h3>
                        </div>

                        <Field
                          label="Vehicle Make *"
                          value={form.vehicle_make}
                          onChange={value =>
                            updateField('vehicle_make', value)
                          }
                          required
                        />

                        <Field
                          label="Vehicle Model *"
                          value={form.vehicle_model}
                          onChange={value =>
                            updateField('vehicle_model', value)
                          }
                          required
                        />

                        <Field
                          label="Vehicle Year *"
                          type="number"
                          value={form.vehicle_year}
                          onChange={value =>
                            updateField('vehicle_year', value)
                          }
                          required
                        />

                        <Field
                          label="Vehicle Color *"
                          value={form.vehicle_color}
                          onChange={value =>
                            updateField('vehicle_color', value)
                          }
                          required
                        />

                        <Field
                          label="License Plate *"
                          value={form.license_plate}
                          onChange={value =>
                            updateField('license_plate', value)
                          }
                          required
                        />

                        <Field
                          label="Plate State *"
                          value={form.plate_state}
                          onChange={value =>
                            updateField('plate_state', value)
                          }
                          required
                        />

                        <div className="md:col-span-2 mt-4">
                          <h3 className="text-lg font-black text-[#ffb800]">
                            Driver's License
                          </h3>
                        </div>

                        <Field
                          label="Driver's License Number *"
                          value={form.drivers_license_number}
                          onChange={value =>
                            updateField(
                              'drivers_license_number',
                              value
                            )
                          }
                          required
                        />

                        <Field
                          label="License State *"
                          value={form.drivers_license_state}
                          onChange={value =>
                            updateField(
                              'drivers_license_state',
                              value
                            )
                          }
                          required
                        />

                        <Field
                          label="License Expiration *"
                          type="date"
                          value={form.drivers_license_expiration}
                          onChange={value =>
                            updateField(
                              'drivers_license_expiration',
                              value
                            )
                          }
                          required
                        />

                        <div className="md:col-span-2 mt-4">
                          <h3 className="text-lg font-black text-[#ffb800]">
                            Insurance
                          </h3>
                        </div>

                        <Field
                          label="Insurance Company *"
                          value={form.insurance_company}
                          onChange={value =>
                            updateField(
                              'insurance_company',
                              value
                            )
                          }
                          required
                        />

                        <Field
                          label="Policy Number *"
                          value={form.insurance_policy_number}
                          onChange={value =>
                            updateField(
                              'insurance_policy_number',
                              value
                            )
                          }
                          required
                        />

                        <Field
                          label="Insurance Expiration *"
                          type="date"
                          value={form.insurance_expiration}
                          onChange={value =>
                            updateField(
                              'insurance_expiration',
                              value
                            )
                          }
                          required
                        />
                      </>
                    )}

                    <Field
                      label="Country"
                      value={form.country}
                      onChange={value =>
                        updateField('country', value)
                      }
                    />

                  </div>

                  <div>
                    <label className="mb-2 block text-sm font-bold">
                      Tell us more
                    </label>

                    <textarea
                      rows={5}
                      value={form.message}
                      onChange={e =>
                        updateField('message', e.target.value)
                      }
                      placeholder="Tell us about your experience, business, fleet or partnership goals."
                      className="w-full rounded-2xl border border-white/10 bg-white/[0.04] px-4 py-3 outline-none transition focus:border-[#ffb800]"
                    />
                  </div>

                  <button
                    type="submit"
                    disabled={submitting}
                    className="inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-[#ffb800] px-6 py-4 font-black text-black transition hover:brightness-105 disabled:opacity-50"
                  >
                    <Send className="h-5 w-5" />
                    {submitting
                      ? 'Submitting...'
                      : 'Submit Application'}
                  </button>

                </form>
              )}
            </section>

          </div>
        </div>
      </main>
    </>
  )
}

function Field({
  label,
  type = 'text',
  value,
  required = false,
  onChange,
}: {
  label: string
  type?: string
  value: string
  required?: boolean
  onChange: (value: string) => void
}) {
  return (
    <div>
      <label className="mb-2 block text-sm font-bold">
        {label}
      </label>

      <input
        type={type}
        required={required}
        value={value}
        onChange={e => onChange(e.target.value)}
        className="w-full rounded-2xl border border-white/10 bg-white/[0.04] px-4 py-3 outline-none transition focus:border-[#ffb800]"
      />
    </div>
  )
}
