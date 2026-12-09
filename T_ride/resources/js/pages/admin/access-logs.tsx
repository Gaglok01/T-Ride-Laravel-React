import React, { useEffect, useState } from 'react'
import axios from 'axios'
import { AdminLayout } from '@/layouts/admin-layout'
import { Head } from '@inertiajs/react'

type AccessLog = {
    id: number
    user_id: number | null
    user_type: string | null
    name: string | null
    email: string | null
    phone: string | null
    ip_address: string | null
    city?: string | null
    region?: string | null
    country?: string | null
    timezone?: string | null
    isp?: string | null
    user_agent: string | null
    platform: string | null
    device_name: string | null
    app_version: string | null
    status: string
    failure_reason: string | null
    created_at: string
    same_ip_count?: number
    same_device_count?: number
    risk_flags?: string[]
}

export default function AccessLogs() {
    const [logs, setLogs] = useState<AccessLog[]>([])
    const [search, setSearch] = useState('')
    const [status, setStatus] = useState('')
    const [loading, setLoading] = useState(false)

    const fetchLogs = async () => {
        try {
            setLoading(true)
            const res = await axios.get('/api/admin/access-logs', {
                params: {
                    search: search || undefined,
                    status: status || undefined,
                    per_page: 50,
                },
            })
            setLogs(res.data?.data?.data || [])
        } catch (e) {
            console.error('Failed to fetch access logs', e)
        } finally {
            setLoading(false)
        }
    }

    useEffect(() => {
        fetchLogs()
    }, [])

    const formatDate = (value: string) => {
        try {
            return new Date(value).toLocaleString()
        } catch {
            return value
        }
    }

    const statusBadge = (value: string) => {
        const base = 'inline-flex rounded-full px-2 py-1 text-xs font-semibold'
        if (value === 'success') return <span className={`${base} bg-green-100 text-green-700`}>SUCCESS</span>
        return <span className={`${base} bg-red-100 text-red-700`}>FAILED</span>
    }

    const detectDevice = (ua: string | null) => {
        if (!ua) return 'Unknown'
        if (ua.includes('Dart')) return 'Mobile App'
        if (ua.includes('Android')) return 'Android'
        if (ua.includes('iPhone') || ua.includes('iOS')) return 'iOS'
        if (ua.includes('Chrome')) return 'Chrome/Web'
        return ua.slice(0, 40)
    }

    return (
        <AdminLayout>
            <Head title="Access Logs" />

            <div className="p-6 space-y-6">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">Access Logs</h1>
                    <p className="text-sm text-gray-500">
                        Login activity for Rider, Driver, and Admin access.
                    </p>
                </div>

                <div className="flex flex-col gap-3 rounded-xl border bg-white p-4 shadow-sm md:flex-row md:items-center">
                    <input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search name, email, phone, IP, device..."
                        className="w-full rounded-lg border px-3 py-2 text-sm"
                    />

                    <select
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                        className="rounded-lg border px-3 py-2 text-sm"
                    >
                        <option value="">All statuses</option>
                        <option value="success">Success</option>
                        <option value="failed">Failed</option>
                    </select>

                    <button
                        onClick={fetchLogs}
                        className="rounded-lg bg-black px-4 py-2 text-sm font-semibold text-white"
                    >
                        Filter
                    </button>
                </div>

                <div className="overflow-hidden rounded-xl border bg-white shadow-sm">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200 text-sm">
                            <thead className="bg-gray-50">
                                <tr>
                                    <th className="px-4 py-3 text-left font-semibold text-gray-600">Time</th>
                                    <th className="px-4 py-3 text-left font-semibold text-gray-600">User</th>
                                    <th className="px-4 py-3 text-left font-semibold text-gray-600">Role</th>
                                    <th className="px-4 py-3 text-left font-semibold text-gray-600">Location</th>
                                    <th className="px-4 py-3 text-left font-semibold text-gray-600">IP</th>
                                    <th className="px-4 py-3 text-left font-semibold text-gray-600">Device</th>
                                    <th className="px-4 py-3 text-left font-semibold text-gray-600">Status</th>
                                    <th className="px-4 py-3 text-left font-semibold text-gray-600">Reason</th>
                                    <th className="px-4 py-3 text-left font-semibold text-gray-600">Risk</th>
                                </tr>
                            </thead>

                            <tbody className="divide-y divide-gray-100">
                                {loading ? (
                                    <tr>
                                        <td colSpan={9} className="px-4 py-8 text-center text-gray-500">
                                            Loading access logs...
                                        </td>
                                    </tr>
                                ) : logs.length === 0 ? (
                                    <tr>
                                        <td colSpan={9} className="px-4 py-8 text-center text-gray-500">
                                            No access logs found.
                                        </td>
                                    </tr>
                                ) : (
                                    logs.map((log) => (
                                        <tr key={log.id} className="hover:bg-gray-50">
                                            <td className="whitespace-nowrap px-4 py-3 text-gray-700">
                                                {formatDate(log.created_at)}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-gray-900">
                                                    {
    log.user_id ? (
        <a href={`/admin/access-logs/user/${log.user_id}`} className="text-blue-600 hover:underline">
            {log.name || log.email || log.phone || 'Unknown'}
        </a>
    ) : (
        log.name || log.email || log.phone || 'Unknown'
    )
}
                                                </div>
                                                <div className="text-xs text-gray-500">
                                                    {log.email || log.phone || `User ID: ${log.user_id || 'N/A'}`}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 capitalize text-gray-700">
                                                {log.user_type || 'unknown'}
                                            </td>
                                            <td className="px-4 py-3 text-gray-700">
                                                <div className="font-medium">
                                                    {[log.city, log.region].filter(Boolean).join(', ') || 'Unknown'}
                                                </div>
                                                <div className="text-xs text-gray-400">
                                                    {[log.country, log.isp].filter(Boolean).join(' • ') || '-'}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-gray-700">
                                                {log.ip_address || 'N/A'}
                                            </td>
                                            <td className="px-4 py-3 text-gray-700">
                                                <div>{log.device_name || detectDevice(log.user_agent)}</div>
                                                <div className="text-xs text-gray-500">
                                                    {[log.platform, log.app_version].filter(Boolean).join(' • ') || ''}
                                                </div>
                                                <div className="max-w-xs truncate text-xs text-gray-400">
                                                    {log.user_agent || 'No user agent'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">
                                                {statusBadge(log.status)}
                                            </td>
                                            <td className="px-4 py-3 text-gray-600">
                                                {log.failure_reason || '-'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap gap-1">
                                                    {(log.risk_flags || []).length === 0 ? (
                                                        <span className="text-xs text-gray-400">-</span>
                                                    ) : (
                                                        (log.risk_flags || []).map((flag) => (
                                                            <span key={flag} className="rounded-full bg-yellow-100 px-2 py-1 text-xs font-semibold text-yellow-800">
                                                                {flag}
                                                            </span>
                                                        ))
                                                    )}
                                                    {(log.same_ip_count || 0) > 1 && (
                                                        <span className="rounded-full bg-gray-100 px-2 py-1 text-xs font-semibold text-gray-700">
                                                            IP x{log.same_ip_count}
                                                        </span>
                                                    )}
                                                    {(log.same_device_count || 0) > 1 && (
                                                        <span className="rounded-full bg-purple-100 px-2 py-1 text-xs font-semibold text-purple-700">
                                                            Device x{log.same_device_count}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AdminLayout>
    )
}
