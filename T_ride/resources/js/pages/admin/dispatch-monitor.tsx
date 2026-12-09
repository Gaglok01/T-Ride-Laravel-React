import { useEffect, useMemo, useState } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import axios from "@/lib/axios"
import { RefreshCw } from "lucide-react"
import { Button } from "@/components/ui/button"
import DriverDetailsDrawer from "@/components/admin/DriverDetailsDrawer"

function labelStatus(d: any) {
  if (!d.is_online) return "Offline"
  if (d.status === "cooldown") return "Cooling Down"
  if (d.status === "waiting_response") return "Offer Pending"
  return "Available"
}

export default function DispatchMonitorPage() {
  const [drivers, setDrivers] = useState<any[]>([])
  const [loading, setLoading] = useState(true)
  const [lastUpdated, setLastUpdated] = useState("")
  const [selectedDriver, setSelectedDriver] = useState<any | null>(null)

  const load = async () => {
    const res = await axios.get("/admin/dispatch-monitor")
    setDrivers(res.data?.data || [])
    setLastUpdated(new Date().toLocaleTimeString())
    setLoading(false)
  }

  useEffect(() => {
    load()
    const t = setInterval(load, 5000)
    return () => clearInterval(t)
  }, [])

  const stats = useMemo(() => ({
    online: drivers.filter((d) => d.is_online).length,
    available: drivers.filter((d) => d.is_online && labelStatus(d) === "Available").length,
    cooling: drivers.filter((d) => labelStatus(d) === "Cooling Down").length,
    offline: drivers.filter((d) => !d.is_online).length,
  }), [drivers])

  return (
    <AdminLayout>
      <div className="p-6">
        <div className="mb-6 flex items-center justify-between">
          <div>
            <h1 className="text-2xl font-bold">Dispatch Monitor</h1>
            <p className="text-gray-500">Live driver status, reason, products, performance and dispatch visibility.</p>
            <p className="mt-1 text-xs text-gray-400">Auto-refresh every 5 seconds · Last updated: {lastUpdated || "—"}</p>
          </div>
          <Button onClick={load} className="gap-2">
            <RefreshCw className="h-4 w-4" /> Refresh
          </Button>
        </div>

        <div className="mb-6 grid grid-cols-2 gap-3 md:grid-cols-4">
          <div className="rounded-xl border bg-white p-4"><div className="text-xs text-gray-500">Online</div><div className="text-2xl font-bold">{stats.online}</div></div>
          <div className="rounded-xl border bg-white p-4"><div className="text-xs text-gray-500">Available</div><div className="text-2xl font-bold text-green-600">{stats.available}</div></div>
          <div className="rounded-xl border bg-white p-4"><div className="text-xs text-gray-500">Cooling Down</div><div className="text-2xl font-bold text-orange-600">{stats.cooling}</div></div>
          <div className="rounded-xl border bg-white p-4"><div className="text-xs text-gray-500">Offline</div><div className="text-2xl font-bold text-gray-500">{stats.offline}</div></div>
        </div>

        {loading ? <div>Loading...</div> : (
          <div className="overflow-x-auto rounded-xl border bg-white">
            <table className="w-full min-w-[1400px] text-left text-sm">
              <thead className="bg-gray-50">
                <tr>
                  <th className="p-3">Driver</th>
                  <th className="p-3">Status</th>
                  <th className="p-3">Reason</th>
                  <th className="p-3">City</th>
                  <th className="p-3">Vehicle</th>
                  <th className="p-3">Products</th>
                  <th className="p-3">Rating</th>
                  <th className="p-3">Completion</th>
                  <th className="p-3">Distance</th>
                  <th className="p-3">ETA</th>
                  <th className="p-3">GPS</th>
                  <th className="p-3">Last Dispatch</th>
                  <th className="p-3">Last Order</th>
                  <th className="p-3">Cooldown</th>
                </tr>
              </thead>
              <tbody>
                {drivers.map((d) => {
                  const status = labelStatus(d)
                  const badge =
                    status === "Available" ? "bg-green-100 text-green-700" :
                    status === "Offer Pending" ? "bg-yellow-100 text-yellow-700" :
                    status === "Cooling Down" ? "bg-orange-100 text-orange-700" :
                    "bg-gray-100 text-gray-600"

                  return (
                    <tr key={d.driver_id} onClick={() => setSelectedDriver(d)} className="cursor-pointer border-t align-top hover:bg-gray-50">
                      <td className="p-3">
                        <div className="font-semibold">{d.name || `Driver #${d.driver_id}`}</div>
                        <div className="text-xs text-gray-500">{d.email || "No email"}</div>
                      </td>
                      <td className="p-3"><span className={`rounded-full px-3 py-1 text-xs font-semibold ${badge}`}>{status}</span></td>
                      <td className="p-3 text-gray-700">{d.dispatch_reason || "—"}</td>
                      <td className="p-3">{d.city || "—"}</td>
                      <td className="p-3">{d.vehicle || "—"}</td>
                      <td className="p-3">
                        <div className="flex max-w-[260px] flex-wrap gap-1">
                          {(d.eligible_products || []).map((p: string) => (
                            <span key={p} className="rounded-full bg-blue-50 px-2 py-1 text-xs text-blue-700">{p}</span>
                          ))}
                        </div>
                      </td>
                      <td className="p-3">{d.rating || "—"}</td>
                      <td className="p-3">{d.completion_rate ? `${d.completion_rate}%` : "—"}</td>
                      <td className="p-3">{d.pickup_distance_miles ? `${d.pickup_distance_miles} mi` : "—"}</td>
                      <td className="p-3">{d.estimated_eta_minutes ? `${d.estimated_eta_minutes} min` : "—"}</td>
                      <td className="p-3">{d.gps_age_seconds ? `${d.gps_age_seconds}s ago` : "—"}</td>
                      <td className="p-3">{d.last_attempt_status || "none"}</td>
                      <td className="p-3">{d.last_order_id ? `${d.last_order_type} #${d.last_order_id}` : "—"}</td>
                      <td className="p-3">{d.cooldown_seconds_remaining > 0 ? `${d.cooldown_seconds_remaining}s` : "Ready"}</td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>
            <DriverDetailsDrawer driver={selectedDriver} onClose={() => setSelectedDriver(null)} />
    </AdminLayout>
  )
}
