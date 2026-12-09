import { Head } from "@inertiajs/react"
import AppLayout from "@/layouts/app-layout"
import axios from "axios"
import VehicleCalendar from "./VehicleCalendar"
import { useCallback, useEffect, useState } from "react"

const http = axios.create({
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: "XSRF-TOKEN",
  xsrfHeaderName: "X-XSRF-TOKEN",
  headers: {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  },
})

type Vehicle = {
  id: number
  name: string
  category: string
  description: string | null
  price: string | number
  price_unit: string
  location: string
  features: string[] | null
  status: string
  approval_status: string
}

type Owner = {
  verification_status: string
}

type VehicleForm = {
  name: string
  category: "Car"
  description: string
  price: string
  price_unit: "day"
  location: string
  features: string
}

const emptyForm: VehicleForm = {
  name: "",
  category: "Car",
  description: "",
  price: "",
  price_unit: "day",
  location: "",
  features: "",
}

function messageFromError(error: unknown): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 401) {
      return "Your session has expired. Please sign in again."
    }
    if (error.response?.status === 419) {
      return "Your security session has expired. Refresh the page."
    }
    if (error.response?.status === 403) {
      return "An approved rental owner account is required."
    }
    const data = error.response?.data as {
      message?: string
      errors?: Record<string, string[]>
    } | undefined

    const first = data?.errors
      ? Object.values(data.errors).flat()[0]
      : undefined

    return first || data?.message || "Request failed."
  }
  return "An unexpected error occurred."
}


type VehicleDetails = {
  make: string
  model: string
  year: string
  color: string
  mileage: string
  transmission: string
  fuel_type: string
  seats: string
  vin: string
  license_plate: string
}

type VehiclePhoto = {
  id: string
  url: string
}

const emptyDetails: VehicleDetails = {
  make: "",
  model: "",
  year: "",
  color: "",
  mileage: "",
  transmission: "",
  fuel_type: "",
  seats: "",
  vin: "",
  license_plate: "",
}

function VehicleExtras({ vehicleId }: { vehicleId: number }) {
  const [details, setDetails] = useState<VehicleDetails>({ ...emptyDetails })
  const [photos, setPhotos] = useState<VehiclePhoto[]>([])
  const [selected, setSelected] = useState<File | null>(null)
  const [previews, setPreviews] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState("")
  const [message, setMessage] = useState("")

  const base = `/rental/owner/vehicles/data/${vehicleId}`

  const refresh = useCallback(async () => {
    const [d, p] = await Promise.all([
      http.get<{ data: Partial<VehicleDetails> | null }>(
        `${base}/details`
      ),
      http.get<{ data: VehiclePhoto[] }>(
        `${base}/photos`
      ),
    ])

    const value = d.data.data || {}

    setDetails({
      ...emptyDetails,
      ...Object.fromEntries(
        Object.entries(value).map(([k, v]) => [
          k,
          v == null ? "" : String(v),
        ])
      ),
      vin: "",
      license_plate: "",
    })

    setPhotos(p.data.data || [])
  }, [base])

  useEffect(() => {
    void refresh().catch(e => setError(messageFromError(e)))
  }, [refresh])

  useEffect(() => {
    let active = true
    const urls: string[] = []

    const loadPhotos = async () => {
      const next: Record<string, string> = {}

      for (const photo of photos) {
        const response = await http.get<Blob>(photo.url, {
          responseType: "blob",
        })

        if (!active) return

        const url = URL.createObjectURL(response.data)
        urls.push(url)
        next[photo.id] = url
      }

      if (active) setPreviews(next)
    }

    void loadPhotos().catch(e => {
      if (active) setError(messageFromError(e))
    })

    return () => {
      active = false
      urls.forEach(url => URL.revokeObjectURL(url))
    }
  }, [photos])

  const save = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (busy) return

    setBusy(true)
    setError("")
    setMessage("")

    try {
      const payload: Record<string, string | number | null> = {
        make: details.make.trim(),
        model: details.model.trim(),
        year: Number(details.year),
        color: details.color || null,
        mileage: details.mileage ? Number(details.mileage) : null,
        transmission: details.transmission || null,
        fuel_type: details.fuel_type || null,
        seats: details.seats ? Number(details.seats) : null,
      }

      if (details.vin.trim()) {
        payload.vin = details.vin.trim().toUpperCase()
      }

      if (details.license_plate.trim()) {
        payload.license_plate = details.license_plate.trim()
      }

      const response = await http.put<{
        changed: boolean
        message: string
      }>(`${base}/details`, payload)

      setDetails(prev => ({
        ...prev,
        vin: "",
        license_plate: "",
      }))

      setMessage(
        response.data.changed
          ? "Vehicle details saved. Administrator review required."
          : "No changes detected. Approval preserved."
      )
    } catch (e) {
      setError(messageFromError(e))
    } finally {
      setBusy(false)
    }
  }

  const upload = async () => {
    if (!selected || busy) return

    if (selected.size > 5 * 1024 * 1024) {
      setError("Maximum photo size is 5 MB.")
      return
    }

    setBusy(true)
    setError("")
    setMessage("")

    try {
      const body = new FormData()
      body.append("photo", selected)

      await http.post(`${base}/photos`, body)

      setSelected(null)
      await refresh()

      setMessage("Photo uploaded. Administrator review required.")
    } catch (e) {
      setError(messageFromError(e))
    } finally {
      setBusy(false)
    }
  }

  const remove = async (photo: VehiclePhoto) => {
    if (busy || !window.confirm("Remove this photo?")) return

    setBusy(true)
    setError("")
    setMessage("")

    try {
      await http.delete(
        `${base}/photos/${encodeURIComponent(photo.id)}`
      )

      await refresh()
      setMessage("Photo removed from listing.")
    } catch (e) {
      setError(messageFromError(e))
    } finally {
      setBusy(false)
    }
  }

  const field = (
    key: keyof VehicleDetails,
    label: string,
    type = "text",
    required = false
  ) => (
    <label className="block space-y-1" key={key}>
      <span className="text-sm">{label}</span>
      <input
        type={type}
        required={required}
        value={details[key]}
        min={type === "number" ? 0 : undefined}
        onChange={e =>
          setDetails(prev => ({
            ...prev,
            [key]: e.target.value,
          }))
        }
        className="w-full rounded-lg border bg-background p-2"
      />
    </label>
  )

  return (
    <div className="space-y-4 rounded-xl border p-4">
      <h4 className="font-semibold">Vehicle Details & Photos</h4>

      {error && (
        <p role="alert" className="text-red-600">{error}</p>
      )}

      {message && (
        <p role="status" className="text-green-600">{message}</p>
      )}

      <form onSubmit={save} className="space-y-3">
        <div className="grid gap-3 sm:grid-cols-2">
          {field("make", "Make", "text", true)}
          {field("model", "Model", "text", true)}
          {field("year", "Year", "number", true)}
          {field("color", "Color")}
          {field("mileage", "Mileage", "number")}
          {field("seats", "Seats", "number")}

          <label className="block space-y-1">
            <span className="text-sm">Transmission</span>
            <select
              value={details.transmission}
              onChange={e =>
                setDetails(prev => ({
                  ...prev,
                  transmission: e.target.value,
                }))
              }
              className="w-full rounded-lg border bg-background p-2"
            >
              <option value="">Select</option>
              <option value="automatic">Automatic</option>
              <option value="manual">Manual</option>
            </select>
          </label>

          <label className="block space-y-1">
            <span className="text-sm">Fuel Type</span>
            <select
              value={details.fuel_type}
              onChange={e =>
                setDetails(prev => ({
                  ...prev,
                  fuel_type: e.target.value,
                }))
              }
              className="w-full rounded-lg border bg-background p-2"
            >
              <option value="">Select</option>
              <option value="gasoline">Gasoline</option>
              <option value="diesel">Diesel</option>
              <option value="hybrid">Hybrid</option>
              <option value="electric">Electric</option>
            </select>
          </label>

          {field("vin", "VIN (17 characters, optional)")}
          {field("license_plate", "License Plate (optional)")}
        </div>

        <p className="text-xs text-muted-foreground">
          VIN and license plate are encrypted.
          Leave blank to preserve previously saved values.
        </p>

        <button
          type="submit"
          disabled={busy}
          className="rounded-lg bg-primary px-4 py-2 text-primary-foreground disabled:opacity-50"
        >
          {busy ? "Saving..." : "Save Vehicle Details"}
        </button>
      </form>

      <div className="space-y-3 border-t pt-4">
        <h5 className="font-medium">
          Private Vehicle Photos ({photos.length}/5)
        </h5>

        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
          {photos.map(photo => (
            <div key={photo.id} className="space-y-2">
              {previews[photo.id] ? (
                <img
                  src={previews[photo.id]}
                  alt="Vehicle"
                  className="h-28 w-full rounded-lg object-cover"
                />
              ) : (
                <div className="h-28 rounded-lg border p-2">
                  Loading photo...
                </div>
              )}

              <button
                type="button"
                disabled={busy}
                onClick={() => void remove(photo)}
                className="rounded-lg border px-3 py-1 text-red-600 disabled:opacity-50"
              >
                Remove
              </button>
            </div>
          ))}
        </div>

        <input
          type="file"
          accept="image/jpeg,image/png,image/webp"
          disabled={busy || photos.length >= 5}
          onChange={e =>
            setSelected(e.target.files?.[0] || null)
          }
        />

        <button
          type="button"
          disabled={!selected || busy || photos.length >= 5}
          onClick={() => void upload()}
          className="rounded-lg border px-4 py-2 disabled:opacity-50"
        >
          Upload Photo
        </button>

        <p className="text-xs text-muted-foreground">
          JPEG, PNG or WebP. Maximum 5 MB per photo.
          Up to five photos per vehicle.
        </p>
      </div>
    </div>
  )
}

export default function RentalVehiclesPage() {
  const [vehicles, setVehicles] = useState<Vehicle[]>([])
  const [ownerApproved, setOwnerApproved] = useState(false)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState("")
  const [success, setSuccess] = useState("")
  const [form, setForm] = useState<VehicleForm>(emptyForm)
  const [editingId, setEditingId] = useState<number | null>(null)
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [extrasId, setExtrasId] = useState<number | null>(null)
  const [calendarId, setCalendarId] = useState<number | null>(null)

  const load = useCallback(async (requestedPage = 1) => {
    setLoading(true)
    setError("")
    try {
      const [ownerResponse, vehicleResponse] = await Promise.all([
        http.get<{ data: Owner | null }>("/rental/owner/profile"),
        http.get<{
          data: {
            data: Vehicle[]
            current_page: number
            last_page: number
          }
        }>("/rental/owner/vehicles/data", {
          params: { page: requestedPage },
        }),
      ])

      setOwnerApproved(
        ownerResponse.data.data?.verification_status === "approved"
      )
      setVehicles(vehicleResponse.data.data.data || [])
      setPage(vehicleResponse.data.data.current_page || 1)
      setLastPage(vehicleResponse.data.data.last_page || 1)
    } catch (err) {
      setError(messageFromError(err))
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    void load()
  }, [load])

  const submit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (saving || !ownerApproved) return

    const price = Number(form.price)
    if (!Number.isFinite(price) || price <= 0) {
      setError("Enter a valid daily price.")
      return
    }

    setSaving(true)
    setError("")
    setSuccess("")

    const payload = {
      name: form.name.trim(),
      category: "Car",
      description: form.description.trim() || null,
      price: form.price,
      price_unit: "day",
      location: form.location.trim(),
      features: form.features
        .split(",")
        .map((value) => value.trim())
        .filter(Boolean),
    }

    try {
      if (editingId !== null) {
        const response = await http.patch<{
          changed: boolean
          message: string
        }>(
          `/rental/owner/vehicles/data/${editingId}`,
          payload
        )
        setSuccess(
          response.data.changed
            ? "Vehicle updated. Administrator review is required."
            : "No changes detected. Approval preserved."
        )
      } else {
        await http.post("/rental/owner/vehicles/data", payload)
        setSuccess("Vehicle submitted for administrator review.")
      }

      setEditingId(null)
      setForm(emptyForm)
      await load(editingId === null ? 1 : page)
    } catch (err) {
      setError(messageFromError(err))
    } finally {
      setSaving(false)
    }
  }

  const edit = (vehicle: Vehicle) => {
    setEditingId(vehicle.id)
    setForm({
      name: vehicle.name,
      category: "Car",
      description: vehicle.description || "",
      price: String(vehicle.price),
      price_unit: "day",
      location: vehicle.location || "",
      features: (vehicle.features || []).join(", "),
    })
    setError("")
    setSuccess("")
    window.scrollTo({ top: 0, behavior: "smooth" })
  }

  const withdraw = async (vehicle: Vehicle) => {
    if (
      !window.confirm(
        `Withdraw "${vehicle.name}"? It will remain unavailable.`
      )
    ) return

    setSaving(true)
    setError("")
    setSuccess("")
    try {
      await http.delete(`/rental/owner/vehicles/data/${vehicle.id}`)
      setSuccess("Vehicle withdrawn.")
      await load(page)
    } catch (err) {
      setError(messageFromError(err))
    } finally {
      setSaving(false)
    }
  }

  return (
    <AppLayout
      breadcrumbs={[
        { title: "Rental Owner", href: "/rental/owner" },
        { title: "My Vehicles", href: "/rental/owner/vehicles" },
      ]}
    >
      <Head title="My Vehicles - T-Ride" />

      <div className="mx-auto max-w-5xl space-y-6 p-5 md:p-8">
        <nav aria-label="Rental owner navigation" className="flex flex-wrap gap-3 text-sm">
          <a href="/customer" className="rounded-lg border px-4 py-2 hover:bg-muted">
            Customer Dashboard
          </a>
          <a href="/rental/owner" className="rounded-lg border px-4 py-2 hover:bg-muted">
            Owner Profile
          </a>
          <a href="/rental/owner/vehicles" className="rounded-lg border px-4 py-2 font-semibold hover:bg-muted">
            My Vehicles
          </a>
        </nav>
        <div>
          <a
            href="/rental/owner"
            className="text-sm underline"
          >
            Back to owner profile
          </a>
          <h1 className="mt-3 text-3xl font-bold">My Vehicles</h1>
          <p className="mt-2 text-sm text-muted-foreground">
            Submit and manage your vehicles. Listings require
            administrator approval. Rental bookings are disabled.
          </p>
        </div>

        {error && (
          <div role="alert" className="rounded-lg border border-red-500 p-4 text-red-600">
            {error}
          </div>
        )}

        {success && (
          <div role="status" className="rounded-lg border p-4 text-green-600">
            {success}
          </div>
        )}

        {!loading && !ownerApproved && (
          <div className="rounded-xl border p-4">
            Your rental owner profile must be approved before
            submitting or editing vehicles.
          </div>
        )}

        {ownerApproved && (
          <form
            onSubmit={(event) => void submit(event)}
            className="space-y-4 rounded-xl border p-5"
          >
            <h2 className="text-xl font-semibold">
              {editingId === null ? "Add Vehicle" : "Edit Vehicle"}
            </h2>

            <label className="block space-y-1">
              <span>Vehicle name</span>
              <input
                required
                maxLength={255}
                placeholder="Example: Toyota RAV4 2023"
                value={form.name}
                onChange={(event) =>
                  setForm({ ...form, name: event.target.value })
                }
                className="w-full rounded-lg border bg-background p-3"
              />
            </label>

            <label className="block space-y-1">
              <span>Daily price (USD)</span>
              <input
                required
                type="number"
                min="0.01"
                max="9999999999999.99"
                step="0.01"
                value={form.price}
                onChange={(event) =>
                  setForm({ ...form, price: event.target.value })
                }
                className="w-full rounded-lg border bg-background p-3"
              />
            </label>

            <label className="block space-y-1">
              <span>Vehicle location</span>
              <input
                required
                maxLength={255}
                placeholder="Omaha, Nebraska"
                value={form.location}
                onChange={(event) =>
                  setForm({ ...form, location: event.target.value })
                }
                className="w-full rounded-lg border bg-background p-3"
              />
            </label>

            <label className="block space-y-1">
              <span>Description</span>
              <textarea
                rows={4}
                maxLength={10000}
                value={form.description}
                onChange={(event) =>
                  setForm({ ...form, description: event.target.value })
                }
                className="w-full rounded-lg border bg-background p-3"
              />
            </label>

            <label className="block space-y-1">
              <span>Features (comma-separated)</span>
              <input
                placeholder="Automatic, Bluetooth, 5 seats"
                value={form.features}
                onChange={(event) =>
                  setForm({ ...form, features: event.target.value })
                }
                className="w-full rounded-lg border bg-background p-3"
              />
            </label>

            <div className="flex flex-wrap gap-3">
              <button
                type="submit"
                disabled={saving}
                className="rounded-lg bg-primary px-5 py-3 font-semibold text-primary-foreground disabled:opacity-50"
              >
                {saving
                  ? "Saving..."
                  : editingId === null
                    ? "Submit Vehicle"
                    : "Save Changes"}
              </button>

              {editingId !== null && (
                <button
                  type="button"
                  disabled={saving}
                  onClick={() => {
                    setEditingId(null)
                    setForm(emptyForm)
                  }}
                  className="rounded-lg border px-5 py-3"
                >
                  Cancel
                </button>
              )}
            </div>
          </form>
        )}

        <section className="space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-xl font-semibold">Your Listings</h2>
            <button
              type="button"
              onClick={() => void load(page)}
              className="rounded-lg border px-4 py-2"
            >
              Refresh
            </button>
          </div>

          {loading ? (
            <p>Loading vehicles...</p>
          ) : vehicles.length === 0 ? (
            <p className="rounded-xl border p-5 text-muted-foreground">
              No vehicles found.
            </p>
          ) : (
            <div className="grid gap-4 md:grid-cols-2">
              {vehicles.map((vehicle) => (
                <div
                  key={vehicle.id}
                  className="space-y-3 rounded-xl border p-5"
                >
                  <h3 className="text-lg font-semibold">
                    {vehicle.name}
                  </h3>
                  <p className="text-sm">{vehicle.location}</p>
                  <p className="font-semibold">
                    ${Number(vehicle.price).toFixed(2)} / day
                  </p>
                  <p className="text-sm">
                    Review: <strong>{vehicle.approval_status}</strong>
                  </p>
                  <p className="text-sm">
                    Availability: <strong>{vehicle.status}</strong>
                  </p>
                  <div className="flex flex-wrap gap-2">
                    <button
                      type="button"
                      disabled={!ownerApproved || saving}
                      onClick={() => edit(vehicle)}
                      className="rounded-lg border px-4 py-2 disabled:opacity-50"
                    >
                      Edit
                    </button>
                    <button
                      type="button"
                      disabled={!ownerApproved || saving}
                      onClick={() =>
                        setExtrasId(
                          extrasId === vehicle.id ? null : vehicle.id
                        )
                      }
                      className="rounded-lg border px-4 py-2 disabled:opacity-50"
                    >
                      {extrasId === vehicle.id
                        ? "Close Details"
                        : "Details & Photos"}
                    </button>
                    <button
                      type="button"
                      disabled={!ownerApproved || saving}
                      onClick={() =>
                        setCalendarId(
                          calendarId === vehicle.id ? null : vehicle.id
                        )
                      }
                      className="rounded-lg border px-4 py-2 disabled:opacity-50"
                    >
                      {calendarId === vehicle.id
                        ? "Close Calendar"
                        : "Availability Calendar"}
                    </button>
                    <button
                      type="button"
                      disabled={!ownerApproved || saving}
                      onClick={() => void withdraw(vehicle)}
                      className="rounded-lg border px-4 py-2 text-red-600 disabled:opacity-50"
                    >
                      Withdraw
                    </button>
                  </div>
                  {calendarId === vehicle.id && (
                    <VehicleCalendar
                      key={vehicle.id}
                      vehicleId={vehicle.id}
                    />
                  )}
                  {extrasId === vehicle.id && (
                    <VehicleExtras
                      key={vehicle.id}
                      vehicleId={vehicle.id}
                    />
                  )}
                </div>
              ))}
            </div>
          )}

          <div className="flex items-center justify-between">
            <button
              type="button"
              disabled={loading || page <= 1}
              onClick={() => void load(page - 1)}
              className="rounded-lg border px-4 py-2 disabled:opacity-40"
            >
              Previous
            </button>
            <span>Page {page} of {lastPage}</span>
            <button
              type="button"
              disabled={loading || page >= lastPage}
              onClick={() => void load(page + 1)}
              className="rounded-lg border px-4 py-2 disabled:opacity-40"
            >
              Next
            </button>
          </div>
        </section>
      </div>
    </AppLayout>
  )
}
