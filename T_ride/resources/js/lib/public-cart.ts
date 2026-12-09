export type PublicCartItem = {
  productId: number
  productName: string
  unitPrice: number
  quantity: number
  stock?: number | null
  specialInstructions: string
}

export type PublicCart = {
  vendorId: number
  vendorName: string
  deliveryFee: number
  minimumOrder: number
  items: PublicCartItem[]
}

const CART_KEY = "tride_public_cart_rc1"

function notifyCartChanged() {
  if (typeof window !== "undefined") {
    window.dispatchEvent(
      new Event("tride-cart-updated"),
    )
  }
}

export function readCart(): PublicCart | null {
  if (typeof window === "undefined") {
    return null
  }

  try {
    const raw = window.localStorage.getItem(CART_KEY)

    if (!raw) return null

    const parsed = JSON.parse(raw) as PublicCart

    if (
      !parsed ||
      !parsed.vendorId ||
      !Array.isArray(parsed.items)
    ) {
      return null
    }

    return parsed
  } catch {
    return null
  }
}

export function writeCart(
  cart: PublicCart | null,
) {
  if (typeof window === "undefined") return

  if (!cart || cart.items.length === 0) {
    window.localStorage.removeItem(CART_KEY)
  } else {
    window.localStorage.setItem(
      CART_KEY,
      JSON.stringify(cart),
    )
  }

  notifyCartChanged()
}

export function cartQuantity(
  cart = readCart(),
) {
  return (
    cart?.items.reduce(
      (sum, item) => sum + item.quantity,
      0,
    ) ?? 0
  )
}

type AddCartInput = {
  vendorId: number
  vendorName: string
  deliveryFee: number
  minimumOrder: number
  productId: number
  productName: string
  unitPrice: number
  stock?: number | null
}

export function addCartItem(
  input: AddCartInput,
  replaceVendor = false,
): {
  cart: PublicCart
  vendorConflict: boolean
} {
  const existing = readCart()

  if (
    existing &&
    existing.vendorId !== input.vendorId &&
    !replaceVendor
  ) {
    return {
      cart: existing,
      vendorConflict: true,
    }
  }

  let cart: PublicCart =
    !existing ||
    existing.vendorId !== input.vendorId
      ? {
          vendorId: input.vendorId,
          vendorName: input.vendorName,
          deliveryFee: input.deliveryFee,
          minimumOrder: input.minimumOrder,
          items: [],
        }
      : {
          ...existing,
          deliveryFee: input.deliveryFee,
          minimumOrder: input.minimumOrder,
          items: [...existing.items],
        }

  const index = cart.items.findIndex(
    (item) =>
      item.productId === input.productId,
  )

  if (index >= 0) {
    const current = cart.items[index]

    const maxQuantity =
      input.stock !== null &&
      input.stock !== undefined
        ? input.stock
        : Number.MAX_SAFE_INTEGER

    cart.items[index] = {
      ...current,
      quantity: Math.min(
        current.quantity + 1,
        maxQuantity,
      ),
    }
  } else {
    cart.items.push({
      productId: input.productId,
      productName: input.productName,
      unitPrice: input.unitPrice,
      quantity: 1,
      stock: input.stock,
      specialInstructions: "",
    })
  }

  writeCart(cart)

  return {
    cart,
    vendorConflict: false,
  }
}

export function updateCartQuantity(
  productId: number,
  quantity: number,
) {
  const cart = readCart()
  if (!cart) return null

  const item = cart.items.find(
    (entry) => entry.productId === productId,
  )

  if (!item) return cart

  const max =
    item.stock !== null &&
    item.stock !== undefined
      ? item.stock
      : Number.MAX_SAFE_INTEGER

  item.quantity = Math.max(
    1,
    Math.min(quantity, max),
  )

  writeCart(cart)
  return cart
}

export function updateCartInstructions(
  productId: number,
  instructions: string,
) {
  const cart = readCart()
  if (!cart) return null

  const item = cart.items.find(
    (entry) => entry.productId === productId,
  )

  if (!item) return cart

  item.specialInstructions = instructions

  writeCart(cart)
  return cart
}

export function removeCartItem(
  productId: number,
) {
  const cart = readCart()
  if (!cart) return null

  cart.items = cart.items.filter(
    (item) => item.productId !== productId,
  )

  if (cart.items.length === 0) {
    writeCart(null)
    return null
  }

  writeCart(cart)
  return cart
}

export function clearCart() {
  writeCart(null)
}
