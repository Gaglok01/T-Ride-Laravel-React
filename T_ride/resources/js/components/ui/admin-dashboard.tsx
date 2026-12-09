import {
  ResponsiveContainer,
  AreaChart,
  Area,
  CartesianGrid,
  XAxis,
  YAxis,
  Tooltip,
  PieChart,
  Pie,
  Cell,
  BarChart,
  Bar,
} from "recharts"
import { useState, useEffect } from "react"
import { StatsCard } from "./stats-card"
import { RevenueTrendChart } from "@/components/admin/RevenueTrendChart"
import { ServiceDistributionChart } from "./service-distribution-chart"
import { TripVolumeChart } from "./trip-volume-chart"
import { LiveActivity } from "./live-activity"
import { CityPerformance } from "./city-performance"
import { SystemHealth } from "./system-health"
import { QuickActions } from "./quick-actions"
import axios from "@/lib/axios"

function TestDashboard() {
  const [loading, setLoading] = useState(true)
  const [data, setData] = useState<{
    stats: any[],
    earningsChart: any[],
    liveActivity: any[]
  } | null>(null)

  useEffect(() => {
    fetchStats()
  }, [])

  const fetchStats = async () => {
    try {
      const response = await axios.get('/admin/dashboard/stats')
      if (response.data.status) {
        setData(response.data.data)
      }
    } catch (error) {
      console.error("Failed to fetch dashboard stats:", error)
    } finally {
      setLoading(false)
    }
  }

  if (loading) {
    return (
      <div className="flex items-center justify-center p-20">
        <div className="relative">
          <div className="animate-spin h-10 w-10 border-2 border-tride-yellow/30 border-t-tride-yellow rounded-full"></div>
          <div className="absolute inset-0 animate-spin h-10 w-10 border-2 border-transparent border-b-tride-yellow/20 rounded-full" style={{ animationDirection: 'reverse', animationDuration: '1.5s' }}></div>
        </div>
      </div>
    )
  }

  return (
    <div className="space-y-8 pb-10">
      {/* Top Stats Row */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        {data?.stats.map((stat, index) => (
          <div key={index} style={{ animationDelay: `${index * 100}ms` }} className="animate-in fade-in slide-in-from-bottom-4 duration-500 fill-mode-both">
            <StatsCard 
              title={stat.title} 
              value={stat.value} 
              trend={stat.trend} 
              icon={stat.icon as any} 
            />
          </div>
        ))}
      </div>

      {/* Row 1: Revenue Overview & Service Distribution */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <div className="lg:col-span-2">
          <RevenueTrendChart 
            data={data?.earningsChart || []} 
            title="Test Revenue — Simulated Data" 
            dataKey="earnings"
            xAxisKey="name"
            height={400} 
            className="w-full shadow-sm"
          />
        </div>
        <div className="lg:col-span-1">
          <ServiceDistributionChart />
        </div>
      </div>

      {/* Row 2: Today's Trip Volume & Live Activity */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <div className="lg:col-span-2">
          <TripVolumeChart />
        </div>
        <div className="lg:col-span-1">
          <LiveActivity activities={data?.liveActivity || []} />
        </div>
      </div>

      {/* Row 3: City Performance & System Health */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <div className="lg:col-span-2">
          <CityPerformance />
        </div>
        <div className="lg:col-span-1">
          <SystemHealth />
        </div>
      </div>

      {/* Row 4: Quick Actions */}
      <div>
        <QuickActions />
      </div>
    </div>
  )
}




type ProductionMetrics = {
  bookings: number
  booked_value: number
  completed_count: number
  completed_value: number
  received: number
  invoiced_value: number
  driver_payable: number
  completed_driver_pay: number
  estimated_completed_margin: number
  active_bookings: number
}

type ProductionBooking = {
  booking_id: string
  status: string
  fare: number | string
  invoice_status: string
  payout_status: string
  scheduled_at: string | null
  completed_at: string | null
  created_at: string | null
}

type BookingTrendPoint = {
  date: string
  bookings: number
  value: number
}

type BookingStatusPoint = {
  name: string
  value: number
}

type FinancialOverviewPoint = {
  name: string
  value: number
}

type ProductionService = {
  service: string
  source: string
  bookings: number
  revenue: number | null
}


type ProductionFilterOptions = {
  countries: string[]
  states: string[]
  cities: string[]
  partners: string[]
}

type ProductionGeoRow = {
  country: string
  state: string
  city: string
  bookings: number
  booked_value: number
}

type ProductionGeoLocation = {
  country: string
  state: string | null
  city: string
}

type ProductionData = {
  service_performance?: ProductionService[]
  metrics: ProductionMetrics
  recent_bookings: ProductionBooking[]
  booking_trend: BookingTrendPoint[]
  booking_status: BookingStatusPoint[]
  financial_overview: FinancialOverviewPoint[]
  geo_registry?: ProductionGeoLocation[]
  filter_options?: ProductionFilterOptions
  geographic_performance?: ProductionGeoRow[]

}

const money = (value: number | string | null | undefined) =>
  new Intl.NumberFormat("en-US", {
    style: "currency",
    currency: "USD",
  }).format(Number(value ?? 0))

function ProductionDashboard() {
  const [data, setData] = useState<ProductionData | null>(null)
  const [filters, setFilters] = useState({
    from: "",
    to: "",
    country: "",
    state: "",
    city: "",
    service: "all",
    partner: "",
  })

  const setFilter = (name: string, value: string) => {
    setFilters((previous) => ({
      ...previous,
      [name]: value,
      ...(name === "country" ? { state: "", city: "" } : {}),
      ...(name === "state" ? { city: "" } : {}),
    }))
  }

  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    let mounted = true

    const load = async () => {
      try {
        const params = Object.fromEntries(
          Object.entries(filters).filter(
            ([, value]) => value !== "" && value !== "all"
          )
        )

        const response = await axios.get(
          "/admin/dashboard/production",
          { params }
        )

        if (!response.data?.status || !response.data?.data?.metrics) {
          throw new Error("Invalid production dashboard response")
        }

        if (mounted) {
          setData(response.data.data)
          setError(null)
        }
      } catch (err) {
        console.error("Production dashboard error:", err)
        if (mounted) {
          setError("Unable to load verified production data.")
        }
      } finally {
        if (mounted) setLoading(false)
      }
    }

    load()

    return () => {
      mounted = false
    }
  }, [filters])

  if (loading) {
    return (
      <div className="p-12 text-center text-tride-text-muted">
        Loading verified production data...
      </div>
    )
  }

  if (error || !data) {
    return (
      <div className="rounded-2xl border border-red-500/30 p-6 text-red-500">
        {error ?? "Production data unavailable."}
      </div>
    )
  }

  // T-RIDE V4G-3 CASCADING FILTERS
  const geoRegistry = data.geo_registry || []

  const countries = Array.from(
    new Set(geoRegistry.map((location) => location.country))
  ).sort()

  const states = Array.from(
    new Set(
      geoRegistry
        .filter(
          (location) =>
            !filters.country || location.country === filters.country
        )
        .map((location) => location.state)
        .filter((state): state is string => Boolean(state))
    )
  ).sort()

  const cities = Array.from(
    new Set(
      geoRegistry
        .filter(
          (location) =>
            (!filters.country || location.country === filters.country) &&
            (!filters.state || location.state === filters.state)
        )
        .map((location) => location.city)
    )
  ).sort()

  const m = data.metrics

  const cards = [
    { title: "Commercial Bookings", value: String(m.bookings) },
    { title: "Booked Value", value: money(m.booked_value) },
    { title: "Approved Services", value: money(m.completed_value) },
    { title: "Payments Received", value: money(m.received) },
    { title: "Active Bookings", value: String(m.active_bookings) },
    { title: "Invoiced Value", value: money(m.invoiced_value) },
    { title: "Driver Payable", value: money(m.driver_payable) },
    {
      title: "Estimated Gross Margin",
      value: money(m.estimated_completed_margin),
    },
  ]

  return (
    <div className="space-y-8 pb-10">
      {/* T-RIDE V4E-3 COMMAND CENTER */}
      <div className="relative overflow-hidden rounded-3xl border border-amber-400/20 bg-slate-950 p-7 text-white shadow-xl">
        <div className="pointer-events-none absolute -right-16 -top-20 h-64 w-64 rounded-full bg-amber-400/10 blur-3xl" />
        <div className="relative flex flex-wrap items-center justify-between gap-5">
          <div>
            <p className="mb-2 text-xs font-bold uppercase tracking-[0.2em] text-amber-400">
              T-Ride · Business Intelligence
            </p>
            <h2 className="text-3xl font-extrabold tracking-tight md:text-4xl">
              Business Command Center
            </h2>
            <p className="mt-3 max-w-2xl text-sm leading-6 text-slate-300">
              Real operations, service performance and financial visibility.
              Booked value, approved services, invoices and cash received
              are tracked separately.
            </p>
          </div>
          <div className="rounded-full border border-emerald-400/30 bg-emerald-400/10 px-4 py-2 text-xs font-bold text-emerald-300">
            ● PRODUCTION
          </div>
        </div>
      </div>


      {/* T-RIDE V4F-2 FILTER BAR */}
      <section className="rounded-2xl border border-tride-border bg-tride-card p-5 shadow-sm">
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 className="text-lg font-bold text-tride-text">
              Global Filters
            </h3>
            <p className="text-xs text-tride-text-muted">
              All displayed metrics update with your selections.
            </p>
          </div>
          <button
            type="button"
            onClick={() => setFilters({
              from: "",
              to: "",
              country: "",
              state: "",
              city: "",
              service: "all",
              partner: "",
            })}
            className="rounded-xl border border-amber-400/40 px-4 py-2 text-sm font-semibold text-amber-500 hover:bg-amber-400/10"
          >
            Reset Filters
          </button>
        </div>

        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {(["from", "to"] as const).map((field) => (
            <label key={field} className="space-y-1">
              <span className="text-xs font-semibold capitalize text-tride-text-muted">
                {field === "from" ? "From Date" : "To Date"}
              </span>
              <input
                type="date"
                value={filters[field]}
                onChange={(e) => setFilter(field, e.target.value)}
                className="w-full rounded-xl border border-tride-border bg-transparent px-3 py-2 text-sm text-tride-text"
              />
            </label>
          ))}

          {([
            ["country", "Country", countries],
            ["state", "State", states],
            ["city", "City", cities],
            ["partner", "Partner", data.filter_options?.partners || []],
          ] as const).map(([key, label, options]) => (
            <label key={key} className="space-y-1">
              <span className="text-xs font-semibold text-tride-text-muted">
                {label}
              </span>
              <select
                value={filters[key]}
                onChange={(e) => setFilter(key, e.target.value)}
                className="w-full rounded-xl border border-tride-border bg-tride-card px-3 py-2 text-sm text-tride-text"
              >
                <option value="">All {label}s</option>
                {options.map((option) => (
                  <option key={option} value={option}>
                    {option}
                  </option>
                ))}
              </select>
            </label>
          ))}

          <label className="space-y-1">
            <span className="text-xs font-semibold text-tride-text-muted">
              Service
            </span>
            <select
              value={filters.service}
              onChange={(e) => setFilter("service", e.target.value)}
              className="w-full rounded-xl border border-tride-border bg-tride-card px-3 py-2 text-sm text-tride-text"
            >
              <option value="all">All Services</option>
              <option value="rides">Rides</option>
              <option value="manual_bookings">Manual Bookings</option>
              <option value="delivery_orders">Deliveries</option>
              <option value="orders">Couriers</option>
              <option value="rentals">Rentals</option>
            </select>
          </label>
        </div>
      </section>

      <div className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-4">
        {cards.map((card) => (
          <div
            key={card.title}
            className="group relative overflow-hidden rounded-2xl border border-tride-border bg-tride-card p-6 shadow-sm transition-all duration-200 hover:-translate-y-1 hover:border-amber-400/40 hover:shadow-lg"
          >
            <p className="text-sm font-medium text-tride-text-muted">
              {card.title}
            </p>
            <p className="mt-3 text-3xl font-extrabold tracking-tight text-tride-text">
              {card.value}
            </p>
          </div>
        ))}
      </div>

      
      {/* T-RIDE V4E-3 SERVICE PERFORMANCE */}
      <section className="space-y-5">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="text-xs font-bold uppercase tracking-widest text-amber-500">
              Business Segments
            </p>
            <h2 className="mt-1 text-2xl font-extrabold text-tride-text">
              Service Performance
            </h2>
            <p className="mt-1 text-sm text-tride-text-muted">
              Live production records across T-Ride business lines
            </p>
          </div>
          <span className="rounded-full border border-amber-400/30 bg-amber-400/10 px-3 py-1 text-xs font-semibold text-amber-600">
            Production data only
          </span>
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
          {(data.service_performance || []).map((item, index) => (
            <div
              key={item.source}
              className="group relative overflow-hidden rounded-2xl border border-tride-border bg-tride-card p-5 shadow-sm transition-all duration-200 hover:-translate-y-1 hover:border-amber-400/50 hover:shadow-lg"
            >
              <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-amber-400 to-orange-500" />
              <div className="mb-5 flex items-center justify-between gap-2">
                <span className="text-sm font-bold text-tride-text">
                  {item.service}
                </span>
                <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-400/10 text-sm font-black text-amber-500">
                  {String(index + 1).padStart(2, "0")}
                </span>
              </div>

              <div className="text-4xl font-extrabold tracking-tight text-tride-text">
                {Number(item.bookings || 0).toLocaleString()}
              </div>
              <p className="mt-1 text-xs text-tride-text-muted">
                Production records
              </p>

              <div className="mt-5 border-t border-tride-border pt-4">
                <p className="text-xs text-tride-text-muted">
                  Booked value
                </p>
                <p className="mt-1 text-lg font-extrabold text-amber-500">
                  {item.revenue === null
                    ? "Pending integration"
                    : money(item.revenue)}
                </p>
              </div>
            </div>
          ))}
        </div>

        <p className="text-xs text-tride-text-muted">
          Manual bookings are shown separately from app rides to prevent
          double counting. Financial values for app services will appear
          after their accounting rules are verified.
        </p>
      </section>

      {/* Real Production Charts */}
      <div className="grid grid-cols-1 gap-8 lg:grid-cols-3">
        <div className="rounded-2xl border border-tride-border bg-tride-card p-6 shadow-sm lg:col-span-2">
          <h3 className="mb-2 text-xl font-bold text-tride-text">
            AVO Booking Trend
          </h3>
          <p className="mb-5 text-sm text-tride-text-muted">
            Daily booked value — real reservations only
          </p>

          <div className="h-[320px] w-full">
            <ResponsiveContainer width="100%" height="100%">
              <AreaChart data={data.booking_trend || []}>
                <defs>
                  <linearGradient id="avoBookingGradient" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stopColor="#FBBF24" stopOpacity={0.4} />
                    <stop offset="100%" stopColor="#FBBF24" stopOpacity={0.02} />
                  </linearGradient>
                </defs>
                <CartesianGrid strokeDasharray="3 3" opacity={0.15} />
                <XAxis dataKey="date" tick={{ fontSize: 11 }} />
                <YAxis tick={{ fontSize: 11 }} />
                <Tooltip formatter={(value) => money(Number(value ?? 0))} />
                <Area
                  type="monotone"
                  dataKey="value"
                  stroke="#F59E0B"
                  strokeWidth={3}
                  fill="url(#avoBookingGradient)"
                  name="Booked Value"
                />
              </AreaChart>
            </ResponsiveContainer>
          </div>
        </div>

        <div className="rounded-2xl border border-tride-border bg-tride-card p-6 shadow-sm">
          <h3 className="mb-2 text-xl font-bold text-tride-text">
            Booking Status
          </h3>
          <p className="mb-5 text-sm text-tride-text-muted">
            Real AVO reservation distribution
          </p>

          <div className="h-[270px] w-full">
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie
                  data={data.booking_status || []}
                  dataKey="value"
                  nameKey="name"
                  innerRadius={60}
                  outerRadius={95}
                  paddingAngle={4}
                >
                  {(data.booking_status || []).map((entry, index) => (
                    <Cell
                      key={entry.name}
                      fill={["#FBBF24", "#F97316", "#F59E0B", "#22C55E"][index % 4]}
                    />
                  ))}
                </Pie>
                <Tooltip />
              </PieChart>
            </ResponsiveContainer>
          </div>

          <div className="space-y-2">
            {(data.booking_status || []).map((item) => (
              <div key={item.name} className="flex justify-between text-sm">
                <span className="capitalize text-tride-text-muted">{item.name}</span>
                <span className="font-semibold text-tride-text">{item.value}</span>
              </div>
            ))}
          </div>
        </div>
      </div>

      <div className="rounded-2xl border border-tride-border bg-tride-card p-6 shadow-sm">
        <h3 className="mb-2 text-xl font-bold text-tride-text">
          Financial Overview
        </h3>
        <p className="mb-5 text-sm text-tride-text-muted">
          Booked, approved, invoiced and received amounts are distinct.
        </p>

        <div className="h-[320px] w-full">
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={data.financial_overview || []}>
              <CartesianGrid strokeDasharray="3 3" opacity={0.15} />
              <XAxis dataKey="name" />
              <YAxis />
              <Tooltip formatter={(value) => money(Number(value ?? 0))} />
              <Bar dataKey="value" radius={[8, 8, 0, 0]}>
                {(data.financial_overview || []).map((entry, index) => (
                  <Cell
                    key={entry.name}
                    fill={["#FBBF24", "#F97316", "#64748B", "#22C55E"][index % 4]}
                  />
                ))}
              </Bar>
            </BarChart>
          </ResponsiveContainer>
        </div>
      </div>


      {/* T-RIDE V4F-2 GEOGRAPHIC PERFORMANCE */}
      <section className="rounded-2xl border border-tride-border bg-tride-card p-6 shadow-sm">
        <div className="mb-5">
          <p className="text-xs font-bold uppercase tracking-widest text-amber-500">
            Geographic Intelligence
          </p>
          <h3 className="mt-1 text-xl font-extrabold text-tride-text">
            Performance by City
          </h3>
          <p className="mt-1 text-sm text-tride-text-muted">
            Pickup locations and booked value from production records
          </p>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-tride-border text-tride-text-muted">
                <th className="py-3 pr-4">Country</th>
                <th className="py-3 pr-4">State</th>
                <th className="py-3 pr-4">City</th>
                <th className="py-3 pr-4 text-right">Bookings</th>
                <th className="py-3 text-right">Booked Value</th>
              </tr>
            </thead>
            <tbody>
              {(data.geographic_performance || []).map((row, index) => (
                <tr
                  key={`${row.country}-${row.state}-${row.city}-${index}`}
                  className="border-b border-tride-border/50 text-tride-text"
                >
                  <td className="py-3 pr-4">{row.country}</td>
                  <td className="py-3 pr-4">{row.state}</td>
                  <td className="py-3 pr-4 font-semibold">{row.city}</td>
                  <td className="py-3 pr-4 text-right">{row.bookings}</td>
                  <td className="py-3 text-right font-bold text-amber-500">
                    {money(Number(row.booked_value))}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <div className="rounded-2xl border border-tride-border bg-tride-card p-6">
        <h3 className="mb-5 text-xl font-bold text-tride-text">
          Recent AVO Bookings
        </h3>

        {data.recent_bookings.length === 0 ? (
          <p className="text-sm text-tride-text-muted">
            No verified commercial bookings.
          </p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-tride-border text-tride-text-muted">
                  <th className="py-3 pr-4">Booking</th>
                  <th className="py-3 pr-4">Status</th>
                  <th className="py-3 pr-4">Fare</th>
                  <th className="py-3 pr-4">Invoice</th>
                  <th className="py-3">Payout</th>
                </tr>
              </thead>
              <tbody>
                {data.recent_bookings.map((booking) => (
                  <tr
                    key={booking.booking_id}
                    className="border-b border-tride-border/50 text-tride-text"
                  >
                    <td className="py-3 pr-4 font-medium">
                      {booking.booking_id}
                    </td>
                    <td className="py-3 pr-4">{booking.status}</td>
                    <td className="py-3 pr-4">{money(booking.fare)}</td>
                    <td className="py-3 pr-4">
                      {booking.invoice_status}
                    </td>
                    <td className="py-3">{booking.payout_status}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      <QuickActions />
    </div>
  )
}

export function AdminDashboard() {
  const [mode, setMode] = useState<"production" | "tests">("production")

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-tride-text">
            T-Ride Operations Dashboard
          </h1>
          <p className="text-sm text-tride-text-muted">
            Separate commercial operations from application testing.
          </p>
        </div>

        <div className="flex gap-2 rounded-xl border border-tride-border p-1">
          <button
            type="button"
            onClick={() => setMode("production")}
            aria-pressed={mode === "production"}
            className={`rounded-lg px-4 py-2 text-sm font-semibold ${
              mode === "production"
                ? "bg-tride-yellow text-black"
                : "text-tride-text-muted"
            }`}
          >
            Production
          </button>
          <button
            type="button"
            onClick={() => setMode("tests")}
            aria-pressed={mode === "tests"}
            className={`rounded-lg px-4 py-2 text-sm font-semibold ${
              mode === "tests"
                ? "bg-tride-yellow text-black"
                : "text-tride-text-muted"
            }`}
          >
            Tests
          </button>
        </div>
      </div>

      {mode === "production" ? (
        <ProductionDashboard />
      ) : (
        <div className="space-y-5">
          <div className="rounded-2xl border border-amber-500/40 bg-amber-500/10 p-5">
            <p className="font-semibold text-tride-text">
              Test / Simulation Data
            </p>
            <p className="mt-1 text-sm text-tride-text-muted">
              Historical application rides and dashboard charts are
              test data. Some charts still contain fixed sample values.
              Do not use these figures for financial reporting.
            </p>
          </div>
          <TestDashboard />
        </div>
      )}
    </div>
  )
}
