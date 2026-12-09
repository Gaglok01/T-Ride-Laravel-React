import { Head, Link, router } from "@inertiajs/react"
import {
  ArrowLeft,
  Car,
  ChevronRight,
  MapPin,
  Search,
  ShoppingBag,
  ShoppingCart,
  Sparkles,
  Store,
} from "lucide-react"
import { useEffect, useState } from "react"
import {
  addCartItem,
  cartQuantity,
  readCart,
} from "@/lib/public-cart"

type Product = {
  id: number
  vendor_id: number
  vendor_name?: string | null
  vendor_delivery_fee: number
  vendor_minimum_order: number

  name: string
  description?: string | null

  country?: string | null
  city?: string | null

  price: number
  sale_price?: number | null

  stock?: number | null
  sku?: string | null

  is_featured: boolean
}

type VendorOption = {
  id: number
  name: string
}

type Props = {
  products: Product[]
  vendors: VendorOption[]

  filters: {
    q?: string
    vendor?: string
    filter?: string
  }
}

export default function ProductsPage({
  products = [],
  vendors = [],
  filters,
}: Props) {
  const [query, setQuery] =
    useState(filters?.q ?? "")

  const [vendor, setVendor] =
    useState(filters?.vendor ?? "")

  const [filter, setFilter] =
    useState(filters?.filter ?? "all")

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

    const input = {
      vendorId: product.vendor_id,
      vendorName:
        product.vendor_name ?? "T-Ride Vendor",
      deliveryFee:
        product.vendor_delivery_fee ?? 0,
      minimumOrder:
        product.vendor_minimum_order ?? 0,
      productId: product.id,
      productName: product.name,
      unitPrice:
        product.sale_price !== null &&
        product.sale_price !== undefined &&
        product.sale_price > 0 &&
        product.sale_price < product.price
          ? product.sale_price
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

  const applyFilters = (
    nextFilter = filter,
    nextVendor = vendor,
  ) => {
    router.get(
      "/products",
      {
        q: query,
        vendor: nextVendor,
        filter: nextFilter,
      },
      {
        preserveState: true,
        preserveScroll: true,
      },
    )
  }

  return (
    <>
      <Head title="Products | T-Ride" />

      <div className="min-h-screen bg-[#f7f7f5] text-black">

        <header className="sticky top-0 z-40 border-b border-black/5 bg-[#f7f7f5]/95 backdrop-blur">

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

            <div className="flex items-center gap-2">

              <Link
                href="/cart"
                className="inline-flex items-center gap-2 rounded-xl bg-[#ffb800] px-4 py-2.5 text-sm font-black"
              >
                <ShoppingCart className="h-4 w-4" />
                Cart ({cartCount})
              </Link>

              <Link
                href="/vendors"
                className="hidden rounded-xl bg-white px-4 py-2.5 text-sm font-bold shadow-sm ring-1 ring-black/5 sm:block"
              >
                Vendors
              </Link>

              <Link
                href="/"
                className="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-bold shadow-sm ring-1 ring-black/5"
              >
                <ArrowLeft className="h-4 w-4" />
                Home
              </Link>

            </div>

          </div>

        </header>

        <main className="mx-auto max-w-7xl px-5 py-12 lg:px-8">

          <div className="max-w-2xl">

            <div className="text-xs font-black tracking-[0.2em] text-[#b27f00]">
              T-RIDE MARKETPLACE
            </div>

            <h1 className="mt-3 text-4xl font-black tracking-tight md:text-5xl">
              Explore products.
            </h1>

            <p className="mt-4 leading-7 text-black/50">
              Discover products and meals from businesses
              connected to the T-Ride delivery network.
            </p>

          </div>

          {/* SEARCH + FILTERS */}
          <div className="mt-8 rounded-[28px] bg-white p-4 shadow-sm ring-1 ring-black/5">

            <div className="grid gap-3 lg:grid-cols-[1fr_240px_auto]">

              <div className="relative">

                <Search className="absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-black/30" />

                <input
                  value={query}
                  onChange={(e) =>
                    setQuery(e.target.value)
                  }
                  onKeyDown={(e) => {
                    if (e.key === "Enter") {
                      applyFilters()
                    }
                  }}
                  placeholder="Search products..."
                  className="w-full rounded-2xl border border-black/10 bg-[#fafaf8] py-3 pl-12 pr-4 outline-none focus:border-[#ffb800]"
                />

              </div>

              <select
                value={vendor}
                onChange={(e) => {
                  const value = e.target.value

                  setVendor(value)

                  applyFilters(
                    filter,
                    value,
                  )
                }}
                className="rounded-2xl border border-black/10 bg-[#fafaf8] px-4 py-3 font-semibold outline-none focus:border-[#ffb800]"
              >
                <option value="">
                  All vendors
                </option>

                {vendors.map((item) => (
                  <option
                    key={item.id}
                    value={String(item.id)}
                  >
                    {item.name}
                  </option>
                ))}

              </select>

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
                ["featured", "Featured"],
                ["stock", "In stock"],
              ].map(([value, label]) => (

                <button
                  key={value}
                  type="button"
                  onClick={() => {
                    setFilter(value)
                    applyFilters(value)
                  }}
                  className={`rounded-full px-4 py-2 text-sm font-bold ${
                    filter === value
                      ? "bg-[#ffb800] text-black"
                      : "bg-black/5 text-black/55"
                  }`}
                >
                  {label}
                </button>

              ))}

            </div>

          </div>

          {/* RESULTS */}
          <div className="mt-8 flex items-center justify-between">

            <div className="text-sm font-bold text-black/45">
              {products.length} product
              {products.length === 1 ? "" : "s"}
            </div>

          </div>

          {products.length > 0 ? (

            <div className="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">

              {products.map((product) => (
                <ProductCard
                  key={product.id}
                  product={product}
                  onAdd={() =>
                    addProductToCart(product)
                  }
                />
              ))}

            </div>

          ) : (

            <div className="mt-8 rounded-[30px] border border-dashed border-black/10 bg-white p-12 text-center">

              <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-[#ffb800]/15">
                <ShoppingBag className="h-7 w-7 text-[#a97800]" />
              </div>

              <h2 className="mt-5 text-xl font-black">
                Products coming soon
              </h2>

              <p className="mx-auto mt-2 max-w-md text-sm leading-6 text-black/45">
                Vendor products will appear here automatically
                as they are published to the T-Ride marketplace.
              </p>

              <Link
                href="/vendors"
                className="mt-6 inline-flex items-center gap-2 rounded-2xl bg-[#ffb800] px-5 py-3 font-black"
              >
                Browse vendors
                <ChevronRight className="h-4 w-4" />
              </Link>

            </div>

          )}

        </main>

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

  const outOfStock =
    product.stock !== null &&
    product.stock !== undefined &&
    product.stock <= 0

  return (
    <div className="group overflow-hidden rounded-[28px] border border-black/5 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl">

      <div className="relative flex aspect-[4/3] items-center justify-center bg-[#ffb800]/12">

        <ShoppingBag className="h-12 w-12 text-[#a97800]" />

        {product.is_featured && (

          <div className="absolute left-4 top-4 flex items-center gap-1 rounded-full bg-[#ffb800] px-3 py-1 text-[11px] font-black">
            <Sparkles className="h-3 w-3" />
            FEATURED
          </div>

        )}

        {outOfStock && (

          <div className="absolute right-4 top-4 rounded-full bg-black px-3 py-1 text-[11px] font-black text-white">
            SOLD OUT
          </div>

        )}

      </div>

      <div className="p-5">

        <h2 className="text-lg font-black">
          {product.name}
        </h2>

        {product.vendor_name && (

          <Link
            href={`/vendors/${product.vendor_id}`}
            className="mt-2 inline-flex items-center gap-1.5 text-sm font-bold text-[#9a6e00]"
          >
            <Store className="h-4 w-4" />
            {product.vendor_name}
          </Link>

        )}

        {product.description && (

          <p className="mt-3 line-clamp-2 text-sm leading-6 text-black/45">
            {product.description}
          </p>

        )}

        {(product.city ||
          product.country) && (

          <div className="mt-3 flex items-center gap-1.5 text-xs font-semibold text-black/35">

            <MapPin className="h-3.5 w-3.5" />

            {[product.city, product.country]
              .filter(Boolean)
              .join(", ")}

          </div>

        )}

        <div className="mt-5 flex items-end justify-between border-t border-black/5 pt-4">

          <div>

            <div className="text-xl font-black text-[#a97800]">
              ${displayedPrice.toFixed(2)}
            </div>

            {hasSale && (

              <div className="text-sm font-semibold text-black/30 line-through">
                ${product.price.toFixed(2)}
              </div>

            )}

          </div>

          <div className="text-right text-xs font-bold text-black/35">

            {product.stock === null ||
            product.stock === undefined
              ? "Available"
              : outOfStock
                ? "Out of stock"
                : `${product.stock} left`}

          </div>

        </div>

        <button
          type="button"
          disabled={outOfStock}
          onClick={onAdd}
          className="mt-4 w-full rounded-2xl bg-[#ffb800] px-4 py-3 font-black text-black transition hover:brightness-95 disabled:cursor-not-allowed disabled:bg-black/10 disabled:text-black/30"
        >
          {outOfStock
            ? "Out of stock"
            : "Add to cart"}
        </button>

      </div>

    </div>
  )
}
