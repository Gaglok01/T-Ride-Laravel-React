import { useEffect, useState } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import { Button } from "@/components/ui/button"
import { Plus, Search } from "lucide-react"
import pricingRuleService, { PricingRule } from "@/services/pricingRuleService"
import { PricingRuleModal } from "@/components/admin/pricing-rules/PricingRuleModal"
import { PricingRuleTable } from "@/components/admin/pricing-rules/PricingRuleTable"

export default function PricingRulesPage() {
    const [rules, setRules] = useState<PricingRule[]>([])
    const [loading, setLoading] = useState(true)
    const [search, setSearch] = useState("")
    const [isModalOpen, setIsModalOpen] = useState(false)
    const [editingRule, setEditingRule] = useState<PricingRule | null>(null)

    const fetchRules = async () => {
        setLoading(true)
        try {
            const data = await pricingRuleService.getPricingRules(search ? { search } : undefined)
            setRules(data)
        } finally {
            setLoading(false)
        }
    }

    useEffect(() => {
        fetchRules()
    }, [])

    const handleSave = async (data: Partial<PricingRule>) => {
        if (editingRule) {
            const updated = await pricingRuleService.updatePricingRule(editingRule.id, data)
            setRules(rules.map(r => r.id === editingRule.id ? updated : r))
        } else {
            const created = await pricingRuleService.createPricingRule(data)
            setRules([created, ...rules])
        }

        setEditingRule(null)
    }

    const handleDelete = async (rule: PricingRule) => {
        if (!confirm(`Delete pricing rule "${rule.name}"?`)) return

        await pricingRuleService.deletePricingRule(rule.id)
        setRules(rules.filter(r => r.id !== rule.id))
    }

    return (
        <AdminLayout
            title="Pricing Rules"
            description="Reusable pricing rules for cities, zones, products, and vehicle categories."
            actions={
                <Button onClick={() => { setEditingRule(null); setIsModalOpen(true) }}>
                    <Plus size={18} />
                    New Pricing Rule
                </Button>
            }
        >
            <div className="space-y-6">
                <div className="rounded-2xl border border-tride-border bg-tride-card p-4">
                    <div className="flex gap-3">
                        <div className="relative flex-1">
                            <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-tride-text-muted" />
                            <input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={(e) => { if (e.key === "Enter") fetchRules() }}
                                placeholder="Search pricing rules..."
                                className="w-full rounded-xl border border-tride-border bg-tride-hover py-3 pl-10 pr-4 text-tride-text outline-none focus:border-tride-yellow"
                            />
                        </div>

                        <Button variant="secondary" onClick={fetchRules}>
                            Search
                        </Button>
                    </div>
                </div>

                <PricingRuleTable
                    pricingRules={rules}
                    loading={loading}
                    onEdit={(rule) => {
                        setEditingRule(rule)
                        setIsModalOpen(true)
                    }}
                    onDelete={handleDelete}
                />
            </div>

            <PricingRuleModal
                isOpen={isModalOpen}
                onClose={() => {
                    setIsModalOpen(false)
                    setEditingRule(null)
                }}
                onSave={handleSave}
                initialData={editingRule}
            />
        </AdminLayout>
    )
}
