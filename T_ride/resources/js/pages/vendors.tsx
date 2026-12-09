import { Head, Link, router } from "@inertiajs/react"
import {
  ArrowLeft,
  Car,
  MapPin,
  Search,
  Star,
  Store,
} from "lucide-react"
import { useState } from "react"

type Vendor = {
  id: number
  name: string
  city?: string | null
  country?: string | null
  rating: number
  is_open: boolean
  is_available_for_delivery: boolean
  delivery_fee: number
  minimum_order: number
}

type Props = {
  vendors: Vendor[]
  filters: {
    q?: string
    status?: string
  }
}

export default function VendorsPage({
  vendors = [],
  filters,
}: Props) {
  const [query, setQuery] = useState(filters?.q ?? "")
  const [status, setStatus] = useState(filters?.status ?? "all")

  const applyFilters = (nextStatus = status) => {
    router.get(
      "/vendors",
      {
        q: query,
        status: nextStatus,
      },
      {
        preserveState: true,
        preserveScroll: true,
      },
    )
  }

  return (
    <>
      <Head title="Vendors | T-Ride" />

      <div className="min-h-screen bg-[#f7f7f5] text-black">

        <header className="sticky top-0 z-40 border-b border-black/5 bg-[#f7f7f5]/95 backdrop-blur">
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

            <Link
              href="/"
              className="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-bold shadow-sm ring-1 ring-black/5"
            >
              <ArrowLeft className="h-4 w-4" />
              Home
            </Link>

          </div>
        </header>

        <main className="mx-auto max-w-7xl px-5 py-12 lg:px-8">

          <div className="max-w-2xl">

            <div className="text-xs font-black tracking-[0.2em] text-[#b27f00]">
              T-RIDE MARKETPLACE
            </div>

            <h1 className="mt-3 text-4xl font-black tracking-tight md:text-5xl">
              Discover vendors.
            </h1>

            <p className="mt-4 leading-7 text-black/50">
              Explore restaurants, stores and businesses available
              through the T-Ride marketplace.
            </p>

          </div>

          <div className="mt-8 rounded-[28px] bg-white p-4 shadow-sm ring-1 ring-black/5">

            <div className="grid gap-3 md:grid-cols-[1fr_auto]">

              <div className="relative">

                <Search className="absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-black/30" />

                <input
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === "Enter") {
                      applyFilters()
                    }
                  }}
                  placeholder="Search vendor, city or country..."
                  className="w-full rounded-2xl border border-black/10 bg-[#fafaf8] py-3 pl-12 pr-4 outline-none focus:border-[#ffb800]"
                />

              </div>

              <button
                type="button"
                onClick={() => applyFilters()}
                className="rounded-2xl bg-black px-6 py-3 font-black text-white"
              >
                Search
              </button>

            </div>

            <div className="mt-4 flex flex-wrap gap-2">

              {[
                ["all", "All"],
                ["open", "Open now"],
                ["closed", "Closed"],
              ].map(([value, label]) => (
                <button
                  key={value}
                  type="button"
                  onClick={() => {
                    setStatus(value)
                    applyFilters(value)
                  }}
                  className={`rounded-full px-4 py-2 text-sm font-bold ${
                    status === value
                      ? "bg-[#ffb800] text-black"
                      : "bg-black/5 text-black/55"
                  }`}
                >
                  {label}
                </button>
              ))}

            </div>

          </div>

          <div className="mt-8 flex items-center justify-between">

            <div className="text-sm font-bold text-black/45">
              {vendors.length} vendor{vendors.length === 1 ? "" : "s"}
            </div>

          </div>

          {vendors.length > 0 ? (

            <div className="mt-5 grid gap-4 md:grid-cols-2 lg:grid-cols-3">

              {vendors.map((vendor) => (
                <Link
                  key={vendor.id}
                  href={`/vendors/${vendor.id}`}
                  className="group rounded-[28px] border border-black/5 bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:shadow-xl"
                >

                  <div className="flex items-start justify-between">

                    <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#ffb800]/15">
                      <Store className="h-6 w-6 text-[#a97800]" />
                    </div>

                    <span
                      className={`rounded-full px-3 py-1 text-xs font-black ${
                        vendor.is_open
                          ? "bg-green-100 text-green-700"
                          : "bg-black/5 text-black/45"
                      }`}
                    >
                      {vendor.is_open ? "OPEN" : "CLOSED"}
                    </span>

                  </div>

                  <h2 className="mt-5 text-xl font-black">
                    {vendor.name}
                  </h2>

                  <div className="mt-2 flex items-center gap-2 text-sm text-black/45">
                    <MapPin className="h-4 w-4" />

                    {[vendor.city, vendor.country]
                      .filter(Boolean)
                      .join(", ") || "T-Ride marketplace"}
                  </div>

                  <div className="mt-5 grid grid-cols-3 gap-2 border-t border-black/5 pt-4">

                    <Metric
                      label="Rating"
                      value={vendor.rating.toFixed(1)}
                      icon={<Star className="h-3.5 w-3.5 fill-[#ffb800] text-[#ffb800]" />}
                    />

                    <Metric
                      label="Delivery"
                      value={
                        vendor.is_available_for_delivery
                          ? "Yes"
                          : "No"
                      }
                    />

                    <Metric
                      label="Fee"
                      value={
                        vendor.delivery_fee > 0
                          ? `$${vendor.delivery_fee.toFixed(2)}`
                          : "Free"
                      }
                    />

                  </div>

                </Link>
              ))}

            </div>

          ) : (

            <div className="mt-8 rounded-[30px] border border-dashed border-black/10 bg-white p-12 text-center">

              <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-[#ffb800]/15">
                <Store className="h-7 w-7 text-[#a97800]" />
              </div>

              <h2 className="mt-5 text-xl font-black">
                No vendors found
              </h2>

              <p className="mt-2 text-sm text-black/45">
                Try another search or filter.
              </p>

            </div>

          )}

        </main>

      </div>
    </>
  )
}

function Metric({
  label,
  value,
  icon,
}: {
  label: string
  value: string
  icon?: React.ReactNode
}) {
  return (
    <div className="rounded-xl bg-[#fafaf8] p-3">

      <div className="flex items-center gap-1 text-sm font-black">
        {icon}
        {value}
      </div>

      <div className="mt-1 text-[10px] font-bold text-black/35">
        {label}
      </div>

    </div>
  )
}
