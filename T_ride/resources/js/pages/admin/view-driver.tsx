import { useEffect, useState } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import { ArrowLeft, User, Phone, Mail, Car, Star, FileText, CheckCircle, XCircle, ShieldCheck, AlertTriangle, RefreshCw, CreditCard , KeyRound } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Link } from "@inertiajs/react"
import axios from "@/lib/axios"

interface DriverData {
    id: number
    driver_id: string
    name: string
    // Since API might not return user details nested yet, we handle optional
    user?: {
        email: string
        phone_number: string
    }
    type?: {
        type_name: string
    }
    status: string
    account_status?: string
    image?: string
    vehicle_model: string
    trips: number
    rating: number
    documents: string[]
    cnic?: string
    license_number?: string
    background_check_status?: string
    background_report_key?: string
    admin_override?: boolean
    created_at: string
    eligible_products?: string[]
}

export default function ViewDriver({ id }: { id: number }) {
    const [driver, setDriver] = useState<DriverData | null>(null)
    const [loading, setLoading] = useState(true)
    const [showPasswordReset, setShowPasswordReset] = useState(false)
    const [temporaryPassword, setTemporaryPassword] = useState("")
    const [confirmTemporaryPassword, setConfirmTemporaryPassword] = useState("")
    const [resettingPassword, setResettingPassword] = useState(false)

    const [selectedServices, setSelectedServices] = useState<string[]>([])
    const [savingServices, setSavingServices] = useState(false)

    const serviceOptions = ["T-Go", "T-Comfort", "T-XL", "T-Elite", "Courier", "Delivery", "Rental"]

    useEffect(() => {
        const fetchDriver = async () => {
            try {
                const res = await axios.get(`/admin/drivers/${id}`)
                if (res.data.success) {
                    setDriver(res.data.data)
                    setSelectedServices(res.data.data.eligible_products || [])
                }
            } catch (error) {
                console.error("Failed to fetch driver:", error)
            } finally {
                setLoading(false)
            }
        }
        fetchDriver()
    }, [id])

    const toggleService = (service: string) => {
        setSelectedServices(prev =>
            prev.includes(service)
                ? prev.filter(item => item !== service)
                : [...prev, service]
        )
    }

    const saveServices = async () => {
        if (!driver) return

        setSavingServices(true)
        try {
            const res = await axios.put(`/admin/drivers/${driver.id}`, {
                eligible_products: selectedServices,
            })

            if (res.data.success) {
                setDriver(prev => prev ? ({ ...prev, eligible_products: selectedServices }) : null)
                alert("Driver services updated successfully.")
            } else {
                alert(res.data.message || "Failed to update driver services.")
            }
        } catch (e) {
            console.error(e)
            alert("Failed to update driver services.")
        } finally {
            setSavingServices(false)
        }
    }

    const handleTemporaryPasswordReset = async () => {
        if (!driver) return

        if (temporaryPassword.length < 8) {
            alert("Temporary password must be at least 8 characters.")
            return
        }

        if (temporaryPassword !== confirmTemporaryPassword) {
            alert("Passwords do not match.")
            return
        }

        try {
            setResettingPassword(true)

            const res = await axios.post(
                `/admin/drivers/${driver.id}/temporary-password`,
                {
                    password: temporaryPassword,
                    password_confirmation: confirmTemporaryPassword,
                }
            )

            if (res.data.status || res.data.success) {
                alert(
                    res.data.message ||
                    "Temporary password set successfully. The account must create a new password at next login."
                )
                setTemporaryPassword("")
                setConfirmTemporaryPassword("")
                setShowPasswordReset(false)
            } else {
                alert(res.data.message || "Failed to reset password.")
            }
        } catch (error: any) {
            console.error("Password reset failed:", error)
            alert(
                error?.response?.data?.message ||
                "Failed to reset password."
            )
        } finally {
            setResettingPassword(false)
        }
    }

    if (loading) {
        return (
            <AdminLayout title="Driver Details" description="Loading...">
                <div className="flex items-center justify-center h-64">
                    <div className="animate-spin h-8 w-8 border-4 border-tride-yellow border-t-transparent rounded-full"></div>
                </div>
            </AdminLayout>
        )
    }

    if (!driver) {
         return (
            <AdminLayout title="Driver Details" description="Not found">
                <div className="text-center text-white/50 py-12">Driver not found</div>
            </AdminLayout>
        )
    }

    return (
        <AdminLayout
            title="Driver Profile"
            description={`Details for ${driver.driver_id}`}
            actions={
                <div className="w-full sm:w-auto">
                    <Link href="/admin/drivers" className="w-full sm:w-auto">
                        <Button variant="secondary" className="w-full sm:w-auto justify-center">
                            <ArrowLeft size={16} className="mr-2" />
                            Back to Drivers
                        </Button>
                    </Link>
                </div>
            }
        >
            <div className="mb-6 bg-tride-card border border-tride-border rounded-2xl p-5">
                <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-2">
                            <KeyRound size={18} className="text-tride-yellow" />
                            <h3 className="font-bold text-tride-text">
                                Administrative Password Reset
                            </h3>
                        </div>
                        <p className="text-sm text-tride-text-muted mt-1">
                            Set a temporary password. Existing sessions will be invalidated and a new password will be required at the next login.
                        </p>
                    </div>

                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => setShowPasswordReset(prev => !prev)}
                    >
                        <KeyRound size={15} className="mr-2" />
                        {showPasswordReset ? "Cancel Reset" : "Reset Password"}
                    </Button>
                </div>

                {showPasswordReset && (
                    <div className="mt-5 pt-5 border-t border-tride-border">
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label className="block text-xs font-semibold text-tride-text-muted mb-2">
                                    Temporary Password
                                </label>
                                <input
                                    type="password"
                                    autoComplete="new-password"
                                    value={temporaryPassword}
                                    onChange={(e) => setTemporaryPassword(e.target.value)}
                                    className="w-full px-4 py-3 rounded-xl bg-tride-hover border border-tride-border text-tride-text outline-none focus:border-tride-yellow"
                                    placeholder="Minimum 8 characters"
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-tride-text-muted mb-2">
                                    Confirm Temporary Password
                                </label>
                                <input
                                    type="password"
                                    autoComplete="new-password"
                                    value={confirmTemporaryPassword}
                                    onChange={(e) => setConfirmTemporaryPassword(e.target.value)}
                                    className="w-full px-4 py-3 rounded-xl bg-tride-hover border border-tride-border text-tride-text outline-none focus:border-tride-yellow"
                                    placeholder="Re-enter temporary password"
                                />
                            </div>
                        </div>

                        <div className="mt-4 flex items-center justify-end">
                            <Button
                                type="button"
                                disabled={
                                    resettingPassword ||
                                    temporaryPassword.length < 8 ||
                                    temporaryPassword !== confirmTemporaryPassword
                                }
                                onClick={handleTemporaryPasswordReset}
                            >
                                <KeyRound size={15} className="mr-2" />
                                {resettingPassword
                                    ? "Resetting..."
                                    : "Set Temporary Password"}
                            </Button>
                        </div>
                    </div>
                )}
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {/* Profile Card */}
                <div className="bg-tride-card border border-tride-border rounded-3xl p-6 lg:col-span-1 h-fit">
                    <div className="flex flex-col items-center text-center">
                        <div className="w-24 h-24 rounded-full bg-tride-hover flex items-center justify-center text-3xl font-bold mb-4 overflow-hidden outline outline-4 outline-tride-hover text-tride-text-muted">
                            {driver.image ? (
                                <img src={`/storage/${driver.image}`} alt={driver.name} className="w-full h-full object-cover" />
                            ) : (
                                <div className="flex items-center justify-center w-full h-full bg-tride-hover text-tride-text-muted">
                                    <span className="text-2xl">{driver.name.charAt(0)}</span>
                                </div>
                            )}
                        </div>
                        <h2 className="text-2xl font-bold text-tride-text mb-1">{driver.name}</h2>
                        <p className="text-tride-text-muted text-sm mb-4">{driver.driver_id}</p>
                        
                        <div className="flex flex-wrap justify-center gap-2 mb-6">
                             <span className={`px-4 py-1.5 rounded-full text-xs font-bold border uppercase tracking-wider ${
                                driver.status === 'Active' ? 'bg-green-500/20 text-green-400 border-green-500/20' : 
                                'bg-tride-hover text-tride-text-muted border-tride-border'
                            }`}>
                                {driver.status}
                            </span>
                             {driver.background_check_status && (
                                <span className={`px-4 py-1.5 rounded-full text-xs font-bold border uppercase tracking-wider flex items-center gap-1 ${
                                    driver.background_check_status === 'verified' ? 'bg-emerald-500/20 text-emerald-400 border-emerald-500/20' :
                                    driver.background_check_status === 'failed' ? 'bg-red-500/20 text-red-400 border-red-500/20' :
                                    'bg-amber-500/20 text-amber-400 border-amber-500/20'
                                }`}>
                                   <ShieldCheck size={12} /> {driver.background_check_status.replace(/_/g, ' ')}
                                </span>
                             )}

                             {driver.account_status && (
                                <span className={`px-4 py-1.5 rounded-full text-xs font-bold border uppercase tracking-wider ${
                                    driver.account_status === 'approved'
                                        ? 'bg-emerald-500/20 text-emerald-400 border-emerald-500/20'
                                        : driver.account_status === 'rejected'
                                            ? 'bg-red-500/20 text-red-400 border-red-500/20'
                                            : 'bg-amber-500/20 text-amber-400 border-amber-500/20'
                                }`}>
                                    {driver.account_status}
                                </span>
                             )}

                             {driver.admin_override && (
                                <span className="px-4 py-1.5 rounded-full text-xs font-bold border uppercase tracking-wider flex items-center gap-1 bg-blue-500/20 text-blue-400 border-blue-500/20">
                                   <AlertTriangle size={12} />
                                   ADMIN OVERRIDE ACTIVE
                                </span>
                             )}
                        </div>

                        <div className="w-full space-y-3">
                            {driver.user && (
                                <>
                                    <InfoRow icon={<Mail size={16} />} label="Email" value={driver.user.email} />
                                    <InfoRow icon={<Phone size={16} />} label="Phone" value={driver.user.phone_number} />
                                </>
                            )}
                            <InfoRow icon={<Car size={16} />} label="Vehicle" value={driver.vehicle_model} />
                            <InfoRow icon={<FileText size={16} />} label="Type" value={driver.type?.type_name || 'N/A'} />

                            <div className="pt-3 border-t border-tride-border">
                                <div className="flex items-center justify-between gap-3 mb-3">
                                    <p className="text-xs uppercase tracking-wider text-tride-text-muted font-semibold">
                                        Eligible Services
                                    </p>
                                    <span className="text-[11px] text-tride-text-muted">
                                        {selectedServices.length} selected
                                    </span>
                                </div>

                                <div className="grid grid-cols-2 gap-2">
                                    {serviceOptions.map((service) => {
                                        const checked = selectedServices.includes(service)

                                        return (
                                            <button
                                                key={service}
                                                type="button"
                                                onClick={() => toggleService(service)}
                                                className={`px-3 py-2 rounded-xl text-xs font-bold border transition-colors text-left ${
                                                    checked
                                                        ? "bg-emerald-500/10 text-emerald-400 border-emerald-500/30"
                                                        : "bg-tride-hover text-tride-text-muted border-tride-border hover:border-tride-yellow/50"
                                                }`}
                                            >
                                                {checked ? "✓ " : "+ "}
                                                {service}
                                            </button>
                                        )
                                    })}
                                </div>

                                <Button
                                    className="w-full justify-center mt-3"
                                    disabled={savingServices}
                                    onClick={saveServices}
                                >
                                    {savingServices ? "Saving..." : "Save Services"}
                                </Button>
                            </div>
                            
                            {/* Identity Fields */}
                            {driver.cnic && (
                                <InfoRow icon={<CreditCard size={16} />} label="CNIC" value={driver.cnic.replace(/(\d{5})(\d{7})(\d)/, '$1-$2-$3')} />
                            )}
                            {driver.license_number && (
                                <InfoRow icon={<FileText size={16} />} label="License" value={driver.license_number} />
                            )}
                        </div>
                        
                        {driver.background_report_key && (
                            <div className="mt-6 w-full pt-4 border-t border-tride-border">
                                <Button 
                                    variant="outline" 
                                    className="w-full justify-center text-xs h-8"
                                    onClick={async () => {
                                        setLoading(true)
                                        try {
                                            const res = await axios.get(`/admin/drivers/${driver.id}/background-check`)
                                            if (res.data.success) {
                                                setDriver(prev => prev ? ({ ...prev, background_check_status: res.data.data.status }) : null)
                                                alert("Status refreshed: " + res.data.data.status)
                                            }
                                        } catch (e) {
                                            console.error(e)
                                            alert("Failed to refresh status")
                                        } finally {
                                            setLoading(false)
                                        }
                                    }}
                                >
                                    <RefreshCw size={12} className="mr-2" /> Refresh Background Status
                                </Button>
                            </div>
                        )}

                        <div className="mt-4 w-full">
                            <Button
                                variant={driver.admin_override ? "destructive" : "default"}
                                className="w-full justify-center"
                                onClick={async () => {
                                    try {
                                        const res = await axios.post(
                                            `/admin/trust-compliance/toggle-admin-override/${driver.id}`
                                        )

                                        if (res.data.status) {
                                            setDriver(prev =>
                                                prev ? ({
                                                    ...prev,
                                                    admin_override: res.data.data.admin_override,
                                                    status: res.data.data.driver_status,
                                                    account_status: res.data.data.account_status,
                                                }) : null
                                            )

                                            alert(res.data.message)
                                        }
                                    } catch (e) {
                                        console.error(e)
                                        alert("Failed to toggle admin override")
                                    }
                                }}
                            >
                                <AlertTriangle size={14} className="mr-2" />
                                {driver.admin_override
                                    ? 'Disable Admin Override'
                                    : 'Enable Admin Override'}
                            </Button>
                        </div>
                    </div>
                </div>

                {/* Main Content */}
                <div className="lg:col-span-2 space-y-6">
                    {/* Stats Grid */}
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <StatBox label="Total Trips" value={driver.trips.toString()} icon={<Car size={20} />} color="text-tride-yellow" bg="bg-yellow-500/10" />
                        <StatBox label="Rating" value={Number(driver.rating).toFixed(1)} icon={<Star size={20} />} color="text-yellow-400" bg="bg-yellow-400/10" />
                        <StatBox label="Documents" value={driver.documents?.length ? "Verified" : "Pending"} icon={<FileText size={20} />} color={driver.documents?.length ? "text-green-400" : "text-red-400"} bg={driver.documents?.length ? "bg-green-500/10" : "bg-red-500/10"} />
                    </div>

                    {/* Documents Section */}
                    <div className="bg-tride-card border border-tride-border rounded-3xl p-6">
                         <h3 className="text-lg font-bold mb-4 flex items-center gap-2 text-tride-text">
                             <FileText size={18} className="text-tride-text-muted" />
                             Documents & Licenses
                        </h3>
                        {driver.documents && Object.keys(driver.documents).length > 0 ? (
                            <div className="space-y-3">
                                {Object.entries(driver.documents).map(([key, doc], idx) => (
                                    <div key={idx} className="flex items-center justify-between p-4 bg-tride-hover rounded-xl border border-tride-border hover:border-tride-yellow/50 transition-colors">
                                        <div className="flex items-center gap-3">
                                            <div className="w-10 h-10 rounded-lg bg-blue-500/20 text-blue-400 flex items-center justify-center">
                                                <FileText size={20} />
                                            </div>
                                            <div>
                                                <p className="font-medium text-tride-text text-sm">{key.replace(/_/g, " ").replace(/\b\w/g, l => l.toUpperCase())}</p>
                                                <p className="text-xs text-tride-text-muted">Verified</p>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
    <a
        href={`/storage/${String(doc)}`}
        target="_blank"
        className="px-3 py-1 bg-blue-500/10 text-blue-400 text-xs rounded-lg border border-blue-500/20 font-medium"
    >
        View
    </a>

    <div className="px-3 py-1 bg-green-500/10 text-green-400 text-xs rounded-lg border border-green-500/20 font-medium">
        Valid
    </div>
</div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                             <div className="text-center py-8 text-tride-text-muted border border-dashed border-tride-border rounded-xl bg-tride-hover">
                                <XCircle size={32} className="mx-auto mb-2 opacity-50 text-red-400" />
                                No documents submitted.
                            </div>
                        )}

                        <div className="mt-4 w-full">
                            <Button
                                variant={driver.admin_override ? "destructive" : "default"}
                                className="w-full justify-center"
                                onClick={async () => {
                                    try {
                                        const res = await axios.post(
                                            `/admin/trust-compliance/toggle-admin-override/${driver.id}`
                                        )

                                        if (res.data.status) {
                                            setDriver(prev =>
                                                prev ? ({
                                                    ...prev,
                                                    admin_override: res.data.data.admin_override,
                                                    status: res.data.data.driver_status,
                                                }) : null
                                            )

                                            alert(res.data.message)
                                        }
                                    } catch (e) {
                                        console.error(e)
                                        alert("Failed to toggle admin override")
                                    }
                                }}
                            >
                                <AlertTriangle size={14} className="mr-2" />
                                {driver.admin_override
                                    ? 'Disable Admin Override'
                                    : 'Enable Admin Override'}
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    )
}

function InfoRow({ icon, label, value }: { icon: any, label: string, value: string }) {
    return (
        <div className="flex items-center justify-between p-3 bg-tride-hover rounded-xl border border-tride-border">
            <div className="flex items-center gap-3 text-tride-text-muted">
                {icon}
                <span className="text-sm">{label}</span>
            </div>
            <span className="text-sm font-medium text-tride-text truncate max-w-[150px]">{value}</span>
        </div>
    )
}

function StatBox({ label, value, icon, color, bg }: { label: string, value: string, icon: any, color: string, bg: string }) {
    return (
        <div className="bg-tride-card border border-tride-border rounded-2xl p-5 flex items-center justify-between shadow-sm">
            <div>
                <p className="text-tride-text-muted text-xs font-medium uppercase tracking-wider mb-1">{label}</p>
                <p className="text-2xl font-bold text-tride-text">{value}</p>
            </div>
            <div className={`p-3 rounded-xl ${bg} ${color}`}>
                {icon}
            </div>
        </div>
    )
}

