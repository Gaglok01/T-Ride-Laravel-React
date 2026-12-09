import { useState, useEffect } from "react"
import axios from "axios"
import { Autocomplete } from "@react-google-maps/api"
import { useGoogleMaps } from "@/providers/GoogleMapsProvider"
import { Navigation, Building, DollarSign, Tag, Plus, Pencil, MapPin, Radar } from "lucide-react"
import { Modal, ModalButton, ModalError, ModalInput, ModalSelect, ModalTextarea } from "@/components/ui/modal"
import { City } from "@/services/cityZoneService"

const CurrencyBadge = ({ code }: { code: string }) => (
    <span className="text-xs font-bold text-tride-text-muted min-w-[32px] text-center">
        {code}
    </span>
)

interface ServiceZoneData {
    id?: number
    city_id: number
    name: string
    description?: string
    center_lat?: number | string
    center_lng?: number | string
    radius_meters?: number | string
    demand_level?: string
    price_multiplier: number | string
    base_fare?: number | string
    per_km?: number | string
    per_minute?: number | string
    min_fare?: number | string
    surge_multiplier?: number | string
    dispatch_radius_meters?: number | string
    services?: string[]
    status: 'active' | 'inactive'
}

interface ServiceZoneModalProps {
    isOpen: boolean
    onClose: () => void
    onSave: (data: any) => Promise<void>
    initialData?: ServiceZoneData | null
    cities: City[]
}

export function ServiceZoneModal({ isOpen, onClose, onSave, initialData, cities }: ServiceZoneModalProps) {
    const { isLoaded } = useGoogleMaps()
    const [loading, setLoading] = useState(false)

const [useCityPricing, setUseCityPricing] = useState(true)
const [pricingRules, setPricingRules] = useState<PricingRule[]>([])
const [cityPricingRules, setCityPricingRules] = useState<any[]>([])
const [zonePricingAssignments, setZonePricingAssignments] = useState<Record<string,string>>({})
const [enabledOverrides, setEnabledOverrides] = useState<Record<string, boolean>>({})

const assignmentKey = (product: string, vehicle: string) => `${product}:${vehicle}`

const toggleOverride = (product: string, vehicle: string) => {
    const key = assignmentKey(product, vehicle)

    setEnabledOverrides(prev => ({
        ...prev,
        [key]: !prev[key],
    }))

    if (enabledOverrides[key]) {
        setZonePricingAssignments(prev => {
            const next = { ...prev }
            delete next[key]
            return next
        })
    }
}

const handleZonePricingAssignmentChange = (product: string, vehicle: string, ruleId: string) => {
    setZonePricingAssignments(prev => ({
        ...prev,
        [assignmentKey(product, vehicle)]: ruleId,
    }))
}
    const [error, setError] = useState("")
    const [autocomplete, setAutocomplete] = useState<google.maps.places.Autocomplete | null>(null)
    const [locationSearch, setLocationSearch] = useState("")
    const [placeId, setPlaceId] = useState("")
    const [formattedAddress, setFormattedAddress] = useState("")

    const [cityId, setCityId] = useState("")
    const [name, setName] = useState("")
    const [description, setDescription] = useState("")

    const [centerLat, setCenterLat] = useState("")
    const [centerLng, setCenterLng] = useState("")
    const [radiusMeters, setRadiusMeters] = useState("2500")
    const [dispatchRadiusMeters, setDispatchRadiusMeters] = useState("5000")
    const [demandLevel, setDemandLevel] = useState("normal")

    const [priceMultiplier, setPriceMultiplier] = useState("1.00")
    const [baseFare, setBaseFare] = useState("")
    const [perKm, setPerKm] = useState("")
    const [perMile, setPerMile] = useState("")
    const [perMinute, setPerMinute] = useState("")
    const [minFare, setMinFare] = useState("")
    const [surgeMultiplier, setSurgeMultiplier] = useState("1.00")

    const [services, setServices] = useState<string[]>([])
    const [availableServices, setAvailableServices] = useState<any[]>([])
    const [status, setStatus] = useState<'active' | 'inactive'>("active")

    
const loadZonePricingData = async (zoneId: number) => {
    try {
        const data = await cityZoneService.getServiceZonePricingRules(zoneId)

        setUseCityPricing(data.use_city_pricing)
        setPricingRules(data.pricing_rules || [])
        setCityPricingRules(data.city_rules || [])

        const assignments: Record<string,string> = {}

        for (const rule of (data.zone_rules || [])) {
            assignments[`${rule.product}:${rule.vehicle_type}`] = String(rule.pricing_rule_id)
        }

        setZonePricingAssignments(assignments)

        const enabled: Record<string, boolean> = {}
        Object.keys(assignments).forEach(key => {
            enabled[key] = true
        })
        setEnabledOverrides(enabled)
    } catch (e) {
        console.error("Unable to load zone pricing", e)
    }
}


useEffect(() => {
        if (!isOpen) return

        const defaultServices = [
            { id: "T-Go", name: "T-Go" },
            { id: "T-XL", name: "T-XL" },
            { id: "Courier", name: "Courier" },
            { id: "Delivery", name: "Delivery" },
            { id: "Rental", name: "Rental" },
        ]

        setAvailableServices(defaultServices)

        if (initialData) {
            setCityId(initialData.city_id ? String(initialData.city_id) : "")
            setName(initialData.name || "")
            setLocationSearch(initialData.name || "")
            setPlaceId((initialData as any).place_id || "")
            setFormattedAddress((initialData as any).formatted_address || "")
            setDescription(initialData.description || "")
            setCenterLat(initialData.center_lat ? String(initialData.center_lat) : "")
            setCenterLng(initialData.center_lng ? String(initialData.center_lng) : "")
            setRadiusMeters(initialData.radius_meters ? String(initialData.radius_meters) : "2500")
            setDispatchRadiusMeters(initialData.dispatch_radius_meters ? String(initialData.dispatch_radius_meters) : "5000")
            setDemandLevel(initialData.demand_level || "normal")
            setPriceMultiplier(initialData.price_multiplier ? String(initialData.price_multiplier) : "1.00")
            setBaseFare(initialData.base_fare ? String(initialData.base_fare) : "")
            setPerKm(initialData.per_km ? String(initialData.per_km) : "")
            setPerMile(initialData.per_mile ? String(initialData.per_mile) : "")
            setPerMinute(initialData.per_minute ? String(initialData.per_minute) : "")
            setMinFare(initialData.min_fare ? String(initialData.min_fare) : "")
            setSurgeMultiplier(initialData.surge_multiplier ? String(initialData.surge_multiplier) : "1.00")
            setServices(initialData.services || [])
            setStatus(initialData.status || "active")
        } else {
            const firstCity = cities[0]
            setCityId(firstCity ? String(firstCity.id) : "")
            setName("")
            setLocationSearch("")
            setPlaceId("")
            setFormattedAddress("")
            setDescription("")
            setCenterLat(firstCity?.lat ? String(firstCity.lat) : "")
            setCenterLng(firstCity?.lng ? String(firstCity.lng) : "")
            setRadiusMeters("2500")
            setDispatchRadiusMeters("5000")
            setDemandLevel("normal")
            setPriceMultiplier("1.00")
            setBaseFare("")
            setPerKm("")
            setPerMile("")
            setPerMinute("")
            setMinFare("")
            setSurgeMultiplier("1.00")
            setServices(firstCity?.services || [])
            setStatus("active")
        }

        setError("")
        setLoading(false)
    }, [isOpen, initialData, cities])

    const handleCityChange = (id: string) => {
        setCityId(id)
        const city = cities.find(c => String(c.id) === id)
        if (city) {
            setCenterLat(city.lat ? String(city.lat) : "")
            setCenterLng(city.lng ? String(city.lng) : "")
            setServices(city.services || [])
        }
    }

    const handlePlaceChanged = () => {
        if (!autocomplete) return

        const place = autocomplete.getPlace()

        if (!place.geometry?.location) {
            setError("Please select a valid zone from Google suggestions.")
            return
        }

        setName(place.name || "")
        setCenterLat(String(place.geometry.location.lat()))
        setCenterLng(String(place.geometry.location.lng()))
        setPlaceId(place.place_id || "")
        setFormattedAddress(place.formatted_address || "")
        setLocationSearch(place.formatted_address || place.name || "")
    }

    const handleServiceToggle = (service: string) => {
        setServices(services.includes(service) ? services.filter(s => s !== service) : [...services, service])
    }

    const parseNum = (value: string) => value === "" ? null : Number(value)

    const handleSubmit = async () => {
        if (!cityId || !name || !centerLat || !centerLng || !priceMultiplier) {
            setError("City, valid zone location, and price multiplier are required.")
            return
        }

        setLoading(true)
        setError("")

        try {
            await onSave({
                city_id: parseInt(cityId),
                name,
                description: description || formattedAddress || null,
                place_id: placeId || null,
                formatted_address: formattedAddress || null,
                center_lat: parseNum(centerLat),
                center_lng: parseNum(centerLng),
                radius_meters: parseNum(radiusMeters),
                dispatch_radius_meters: parseNum(dispatchRadiusMeters),
                demand_level: demandLevel || "normal",
                price_multiplier: parseFloat(priceMultiplier || "1"),
                base_fare: parseNum(baseFare),
                per_km: parseNum(perKm),
                per_mile: parseNum(perMile),
                per_minute: parseNum(perMinute),
                min_fare: parseNum(minFare),
                surge_multiplier: parseFloat(surgeMultiplier || "1"),
                services,
                status,
            })
            onClose()
        } catch (err: any) {
            console.error(err)
            if (err.response?.data?.errors) {
                const firstErrorKey = Object.keys(err.response.data.errors)[0]
                setError(err.response.data.errors[firstErrorKey][0])
            } else {
                setError(err.response?.data?.message || "Something went wrong. Please try again.")
            }
        } finally {
            setLoading(false)
        }
    }

    const selectedCurrency = cities.find((c: any) => String(c.id) === String(cityId))?.currency || 'USD'

    return (
        <Modal
            isOpen={isOpen}
            onClose={onClose}
            title={initialData ? "Edit Service Zone" : "Add Service Zone"}
            description="Configure city zone, pricing, dispatch radius, surge, and enabled services."
            icon={initialData ? <Pencil size={20} /> : <Plus size={20} />}
            size="lg"
            footer={
                <>
                    <ModalButton variant="secondary" onClick={onClose} disabled={loading}>Cancel</ModalButton>
                    <ModalButton variant="primary" onClick={handleSubmit} isLoading={loading}>
                        {initialData ? "Update Zone" : "Add Zone"}
                    </ModalButton>
                </>
            }
        >
            <div className="space-y-5">
                <ModalError message={error} />

                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <ModalSelect
                        label="City"
                        placeholder="Select City"
                        value={cityId}
                        onChange={handleCityChange}
                        options={cities.map(city => ({
                            label: `${city.name}${city.state ? ', ' + city.state : ''}, ${city.country}`,
                            value: String(city.id)
                        }))}
                        required
                        icon={<Building size={16} />}
                    />

                    <div>
                        <label className="text-sm font-medium text-tride-text mb-2 block">Search Zone</label>
                        {isLoaded ? (
                            <Autocomplete onLoad={setAutocomplete} onPlaceChanged={handlePlaceChanged}>
                                <div className="relative">
                                    <Navigation size={16} className="absolute left-4 top-1/2 -translate-y-1/2 text-tride-text-muted" />
                                    <input
                                        value={locationSearch}
                                        onChange={(e) => setLocationSearch(e.target.value)}
                                        placeholder="Search Downtown Omaha, Airport, Old Market..."
                                        className="w-full bg-tride-card border border-tride-border rounded-xl text-tride-text focus:outline-none focus:border-tride-yellow focus:ring-1 focus:ring-tride-yellow transition-all placeholder-tride-text-muted pl-11 pr-4 py-3"
                                    />
                                </div>
                            </Autocomplete>
                        ) : (
                            <div className="text-sm text-tride-text-muted">Loading Google Places...</div>
                        )}
                        <div className="mt-2 text-xs text-tride-text-muted">
                            Selected: {name || "-"} {formattedAddress ? `• ${formattedAddress}` : ""}
                        </div>
                    </div>
                </div>

                <ModalTextarea
                    label="Description"
                    placeholder="Optional description of this zone..."
                    value={description}
                    onChange={setDescription}
                    rows={2}
                />

                <div className="border border-tride-border rounded-2xl p-4 space-y-4">
                    <h3 className="text-sm font-black text-tride-text flex items-center gap-2">
                        <DollarSign size={16} /> Pricing Source
                    </h3>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <button
                            type="button"
                            onClick={() => setUseCityPricing(true)}
                            className={`rounded-xl border p-4 text-left transition-all ${
                                useCityPricing
                                    ? "border-tride-yellow bg-tride-yellow/10 text-tride-text"
                                    : "border-tride-border bg-tride-hover/40 text-tride-text-muted"
                            }`}
                        >
                            <div className="font-bold">Use City Pricing</div>
                            <div className="text-xs mt-1">Inherit default pricing rules from the selected city.</div>
                        </button>

                        <button
                            type="button"
                            onClick={() => setUseCityPricing(false)}
                            className={`rounded-xl border p-4 text-left transition-all ${
                                !useCityPricing
                                    ? "border-tride-yellow bg-tride-yellow/10 text-tride-text"
                                    : "border-tride-border bg-tride-hover/40 text-tride-text-muted"
                            }`}
                        >
                            <div className="font-bold">Override Pricing</div>
                            <div className="text-xs mt-1">Use special pricing rules for this zone.</div>
                        </button>
                    </div>
                </div>


                {useCityPricing && (
                    <div className="border border-green-500/20 bg-green-500/5 rounded-2xl p-4 mt-4">
                        <div className="flex items-center justify-between mb-4">
                            <div>
                                <h3 className="text-sm font-black text-tride-text">
                                    Current City Pricing
                                </h3>
                                <p className="text-xs text-tride-text-muted">
                                    These pricing rules are inherited automatically from the selected city.
                                </p>
                            </div>

                            <span className="px-3 py-1 rounded-full text-xs font-bold bg-green-500/20 text-green-400">
                                Inherited
                            </span>
                        </div>

                        <div className="space-y-3">
                            {cityPricingRules.length === 0 ? (
                                <div className="text-sm text-tride-text-muted">
                                    This city does not have default pricing rules yet.
                                </div>
                            ) : (
                                cityPricingRules.map((item:any) => (
                                    <div
                                        key={`${item.product}-${item.vehicle_type}`}
                                        className="flex items-center justify-between rounded-xl bg-tride-hover/40 px-4 py-3 border border-tride-border"
                                    >
                                        <div>
                                            <div className="font-semibold text-tride-text">
                                                {item.product.toUpperCase()} · {item.vehicle_type}
                                            </div>

                                            <div className="text-xs text-tride-text-muted">
                                                {item.pricing_rule?.name}
                                            </div>
                                        </div>

                                        <div className="text-right">
                                            <div className="text-xs text-tride-text-muted">
                                                {item.pricing_rule?.currency} /
                                                {" "}
                                                {item.pricing_rule?.distance_unit}
                                            </div>

                                            <span className="inline-block mt-1 px-2 py-1 rounded-full bg-green-500/20 text-green-400 text-[11px] font-bold">
                                                Inherited
                                            </span>
                                        </div>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                )}

                <div className="border border-tride-border rounded-2xl p-4 space-y-4">
                    <h3 className="text-sm font-black text-tride-text flex items-center gap-2">
                        <MapPin size={16} /> Geo / Dispatch
                    </h3>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <ModalInput label="Center Latitude" icon={<MapPin size={16} />} type="number" value={centerLat} onChange={setCenterLat} placeholder="41.2565" />
                        <ModalInput label="Center Longitude" icon={<MapPin size={16} />} type="number" value={centerLng} onChange={setCenterLng} placeholder="-95.9345" />
                        <ModalInput label="Zone Radius (meters)" icon={<Radar size={16} />} type="number" value={radiusMeters} onChange={setRadiusMeters} placeholder="2500" />
                        <ModalInput label="Dispatch Radius (meters)" icon={<Radar size={16} />} type="number" value={dispatchRadiusMeters} onChange={setDispatchRadiusMeters} placeholder="5000" />
                    </div>
                    <ModalSelect
                        label="Demand Level"
                        placeholder="Demand Level"
                        value={demandLevel}
                        onChange={setDemandLevel}
                        options={[
                            { label: "Low", value: "low" },
                            { label: "Normal", value: "normal" },
                            { label: "High", value: "high" },
                            { label: "Peak", value: "peak" },
                        ]}
                        icon={<Tag size={16} />}
                    />
                </div>

                <div className="border border-tride-border rounded-2xl p-4 space-y-4">
                    <h3 className="text-sm font-black text-tride-text flex items-center gap-2">
                        <DollarSign size={16} /> Pricing ({selectedCurrency})
                    </h3>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <ModalInput label="Base Fare" icon={<CurrencyBadge code={selectedCurrency} />} type="number" value={baseFare} onChange={setBaseFare} placeholder="3.50" />
                        <ModalInput label="Per KM" icon={<CurrencyBadge code={selectedCurrency} />} type="number" value={perKm} onChange={setPerKm} placeholder="0.80" />
                        <ModalInput label="Per Mile" icon={<CurrencyBadge code={selectedCurrency} />} type="number" value={perMile} onChange={setPerMile} placeholder="1.25" />
                        <ModalInput label="Per Minute" icon={<CurrencyBadge code={selectedCurrency} />} type="number" value={perMinute} onChange={setPerMinute} placeholder="0.20" />
                        <ModalInput label="Minimum Fare" icon={<CurrencyBadge code={selectedCurrency} />} type="number" value={minFare} onChange={setMinFare} placeholder="7.00" />
                        <ModalInput label="Price Multiplier" icon={<DollarSign size={16} />} type="number" value={priceMultiplier} onChange={setPriceMultiplier} placeholder="1.00" required />
                        <ModalInput label="Surge Multiplier" icon={<DollarSign size={16} />} type="number" value={surgeMultiplier} onChange={setSurgeMultiplier} placeholder="1.00" />
                    </div>
                </div>

                <div>
                    <label className="block text-sm font-medium text-white/70 mb-2">Services Enabled In This Zone</label>
                    <div className="flex flex-wrap gap-2">
                        {availableServices.map((service: any) => {
                            const serviceName = service.type_name || service.name || service.label
                            if (!serviceName) return null

                            return (
                                <button
                                    key={service.id || serviceName}
                                    type="button"
                                    onClick={() => handleServiceToggle(serviceName)}
                                    className={`px-3 py-1.5 rounded-lg text-sm font-medium transition-all ${
                                        services.includes(serviceName)
                                            ? 'bg-blue-500/30 text-blue-400 border border-blue-500/50'
                                            : 'bg-white/5 text-white/60 border border-white/10 hover:bg-white/10'
                                    }`}
                                >
                                    {serviceName}
                                </button>
                            )
                        })}

                        {availableServices.length === 0 && (
                            <span className="text-sm text-tride-text-muted">No services found. Add services in Driver Types first.</span>
                        )}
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
