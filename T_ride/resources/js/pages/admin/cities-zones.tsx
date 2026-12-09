
import { useState, useEffect } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import { 
    Search, Filter, Plus, Eye, Edit, Trash2, Map as MapIcon, 
    Navigation, Globe, Car, Layout, Building, Plane, 
    Train, ShieldAlert, CheckCircle, XCircle, Loader2 
} from "lucide-react"
import { Button, IconButton } from "@/components/ui/button"
import { Dropdown } from "@/components/ui/dropdown"

import { Link, router } from "@inertiajs/react"
import { DeleteConfirmationModal } from "@/components/admin/DeleteConfirmationModal"
import { StatusConfirmationModal } from "@/components/admin/StatusConfirmationModal"
import { CityModal } from "@/components/admin/CityModal"
import { ServiceZoneModal } from "@/components/admin/ServiceZoneModal"
import { TransportationHubModal } from "@/components/admin/TransportationHubModal"
import { RestrictedAreaModal } from "@/components/admin/RestrictedAreaModal"
import { ExpansionPlanModal } from "@/components/admin/ExpansionPlanModal"
import cityZoneService, { 
    City, ServiceZone, TransportationHub, RestrictedArea, ExpansionPlan 
} from "@/services/cityZoneService"
import { GoogleMap, Marker } from "@react-google-maps/api"
import { useGoogleMaps } from "@/providers/GoogleMapsProvider"

export default function CitiesZonesPage() {
    const [activeTab, setActiveTab] = useState("Cities")
    const [searchTerm, setSearchTerm] = useState("")
    const [loading, setLoading] = useState(false)

    // Data states
    const [cities, setCities] = useState<City[]>([])
    const [serviceZones, setServiceZones] = useState<ServiceZone[]>([])
    const [transportationHubs, setTransportationHubs] = useState<TransportationHub[]>([])
    const [restrictedAreas, setRestrictedAreas] = useState<RestrictedArea[]>([])
    const [expansionPlans, setExpansionPlans] = useState<ExpansionPlan[]>([])

    // Stats state
    const [stats, setStats] = useState({
        active_cities: 0,
        total_zones: 0,
        total_countries: 0,
        total_hubs: 0,
        restricted_areas: 0,
    })

    // Delete Modal states
    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false)
    const [itemToDelete, setItemToDelete] = useState<any>(null)
    const [deleteType, setDeleteType] = useState("") 

    // Status Modal states
    const [isStatusModalOpen, setIsStatusModalOpen] = useState(false)
    const [itemToToggle, setItemToToggle] = useState<any>(null)
    const [statusToggleType, setStatusToggleType] = useState("")

    // Create/Edit Modal states
    const [isCityModalOpen, setIsCityModalOpen] = useState(false)
    const [editingCity, setEditingCity] = useState<City | null>(null)

    const [isZoneModalOpen, setIsZoneModalOpen] = useState(false)
    const [editingZone, setEditingZone] = useState<ServiceZone | null>(null)

    const [isHubModalOpen, setIsHubModalOpen] = useState(false)
    const [editingHub, setEditingHub] = useState<TransportationHub | null>(null)

    const [isAreaModalOpen, setIsAreaModalOpen] = useState(false)
    const [editingArea, setEditingArea] = useState<RestrictedArea | null>(null)

    const [isPlanModalOpen, setIsPlanModalOpen] = useState(false)
    const [editingPlan, setEditingPlan] = useState<ExpansionPlan | null>(null)

    const tabs = [
        "Cities", "Service Zones", "Geo-Fencing", "Airports & Stations", "Restricted Areas", "Expansion Planning"
    ]

    // Fetch data on component mount and tab change
    useEffect(() => {
        fetchData()
    }, [activeTab])

    // Also fetch cities when opening modals that need city list
    useEffect(() => {
        if (isZoneModalOpen || isHubModalOpen || isAreaModalOpen) {
            if (cities.length === 0) {
                cityZoneService.getCities().then(response => setCities(response.data))
            }
        }
    }, [isZoneModalOpen, isHubModalOpen, isAreaModalOpen])

    const fetchData = async () => {
        setLoading(true)
        try {
            switch (activeTab) {
                case "Cities":
                    const citiesResponse = await cityZoneService.getCities()
                    setCities(citiesResponse.data)
                    setStats({
                        active_cities: citiesResponse.stats.active_cities,
                        total_zones: citiesResponse.stats.total_zones,
                        total_countries: citiesResponse.stats.total_countries,
                        total_hubs: 0,
                        restricted_areas: 0,
                    })
                    break
                case "Service Zones":
                    const zones = await cityZoneService.getServiceZones()
                    setServiceZones(zones)
                    // Also fetch cities for the dropdown
                    if (cities.length === 0) {
                        const citiesRes = await cityZoneService.getCities()
                        setCities(citiesRes.data)
                    }
                    break
                case "Airports & Stations":
                    const hubs = await cityZoneService.getTransportationHubs()
                    setTransportationHubs(hubs)
                    break
                case "Restricted Areas":
                    const areas = await cityZoneService.getRestrictedAreas()
                    setRestrictedAreas(areas)
                    break
                case "Expansion Planning":
                    const plans = await cityZoneService.getExpansionPlans()
                    setExpansionPlans(plans)
                    break
            }
        } catch (error) {
            console.error("Error fetching data:", error)
        } finally {
            setLoading(false)
        }
    }

    const handleDelete = (item: any, type: string) => {
        setItemToDelete(item)
        setDeleteType(type)
        setIsDeleteModalOpen(true)
    }

    const handleStatusToggle = (item: any, type: string) => {
        setItemToToggle(item)
        setStatusToggleType(type)
        setIsStatusModalOpen(true)
    }

    const handleEdit = (item: any, type: string) => {
        switch (type) {
            case 'City':
                setEditingCity(item)
                setIsCityModalOpen(true)
                break
            case 'Zone':
                setEditingZone(item)
                setIsZoneModalOpen(true)
                break
            case 'Hub':
                setEditingHub(item)
                setIsHubModalOpen(true)
                break
            case 'Area':
                setEditingArea(item)
                setIsAreaModalOpen(true)
                break
            case 'Plan':
                setEditingPlan(item)
                setIsPlanModalOpen(true)
                break
        }
    }

    const confirmDelete = async () => {
        try {
            switch (deleteType) {
                case 'City':
                    await cityZoneService.deleteCity(itemToDelete.id)
                    setCities(cities.filter(c => c.id !== itemToDelete.id))
                    break
                case 'Zone':
                    await cityZoneService.deleteServiceZone(itemToDelete.id)
                    setServiceZones(serviceZones.filter(z => z.id !== itemToDelete.id))
                    break
                case 'Hub':
                    await cityZoneService.deleteTransportationHub(itemToDelete.id)
                    setTransportationHubs(transportationHubs.filter(h => h.id !== itemToDelete.id))
                    break
                case 'Area':
                    await cityZoneService.deleteRestrictedArea(itemToDelete.id)
                    setRestrictedAreas(restrictedAreas.filter(a => a.id !== itemToDelete.id))
                    break
                case 'Plan':
                    await cityZoneService.deleteExpansionPlan(itemToDelete.id)
                    setExpansionPlans(expansionPlans.filter(p => p.id !== itemToDelete.id))
                    break
            }
        } catch (error) {
            console.error("Error deleting:", error)
        }
        setIsDeleteModalOpen(false)
        setItemToDelete(null)
    }

    const confirmStatusToggle = async () => {
        const newStatus = itemToToggle.status === 'active' ? 'inactive' : 'active'
        try {
            switch (statusToggleType) {
                case 'City':
                    await cityZoneService.updateCityStatus(itemToToggle.id, newStatus)
                    setCities(cities.map(c => c.id === itemToToggle.id ? { ...c, status: newStatus } : c))
                    break
                case 'Zone':
                    await cityZoneService.updateServiceZoneStatus(itemToToggle.id, newStatus)
                    setServiceZones(serviceZones.map(z => z.id === itemToToggle.id ? { ...z, status: newStatus } : z))
                    break
                case 'Hub':
                    await cityZoneService.updateTransportationHubStatus(itemToToggle.id, newStatus)
                    setTransportationHubs(transportationHubs.map(h => h.id === itemToToggle.id ? { ...h, status: newStatus } : h))
                    break
                case 'Area':
                    await cityZoneService.updateRestrictedAreaStatus(itemToToggle.id, newStatus)
                    setRestrictedAreas(restrictedAreas.map(a => a.id === itemToToggle.id ? { ...a, status: newStatus } : a))
                    break
            }
        } catch (error) {
            console.error("Error updating status:", error)
        }
        setIsStatusModalOpen(false)
        setItemToToggle(null)
    }

    // Save handlers for create/edit modals
    const handleSaveCity = async (data: any) => {
        const pricingAssignments = data.pricing_assignments || []
        const cityData = { ...data }
        delete cityData.pricing_assignments

        let savedCity

        if (editingCity) {
            savedCity = await cityZoneService.updateCity(editingCity.id, cityData)
            setCities(cities.map(c => c.id === editingCity.id ? savedCity : c))
        } else {
            savedCity = await cityZoneService.createCity(cityData)
            setCities([savedCity, ...cities])
        }

        if (savedCity?.id && pricingAssignments.length > 0) {
            await cityZoneService.updateCityPricingRules(savedCity.id, pricingAssignments)
        }

        setEditingCity(null)
    }

    const handleSaveZone = async (data: any) => {
        if (editingZone) {
            const updated = await cityZoneService.updateServiceZone(editingZone.id, data)
            setServiceZones(serviceZones.map(z => z.id === editingZone.id ? updated : z))
        } else {
            const created = await cityZoneService.createServiceZone(data)
            setServiceZones([created, ...serviceZones])
        }
        setEditingZone(null)
    }

    const handleSaveHub = async (data: any) => {
        if (editingHub) {
            const updated = await cityZoneService.updateTransportationHub(editingHub.id, data)
            setTransportationHubs(transportationHubs.map(h => h.id === editingHub.id ? updated : h))
        } else {
            const created = await cityZoneService.createTransportationHub(data)
            setTransportationHubs([created, ...transportationHubs])
        }
        setEditingHub(null)
    }

    const handleSaveArea = async (data: any) => {
        if (editingArea) {
            const updated = await cityZoneService.updateRestrictedArea(editingArea.id, data)
            setRestrictedAreas(restrictedAreas.map(a => a.id === editingArea.id ? updated : a))
        } else {
            const created = await cityZoneService.createRestrictedArea(data)
            setRestrictedAreas([created, ...restrictedAreas])
        }
        setEditingArea(null)
    }

    const handleSavePlan = async (data: any) => {
        if (editingPlan) {
            const updated = await cityZoneService.updateExpansionPlan(editingPlan.id, data)
            setExpansionPlans(expansionPlans.map(p => p.id === editingPlan.id ? updated : p))
        } else {
            const created = await cityZoneService.createExpansionPlan(data)
            setExpansionPlans([created, ...expansionPlans])
        }
        setEditingPlan(null)
    }

    // Get the right action button based on active tab
    const getActionButton = () => {
        switch (activeTab) {
            case "Cities":
                return (
                    <Button onClick={() => { setEditingCity(null); setIsCityModalOpen(true) }}>
                        <Plus size={18} />
                        Add City
                    </Button>
                )
            case "Service Zones":
                return (
                    <Button onClick={() => { setEditingZone(null); setIsZoneModalOpen(true) }}>
                        <Plus size={18} />
                        Add Zone
                    </Button>
                )
            case "Airports & Stations":
                return (
                    <Button onClick={() => { setEditingHub(null); setIsHubModalOpen(true) }}>
                        <Plus size={18} />
                        Add Hub
                    </Button>
                )
            case "Restricted Areas":
                return (
                    <Button onClick={() => { setEditingArea(null); setIsAreaModalOpen(true) }}>
                        <Plus size={18} />
                        Add Restriction
                    </Button>
                )
            case "Expansion Planning":
                return (
                    <Button onClick={() => { setEditingPlan(null); setIsPlanModalOpen(true) }}>
                        <Plus size={18} />
                        Add Plan
                    </Button>
                )
            default:
                return null
        }
    }

    return (
        <AdminLayout
            title="Cities & Service Zones"
            description="Manage operational areas and geo-fencing"
            actions={
                <div className="flex gap-2">
                    <Button variant="secondary">
                        <MapIcon size={18} />
                        View Map
                    </Button>
                    {getActionButton()}
                </div>
            }
        >
            {/* Stats Cards */}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6 mb-8">
                <StatsCard label="Active Cities" value={stats.active_cities.toString()} trend="+3" trendUp={true} icon={<Building size={20} className="text-tride-text" />} iconBg="bg-tride-hover" />
                <StatsCard label="Service Zones" value={stats.total_zones.toString()} trend="+12" trendUp={true} icon={<Navigation size={20} className="text-tride-text" />} iconBg="bg-tride-hover" />
                <StatsCard label="Countries" value={stats.total_countries.toString()} trend="+1" trendUp={true} icon={<Globe size={20} className="text-tride-text" />} iconBg="bg-tride-hover" />
                <StatsCard label="Transportation Hubs" value={transportationHubs.length.toString()} trend="+5" trendUp={true} icon={<Plane size={20} className="text-tride-text" />} iconBg="bg-tride-hover" />
                <StatsCard label="Restricted Areas" value={restrictedAreas.length.toString()} trend="+2" trendUp={true} icon={<ShieldAlert size={20} className="text-tride-text" />} iconBg="bg-tride-hover" />
            </div>

            {/* Tabs */}


            {/* Main Content Info */}
            <div className="bg-tride-card border border-tride-border rounded-3xl overflow-hidden shadow-sm min-h-[400px]">
                <div className="flex gap-1 p-4 border-b border-tride-border flex-wrap">
                    {tabs.map((tab) => (
                        <Button
                            key={tab}
                            variant={activeTab === tab ? "default" : "ghost"}
                            onClick={() => setActiveTab(tab)}
                        >
                            {tab}
                        </Button>
                    ))}
                </div>
                {loading ? (
                    <div className="flex items-center justify-center h-96">
                        <Loader2 className="w-8 h-8 animate-spin text-blue-400" />
                    </div>
                ) : (
                    <>
                        {activeTab === "Cities" && <CitiesTab cities={cities} onDelete={(item) => handleDelete(item, 'City')} onStatusToggle={(item) => handleStatusToggle(item, 'City')} onEdit={(item) => handleEdit(item, 'City')} />}
                        {activeTab === "Service Zones" && <ServiceZonesTab zones={serviceZones} cities={cities} onDelete={(item) => handleDelete(item, 'Zone')} onStatusToggle={(item) => handleStatusToggle(item, 'Zone')} onEdit={(item) => handleEdit(item, 'Zone')} onAddZone={() => { setEditingZone(null); setIsZoneModalOpen(true) }} />}
                        {activeTab === "Airports & Stations" && <AirportsTab hubs={transportationHubs} onDelete={(item) => handleDelete(item, 'Hub')} onStatusToggle={(item) => handleStatusToggle(item, 'Hub')} onEdit={(item) => handleEdit(item, 'Hub')} onAddHub={() => { setEditingHub(null); setIsHubModalOpen(true) }} />}
                        {activeTab === "Restricted Areas" && <RestrictedAreasTab areas={restrictedAreas} onDelete={(item) => handleDelete(item, 'Area')} onStatusToggle={(item) => handleStatusToggle(item, 'Area')} onEdit={(item) => handleEdit(item, 'Area')} onAddArea={() => { setEditingArea(null); setIsAreaModalOpen(true) }} />}
                        {activeTab === "Expansion Planning" && <ExpansionPlanningTab plans={expansionPlans} onDelete={(item) => handleDelete(item, 'Plan')} onEdit={(item) => handleEdit(item, 'Plan')} onAddPlan={() => { setEditingPlan(null); setIsPlanModalOpen(true) }} />}
                        {activeTab === "Geo-Fencing" && (
                            <div className="flex items-center justify-center h-96 text-white/40">
                                Geo-Fencing Map View Placeholder
                            </div>
                        )}
                    </>
                )}
            </div>

            {/* Delete Modal */}
            <DeleteConfirmationModal
                isOpen={isDeleteModalOpen}
                onClose={() => setIsDeleteModalOpen(false)}
                onConfirm={confirmDelete}
                title={`Delete ${deleteType}`}
                description={`Are you sure you want to delete this ${deleteType.toLowerCase()}?`}
                itemName={itemToDelete?.name || itemToDelete?.city_name || itemToDelete?.location}
            />

            {/* Status Modal */}
            <StatusConfirmationModal
                isOpen={isStatusModalOpen}
                onClose={() => setIsStatusModalOpen(false)}
                onConfirm={confirmStatusToggle}
                itemName={itemToToggle?.name || itemToToggle?.city_name}
                currentStatus={itemToToggle?.status?.toLowerCase()}
            />

            {/* City Modal */}
            <CityModal
                isOpen={isCityModalOpen}
                onClose={() => { setIsCityModalOpen(false); setEditingCity(null) }}
                onSave={handleSaveCity}
                initialData={editingCity}
            />

            {/* Service Zone Modal */}
            <ServiceZoneModal
                isOpen={isZoneModalOpen}
                onClose={() => { setIsZoneModalOpen(false); setEditingZone(null) }}
                onSave={handleSaveZone}
                initialData={editingZone}
                cities={cities}
            />

            {/* Transportation Hub Modal */}
            <TransportationHubModal
                isOpen={isHubModalOpen}
                onClose={() => { setIsHubModalOpen(false); setEditingHub(null) }}
                onSave={handleSaveHub}
                initialData={editingHub}
                cities={cities}
            />

            {/* Restricted Area Modal */}
            <RestrictedAreaModal
                isOpen={isAreaModalOpen}
                onClose={() => { setIsAreaModalOpen(false); setEditingArea(null) }}
                onSave={handleSaveArea}
                initialData={editingArea}
                cities={cities}
            />

            {/* Expansion Plan Modal */}
            <ExpansionPlanModal
                isOpen={isPlanModalOpen}
                onClose={() => { setIsPlanModalOpen(false); setEditingPlan(null) }}
                onSave={handleSavePlan}
                initialData={editingPlan}
            />
        </AdminLayout>
    )
}

function CitiesTab({ cities, onDelete, onStatusToggle, onEdit }: { cities: City[], onDelete: (item: City) => void, onStatusToggle: (item: City) => void, onEdit: (item: City) => void }) {
    if (cities.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center h-96 text-white/40">
                <Building size={48} className="mb-4 opacity-50" />
                <p>No cities found. Add your first city to get started.</p>
            </div>
        )
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full">
                <thead>
                    <tr className="border-b border-tride-border text-left text-tride-text-muted text-sm bg-tride-hover">
                        <th className="px-6 py-4 font-medium">City</th>
                        <th className="px-6 py-4 font-medium">State</th>
                        <th className="px-6 py-4 font-medium">Country</th>
                        <th className="px-6 py-4 font-medium">Zones</th>
                        <th className="px-6 py-4 font-medium">Currency</th>
                        <th className="px-6 py-4 font-medium">Services</th>
                        <th className="px-6 py-4 font-medium">Status</th>
                        <th className="px-6 py-4 font-medium text-right">Actions</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-tride-border">
                    {cities.map((city) => (
                        <tr key={city.id} className="hover:bg-tride-hover transition-colors group">
                            <td className="px-6 py-4">
                                <div className="flex items-center gap-3">
                                    <div className="w-8 h-8 bg-blue-500/20 rounded-lg flex items-center justify-center text-blue-400">
                                        <Building size={16} />
                                    </div>
                                    <span className="font-semibold text-tride-text">{city.name}{city.state ? `, ${city.state}` : ""}</span>
                                </div>
                            </td>
                            <td className="px-6 py-4 text-tride-text-muted">{city.state || city.state_code || '-'}</td>
                            <td className="px-6 py-4 text-tride-text-muted">{city.country}</td>
                            <td className="px-6 py-4 text-tride-text-muted">{city.service_zones_count || 0}</td>
                            <td className="px-6 py-4 text-tride-text-muted">{city.currency || '-'}</td>
                            <td className="px-6 py-4">
                                <div className="flex gap-1 flex-wrap">
                                    {city.services?.map(s => (
                                        <span key={s} className="px-2 py-0.5 rounded-full border border-tride-border text-xs text-tride-text-muted bg-tride-hover">
                                            {s}
                                        </span>
                                    ))}
                                </div>
                            </td>
                            <td className="px-6 py-4">
                                <button 
                                    onClick={() => onStatusToggle(city)}
                                    className={`px-3 py-1 rounded-full text-xs font-bold transition-colors ${
                                        city.status === 'active' 
                                            ? 'bg-green-500/20 text-green-400 border border-green-500/20 hover:bg-green-500/30' 
                                            : 'bg-red-500/20 text-red-400 border border-red-500/20 hover:bg-red-500/30'
                                    }`}
                                >
                                    {city.status === 'active' ? 'Active' : 'Inactive'}
                                </button>
                            </td>
                            <td className="px-6 py-4 text-right">
                                <div className="flex items-center justify-end gap-2">
                                    <IconButton tooltip="View" onClick={() => router.visit(`/admin/cities-zones/${city.id}`)}>
                                        <Eye size={16} />
                                    </IconButton>
                                    <IconButton tooltip="Edit" onClick={() => onEdit(city)}>
                                        <Edit size={16} />
                                    </IconButton>
                                    <IconButton tooltip="Delete" variant="danger" onClick={() => onDelete(city)}>
                                        <Trash2 size={16} />
                                    </IconButton>
                                </div>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    )
}

function ServiceZonesTab({ zones, cities, onDelete, onStatusToggle, onEdit, onAddZone }: { 
    zones: ServiceZone[], 
    cities: City[], 
    onDelete: (item: ServiceZone) => void, 
    onStatusToggle: (item: ServiceZone) => void,
    onEdit: (item: ServiceZone) => void,
    onAddZone: () => void 
}) {
    const [selectedCity, setSelectedCity] = useState<number | null>(null)
    const [filteredZones, setFilteredZones] = useState<ServiceZone[]>(zones)
    const { isLoaded } = useGoogleMaps()

    const mapContainerStyle = {
        width: '100%',
        height: '100%',
        borderRadius: '1rem',
    }

    const defaultCenter = {
        lat: 40.7128, // Default to New York or get from user location/config
        lng: -74.0060
    }

    useEffect(() => {
        if (selectedCity) {
            setFilteredZones(zones.filter(z => z.city_id === selectedCity))
        } else {
            setFilteredZones(zones)
        }
    }, [selectedCity, zones])

    return (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-0 h-full min-h-[600px]">
            {/* Map Area */}
            <div className="lg:col-span-2 border-r border-tride-border bg-tride-card flex flex-col p-6">
                <div className="flex items-center justify-between mb-4">
                    <div className="font-semibold text-lg text-tride-text">Zone Map</div>
                    <Dropdown 
                        value={selectedCity ? selectedCity.toString() : "all"}
                        onChange={(val) => setSelectedCity(val === "all" ? null : Number(val))}
                        placeholder="All Cities"
                        options={[
                            { value: "all", label: "All Cities" },
                            ...cities.map(city => ({ value: city.id, label: city.name }))
                        ]}
                        className="w-[180px]"
                    />
                </div>
                <div className="flex-1 bg-tride-hover rounded-2xl border border-tride-border overflow-hidden relative min-h-[400px]">
                    {isLoaded ? (
                        <GoogleMap
                            mapContainerStyle={mapContainerStyle}
                            center={defaultCenter}
                            zoom={10}
                            options={{
                                styles: [
                                    { elementType: "geometry", stylers: [{ color: "#242f3e" }] },
                                    { elementType: "labels.text.stroke", stylers: [{ color: "#242f3e" }] },
                                    { elementType: "labels.text.fill", stylers: [{ color: "#746855" }] },
                                    {
                                        featureType: "administrative.locality",
                                        elementType: "labels.text.fill",
                                        stylers: [{ color: "#d59563" }],
                                    },
                                    {
                                        featureType: "poi",
                                        elementType: "labels.text.fill",
                                        stylers: [{ color: "#d59563" }],
                                    },
                                    {
                                        featureType: "poi.park",
                                        elementType: "geometry",
                                        stylers: [{ color: "#263c3f" }],
                                    },
                                    {
                                        featureType: "poi.park",
                                        elementType: "labels.text.fill",
                                        stylers: [{ color: "#6b9a76" }],
                                    },
                                    {
                                        featureType: "road",
                                        elementType: "geometry",
                                        stylers: [{ color: "#38414e" }],
                                    },
                                    {
                                        featureType: "road",
                                        elementType: "geometry.stroke",
                                        stylers: [{ color: "#212a37" }],
                                    },
                                    {
                                        featureType: "road",
                                        elementType: "labels.text.fill",
                                        stylers: [{ color: "#9ca5b3" }],
                                    },
                                    {
                                        featureType: "road.highway",
                                        elementType: "geometry",
                                        stylers: [{ color: "#746855" }],
                                    },
                                    {
                                        featureType: "road.highway",
                                        elementType: "geometry.stroke",
                                        stylers: [{ color: "#1f2835" }],
                                    },
                                    {
                                        featureType: "water",
                                        elementType: "geometry",
                                        stylers: [{ color: "#17263c" }],
                                    },
                                    {
                                        featureType: "water",
                                        elementType: "labels.text.fill",
                                        stylers: [{ color: "#515c6d" }],
                                    },
                                    {
                                        featureType: "water",
                                        elementType: "labels.text.stroke",
                                        stylers: [{ color: "#17263c" }],
                                    },
                                ],
                                disableDefaultUI: true,
                                zoomControl: true,
                            }}
                        >
                            {/* Render zones or markers here if lat/lng available */}
                        </GoogleMap>
                    ) : (
                        <div className="flex items-center justify-center h-full text-tride-text-muted">
                            <div className="flex flex-col items-center">
                                <Loader2 size={32} className="animate-spin mb-2" />
                                <p>Loading Map...</p>
                            </div>
                        </div>
                    )}
                </div>
            </div>
            
            {/* Zones List */}
            <div className="p-6">
                <div className="flex items-center justify-between mb-6">
                    <h3 className="font-semibold text-lg">Service Zones ({filteredZones.length})</h3>
                </div>
                
                {filteredZones.length === 0 ? (
                    <div className="text-center text-white/40 py-8">
                        <Navigation size={32} className="mx-auto mb-2 opacity-50" />
                        <p>No zones found</p>
                    </div>
                ) : (
                    <div className="space-y-3 max-h-[500px] overflow-y-auto">
                        {filteredZones.map((zone) => (
                            <div key={zone.id} className="bg-tride-card border border-tride-border p-4 rounded-xl hover:bg-tride-hover transition-colors shadow-sm">
                                <div className="flex items-start justify-between mb-2">
                                    <div>
                                        <div className="font-medium text-tride-text">{zone.name}</div>
                                        <div className="text-xs text-tride-text-muted">{zone.city?.name || 'Unknown City'}</div>
                                    </div>
                                    <span className={`px-2 py-1 rounded text-xs font-bold ${
                                        zone.status === 'active' ? 'bg-green-500/20 text-green-400' : 'bg-red-500/20 text-red-400'
                                    }`}>
                                        {zone.status}
                                    </span>
                                </div>

                                <div className="mt-3 space-y-1 text-xs">
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Base Fare</span>
                                        <span className="font-bold text-tride-text">{zone.city?.currency || 'USD'} {Number(zone.base_fare || 0).toFixed(2)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Per Mile</span>
                                        <span className="font-bold text-tride-text">{zone.city?.currency || 'USD'} {Number(zone.per_mile || 0).toFixed(2)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Per KM</span>
                                        <span className="font-bold text-tride-text">{zone.city?.currency || 'USD'} {Number(zone.per_km || 0).toFixed(2)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Per Minute</span>
                                        <span className="font-bold text-tride-text">{zone.city?.currency || 'USD'} {Number(zone.per_minute || 0).toFixed(2)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Minimum Fare</span>
                                        <span className="font-bold text-tride-text">{zone.city?.currency || 'USD'} {Number(zone.min_fare || 0).toFixed(2)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Price Multiplier</span>
                                        <span className="font-bold text-tride-text">{Number(zone.price_multiplier || 1).toFixed(2)}x</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Surge</span>
                                        <span className="font-bold text-tride-text">{Number(zone.surge_multiplier || 1).toFixed(2)}x</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Zone Radius</span>
                                        <span className="font-bold text-tride-text">{zone.radius_meters || 0}m</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Dispatch Radius</span>
                                        <span className="font-bold text-tride-text">{zone.dispatch_radius_meters || 0}m</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-tride-text-muted">Demand</span>
                                        <span className="font-bold text-tride-text capitalize">{zone.demand_level || 'normal'}</span>
                                    </div>
                                </div>

                                {Array.isArray(zone.services) && zone.services.length > 0 && (
                                    <div className="mt-3 flex flex-wrap gap-1">
                                        {zone.services.map((service: string, index: number) => (
                                            <span key={index} className="px-2 py-1 rounded bg-tride-yellow/10 text-tride-yellow text-[10px] font-bold border border-tride-yellow/20">
                                                {service}
                                            </span>
                                        ))}
                                    </div>
                                )}

                                <div className="flex gap-1 mt-4 justify-end">
                                    <IconButton tooltip="Edit" onClick={() => onEdit(zone)}>
                                        <Edit size={12} />
                                    </IconButton>
                                    <IconButton tooltip="Delete" variant="danger" onClick={() => onDelete(zone)}>
                                        <Trash2 size={12} />
                                    </IconButton>
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                <Button className="w-full mt-6" variant="outline" onClick={onAddZone}>
                    <Plus size={16} />
                    Add Zone
                </Button>
            </div>
        </div>
    )
}

function AirportsTab({ hubs, onDelete, onStatusToggle, onEdit, onAddHub }: { hubs: TransportationHub[], onDelete: (item: TransportationHub) => void, onStatusToggle: (item: TransportationHub) => void, onEdit: (item: TransportationHub) => void, onAddHub: () => void }) {
    const getTypeIcon = (type: string) => {
        switch (type) {
            case 'airport': return <Plane size={16} />
            case 'station': return <Train size={16} />
            default: return <Building size={16} />
        }
    }

    return (
        <div className="p-6">
            <div className="flex justify-between items-center mb-6">
                <div>
                    <h2 className="text-xl font-bold flex items-center gap-2 text-tride-text">
                        Airports & Transportation Hubs
                    </h2>
                    <p className="text-tride-text-muted text-sm">Special pickup/dropoff zones with queue management</p>
                </div>
                <Button onClick={onAddHub}>
                    <Plus size={16} />
                    Add Hub
                </Button>
            </div>
            
            {hubs.length === 0 ? (
                <div className="flex flex-col items-center justify-center h-64 text-white/40">
                    <Plane size={48} className="mb-4 opacity-50" />
                    <p>No transportation hubs found. Add your first hub to get started.</p>
                </div>
            ) : (
                <div className="overflow-x-auto -mx-6">
                    <table className="w-full">
                        <thead>
                            <tr className="border-b border-tride-border text-left text-tride-text-muted text-sm bg-tride-hover">
                                <th className="px-6 py-4 font-medium">Location</th>
                                <th className="px-6 py-4 font-medium">Type</th>
                                <th className="px-6 py-4 font-medium">City</th>
                                <th className="px-6 py-4 font-medium">Queue Capacity</th>
                                <th className="px-6 py-4 font-medium">Pickup Fee</th>
                                <th className="px-6 py-4 font-medium">Status</th>
                                <th className="px-6 py-4 font-medium text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-tride-border">
                            {hubs.map((hub) => (
                                <tr key={hub.id} className="hover:bg-tride-hover transition-colors">
                                    <td className="px-6 py-4">
                                        <div className="flex items-center gap-3">
                                            <div className="w-8 h-8 bg-blue-500/20 rounded-lg flex items-center justify-center text-blue-400">
                                                {getTypeIcon(hub.type)}
                                            </div>
                                            <span className="font-medium">{hub.name}</span>
                                        </div>
                                    </td>
                                    <td className="px-6 py-4">
                                        <span className="px-2 py-1 rounded-full border border-tride-border text-xs bg-tride-hover text-tride-text-muted capitalize">
                                            {hub.type}
                                        </span>
                                    </td>
                                    <td className="px-6 py-4 text-tride-text-muted">{hub.city?.name || 'Unknown'}</td>
                                    <td className="px-6 py-4 text-tride-text-muted">{hub.queue_capacity} drivers</td>
                                    <td className="px-6 py-4 text-tride-text-muted">${Number(hub.pickup_fee).toFixed(2)}</td>
                                    <td className="px-6 py-4">
                                        <button 
                                            onClick={() => onStatusToggle(hub)}
                                            className={`px-3 py-1 rounded-full text-xs font-bold transition-colors ${
                                                hub.status === 'active' 
                                                    ? 'bg-green-500/20 text-green-400 border border-green-500/20 hover:bg-green-500/30' 
                                                    : 'bg-red-500/20 text-red-400 border border-red-500/20 hover:bg-red-500/30'
                                            }`}
                                        >
                                            {hub.status === 'active' ? 'Active' : 'Inactive'}
                                        </button>
                                    </td>
                                    <td className="px-6 py-4 text-right">
                                        <div className="flex items-center justify-end gap-2">
                                            <IconButton tooltip="Edit" onClick={() => onEdit(hub)}>
                                                <Edit size={16} />
                                            </IconButton>
                                            <IconButton tooltip="Delete" variant="danger" onClick={() => onDelete(hub)}>
                                                <Trash2 size={16} />
                                            </IconButton>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    )
}

function RestrictedAreasTab({ areas, onDelete, onStatusToggle, onEdit, onAddArea }: { areas: RestrictedArea[], onDelete: (item: RestrictedArea) => void, onStatusToggle: (item: RestrictedArea) => void, onEdit: (item: RestrictedArea) => void, onAddArea: () => void }) {
    const getRestrictionTypeStyle = (type: string) => {
        switch (type) {
            case 'no_entry': return 'bg-red-500/20 text-red-400'
            case 'time_based': return 'bg-orange-500/20 text-orange-400'
            case 'pickup_only': return 'bg-yellow-500/20 text-yellow-400'
            case 'dropoff_only': return 'bg-purple-500/20 text-purple-400'
            default: return 'bg-white/10 text-white/70'
        }
    }

    const formatRestrictionType = (type: string) => {
        return type.split('_').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ')
    }

    return (
        <div className="p-6">
            <div className="flex justify-between items-center mb-6">
                <div>
                     <h2 className="text-xl font-bold text-tride-text">Restricted Areas</h2>
                     <p className="text-tride-text-muted text-sm">Areas where service is limited or prohibited</p>
                </div>
                <Button onClick={onAddArea}>
                    <Plus size={16} />
                    Add Restriction
                </Button>
            </div>

            {areas.length === 0 ? (
                <div className="flex flex-col items-center justify-center h-64 text-white/40">
                    <ShieldAlert size={48} className="mb-4 opacity-50" />
                    <p>No restricted areas found. Add your first restriction to get started.</p>
                </div>
            ) : (
                <div className="overflow-x-auto -mx-6">
                    <table className="w-full">
                        <thead>
                            <tr className="border-b border-tride-border text-left text-tride-text-muted text-sm bg-tride-hover">
                                <th className="px-6 py-4 font-medium">Area Name</th>
                                <th className="px-6 py-4 font-medium">City</th>
                                <th className="px-6 py-4 font-medium">Restriction Type</th>
                                <th className="px-6 py-4 font-medium">Reason</th>
                                <th className="px-6 py-4 font-medium">Effective</th>
                                <th className="px-6 py-4 font-medium">Status</th>
                                <th className="px-6 py-4 font-medium text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-tride-border">
                            {areas.map((area) => (
                                <tr key={area.id} className="hover:bg-tride-hover transition-colors">
                                    <td className="px-6 py-4 font-medium text-tride-text">{area.name}</td>
                                    <td className="px-6 py-4 text-tride-text-muted">{area.city?.name || 'Unknown'}</td>
                                    <td className="px-6 py-4">
                                         <span className={`px-2 py-1 rounded-full text-xs font-bold ${getRestrictionTypeStyle(area.restriction_type)}`}>
                                            {formatRestrictionType(area.restriction_type)}
                                        </span>
                                    </td>
                                    <td className="px-6 py-4 text-tride-text-muted">{area.reason || '-'}</td>
                                    <td className="px-6 py-4 text-tride-text-muted">{area.effective_period || 'Permanent'}</td>
                                    <td className="px-6 py-4">
                                        <button 
                                            onClick={() => onStatusToggle(area)}
                                            className={`px-3 py-1 rounded-full text-xs font-bold transition-colors ${
                                                area.status === 'active' 
                                                    ? 'bg-green-500/20 text-green-400 border border-green-500/20 hover:bg-green-500/30' 
                                                    : 'bg-red-500/20 text-red-400 border border-red-500/20 hover:bg-red-500/30'
                                            }`}
                                        >
                                            {area.status === 'active' ? 'Active' : 'Inactive'}
                                        </button>
                                    </td>
                                    <td className="px-6 py-4 text-right">
                                        <div className="flex items-center justify-end gap-2">
                                            <IconButton tooltip="Edit" onClick={() => onEdit(area)}>
                                                <Edit size={16} />
                                            </IconButton>
                                            <IconButton tooltip="Delete" variant="danger" onClick={() => onDelete(area)}>
                                                <Trash2 size={16} />
                                            </IconButton>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    )
}

function ExpansionPlanningTab({ plans, onDelete, onEdit, onAddPlan }: { plans: ExpansionPlan[], onDelete: (item: ExpansionPlan) => void, onEdit: (item: ExpansionPlan) => void, onAddPlan: () => void }) {
    const formatStage = (stage: string) => {
        return stage.split('_').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ')
    }

    const getStageColor = (stage: string) => {
        switch (stage) {
            case 'research': return 'bg-gray-500/20 text-gray-400'
            case 'partnerships': return 'bg-blue-500/20 text-blue-400'
            case 'licensing': return 'bg-yellow-500/20 text-yellow-400'
            case 'launch_prep': return 'bg-orange-500/20 text-orange-400'
            case 'launched': return 'bg-green-500/20 text-green-400'
            default: return 'bg-white/10 text-white/60'
        }
    }

    const checklistItems = [
        { label: "Market Research", stage: "research" },
        { label: "Legal & Licensing", stage: "licensing" },
        { label: "Local Partnerships", stage: "partnerships" },
        { label: "Driver Recruitment", stage: "launch_prep" },
        { label: "Payment Integration", stage: "launch_prep" },
        { label: "Marketing Campaign", stage: "launch_prep" },
        { label: "Beta Testing", stage: "launch_prep" },
        { label: "Full Launch", stage: "launched" },
    ]

    return (
        <div className="p-6 grid grid-cols-1 lg:grid-cols-2 gap-8">
            <div>
                <div className="flex items-center justify-between mb-6">
                    <h3 className="font-bold text-lg">Expansion Pipeline</h3>
                    <Button variant="outline" onClick={onAddPlan}>
                        <Plus size={14} />
                        Add Plan
                    </Button>
                </div>

                {plans.length === 0 ? (
                    <div className="text-center text-white/40 py-8">
                        <Globe size={32} className="mx-auto mb-2 opacity-50" />
                        <p>No expansion plans found</p>
                    </div>
                ) : (
                    <div className="space-y-6">
                        {plans.map((plan) => (
                            <div key={plan.id} className="bg-white/5 p-4 rounded-xl border border-white/10">
                                <div className="flex justify-between mb-2">
                                    <span className="font-medium">{plan.city_name}, {plan.country}</span>
                                    <div className="flex items-center gap-2">
                                        <span className="font-bold">{plan.progress}%</span>
                                        <IconButton tooltip="Edit" onClick={() => onEdit(plan)}>
                                            <Edit size={12} />
                                        </IconButton>
                                        <IconButton tooltip="Delete" variant="danger" onClick={() => onDelete(plan)}>
                                            <Trash2 size={12} />
                                        </IconButton>
                                    </div>
                                </div>
                                <div className="mb-3">
                                    <span className={`text-xs px-2 py-0.5 rounded-full border border-white/5 ${getStageColor(plan.stage)}`}>
                                        {formatStage(plan.stage)}
                                    </span>
                                </div>
                                <div className="h-2 bg-white/10 rounded-full overflow-hidden">
                                    <div 
                                        className="h-full bg-blue-500 rounded-full transition-all duration-500" 
                                        style={{ width: `${plan.progress}%` }}
                                    />
                                </div>
                                {plan.target_launch_date && (
                                    <div className="text-xs text-white/50 mt-2">
                                        Target: {new Date(plan.target_launch_date).toLocaleDateString()}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <div>
                 <h3 className="font-bold text-lg mb-6">Expansion Checklist</h3>
                 <div className="space-y-4">
                     {checklistItems.map((task, i) => {
                         const isCompleted = plans.some(p => {
                             const stageOrder = ['research', 'partnerships', 'licensing', 'launch_prep', 'launched']
                             return stageOrder.indexOf(p.stage) >= stageOrder.indexOf(task.stage)
                         })
                         
                         return (
                             <div key={i} className={`p-4 rounded-xl border flex items-center gap-3 ${
                                 isCompleted ? "bg-green-500/10 border-green-500/20" : "bg-white/5 border-white/10 text-white/50"
                             }`}>
                                 {isCompleted ? <CheckCircle size={20} className="text-green-500" /> : <XCircle size={20} />}
                                 <span className={isCompleted ? "text-green-100" : ""}>{task.label}</span>
                             </div>
                         )
                     })}
                 </div>
            </div>
        </div>
    )
}

function StatsCard({ label, value, trend, trendUp, icon, iconBg }: { label: string, value: string, trend: string, trendUp: boolean, icon: React.ReactNode, iconBg?: string }) {
    return (
        <div className="bg-tride-card border border-tride-border p-5 rounded-3xl flex items-start justify-between shadow-sm">
            <div>
                <p className="text-tride-text-muted text-xs font-medium mb-1">{label}</p>
                <div className="text-2xl font-bold mb-2 text-tride-text">{value}</div>
                <div className={`text-xs font-medium ${trendUp ? 'text-green-500' : 'text-red-500'} flex items-center gap-1`}>
                    <span className="text-sm">{trendUp ? '↗' : '↘'}</span> {trend}
                </div>
            </div>
            <div className={`w-10 h-10 ${iconBg || 'bg-tride-hover'} rounded-xl flex items-center justify-center text-tride-text`}>
                {icon}
            </div>
        </div>
    )
}
