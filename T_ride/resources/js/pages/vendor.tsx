import { Head, Link } from "@inertiajs/react"
import { useEffect, useState } from "react"
import {
  addCartItem,
  cartQuantity,
  readCart,
} from "@/lib/public-cart"
import {
  ArrowLeft,
  BadgeCheck,
  Car,
  ChevronRight,
  Clock3,
  MapPin,
  PackageCheck,
  ShoppingBag,
  ShoppingCart,
  Star,
  Store,
  Truck,
} from "lucide-react"

type Product = {
  id: number
  name: string
  description?: string | null
  price: number
  sale_price?: number | null
  stock?: number | null
  sku?: string | null
  is_featured: boolean
}

type Vendor = {
  id: number
  name: string
  contact?: string | null
  address?: string | null
  city?: string | null
  country?: string | null
  rating: number
  is_open: boolean
  is_available_for_delivery: boolean
  delivery_range_km: number
  minimum_order: number
  delivery_fee: number
  business_timings?: string | null
  category?: string | null
  products: Product[]
}

type Props = {
  vendor: Vendor
}

export default function VendorPage({
  vendor,
}: Props) {
  const [cartCount, setCartCount] =
    useState(0)

  useEffect(() => {
    const syncCart = () =>
      setCartCount(cartQuantity(readCart()))

    syncCart()

    window.addEventListener(
      "tride-cart-updated",
      syncCart,
    )

    return () =>
      window.removeEventListener(
        "tride-cart-updated",
        syncCart,
      )
  }, [])

  const addProductToCart = (
    product: Product,
  ) => {
    if (
      product.stock !== null &&
      product.stock !== undefined &&
      product.stock <= 0
    ) {
      return
    }

    const hasSale =
      product.sale_price !== null &&
      product.sale_price !== undefined &&
      product.sale_price > 0 &&
      product.sale_price < product.price

    const input = {
      vendorId: vendor.id,
      vendorName: vendor.name,
      deliveryFee: vendor.delivery_fee,
      minimumOrder: vendor.minimum_order,
      productId: product.id,
      productName: product.name,
      unitPrice: hasSale
        ? product.sale_price!
        : product.price,
      stock: product.stock,
    }

    let result = addCartItem(input)

    if (result.vendorConflict) {
      const replace = window.confirm(
        "Your cart contains items from another vendor. Clear it and start a new order from this vendor?",
      )

      if (!replace) return

      result = addCartItem(input, true)
    }

    setCartCount(cartQuantity(result.cart))
  }

  return (
    <>
      <Head title={`${vendor.name} | T-Ride`} />

      <div className="min-h-screen bg-[#f7f7f5] text-black">

        <header className="sticky top-0 z-50 border-b border-black/5 bg-[#f7f7f5]/95 backdrop-blur">

          <div className="mx-auto flex max-w-7xl items-center justify-between px-5 py-4 lg:px-8">

            <Link
              href="/"
              className="flex items-center gap-3"
            >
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

            <div className="flex items-center gap-3">

              <Link
                href="/cart"
                className="inline-flex items-center gap-2 rounded-xl bg-[#ffb800] px-4 py-2.5 text-sm font-black"
              >
                <ShoppingCart className="h-4 w-4" />
                Cart ({cartCount})
              </Link>

              <Link
                href="/"
                className="hidden items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-bold shadow-sm ring-1 ring-black/5 sm:flex"
              >
                <ArrowLeft className="h-4 w-4" />
                Home
              </Link>

              <Link
                href="/admin/login"
                className="rounded-xl border border-black/10 bg-white px-4 py-2.5 text-sm font-bold"
              >
                Admin
              </Link>

            </div>

          </div>

        </header>

        <main>

          {/* VENDOR HERO */}
          <section className="border-b border-black/5 bg-white">

            <div className="mx-auto max-w-7xl px-5 py-10 lg:px-8 lg:py-14">

              <Link
                href="/#vendors"
                className="mb-7 inline-flex items-center gap-2 text-sm font-bold text-black/45 hover:text-black"
              >
                <ArrowLeft className="h-4 w-4" />
                Back to vendors
              </Link>

              <div className="grid gap-8 lg:grid-cols-[1fr_auto] lg:items-center">

                <div className="flex items-start gap-5">

                  <div className="flex h-20 w-20 shrink-0 items-center justify-center rounded-[26px] bg-[#ffb800]">
                    <Store className="h-9 w-9" />
                  </div>

                  <div>

                    <div className="flex flex-wrap items-center gap-2">

                      {vendor.category && (
                        <span className="rounded-full bg-[#ffb800]/15 px-3 py-1 text-xs font-black text-[#9a6e00]">
                          {vendor.category}
                        </span>
                      )}

                      <span
                        className={`rounded-full px-3 py-1 text-xs font-black ${
                          vendor.is_open
                            ? "bg-green-100 text-green-700"
                            : "bg-black/5 text-black/45"
                        }`}
                      >
                        {vendor.is_open
                          ? "OPEN"
                          : "CLOSED"}
                      </span>

                    </div>

                    <h1 className="mt-3 text-4xl font-black tracking-tight md:text-5xl">
                      {vendor.name}
                    </h1>

                    <div className="mt-4 flex flex-wrap gap-5 text-sm font-semibold text-black/50">

                      <div className="flex items-center gap-1.5">
                        <Star className="h-4 w-4 fill-[#ffb800] text-[#ffb800]" />
                        {vendor.rating.toFixed(1)}
                      </div>

                      <div className="flex items-center gap-1.5">
                        <MapPin className="h-4 w-4" />

                        {[vendor.city, vendor.country]
                          .filter(Boolean)
                          .join(", ") ||
                          "T-Ride marketplace"}
                      </div>

                      {vendor.is_available_for_delivery && (
                        <div className="flex items-center gap-1.5">
                          <BadgeCheck className="h-4 w-4 text-green-600" />
                          Delivery available
                        </div>
                      )}

                    </div>

                    {vendor.address && (
                      <p className="mt-4 max-w-2xl text-sm leading-6 text-black/45">
                        {vendor.address}
                      </p>
                    )}

                  </div>

                </div>

                <div className="grid min-w-[300px] grid-cols-3 gap-3">

                  <Metric
                    label="Delivery fee"
                    value={
                      vendor.delivery_fee > 0
                        ? `$${vendor.delivery_fee.toFixed(2)}`
                        : "Free"
                    }
                  />

                  <Metric
                    label="Minimum"
                    value={
                      vendor.minimum_order > 0
                        ? `$${vendor.minimum_order.toFixed(2)}`
                        : "None"
                    }
                  />

                  <Metric
                    label="Range"
                    value={
                      vendor.delivery_range_km > 0
                        ? `${vendor.delivery_range_km.toFixed(0)} km`
                        : "Local"
                    }
                  />

                </div>

              </div>

            </div>

          </section>

          {/* MENU */}
          <section>

            <div className="mx-auto max-w-7xl px-5 py-14 lg:px-8">

              <div className="flex items-end justify-between gap-5">

                <div>

                  <div className="text-xs font-black tracking-[0.2em] text-[#b27f00]">
                    MENU
                  </div>

                  <h2 className="mt-2 text-3xl font-black">
                    Products from {vendor.name}
                  </h2>

                  <p className="mt-2 text-black/45">
                    Browse currently available products from this vendor.
                  </p>

                </div>

                <div className="hidden rounded-2xl bg-white px-4 py-3 text-sm font-bold shadow-sm ring-1 ring-black/5 md:flex md:items-center md:gap-2">
                  <ShoppingBag className="h-5 w-5" />
                  {vendor.products.length} products
                </div>

              </div>

              {vendor.products.length > 0 ? (

                <div className="mt-9 grid gap-4 md:grid-cols-2 xl:grid-cols-3">

                  {vendor.products.map(
                    (product) => (
                      <ProductCard
                        key={product.id}
                        product={product}
                        onAdd={() =>
                          addProductToCart(product)
                        }
                      />
                    ),
                  )}

                </div>

              ) : (

                <div className="mt-10 rounded-[30px] border border-dashed border-black/10 bg-white p-12 text-center">

                  <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-[#ffb800]/15">
                    <ShoppingBag className="h-7 w-7 text-[#a97800]" />
                  </div>

                  <h3 className="mt-5 text-xl font-black">
                    Menu coming soon
                  </h3>

                  <p className="mx-auto mt-2 max-w-md text-sm leading-6 text-black/45">
                    {vendor.name} has not published
                    active products yet. They will
                    appear here automatically.
                  </p>

                </div>

              )}

            </div>

          </section>

          {/* DELIVERY INFORMATION */}
          <section className="border-y border-black/5 bg-white">

            <div className="mx-auto grid max-w-7xl gap-4 px-5 py-14 md:grid-cols-3 lg:px-8">

              <InfoCard
                icon={<Truck />}
                title="Delivery"
                text={
                  vendor.is_available_for_delivery
                    ? "This vendor currently supports T-Ride delivery."
                    : "Delivery is not currently enabled for this vendor."
                }
              />

              <InfoCard
                icon={<Clock3 />}
                title="Business hours"
                text={
                  vendor.business_timings ||
                  (vendor.is_open
                    ? "Currently open"
                    : "Currently closed")
                }
              />

              <InfoCard
                icon={<PackageCheck />}
                title="T-Ride Marketplace"
                text="Orders, courier and delivery are connected through the T-Ride platform."
              />

            </div>

          </section>

          {/* CTA */}
          <section>

            <div className="mx-auto max-w-7xl px-5 py-16 lg:px-8">

              <div className="overflow-hidden rounded-[38px] bg-black p-8 text-white md:p-12">

                <div className="grid gap-8 md:grid-cols-[1fr_auto] md:items-center">

                  <div>

                    <div className="text-sm font-black tracking-[0.16em] text-[#ffb800]">
                      T-RIDE DELIVERY
                    </div>

                    <h2 className="mt-3 text-3xl font-black">
                      Ready to order?
                    </h2>

                    <p className="mt-3 max-w-xl leading-7 text-white/55">
                      Ordering directly from the web
                      will be connected in the next
                      marketplace phase.
                    </p>

                  </div>

                  <div className="rounded-2xl bg-[#ffb800] px-6 py-4 font-black text-black">
                    Open T-Ride App
                  </div>

                </div>

              </div>

            </div>

          </section>

        </main>

        <footer className="border-t border-black/5 bg-white">

          <div className="mx-auto flex max-w-7xl flex-col gap-3 px-5 py-8 text-sm text-black/45 md:flex-row md:items-center md:justify-between lg:px-8">

            <div>
              © {new Date().getFullYear()} T-Ride LLC.
            </div>

            <Link
              href="/"
              className="font-bold text-black"
            >
              T-Ride Home
            </Link>

          </div>

        </footer>

      </div>
    </>
  )
}

function ProductCard({
  product,
  onAdd,
}: {
  product: Product
  onAdd: () => void
}) {
  const hasSale =
    product.sale_price !== null &&
    product.sale_price !== undefined &&
    product.sale_price > 0 &&
    product.sale_price < product.price

  const displayedPrice = hasSale
    ? product.sale_price!
    : product.price

  return (
    <div className="group overflow-hidden rounded-[28px] border border-black/5 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl">

      <div className="flex aspect-[16/8] items-center justify-center bg-[#ffb800]/12">

        <ShoppingBag className="h-12 w-12 text-[#a97800]" />

        {product.is_featured && (
          <div className="absolute" />
        )}

      </div>

      <div className="p-6">

        <div className="flex items-start justify-between gap-4">

          <div>

            {product.is_featured && (
              <div className="mb-2 text-xs font-black tracking-wide text-[#b27f00]">
                FEATURED
              </div>
            )}

            <h3 className="text-lg font-black">
              {product.name}
            </h3>

          </div>

          <ChevronRight className="h-5 w-5 text-black/25 transition group-hover:translate-x-1" />

        </div>

        {product.description && (
          <p className="mt-3 line-clamp-2 text-sm leading-6 text-black/45">
            {product.description}
          </p>
        )}

        <div className="mt-5 flex items-end justify-between border-t border-black/5 pt-4">

          <div>

            <div className="text-xl font-black text-[#a97800]">
              ${displayedPrice.toFixed(2)}
            </div>

            {hasSale && (
              <div className="text-sm font-semibold text-black/35 line-through">
                ${product.price.toFixed(2)}
              </div>
            )}

          </div>

          {product.stock !== null &&
            product.stock !== undefined && (
              <span className="text-xs font-bold text-black/40">
                {product.stock > 0
                  ? `${product.stock} available`
                  : "Out of stock"}
              </span>
            )}

        </div>

      <button
        type="button"
        disabled={
          product.stock !== null &&
          product.stock !== undefined &&
          product.stock <= 0
        }
        onClick={onAdd}
        className="mt-4 w-full rounded-2xl bg-[#ffb800] px-4 py-3 font-black text-black transition hover:brightness-95 disabled:cursor-not-allowed disabled:bg-black/10 disabled:text-black/30"
      >
        {product.stock !== null &&
        product.stock !== undefined &&
        product.stock <= 0
          ? "Out of stock"
          : "Add to cart"}
      </button>

      </div>

    </div>
  )
}

function Metric({
  label,
  value,
}: {
  label: string
  value: string
}) {
  return (
    <div className="rounded-2xl bg-[#f7f7f5] p-4 text-center">

      <div className="text-lg font-black">
        {value}
      </div>

      <div className="mt-1 text-[11px] font-bold text-black/40">
        {label}
      </div>

    </div>
  )
}

function InfoCard({
  icon,
  title,
  text,
}: {
  icon: React.ReactNode
  title: string
  text: string
}) {
  return (
    <div className="rounded-[26px] bg-[#f7f7f5] p-6">

      <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#ffb800]">
        {icon}
      </div>

      <h3 className="mt-5 font-black">
        {title}
      </h3>

      <p className="mt-2 text-sm leading-6 text-black/45">
        {text}
      </p>

    </div>
  )
}
