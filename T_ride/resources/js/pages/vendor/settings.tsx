import { useEffect, useState } from 'react'
import { Store, Truck, Clock, Save, Loader2 } from 'lucide-react'
import { VendorLayout } from '@/layouts/vendor-layout'
import axios from '@/lib/axios'

interface VendorProfile {
  id: number
  name: string
  contact?: string | null
  address?: string | null
  city?: string | null
  business_timings?: string | null
  is_open: boolean
  is_available_for_delivery: boolean
  status?: number
}

export default function VendorSettings() {
  const [vendor, setVendor] = useState<VendorProfile | null>(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const loadProfile = async () => {
    try {
      setLoading(true)
      setError('')

      const response = await axios.get('/app/vendor/food/profile')
      setVendor(response.data?.data ?? null)
    } catch (e: any) {
      setError(
        e?.response?.data?.message ||
        'Unable to load your store settings.'
      )
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    loadProfile()
  }, [])

  const updateSettings = async (
    changes: Partial<VendorProfile>,
    successMessage: string
  ) => {
    if (!vendor) return

    const previous = vendor
    const updated = { ...vendor, ...changes }

    setVendor(updated)
    setSaving(true)
    setMessage('')
    setError('')

    try {
      const response = await axios.post(
        '/app/vendor/food/profile',
        changes
      )

      setVendor(response.data?.data ?? updated)
      setMessage(successMessage)
    } catch (e: any) {
      setVendor(previous)
      setError(
        e?.response?.data?.message ||
        'Unable to update your store.'
      )
    } finally {
      setSaving(false)
    }
  }

  if (loading) {
    return (
      <VendorLayout
        title="Store Settings"
        description="Manage your store availability."
      >
        <div className="flex min-h-[420px] items-center justify-center">
          <Loader2 className="h-8 w-8 animate-spin" />
        </div>
      </VendorLayout>
    )
  }

  return (
    <VendorLayout
      title="Store Settings"
      description="Control when your store accepts orders and deliveries."
    >
      <div className="mx-auto max-w-4xl space-y-6">

        {message && (
          <div className="rounded-xl border border-green-500/20 bg-green-500/10 p-4 text-sm text-green-400">
            {message}
          </div>
        )}

        {error && (
          <div className="rounded-xl border border-red-500/20 bg-red-500/10 p-4 text-sm text-red-400">
            {error}
          </div>
        )}

        <div className="rounded-2xl border border-tride-border bg-tride-card p-6">
          <div className="flex flex-col gap-6 md:flex-row md:items-center md:justify-between">

            <div className="flex items-start gap-4">
              <div className="rounded-xl bg-tride-yellow/10 p-3">
                <Store className="h-6 w-6 text-tride-yellow" />
              </div>

              <div>
                <h2 className="text-lg font-bold text-tride-text">
                  Store Status
                </h2>

                <p className="mt-1 text-sm text-tride-text-muted">
                  {vendor?.is_open
                    ? 'Your store is open and customers can place orders.'
                    : 'Your store is closed and is not accepting new orders.'}
                </p>

                <div className="mt-3">
                  <span
                    className={`inline-flex rounded-full px-3 py-1 text-xs font-bold ${
                      vendor?.is_open
                        ? 'bg-green-500/15 text-green-400'
                        : 'bg-red-500/15 text-red-400'
                    }`}
                  >
                    {vendor?.is_open ? 'OPEN' : 'CLOSED'}
                  </span>
                </div>
              </div>
            </div>

            <button
              type="button"
              disabled={saving}
              onClick={() =>
                updateSettings(
                  { is_open: !vendor?.is_open },
                  vendor?.is_open
                    ? 'Store closed successfully.'
                    : 'Store opened successfully.'
                )
              }
              className={`rounded-xl px-5 py-3 text-sm font-bold transition disabled:opacity-50 ${
                vendor?.is_open
                  ? 'bg-red-500 text-white hover:bg-red-600'
                  : 'bg-tride-yellow text-black hover:opacity-90'
              }`}
            >
              {saving
                ? 'Updating...'
                : vendor?.is_open
                  ? 'Close Store'
                  : 'Open Store'}
            </button>

          </div>
        </div>

        <div className="rounded-2xl border border-tride-border bg-tride-card p-6">
          <div className="flex flex-col gap-6 md:flex-row md:items-center md:justify-between">

            <div className="flex items-start gap-4">
              <div className="rounded-xl bg-tride-yellow/10 p-3">
                <Truck className="h-6 w-6 text-tride-yellow" />
              </div>

              <div>
                <h2 className="text-lg font-bold text-tride-text">
                  Delivery Availability
                </h2>

                <p className="mt-1 text-sm text-tride-text-muted">
                  Choose whether customers can request delivery from your store.
                </p>
              </div>
            </div>

            <button
              type="button"
              disabled={saving}
              onClick={() =>
                updateSettings(
                  {
                    is_available_for_delivery:
                      !vendor?.is_available_for_delivery
                  },
                  vendor?.is_available_for_delivery
                    ? 'Delivery disabled.'
                    : 'Delivery enabled.'
                )
              }
              className={`rounded-xl px-5 py-3 text-sm font-bold transition disabled:opacity-50 ${
                vendor?.is_available_for_delivery
                  ? 'bg-green-500 text-white'
                  : 'bg-tride-border text-tride-text'
              }`}
            >
              {vendor?.is_available_for_delivery
                ? 'Delivery Enabled'
                : 'Delivery Disabled'}
            </button>

          </div>
        </div>

        <div className="rounded-2xl border border-tride-border bg-tride-card p-6">
          <div className="mb-5 flex items-start gap-4">
            <div className="rounded-xl bg-tride-yellow/10 p-3">
              <Clock className="h-6 w-6 text-tride-yellow" />
            </div>

            <div>
              <h2 className="text-lg font-bold text-tride-text">
                Business Hours
              </h2>

              <p className="mt-1 text-sm text-tride-text-muted">
                Temporary business-hours description. Automatic weekly scheduling will be added next.
              </p>
            </div>
          </div>

          <input
            type="text"
            value={vendor?.business_timings ?? ''}
            onChange={(e) =>
              setVendor((current) =>
                current
                  ? {
                      ...current,
                      business_timings: e.target.value
                    }
                  : current
              )
            }
            placeholder="Example: Mon-Sat 10:00 AM - 10:00 PM"
            className="w-full rounded-xl border border-tride-border bg-tride-dark px-4 py-3 text-tride-text outline-none focus:border-tride-yellow"
          />

          <button
            type="button"
            disabled={saving}
            onClick={() =>
              updateSettings(
                {
                  business_timings:
                    vendor?.business_timings ?? ''
                },
                'Business hours updated.'
              )
            }
            className="mt-4 inline-flex items-center gap-2 rounded-xl bg-tride-yellow px-5 py-3 text-sm font-bold text-black disabled:opacity-50"
          >
            <Save className="h-4 w-4" />
            Save Business Hours
          </button>
        </div>

      </div>
    </VendorLayout>
  )
}
