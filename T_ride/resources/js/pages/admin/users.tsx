import { useState, useEffect } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import { 
    Search, Filter, Plus, Eye, Edit, Trash2, Download, 
    Users, UserCheck, UserX, TrendingUp, Clock, 
    Wallet, Star, Ban, Mail, Phone, MapPin, ChevronDown 
} from "lucide-react"
import { Button, IconButton } from "@/components/ui/button"
import { UserModal } from "@/components/admin/UserModal"
import { Modal, ModalButton, ModalError, ModalInput } from "@/components/ui/modal"
import { StatusUpdateModal } from "@/components/admin/StatusUpdateModal"
import { ModalSelect } from "@/components/ui/modal"
import { Check, X } from "lucide-react"
import axios from "@/lib/axios"
// TRIDE_RBAC_UI_V2C6
import jsPDF from "jspdf"
import autoTable from "jspdf-autotable"
import { Link } from "@inertiajs/react"
import { WalletManagementTab } from "../../components/admin/users/WalletManagementTab"
import { UserActivityTab } from "../../components/admin/users/UserActivityTab"

interface User {
    id: number
    name: string
    email: string
    phone_number?: string
    status: string
    wallet_balance?: number
    photo?: string
    roles?: { name: string }[]
    rides_count?: number
    created_at?: string
    city?: string
    total_spent?: number
    rating?: number
    last_active?: string
}

interface Stats {
    total_users: number
    active_users: number
    suspended: number
    pending: number
    new_today: number
}

interface Pagination {
    current_page: number
    last_page: number
    per_page: number
    total: number
}

export default function UsersPage() {
    const [users, setUsers] = useState<User[]>([])
    const [stats, setStats] = useState<Stats | null>(null)
    const [loading, setLoading] = useState(true)
    const [searchTerm, setSearchTerm] = useState("")
    
    // Tabs & Filters
    const [activeTab, setActiveTab] = useState("All Users")
    const [showFilters, setShowFilters] = useState(false)
    const [appliedFilters, setAppliedFilters] = useState({
        status: "All"
    })
    const [tempFilters, setTempFilters] = useState({
        status: "All"
    })
    const [pagination, setPagination] = useState<Pagination | null>(null)
    const [currentPage, setCurrentPage] = useState(1)

    const [isModalOpen, setIsModalOpen] = useState(false)
    const [editingUser, setEditingUser] = useState<User | null>(null)
    
    // Status Update Modal
    const [isStatusModalOpen, setIsStatusModalOpen] = useState(false)
    const [userToUpdateStatus, setUserToUpdateStatus] = useState<User | null>(null)
    const [isUpdatingStatus, setIsUpdatingStatus] = useState(false)
    
    const [permissions, setPermissions] = useState<string[]>([])
    const [isSuperAdmin, setIsSuperAdmin] = useState(false)
    const [identityReady, setIdentityReady] = useState(false)
    const [passwordUser, setPasswordUser] = useState<User | null>(null)
    const [temporaryPassword, setTemporaryPassword] = useState("")
    const [passwordConfirmation, setPasswordConfirmation] = useState("")
    const [passwordError, setPasswordError] = useState("")
    const [passwordSaving, setPasswordSaving] = useState(false)

    const can = (permission: string) =>
        identityReady && (isSuperAdmin || permissions.includes(permission))

    const isPrivileged = (user: User) =>
        (user.roles || []).some(role =>
            ["admin", "super_admin"].includes(role.name)
        )

    useEffect(() => {
        let active = true
        axios.get("/admin/me").then(({ data }) => {
            if (!active) return
            setPermissions(Array.isArray(data.permissions) ? data.permissions : [])
            setIsSuperAdmin(data.is_super_admin === true)
            setIdentityReady(true)
        }).catch(error => {
            console.error("RBAC identity unavailable:", error)
            if (active) setIdentityReady(false)
        })
        return () => { active = false }
    }, [])

    const handleTemporaryPassword = async () => {
        if (!passwordUser || !can("edit_users") || isPrivileged(passwordUser)) return
        if (temporaryPassword.length < 8) {
            setPasswordError("Password must contain at least 8 characters.")
            return
        }
        if (temporaryPassword !== passwordConfirmation) {
            setPasswordError("Passwords do not match.")
            return
        }
        try {
            setPasswordSaving(true)
            setPasswordError("")
            await axios.post(`/admin/users/${passwordUser.id}/temporary-password`, {
                password: temporaryPassword,
                password_confirmation: passwordConfirmation
            })
            setPasswordUser(null)
            setTemporaryPassword("")
            setPasswordConfirmation("")
            alert("Temporary password updated. Existing access tokens were invalidated.")
        } catch (error: any) {
            setPasswordError(error?.response?.data?.message || "Password update failed.")
        } finally {
            setPasswordSaving(false)
        }
    }

    // Filter dropdown state replaced by new logic

    useEffect(() => {
        fetchUsers()
    }, [currentPage, activeTab, appliedFilters])

    const fetchUsers = async (search?: string) => {
        try {
            setLoading(true)
            const params: any = { page: currentPage }
            if (search || searchTerm) {
                params.search = search ?? searchTerm
            }
            // Filter by Status (from Filter Panel)
            if (appliedFilters.status !== "All") {
                params.status = appliedFilters.status.toLowerCase()
            }
            // Filter by Status (from Tabs)
            const statusTabs = ["Active", "Suspended", "Inactive"]
            if (statusTabs.includes(activeTab)) {
                params.status = activeTab.toLowerCase()
            }

            const response = await axios.get("/admin/users", { params })
            
            if (response.data.status) {
                const { stats, users: usersData } = response.data.data
                setStats(stats)
                setUsers(usersData.data)
                setPagination({
                    current_page: usersData.current_page,
                    last_page: usersData.last_page,
                    per_page: usersData.per_page,
                    total: usersData.total
                })
            }
        } catch (error) {
            console.error("Failed to fetch users:", error)
        } finally {
            setLoading(false)
        }
    }

    const handleSearch = (value: string) => {
        setSearchTerm(value)
        // Debounce search
        const timeoutId = setTimeout(() => {
            setCurrentPage(1)
            fetchUsers(value)
        }, 500)
        return () => clearTimeout(timeoutId)
    }

    const handleSaveUser = async (formData: FormData) => {
        try {
            if (editingUser) {
                // Update using Laravel multipart method spoofing.
                const updateData = new FormData()
                updateData.append("_method", "PUT")

                for (const field of ["name", "email", "phone_number"]) {
                    const value = formData.get(field)
                    if (typeof value === "string") {
                        updateData.append(field, value)
                    }
                }

                const photo = formData.get("photo")
                if (photo instanceof File && photo.size > 0) {
                    updateData.append("photo", photo)
                }

                await axios.post(`/admin/users/${editingUser.id}`, updateData, {
                    headers: { "Content-Type": "multipart/form-data" },
                })
            } else {
                // Create
                await axios.post("/admin/users", formData, {
                    headers: { "Content-Type": "multipart/form-data" },
                })
            }
            fetchUsers()
            setIsModalOpen(false)
            setEditingUser(null)
        } catch (error) {
            console.error("Failed to save user:", error)
            throw error // Re-throw to be caught by modal
        }
    }

    const openStatusModal = (user: User) => {
        setUserToUpdateStatus(user)
        setIsStatusModalOpen(true)
    }

    const handleUpdateStatus = async (newStatus: string) => {
        if (!userToUpdateStatus) return
        try {
            setIsUpdatingStatus(true)
            await axios.patch(`/admin/users/${userToUpdateStatus.id}/status`, {
                status: newStatus
            })
            fetchUsers()
            setIsStatusModalOpen(false)
            setUserToUpdateStatus(null)
        } catch (error) {
            console.error("Failed to update status:", error)
        } finally {
            setIsUpdatingStatus(false)
        }
    }

    const clearFilters = () => {
        setAppliedFilters({ status: "All" })
        setTempFilters({ status: "All" })
        setShowFilters(false)
    }

    const applyFilters = () => {
        setAppliedFilters(tempFilters)
        setShowFilters(false)
    }

    const [isExporting, setIsExporting] = useState(false)

    const handleExport = async () => {
        try {
            setIsExporting(true)
            
            // Fetch all users for export
            const response = await axios.get("/admin/users", { 
                params: { 
                    all: true,
                    search: searchTerm,
                    status: appliedFilters.status !== "All" ? appliedFilters.status.toLowerCase() : undefined,
                    role: activeTab !== "All Users" ? activeTab.toLowerCase() : undefined
                } 
            })

            if (!response.data.status) {
                console.error("Failed to fetch export data")
                return
            }

            const allUsers: User[] = response.data.data

            // Generate PDF from all users data
            const doc = new jsPDF()
            
            // Add title and branding
            doc.setFontSize(20)
            doc.setTextColor(40, 40, 40)
            doc.text("T-RIDE", 14, 20)
            
            doc.setFontSize(12)
            doc.setTextColor(100, 100, 100)
            doc.text("User Management Report", 14, 28)
            
            // Add export date
            doc.setFontSize(10)
            doc.setTextColor(150, 150, 150)
            doc.text(`Generated on: ${new Date().toLocaleDateString("en-US", { 
                year: "numeric", 
                month: "long", 
                day: "numeric",
                hour: "2-digit",
                minute: "2-digit"
            })}`, 14, 35)

            // Add stats summary
            if (stats) {
                doc.setFontSize(10)
                doc.setTextColor(60, 60, 60)
                doc.text(`Total Users: ${allUsers.length} | Active: ${stats.active_users} | Suspended: ${stats.suspended} | Pending: ${stats.pending}`, 14, 45)
            }

            // Prepare table data
            const tableData = allUsers.map(user => [
                user.id.toString(),
                user.name,
                user.email,
                user.phone_number || "-",
                user.status.charAt(0).toUpperCase() + user.status.slice(1),
                `$${Number(user.wallet_balance || 0).toFixed(2)}`,
                (user.rides_count || 0).toString(),
                user.created_at ? new Date(user.created_at).toLocaleDateString() : "-"
            ])

            // Generate table
            autoTable(doc, {
                head: [["ID", "Name", "Email", "Phone", "Status", "Wallet", "Rides", "Joined"]],
                body: tableData,
                startY: 52,
                theme: "grid",
                styles: {
                    fontSize: 8,
                    cellPadding: 3,
                },
                headStyles: {
                    fillColor: [245, 197, 24], // T-RIDE yellow
                    textColor: [0, 0, 0],
                    fontStyle: "bold",
                },
                alternateRowStyles: {
                    fillColor: [245, 245, 245],
                },
                columnStyles: {
                    0: { cellWidth: 12 },
                    1: { cellWidth: 28 },
                    2: { cellWidth: 40 },
                    3: { cellWidth: 25 },
                    4: { cellWidth: 20 },
                    5: { cellWidth: 18 },
                    6: { cellWidth: 12 },
                    7: { cellWidth: 22 },
                },
            })

            // Add footer
            const pageCount = doc.getNumberOfPages()
            for (let i = 1; i <= pageCount; i++) {
                doc.setPage(i)
                doc.setFontSize(8)
                doc.setTextColor(150, 150, 150)
                doc.text(
                    `Page ${i} of ${pageCount}`,
                    doc.internal.pageSize.width / 2,
                    doc.internal.pageSize.height - 10,
                    { align: "center" }
                )
                doc.text(
                    "T-RIDE Admin Panel - Confidential",
                    14,
                    doc.internal.pageSize.height - 10
                )
            }

            // Download PDF
            doc.save(`users_export_${new Date().toISOString().split("T")[0]}.pdf`)

        } catch (error) {
            console.error("Export failed:", error)
            alert("Failed to generate export. Please try again.")
        } finally {
            setIsExporting(false)
        }
    }

    const openCreateModal = () => {
        setEditingUser(null)
        setIsModalOpen(true)
    }

    const openEditModal = (user: User) => {
        setEditingUser(user)
        setIsModalOpen(true)
    }

    const formatDate = (dateString?: string) => {
        if (!dateString) return "-"
        return new Date(dateString).toLocaleDateString("en-US", {
            year: "numeric",
            month: "short",
            day: "numeric"
        })
    }

    const formatWallet = (balance?: number | string) => {
        return `$${Number(balance || 0).toFixed(2)}`
    }

    return (
        <AdminLayout
            title="User Management"
            description="Manage riders, customers, and user accounts"
            actions={
                <div className="flex flex-col sm:flex-row items-center gap-3">
                    <Button variant="secondary" onClick={handleExport} disabled={isExporting}>
                        {isExporting ? (
                            <div className="animate-spin h-4 w-4 border-2 border-current border-t-transparent rounded-full" />
                        ) : (
                            <Download size={18} />
                        )}
                        Export
                    </Button>
                    {can("create_users") && <Button onClick={openCreateModal}>
                        <Plus size={18} />
                        Add User
                    </Button>}
                </div>
            }
        >
            {/* Dashboard Stats */}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
                <StatsCard 
                    label="Total Users" 
                    value={stats?.total_users.toLocaleString() || "0"} 
                    trend="+5%" 
                    trendUp={true} 
                    icon={<Users size={20} className="text-tride-text" />} 
                    iconBg="bg-tride-hover"
                />
                <StatsCard 
                    label="Active Users" 
                    value={stats?.active_users.toLocaleString() || "0"} 
                    trend="+12%" 
                    trendUp={true} 
                    icon={<UserCheck size={20} className="text-green-500" />} 
                    iconBg="bg-green-500/10"
                />
                <StatsCard 
                    label="Suspended" 
                    value={stats?.suspended.toLocaleString() || "0"} 
                    trend="-2%" 
                    trendUp={false} 
                    icon={<UserX size={20} className="text-red-500" />} 
                    iconBg="bg-red-500/10"
                />
                <StatsCard 
                    label="Pending Approval" 
                    value={stats?.pending.toLocaleString() || "0"} 
                    trend="+8" 
                    trendUp={true} 
                    icon={<Clock size={20} className="text-orange-500" />} 
                    iconBg="bg-orange-500/10"
                />
                <StatsCard 
                    label="New Today" 
                    value={stats?.new_today.toLocaleString() || "0"} 
                    trend="+3" 
                    trendUp={true} 
                    icon={<TrendingUp size={20} className="text-blue-500" />} 
                    iconBg="bg-blue-500/10"
                />
            </div>

            {/* View Switching Tabs */}
            <div className="flex gap-1 mb-8 bg-tride-card p-1 rounded-2xl w-fit overflow-x-auto no-scrollbar max-w-full border border-tride-border">
                {["All Users", "Active", "Suspended", "Inactive", "Wallet Management", "User Activity"].map((tab) => (
                    <Button
                        key={tab}
                        variant={activeTab === tab ? "default" : "ghost"}
                        className={`rounded-xl whitespace-nowrap px-6 transition-all duration-200 ${
                            activeTab === tab 
                            ? "bg-tride-yellow text-black shadow-sm font-bold" 
                            : "text-tride-text-muted hover:text-tride-text hover:bg-tride-hover"
                        }`}
                        onClick={() => { setActiveTab(tab); setCurrentPage(1); }}
                    >
                        {tab} {tab === "All Users" && stats && (
                            <span className={`ml-2 px-2 py-0.5 rounded-lg text-[10px] font-black ${
                                activeTab === tab ? "bg-black/10 text-black" : "bg-tride-hover text-tride-text-muted"
                            }`}>
                                {stats.total_users}
                            </span>
                        )}
                    </Button>
                ))}
            </div>

            {activeTab === "Wallet Management" ? (
                <WalletManagementTab />
            ) : activeTab === "User Activity" ? (
                <UserActivityTab />
            ) : (
                <div className="space-y-6">
                    {/* Search and Filters Bar */}
                    <div className="bg-tride-card border border-tride-border p-4 rounded-3xl flex flex-col lg:flex-row lg:items-center gap-4 shadow-sm mb-6">
                        <div className="relative flex-1">
                            <Search className="absolute left-4 top-1/2 -translate-y-1/2 text-tride-text-muted" size={18} />
                            <input 
                                type="text" 
                                placeholder="Search by name, email, phone, or ID..." 
                                value={searchTerm}
                                onChange={(e) => handleSearch(e.target.value)}
                                className="w-full bg-tride-hover border border-tride-border rounded-2xl pl-12 pr-4 py-3 text-sm focus:outline-none focus:border-[#fbbf24] transition-all font-medium"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                             <div className="relative group">
                                <button className="flex items-center gap-3 bg-tride-hover border border-tride-border px-4 py-3 rounded-2xl text-sm font-semibold text-tride-text min-w-[120px] justify-between hover:border-[#fbbf24] transition-colors">
                                    City: All
                                    <ChevronDown size={14} className="text-tride-text-muted" />
                                </button>
                             </div>
                             <div className="relative group">
                                <button className="flex items-center gap-3 bg-tride-hover border border-tride-border px-4 py-3 rounded-2xl text-sm font-semibold text-tride-text min-w-[140px] justify-between hover:border-[#fbbf24] transition-colors">
                                    Status: All
                                    <ChevronDown size={14} className="text-tride-text-muted" />
                                </button>
                             </div>
                        </div>
                    </div>

                    {/* Users Table */}
                    <div className="bg-tride-card border border-tride-border rounded-3xl overflow-hidden shadow-sm">
                        <div className="overflow-x-auto">
                            <table className="w-full">
                                <thead>
                                    <tr className="border-b border-tride-border text-left text-tride-text-muted text-sm bg-tride-hover">
                                        <th className="px-6 py-4 font-medium text-tride-text">User</th>
                                        <th className="px-6 py-4 font-medium text-tride-text">Role</th>
                                        <th className="px-6 py-4 font-medium text-tride-text">Phone</th>
                                        <th className="px-6 py-4 font-medium text-tride-text">Rides</th>
                                        <th className="px-6 py-4 font-medium text-tride-text">Wallet</th>
                                        <th className="px-6 py-4 font-medium text-tride-text">Status</th>
                                        <th className="px-6 py-4 font-medium text-tride-text">Joined</th>
                                        <th className="px-6 py-4 font-medium text-tride-text text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-tride-border/50">
                                    {loading ? (
                                        <tr>
                                            <td colSpan={8} className="text-center py-20">
                                                <div className="flex items-center justify-center gap-2">
                                                    <div className="animate-spin h-5 w-5 border-2 border-tride-yellow border-t-transparent rounded-full"></div>
                                                    <span className="text-sm font-medium text-tride-text-muted">Loading users...</span>
                                                </div>
                                            </td>
                                        </tr>
                                    ) : users.length === 0 ? (
                                        <tr>
                                            <td colSpan={8} className="text-center py-20 text-tride-text-muted">
                                                No users found.
                                            </td>
                                        </tr>
                                    ) : (
                                        users.map(user => (
                                            <UserRow 
                                                key={user.id} 
                                                user={user}
                                                onEdit={() => openEditModal(user)}
                                                onToggleStatus={() => openStatusModal(user)}
                                                onResetPassword={() => {
                                                    setPasswordUser(user)
                                                    setTemporaryPassword("")
                                                    setPasswordConfirmation("")
                                                    setPasswordError("")
                                                }}
                                                canEdit={can("edit_users") && !isPrivileged(user)}
                                                canChangeStatus={can("suspend_users") && !(
                                                    user.roles || []
                                                ).some(role => role.name === "super_admin" ||
                                                    (role.name === "admin" && !isSuperAdmin))}
                                                canResetPassword={can("edit_users") && !isPrivileged(user)}
                                                formatDate={formatDate}
                                                formatWallet={formatWallet}
                                            />
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {/* Pagination */}
                        {pagination && pagination.last_page > 1 && (
                            <div className="px-6 py-4 border-t border-tride-border flex items-center justify-between">
                                <div className="text-sm text-tride-text-muted">
                                    Showing {((pagination.current_page - 1) * pagination.per_page) + 1} to {Math.min(pagination.current_page * pagination.per_page, pagination.total)} of {pagination.total} users
                                </div>
                                <div className="flex items-center gap-2">
                                    <button 
                                        onClick={() => setCurrentPage(prev => Math.max(1, prev - 1))}
                                        disabled={currentPage === 1}
                                        className="px-4 py-2 rounded-xl bg-tride-hover text-tride-text-muted hover:bg-tride-border hover:text-tride-text disabled:opacity-30 disabled:cursor-not-allowed transition-colors"
                                    >
                                        Previous
                                    </button>
                                    <div className="flex items-center gap-1">
                                        {Array.from({ length: Math.min(5, pagination.last_page) }, (_, i) => {
                                            let pageNum: number
                                            if (pagination.last_page <= 5) {
                                                pageNum = i + 1
                                            } else if (currentPage <= 3) {
                                                pageNum = i + 1
                                            } else if (currentPage >= pagination.last_page - 2) {
                                                pageNum = pagination.last_page - 4 + i
                                            } else {
                                                pageNum = currentPage - 2 + i
                                            }
                                            return (
                                                <button
                                                    key={pageNum}
                                                    onClick={() => setCurrentPage(pageNum)}
                                                    className={`w-10 h-10 rounded-xl transition-colors ${
                                                        currentPage === pageNum 
                                                            ? "bg-[#fbbf24] text-black font-bold" 
                                                            : "bg-tride-hover text-tride-text-muted hover:bg-tride-border hover:text-tride-text"
                                                    }`}
                                                >
                                                    {pageNum}
                                                </button>
                                            )
                                        })}
                                    </div>
                                    <button 
                                        onClick={() => setCurrentPage(prev => Math.min(pagination.last_page, prev + 1))}
                                        disabled={currentPage === pagination.last_page}
                                        className="px-4 py-2 rounded-xl bg-tride-hover text-tride-text-muted hover:bg-tride-border hover:text-tride-text disabled:opacity-30 disabled:cursor-not-allowed transition-colors"
                                    >
                                        Next
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            )}

            <UserModal 
                isOpen={isModalOpen}
                onClose={() => setIsModalOpen(false)}
                onSave={handleSaveUser}
                initialData={editingUser}
            />

            <Modal
                isOpen={passwordUser !== null}
                onClose={() => {
                    if (!passwordSaving) {
                        setPasswordUser(null)
                        setTemporaryPassword("")
                        setPasswordConfirmation("")
                        setPasswordError("")
                    }
                }}
                title="Reset Temporary Password"
                description={`Set a temporary password for ${passwordUser?.name || "user"}. Existing sessions will be invalidated.`}
                size="sm"
                footer={
                    <>
                        <ModalButton variant="secondary"
                            onClick={() => setPasswordUser(null)}
                            disabled={passwordSaving}>
                            Cancel
                        </ModalButton>
                        <ModalButton variant="primary"
                            onClick={handleTemporaryPassword}
                            isLoading={passwordSaving}>
                            Reset Password
                        </ModalButton>
                    </>
                }
            >
                <div className="space-y-4">
                    <ModalError message={passwordError} />
                    <ModalInput label="Temporary Password" type="password"
                        value={temporaryPassword} onChange={setTemporaryPassword} required />
                    <ModalInput label="Confirm Password" type="password"
                        value={passwordConfirmation} onChange={setPasswordConfirmation} required />
                </div>
            </Modal>

            <StatusUpdateModal
                isOpen={isStatusModalOpen}
                onClose={() => setIsStatusModalOpen(false)}
                onConfirm={handleUpdateStatus}
                currentStatus={userToUpdateStatus?.status || "active"}
                isLoading={isUpdatingStatus}
            />
        </AdminLayout>
    )
}

function StatsCard({ label, value, trend, trendUp, icon, iconBg }: { label: string, value: string, trend: string, trendUp: boolean, icon: React.ReactNode, iconBg: string }) {
    return (
        <div className="bg-tride-card border border-tride-border p-5 rounded-3xl flex items-start justify-between shadow-sm">
            <div>
                <p className="text-tride-text-muted text-xs font-medium mb-1">{label}</p>
                <div className="text-2xl font-bold mb-2 text-tride-text">{value}</div>
                <div className={`text-xs font-medium ${trendUp ? 'text-green-500' : 'text-red-500'} flex items-center gap-1`}>
                    <span className="text-sm">{trendUp ? '↗' : '↘'}</span> {trend}
                </div>
            </div>
            <div className={`w-10 h-10 ${iconBg} rounded-xl flex items-center justify-center text-tride-text`}>
                {icon}
            </div>
        </div>
    )
}

interface UserRowProps {
    user: User
    onEdit: () => void
    onToggleStatus: () => void
    onResetPassword: () => void
    canEdit: boolean
    canChangeStatus: boolean
    canResetPassword: boolean
    formatDate: (date?: string) => string
    formatWallet: (balance?: number) => string
}

function UserRow({ user, onEdit, onToggleStatus, onResetPassword, canEdit, canChangeStatus, canResetPassword, formatDate, formatWallet }: UserRowProps) {
    const getStatusStyles = (status: string) => {
        switch (status.toLowerCase()) {
            case 'active':
                return 'bg-green-500/20 text-green-400 border-green-500/20'
            case 'suspended':
                return 'bg-red-500/20 text-red-400 border-red-500/20'
            case 'pending':
                return 'bg-orange-500/20 text-orange-400 border-orange-500/20'
            case 'inactive':
                return 'bg-gray-500/20 text-gray-400 border-gray-500/20'
            default:
                return 'bg-blue-500/20 text-blue-400 border-blue-500/20'
        }
    }

    return (
        <tr className="hover:bg-tride-hover transition-colors group">
            <td className="px-6 py-4">
                <div className="flex items-center gap-3">
                    <div className="w-10 h-10 rounded-full bg-tride-hover flex items-center justify-center overflow-hidden border border-tride-border">
                        {user.photo ? (
                            <img src={`/storage/${user.photo}`} alt={user.name} className="w-full h-full object-cover" />
                        ) : (
                            <span className="font-bold text-tride-text">{user.name.charAt(0)}</span>
                        )}
                    </div>
                    <div>
                        <div className="font-medium text-tride-text">{user.name}</div>
                        <div className="text-xs text-tride-text-muted">{user.email}</div>
                    </div>
                </div>
            </td>
            <td className="px-6 py-4">
                 <span className="px-3 py-1 rounded-full border border-tride-border text-xs font-medium capitalize text-tride-text">
                    {user.roles && user.roles.length > 0 ? user.roles[0].name : "User"}
                </span>
            </td>
            <td className="px-6 py-4 text-sm text-tride-text-muted">{user.phone_number || "-"}</td>
            <td className="px-6 py-4 font-mono text-sm text-tride-text">{user.rides_count || 0}</td>
            <td className="px-6 py-4 font-mono text-sm text-tride-text">{formatWallet(user.wallet_balance)}</td>
            <td className="px-6 py-4">
                <button 
                    disabled={!canChangeStatus} onClick={onToggleStatus}
                    className={`px-3 py-1 rounded-full text-xs font-bold border ${getStatusStyles(user.status)} hover:opacity-80 transition-opacity cursor-pointer`}
                    title={canChangeStatus ? "Change status" : "Status (read only)"}
                >
                    {user.status.charAt(0).toUpperCase() + user.status.slice(1)}
                </button>
            </td>
            <td className="px-6 py-4 text-sm text-tride-text-muted">{formatDate(user.created_at)}</td>
            <td className="px-6 py-4 text-right">
                <div className="flex items-center justify-end gap-2">
                    <Link href={`/admin/users/${user.id}`}>
                        <IconButton tooltip="View">
                            <Eye size={16} />
                        </IconButton>
                    </Link>
                    {canEdit && (
                        <IconButton tooltip="Edit" onClick={onEdit}>
                            <Edit size={16} />
                        </IconButton>
                    )}
                    {canResetPassword && (
                        <button type="button" onClick={onResetPassword}
                            className="rounded-lg border border-tride-border px-2 py-1 text-xs text-tride-text hover:bg-tride-hover"
                            title="Set temporary password">
                            Reset Password
                        </button>
                    )}
                </div>
            </td>
        </tr>
    )
}
