import { useEffect, useState, type FormEvent } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import { Button } from "@/components/ui/button"
import axiosInstance from "@/lib/axios"

interface WaitRules {
    free_minutes: number
    max_billable_minutes: number
    rate_cents_per_minute: number
}

const endpoint = "/admin/wait-rules"

function formValues(rules: WaitRules) {
    return {
        free: String(rules.free_minutes),
        limit: String(rules.max_billable_minutes),
        rate: (rules.rate_cents_per_minute / 100).toFixed(2),
    }
}

export default function WaitRulesPage() {
    const [form, setForm] = useState<ReturnType<typeof formValues> | null>(null)
    const [error, setError] = useState("")
    const [notice, setNotice] = useState("")
    const [saving, setSaving] = useState(false)

    useEffect(() => {
        let active = true
        axiosInstance.get(endpoint).then(({ data }) => {
            if (active) setForm(formValues(data.data))
        }).catch(() => {
            if (active) setError("Could not load wait rules. Check your admin access and reload.")
        })
        return () => { active = false }
    }, [])

    async function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault()
        if (!form || saving) return
        setError("")
        setNotice("")
        if (!/^\d{1,2}(?:\.\d{1,2})?$/.test(form.rate)) {
            setError("Enter a USD rate with up to two decimal places.")
            return
        }

        const [dollars, decimals = ""] = form.rate.split(".")
        setSaving(true)
        try {
            const { data } = await axiosInstance.put(endpoint, {
                free_minutes: Number(form.free),
                max_billable_minutes: Number(form.limit),
                rate_cents_per_minute: Number(dollars) * 100 + Number(decimals.padEnd(2, "0")),
            })
            setForm(formValues(data.data))
            setNotice("Wait rules saved.")
        } catch {
            setError("Could not save wait rules. Check the values and your admin access.")
        } finally {
            setSaving(false)
        }
    }

    return (
        <AdminLayout title="Wait Rules" description="Configure waiting charges at pickup.">
            <div className="max-w-xl space-y-4">
                <a href="/admin/settings" className="text-sm underline">Back to Settings</a>
                {error && <p role="alert" className="text-red-600">{error}</p>}
                {notice && <p role="status">{notice}</p>}
                {!form && !error && <p role="status">Loading wait rules…</p>}
                {form && (
                    <form onSubmit={save} className="space-y-4 rounded-2xl border border-tride-border bg-tride-card p-5">
                        <fieldset disabled={saving} className="space-y-4">
                            <label className="block">
                                Free waiting minutes
                                <input className="mt-1 block w-full rounded-lg border bg-transparent px-3 py-2"
                                    type="number" min="0" max="60" required value={form.free}
                                    onChange={(event) => setForm({ ...form, free: event.target.value })} />
                            </label>
                            <label className="block">
                                Maximum billable minutes before extension
                                <input className="mt-1 block w-full rounded-lg border bg-transparent px-3 py-2"
                                    type="number" min="1" max="120" required value={form.limit}
                                    onChange={(event) => setForm({ ...form, limit: event.target.value })} />
                            </label>
                            <label className="block">
                                Rate per minute (USD)
                                <input className="mt-1 block w-full rounded-lg border bg-transparent px-3 py-2"
                                    type="number" min="0" max="99.99" step="0.01" required value={form.rate}
                                    onChange={(event) => setForm({ ...form, rate: event.target.value })} />
                            </label>
                            <Button type="submit" disabled={saving}>
                                {saving ? "Saving…" : "Save wait rules"}
                            </Button>
                        </fieldset>
                    </form>
                )}
            </div>
        </AdminLayout>
    )
}
