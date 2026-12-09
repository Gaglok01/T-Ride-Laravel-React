import { Head, Link } from "@inertiajs/react"
import {
  ArrowRight,
  Building2,
  Car,
  ChevronRight,
  Clock3,
  Crown,
  MapPin,
  PackageCheck,
  ShieldCheck,
  ShoppingBag,
  Sparkles,
  Star,
  Store,
  Truck,
  UserRound,
  UsersRound,
} from "lucide-react"

type Vendor = {
  id: number
  name: string
  city?: string | null
  country?: string | null
  rating: number
  is_open: boolean
  is_available_for_delivery: boolean
  delivery_fee: number
  min_order_amount: number
}

type Product = {
  id: number | null
  name: string
  price: number | null
  vendor_id?: number | null
}

type Props = {
  vendors: Vendor[]
  products: Product[]
}

const services = [
  {
    id: "ride",
    title: "Ride",
    subtitle: "T-Go, Comfort, XL & Elite",
    description:
      "From everyday transportation to premium mobility, choose the experience that fits your trip.",
    icon: Car,
    href: "#ride",
    action: "Explore Ride",
  },
  {
    id: "courier",
    title: "Courier",
    subtitle: "Packages & documents",
    description:
      "Send documents, parcels and local packages through the T-Ride courier network.",
    icon: PackageCheck,
    href: "/courier",
    action: "Explore Courier",
  },
  {
    id: "delivery",
    title: "Food & Local Delivery",
    subtitle: "Restaurants & local vendors",
    description:
      "Discover restaurants, stores and local businesses connected to the T-Ride marketplace.",
    icon: ShoppingBag,
    href: "/vendors",
    action: "Browse Vendors",
  },
  {
    id: "rental",
    title: "Rental",
    subtitle: "Flexible rentals",
    description:
      "Flexible rental options for customers who need transportation beyond a single trip.",
    icon: Truck,
    href: "/rental",
    action: "Explore Rental",
  },
]

const trustPoints = [
  {
    icon: ShieldCheck,
    title: "Safety first",
    text: "Driver eligibility, trip monitoring and operational controls designed around trusted mobility.",
  },
  {
    icon: MapPin,
    title: "Built for local movement",
    text: "Transportation and delivery services designed around the communities T-Ride serves.",
  },
  {
    icon: Clock3,
    title: "Connected operations",
    text: "Riders, drivers, couriers, vendors and dispatch operations connected through one platform.",
  },
]

const markets = [
  {
    city: "Omaha",
    region: "Nebraska",
    status: "LIVE",
    active: true,
  },
  {
    city: "New York",
    region: "New York",
    status: "EXPANDING",
    active: false,
  },
  {
    city: "Iowa City",
    region: "Iowa",
    status: "EXPANDING",
    active: false,
  },
  {
    city: "Atlanta",
    region: "Georgia",
    status: "EXPANDING",
    active: false,
  },
  {
    city: "Columbus",
    region: "Ohio",
    status: "EXPANDING",
    active: false,
  },
  {
    city: "Henrico",
    region: "Virginia",
    status: "EXPANDING",
    active: false,
  },
]

export default function Home({
  vendors = [],
  products = [],
}: Props) {
  return (
    <>
      <Head title="T-Ride | Ride. Deliver. Move." />

      <div className="min-h-screen bg-[#f7f7f5] text-black">

        {/* HEADER */}
        <header className="sticky top-0 z-50 border-b border-black/5 bg-[#f7f7f5]/95 backdrop-blur-xl">
          <div className="mx-auto flex max-w-7xl items-center justify-between px-5 py-4 lg:px-8">

            <Link href="/" className="flex items-center gap-3">
              <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#ffb800] shadow-sm">
                <Car className="h-6 w-6" />
              </div>

              <div>
                <div className="text-xl font-black tracking-tight">
                  T-Ride
                </div>

                <div className="text-[11px] font-semibold text-black/45">
                  Ride. Deliver. Move.
                </div>
              </div>
            </Link>

            <nav className="hidden items-center gap-7 text-sm font-semibold lg:flex">
              <a
                href="#services"
                className="transition hover:text-[#b27f00]"
              >
                Services
              </a>

              <a
                href="#why-tride"
                className="transition hover:text-[#b27f00]"
              >
                Why T-Ride
              </a>

              <Link
                href="/vendors"
                className="transition hover:text-[#b27f00]"
              >
                Marketplace
              </Link>

              <Link
                href="/rental/vehicles"
                className="transition hover:text-[#b27f00]"
              >
                Browse Vehicles
              </Link>

              <Link
                href="/rental/owner"
                className="transition hover:text-[#b27f00]"
              >
                Rent Out Your Vehicle
              </Link>

              <a
                href="#business"
                className="transition hover:text-[#b27f00]"
              >
                Partners
              </a>

              <a
                href="#markets"
                className="transition hover:text-[#b27f00]"
              >
                Markets
              </a>
            </nav>

            <div className="flex items-center gap-2">
              <details className="relative hidden sm:block">
                <summary className="cursor-pointer list-none rounded-xl px-4 py-2.5 text-sm font-bold transition hover:bg-black/5">
                  Sign in
                </summary>

                <div className="absolute right-0 top-full z-50 mt-2 w-52 overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-black/10">
                  <Link
                    href="/customer/login"
                    className="block px-5 py-4 text-sm font-bold transition hover:bg-black/5"
                  >
                    Customer Sign In
                  </Link>

                  <Link
                    href="/vendor/login"
                    className="block border-t border-black/5 px-5 py-4 text-sm font-bold transition hover:bg-black/5"
                  >
                    Vendor Sign In
                  </Link>
                </div>
              </details>

              <a
                href="#services"
                className="rounded-xl bg-black px-4 py-2.5 text-sm font-black text-white transition hover:bg-[#ffb800] hover:text-black"
              >
                Get started
              </a>
            </div>
          </div>
        </header>

        <main>

          {/* HERO */}
          <section className="relative overflow-hidden">
            <div className="pointer-events-none absolute -left-40 top-20 h-80 w-80 rounded-full bg-[#ffb800]/10 blur-3xl" />
            <div className="pointer-events-none absolute right-0 top-0 h-96 w-96 rounded-full bg-black/[0.025] blur-3xl" />

            <div className="relative mx-auto grid max-w-7xl gap-12 px-5 py-16 lg:grid-cols-[1.15fr_.85fr] lg:px-8 lg:py-24">

              <div className="flex flex-col justify-center">

                <div className="mb-5 inline-flex w-fit items-center gap-2 rounded-full bg-[#ffb800]/15 px-4 py-2 text-sm font-extrabold text-[#8c6500]">
                  <Sparkles className="h-4 w-4" />
                  One platform. More ways to move.
                </div>

                <h1 className="max-w-3xl text-5xl font-black leading-[0.98] tracking-[-0.05em] md:text-7xl">
                  Move people.
                  <br />
                  Move packages.
                  <br />
                  <span className="text-[#d89b00]">
                    Move possibilities.
                  </span>
                </h1>

                <p className="mt-7 max-w-2xl text-lg leading-8 text-black/55">
                  T-Ride connects riders, drivers, couriers,
                  vendors and businesses through one intelligent
                  mobility and delivery ecosystem.
                </p>

                <div className="mt-9 flex flex-wrap gap-3">
                  <a
                    href="#services"
                    className="inline-flex items-center gap-2 rounded-2xl bg-[#ffb800] px-6 py-4 font-black shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg"
                  >
                    Explore T-Ride
                    <ArrowRight className="h-5 w-5" />
                  </a>

                  <Link
                    href="/vendors"
                    className="inline-flex items-center gap-2 rounded-2xl bg-white px-6 py-4 font-black shadow-sm ring-1 ring-black/5 transition hover:-translate-y-0.5 hover:shadow-lg"
                  >
                    Browse Marketplace
                    <Store className="h-5 w-5" />
                  </Link>
                </div>

                <div className="mt-10 grid max-w-2xl grid-cols-3 gap-3">
                  <Metric value="4+" label="Mobility services" />
                  <Metric value="24/7" label="Platform access" />
                  <Metric value="1" label="Connected ecosystem" />
                </div>
              </div>

              {/* HERO NETWORK CARD */}
              <div className="relative min-h-[490px]">
                <div className="absolute inset-0 rotate-[1.5deg] rounded-[44px] bg-[#ffb800]" />

                <div className="absolute inset-5 overflow-hidden rounded-[36px] bg-black p-7 text-white shadow-2xl">
                  <div className="pointer-events-none absolute -right-20 -top-24 h-64 w-64 rounded-full bg-[#ffb800]/10 blur-3xl" />

                  <div className="relative flex items-center justify-between">
                    <div>
                      <div className="text-sm font-semibold text-white/55">
                        T-Ride Network
                      </div>

                      <div className="mt-1 text-2xl font-black">
                        What can we move for you?
                      </div>
                    </div>

                    <div className="rounded-2xl bg-white/10 p-3">
                      <MapPin className="h-6 w-6 text-[#ffb800]" />
                    </div>
                  </div>

                  <div className="relative mt-8 space-y-3">
                    <HeroService
                      href="/ride"
                      icon={<Car />}
                      title="Ride"
                      text="Request transportation"
                    />

                    <HeroService
                      href="/courier"
                      icon={<PackageCheck />}
                      title="Courier"
                      text="Send a package"
                    />

                    <HeroService
                      href="/vendors"
                      icon={<ShoppingBag />}
                      title="Delivery"
                      text="Order from local vendors"
                    />

                    <HeroService
                      href="/rental"
                      icon={<Truck />}
                      title="Rental"
                      text="Explore flexible rentals"
                    />
                  </div>

                </div>
              </div>

            </div>
          </section>

          {/* SERVICES */}
          <section
            id="services"
            className="border-y border-black/5 bg-white"
          >
            <div className="mx-auto max-w-7xl px-5 py-20 lg:px-8">

              <SectionTitle
                eyebrow="T-RIDE SERVICES"
                title="More than a ride."
                text="Transportation, courier, delivery and rental services connected through one platform."
              />

              <div className="mt-10 grid gap-4 md:grid-cols-2 lg:grid-cols-4">

                {services.map((service) => {
                  const Icon = service.icon

                  const content = (
                    <>
                      <div className="flex items-start justify-between gap-4">
                        <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#ffb800]">
                          <Icon className="h-6 w-6" />
                        </div>

                        <span className="rounded-full bg-black/5 px-3 py-1 text-[10px] font-black uppercase tracking-wider text-black/40">
                          T-Ride
                        </span>
                      </div>

                      <div className="mt-6 text-xl font-black">
                        {service.title}
                      </div>

                      <div className="mt-1 text-sm font-bold text-[#b27f00]">
                        {service.subtitle}
                      </div>

                      <p className="mt-4 min-h-[72px] text-sm leading-6 text-black/50">
                        {service.description}
                      </p>

                      <div className="mt-5 flex items-center gap-1 text-sm font-black">
                        {service.action}
                        <ChevronRight className="h-4 w-4 transition-transform group-hover:translate-x-1" />
                      </div>
                    </>
                  )

                  return service.href.startsWith("/") ? (
                    <Link
                      key={service.id}
                      href={service.href}
                      className="group rounded-[28px] border border-black/5 bg-[#fafaf8] p-6 transition hover:-translate-y-1 hover:shadow-xl"
                    >
                      {content}
                    </Link>
                  ) : (
                    <a
                      key={service.id}
                      href={service.href}
                      className="group rounded-[28px] border border-black/5 bg-[#fafaf8] p-6 transition hover:-translate-y-1 hover:shadow-xl"
                    >
                      {content}
                    </a>
                  )
                })}

              </div>
            </div>
          </section>

          {/* PLATFORM */}
          <section>
            <div className="mx-auto max-w-7xl px-5 py-20 lg:px-8">

              <SectionTitle
                eyebrow="ONE T-RIDE ECOSYSTEM"
                title="Built to move more than people."
                text="Every T-Ride service belongs to the same connected mobility network."
              />

              <div className="mt-12 grid gap-5 lg:grid-cols-2">

                <div
                  id="ride"
                  className="relative overflow-hidden rounded-[36px] bg-black p-8 text-white md:p-10"
                >
                  <div className="absolute -right-12 -top-12 h-48 w-48 rounded-full bg-[#ffb800]/15" />

                  <div className="relative">
                    <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#ffb800] text-black">
                      <Car className="h-7 w-7" />
                    </div>

                    <div className="mt-8 text-xs font-black tracking-[0.2em] text-[#ffb800]">
                      T-RIDE MOBILITY
                    </div>

                    <h3 className="mt-3 text-3xl font-black">
                      Your ride. Your way.
                    </h3>

                    <p className="mt-4 max-w-lg leading-7 text-white/55">
                      From everyday trips to more spacious and premium
                      experiences, T-Ride gives riders flexible ways to move.
                    </p>

                    <div className="mt-7 flex flex-wrap gap-2">
                      {["T-Go", "T-Comfort", "T-XL", "T-Elite"].map((item) => (
                        <span
                          key={item}
                          className="rounded-full bg-white/10 px-4 py-2 text-sm font-bold"
                        >
                          {item}
                        </span>
                      ))}
                    </div>
                  </div>
                </div>

                <div
                  id="courier"
                  className="relative overflow-hidden rounded-[36px] bg-[#ffb800] p-8 md:p-10"
                >
                  <PackageCheck className="h-14 w-14" />

                  <div className="mt-8 text-xs font-black tracking-[0.2em] text-black/50">
                    T-RIDE COURIER
                  </div>

                  <h3 className="mt-3 text-3xl font-black">
                    Send it across town.
                  </h3>

                  <p className="mt-4 max-w-lg leading-7 text-black/60">
                    Documents, parcels and local packages can move through
                    the same T-Ride network built for reliable transportation.
                  </p>

                  <div className="mt-8 flex items-center gap-3 font-black">
                    <Clock3 className="h-5 w-5" />
                    Local delivery made simple
                  </div>
                </div>

                <div
                  id="delivery"
                  className="relative overflow-hidden rounded-[36px] bg-white p-8 shadow-sm ring-1 ring-black/5 md:p-10"
                >
                  <ShoppingBag className="h-14 w-14 text-[#c58d00]" />

                  <div className="mt-8 text-xs font-black tracking-[0.2em] text-[#a97800]">
                    T-RIDE DELIVERY
                  </div>

                  <h3 className="mt-3 text-3xl font-black">
                    Local businesses, closer.
                  </h3>

                  <p className="mt-4 max-w-lg leading-7 text-black/50">
                    Restaurants and vendors can connect with customers
                    through the T-Ride marketplace and delivery network.
                  </p>

                  <Link
                    href="/vendors"
                    className="mt-8 inline-flex items-center gap-2 font-black"
                  >
                    Browse marketplace
                    <ArrowRight className="h-5 w-5" />
                  </Link>
                </div>

                <div
                  id="rental"
                  className="relative overflow-hidden rounded-[36px] border border-black/5 bg-[#eeece6] p-8 md:p-10"
                >
                  <Truck className="h-14 w-14" />

                  <div className="mt-8 text-xs font-black tracking-[0.2em] text-black/45">
                    T-RIDE RENTAL
                  </div>

                  <h3 className="mt-3 text-3xl font-black">
                    Need it longer?
                  </h3>

                  <p className="mt-4 max-w-lg leading-7 text-black/50">
                    T-Ride extends beyond individual trips with flexible
                    rental options for customers with longer-term mobility needs.
                  </p>

                  <Link
                    href="/rental/vehicles"
                    className="mt-8 inline-flex items-center gap-2 font-black transition hover:text-[#b27f00]"
                  >
                    Browse Vehicles
                    <ArrowRight className="h-5 w-5" />
                  </Link>

                  <Link
                    href="/rental/owner"
                    className="mt-4 block text-sm font-bold text-black/60 transition hover:text-[#b27f00]"
                  >
                    Rent Out Your Vehicle
                  </Link>
                </div>

              </div>
            </div>
          </section>

          {/* WHY T-RIDE */}
          <section
            id="why-tride"
            className="border-y border-black/5 bg-black text-white"
          >
            <div className="mx-auto max-w-7xl px-5 py-20 lg:px-8">

              <div className="grid gap-12 lg:grid-cols-[.85fr_1.15fr]">

                <div>
                  <div className="text-xs font-black tracking-[0.2em] text-[#ffb800]">
                    WHY T-RIDE
                  </div>

                  <h2 className="mt-4 max-w-xl text-4xl font-black tracking-tight md:text-5xl">
                    Mobility built as one connected operation.
                  </h2>

                  <p className="mt-5 max-w-xl leading-7 text-white/50">
                    T-Ride is designed to connect customers, drivers,
                    couriers, vendors and operational teams instead of
                    treating every service as a separate experience.
                  </p>
                </div>

                <div className="grid gap-4">
                  {trustPoints.map((point) => {
                    const Icon = point.icon

                    return (
                      <div
                        key={point.title}
                        className="rounded-[28px] border border-white/10 bg-white/[0.06] p-6"
                      >
                        <div className="flex gap-4">
                          <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#ffb800] text-black">
                            <Icon className="h-6 w-6" />
                          </div>

                          <div>
                            <h3 className="text-lg font-black">
                              {point.title}
                            </h3>

                            <p className="mt-2 text-sm leading-6 text-white/50">
                              {point.text}
                            </p>
                          </div>
                        </div>
                      </div>
                    )
                  })}
                </div>

              </div>
            </div>
          </section>

          {/* VENDORS */}
          <section id="vendors">
            <div className="mx-auto max-w-7xl px-5 py-20 lg:px-8">

              <div className="flex flex-col justify-between gap-5 md:flex-row md:items-end">
                <SectionTitle
                  eyebrow="LOCAL MARKETPLACE"
                  title="Discover T-Ride vendors."
                  text="Restaurants, stores and local businesses connected to the T-Ride delivery network."
                />

                <Link
                  href="/vendors"
                  className="inline-flex items-center gap-2 font-black"
                >
                  View all vendors
                  <ArrowRight className="h-5 w-5" />
                </Link>
              </div>

              {vendors.length > 0 ? (
                <div className="mt-10 grid gap-4 md:grid-cols-2 lg:grid-cols-3">

                  {vendors.map((vendor) => (
                    <Link
                      key={vendor.id}
                      href={`/vendors/${vendor.id}`}
                      className="block rounded-[28px] border border-black/5 bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:shadow-xl"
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

                      <h3 className="mt-5 text-xl font-black">
                        {vendor.name}
                      </h3>

                      <div className="mt-2 flex items-center gap-2 text-sm text-black/45">
                        <MapPin className="h-4 w-4" />

                        {[vendor.city, vendor.country]
                          .filter(Boolean)
                          .join(", ") || "T-Ride marketplace"}
                      </div>

                      <div className="mt-5 flex items-center justify-between border-t border-black/5 pt-4">

                        <div className="flex items-center gap-1 font-bold">
                          <Star className="h-4 w-4 fill-[#ffb800] text-[#ffb800]" />
                          {vendor.rating.toFixed(1)}
                        </div>

                        <div className="text-sm font-semibold text-black/45">
                          {vendor.is_available_for_delivery
                            ? "Delivery available"
                            : "Pickup only"}
                        </div>
                      </div>
                    </Link>
                  ))}

                </div>
              ) : (
                <EmptyState
                  icon={<Store />}
                  title="Vendors coming soon"
                  text="Active vendors will appear here automatically as the T-Ride marketplace grows."
                />
              )}

            </div>
          </section>

          {/* PRODUCTS */}
          <section
            id="products"
            className="border-y border-black/5 bg-white"
          >
            <div className="mx-auto max-w-7xl px-5 py-20 lg:px-8">

              <div className="flex flex-col justify-between gap-5 md:flex-row md:items-end">
                <SectionTitle
                  eyebrow="MARKETPLACE"
                  title="Shop through T-Ride."
                  text="Products from active T-Ride vendors are connected directly to the marketplace."
                />

                <Link
                  href="/products"
                  className="inline-flex items-center gap-2 font-black"
                >
                  Browse products
                  <ArrowRight className="h-5 w-5" />
                </Link>
              </div>

              {products.length > 0 ? (
                <div className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

                  {products.map((product, index) => (
                    <div
                      key={product.id ?? index}
                      className="rounded-[26px] border border-black/5 bg-[#fafaf8] p-5"
                    >
                      <div className="flex aspect-[4/3] items-center justify-center rounded-2xl bg-[#ffb800]/12">
                        <ShoppingBag className="h-10 w-10 text-[#b07e00]" />
                      </div>

                      <div className="mt-4 font-black">
                        {product.name}
                      </div>

                      {product.price !== null && (
                        <div className="mt-1 text-lg font-black text-[#b07e00]">
                          ${product.price.toFixed(2)}
                        </div>
                      )}
                    </div>
                  ))}

                </div>
              ) : (
                <EmptyState
                  icon={<ShoppingBag />}
                  title="Products are coming"
                  text="Products added by active vendors will automatically populate this section."
                />
              )}

            </div>
          </section>

          {/* MARKETS */}
          <section id="markets">
            <div className="mx-auto max-w-7xl px-5 py-20 lg:px-8">

              <SectionTitle
                eyebrow="T-RIDE MARKETS"
                title="Local roots. Growing reach."
                text="T-Ride is building a mobility network designed to expand market by market."
              />

              <div className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">

                {markets.map((market) => (
                  <div
                    key={`${market.city}-${market.region}`}
                    className={`rounded-[28px] border p-6 ${
                      market.active
                        ? "border-[#ffb800] bg-[#ffb800]"
                        : "border-black/5 bg-white"
                    }`}
                  >
                    <div className="flex items-center justify-between gap-4">

                      <div className={`flex h-11 w-11 items-center justify-center rounded-2xl ${
                        market.active
                          ? "bg-black text-[#ffb800]"
                          : "bg-black/5"
                      }`}>
                        <MapPin className="h-5 w-5" />
                      </div>

                      <span className={`rounded-full px-3 py-1 text-[10px] font-black tracking-wider ${
                        market.active
                          ? "bg-black text-white"
                          : "bg-[#ffb800]/15 text-[#8c6500]"
                      }`}>
                        {market.status}
                      </span>

                    </div>

                    <div className="mt-6 text-2xl font-black">
                      {market.city}
                    </div>

                    <div className={`mt-1 text-sm font-semibold ${
                      market.active ? "text-black/60" : "text-black/45"
                    }`}>
                      {market.region}
                    </div>
                  </div>
                ))}

              </div>
            </div>
          </section>

          {/* BUSINESS */}
          <section id="business">
            <div className="mx-auto max-w-7xl px-5 pb-20 lg:px-8">

              <div className="overflow-hidden rounded-[40px] bg-black px-7 py-10 text-white md:px-12 md:py-14">

                <div className="grid gap-10 md:grid-cols-2 md:items-center">

                  <div>
                    <div className="text-sm font-black tracking-[0.18em] text-[#ffb800]">
                      GROW WITH T-RIDE
                    </div>

                    <h2 className="mt-3 text-4xl font-black tracking-tight">
                      Drive. Sell. Deliver. Grow.
                    </h2>

                    <p className="mt-4 max-w-xl leading-7 text-white/55">
                      Join the T-Ride ecosystem as a driver,
                      vendor, courier, fleet or business partner.
                    </p>

                    <Link
                      href="/vendors"
                      className="mt-7 inline-flex items-center gap-2 rounded-2xl bg-[#ffb800] px-5 py-3 font-black text-black"
                    >
                      Explore marketplace
                      <ArrowRight className="h-5 w-5" />
                    </Link>
                  </div>

                  <div className="grid gap-3 sm:grid-cols-2">

                    <PartnerCard
                      href="/become-a-driver"
                      icon={<UserRound />}
                      title="Become a Driver"
                      text="Move people and opportunities."
                    />

                    <PartnerCard
                      href="/become-a-vendor"
                      icon={<Building2 />}
                      title="Become a Vendor"
                      text="Connect your business to customers."
                    />

                    <PartnerCard
                      href="/business-partners"
                      icon={<UsersRound />}
                      title="Business Partners"
                      text="Build transportation solutions with T-Ride."
                    />

                    <PartnerCard
                      href="/fleet-partners"
                      icon={<Crown />}
                      title="Fleet Partners"
                      text="Bring vehicles and operations into the network."
                    />

                  </div>
                </div>

              </div>
            </div>
          </section>

          {/* FINAL CTA */}
          <section className="bg-[#ffb800]">
            <div className="mx-auto flex max-w-7xl flex-col gap-8 px-5 py-16 md:flex-row md:items-center md:justify-between lg:px-8">

              <div>
                <div className="text-sm font-black tracking-[0.18em] text-black/50">
                  T-RIDE
                </div>

                <h2 className="mt-2 max-w-2xl text-4xl font-black tracking-tight md:text-5xl">
                  Wherever life is going, move with T-Ride.
                </h2>
              </div>

              <div className="flex flex-wrap gap-3">
                <a
                  href="#services"
                  className="rounded-2xl bg-black px-6 py-4 font-black text-white"
                >
                  Explore services
                </a>

                <Link
                  href="/vendors"
                  className="rounded-2xl bg-white px-6 py-4 font-black shadow-sm"
                >
                  Browse vendors
                </Link>
              </div>

            </div>
          </section>

        </main>

        {/* FOOTER */}
        <footer className="bg-black text-white">
          <div className="mx-auto max-w-7xl px-5 py-14 lg:px-8">

            <div className="grid gap-10 md:grid-cols-2 lg:grid-cols-4">

              <div>
                <div className="flex items-center gap-3">
                  <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#ffb800] text-black">
                    <Car className="h-6 w-6" />
                  </div>

                  <div>
                    <div className="text-xl font-black">
                      T-Ride
                    </div>

                    <div className="text-xs text-white/40">
                      Ride. Deliver. Move.
                    </div>
                  </div>
                </div>

                <p className="mt-5 max-w-xs text-sm leading-6 text-white/40">
                  One connected ecosystem for mobility, courier,
                  delivery, rentals and local business.
                </p>
              </div>

              <FooterGroup
                title="Services"
                links={[
                  ["Ride", "/ride"],
                  ["Courier", "/courier"],
                  ["Delivery", "/vendors"],
                  ["Browse Vehicles", "/rental/vehicles"],
                  ["Rent Out Your Vehicle", "/rental/owner"],
                ]}
              />

              <FooterGroup
                title="Marketplace"
                links={[
                  ["Vendors", "/vendors"],
                  ["Products", "/products"],
                  ["Customer Sign In", "/customer/login"],
                  ["Vendor Sign In", "/vendor/login"],
                ]}
              />

              <FooterGroup
                title="Company"
                links={[
                  ["Why T-Ride", "#why-tride"],
                  ["Partners", "#business"],
                  ["Markets", "#markets"],
                ]}
              />

            </div>

            <div className="mt-12 flex flex-col gap-4 border-t border-white/10 pt-7 text-sm text-white/35 md:flex-row md:items-center md:justify-between">

              <div>
                © {new Date().getFullYear()} T-Ride LLC. All rights reserved.
              </div>

              <div className="flex flex-wrap gap-5">
                <span>Privacy</span>
                <span>Terms</span>

                <Link
                  href="/admin/login"
                  className="font-bold text-white/55 transition hover:text-white"
                >
                  Admin
                </Link>
              </div>

            </div>
          </div>
        </footer>

      </div>
    </>
  )
}

function Metric({
  value,
  label,
}: {
  value: string
  label: string
}) {
  return (
    <div className="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-black/5">
      <div className="text-xl font-black">
        {value}
      </div>

      <div className="mt-1 text-xs font-semibold text-black/40">
        {label}
      </div>
    </div>
  )
}

function HeroService({
  href,
  icon,
  title,
  text,
}: {
  href: string
  icon: React.ReactNode
  title: string
  text: string
}) {
  const className =
    "group flex items-center gap-4 rounded-2xl bg-white/[0.08] p-4 transition hover:bg-white/[0.14]"

  const content = (
    <>
      <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#ffb800] text-black">
        {icon}
      </div>

      <div className="min-w-0 flex-1">
        <div className="font-black">
          {title}
        </div>

        <div className="text-sm text-white/45">
          {text}
        </div>
      </div>

      <ChevronRight className="h-4 w-4 text-white/30 transition-transform group-hover:translate-x-1 group-hover:text-[#ffb800]" />
    </>
  )

  return href.startsWith("/") ? (
    <Link href={href} className={className}>
      {content}
    </Link>
  ) : (
    <a href={href} className={className}>
      {content}
    </a>
  )
}

function SectionTitle({
  eyebrow,
  title,
  text,
}: {
  eyebrow: string
  title: string
  text: string
}) {
  return (
    <div className="max-w-2xl">

      <div className="text-xs font-black tracking-[0.2em] text-[#b27f00]">
        {eyebrow}
      </div>

      <h2 className="mt-3 text-3xl font-black tracking-tight md:text-4xl">
        {title}
      </h2>

      <p className="mt-3 leading-7 text-black/50">
        {text}
      </p>

    </div>
  )
}

function EmptyState({
  icon,
  title,
  text,
}: {
  icon: React.ReactNode
  title: string
  text: string
}) {
  return (
    <div className="mt-10 rounded-[28px] border border-dashed border-black/10 bg-[#fafaf8] p-10 text-center">

      <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-[#ffb800]/15 text-[#a97800]">
        {icon}
      </div>

      <div className="mt-4 text-xl font-black">
        {title}
      </div>

      <div className="mx-auto mt-2 max-w-md text-sm leading-6 text-black/45">
        {text}
      </div>

    </div>
  )
}

function PartnerCard({
  href,
  icon,
  title,
  text,
}: {
  href: string
  icon: React.ReactNode
  title: string
  text: string
}) {
  return (
    <Link
      href={href}
      className="group rounded-2xl bg-white/10 p-4 transition hover:bg-white/15 hover:-translate-y-0.5"
    >

      <div className="flex items-center gap-3">
        <div className="text-[#ffb800]">
          {icon}
        </div>

        <span className="font-black">
          {title}
        </span>
      </div>

      <div className="mt-2 pl-9 text-xs leading-5 text-white/40">
        {text}
      </div>

      <div className="mt-3 pl-9 text-xs font-bold text-[#ffb800] opacity-70 transition group-hover:opacity-100">
        Learn more →
      </div>

    </Link>
  )
}

function FooterGroup({
  title,
  links,
}: {
  title: string
  links: [string, string][]
}) {
  return (
    <div>
      <div className="font-black">
        {title}
      </div>

      <div className="mt-4 flex flex-col gap-3 text-sm text-white/45">
        {links.map(([label, href]) =>
          href.startsWith("/") ? (
            <Link
              key={label}
              href={href}
              className="transition hover:text-white"
            >
              {label}
            </Link>
          ) : (
            <a
              key={label}
              href={href}
              className="transition hover:text-white"
            >
              {label}
            </a>
          ),
        )}
      </div>
    </div>
  )
}
