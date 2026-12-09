import { Head, Link } from "@inertiajs/react"

import {
  Car,
  CheckCircle2,
  MapPin,
  ShoppingBag,
  Store,
} from "lucide-react"

type OrderItem = {
  id: number
  product_name: string
  quantity: number
  unit_price: number
  total: number
}

type Order = {
  id: number
  order_code: string
  status: string
  vendor_name?: string | null
  total_items: number
  total_amount: number
  delivery_fee: number
  delivery_address: string
  payment_method?: string | null
  created_at?: string | null
  items: OrderItem[]
}

export default function OrderConfirmation({
  order,
}: {
  order: Order
}) {
  return (
    <>
      <Head
        title={`${order.order_code} | T-Ride`}
      />

      <div className="min-h-screen bg-[#f7f7f5] text-black">

        <header className="border-b border-black/5 bg-white">

          <div className="mx-auto flex max-w-5xl items-center justify-between px-5 py-4 lg:px-8">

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
                  Order confirmed
                </div>
              </div>
            </Link>

          </div>

        </header>

        <main className="mx-auto max-w-3xl px-5 py-12 lg:px-8">

          <div className="rounded-[34px] bg-white p-7 shadow-xl ring-1 ring-black/5 md:p-10">

            <div className="flex h-16 w-16 items-center justify-center rounded-full bg-green-100">

              <CheckCircle2 className="h-8 w-8 text-green-700" />

            </div>

            <div className="mt-6 text-sm font-black tracking-[0.18em] text-[#b27f00]">
              ORDER CONFIRMED
            </div>

            <h1 className="mt-2 text-4xl font-black">
              {order.order_code}
            </h1>

            <p className="mt-3 leading-7 text-black/50">
              Your order has been sent to{" "}
              <strong className="text-black">
                {order.vendor_name ??
                  "the vendor"}
              </strong>
              .
            </p>

            <div className="mt-7 rounded-2xl bg-[#ffb800]/12 p-4">

              <div className="text-sm font-black">
                Current status
              </div>

              <div className="mt-1 text-xl font-black capitalize">
                {order.status}
              </div>

              <p className="mt-2 text-sm leading-6 text-black/50">
                The vendor must accept and prepare
                your order before a T-Ride delivery
                driver is dispatched.
              </p>

            </div>

            <div className="mt-7">

              <div className="flex items-center gap-2 font-black">

                <Store className="h-5 w-5 text-[#b27f00]" />

                {order.vendor_name}

              </div>

              <div className="mt-4 space-y-3">

                {order.items.map((item) => (

                  <div
                    key={item.id}
                    className="flex items-center justify-between border-b border-black/5 pb-3"
                  >

                    <div>

                      <div className="font-bold">
                        {item.product_name}
                      </div>

                      <div className="text-sm text-black/40">
                        {item.quantity} × $
                        {item.unit_price.toFixed(2)}
                      </div>

                    </div>

                    <div className="font-black">
                      ${item.total.toFixed(2)}
                    </div>

                  </div>

                ))}

              </div>

            </div>

            <div className="mt-7 rounded-2xl bg-[#f7f7f5] p-5">

              <div className="flex gap-3">

                <MapPin className="mt-0.5 h-5 w-5 shrink-0 text-[#b27f00]" />

                <div>

                  <div className="text-sm font-black">
                    Delivery to
                  </div>

                  <div className="mt-1 text-sm leading-6 text-black/50">
                    {order.delivery_address}
                  </div>

                </div>

              </div>

            </div>

            <div className="mt-7 flex items-center justify-between border-t border-black/10 pt-5">

              <div>

                <div className="text-sm text-black/40">
                  Order total
                </div>

                <div className="text-3xl font-black">
                  ${order.total_amount.toFixed(2)}
                </div>

              </div>

              <div className="text-right">

                <div className="text-sm text-black/40">
                  Payment
                </div>

                <div className="font-black">
                  {order.payment_method ??
                    "Not specified"}
                </div>

              </div>

            </div>

            <div className="mt-8 grid gap-3 sm:grid-cols-2">

              <Link
                href="/products"
                className="rounded-2xl bg-[#ffb800] px-5 py-4 text-center font-black"
              >
                Continue shopping
              </Link>

              <Link
                href="/"
                className="rounded-2xl bg-black px-5 py-4 text-center font-black text-white"
              >
                T-Ride Home
              </Link>

            </div>

          </div>

        </main>

      </div>
    </>
  )
}
