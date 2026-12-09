import { Head, Link } from "@inertiajs/react"
import {
  ArrowLeft,
  Car,
  Minus,
  Plus,
  ShoppingBag,
  Trash2,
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
  removeCartItem,
  updateCartInstructions,
  updateCartQuantity,
} from "@/lib/public-cart"

export default function CartPage() {
  const [cart, setCart] =
    useState<PublicCart | null>(null)

  useEffect(() => {
    setCart(readCart())
  }, [])

  const subtotal = useMemo(
    () =>
      cart?.items.reduce(
        (sum, item) =>
          sum +
          item.unitPrice * item.quantity,
        0,
      ) ?? 0,
    [cart],
  )

  const deliveryFee =
    cart?.deliveryFee ?? 0

  const total =
    subtotal + deliveryFee

  // Mirrors the current Laravel placeOrder()
  // rule: delivery fee is added before minimum
  // order validation.
  const minimumOrder =
    cart?.minimumOrder ?? 0

  const meetsMinimum =
    total >= minimumOrder

  const updateQuantity = (
    productId: number,
    quantity: number,
  ) => {
    setCart(
      updateCartQuantity(
        productId,
        quantity,
      ),
    )
  }

  const removeItem = (
    productId: number,
  ) => {
    setCart(removeCartItem(productId))
  }

  const updateInstructions = (
    productId: number,
    value: string,
  ) => {
    setCart(
      updateCartInstructions(
        productId,
        value,
      ),
    )
  }

  const emptyCart = () => {
    if (
      !window.confirm(
        "Clear your T-Ride cart?",
      )
    ) {
      return
    }

    clearCart()
    setCart(null)
  }

  return (
    <>
      <Head title="Cart | T-Ride" />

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
                  Ride. Deliver. Move.
                </div>
              </div>
            </Link>

            <Link
              href="/products"
              className="inline-flex items-center gap-2 rounded-xl bg-[#f7f7f5] px-4 py-2.5 text-sm font-bold"
            >
              <ArrowLeft className="h-4 w-4" />
              Products
            </Link>

          </div>
        </header>

        <main className="mx-auto max-w-6xl px-5 py-10 lg:px-8">

          <div className="mb-8">

            <div className="text-xs font-black tracking-[0.2em] text-[#b27f00]">
              T-RIDE MARKETPLACE
            </div>

            <h1 className="mt-2 text-4xl font-black">
              Your cart
            </h1>

          </div>

          {!cart || cart.items.length === 0 ? (

            <div className="rounded-[30px] border border-dashed border-black/10 bg-white p-12 text-center">

              <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-[#ffb800]/15">
                <ShoppingBag className="h-7 w-7 text-[#a97800]" />
              </div>

              <h2 className="mt-5 text-xl font-black">
                Your cart is empty
              </h2>

              <p className="mt-2 text-sm text-black/45">
                Add a product from a T-Ride vendor.
              </p>

              <Link
                href="/products"
                className="mt-6 inline-flex rounded-2xl bg-[#ffb800] px-6 py-3 font-black"
              >
                Explore products
              </Link>

            </div>

          ) : (

            <div className="grid gap-6 lg:grid-cols-[1fr_360px]">

              <div>

                <div className="mb-4 flex items-center justify-between">

                  <Link
                    href={`/vendors/${cart.vendorId}`}
                    className="text-lg font-black"
                  >
                    {cart.vendorName}
                  </Link>

                  <button
                    type="button"
                    onClick={emptyCart}
                    className="text-sm font-bold text-red-600"
                  >
                    Clear cart
                  </button>

                </div>

                <div className="space-y-4">

                  {cart.items.map((item) => (

                    <div
                      key={item.productId}
                      className="rounded-[26px] bg-white p-5 shadow-sm ring-1 ring-black/5"
                    >

                      <div className="flex gap-4">

                        <div className="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-[#ffb800]/15">
                          <ShoppingBag className="h-6 w-6 text-[#a97800]" />
                        </div>

                        <div className="min-w-0 flex-1">

                          <div className="flex items-start justify-between gap-4">

                            <div>

                              <h2 className="font-black">
                                {item.productName}
                              </h2>

                              <div className="mt-1 font-black text-[#a97800]">
                                ${item.unitPrice.toFixed(2)}
                              </div>

                            </div>

                            <button
                              type="button"
                              onClick={() =>
                                removeItem(
                                  item.productId,
                                )
                              }
                              className="rounded-xl bg-red-50 p-2 text-red-600"
                            >
                              <Trash2 className="h-4 w-4" />
                            </button>

                          </div>

                          <div className="mt-4 flex items-center justify-between gap-4">

                            <div className="inline-flex items-center rounded-xl bg-[#f7f7f5]">

                              <button
                                type="button"
                                onClick={() =>
                                  updateQuantity(
                                    item.productId,
                                    item.quantity - 1,
                                  )
                                }
                                className="p-2.5"
                              >
                                <Minus className="h-4 w-4" />
                              </button>

                              <span className="min-w-8 text-center font-black">
                                {item.quantity}
                              </span>

                              <button
                                type="button"
                                onClick={() =>
                                  updateQuantity(
                                    item.productId,
                                    item.quantity + 1,
                                  )
                                }
                                className="p-2.5"
                              >
                                <Plus className="h-4 w-4" />
                              </button>

                            </div>

                            <div className="text-lg font-black">
                              $
                              {(
                                item.unitPrice *
                                item.quantity
                              ).toFixed(2)}
                            </div>

                          </div>

                          <textarea
                            value={
                              item.specialInstructions
                            }
                            onChange={(e) =>
                              updateInstructions(
                                item.productId,
                                e.target.value,
                              )
                            }
                            placeholder="Special instructions..."
                            rows={2}
                            className="mt-4 w-full resize-none rounded-xl border border-black/10 bg-[#fafaf8] px-3 py-2 text-sm outline-none focus:border-[#ffb800]"
                          />

                        </div>

                      </div>

                    </div>

                  ))}

                </div>

              </div>

              <aside className="h-fit rounded-[28px] bg-white p-6 shadow-sm ring-1 ring-black/5 lg:sticky lg:top-6">

                <h2 className="text-xl font-black">
                  Order summary
                </h2>

                <div className="mt-6 space-y-3 text-sm">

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

                {minimumOrder > 0 &&
                  !meetsMinimum && (

                    <div className="mt-5 rounded-xl bg-amber-50 p-3 text-sm font-semibold text-amber-800">

                      Minimum order is $
                      {minimumOrder.toFixed(2)}.

                      Add $
                      {(
                        minimumOrder - total
                      ).toFixed(2)}{" "}
                      more.

                    </div>

                  )}

                <Link
                  href="/checkout"
                  className={`mt-6 block w-full rounded-2xl px-5 py-4 text-center font-black ${
                    meetsMinimum
                      ? "bg-[#ffb800] text-black"
                      : "pointer-events-none bg-black/10 text-black/30"
                  }`}
                >
                  Proceed to Checkout
                </Link>

                <p className="mt-3 text-center text-xs leading-5 text-black/35">
                  Customer authentication will be
                  required before the order is placed.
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
    <div className="flex items-center justify-between gap-4">

      <span
        className={
          strong
            ? "text-base font-black"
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
