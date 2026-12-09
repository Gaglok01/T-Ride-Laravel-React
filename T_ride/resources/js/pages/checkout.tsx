import {
  Head,
  Link,
  router,
} from "@inertiajs/react"

import {
  ArrowLeft,
  Car,
  CheckCircle2,
  LocateFixed,
  Loader2,
  LogOut,
  MapPin,
  Phone,
  ShoppingBag,
} from "lucide-react"

import {
  useEffect,
  useMemo,
  useState,
} from "react"

import {
  clearCart,
  PublicCart,
  readCart,
} from "@/lib/public-cart"

type Customer = {
  id: number
  name: string
  email?: string | null
  phone_number?: string | null
  address?: string | null
  city?: string | null
  lat?: number | null
  lng?: number | null
}

type Props = {
  customer: Customer
}

export default function Checkout({
  customer,
}: Props) {
  const [cart, setCart] =
    useState<PublicCart | null>(null)

  const [address, setAddress] =
    useState(customer.address ?? "")

  const [phone, setPhone] =
    useState(customer.phone_number ?? "")

  const [instructions, setInstructions] =
    useState("")

  const [paymentMethod, setPaymentMethod] =
    useState("Cash")

  const [deliveryLat, setDeliveryLat] =
    useState<number | null>(
      customer.lat ?? null,
    )

  const [deliveryLng, setDeliveryLng] =
    useState<number | null>(
      customer.lng ?? null,
    )

  const [locating, setLocating] =
    useState(false)

  const [locationMessage, setLocationMessage] =
    useState("")

  const [placingOrder, setPlacingOrder] =
    useState(false)

  const [submitError, setSubmitError] =
    useState("")

  useEffect(() => {
    setCart(readCart())
  }, [])

  const subtotal = useMemo(
    () =>
      cart?.items.reduce(
        (sum, item) =>
          sum +
          item.unitPrice *
            item.quantity,
        0,
      ) ?? 0,
    [cart],
  )

  const deliveryFee =
    cart?.deliveryFee ?? 0

  const total =
    subtotal + deliveryFee

  const logout = () => {
    router.post("/customer/logout")
  }

  const useCurrentLocation = () => {
    setLocationMessage("")

    if (!navigator.geolocation) {
      setLocationMessage(
        "Location is not supported by this browser.",
      )
      return
    }

    setLocating(true)

    navigator.geolocation.getCurrentPosition(
      (position) => {
        setDeliveryLat(
          position.coords.latitude,
        )

        setDeliveryLng(
          position.coords.longitude,
        )

        setLocationMessage(
          "Delivery location confirmed.",
        )

        setLocating(false)
      },

      () => {
        setLocationMessage(
          "Unable to get your location. Please allow location access and try again.",
        )

        setLocating(false)
      },

      {
        enableHighAccuracy: true,
        timeout: 12000,
        maximumAge: 30000,
      },
    )
  }

  const placeOrder = () => {
    if (!cart || placingOrder) return

    setSubmitError("")

    if (!address.trim()) {
      setSubmitError(
        "Delivery address is required.",
      )
      return
    }

    if (!phone.trim()) {
      setSubmitError(
        "Contact phone is required.",
      )
      return
    }

    if (
      deliveryLat === null ||
      deliveryLng === null
    ) {
      setSubmitError(
        "Please confirm your delivery location.",
      )
      return
    }

    setPlacingOrder(true)

    router.post(
      "/checkout/place-order",
      {
        vendor_id:
          cart.vendorId,

        delivery_address:
          address.trim(),

        delivery_lat:
          deliveryLat,

        delivery_lng:
          deliveryLng,

        contact_phone:
          phone.trim(),

        delivery_instructions:
          instructions.trim() || null,

        payment_method:
          paymentMethod,

        items:
          cart.items.map(
            (item) => ({
              product_id:
                item.productId,

              quantity:
                item.quantity,

              special_instructions:
                item.specialInstructions
                  ?.trim() || null,
            }),
          ),
      },

      {
        preserveScroll: true,

        onSuccess: () => {
          /*
           * Only clear after Laravel confirms
           * successful order creation.
           */
          clearCart()
          setCart(null)
        },

        onError: (errors) => {
          const message =
            Object.values(errors)[0]

          setSubmitError(
            typeof message === "string"
              ? message
              : "Unable to place the order.",
          )

          setPlacingOrder(false)
        },

        onFinish: () => {
          setPlacingOrder(false)
        },
      },
    )
  }

  return (
    <>
      <Head title="Checkout | T-Ride" />

      <div className="min-h-screen bg-[#f7f7f5] text-black">

        <header className="border-b border-black/5 bg-white">

          <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-4 lg:px-8">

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
                  Secure Checkout
                </div>
              </div>
            </Link>

            <button
              type="button"
              onClick={logout}
              className="inline-flex items-center gap-2 rounded-xl bg-[#f7f7f5] px-4 py-2.5 text-sm font-bold"
            >
              <LogOut className="h-4 w-4" />
              Sign out
            </button>

          </div>

        </header>

        <main className="mx-auto max-w-6xl px-5 py-10 lg:px-8">

          <Link
            href="/cart"
            className="inline-flex items-center gap-2 text-sm font-bold text-black/45"
          >
            <ArrowLeft className="h-4 w-4" />
            Back to cart
          </Link>

          <div className="mt-5">

            <div className="text-xs font-black tracking-[0.2em] text-[#b27f00]">
              T-RIDE CHECKOUT
            </div>

            <h1 className="mt-2 text-4xl font-black">
              Delivery details
            </h1>

            <p className="mt-2 text-black/45">
              Signed in as {customer.name}
            </p>

          </div>

          {!cart ? (

            <div className="mt-8 rounded-[30px] bg-white p-10 text-center ring-1 ring-black/5">

              <ShoppingBag className="mx-auto h-8 w-8 text-[#a97800]" />

              <h2 className="mt-4 text-xl font-black">
                Your cart is empty
              </h2>

              <Link
                href="/products"
                className="mt-5 inline-flex rounded-2xl bg-[#ffb800] px-5 py-3 font-black"
              >
                Browse products
              </Link>

            </div>

          ) : (

            <div className="mt-8 grid gap-6 lg:grid-cols-[1fr_360px]">

              <div className="space-y-5">

                <div className="rounded-[28px] bg-white p-6 shadow-sm ring-1 ring-black/5">

                  <h2 className="text-xl font-black">
                    Delivery address
                  </h2>

                  <div className="mt-5">

                    <label className="mb-2 block text-sm font-bold">
                      Address
                    </label>

                    <div className="relative">

                      <MapPin className="absolute left-4 top-4 h-5 w-5 text-black/30" />

                      <textarea
                        rows={3}
                        value={address}
                        onChange={(e) => {
                          setAddress(
                            e.target.value,
                          )

                          /*
                           * If customer changes the
                           * stored address, force a fresh
                           * location confirmation.
                           */
                          if (
                            e.target.value !==
                            (customer.address ?? "")
                          ) {
                            setDeliveryLat(null)
                            setDeliveryLng(null)
                            setLocationMessage("")
                          }
                        }}
                        placeholder="Delivery address"
                        className="w-full resize-none rounded-2xl border border-black/10 bg-[#fafaf8] py-3.5 pl-12 pr-4 outline-none focus:border-[#ffb800]"
                      />

                    </div>

                  </div>

                  <div className="mt-4">

                    <button
                      type="button"
                      disabled={locating}
                      onClick={useCurrentLocation}
                      className="inline-flex items-center gap-2 rounded-2xl bg-black px-4 py-3 text-sm font-black text-white disabled:opacity-50"
                    >
                      {locating ? (
                        <Loader2 className="h-4 w-4 animate-spin" />
                      ) : (
                        <LocateFixed className="h-4 w-4" />
                      )}

                      {locating
                        ? "Locating..."
                        : deliveryLat !== null &&
                            deliveryLng !== null
                          ? "Update my location"
                          : "Use my current location"}
                    </button>

                    {deliveryLat !== null &&
                      deliveryLng !== null && (

                        <div className="mt-2 text-xs font-semibold text-green-700">
                          Location ready:{" "}
                          {deliveryLat.toFixed(5)},{" "}
                          {deliveryLng.toFixed(5)}
                        </div>

                      )}

                    {locationMessage && (
                      <div className="mt-2 text-xs font-semibold text-black/50">
                        {locationMessage}
                      </div>
                    )}

                  </div>

                  <div className="mt-5">

                    <label className="mb-2 block text-sm font-bold">
                      Contact phone
                    </label>

                    <div className="relative">

                      <Phone className="absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-black/30" />

                      <input
                        value={phone}
                        onChange={(e) =>
                          setPhone(
                            e.target.value,
                          )
                        }
                        className="w-full rounded-2xl border border-black/10 bg-[#fafaf8] py-3.5 pl-12 pr-4 outline-none focus:border-[#ffb800]"
                        placeholder="Phone number"
                      />

                    </div>

                  </div>

                  <div className="mt-5">

                    <label className="mb-2 block text-sm font-bold">
                      Delivery instructions
                    </label>

                    <textarea
                      rows={3}
                      value={instructions}
                      onChange={(e) =>
                        setInstructions(
                          e.target.value,
                        )
                      }
                      placeholder="Gate code, apartment, drop-off instructions..."
                      className="w-full resize-none rounded-2xl border border-black/10 bg-[#fafaf8] px-4 py-3.5 outline-none focus:border-[#ffb800]"
                    />

                  </div>

                </div>

                <div className="rounded-[28px] bg-white p-6 shadow-sm ring-1 ring-black/5">

                  <h2 className="text-xl font-black">
                    Payment method
                  </h2>

                  <div className="mt-5 grid gap-3 sm:grid-cols-3">

                    {[
                      "Cash",
                      "Wallet",
                      "Card",
                    ].map((method) => (

                      <button
                        key={method}
                        type="button"
                        onClick={() =>
                          setPaymentMethod(
                            method,
                          )
                        }
                        className={`rounded-2xl border px-4 py-4 font-black ${
                          paymentMethod === method
                            ? "border-[#ffb800] bg-[#ffb800]/15"
                            : "border-black/10 bg-[#fafaf8]"
                        }`}
                      >
                        {method}
                      </button>

                    ))}

                  </div>

                </div>

              </div>

              <aside className="h-fit rounded-[28px] bg-white p-6 shadow-sm ring-1 ring-black/5 lg:sticky lg:top-6">

                <div className="flex items-center gap-3">

                  <CheckCircle2 className="h-6 w-6 text-[#b27f00]" />

                  <div>

                    <div className="font-black">
                      {cart.vendorName}
                    </div>

                    <div className="text-xs text-black/40">
                      {cart.items.reduce(
                        (sum, item) =>
                          sum + item.quantity,
                        0,
                      )}{" "}
                      item(s)
                    </div>

                  </div>

                </div>

                <div className="mt-5 space-y-2 border-b border-black/5 pb-5">

                  {cart.items.map((item) => (

                    <div
                      key={item.productId}
                      className="flex justify-between gap-4 text-sm"
                    >

                      <span className="text-black/55">
                        {item.quantity}×{" "}
                        {item.productName}
                      </span>

                      <span className="font-bold">
                        $
                        {(
                          item.quantity *
                          item.unitPrice
                        ).toFixed(2)}
                      </span>

                    </div>

                  ))}

                </div>

                <div className="mt-5 space-y-3 text-sm">

                  <SummaryRow
                    label="Subtotal"
                    value={`$${subtotal.toFixed(2)}`}
                  />

                  <SummaryRow
                    label="Delivery fee"
                    value={
                      deliveryFee > 0
                        ? `$${deliveryFee.toFixed(2)}`
                        : "Free"
                    }
                  />

                  <div className="border-t border-black/10 pt-3">

                    <SummaryRow
                      label="Total"
                      value={`$${total.toFixed(2)}`}
                      strong
                    />

                  </div>

                </div>

                {submitError && (

                  <div className="mt-5 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700">
                    {submitError}
                  </div>

                )}

                <button
                  type="button"
                  onClick={placeOrder}
                  disabled={
                    placingOrder ||
                    !address.trim() ||
                    !phone.trim() ||
                    deliveryLat === null ||
                    deliveryLng === null
                  }
                  className="mt-6 flex w-full items-center justify-center gap-2 rounded-2xl bg-[#ffb800] px-5 py-4 font-black disabled:cursor-not-allowed disabled:bg-black/10 disabled:text-black/30"
                >

                  {placingOrder && (
                    <Loader2 className="h-5 w-5 animate-spin" />
                  )}

                  {placingOrder
                    ? "Placing order..."
                    : "Place order"}

                </button>

                <p className="mt-3 text-center text-xs leading-5 text-black/35">
                  Selected payment:{" "}
                  {paymentMethod}
                </p>

              </aside>

            </div>

          )}

        </main>

      </div>
    </>
  )
}

function SummaryRow({
  label,
  value,
  strong = false,
}: {
  label: string
  value: string
  strong?: boolean
}) {
  return (
    <div className="flex items-center justify-between">

      <span
        className={
          strong
            ? "font-black"
            : "text-black/50"
        }
      >
        {label}
      </span>

      <span
        className={
          strong
            ? "text-xl font-black"
            : "font-bold"
        }
      >
        {value}
      </span>

    </div>
  )
}
