import { useEffect, useState } from "react"
import { Modal, ModalButton, ModalError, ModalInput, ModalSelect } from "@/components/ui/modal"
import { DollarSign, Globe, Tag, Truck, Car, Pencil, Plus } from "lucide-react"
import { PricingRule } from "@/services/pricingRuleService"
import { getCountryOptions, getCurrencyForCountry } from "@/data/countries-cities"

interface Props {
    isOpen: boolean
    onClose: () => void
    onSave: (data: Partial<PricingRule>) => Promise<void>
    initialData?: PricingRule | null
}

const products = [
    { label: "Ride", value: "ride" },
    { label: "Courier", value: "courier" },
    { label: "Delivery", value: "delivery" },
    { label: "Rental", value: "rental" },
]

const vehicleCategories = [
    { label: "Standard", value: "standard" },
    { label: "XL", value: "xl" },
    { label: "Premium", value: "premium" },
    { label: "SUV", value: "suv" },
    { label: "Moto", value: "moto" },
    { label: "Van", value: "van" },
]

const countryDefaults: Record<string, { country: string; currency: string; unit: "km" | "mile" }> = {
    US: { country: "United States", currency: "USD", unit: "mile" },
    TG: { country: "Togo", currency: "XOF", unit: "km" },
    GH: { country: "Ghana", currency: "GHS", unit: "km" },
    NG: { country: "Nigeria", currency: "NGN", unit: "km" },
    BJ: { country: "Benin", currency: "XOF", unit: "km" },
    CI: { country: "Côte d'Ivoire", currency: "XOF", unit: "km" },
    FR: { country: "France", currency: "EUR", unit: "km" },
}

const currencySymbol = (currency: string) => {
    if (currency === "USD") return "$"
    if (currency === "XOF") return "FCFA"
    if (currency === "GHS") return "GH₵"
    if (currency === "NGN") return "₦"
    if (currency === "EUR") return "€"
    return currency || "$"
}

export function PricingRuleModal({ isOpen, onClose, onSave, initialData }: Props) {
    const [loading, setLoading] = useState(false)
    const [error, setError] = useState("")

    const [name, setName] = useState("")
    const [product, setProduct] = useState("ride")
    const [vehicleCategory, setVehicleCategory] = useState("standard")
    const [countryCode, setCountryCode] = useState("US")
    const [country, setCountry] = useState("United States")
    const [currency, setCurrency] = useState("USD")
    const [distanceUnit, setDistanceUnit] = useState<"km" | "mile">("mile")

    const [baseFare, setBaseFare] = useState("")
    const [perKm, setPerKm] = useState("")
    const [perMile, setPerMile] = useState("")
    const [perMinute, setPerMinute] = useState("")
    const [minFare, setMinFare] = useState("")
    const [priceMultiplier, setPriceMultiplier] = useState("1.00")
    const [surgeMultiplier, setSurgeMultiplier] = useState("1.00")
    const [status, setStatus] = useState<"active" | "inactive">("active")

    useEffect(() => {
        if (!isOpen) return

        if (initialData) {
            setName(initialData.name || "")
            setProduct((initialData as any).product || "ride")
            setVehicleCategory((initialData as any).vehicle_category || "standard")
            setCountryCode(initialData.country_code || "US")
            setCountry(initialData.country || "United States")
            setCurrency(initialData.currency || "USD")
            setDistanceUnit(initialData.distance_unit || "mile")
            setBaseFare(String(initialData.base_fare ?? ""))
            setPerKm(String(initialData.per_km ?? ""))
            setPerMile(String(initialData.per_mile ?? ""))
            setPerMinute(String(initialData.per_minute ?? ""))
            setMinFare(String(initialData.min_fare ?? ""))
            setPriceMultiplier(String(initialData.price_multiplier ?? "1.00"))
            setSurgeMultiplier(String(initialData.surge_multiplier ?? "1.00"))
            setStatus(initialData.status || "active")
        } else {
            setName("")
            setProduct("ride")
            setVehicleCategory("standard")
            setCountryCode("US")
            setCountry("United States")
            setCurrency("USD")
            setDistanceUnit("mile")
            setBaseFare("")
            setPerKm("")
            setPerMile("")
            setPerMinute("")
            setMinFare("")
            setPriceMultiplier("1.00")
            setSurgeMultiplier("1.00")
            setStatus("active")
        }

        setError("")
        setLoading(false)
    }, [isOpen, initialData])

    const handleCountryChange = (code: string) => {
        setCountryCode(code)

        const selected = getCountryOptions().find((c) => c.value === code)
        const countryName = selected?.label || code

        const defaults = countryDefaults[code]
        const autoCurrency = getCurrencyForCountry(code) || defaults?.currency || "USD"
        const autoUnit = defaults?.unit || (["US", "GB", "LR"].includes(code) ? "mile" : "km")

        setCountry(countryName)
        setCurrency(autoCurrency)
        setDistanceUnit(autoUnit)

        if (autoUnit === "mile") setPerKm("")
        if (autoUnit === "km") setPerMile("")
    }

    const parseNum = (value: string) => value === "" ? null : Number(value)

    const handleSubmit = async () => {
        if (!name.trim()) {
            setError("Pricing rule name is required.")
            return
        }

        if (!baseFare || !perMinute || !minFare) {
            setError("Base fare, per minute, and minimum fare are required.")
            return
        }

        if (distanceUnit === "mile" && !perMile) {
            setError("Per Mile is required for mile-based countries.")
            return
        }

        if (distanceUnit === "km" && !perKm) {
            setError("Per KM is required for kilometer-based countries.")
            return
        }

        setLoading(true)
        setError("")

        try {
            await onSave({
                name,
                product: product as any,
                vehicle_category: vehicleCategory as any,
                country,
                country_code: countryCode,
                currency,
                distance_unit: distanceUnit,
                base_fare: Number(baseFare),
                per_km: distanceUnit === "km" ? parseNum(perKm) : null,
                per_mile: distanceUnit === "mile" ? parseNum(perMile) : null,
                per_minute: Number(perMinute),
                min_fare: Number(minFare),
                price_multiplier: Number(priceMultiplier || "1"),
                surge_multiplier: Number(surgeMultiplier || "1"),
                status,
            })
            onClose()
        } catch (err: any) {
            console.error(err)
            if (err.response?.data?.errors) {
                const first = Object.keys(err.response.data.errors)[0]
                setError(err.response.data.errors[first][0])
            } else {
                setError(err.response?.data?.message || "Something went wrong.")
            }
        } finally {
            setLoading(false)
        }
    }

    const symbol = currencySymbol(currency)

    return (
        <Modal
            isOpen={isOpen}
            onClose={onClose}
            title={initialData ? "Edit Pricing Rule" : "New Pricing Rule"}
            description="Create reusable pricing rules for cities, zones, and products."
            icon={initialData ? <Pencil size={20} /> : <Plus size={20} />}
            size="lg"
            footer={
                <>
                    <ModalButton variant="secondary" onClick={onClose} disabled={loading}>Cancel</ModalButton>
                    <ModalButton variant="primary" onClick={handleSubmit} isLoading={loading}>
                        {initialData ? "Update Rule" : "Create Rule"}
                    </ModalButton>
                </>
            }
        >
            <div className="space-y-5">
                <ModalError message={error} />

                <ModalInput
                    label="Rule Name"
                    icon={<Tag size={16} />}
                    placeholder="USA Standard, Togo Courier..."
                    value={name}
                    onChange={setName}
                    required
                />

                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <ModalSelect label="Product" icon={<Truck size={16} />} value={product} onChange={setProduct} options={products} required />
                    <ModalSelect label="Vehicle Category" icon={<Car size={16} />} value={vehicleCategory} onChange={setVehicleCategory} options={vehicleCategories} required />
                    <ModalSelect label="Country" icon={<Globe size={16} />} value={countryCode} onChange={handleCountryChange} options={getCountryOptions()} required />
                    <ModalSelect
                        label="Status"
                        icon={<Tag size={16} />}
                        value={status}
                        onChange={(v) => setStatus(v as "active" | "inactive")}
                        options={[
                            { label: "Active", value: "active" },
                            { label: "Inactive", value: "inactive" },
                        ]}
                        required
                    />
                </div>

                <div className="rounded-2xl border border-tride-border bg-tride-hover/40 p-4 grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
                    <div>
                        <div className="text-tride-text-muted">Currency</div>
                        <div className="font-bold text-tride-text">{currency} ({symbol})</div>
                    </div>
                    <div>
                        <div className="text-tride-text-muted">Distance Unit</div>
                        <div className="font-bold text-tride-text">{distanceUnit === "mile" ? "Miles" : "Kilometers"}</div>
                    </div>
                    <div>
                        <div className="text-tride-text-muted">Country</div>
                        <div className="font-bold text-tride-text">{country}</div>
                    </div>
                </div>

                <div className="border border-tride-border rounded-2xl p-4 space-y-4">
                    <h3 className="text-sm font-black text-tride-text flex items-center gap-2">
                        <DollarSign size={16} /> Pricing ({currency})
                    </h3>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <ModalInput label="Base Fare" icon={<span>{symbol}</span>} type="number" value={baseFare} onChange={setBaseFare} placeholder="3.50" required />
                        {distanceUnit === "mile" ? (
                            <ModalInput label="Per Mile" icon={<span>{symbol}</span>} type="number" value={perMile} onChange={setPerMile} placeholder="1.25" required />
                        ) : (
                            <ModalInput label="Per KM" icon={<span>{symbol}</span>} type="number" value={perKm} onChange={setPerKm} placeholder="150" required />
                        )}
                        <ModalInput label="Per Minute" icon={<span>{symbol}</span>} type="number" value={perMinute} onChange={setPerMinute} placeholder="0.20" required />
                        <ModalInput label="Minimum Fare" icon={<span>{symbol}</span>} type="number" value={minFare} onChange={setMinFare} placeholder="7.00" required />
                        <ModalInput label="Price Multiplier" icon={<DollarSign size={16} />} type="number" value={priceMultiplier} onChange={setPriceMultiplier} placeholder="1.00" required />
                        <ModalInput label="Surge Multiplier" icon={<DollarSign size={16} />} type="number" value={surgeMultiplier} onChange={setSurgeMultiplier} placeholder="1.00" required />
                    </div>
                </div>
            </div>
        </Modal>
    )
}
