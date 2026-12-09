import { useEffect, useState } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import { ArrowLeft, User, Phone, Mail, Calendar, DollarSign, Star, MapPin, Shield , KeyRound } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Link, usePage } from "@inertiajs/react"
import axios from "@/lib/axios"

interface UserData {
    id: number
    name: string
    email: string
    phone_number?: string
    status: string
    wallet_balance: number
    photo?: string
    created_at: string
    roles?: { name: string }[]
    // Mock additional data if API doesn't provide it yet
    rides_count?: number
    rating?: number
}

export default function ViewUser({ id }: { id: number }) {
    const [user, setUser] = useState<UserData | null>(null)
    const [loading, setLoading] = useState(true)
    const [showPasswordReset, setShowPasswordReset] = useState(false)
    const [temporaryPassword, setTemporaryPassword] = useState("")
    const [confirmTemporaryPassword, setConfirmTemporaryPassword] = useState("")
    const [resettingPassword, setResettingPassword] = useState(false)


    useEffect(() => {
        const fetchUser = async () => {
            try {
                const res = await axios.get(`/admin/users/${id}`)
                if (res.data.status) {
                    setUser(res.data.user)
                }
            } catch (error) {
                console.error("Failed to fetch user:", error)
            } finally {
                setLoading(false)
            }
        }
        fetchUser()
    }, [id])

    const handleTemporaryPasswordReset = async () => {
        if (!user) return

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
                `/admin/users/${user.id}/temporary-password`,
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
            <AdminLayout title="User Details" description="Loading...">
                <div className="flex items-center justify-center h-64">
                    <div className="animate-spin h-8 w-8 border-4 border-tride-yellow border-t-transparent rounded-full"></div>
                </div>
            </AdminLayout>
        )
    }

    if (!user) {
         return (
            <AdminLayout title="User Details" description="Not found">
                <div className="text-center text-white/50 py-12">User not found</div>
            </AdminLayout>
        )
    }

    return (
        <AdminLayout
            title="User Profile"
            description={`Details for ${user.name}`}
            actions={
                <div className="w-full sm:w-auto">
                    <Link href="/admin/users" className="w-full sm:w-auto">
                        <Button variant="secondary" className="w-full sm:w-auto justify-center">
                            <ArrowLeft size={16} className="mr-2" />
                            Back to Users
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
                            {user.photo ? (
                                <img src={`/storage/${user.photo}`} alt={user.name} className="w-full h-full object-cover" />
                            ) : (
                                user.name.charAt(0).toUpperCase()
                            )}
                        </div>
                        <h2 className="text-2xl font-bold text-tride-text mb-1">{user.name}</h2>
                        <div className="flex items-center gap-2 mb-2">
                             <span className="px-3 py-0.5 rounded-full bg-tride-yellow/10 text-tride-yellow text-xs font-bold uppercase tracking-wider border border-tride-yellow/20">
                                {user.roles && user.roles.length > 0 ? user.roles[0].name : "User"}
                            </span>
                        </div>
                        <span className={`px-3 py-1 rounded-full text-xs font-bold border capitalize ${
                            user.status === 'active' ? 'bg-green-500/20 text-green-400 border-green-500/20' : 
                            user.status === 'suspended' ? 'bg-red-500/20 text-red-400 border-red-500/20' : 
                            'bg-tride-hover text-tride-text-muted border-tride-border'
                        }`}>
                            {user.status}
                        </span>

                        <div className="w-full mt-8 space-y-4">
                            <InfoRow icon={<Mail size={16} />} label="Email" value={user.email} />
                            <InfoRow icon={<Phone size={16} />} label="Phone" value={user.phone_number || "N/A"} />
                            <InfoRow icon={<Calendar size={16} />} label="Joined" value={new Date(user.created_at).toLocaleDateString()} />
                        </div>
                    </div>
                </div>

                {/* Main Content */}
                <div className="lg:col-span-2 space-y-6">
                    {/* Stats Grid */}
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <StatBox label="Wallet Balance" value={`$${Number(user.wallet_balance || 0).toFixed(2)}`} icon={<DollarSign size={20} />} color="text-green-400" bg="bg-green-400/10" />
                        <StatBox label="Total Rides" value={user.rides_count?.toString() || "0"} icon={<MapPin size={20} />} color="text-blue-400" bg="bg-blue-400/10" />
                        <StatBox label="Rating" value={user.rating?.toFixed(1) || "5.0"} icon={<Star size={20} />} color="text-yellow-400" bg="bg-yellow-400/10" />
                    </div>

                    {/* Recent Activity Mockup */}
                    <div className="bg-tride-card border border-tride-border rounded-3xl p-6">
                        <h3 className="text-lg font-bold mb-4 flex items-center gap-2 text-tride-text">
                             <Shield size={18} className="text-tride-yellow" />
                             Recent Activity
                        </h3>
                        {/* Placeholder for future rides list */}
                        <div className="text-center py-8 text-tride-text-muted border border-dashed border-tride-border rounded-xl">
                            No recent rides found.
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
