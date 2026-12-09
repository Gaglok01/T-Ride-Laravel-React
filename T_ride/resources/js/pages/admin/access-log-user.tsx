import React, { useEffect, useState } from 'react'
import { AdminLayout } from '@/layouts/admin-layout'
import axios from '@/lib/axios'
import { Link, usePage } from '@inertiajs/react'

export default function AccessLogUser() {
    const { props } = usePage()
    const id = (props as any).id
    const [data, setData] = useState<any>(null)
    const [loading, setLoading] = useState(true)

    useEffect(() => {
        axios.get(`/admin/access-logs/user/${id}`)
            .then((res) => setData(res.data.data))
            .catch((e) => console.error(e))
            .finally(() => setLoading(false))
    }, [id])

    if (loading) {
        return <AdminLayout><div className="p-8">Loading access history...</div></AdminLayout>
    }

    if (!data) {
        return <AdminLayout><div className="p-8">No access history found.</div></AdminLayout>
    }

    const { user, summary, known_devices, known_locations, logs, activities } = data

    const riskClass =
        summary.risk_score === 'high'
            ? 'bg-red-100 text-red-700'
            : summary.risk_score === 'medium'
                ? 'bg-yellow-100 text-yellow-800'
                : 'bg-green-100 text-green-700'

    return (
        <AdminLayout>
            <div className="p-6 space-y-6">
                <div>
                    <Link href="/admin/access-logs" className="text-sm text-gray-500 hover:text-black">
                        ← Back to Access Logs
                    </Link>
                    <h1 className="mt-3 text-2xl font-bold">User Access History</h1>
                    <p className="text-gray-500">{user.name} • {user.email || user.phone_number}</p>
                </div>

                <div className="grid gap-4 md:grid-cols-6">
                    {[
                        ['Success', summary.success_logins],
                        ['Failed', summary.failed_logins],
                        ['Unique IPs', summary.unique_ips],
                        ['Devices', summary.unique_devices],
                        ['Last Seen', summary.last_seen_at ? new Date(summary.last_seen_at).toLocaleString() : '-'],
                    ].map(([label, value]) => (
                        <div key={label as string} className="rounded-xl border bg-white p-4 shadow-sm">
                            <div className="text-xs text-gray-500">{label}</div>
                            <div className="mt-1 text-lg font-bold">{value as any}</div>
                        </div>
                    ))}

                    <div className="rounded-xl border bg-white p-4 shadow-sm">
                        <div className="text-xs text-gray-500">Risk Score</div>
                        <span className={`mt-2 inline-flex rounded-full px-3 py-1 text-xs font-bold uppercase ${riskClass}`}>
                            {summary.risk_score}
                        </span>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <div className="rounded-xl border bg-white p-4 shadow-sm">
                        <h2 className="mb-3 font-bold">Known Devices</h2>
                        <div className="space-y-3">
                            {known_devices.length === 0 ? (
                                <div className="text-sm text-gray-500">No known devices.</div>
                            ) : known_devices.map((d: any) => (
                                <div key={d.device_fingerprint_hash} className="rounded-lg border p-3">
                                    <div className="font-semibold">{d.device_name || 'Unknown Device'}</div>
                                    <div className="text-sm text-gray-500">
                                        {[d.platform, d.app_version].filter(Boolean).join(' • ') || '-'}
                                    </div>
                                    <div className="text-xs text-gray-400">
                                        Used {d.count} times • Last {d.last_used_at ? new Date(d.last_used_at).toLocaleString() : '-'}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-xl border bg-white p-4 shadow-sm">
                        <h2 className="mb-3 font-bold">Known Locations</h2>
                        <div className="space-y-3">
                            {known_locations.length === 0 ? (
                                <div className="text-sm text-gray-500">No known locations.</div>
                            ) : known_locations.map((l: any, index: number) => (
                                <div key={index} className="rounded-lg border p-3">
                                    <div className="font-semibold">
                                        {[l.city, l.region].filter(Boolean).join(', ') || 'Unknown'}
                                    </div>
                                    <div className="text-sm text-gray-500">
                                        {[l.country, l.isp].filter(Boolean).join(' • ') || '-'}
                                    </div>
                                    <div className="text-xs text-gray-400">
                                        Seen {l.count} times • Last {l.last_used_at ? new Date(l.last_used_at).toLocaleString() : '-'}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>


                <div className="rounded-xl border bg-white shadow-sm">
                    <div className="border-b p-4">
                        <h2 className="font-bold">Activity Timeline</h2>
                    </div>
                    <div className="divide-y">
                        {activities?.length === 0 ? (
                            <div className="p-4 text-sm text-gray-500">No activity found.</div>
                        ) : (
                            activities?.map((a: any) => (
                                <div key={a.id} className="p-4">
                                    <div className="flex items-center justify-between gap-4">
                                        <div>
                                            <div className="font-semibold">{a.event}</div>
                                            <div className="text-sm text-gray-500">{a.description || '-'}</div>
                                            <div className="mt-1 text-xs text-gray-400">
                                                {[a.user_type, a.reference_type && a.reference_id ? `${a.reference_type} #${a.reference_id}` : null, a.ip_address].filter(Boolean).join(' • ')}
                                            </div>
                                            {(a.platform || a.app_version || a.device_name) && (
                                                <div className="mt-1 text-xs text-gray-400">
                                                    {[a.device_name, a.platform, a.app_version].filter(Boolean).join(' • ')}
                                                </div>
                                            )}
                                        </div>
                                        <div className="whitespace-nowrap text-xs text-gray-400">
                                            {a.created_at ? new Date(a.created_at).toLocaleString() : '-'}
                                        </div>
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                </div>

                <div className="rounded-xl border bg-white shadow-sm">
                    <div className="border-b p-4">
                        <h2 className="font-bold">Login Timeline</h2>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="bg-gray-50">
                                <tr>
                                    <th className="px-4 py-3 text-left">Time</th>
                                    <th className="px-4 py-3 text-left">Location</th>
                                    <th className="px-4 py-3 text-left">IP</th>
                                    <th className="px-4 py-3 text-left">Device</th>
                                    <th className="px-4 py-3 text-left">Status</th>
                                    <th className="px-4 py-3 text-left">Reason</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {logs.data.map((log: any) => (
                                    <tr key={log.id}>
                                        <td className="px-4 py-3">{new Date(log.created_at).toLocaleString()}</td>
                                        <td className="px-4 py-3">
                                            <div>{[log.city, log.region].filter(Boolean).join(', ') || 'Unknown'}</div>
                                            <div className="text-xs text-gray-400">{[log.country, log.isp].filter(Boolean).join(' • ')}</div>
                                        </td>
                                        <td className="px-4 py-3">{log.ip_address || '-'}</td>
                                        <td className="px-4 py-3">
                                            <div>{log.device_name || 'Unknown Device'}</div>
                                            <div className="text-xs text-gray-400">{[log.platform, log.app_version].filter(Boolean).join(' • ')}</div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <span className={`rounded-full px-2 py-1 text-xs font-bold ${
                                                log.status === 'success'
                                                    ? 'bg-green-100 text-green-700'
                                                    : 'bg-red-100 text-red-700'
                                            }`}>
                                                {log.status}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">{log.failure_reason || '-'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AdminLayout>
    )
}
