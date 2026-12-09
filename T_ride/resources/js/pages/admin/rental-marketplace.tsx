import { useCallback, useEffect, useRef, useState } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import axios from "@/lib/axios"
import { Car, RefreshCw, Users } from "lucide-react"

type ReviewStatus = "pending" | "approved" | "rejected"
type Tab = "owners" | "items"

interface Owner {
  id: number
  user_id: number
  business_name: string | null
  phone: string | null
  city: string | null
  state: string | null
  verification_status: ReviewStatus
}

interface RentalItem {
  id: number
  name: string
  category: string
  location: string | null
  price: number | string
  price_unit: string
  status: string
  approval_status: ReviewStatus
  owner_id: number | null
}

interface Pagination<T> {
  data: T[]
  current_page: number
  last_page: number
  total: number
}

interface ApiResponse<T> {
  status: boolean
  data: Pagination<T>
}


type VehicleInspection = {
  id: number
  name: string
  approval_status: string
  availability: string
  specifications: Record<string, string | number | null> | null
  photos: { id: string; url: string }[]
}

function VehicleInspector({
  vehicleId,
  close,
}: {
  vehicleId: number
  close: () => void
}) {
  const [data, setData] = useState<VehicleInspection | null>(null)
  const [images, setImages] = useState<Record<string, string>>({})
  const [error, setError] = useState("")

  useEffect(() => {
    let active = true
    const urls: string[] = []

    const load = async () => {
      const response = await axios.get<{ data: VehicleInspection }>(
        `/admin/rental/items/${vehicleId}/details`
      )

      if (!active) return

      const item = response.data.data
      setData(item)

      for (const photo of item.photos) {
        const response = await axios.get<Blob>(photo.url, {
          responseType: "blob",
        })

        if (!active) return

        const url = URL.createObjectURL(response.data)
        urls.push(url)

        setImages(previous => ({
          ...previous,
          [photo.id]: url,
        }))
      }
    }

    void load().catch(() => {
      if (active) setError("Unable to load vehicle inspection.")
    })

    return () => {
      active = false
      urls.forEach(url => URL.revokeObjectURL(url))
    }
  }, [vehicleId])

  return (
    <section className="space-y-4 rounded-xl border border-tride-border p-5">
      <div className="flex items-center justify-between">
        <h2 className="text-lg font-semibold">
          Vehicle Inspection #{vehicleId}
        </h2>

        <button
          type="button"
          onClick={close}
          className="rounded-lg border px-3 py-2"
        >
          Close
        </button>
      </div>

      {error && <p className="text-red-400">{error}</p>}
      {!data && !error && <p>Loading...</p>}

      {data && (
        <>
          <p className="font-semibold">{data.name}</p>
          <p>
            Approval: {data.approval_status} |
            Availability: {data.availability}
          </p>

          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {data.specifications
              ? Object.entries(data.specifications).map(([key, value]) => (
                  <div key={key} className="rounded-lg border p-3">
                    <p className="text-xs opacity-70">
                      {key.replace(/_/g, " ")}
                    </p>
                    <p>{value ?? "Not provided"}</p>
                  </div>
                ))
              : <p>No vehicle specifications submitted.</p>}
          </div>

          <h3 className="font-semibold">
            Private Photos ({data.photos.length})
          </h3>

          {data.photos.length === 0 && (
            <p>No photos uploaded yet.</p>
          )}

          <div className="grid gap-3 sm:grid-cols-3">
            {data.photos.map(photo => (
              <div key={photo.id}>
                {images[photo.id] ? (
                  <img
                    src={images[photo.id]}
                    alt="Vehicle inspection"
                    className="h-44 w-full rounded-lg object-cover"
                  />
                ) : (
                  <div className="rounded-lg border p-4">
                    Loading photo...
                  </div>
                )}
              </div>
            ))}
          </div>

          <p className="text-xs opacity-70">
            Inspection only. Approval does not enable bookings.
            VIN and license plate are not displayed.
          </p>
        </>
      )}
    </section>
  )
}

export default function RentalMarketplacePage() {
  const [tab, setTab] = useState<Tab>("owners")
  const [inspectId, setInspectId] = useState<number | null>(null)
  const [status, setStatus] = useState("all")
  const [page, setPage] = useState(1)
  const [owners, setOwners] = useState<Pagination<Owner> | null>(null)
  const [items, setItems] = useState<Pagination<RentalItem> | null>(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState("")
  const [authorized, setAuthorized] = useState(false)
  const [authChecked, setAuthChecked] = useState(false)

  useEffect(() => {
    let active = true

    const verifyRentalAccess = async () => {
      try {
        const response = await axios.get<{
          roles: string[]
        }>("/admin/me")

        if (!active) return

        const roles = response.data.roles || []
        setAuthorized(
          roles.includes("admin") || roles.includes("super_admin")
        )
      } catch {
        if (active) setAuthorized(false)
      } finally {
        if (active) setAuthChecked(true)
      }
    }

    void verifyRentalAccess()

    return () => {
      active = false
    }
  }, [])

  const load = useCallback(async () => {
    if (!authorized) return

    setLoading(true)
    setError("")

    try {
      const endpoint =
        tab === "owners"
          ? "/admin/rental/owners"
          : "/admin/rental/items"

      const params = {
        page,
        ...(status !== "all" ? { status } : {}),
      }

      if (tab === "owners") {
        const response = await axios.get<ApiResponse<Owner>>(endpoint, {
          params,
        })
        setOwners(response.data.data)
      } else {
        const response = await axios.get<ApiResponse<RentalItem>>(endpoint, {
          params,
        })
        setItems(response.data.data)
      }
    } catch (err: unknown) {
      const code =
        typeof err === "object" &&
        err !== null &&
        "response" in err
          ? (err as { response?: { status?: number } }).response?.status
          : undefined

      if (code === 403) {
        setError("You do not have permission to access Rental Marketplace.")
      } else if (code === 401) {
        setError("Your session has expired. Please sign in again.")
      } else {
        setError("Unable to load Rental Marketplace data.")
      }
    } finally {
      setLoading(false)
    }
  }, [authorized, tab, status, page])

  useEffect(() => {
    void load()
  }, [load])

  // R1.14G: Admin decisions require explicit confirmation.
  const [reviewing, setReviewing] = useState<string | null>(null)
  const [reviewMessage, setReviewMessage] = useState("")
  const reviewBusy = useRef(false)

  const submitReview = async (
    subject: "owner" | "item",
    subjectId: number,
    decision: "approved" | "rejected",
  ) => {
    if (reviewBusy.current || !authorized) return

    const action = decision === "approved" ? "APPROVE" : "REJECT"
    const entity = subject === "owner" ? "owner" : "vehicle"

    if (!window.confirm(`${action} ${entity} #${subjectId}? This decision will be recorded in the audit log.`)) {
      return
    }

    reviewBusy.current = true
    setReviewing(`${subject}:${subjectId}`)
    setReviewMessage("")
    setError("")

    try {
      const endpoint = subject === "owner"
        ? `/admin/rental/owners/${subjectId}/review`
        : `/admin/rental/items/${subjectId}/review`

      await axios.patch(endpoint, { decision })
      setReviewMessage(`${entity} #${subjectId}: ${decision}.`)
      await load()
    } catch (err: unknown) {
      const axiosError = err as {
        response?: {
          status?: number
          data?: { message?: string }
        }
      }

      const statusCode = axiosError.response?.status
      const serverMessage = axiosError.response?.data?.message

      if (statusCode === 409) {
        setError(serverMessage || "Conflict: this decision cannot be applied.")
      } else if (statusCode === 401 || statusCode === 403) {
        setError("Access denied. Please verify your administrator session.")
      } else {
        setError(serverMessage || "Review failed. No confirmation received.")
      }
    } finally {
      reviewBusy.current = false
      setReviewing(null)
    }
  }

  const ReviewActions = ({
    subject,
    subjectId,
    currentStatus,
  }: {
    subject: "owner" | "item"
    subjectId: number
    currentStatus: ReviewStatus
  }) => {
    const busy = reviewing !== null
    return (
      <div
        className="flex flex-wrap gap-2"
        aria-label={`${subject} ${subjectId} review actions`}
      >
        <button
          type="button"
          disabled={busy || currentStatus === "approved"}
          onClick={() => void submitReview(subject, subjectId, "approved")}
          className="rounded-lg border border-green-600 px-3 py-1.5 text-green-400 disabled:cursor-not-allowed disabled:opacity-40"
        >
          {reviewing === `${subject}:${subjectId}` ? "Working..." : "Approve"}
        </button>
        <button
          type="button"
          disabled={busy || currentStatus === "rejected"}
          onClick={() => void submitReview(subject, subjectId, "rejected")}
          className="rounded-lg border border-red-600 px-3 py-1.5 text-red-400 disabled:cursor-not-allowed disabled:opacity-40"
        >
          Reject
        </button>
      </div>
    )
  }

  const changeTab = (next: Tab) => {
    setTab(next)
    setStatus("all")
    setPage(1)
  }

  if (!authChecked) {
    return (
      <AdminLayout title="Rental Marketplace">
        <div className="p-8 text-center">Verifying access...</div>
      </AdminLayout>
    )
  }

  if (!authorized) {
    return (
      <AdminLayout title="Rental Marketplace">
        <div role="alert" className="p-8 text-red-400">
          Access denied. Rental Marketplace requires an administrator role.
        </div>
      </AdminLayout>
    )
  }

  const data = tab === "owners" ? owners : items
  const currentPage = data?.current_page ?? 1
  const lastPage = data?.last_page ?? 1

  return (
    <AdminLayout
      title="Rental Marketplace"
      description="Review rental owners and vehicle listings."
    >
      <div className="space-y-6 p-4 md:p-6">
        {reviewMessage && (
          <div role="status" className="rounded-lg border border-green-700 p-3 text-green-400">
            {reviewMessage}
          </div>
        )}
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold">Rental Marketplace</h1>
            <p className="text-sm text-tride-text-muted">
              Owner verification and vehicle listing review
            </p>
          </div>

          <button
            type="button"
            onClick={() => void load()}
            disabled={loading}
            className="flex items-center gap-2 rounded-lg border border-tride-border px-4 py-2 disabled:opacity-50"
          >
            <RefreshCw size={16} />
            Refresh
          </button>
        </div>

        <div className="flex flex-wrap gap-3">
          <button
            type="button"
            onClick={() => changeTab("owners")}
            className={`flex items-center gap-2 rounded-lg px-4 py-2 ${
              tab === "owners"
                ? "bg-tride-yellow text-black"
                : "border border-tride-border"
            }`}
          >
            <Users size={17} />
            Owners
          </button>

          <button
            type="button"
            onClick={() => changeTab("items")}
            className={`flex items-center gap-2 rounded-lg px-4 py-2 ${
              tab === "items"
                ? "bg-tride-yellow text-black"
                : "border border-tride-border"
            }`}
          >
            <Car size={17} />
            Vehicles
          </button>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-4">
          <select
            value={status}
            onChange={(event) => {
              setStatus(event.target.value)
              setPage(1)
            }}
            className="rounded-lg border border-tride-border bg-tride-dark px-4 py-2"
          >
            <option value="all">All statuses</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
          </select>

          <span className="text-sm text-tride-text-muted">
            Total: {data?.total ?? 0}
          </span>
        </div>

        {error && (
          <div role="alert" className="rounded-lg border border-red-500 p-4 text-red-400">
            {error}
          </div>
        )}

        <div className="overflow-x-auto rounded-xl border border-tride-border">
          {loading ? (
            <div className="p-8 text-center">Loading...</div>
          ) : error ? null : tab === "owners" ? (
            <table className="w-full text-left text-sm">
              <thead className="border-b border-tride-border">
                <tr>
                  <th className="p-4">ID</th>
                  <th className="p-4">Business</th>
                  <th className="p-4">Phone</th>
                  <th className="p-4">Location</th>
                  <th className="p-4">Verification</th>
                  <th className="p-4">Actions</th>
                </tr>
              </thead>
              <tbody>
                {(owners?.data ?? []).map((owner) => (
                  <tr key={owner.id} className="border-b border-tride-border">
                    <td className="p-4">{owner.id}</td>
                    <td className="p-4">{owner.business_name || "Individual"}</td>
                    <td className="p-4">{owner.phone || "—"}</td>
                    <td className="p-4">
                      {[owner.city, owner.state].filter(Boolean).join(", ") || "—"}
                    </td>
                    <td className="p-4">{owner.verification_status}</td>
                    <td className="p-4">
                      <ReviewActions
                        subject="owner"
                        subjectId={owner.id}
                        currentStatus={owner.verification_status}
                      />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : (
            <table className="w-full text-left text-sm">
              <thead className="border-b border-tride-border">
                <tr>
                  <th className="p-4">ID</th>
                  <th className="p-4">Vehicle</th>
                  <th className="p-4">Owner ID</th>
                  <th className="p-4">Price</th>
                  <th className="p-4">Approval</th>
                  <th className="p-4">Availability</th>
                  <th className="p-4">Actions</th>
                </tr>
              </thead>
              <tbody>
                {(items?.data ?? []).map((item) => (
                  <tr key={item.id} className="border-b border-tride-border">
                    <td className="p-4">{item.id}</td>
                    <td className="p-4">{item.name}</td>
                    <td className="p-4">{item.owner_id ?? "—"}</td>
                    <td className="p-4">
                      ${Number(item.price).toFixed(2)} / {item.price_unit}
                    </td>
                    <td className="p-4">{item.approval_status}</td>
                    <td className="p-4">{item.status}</td>
                    <td className="p-4">
                      <button
                        type="button"
                        onClick={() => setInspectId(item.id)}
                        className="mb-2 rounded-lg border px-3 py-1.5"
                      >
                        View Details
                      </button>
                      <ReviewActions
                        subject="item"
                        subjectId={item.id}
                        currentStatus={item.approval_status}
                      />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}

          {!loading && !error && (data?.data.length ?? 0) === 0 && (
            <p className="p-6 text-center text-tride-text-muted">
              No records found.
            </p>
          )}
        </div>

        {tab === "items" && inspectId !== null && (
          <VehicleInspector
            key={inspectId}
            vehicleId={inspectId}
            close={() => setInspectId(null)}
          />
        )}

        <div className="flex items-center justify-between gap-4">
          <button
            type="button"
            disabled={loading || currentPage <= 1}
            onClick={() => setPage((previous) => Math.max(1, previous - 1))}
            className="rounded-lg border border-tride-border px-4 py-2 disabled:opacity-40"
          >
            Previous
          </button>

          <span className="text-sm">
            Page {currentPage} of {lastPage}
          </span>

          <button
            type="button"
            disabled={loading || currentPage >= lastPage}
            onClick={() => setPage((previous) => previous + 1)}
            className="rounded-lg border border-tride-border px-4 py-2 disabled:opacity-40"
          >
            Next
          </button>
        </div>
      </div>
    </AdminLayout>
  )
}
