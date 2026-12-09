import { useEffect, useMemo, useState } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import axios from "@/lib/axios"
import {
  Search,
  UserRound,
  Building2,
  UsersRound,
  Crown,
  Clock,
  CheckCircle2,
  XCircle,
  Eye,
  Loader2,
  Mail,
  Phone,
  MapPin,
  Globe,
  Truck,
} from "lucide-react"

type ApplicationType = "driver" | "vendor" | "business" | "fleet"
type ApplicationStatus = "pending" | "under_review" | "approved" | "rejected"

interface PartnerApplication {
  id: number
  type: ApplicationType
  name: string
  email: string
  phone?: string | null
  company_name?: string | null
  website?: string | null
  city?: string | null
  state?: string | null
  country?: string | null
  fleet_size?: number | null
  message?: string | null
  status: ApplicationStatus
  review_notes?: string | null
  reviewed_at?: string | null
  reviewed_by?: number | null
  created_at: string
  updated_at: string
  current_external_driver?: {
    id: number
    name?: string | null
    phone?: string | null
    email?: string | null

    address?: string | null
    address_line2?: string | null
    city?: string | null
    state?: string | null
    postal_code?: string | null

    vehicle_make?: string | null
    vehicle_model?: string | null
    vehicle_year?: number | string | null
    vehicle_color?: string | null
    license_plate?: string | null
    plate_state?: string | null

    drivers_license_number?: string | null
    drivers_license_state?: string | null
    drivers_license_expiration?: string | null

    insurance_company?: string | null
    insurance_policy_number?: string | null
    insurance_expiration?: string | null

    status?: string | null
    profile_complete?: boolean
    match_type?: 'linked_id' | 'email' | 'phone' | string | null
  } | null

  metadata?: {
    external_driver?: {
      address?: string | null
      address_line2?: string | null
      postal_code?: string | null

      vehicle_make?: string | null
      vehicle_model?: string | null
      vehicle_year?: number | string | null
      vehicle_color?: string | null
      license_plate?: string | null
      plate_state?: string | null

      drivers_license_number?: string | null
      drivers_license_state?: string | null
      drivers_license_expiration?: string | null

      insurance_company?: string | null
      insurance_policy_number?: string | null
      insurance_expiration?: string | null
    } | null

    onboarding?: {
      external_driver_provisioned?: boolean
      external_driver_id?: number | null
      profile_complete?: boolean
      provisioned_at?: string | null
    } | null
  } | null

}

interface Pagination {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

interface Stats {
  total: number
  pending: number
  under_review: number
  approved: number
  rejected: number
  drivers: number
  vendors: number
  business: number
  fleet: number
}

const typeLabels: Record<ApplicationType, string> = {
  driver: "Driver",
  vendor: "Vendor",
  business: "Business",
  fleet: "Fleet",
}

const statusLabels: Record<ApplicationStatus, string> = {
  pending: "Pending",
  under_review: "Under Review",
  approved: "Approved",
  rejected: "Rejected",
}

export default function PartnerApplicationsPage() {
  const [applications, setApplications] = useState<PartnerApplication[]>([])
  const [stats, setStats] = useState<Stats | null>(null)
  const [pagination, setPagination] = useState<Pagination | null>(null)

  const [loading, setLoading] = useState(true)
  const [updating, setUpdating] = useState(false)

  const [search, setSearch] = useState("")
  const [typeFilter, setTypeFilter] = useState<"all" | ApplicationType>("all")
  const [statusFilter, setStatusFilter] = useState<"all" | ApplicationStatus>("all")
  const [page, setPage] = useState(1)

  const [selected, setSelected] = useState<PartnerApplication | null>(null)
  const [reviewNotes, setReviewNotes] = useState("")

  useEffect(() => {
    fetchStats()
  }, [])

  useEffect(() => {
    const timer = setTimeout(() => {
      fetchApplications()
    }, 250)

    return () => clearTimeout(timer)
  }, [page, search, typeFilter, statusFilter])

  const fetchStats = async () => {
    try {
      const response = await axios.get("/admin/partner-applications/stats")
      if (response.data.status) {
        setStats(response.data.data)
      }
    } catch (error) {
      console.error("Failed to load partner application stats:", error)
    }
  }

  const fetchApplications = async () => {
    try {
      setLoading(true)

      const response = await axios.get("/admin/partner-applications", {
        params: {
          page,
          search: search || undefined,
          type: typeFilter,
          status: statusFilter,
        },
      })

      if (response.data.status) {
        const data = response.data.data

        setApplications(data.data)

        setPagination({
          current_page: data.current_page,
          last_page: data.last_page,
          per_page: data.per_page,
          total: data.total,
        })
      }
    } catch (error) {
      console.error("Failed to load partner applications:", error)
    } finally {
      setLoading(false)
    }
  }

  const openApplication = async (
    application: PartnerApplication,
  ) => {
    try {
      const response = await axios.get(
        `/admin/partner-applications/${application.id}`,
      )

      if (!response.data?.status || !response.data?.data) {
        throw new Error(
          "Complete partner application was not returned",
        )
      }

      const fullApplication =
        response.data.data as PartnerApplication

      console.log(
        "[PartnerApplication] OPEN",
        fullApplication.id,
        fullApplication.name,
        fullApplication.current_external_driver,
      )

      setReviewNotes(
        fullApplication.review_notes || "",
      )

      // Open drawer only with the complete record.
      setSelected(fullApplication)
    } catch (error) {
      console.error(
        "Failed to load complete partner application:",
        error,
      )

      alert(
        `Unable to load the complete application for ${application.name}.`,
      )
    }
  }

  const updateStatus = async (status: ApplicationStatus) => {
    if (!selected) return

    if (status === "rejected" && !reviewNotes.trim()) {
      alert("Please add a review note before rejecting this application.")
      return
    }

    const labels: Record<ApplicationStatus, string> = {
      pending: "move this application back to Pending",
      under_review: "mark this application Under Review",
      approved: "Approve this application",
      rejected: "Reject this application",
    }

    if (!window.confirm(`${labels[status]}?`)) {
      return
    }

    try {
      setUpdating(true)

      const response = await axios.patch(
        `/admin/partner-applications/${selected.id}/status`,
        {
          status,
          review_notes: reviewNotes || null,
        }
      )

      if (response.data.status) {
        setSelected(response.data.data)
        setReviewNotes(response.data.data.review_notes || "")

        await Promise.all([
          fetchApplications(),
          fetchStats(),
        ])
      }
    } catch (error) {
      console.error("Failed to update partner application:", error)
      alert("Unable to update this application.")
    } finally {
      setUpdating(false)
    }
  }

  const filteredTitle = useMemo(() => {
    if (typeFilter === "all") return "All Applications"
    return `${typeLabels[typeFilter]} Applications`
  }, [typeFilter])

  return (
    <AdminLayout
      title="Partner Applications"
      description="Review driver, vendor, business and fleet partnership applications."
    >
      <div className="space-y-6">

        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
          <StatCard
            title="Total"
            value={stats?.total ?? 0}
            icon={<UsersRound size={20} />}
          />
          <StatCard
            title="Pending"
            value={stats?.pending ?? 0}
            icon={<Clock size={20} />}
          />
          <StatCard
            title="Under Review"
            value={stats?.under_review ?? 0}
            icon={<Eye size={20} />}
          />
          <StatCard
            title="Approved"
            value={stats?.approved ?? 0}
            icon={<CheckCircle2 size={20} />}
          />
          <StatCard
            title="Rejected"
            value={stats?.rejected ?? 0}
            icon={<XCircle size={20} />}
          />
        </div>

        <div className="rounded-2xl border border-tride-border bg-tride-card p-4 md:p-5">
          <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">

            <div>
              <h2 className="text-lg font-bold text-tride-text">
                {filteredTitle}
              </h2>
              <p className="text-sm text-tride-text-muted">
                {pagination?.total ?? 0} application(s)
              </p>
            </div>

            <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap">

              <div className="relative min-w-[240px]">
                <Search
                  size={17}
                  className="absolute left-3 top-1/2 -translate-y-1/2 text-tride-text-muted"
                />

                <input
                  value={search}
                  onChange={(event) => {
                    setSearch(event.target.value)
                    setPage(1)
                  }}
                  placeholder="Search name, email, company..."
                  className="w-full rounded-xl border border-tride-border bg-tride-dark py-2.5 pl-10 pr-3 text-sm text-tride-text outline-none focus:border-tride-yellow"
                />
              </div>

              <select
                value={typeFilter}
                onChange={(event) => {
                  setTypeFilter(event.target.value as "all" | ApplicationType)
                  setPage(1)
                }}
                className="rounded-xl border border-tride-border bg-tride-dark px-4 py-2.5 text-sm text-tride-text outline-none"
              >
                <option value="all">All Types</option>
                <option value="driver">Driver</option>
                <option value="vendor">Vendor</option>
                <option value="business">Business</option>
                <option value="fleet">Fleet</option>
              </select>

              <select
                value={statusFilter}
                onChange={(event) => {
                  setStatusFilter(event.target.value as "all" | ApplicationStatus)
                  setPage(1)
                }}
                className="rounded-xl border border-tride-border bg-tride-dark px-4 py-2.5 text-sm text-tride-text outline-none"
              >
                <option value="all">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="under_review">Under Review</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
              </select>

            </div>
          </div>
        </div>

        <div className="overflow-hidden rounded-2xl border border-tride-border bg-tride-card">

          {loading ? (
            <div className="flex min-h-[320px] items-center justify-center">
              <Loader2 className="h-8 w-8 animate-spin text-tride-yellow" />
            </div>
          ) : applications.length === 0 ? (
            <div className="p-12 text-center text-tride-text-muted">
              No partner applications found.
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[900px]">
                <thead className="border-b border-tride-border bg-tride-hover/30">
                  <tr className="text-left text-xs uppercase tracking-wide text-tride-text-muted">
                    <th className="px-5 py-4">Applicant</th>
                    <th className="px-5 py-4">Type</th>
                    <th className="px-5 py-4">Location</th>
                    <th className="px-5 py-4">Submitted</th>
                    <th className="px-5 py-4">Status</th>
                    <th className="px-5 py-4 text-right">Action</th>
                  </tr>
                </thead>

                <tbody>
                  {applications.map((application) => (
                    <tr
                      key={application.id}
                      className="border-b border-tride-border/70 last:border-b-0 hover:bg-tride-hover/30"
                    >
                      <td className="px-5 py-4">
                        <div className="font-semibold text-tride-text">
                          {application.name}
                        </div>
                        <div className="mt-1 text-xs text-tride-text-muted">
                          {application.email}
                        </div>
                        {application.company_name && (
                          <div className="mt-1 text-xs text-tride-text-muted">
                            {application.company_name}
                          </div>
                        )}
                      </td>

                      <td className="px-5 py-4">
                        <TypeBadge type={application.type} />
                      </td>

                      <td className="px-5 py-4 text-sm text-tride-text-muted">
                        {[application.city, application.state]
                          .filter(Boolean)
                          .join(", ") || "—"}
                      </td>

                      <td className="px-5 py-4 text-sm text-tride-text-muted">
                        {new Date(application.created_at).toLocaleDateString()}
                      </td>

                      <td className="px-5 py-4">
                        <StatusBadge status={application.status} />
                      </td>

                      <td className="px-5 py-4 text-right">
                        <button
                          onClick={() => openApplication(application)}
                          className="inline-flex items-center gap-2 rounded-xl border border-tride-border px-3 py-2 text-sm font-semibold text-tride-text transition hover:border-tride-yellow hover:text-tride-yellow"
                        >
                          <Eye size={16} />
                          Review
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {pagination && pagination.last_page > 1 && (
            <div className="flex items-center justify-between border-t border-tride-border px-5 py-4">
              <span className="text-sm text-tride-text-muted">
                Page {pagination.current_page} of {pagination.last_page}
              </span>

              <div className="flex gap-2">
                <button
                  disabled={page <= 1}
                  onClick={() => setPage((current) => Math.max(1, current - 1))}
                  className="rounded-lg border border-tride-border px-3 py-2 text-sm text-tride-text disabled:opacity-40"
                >
                  Previous
                </button>

                <button
                  disabled={page >= pagination.last_page}
                  onClick={() =>
                    setPage((current) =>
                      Math.min(pagination.last_page, current + 1)
                    )
                  }
                  className="rounded-lg border border-tride-border px-3 py-2 text-sm text-tride-text disabled:opacity-40"
                >
                  Next
                </button>
              </div>
            </div>
          )}

        </div>
      </div>

      {selected && (
        <div className="fixed inset-0 z-[100] flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
          <div className="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-3xl border border-tride-border bg-tride-card shadow-2xl">

            <div className="flex items-start justify-between border-b border-tride-border p-6">
              <div>
                <div className="flex flex-wrap items-center gap-3">
                  <h2 className="text-2xl font-black text-tride-text">
                    {selected.name}
                  </h2>

                  <TypeBadge type={selected.type} />
                  <StatusBadge status={selected.status} />
                </div>

                <p className="mt-2 text-sm text-tride-text-muted">
                  Application #{selected.id}
                </p>
              </div>

              <button
                onClick={() => setSelected(null)}
                className="rounded-xl p-2 text-tride-text-muted hover:bg-tride-hover hover:text-tride-text"
              >
                <XCircle size={22} />
              </button>
            </div>

            <div className="space-y-6 p-6">

              <div className="grid gap-4 sm:grid-cols-2">
                <InfoItem icon={<Mail />} label="Email" value={selected.email} />
                <InfoItem icon={<Phone />} label="Phone" value={selected.phone} />

                <InfoItem
                  icon={<MapPin />}
                  label="Location"
                  value={[
                    selected.city,
                    selected.state,
                    selected.country,
                  ]
                    .filter(Boolean)
                    .join(", ")}
                />

                <InfoItem
                  icon={<Building2 />}
                  label="Company"
                  value={selected.company_name}
                />

                {selected.website && (
                  <InfoItem
                    icon={<Globe />}
                    label="Website"
                    value={selected.website}
                  />
                )}

                {selected.type === "fleet" && (
                  <InfoItem
                    icon={<Truck />}
                    label="Fleet Size"
                    value={
                      selected.fleet_size
                        ? String(selected.fleet_size)
                        : null
                    }
                  />
                )}
              </div>

              {selected.type === 'driver' &&
              (selected.current_external_driver ||
                selected.metadata?.external_driver) && (() => {
                const driver =
                  selected.current_external_driver ||
                  selected.metadata!.external_driver!

                const maskValue = (
                  value?: string | null,
                ) => {
                  if (!value) return '—'

                  const clean = String(value)
                  if (clean.length <= 4) return clean

                  return `••••${clean.slice(-4)}`
                }

                const displayDate = (
                  value?: string | null,
                ) => {
                  if (!value) return '—'

                  const datePart =
                    String(value).split('T')[0].split(' ')[0]

                  return datePart || '—'
                }

                const Detail = ({
                  label,
                  value,
                }: {
                  label: string
                  value?: React.ReactNode
                }) => (
                  <div className="rounded-2xl border border-gray-200 bg-gray-50 p-4">
                    <div className="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">
                      {label}
                    </div>
                    <div className="font-semibold text-gray-900">
                      {value || '—'}
                    </div>
                  </div>
                )

                return (
                  <div className="mb-7 space-y-5">
                    <div>
                      <div className="mb-3 flex items-center justify-between">
                        <h3 className="text-sm font-semibold uppercase tracking-wide text-gray-600">
                          Driver Details
                        </h3>

                        {(selected.current_external_driver
                          ?.profile_complete ||
                          selected.metadata?.onboarding
                            ?.profile_complete) && (
                          <span className="rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-700">
                            Profile Complete
                          </span>
                        )}
                      </div>

                      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <Detail
                          label="Vehicle"
                          value={[
                            driver.vehicle_year,
                            driver.vehicle_make,
                            driver.vehicle_model,
                          ]
                            .filter(Boolean)
                            .join(' ')}
                        />

                        <Detail
                          label="Color"
                          value={driver.vehicle_color}
                        />

                        <Detail
                          label="License Plate"
                          value={driver.license_plate}
                        />

                        <Detail
                          label="Plate State"
                          value={driver.plate_state}
                        />
                      </div>
                    </div>

                    <div>
                      <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-600">
                        Driver License
                      </h3>

                      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <Detail
                          label="License Number"
                          value={maskValue(
                            driver.drivers_license_number,
                          )}
                        />

                        <Detail
                          label="State"
                          value={
                            driver.drivers_license_state
                          }
                        />

                        <Detail
                          label="Expiration"
                          value={displayDate(
                            driver.drivers_license_expiration,
                          )}
                        />
                      </div>
                    </div>

                    <div>
                      <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-600">
                        Insurance
                      </h3>

                      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <Detail
                          label="Company"
                          value={driver.insurance_company}
                        />

                        <Detail
                          label="Policy Number"
                          value={maskValue(
                            driver.insurance_policy_number,
                          )}
                        />

                        <Detail
                          label="Expiration"
                          value={displayDate(
                            driver.insurance_expiration,
                          )}
                        />
                      </div>
                    </div>

                    <div>
                      <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-600">
                        Driver Address
                      </h3>

                      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <Detail
                          label="Street Address"
                          value={driver.address}
                        />

                        <Detail
                          label="Address Line 2"
                          value={driver.address_line2}
                        />

                        <Detail
                          label="Postal Code"
                          value={driver.postal_code}
                        />

                        <Detail
                          label="External Driver ID"
                          value={
                            selected.current_external_driver?.id
                              ? `#${selected.current_external_driver.id}`
                              : selected.metadata?.onboarding
                                    ?.external_driver_id
                                ? `#${selected.metadata.onboarding.external_driver_id}`
                                : '—'
                          }
                        />
                      </div>
                    </div>
                  </div>
                )
              })()}

{selected.message && (
  <div>
    <div className="mb-2 text-xs font-bold uppercase tracking-wide text-tride-text-muted">
      Applicant Message
                  </div>

                  <div className="rounded-2xl border border-tride-border bg-tride-dark p-4 text-sm leading-6 text-tride-text">
                    {selected.message}
                  </div>
                </div>
              )}

              <div>
                <label className="mb-2 block text-sm font-bold text-tride-text">
                  Admin Review Notes
                </label>

                <textarea
                  rows={5}
                  value={reviewNotes}
                  onChange={(event) => setReviewNotes(event.target.value)}
                  placeholder="Add internal review notes..."
                  className="w-full rounded-2xl border border-tride-border bg-tride-dark p-4 text-sm text-tride-text outline-none focus:border-tride-yellow"
                />
              </div>

              <div className="flex flex-col gap-3 border-t border-tride-border pt-5 sm:flex-row sm:flex-wrap">

                <button
                  disabled={updating}
                  onClick={() => updateStatus("under_review")}
                  className="inline-flex items-center justify-center gap-2 rounded-xl border border-blue-500/30 bg-blue-500/10 px-4 py-3 font-semibold text-blue-400 transition hover:bg-blue-500/20 disabled:opacity-50"
                >
                  <Eye size={18} />
                  Under Review
                </button>

                <button
                  disabled={updating}
                  onClick={() => updateStatus("approved")}
                  className="inline-flex items-center justify-center gap-2 rounded-xl bg-green-500 px-4 py-3 font-semibold text-white transition hover:bg-green-600 disabled:opacity-50"
                >
                  <CheckCircle2 size={18} />
                  Approve
                </button>

                <button
                  disabled={updating}
                  onClick={() => updateStatus("rejected")}
                  className="inline-flex items-center justify-center gap-2 rounded-xl bg-red-500 px-4 py-3 font-semibold text-white transition hover:bg-red-600 disabled:opacity-50"
                >
                  <XCircle size={18} />
                  Reject
                </button>

                {updating && (
                  <div className="flex items-center gap-2 px-3 text-sm text-tride-text-muted">
                    <Loader2 size={17} className="animate-spin" />
                    Updating...
                  </div>
                )}
              </div>

            </div>
          </div>
        </div>
      )}
    </AdminLayout>
  )
}

function StatCard({
  title,
  value,
  icon,
}: {
  title: string
  value: number
  icon: React.ReactNode
}) {
  return (
    <div className="rounded-2xl border border-tride-border bg-tride-card p-5">
      <div className="flex items-center justify-between">
        <div>
          <div className="text-sm text-tride-text-muted">{title}</div>
          <div className="mt-2 text-3xl font-black text-tride-text">
            {value}
          </div>
        </div>

        <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-tride-yellow/10 text-tride-yellow">
          {icon}
        </div>
      </div>
    </div>
  )
}

function TypeBadge({ type }: { type: ApplicationType }) {
  const icons: Record<ApplicationType, React.ReactNode> = {
    driver: <UserRound size={14} />,
    vendor: <Building2 size={14} />,
    business: <UsersRound size={14} />,
    fleet: <Crown size={14} />,
  }

  return (
    <span className="inline-flex items-center gap-1.5 rounded-full border border-tride-border bg-tride-dark px-2.5 py-1 text-xs font-bold text-tride-text">
      {icons[type]}
      {typeLabels[type]}
    </span>
  )
}

function StatusBadge({ status }: { status: ApplicationStatus }) {
  const classes: Record<ApplicationStatus, string> = {
    pending: "border-amber-500/30 bg-amber-500/10 text-amber-400",
    under_review: "border-blue-500/30 bg-blue-500/10 text-blue-400",
    approved: "border-green-500/30 bg-green-500/10 text-green-400",
    rejected: "border-red-500/30 bg-red-500/10 text-red-400",
  }

  return (
    <span
      className={`inline-flex rounded-full border px-2.5 py-1 text-xs font-bold ${classes[status]}`}
    >
      {statusLabels[status]}
    </span>
  )
}

function InfoItem({
  icon,
  label,
  value,
}: {
  icon: React.ReactNode
  label: string
  value?: string | null
}) {
  return (
    <div className="rounded-2xl border border-tride-border bg-tride-dark p-4">
      <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-tride-text-muted">
        <span className="text-tride-yellow">
          {icon}
        </span>
        {label}
      </div>

      <div className="mt-2 break-words text-sm font-semibold text-tride-text">
        {value || "—"}
      </div>
    </div>
  )
}
