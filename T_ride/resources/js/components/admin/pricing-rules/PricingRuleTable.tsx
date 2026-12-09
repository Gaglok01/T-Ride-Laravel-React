import { Edit2, Trash2 } from "lucide-react"
import { PricingRule } from "@/services/pricingRuleService"

interface Props {
    pricingRules: PricingRule[]
    loading?: boolean
    onEdit: (rule: PricingRule) => void
    onDelete: (rule: PricingRule) => void
}

const currencySymbol = (currency: string) => {
    switch (currency) {
        case "USD": return "$"
        case "XOF": return "FCFA"
        case "GHS": return "GH₵"
        case "NGN": return "₦"
        case "EUR": return "€"
        default: return currency
    }
}

const productLabel = (value: string) => {
    switch (value) {
        case "ride": return "Ride"
        case "courier": return "Courier"
        case "delivery": return "Delivery"
        case "rental": return "Rental"
        default: return value
    }
}

export function PricingRuleTable({
    pricingRules,
    loading,
    onEdit,
    onDelete,
}: Props) {

    if (loading) {
        return (
            <div className="rounded-2xl border border-tride-border bg-tride-card p-10 text-center">
                Loading pricing rules...
            </div>
        )
    }

    if (pricingRules.length === 0) {
        return (
            <div className="rounded-2xl border border-dashed border-tride-border bg-tride-card p-10 text-center">
                <div className="text-lg font-bold">No Pricing Rules</div>
                <div className="text-sm text-tride-text-muted mt-2">
                    Create your first pricing rule.
                </div>
            </div>
        )
    }

    return (
        <div className="overflow-hidden rounded-2xl border border-tride-border bg-tride-card">
            <table className="w-full">
                <thead className="bg-tride-hover">
                    <tr className="text-left">
                        <th className="px-5 py-4">Rule</th>
                        <th className="px-5 py-4">Product</th>
                        <th className="px-5 py-4">Vehicle</th>
                        <th className="px-5 py-4">Country</th>
                        <th className="px-5 py-4">Currency</th>
                        <th className="px-5 py-4">Unit</th>
                        <th className="px-5 py-4">Base</th>
                        <th className="px-5 py-4">Status</th>
                        <th className="px-5 py-4 text-right">Actions</th>
                    </tr>
                </thead>

                <tbody>
                    {pricingRules.map(rule => (
                        <tr
                            key={rule.id}
                            className="border-t border-tride-border hover:bg-tride-hover/40"
                        >
                            <td className="px-5 py-4 font-semibold">
                                {rule.name}
                            </td>

                            <td className="px-5 py-4">
                                {productLabel((rule as any).product)}
                            </td>

                            <td className="px-5 py-4">
                                {(rule as any).vehicle_category}
                            </td>

                            <td className="px-5 py-4">
                                {rule.country}
                            </td>

                            <td className="px-5 py-4">
                                {currencySymbol(rule.currency)}
                            </td>

                            <td className="px-5 py-4 uppercase">
                                {rule.distance_unit}
                            </td>

                            <td className="px-5 py-4">
                                {currencySymbol(rule.currency)} {rule.base_fare}
                            </td>

                            <td className="px-5 py-4">
                                <span
                                    className={
                                        rule.status === "active"
                                            ? "rounded-full bg-green-500/20 px-3 py-1 text-xs font-bold text-green-500"
                                            : "rounded-full bg-red-500/20 px-3 py-1 text-xs font-bold text-red-500"
                                    }
                                >
                                    {rule.status}
                                </span>
                            </td>

                            <td className="px-5 py-4">
                                <div className="flex justify-end gap-2">

                                    <button
                                        onClick={() => onEdit(rule)}
                                        className="rounded-lg border border-tride-border p-2 hover:bg-tride-hover"
                                    >
                                        <Edit2 size={16} />
                                    </button>

                                    <button
                                        onClick={() => onDelete(rule)}
                                        className="rounded-lg border border-red-500/30 p-2 text-red-500 hover:bg-red-500/10"
                                    >
                                        <Trash2 size={16} />
                                    </button>

                                </div>
                            </td>

                        </tr>
                    ))}
                </tbody>

            </table>
        </div>
    )
}
