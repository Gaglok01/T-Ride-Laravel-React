import { Head, router } from '@inertiajs/react'
import { useState } from 'react'
import {
  ArrowLeft,
  Car,
  Package,
  ShoppingBag,
  CalendarDays,
  ShieldAlert,
  Save,
} from 'lucide-react'

type Policy = {
  id: number
  service_type: string
  enabled: boolean
  grace_period_seconds: number

  before_assignment_fee: string | number
  after_assignment_fee: string | number
  en_route_fee: string | number
  near_pickup_fee: string | number
  arrived_fee: string | number
  no_show_fee: string | number

  near_pickup_radius_meters: number
  no_show_wait_minutes: number

  minimum_fee: string | number
  maximum_fee: string | number

  driver_share_percent: string | number
  platform_share_percent: string | number

  charge_method: 'flat' | 'percentage'
  driver_cancellation_penalty_enabled: boolean
}

type Props = {
  policies: Policy[]
}

const serviceMeta: Record<
  string,
  {
    title: string
    subtitle: string
    icon: typeof Car
  }
> = {
  ride: {
    title: 'Ride',
    subtitle: 'Passenger ride cancellation policy',
    icon: Car,
  },
  courier: {
    title: 'Courier',
    subtitle: 'Package and courier cancellation policy',
    icon: Package,
  },
  delivery: {
    title: 'Delivery',
    subtitle: 'Food and vendor delivery cancellation policy',
    icon: ShoppingBag,
  },
  rental: {
    title: 'Rental',
    subtitle: 'Rental cancellation policy',
    icon: CalendarDays,
  },
}

export default function CancellationPolicyPage({
  policies,
}: Props) {
  return (
    <>
      <Head title="Cancellation Policy" />

      <div className="min-h-screen bg-[#f7f8fa]">
        <header className="border-b bg-white">
          <div className="mx-auto flex max-w-7xl items-center gap-4 px-6 py-5">
            <a
              href="/admin/settings"
              className="rounded-xl border p-2 text-gray-600 transition hover:bg-gray-50"
            >
              <ArrowLeft size={20} />
            </a>

            <div>
              <h1 className="text-2xl font-black text-gray-950">
                Cancellation Policy
              </h1>

              <p className="mt-1 text-sm text-gray-500">
                Configure customer fees, driver compensation,
                grace periods and no-show rules.
              </p>
            </div>
          </div>
        </header>

        <main className="mx-auto max-w-7xl px-6 py-8">
          <div className="mb-7 rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <div className="flex gap-3">
              <ShieldAlert
                className="mt-0.5 shrink-0 text-amber-700"
                size={22}
              />

              <div>
                <div className="font-black text-amber-950">
                  Driver cancellation is different
                </div>

                <p className="mt-1 text-sm leading-6 text-amber-900">
                  A driver releasing an assignment does not cancel
                  the customer request. T-Ride reassigns another
                  driver. Customer cancellation fees are managed here.
                </p>
              </div>
            </div>
          </div>

          <div className="grid gap-6">
            {policies.map((policy) => (
              <PolicyCard
                key={policy.service_type}
                initialPolicy={policy}
              />
            ))}
          </div>
        </main>
      </div>
    </>
  )
}

function PolicyCard({
  initialPolicy,
}: {
  initialPolicy: Policy
}) {
  const [policy, setPolicy] =
    useState<Policy>(initialPolicy)

  const meta =
    serviceMeta[policy.service_type] ??
    serviceMeta.ride

  const Icon = meta.icon

  const setField = (
    field: keyof Policy,
    value: any,
  ) => {
    setPolicy((previous) => ({
      ...previous,
      [field]: value,
    }))
  }

  const save = () => {
    router.post(
      `/admin/settings/cancellation-policy/${policy.service_type}`,
      {
        enabled: policy.enabled,
        grace_period_seconds:
          Number(policy.grace_period_seconds),

        before_assignment_fee:
          Number(policy.before_assignment_fee),

        after_assignment_fee:
          Number(policy.after_assignment_fee),

        en_route_fee:
          Number(policy.en_route_fee),

        near_pickup_fee:
          Number(policy.near_pickup_fee),

        arrived_fee:
          Number(policy.arrived_fee),

        no_show_fee:
          Number(policy.no_show_fee),

        near_pickup_radius_meters:
          Number(policy.near_pickup_radius_meters),

        no_show_wait_minutes:
          Number(policy.no_show_wait_minutes),

        minimum_fee:
          Number(policy.minimum_fee),

        maximum_fee:
          Number(policy.maximum_fee),

        driver_share_percent:
          Number(policy.driver_share_percent),

        platform_share_percent:
          Number(policy.platform_share_percent),

        charge_method:
          policy.charge_method,

        driver_cancellation_penalty_enabled:
          policy.driver_cancellation_penalty_enabled,
      },
      {
        preserveScroll: true,
      },
    )
  }

  return (
    <section className="overflow-hidden rounded-3xl border bg-white shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-4 border-b px-6 py-5">
        <div className="flex items-center gap-4">
          <div className="rounded-2xl bg-[#ffb000]/10 p-3 text-[#a56d00]">
            <Icon size={24} />
          </div>

          <div>
            <h2 className="text-xl font-black text-gray-950">
              {meta.title}
            </h2>

            <p className="text-sm text-gray-500">
              {meta.subtitle}
            </p>
          </div>
        </div>

        <label className="flex items-center gap-3 text-sm font-bold">
          <input
            type="checkbox"
            checked={policy.enabled}
            onChange={(event) =>
              setField(
                'enabled',
                event.target.checked,
              )
            }
            className="h-5 w-5"
          />

          Policy enabled
        </label>
      </div>

      <div className="grid gap-7 p-6 lg:grid-cols-2">
        <div>
          <h3 className="mb-4 font-black text-gray-900">
            Customer cancellation fees
          </h3>

          <div className="grid gap-4 sm:grid-cols-2">
            <NumberField
              label="Before assignment"
              value={policy.before_assignment_fee}
              onChange={(value) =>
                setField(
                  'before_assignment_fee',
                  value,
                )
              }
              prefix="$"
            />

            <NumberField
              label="After assignment"
              value={policy.after_assignment_fee}
              onChange={(value) =>
                setField(
                  'after_assignment_fee',
                  value,
                )
              }
              prefix="$"
            />

            <NumberField
              label="Driver en route"
              value={policy.en_route_fee}
              onChange={(value) =>
                setField('en_route_fee', value)
              }
              prefix="$"
            />

            <NumberField
              label="Near pickup"
              value={policy.near_pickup_fee}
              onChange={(value) =>
                setField('near_pickup_fee', value)
              }
              prefix="$"
            />

            <NumberField
              label="Driver arrived"
              value={policy.arrived_fee}
              onChange={(value) =>
                setField('arrived_fee', value)
              }
              prefix="$"
            />

            <NumberField
              label="No-show"
              value={policy.no_show_fee}
              onChange={(value) =>
                setField('no_show_fee', value)
              }
              prefix="$"
            />
          </div>
        </div>

        <div>
          <h3 className="mb-4 font-black text-gray-900">
            Timing & proximity
          </h3>

          <div className="grid gap-4 sm:grid-cols-2">
            <NumberField
              label="Grace period"
              value={policy.grace_period_seconds}
              onChange={(value) =>
                setField(
                  'grace_period_seconds',
                  value,
                )
              }
              suffix="sec"
            />

            <NumberField
              label="Near-pickup radius"
              value={policy.near_pickup_radius_meters}
              onChange={(value) =>
                setField(
                  'near_pickup_radius_meters',
                  value,
                )
              }
              suffix="m"
            />

            <NumberField
              label="No-show wait"
              value={policy.no_show_wait_minutes}
              onChange={(value) =>
                setField(
                  'no_show_wait_minutes',
                  value,
                )
              }
              suffix="min"
            />

            <label>
              <span className="mb-2 block text-sm font-bold text-gray-700">
                Charge method
              </span>

              <select
                value={policy.charge_method}
                onChange={(event) =>
                  setField(
                    'charge_method',
                    event.target.value,
                  )
                }
                className="h-11 w-full rounded-xl border border-gray-200 px-3 outline-none focus:border-[#ffb000]"
              >
                <option value="flat">
                  Flat fee
                </option>
                <option value="percentage">
                  Percentage
                </option>
              </select>
            </label>
          </div>
        </div>

        <div>
          <h3 className="mb-4 font-black text-gray-900">
            Fee limits
          </h3>

          <div className="grid gap-4 sm:grid-cols-2">
            <NumberField
              label="Minimum fee"
              value={policy.minimum_fee}
              onChange={(value) =>
                setField('minimum_fee', value)
              }
              prefix="$"
            />

            <NumberField
              label="Maximum fee"
              value={policy.maximum_fee}
              onChange={(value) =>
                setField('maximum_fee', value)
              }
              prefix="$"
            />
          </div>
        </div>

        <div>
          <h3 className="mb-4 font-black text-gray-900">
            Fee distribution
          </h3>

          <div className="grid gap-4 sm:grid-cols-2">
            <NumberField
              label="Driver share"
              value={policy.driver_share_percent}
              onChange={(value) =>
                setField(
                  'driver_share_percent',
                  value,
                )
              }
              suffix="%"
            />

            <NumberField
              label="Platform share"
              value={policy.platform_share_percent}
              onChange={(value) =>
                setField(
                  'platform_share_percent',
                  value,
                )
              }
              suffix="%"
            />
          </div>

          <label className="mt-5 flex items-center gap-3 rounded-xl bg-gray-50 p-4 text-sm font-bold text-gray-800">
            <input
              type="checkbox"
              checked={
                policy.driver_cancellation_penalty_enabled
              }
              onChange={(event) =>
                setField(
                  'driver_cancellation_penalty_enabled',
                  event.target.checked,
                )
              }
              className="h-5 w-5"
            />

            Count driver cancellations toward
            driver performance
          </label>
        </div>
      </div>

      <div className="flex justify-end border-t bg-gray-50 px-6 py-4">
        <button
          type="button"
          onClick={save}
          className="inline-flex items-center gap-2 rounded-xl bg-[#111827] px-5 py-3 text-sm font-black text-white transition hover:bg-black"
        >
          <Save size={18} />
          Save {meta.title} policy
        </button>
      </div>
    </section>
  )
}

function NumberField({
  label,
  value,
  onChange,
  prefix,
  suffix,
}: {
  label: string
  value: string | number
  onChange: (value: number) => void
  prefix?: string
  suffix?: string
}) {
  return (
    <label>
      <span className="mb-2 block text-sm font-bold text-gray-700">
        {label}
      </span>

      <div className="flex h-11 overflow-hidden rounded-xl border border-gray-200 bg-white focus-within:border-[#ffb000]">
        {prefix && (
          <span className="flex items-center border-r bg-gray-50 px-3 text-sm font-bold text-gray-500">
            {prefix}
          </span>
        )}

        <input
          type="number"
          min="0"
          step="0.01"
          value={value}
          onChange={(event) =>
            onChange(Number(event.target.value))
          }
          className="min-w-0 flex-1 px-3 outline-none"
        />

        {suffix && (
          <span className="flex items-center border-l bg-gray-50 px-3 text-sm font-bold text-gray-500">
            {suffix}
          </span>
        )}
      </div>
    </label>
  )
}
