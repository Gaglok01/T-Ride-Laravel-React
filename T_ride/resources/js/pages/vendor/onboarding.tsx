import { FormEvent, useEffect, useState } from 'react'
import { router } from '@inertiajs/react'
import {
  Building2,
  CheckCircle2,
  Loader2,
  MapPin,
  Store,
  Truck,
} from 'lucide-react'
import { VendorLayout } from '@/layouts/vendor-layout'
import axios from '@/lib/axios'

interface Category {
  id: number
  name: string
}

interface Application {
  id: number
  name?: string | null
  company_name?: string | null
  email?: string | null
  phone?: string | null
  city?: string | null
  state?: string | null
  country?: string | null
}

interface OnboardingResponse {
  completed: boolean
  vendor?: {
    id: number
    name: string
  } | null
  application?: Application | null
  categories: Category[]
}

interface FormState {
  name: string
  category_id: string
  contact: string
  address: string
  city: string
  country: string
  lat: string
  lng: string
  business_timings: string
  delivery_range_km: string
  min_order_amount: string
  delivery_fee: string
}

const emptyForm: FormState = {
  name: '',
  category_id: '',
  contact: '',
  address: '',
  city: '',
  country: '',
  lat: '',
  lng: '',
  business_timings: '',
  delivery_range_km: '10',
  min_order_amount: '0',
  delivery_fee: '0',
}

export default function VendorOnboarding() {
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [categories, setCategories] = useState<Category[]>([])
  const [form, setForm] = useState<FormState>(emptyForm)

  useEffect(() => {
    loadOnboarding()
  }, [])

  const loadOnboarding = async () => {
    try {
      setLoading(true)
      setError('')

      const response = await axios.get('/app/vendor/food/onboarding')
      const data: OnboardingResponse = response.data?.data

      if (data?.completed) {
        router.visit('/vendor')
        return
      }

      const application = data?.application

      if (!application) {
        setError(
          'We could not find an approved vendor application for this account.'
        )
        return
      }

      setCategories(data.categories ?? [])

      setForm((current) => ({
        ...current,
        name:
          application.company_name ||
          application.name ||
          '',
        contact: application.phone || '',
        city: application.city || '',
        country: application.country || '',
      }))
    } catch (e: any) {
      setError(
        e?.response?.data?.message ||
        'Unable to load your vendor onboarding information.'
      )
    } finally {
      setLoading(false)
    }
  }

  const updateField = (
    field: keyof FormState,
    value: string
  ) => {
    setForm((current) => ({
      ...current,
      [field]: value,
    }))
  }

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault()

    try {
      setSubmitting(true)
      setError('')

      const payload = {
        name: form.name.trim(),
        category_id: Number(form.category_id),
        contact: form.contact.trim() || null,
        address: form.address.trim(),
        city: form.city.trim(),
        country: form.country.trim(),
        lat: form.lat ? Number(form.lat) : null,
        lng: form.lng ? Number(form.lng) : null,
        business_timings:
          form.business_timings.trim() || null,
        delivery_range_km: Number(form.delivery_range_km || 10),
        min_order_amount: Number(form.min_order_amount || 0),
        delivery_fee: Number(form.delivery_fee || 0),
      }

      const response = await axios.post(
        '/app/vendor/food/onboarding/complete',
        payload
      )

      if (!response.data?.status) {
        throw new Error(
          response.data?.message || 'Store setup failed.'
        )
      }

      router.visit('/vendor')
    } catch (e: any) {
      setError(
        e?.response?.data?.message ||
        e?.message ||
        'Unable to complete your store setup.'
      )
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) {
    return (
      <VendorLayout
        title="Store Setup"
        description="Preparing your vendor account."
      >
        <div className="flex min-h-[500px] items-center justify-center">
          <div className="text-center">
            <Loader2 className="mx-auto h-9 w-9 animate-spin text-tride-yellow" />
            <p className="mt-4 text-sm text-tride-text-muted">
              Loading your application...
            </p>
          </div>
        </div>
      </VendorLayout>
    )
  }

  return (
    <VendorLayout
      title="Complete Store Setup"
      description="Finish your business profile before adding products and accepting orders."
    >
      <div className="mx-auto max-w-4xl">
        <div className="mb-6 rounded-2xl border border-tride-yellow/20 bg-tride-yellow/10 p-5">
          <div className="flex gap-4">
            <CheckCircle2 className="mt-0.5 h-6 w-6 shrink-0 text-tride-yellow" />
            <div>
              <h2 className="font-bold text-tride-text">
                Your vendor application has been approved
              </h2>
              <p className="mt-1 text-sm text-tride-text-muted">
                Complete your store information below. Your store
                will remain closed until you choose to open it from
                Store Settings.
              </p>
            </div>
          </div>
        </div>

        {error && (
          <div className="mb-6 rounded-xl border border-red-500/20 bg-red-500/10 p-4 text-sm text-red-400">
            {error}
          </div>
        )}

        <form
          onSubmit={handleSubmit}
          className="space-y-6"
        >
          <section className="rounded-2xl border border-tride-border bg-tride-card p-6">
            <div className="mb-6 flex items-center gap-3">
              <div className="rounded-xl bg-tride-yellow/10 p-3">
                <Store className="h-5 w-5 text-tride-yellow" />
              </div>

              <div>
                <h2 className="font-bold text-tride-text">
                  Business Information
                </h2>
                <p className="text-sm text-tride-text-muted">
                  Tell customers about your store.
                </p>
              </div>
            </div>

            <div className="grid gap-5 md:grid-cols-2">
              <Field label="Store Name" required>
                <input
                  required
                  value={form.name}
                  onChange={(e) =>
                    updateField('name', e.target.value)
                  }
                  className={inputClass}
                  placeholder="Your business name"
                />
              </Field>

              <Field label="Business Category" required>
                <select
                  required
                  value={form.category_id}
                  onChange={(e) =>
                    updateField('category_id', e.target.value)
                  }
                  className={inputClass}
                >
                  <option value="">Select a category</option>

                  {categories.map((category) => (
                    <option
                      key={category.id}
                      value={category.id}
                    >
                      {category.name}
                    </option>
                  ))}
                </select>
              </Field>

              <Field label="Business Phone">
                <input
                  value={form.contact}
                  onChange={(e) =>
                    updateField('contact', e.target.value)
                  }
                  className={inputClass}
                  placeholder="Business phone number"
                />
              </Field>

              <Field label="Business Hours">
                <input
                  value={form.business_timings}
                  onChange={(e) =>
                    updateField(
                      'business_timings',
                      e.target.value
                    )
                  }
                  className={inputClass}
                  placeholder="Example: Mon-Sat 10 AM - 10 PM"
                />
              </Field>
            </div>
          </section>

          <section className="rounded-2xl border border-tride-border bg-tride-card p-6">
            <div className="mb-6 flex items-center gap-3">
              <div className="rounded-xl bg-tride-yellow/10 p-3">
                <MapPin className="h-5 w-5 text-tride-yellow" />
              </div>

              <div>
                <h2 className="font-bold text-tride-text">
                  Store Location
                </h2>
                <p className="text-sm text-tride-text-muted">
                  This is where drivers will pick up orders.
                </p>
              </div>
            </div>

            <div className="grid gap-5 md:grid-cols-2">
              <div className="md:col-span-2">
                <Field label="Street Address" required>
                  <input
                    required
                    value={form.address}
                    onChange={(e) =>
                      updateField('address', e.target.value)
                    }
                    className={inputClass}
                    placeholder="Store street address"
                  />
                </Field>
              </div>

              <Field label="City" required>
                <input
                  required
                  value={form.city}
                  onChange={(e) =>
                    updateField('city', e.target.value)
                  }
                  className={inputClass}
                />
              </Field>

              <Field label="Country" required>
                <input
                  required
                  value={form.country}
                  onChange={(e) =>
                    updateField('country', e.target.value)
                  }
                  className={inputClass}
                />
              </Field>

              <Field label="Latitude">
                <input
                  type="number"
                  step="any"
                  value={form.lat}
                  onChange={(e) =>
                    updateField('lat', e.target.value)
                  }
                  className={inputClass}
                  placeholder="Optional"
                />
              </Field>

              <Field label="Longitude">
                <input
                  type="number"
                  step="any"
                  value={form.lng}
                  onChange={(e) =>
                    updateField('lng', e.target.value)
                  }
                  className={inputClass}
                  placeholder="Optional"
                />
              </Field>
            </div>
          </section>

          <section className="rounded-2xl border border-tride-border bg-tride-card p-6">
            <div className="mb-6 flex items-center gap-3">
              <div className="rounded-xl bg-tride-yellow/10 p-3">
                <Truck className="h-5 w-5 text-tride-yellow" />
              </div>

              <div>
                <h2 className="font-bold text-tride-text">
                  Delivery Settings
                </h2>
                <p className="text-sm text-tride-text-muted">
                  Initial delivery preferences for your store.
                </p>
              </div>
            </div>

            <div className="grid gap-5 md:grid-cols-3">
              <Field label="Delivery Range (km)">
                <input
                  type="number"
                  min="0"
                  step="0.1"
                  value={form.delivery_range_km}
                  onChange={(e) =>
                    updateField(
                      'delivery_range_km',
                      e.target.value
                    )
                  }
                  className={inputClass}
                />
              </Field>

              <Field label="Minimum Order ($)">
                <input
                  type="number"
                  min="0"
                  step="0.01"
                  value={form.min_order_amount}
                  onChange={(e) =>
                    updateField(
                      'min_order_amount',
                      e.target.value
                    )
                  }
                  className={inputClass}
                />
              </Field>

              <Field label="Delivery Fee ($)">
                <input
                  type="number"
                  min="0"
                  step="0.01"
                  value={form.delivery_fee}
                  onChange={(e) =>
                    updateField(
                      'delivery_fee',
                      e.target.value
                    )
                  }
                  className={inputClass}
                />
              </Field>
            </div>
          </section>

          <div className="flex justify-end">
            <button
              type="submit"
              disabled={submitting || categories.length === 0}
              className="inline-flex items-center gap-2 rounded-xl bg-tride-yellow px-6 py-3 font-bold text-black transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
            >
              {submitting ? (
                <>
                  <Loader2 className="h-5 w-5 animate-spin" />
                  Creating Store...
                </>
              ) : (
                <>
                  <Building2 className="h-5 w-5" />
                  Complete Store Setup
                </>
              )}
            </button>
          </div>
        </form>
      </div>
    </VendorLayout>
  )
}

function Field({
  label,
  required = false,
  children,
}: {
  label: string
  required?: boolean
  children: React.ReactNode
}) {
  return (
    <label className="block">
      <span className="mb-2 block text-sm font-medium text-tride-text">
        {label}
        {required && (
          <span className="ml-1 text-red-400">*</span>
        )}
      </span>

      {children}
    </label>
  )
}

const inputClass =
  'w-full rounded-xl border border-tride-border bg-tride-dark px-4 py-3 text-tride-text outline-none transition focus:border-tride-yellow'
