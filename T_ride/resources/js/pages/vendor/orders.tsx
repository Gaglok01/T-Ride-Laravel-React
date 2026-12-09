import { useCallback, useEffect, useState } from "react"
import { VendorLayout } from "@/layouts/vendor-layout"
import axios from "@/lib/axios"
import {
    CheckCircle2,
    Clock3,
    Loader2,
    MapPin,
    Package,
    RefreshCw,
    ShoppingBag,
    Truck,
    User,
} from "lucide-react"

interface OrderItem {
    id?: number
    product_name?: string
    quantity?: number
    unit_price?: number | string
    total?: number | string
    special_instructions?: string | null
}

interface Customer {
    name?: string
    phone_number?: string
}

interface DeliveryOrder {
    id: number
    order_code: string
    status: string
    total_items: number
    total_amount: number | string
    delivery_fee?: number | string
    payment_method?: string
    delivery_address?: string
    contact_phone?: string
    delivery_instructions?: string | null
    driver_id?: number | null
    created_at: string
    customer?: Customer | null
    items?: OrderItem[]
}

type Tab = "pending" | "ongoing" | "completed" | "cancelled"

const tabs: { key: Tab; label: string }[] = [
    { key: "pending", label: "New" },
    { key: "ongoing", label: "Active" },
    { key: "completed", label: "Completed" },
    { key: "cancelled", label: "Cancelled" },
]

const money = (value?: number | string) => {
    const n = Number(value ?? 0)
    return Number.isFinite(n) ? `$${n.toFixed(2)}` : "$0.00"
}

const statusLabel = (status: string) => {
    switch (status) {
        case "pending": return "NEW ORDER"
        case "accepted": return "ACCEPTED"
        case "preparing": return "PREPARING"
        case "assigned": return "DRIVER ASSIGNED"
        case "arrived_pickup": return "DRIVER AT PICKUP"
        case "picked_up": return "PICKED UP"
        case "on_the_way": return "ON THE WAY"
        case "delivered": return "DELIVERED"
        case "cancelled": return "CANCELLED"
        default: return status.replaceAll("_", " ").toUpperCase()
    }
}

const statusClass = (status: string) => {
    switch (status) {
        case "pending":
            return "bg-yellow-500/15 text-yellow-400 border-yellow-500/30"
        case "accepted":
            return "bg-blue-500/15 text-blue-400 border-blue-500/30"
        case "preparing":
            return "bg-orange-500/15 text-orange-400 border-orange-500/30"
        case "assigned":
        case "arrived_pickup":
        case "picked_up":
        case "on_the_way":
            return "bg-cyan-500/15 text-cyan-400 border-cyan-500/30"
        case "delivered":
            return "bg-green-500/15 text-green-400 border-green-500/30"
        case "cancelled":
            return "bg-red-500/15 text-red-400 border-red-500/30"
        default:
            return "bg-tride-hover text-tride-text-muted border-tride-border"
    }
}

export default function VendorOrders() {
    const [tab, setTab] = useState<Tab>("pending")
    const [orders, setOrders] = useState<DeliveryOrder[]>([])
    const [loading, setLoading] = useState(true)
    const [refreshing, setRefreshing] = useState(false)
    const [busy, setBusy] = useState<number | null>(null)
    const [error, setError] = useState<string | null>(null)
    const [selected, setSelected] = useState<DeliveryOrder | null>(null)

    const fetchOrders = useCallback(async (silent = false) => {
        try {
            silent ? setRefreshing(true) : setLoading(true)

            const response = await axios.get(
                "/app/vendor/food/orders",
                { params: { status: tab } }
            )

            if (!response.data?.status) {
                throw new Error(
                    response.data?.message || "Unable to load orders"
                )
            }

            setOrders(
                Array.isArray(response.data.data)
                    ? response.data.data
                    : []
            )

            setError(null)
        } catch (e: any) {
            setError(
                e?.response?.data?.message ||
                e?.message ||
                "Unable to load orders"
            )
        } finally {
            setLoading(false)
            setRefreshing(false)
        }
    }, [tab])

    useEffect(() => {
        fetchOrders()
    }, [fetchOrders])

    // Keep Vendor portal synchronized with Driver/Customer apps.
    useEffect(() => {
        const timer = window.setInterval(() => {
            fetchOrders(true)
        }, 5000)

        return () => window.clearInterval(timer)
    }, [fetchOrders])

    const updateStatus = async (
        order: DeliveryOrder,
        status: "accepted" | "preparing" | "cancelled"
    ) => {
        if (
            status === "cancelled" &&
            !window.confirm(
                `Cancel order ${order.order_code || `#${order.id}`}? This action cannot be undone.`
            )
        ) {
            return
        }

        try {
            setBusy(order.id)

            const response = await axios.post(
                `/app/vendor/food/order/${order.id}/status`,
                { status }
            )

            if (!response.data?.status) {
                throw new Error(
                    response.data?.message ||
                    "Unable to update order"
                )
            }

            setSelected(null)
            await fetchOrders(true)
        } catch (e: any) {
            alert(
                e?.response?.data?.message ||
                e?.message ||
                "Unable to update order"
            )
        } finally {
            setBusy(null)
        }
    }

    return (
        <VendorLayout
            title="Orders"
            description="Manage incoming orders and delivery preparation."
            actions={
                <button
                    onClick={() => fetchOrders(true)}
                    disabled={refreshing}
                    className="
                        flex items-center gap-2
                        px-4 py-2 rounded-xl
                        bg-tride-card border border-tride-border
                        text-sm font-bold
                        hover:bg-tride-hover
                        disabled:opacity-50
                    "
                >
                    <RefreshCw
                        size={16}
                        className={refreshing ? "animate-spin" : ""}
                    />
                    Refresh
                </button>
            }
        >
            <div className="space-y-6">

                {/* Tabs */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    {tabs.map((item) => (
                        <button
                            key={item.key}
                            onClick={() => setTab(item.key)}
                            className={`
                                rounded-2xl border p-4 text-left
                                transition-all
                                ${
                                    tab === item.key
                                        ? "bg-tride-yellow text-black border-tride-yellow"
                                        : "bg-tride-card text-tride-text border-tride-border hover:bg-tride-hover"
                                }
                            `}
                        >
                            <div className="text-xs uppercase font-bold tracking-wider opacity-70">
                                {item.label}
                            </div>

                            <div className="text-2xl font-black mt-2">
                                {tab === item.key ? orders.length : "—"}
                            </div>
                        </button>
                    ))}
                </div>

                {error && (
                    <div className="
                        bg-red-500/10
                        border border-red-500/30
                        text-red-400
                        rounded-2xl p-4
                    ">
                        {error}
                    </div>
                )}

                {loading ? (
                    <div className="flex justify-center py-24">
                        <Loader2
                            size={40}
                            className="animate-spin text-tride-yellow"
                        />
                    </div>
                ) : orders.length === 0 ? (
                    <div className="
                        bg-tride-card
                        border border-tride-border
                        rounded-3xl
                        py-20 text-center
                    ">
                        <ShoppingBag
                            size={52}
                            className="mx-auto text-tride-text-muted opacity-40"
                        />

                        <h3 className="text-lg font-bold mt-4">
                            No {tabs.find(x => x.key === tab)?.label.toLowerCase()} orders
                        </h3>

                        <p className="text-sm text-tride-text-muted mt-2">
                            Customer orders will appear here automatically.
                        </p>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 xl:grid-cols-2 gap-5">

                        {orders.map((order) => (
                            <div
                                key={order.id}
                                className="
                                    bg-tride-card
                                    border border-tride-border
                                    rounded-3xl p-5
                                "
                            >
                                {/* Order Header */}
                                <div className="flex justify-between gap-4">

                                    <div>
                                        <div className="
                                            text-xs uppercase
                                            text-tride-text-muted
                                            tracking-wider font-bold
                                        ">
                                            Order
                                        </div>

                                        <div className="
                                            text-xl font-black
                                            text-tride-text mt-1
                                        ">
                                            {order.order_code}
                                        </div>

                                        <div className="
                                            text-xs text-tride-text-muted mt-1
                                        ">
                                            {new Date(order.created_at)
                                                .toLocaleString()}
                                        </div>
                                    </div>

                                    <span className={`
                                        px-3 py-1.5
                                        rounded-full border
                                        text-xs font-black
                                        h-fit
                                        ${statusClass(order.status)}
                                    `}>
                                        {statusLabel(order.status)}
                                    </span>
                                </div>

                                {/* Metrics */}
                                <div className="
                                    grid grid-cols-3 gap-3 my-5
                                ">

                                    <div className="
                                        bg-tride-hover rounded-2xl p-3
                                    ">
                                        <div className="
                                            text-xs text-tride-text-muted
                                        ">
                                            Items
                                        </div>

                                        <div className="
                                            text-lg font-black mt-1
                                        ">
                                            {order.total_items}
                                        </div>
                                    </div>

                                    <div className="
                                        bg-tride-hover rounded-2xl p-3
                                    ">
                                        <div className="
                                            text-xs text-tride-text-muted
                                        ">
                                            Total
                                        </div>

                                        <div className="
                                            text-lg font-black mt-1
                                        ">
                                            {money(order.total_amount)}
                                        </div>
                                    </div>

                                    <div className="
                                        bg-tride-hover rounded-2xl p-3
                                    ">
                                        <div className="
                                            text-xs text-tride-text-muted
                                        ">
                                            Payment
                                        </div>

                                        <div className="
                                            text-sm font-black mt-1
                                        ">
                                            {order.payment_method || "—"}
                                        </div>
                                    </div>
                                </div>

                                {/* Customer */}
                                <div className="space-y-3 text-sm">

                                    <div className="flex gap-3">
                                        <User
                                            size={18}
                                            className="text-tride-yellow"
                                        />

                                        <div>
                                            <div className="
                                                text-tride-text font-bold
                                            ">
                                                {order.customer?.name ||
                                                    "Customer"}
                                            </div>

                                            <div className="
                                                text-tride-text-muted
                                            ">
                                                {order.contact_phone ||
                                                 order.customer?.phone_number ||
                                                 "No phone"}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="flex gap-3">
                                        <MapPin
                                            size={18}
                                            className="text-tride-yellow"
                                        />

                                        <div className="
                                            text-tride-text-muted
                                        ">
                                            {order.delivery_address ||
                                                "No delivery address"}
                                        </div>
                                    </div>
                                </div>

                                {/* Items */}
                                {order.items &&
                                 order.items.length > 0 && (
                                    <div className="
                                        mt-5 pt-4
                                        border-t border-tride-border
                                    ">

                                        <div className="
                                            text-xs uppercase
                                            tracking-wider
                                            text-tride-text-muted
                                            font-bold mb-3
                                        ">
                                            Order items
                                        </div>

                                        <div className="space-y-2">
                                            {order.items.map(
                                                (item, index) => (
                                                    <div
                                                        key={item.id ?? index}
                                                        className="
                                                            flex justify-between
                                                            gap-3 text-sm
                                                        "
                                                    >
                                                        <span>
                                                            {item.quantity ?? 1}
                                                            ×{" "}
                                                            {item.product_name ||
                                                                "Item"}
                                                        </span>

                                                        <span className="
                                                            text-tride-text-muted
                                                        ">
                                                            {money(item.total)}
                                                        </span>
                                                    </div>
                                                )
                                            )}
                                        </div>
                                    </div>
                                )}

                                {/* Driver */}
                                {order.driver_id && (
                                    <div className="
                                        mt-4
                                        bg-green-500/10
                                        border border-green-500/20
                                        rounded-xl
                                        px-4 py-3
                                        flex items-center gap-2
                                        text-green-400
                                        text-sm font-bold
                                    ">
                                        <Truck size={18} />
                                        T-Ride driver assigned
                                    </div>
                                )}

                                {/* Actions */}
                                <div className="
                                    flex flex-wrap gap-2 mt-5
                                ">

                                    <button
                                        onClick={() => setSelected(order)}
                                        className="
                                            px-4 py-2.5
                                            rounded-xl
                                            bg-tride-hover
                                            border border-tride-border
                                            font-bold text-sm
                                        "
                                    >
                                        Details
                                    </button>

                                    {order.status === "pending" && (
                                        <>
                                            <button
                                                disabled={busy === order.id}
                                                onClick={() =>
                                                    updateStatus(
                                                        order,
                                                        "cancelled"
                                                    )
                                                }
                                                className="
                                                    px-4 py-2.5
                                                    rounded-xl
                                                    bg-red-500/10
                                                    border border-red-500/30
                                                    text-red-400
                                                    font-bold text-sm
                                                "
                                            >
                                                Cancel Order
                                            </button>

                                            <button
                                                disabled={busy === order.id}
                                                onClick={() =>
                                                    updateStatus(
                                                        order,
                                                        "accepted"
                                                    )
                                                }
                                                className="
                                                    px-5 py-2.5
                                                    rounded-xl
                                                    bg-tride-yellow
                                                    text-black
                                                    font-black text-sm
                                                "
                                            >
                                                Accept Order
                                            </button>
                                        </>
                                    )}

                                    {order.status === "accepted" && (
                                        <>
                                            <button
                                                disabled={busy === order.id}
                                                onClick={() =>
                                                    updateStatus(
                                                        order,
                                                        "cancelled"
                                                    )
                                                }
                                                className="
                                                    px-4 py-2.5
                                                    rounded-xl
                                                    bg-red-500/10
                                                    border border-red-500/30
                                                    text-red-400
                                                    font-bold text-sm
                                                "
                                            >
                                                Cancel Order
                                            </button>

                                            <button
                                                disabled={busy === order.id}
                                                onClick={() =>
                                                    updateStatus(
                                                        order,
                                                        "preparing"
                                                    )
                                                }
                                                className="
                                                    px-5 py-2.5
                                                    rounded-xl
                                                    bg-tride-yellow
                                                    text-black
                                                    font-black text-sm
                                                "
                                            >
                                                Start Preparing
                                            </button>
                                        </>
                                    )}

                                    {order.status === "preparing" && (
                                        <button
                                            disabled={busy === order.id}
                                            onClick={() =>
                                                updateStatus(
                                                    order,
                                                    "cancelled"
                                                )
                                            }
                                            className="
                                                px-4 py-2.5
                                                rounded-xl
                                                bg-red-500/10
                                                border border-red-500/30
                                                text-red-400
                                                font-bold text-sm
                                            "
                                        >
                                            Cancel Order
                                        </button>
                                    )}

                                    {order.status === "preparing" &&
                                     !order.driver_id && (
                                        <div className="
                                            flex items-center gap-2
                                            px-4 py-2.5
                                            rounded-xl
                                            bg-orange-500/10
                                            border border-orange-500/20
                                            text-orange-400
                                            text-sm font-bold
                                        ">
                                            <Loader2
                                                size={16}
                                                className="animate-spin"
                                            />

                                            Searching for driver
                                        </div>
                                    )}

                                    {order.driver_id && (
                                        <div className="
                                            flex items-center gap-2
                                            px-4 py-2.5
                                            rounded-xl
                                            bg-green-500/10
                                            border border-green-500/20
                                            text-green-400
                                            text-sm font-bold
                                        ">
                                            <CheckCircle2 size={16} />
                                            Driver Assigned
                                        </div>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {/* Details Modal */}
            {selected && (
                <div className="
                    fixed inset-0 z-[100]
                    bg-black/70
                    flex items-center justify-center
                    p-4
                ">
                    <div className="
                        bg-tride-card
                        border border-tride-border
                        rounded-3xl
                        w-full max-w-2xl
                        max-h-[90vh]
                        overflow-y-auto
                        p-6
                    ">

                        <div className="
                            flex justify-between items-start
                        ">
                            <div>
                                <div className="
                                    text-xs text-tride-text-muted
                                    uppercase font-bold
                                ">
                                    Order details
                                </div>

                                <div className="
                                    text-2xl font-black mt-1
                                ">
                                    {selected.order_code}
                                </div>
                            </div>

                            <button
                                onClick={() => setSelected(null)}
                                className="
                                    bg-tride-hover
                                    rounded-xl px-3 py-2
                                    font-bold
                                "
                            >
                                Close
                            </button>
                        </div>

                        <div className="
                            grid grid-cols-2
                            gap-3 mt-6
                        ">
                            <Info
                                icon={<Package size={16} />}
                                label="Items"
                                value={`${selected.total_items}`}
                            />

                            <Info
                                icon={<ShoppingBag size={16} />}
                                label="Total"
                                value={money(selected.total_amount)}
                            />

                            <Info
                                icon={<Clock3 size={16} />}
                                label="Status"
                                value={statusLabel(selected.status)}
                            />

                            <Info
                                icon={<Truck size={16} />}
                                label="Driver"
                                value={
                                    selected.driver_id
                                        ? "Assigned"
                                        : "Not assigned"
                                }
                            />
                        </div>

                        <div className="
                            bg-tride-hover
                            rounded-2xl
                            p-4 mt-5
                            space-y-3 text-sm
                        ">
                            <div>
                                <strong>Customer:</strong>{" "}
                                {selected.customer?.name || "Customer"}
                            </div>

                            <div>
                                <strong>Phone:</strong>{" "}
                                {selected.contact_phone ||
                                 selected.customer?.phone_number ||
                                 "—"}
                            </div>

                            <div>
                                <strong>Delivery:</strong>{" "}
                                {selected.delivery_address || "—"}
                            </div>

                            <div>
                                <strong>Payment:</strong>{" "}
                                {selected.payment_method || "—"}
                            </div>

                            {selected.delivery_instructions && (
                                <div>
                                    <strong>Instructions:</strong>{" "}
                                    {selected.delivery_instructions}
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </VendorLayout>
    )
}

function Info({
    icon,
    label,
    value,
}: {
    icon: React.ReactNode
    label: string
    value: string
}) {
    return (
        <div className="
            bg-tride-hover
            rounded-2xl
            p-4
        ">
            <div className="
                text-xs
                text-tride-text-muted
                flex items-center gap-2
            ">
                {icon}
                {label}
            </div>

            <div className="
                font-black
                text-sm mt-2
            ">
                {value}
            </div>
        </div>
    )
}
