import { X } from "lucide-react"
import { Button } from "@/components/ui/button"

export default function DriverDetailsDrawer({ driver, onClose }: { driver: any, onClose: () => void }) {
  if (!driver) return null

  const products = driver.eligible_products || []
  const status =
    !driver.is_online ? "Offline" :
    driver.status === "cooldown" ? "Cooling Down" :
    driver.status === "waiting_response" ? "Offer Pending" :
    "Available"

  return (
    <div className="fixed inset-0 z-50 flex justify-end bg-black/30">
      <div className="h-full w-full max-w-md overflow-y-auto bg-white p-6 shadow-2xl">
        <div className="mb-6 flex items-center justify-between">
          <div>
            <h2 className="text-xl font-bold">Driver Details</h2>
            <p className="text-sm text-gray-500">Dispatch visibility</p>
          </div>
          <button onClick={onClose} className="rounded-full p-2 hover:bg-gray-100">
            <X className="h-5 w-5" />
          </button>
        </div>

        <div className="mb-5">
          <h3 className="text-2xl font-bold">{driver.name || `Driver #${driver.driver_id}`}</h3>
          <p className="text-sm text-gray-500">{driver.email || "No email"}</p>
          <p className="text-sm text-gray-500">{driver.phone || "No phone"}</p>
        </div>

        <div className="mb-5 rounded-xl border p-4">
          <div className="text-xs text-gray-500">Current Status</div>
          <div className="mt-1 text-lg font-semibold">{status}</div>
          <div className="mt-2 text-sm text-gray-600">{driver.dispatch_reason || "—"}</div>
        </div>

        <div className="mb-5 grid grid-cols-2 gap-3">
          <div className="rounded-xl border p-4">
            <div className="text-xs text-gray-500">Rating</div>
            <div className="text-lg font-bold">{driver.rating || "—"}</div>
          </div>
          <div className="rounded-xl border p-4">
            <div className="text-xs text-gray-500">Completion</div>
            <div className="text-lg font-bold">{driver.completion_rate ? `${driver.completion_rate}%` : "—"}</div>
          </div>
        </div>

        <div className="mb-5 rounded-xl border p-4">
          <div className="text-xs text-gray-500">Vehicle</div>
          <div className="mt-1 font-semibold">{driver.vehicle || "—"}</div>
          <div className="mt-2 text-sm text-gray-500">{driver.city || "No city"}</div>
        </div>

        <div className="mb-5 rounded-xl border p-4">
          <div className="mb-2 text-xs text-gray-500">Eligible Products</div>
          <div className="flex flex-wrap gap-2">
            {products.length ? products.map((p: string) => (
              <span key={p} className="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">{p}</span>
            )) : <span className="text-sm text-gray-500">No products</span>}
          </div>
        </div>

        <div className="mb-5 rounded-xl border p-4">
          <div className="mb-2 text-xs text-gray-500">Last Dispatch</div>
          <div className="font-semibold">{driver.last_attempt_status || "none"}</div>
          <div className="text-sm text-gray-500">
            {driver.last_order_id ? `${driver.last_order_type} #${driver.last_order_id}` : "No last order"}
          </div>
        </div>

        <div className="mb-6 rounded-xl border p-4">
          <div className="text-xs text-gray-500">Cooldown</div>
          <div className="font-semibold">
            {driver.cooldown_seconds_remaining > 0 ? `${driver.cooldown_seconds_remaining}s remaining` : "Ready"}
          </div>
        </div>

        <Button onClick={onClose} className="w-full">Close</Button>
      </div>
    </div>
  )
}
