import { useState, useEffect } from "react"
import { Building, Globe, Clock, DollarSign, Tag, Plus, Pencil, MapPin } from "lucide-react"
import { Autocomplete } from "@react-google-maps/api"
import { Modal, ModalButton, ModalError, ModalSelect } from "@/components/ui/modal"
import { getCountryOptions, getTimezoneOptions, getCurrencyForCountry } from "@/data/countries-cities"
import { useGoogleMaps } from "@/providers/GoogleMapsProvider"
import pricingRuleService, { PricingRule } from "@/services/pricingRuleService"

interface CityData {
    id?: number
    name: string
    country: string
    country_code?: string
    state?: string
    state_code?: string
    lat?: number | string
    lng?: number | string
    place_id?: string
    timezone?: string
    currency?: string
    services?: string[]
    status: 'active' | 'inactive'
}

interface CityModalProps {
    isOpen: boolean
    onClose: () => void
    onSave: (data: any) => Promise<void>
    initialData?: CityData | null
}

const availableServices = ["T-Go", "Delivery", "Courier", "Rental"]

export function CityModal({ isOpen, onClose, onSave, initialData }: CityModalProps) {
    const { isLoaded } = useGoogleMaps()
    const [loading, setLoading] = useState(false)
    const [error, setError] = useState("")
    const [autocomplete, setAutocomplete] = useState<google.maps.places.Autocomplete | null>(null)

    const [locationSearch, setLocationSearch] = useState("")
    const [name, setName] = useState("")
    const [country, setCountry] = useState("")
    const [countryCode, setCountryCode] = useState("")
    const [stateName, setStateName] = useState("")
    const [stateCode, setStateCode] = useState("")
    const [lat, setLat] = useState<string>("")
    const [lng, setLng] = useState<string>("")
    const [placeId, setPlaceId] = useState("")
    const [timezone, setTimezone] = useState("")
    const [currency, setCurrency] = useState("")
    const [services, setServices] = useState<string[]>([])
    const [status, setStatus] = useState<'active' | 'inactive'>("active")
    const [pricingRules, setPricingRules] = useState<PricingRule[]>([])
    const [cityPricingAssignments, setCityPricingAssignments] = useState<Record<string, string>>({})

    const loadPricingRulesForCityModal = async () => {
        try {
            const rules = await pricingRuleService.getPricingRules({ status: "active" })
            setPricingRules(rules)
        } catch (e) {
            console.error("Failed to load pricing rules", e)
        }
    }

    useEffect(() => {
        if (!isOpen) return
        loadPricingRulesForCityModal()

        if (initialData) {
            setName(initialData.name || "")
            setCountry(initialData.country || "")
            setCountryCode(initialData.country_code || "")
            setStateName(initialData.state || "")
            setStateCode(initialData.state_code || "")
            setLat(initialData.lat ? String(initialData.lat) : "")
            setLng(initialData.lng ? String(initialData.lng) : "")
            setPlaceId(initialData.place_id || "")
            setTimezone(initialData.timezone || "")
            setCurrency(initialData.currency || "")
            setServices(initialData.services || [])
            setStatus(initialData.status || "active")
            setCityPricingAssignments({})
            setLocationSearch([initialData.name, initialData.state, initialData.country].filter(Boolean).join(", "))
        } else {
            setLocationSearch("")
            setName("")
            setCountry("")
            setCountryCode("")
            setStateName("")
            setStateCode("")
            setLat("")
            setLng("")
            setPlaceId("")
            setTimezone("")
            setCurrency("")
            setServices([])
            setStatus("active")
            setCityPricingAssignments({})
        }

        setError("")
        setLoading(false)
    }, [isOpen, initialData])

    const getAddressPart = (components: google.maps.GeocoderAddressComponent[] | undefined, type: string, short = false) => {
        const part = components?.find(c => c.types.includes(type))
        return short ? part?.short_name || "" : part?.long_name || ""
    }

    const fallbackCurrency = (code: string) => {
        const map: Record<string, string> = {
            US: "USD",
            TG: "XOF",
            GH: "GHS",
            NG: "NGN",
            KE: "KES",
            BJ: "XOF",
            CI: "XOF",
            SN: "XOF",
            BF: "XOF",
            ML: "XOF",
            NE: "XOF",
        }
        return map[code] || ""
    }

    const fallbackTimezone = (code: string, stateCode?: string) => {
        if (code === "TG") return "Africa/Lome"
        if (code === "GH") return "Africa/Accra"
        if (code === "NG") return "Africa/Lagos"
        if (code === "KE") return "Africa/Nairobi"
        if (code === "BJ") return "Africa/Porto-Novo"
        if (code === "US") {
            if (["NE", "IA", "TX", "IL"].includes(stateCode || "")) return "America/Chicago"
            if (["CA", "WA", "OR", "NV"].includes(stateCode || "")) return "America/Los_Angeles"
            if (["NY", "FL", "GA", "MA", "PA"].includes(stateCode || "")) return "America/New_York"
            if (["CO", "AZ", "UT"].includes(stateCode || "")) return "America/Denver"
        }
        return ""
    }

    const handlePlaceChanged = () => {
        if (!autocomplete) return

        const place = autocomplete.getPlace()
        if (!place.geometry?.location) {
            setError("Please select a valid city from Google suggestions.")
            return
        }

        const components = place.address_components
        const city =
            getAddressPart(components, "locality") ||
            getAddressPart(components, "postal_town") ||
            getAddressPart(components, "administrative_area_level_2") ||
            place.name ||
            ""

        const state = getAddressPart(components, "administrative_area_level_1")
        const stateShort = getAddressPart(components, "administrative_area_level_1", true)
        const countryName = getAddressPart(components, "country")
        const countryShort = getAddressPart(components, "country", true)

        setName(city)
        setStateName(state)
        setStateCode(stateShort)
        setCountry(countryName)
        setCountryCode(countryShort)
        setLat(String(place.geometry.location.lat()))
        setLng(String(place.geometry.location.lng()))
        setPlaceId(place.place_id || "")
        const tzOptions = getTimezoneOptions(countryShort).length ? getTimezoneOptions(countryShort) : getTimezoneOptions(countryName)
        const stateTimezone = fallbackTimezone(countryShort, stateShort)
        const autoTimezone = stateTimezone || tzOptions[0]?.value || ""
        const autoCurrency = getCurrencyForCountry(countryShort) || getCurrencyForCountry(countryName) || fallbackCurrency(countryShort)

        setTimezone(autoTimezone)
        setCurrency(autoCurrency)
        setLocationSearch(place.formatted_address || [city, state, countryName].filter(Boolean).join(", "))
    }

    const handleServiceToggle = (service: string) => {
        setServices(services.includes(service) ? services.filter(s => s !== service) : [...services, service])
    }

    const pricingProducts = [
        { label: "Ride", product: "ride", vehicles: ["standard", "xl", "premium"] },
        { label: "Courier", product: "courier", vehicles: ["standard"] },
        { label: "Delivery", product: "delivery", vehicles: ["standard"] },
        { label: "Rental", product: "rental", vehicles: ["standard", "suv", "van"] },
    ]

    const filteredPricingRules = (product: string, vehicle: string) => {
        const exact = pricingRules.filter((rule: any) =>
            rule.product === product && rule.vehicle_category === vehicle
        )

        if (exact.length > 0) return exact

        return pricingRules.filter((rule: any) => rule.product === product)
    }

    const assignmentKey = (product: string, vehicle: string) => `${product}:${vehicle}`

    const handlePricingAssignmentChange = (product: string, vehicle: string, ruleId: string) => {
        setCityPricingAssignments({
            ...cityPricingAssignments,
            [assignmentKey(product, vehicle)]: ruleId,
        })
    }


    const handleSubmit = async () => {
        if (!name || !country || !lat || !lng) {
            setError("Please select a valid city from Google Places.")
            return
        }

        setLoading(true)
        setError("")

        try {
            await onSave({
                name,
                country,
                country_code: countryCode || null,
                state: stateName || null,
                state_code: stateCode || null,
                lat,
                lng,
                place_id: placeId || null,
                timezone: timezone || null,
                currency: currency || null,
                services,
                status,
                pricing_assignments: Object.entries(cityPricingAssignments)
                    .filter(([_, ruleId]) => ruleId)
                    .map(([key, ruleId]) => {
                        const [product, vehicle_type] = key.split(":")
                        return {
                            product,
                            vehicle_type,
                            pricing_rule_id: Number(ruleId),
                            is_default: true,
                        }
                    }),
            })
            onClose()
        } catch (err: any) {
            console.error(err)
            setError(err.response?.data?.message || "Something went wrong. Please try again.")
        } finally {
            setLoading(false)
        }
    }

    return (
        <Modal
            isOpen={isOpen}
            onClose={onClose}
            title={initialData ? "Edit City" : "Add New City"}
            description="Select a real operational city using Google Places."
            icon={initialData ? <Pencil size={20} /> : <Plus size={20} />}
            size="lg"
            footer={
                <>
                    <ModalButton variant="secondary" onClick={onClose} disabled={loading}>Cancel</ModalButton>
                    <ModalButton variant="primary" onClick={handleSubmit} isLoading={loading}>
                        {initialData ? "Update City" : "Add City"}
                    </ModalButton>
                </>
            }
        >
            <div className="space-y-4">
                <ModalError message={error} />

                <div>
                    <label className="text-sm font-medium text-tride-text mb-2 block">Search City</label>
                    {isLoaded ? (
                        <Autocomplete
                            onLoad={setAutocomplete}
                            onPlaceChanged={handlePlaceChanged}
                            options={{ types: ["(cities)"] }}
                        >
                            <div className="relative">
                                <MapPin size={16} className="absolute left-4 top-1/2 -translate-y-1/2 text-tride-text-muted" />
                                <input
                                    value={locationSearch}
                                    onChange={(e) => setLocationSearch(e.target.value)}
                                    placeholder="Search Omaha, Lomé, Accra..."
                                    className="w-full bg-tride-card border border-tride-border rounded-xl text-tride-text focus:outline-none focus:border-tride-yellow focus:ring-1 focus:ring-tride-yellow transition-all placeholder-tride-text-muted pl-11 pr-4 py-3"
                                />
                            </div>
                        </Autocomplete>
                    ) : (
                        <div className="text-sm text-tride-text-muted">Loading Google Places...</div>
                    )}
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <Info label="City" value={name} icon={<Building size={16} />} />
                    <Info label="State / Province" value={stateName || "-"} icon={<MapPin size={16} />} />
                    <Info label="Country" value={country || "-"} icon={<Globe size={16} />} />
                    <Info label="Coordinates" value={lat && lng ? `${Number(lat).toFixed(5)}, ${Number(lng).toFixed(5)}` : "-"} icon={<MapPin size={16} />} />
                </div>

                <ModalSelect
                    label="Timezone"
                    icon={<Clock size={16} />}
                    placeholder={country ? "Select timezone" : "Select city first"}
                    value={timezone}
                    onChange={setTimezone}
                    options={(getTimezoneOptions(countryCode).length ? getTimezoneOptions(countryCode) : getTimezoneOptions(country))}
                    disabled={!country}
                    enableSearch={true}
                />

                <div className="border border-tride-border rounded-2xl p-4 space-y-4">
                    <h3 className="text-sm font-black text-tride-text flex items-center gap-2">
                        <DollarSign size={16} /> Default Pricing Rules
                    </h3>
                    <p className="text-xs text-tride-text-muted">
                        Assign reusable pricing rules for this city. Zones can inherit these rules or override them later.
                    </p>

                    <div className="space-y-4">
                        {pricingProducts.map((group) => (
                            <div key={group.product} className="rounded-xl bg-tride-hover/40 border border-tride-border p-3">
                                <div className="text-sm font-bold text-tride-text mb-3">{group.label}</div>

                                <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    {group.vehicles.map((vehicle) => {
                                        const key = assignmentKey(group.product, vehicle)
                                        const options = filteredPricingRules(group.product, vehicle).map((rule: any) => ({
                                            label: `${rule.name} (${rule.currency}/${rule.distance_unit})`,
                                            value: String(rule.id),
                                        }))

                                        return (
                                            <ModalSelect
                                                key={key}
                                                label={`${vehicle.charAt(0).toUpperCase() + vehicle.slice(1)}`}
                                                placeholder={options.length ? "Select pricing rule" : "No matching pricing rule"}
                                                value={cityPricingAssignments[key] || ""}
                                                onChange={(val) => handlePricingAssignmentChange(group.product, vehicle, val)}
                                                options={options}
                                                disabled={options.length === 0}
                                                icon={<DollarSign size={16} />}
                                            />
                                        )
                                    })}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                <ModalSelect
                    label="Currency"
                    icon={<DollarSign size={16} />}
                    placeholder="Select currency"
                    value={currency}
                    onChange={setCurrency}
                    options={[
                        { label: "USD", value: "USD" },
                        { label: "XOF", value: "XOF" },
                        { label: "GHS", value: "GHS" },
                        { label: "NGN", value: "NGN" },
                        { label: "KES", value: "KES" },
                    ]}
                    enableSearch={true}
                />

                <div>
                    <label className="block text-sm font-medium text-white/70 mb-2">Services</label>
                    <div className="flex flex-wrap gap-2">
                        {availableServices.map(service => (
                            <button
                                key={service}
                                type="button"
                                onClick={() => handleServiceToggle(service)}
                                className={`px-3 py-1.5 rounded-lg text-sm font-medium transition-all ${
                                    services.includes(service)
                                        ? 'bg-blue-500/30 text-blue-400 border border-blue-500/50'
                                        : 'bg-white/5 text-white/60 border border-white/10 hover:bg-white/10'
                                }`}
                            >
                                {service}
                            </button>
                        ))}
                    </div>
                </div>

                <ModalSelect
                    label="Status"
                    placeholder="Select Status"
                    value={status}
                    onChange={(val) => setStatus(val as 'active' | 'inactive')}
                    options={[
                        { label: "Active", value: "active" },
                        { label: "Inactive", value: "inactive" }
                    ]}
                    required
                    icon={<Tag size={16} />}
                />
            </div>
        </Modal>
    )
}

function Info({ label, value, icon }: { label: string, value: string, icon: React.ReactNode }) {
    return (
        <div className="bg-tride-card border border-tride-border rounded-xl px-4 py-3">
            <div className="flex items-center gap-2 text-xs text-tride-text-muted mb-1">{icon}{label}</div>
            <div className="text-sm font-bold text-tride-text">{value || "-"}</div>
        </div>
    )
}
