import { Head } from "@inertiajs/react"
import AppLayout from "@/layouts/app-layout"
import axios from "axios"

const ownerHttp = axios.create({
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: "XSRF-TOKEN",
  xsrfHeaderName: "X-XSRF-TOKEN",
  headers: {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  },
})
import { useEffect, useState } from "react"

type VerificationStatus = "pending" | "approved" | "rejected"

interface OwnerProfile {
  id: number
  business_name: string | null
  phone: string
  city: string
  state: string
  verification_status: VerificationStatus
}

interface ApiResponse {
  status: boolean
  message?: string
  data: OwnerProfile | null
}

const initialForm = {
  business_name: "",
  phone: "",
  city: "",
  state: "",
}

export default function RentalOwnerPage() {
  const [profile, setProfile] = useState<OwnerProfile | null>(null)
  const [form, setForm] = useState(initialForm)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState("")
  const [success, setSuccess] = useState("")
  const [apiUnauthorized, setApiUnauthorized] = useState(false)

  useEffect(() => {
    let active = true

    async function loadProfile() {
      try {
        const response = await ownerHttp.get<ApiResponse>(
          "/rental/owner/profile"
        )

        if (!active) return

        const existing = response.data.data
        setProfile(existing)

        if (existing) {
          setForm({
            business_name: existing.business_name || "",
            phone: existing.phone || "",
            city: existing.city || "",
            state: existing.state || "",
          })
        }
      } catch (err: unknown) {
        if (!active) return

        const e = err as {
          response?: { status?: number; data?: { message?: string } }
        }

        if (e.response?.status === 401) {
          setApiUnauthorized(true)
          setError(
            "Your web session is active, but your API session is not authenticated. Please sign in through the supported T-Ride account flow."
          )
        } else {
          setError(
            e.response?.data?.message ||
              "Unable to load your rental owner profile."
          )
        }
      } finally {
        if (active) setLoading(false)
      }
    }

    void loadProfile()

    return () => {
      active = false
    }
  }, [])

  const save = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (saving || apiUnauthorized) return

    setSaving(true)
    setError("")
    setSuccess("")

    try {
      const response = profile
        ? await ownerHttp.patch<ApiResponse>(
            "/rental/owner/profile",
            form
          )
        : await ownerHttp.post<ApiResponse>(
            "/rental/owner/profile",
            form
          )

      const updated = response.data.data

      if (updated) {
        setProfile(updated)
        setForm({
          business_name: updated.business_name || "",
          phone: updated.phone || "",
          city: updated.city || "",
          state: updated.state || "",
        })
      }

      setSuccess(
        profile
          ? "Your owner profile has been updated and is subject to review."
          : "Your application has been submitted for review."
      )
    } catch (err: unknown) {
      const e = err as {
        response?: {
          status?: number
          data?: {
            message?: string
            errors?: Record<string, string[]>
          }
        }
      }

      if (e.response?.status === 401) {
        setApiUnauthorized(true)
        setError("API authentication required. Please sign in again.")
      } else {
        const errors = e.response?.data?.errors
        const firstValidationError = errors
          ? Object.values(errors).flat()[0]
          : null

        setError(
          firstValidationError ||
            e.response?.data?.message ||
            "Unable to save your application."
        )
      }
    } finally {
      setSaving(false)
    }
  }

  const fields = [
    { key: "business_name", label: "Business name (optional)" },
    { key: "phone", label: "Phone number" },
    { key: "city", label: "City" },
    { key: "state", label: "State" },
  ] as const

  return (
    <AppLayout
      breadcrumbs={[
        { title: "Rental Owner", href: "/rental/owner" },
      ]}
    >
      <Head title="Become a Rental Owner" />

      <div className="mx-auto max-w-3xl space-y-6 p-5 md:p-8">
        <nav aria-label="Rental owner navigation" className="flex flex-wrap gap-3 text-sm">
          <a href="/customer" className="rounded-lg border px-4 py-2 hover:bg-muted">
            Customer Dashboard
          </a>
          <a href="/rental/owner" className="rounded-lg border px-4 py-2 font-semibold hover:bg-muted">
            Owner Profile
          </a>
          <a href="/rental/owner/vehicles" className="rounded-lg border px-4 py-2 hover:bg-muted">
            My Vehicles
          </a>
        </nav>
        <div>
          <h1 className="text-3xl font-bold">
            Become a Rental Owner
          </h1>
          <p className="mt-2 text-sm text-muted-foreground">
            Register to list vehicles on the T-Ride Rental Marketplace.
            All applications require administrator review.
          </p>
        </div>

        {profile && (
          <div className="rounded-xl border p-4">
            <p className="text-sm text-muted-foreground">
              Verification status
            </p>
            <p className="mt-1 font-semibold capitalize">
              {profile.verification_status}
            </p>
            {profile.verification_status === "approved" && (
              <p className="mt-2 text-sm text-amber-500">
                Updating your details may require another review.
              </p>
            )}
          </div>
        )}

        {error && (
          <div role="alert" className="rounded-lg border border-red-600 p-3 text-red-500">
            {error}
          </div>
        )}

        {success && (
          <div role="status" className="rounded-lg border border-green-600 p-3 text-green-500">
            {success}
          </div>
        )}

        {loading ? (
          <p>Loading your profile...</p>
        ) : (
          <form
            onSubmit={(event) => void save(event)}
            className="space-y-5 rounded-xl border p-5"
          >
            {fields.map((field) => (
              <label key={field.key} className="block space-y-2">
                <span className="text-sm font-medium">
                  {field.label}
                </span>
                <input
                  type="text"
                  value={form[field.key]}
                  onChange={(event) =>
                    setForm((previous) => ({
                      ...previous,
                      [field.key]: event.target.value,
                    }))
                  }
                  maxLength={field.key === "phone" ? 30 : 255}
                  required={field.key !== "business_name"}
                  disabled={saving || apiUnauthorized}
                  className="w-full rounded-lg border bg-background px-3 py-2"
                />
              </label>
            ))}

            <button
              type="submit"
              disabled={saving || apiUnauthorized}
              className="rounded-lg bg-primary px-5 py-2.5 font-semibold text-primary-foreground disabled:opacity-50"
            >
              {saving
                ? "Saving..."
                : profile
                  ? "Update application"
                  : "Submit application"}
            </button>
          </form>
        )}

        {profile?.verification_status === "approved" && (
          <div className="rounded-xl border p-4">
            <h2 className="text-lg font-semibold">My Vehicles</h2>
            <p className="mt-1 text-sm text-muted-foreground">
              Add vehicles and manage your rental listings.
            </p>
            <a
              href="/rental/owner/vehicles"
              className="mt-3 inline-block rounded-lg bg-primary px-5 py-2.5 font-semibold text-primary-foreground"
            >
              Manage My Vehicles
            </a>
          </div>
        )}

        <div className="rounded-xl border p-4 text-sm text-muted-foreground">
          Vehicle listings require owner verification and separate
          administrator approval. Rental bookings are not yet available.
        </div>
      </div>
    </AppLayout>
  )
}
