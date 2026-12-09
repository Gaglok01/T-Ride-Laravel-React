import { useState, useEffect } from "react"
import { AdminLayout } from "@/layouts/admin-layout"
import { ArrowLeft, MapPin, Navigation, User, Car, Clock, DollarSign, Calendar, Star, Phone, MessageSquare } from "lucide-react"
import { Link } from "@inertiajs/react"
import { Button } from "@/components/ui/button"
import axios from "@/lib/axios"
import { GoogleMap, Marker, Polyline } from '@react-google-maps/api'
import { useGoogleMaps } from "@/providers/GoogleMapsProvider"

declare global {
    interface Window {
        google: any
    }
}

interface AvailableDriver {
    id: number
    name: string
    phone?: string
    vehicle_type?: string
    service_type?: string
    rating?: number
    location?: string
    lat?: number | null
    lng?: number | null
}

interface Ride {
    id: number
    ride_custom_id: string
    rider_id: number
    driver_id: number | null
    vehicle_type_id: number
    pickup_address: string
    dropoff_address: string
    pickup_lat: number
    pickup_lng: number
    stop_address?: string | null
    stop_lat?: number | null
    stop_lng?: number | null
    dropoff_lat: number
    dropoff_lng: number
    fare: number
    payment_method: string
    payment_status: string
    status: string
    rating: number | null
    created_at: string
    started_at: string | null
    completed_at: string | null
    rider: { id: number, name: string, phone_number?: string, photo?: string }
    driver: { id: number, name: string, phone_number?: string, photo?: string } | null
    vehicleType?: { name: string, icon: string }
}

const mapContainerStyle = {
    width: '100%',
    height: '100%',
    borderRadius: '1rem'
}

const defaultCenter = {
    lat: 40.7549,
    lng: -73.9840
}

export default function ViewRide({ id }: { id: string }) {
    const [ride, setRide] = useState<Ride | null>(null)
    const [loading, setLoading] = useState(true)
    const [driverLocation, setDriverLocation] = useState<{ lat: number, lng: number } | null>(null)

    const [showDriverModal, setShowDriverModal] = useState(false)
    const [availableDrivers, setAvailableDrivers] = useState<AvailableDriver[]>([])
    const [selectedDriverId, setSelectedDriverId] = useState<number | null>(null)
    const [reassignReason, setReassignReason] = useState("")
    const [loadingDrivers, setLoadingDrivers] = useState(false)
    const [savingDriver, setSavingDriver] = useState(false)

    const [showCancelModal, setShowCancelModal] = useState(false)
    const [cancelReason, setCancelReason] = useState("")
    const [cancellingRide, setCancellingRide] = useState(false)

    const [showRouteModal, setShowRouteModal] = useState(false)
    const [savingRoute, setSavingRoute] = useState(false)
    const [routeReason, setRouteReason] = useState("")
    const [routeForm, setRouteForm] = useState({
        pickup_address: "",
        pickup_lat: "",
        pickup_lng: "",
        stop_address: "",
        stop_lat: "",
        stop_lng: "",
        dropoff_address: "",
        dropoff_lat: "",
        dropoff_lng: "",
        remove_stop: false,
    })

    const { isLoaded } = useGoogleMaps()

    useEffect(() => {
        fetchRide()
    }, [id])

    // Simulate driver movement for "in_progress" rides
    useEffect(() => {
        if (ride && ride.status === 'in_progress' && ride.driver) {
            // Start driver at slight offset from pickup or somewhere random between pickup/dropoff
            // For simplicity, let's just use pickup or a point near it
            setDriverLocation({ lat: Number(ride.pickup_lat), lng: Number(ride.pickup_lng) })
            
            const interval = setInterval(() => {
                setDriverLocation(prev => {
                    if (!prev) return { lat: Number(ride.pickup_lat), lng: Number(ride.pickup_lng) }
                    // Move slightly towards dropoff
                    const dLat = Number(ride.dropoff_lat)
                    const dLng = Number(ride.dropoff_lng)
                    
                    const newLat = prev.lat + (dLat - prev.lat) * 0.05
                    const newLng = prev.lng + (dLng - prev.lng) * 0.05
                    
                    return { lat: newLat, lng: newLng }
                })
            }, 2000)

            return () => clearInterval(interval)
        } else if (ride && (ride.status === 'completed' || ride.status === 'pending')) {
             setDriverLocation(null)
        }
    }, [ride])

    const fetchRide = async () => {
        try {
            setLoading(true)
            const response = await axios.get(`/admin/rides/${id}`)
            if (response.data.status) {
                setRide(response.data.data)
            }
        } catch (error) {
            console.error("Failed to fetch ride details:", error)
        } finally {
            setLoading(false)
        }
    }

    const openDriverAssignment = async () => {
        try {
            setLoadingDrivers(true)
            setSelectedDriverId(null)
            setReassignReason("")

            const res = await axios.get('/admin/dispatch/available-drivers')

            if (res.data.status) {
                setAvailableDrivers(res.data.data || [])
                setShowDriverModal(true)
            } else {
                alert(res.data.message || "Unable to load available drivers.")
            }
        } catch (error: any) {
            console.error("Failed to load available drivers:", error)
            alert(
                error?.response?.data?.message ||
                "Failed to load available drivers."
            )
        } finally {
            setLoadingDrivers(false)
        }
    }

    const handleAssignOrReassign = async () => {
        if (!ride || !selectedDriverId) return

        try {
            setSavingDriver(true)

            const res = await axios.post('/admin/dispatch/reassign-ride', {
                ride_id: ride.id,
                driver_id: selectedDriverId,
                reason: reassignReason || null,
            })

            if (res.data.status) {
                alert(res.data.message || "Driver assignment updated successfully.")
                setShowDriverModal(false)
                setSelectedDriverId(null)
                setReassignReason("")
                await fetchRide()
            } else {
                alert(res.data.message || "Failed to update driver assignment.")
            }
        } catch (error: any) {
            console.error("Driver assignment failed:", error)
            alert(
                error?.response?.data?.message ||
                "Failed to update driver assignment."
            )
        } finally {
            setSavingDriver(false)
        }
    }

    const handleAdminCancel = async () => {
        if (!ride) return

        if (!cancelReason.trim()) {
            alert("Please enter a cancellation reason.")
            return
        }

        try {
            setCancellingRide(true)

            const res = await axios.post(`/admin/rides/${ride.id}/cancel`, {
                reason: cancelReason.trim(),
            })

            if (res.data.status) {
                alert(res.data.message || "Ride cancelled successfully.")
                setShowCancelModal(false)
                setCancelReason("")
                await fetchRide()
            } else {
                alert(res.data.message || "Failed to cancel ride.")
            }
        } catch (error: any) {
            console.error("Admin cancellation failed:", error)
            alert(
                error?.response?.data?.message ||
                "Failed to cancel ride."
            )
        } finally {
            setCancellingRide(false)
        }
    }

    const openRouteEditor = () => {
        if (!ride) return

        setRouteForm({
            pickup_address: ride.pickup_address || "",
            pickup_lat: String(ride.pickup_lat ?? ""),
            pickup_lng: String(ride.pickup_lng ?? ""),
            stop_address: ride.stop_address || "",
            stop_lat: ride.stop_lat != null ? String(ride.stop_lat) : "",
            stop_lng: ride.stop_lng != null ? String(ride.stop_lng) : "",
            dropoff_address: ride.dropoff_address || "",
            dropoff_lat: String(ride.dropoff_lat ?? ""),
            dropoff_lng: String(ride.dropoff_lng ?? ""),
            remove_stop: false,
        })

        setRouteReason("")
        setShowRouteModal(true)
    }

    const handleAdminRouteUpdate = async () => {
        if (!ride) return

        if (!routeReason.trim()) {
            alert("Please enter a reason for the route change.")
            return
        }

        if (
            !routeForm.pickup_address.trim() ||
            !routeForm.pickup_lat ||
            !routeForm.pickup_lng ||
            !routeForm.dropoff_address.trim() ||
            !routeForm.dropoff_lat ||
            !routeForm.dropoff_lng
        ) {
            alert("Pickup and destination details are required.")
            return
        }

        const hasAnyStop =
            routeForm.stop_address.trim() !== "" ||
            routeForm.stop_lat !== "" ||
            routeForm.stop_lng !== ""

        if (
            !routeForm.remove_stop &&
            hasAnyStop &&
            (
                !routeForm.stop_address.trim() ||
                !routeForm.stop_lat ||
                !routeForm.stop_lng
            )
        ) {
            alert("Stop address, latitude and longitude must be provided together.")
            return
        }

        try {
            setSavingRoute(true)

            const payload: any = {
                pickup_address: routeForm.pickup_address.trim(),
                pickup_lat: Number(routeForm.pickup_lat),
                pickup_lng: Number(routeForm.pickup_lng),

                dropoff_address: routeForm.dropoff_address.trim(),
                dropoff_lat: Number(routeForm.dropoff_lat),
                dropoff_lng: Number(routeForm.dropoff_lng),

                remove_stop: routeForm.remove_stop,
                reason: routeReason.trim(),
            }

            if (!routeForm.remove_stop && hasAnyStop) {
                payload.stop_address = routeForm.stop_address.trim()
                payload.stop_lat = Number(routeForm.stop_lat)
                payload.stop_lng = Number(routeForm.stop_lng)
            }

            const res = await axios.put(
                `/admin/rides/${ride.id}/route`,
                payload
            )

            if (res.data.status) {
                alert(
                    `${res.data.message || "Ride route updated successfully."}\nNew fare: $${Number(res.data.data?.fare || 0).toFixed(2)}`
                )

                setShowRouteModal(false)
                setRouteReason("")
                await fetchRide()
            } else {
                alert(res.data.message || "Failed to update route.")
            }

        } catch (error: any) {
            console.error("Admin route update failed:", error)

            alert(
                error?.response?.data?.message ||
                "Failed to update ride route."
            )
        } finally {
            setSavingRoute(false)
        }
    }

    const getStatusColor = (status: string) => {
        switch (status) {
            case 'completed': return 'text-green-500 bg-green-500/10'
            case 'in_progress': return 'text-blue-500 bg-blue-500/10'
            case 'cancelled': return 'text-red-500 bg-red-500/10'
            default: return 'text-yellow-500 bg-yellow-500/10'
        }
    }

    if (loading) {
        return (
             <AdminLayout title="Ride Details" description="Loading ride information...">
                <div className="flex justify-center items-center h-96">
                    <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-tride-yellow"></div>
                </div>
             </AdminLayout>
        )
    }

    if (!ride) {
        return (
            <AdminLayout title="Ride Not Found" description="The requested ride could not be found.">
                 <div className="text-center py-20">
                    <h3 className="text-lg font-medium text-tride-text">Ride not found</h3>
                    <Link href="/admin/rides" className="mt-4 inline-block text-tride-yellow hover:underline">
                        Return to Rides List
                    </Link>
                </div>
            </AdminLayout>
        )
    }

    const pathCoordinates = [
        { lat: Number(ride.pickup_lat), lng: Number(ride.pickup_lng) },
        { lat: Number(ride.dropoff_lat), lng: Number(ride.dropoff_lng) }
    ];

    return (
        <AdminLayout
            title={`Ride: ${ride.ride_custom_id}`}
            description="Detailed view of ride"
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {!["completed", "cancelled", "in_progress", "started"].includes(ride.status.toLowerCase()) && (
                        <Button
                            type="button"
                            onClick={openDriverAssignment}
                            disabled={loadingDrivers}
                        >
                            <Car size={16} className="mr-2" />
                            {loadingDrivers
                                ? "Loading..."
                                : ride.driver
                                    ? "Reassign Driver"
                                    : "Assign Driver"}
                        </Button>
                    )}

                    {!["completed", "cancelled"].includes(ride.status.toLowerCase()) && (
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={openRouteEditor}
                        >
                            <Navigation size={16} className="mr-2" />
                            Edit Route
                        </Button>
                    )}

                    {!["completed", "cancelled"].includes(ride.status.toLowerCase()) && (
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => setShowCancelModal(true)}
                            className="text-red-500"
                        >
                            Cancel Ride
                        </Button>
                    )}

                    <Link href="/admin/rides">
                        <Button variant="secondary">
                            <ArrowLeft size={16} className="mr-2" />
                            Back to List
                        </Button>
                    </Link>
                </div>
            }
        >
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 h-[calc(100vh-12rem)] min-h-[600px]">
                {/* Left Column: Stats & Users */}
                <div className="lg:col-span-1 flex flex-col gap-6 overflow-y-auto pr-2 custom-scrollbar">
                    
                    {/* Status Card */}
                    <div className="bg-tride-card border border-tride-border p-5 rounded-3xl">
                        <div className="flex items-center justify-between mb-4">
                            <h3 className="font-semibold text-tride-text">Ride Status</h3>
                            <span className={`px-3 py-1 rounded-full text-xs font-bold uppercase ${getStatusColor(ride.status)}`}>
                                {ride.status.replace('_', ' ')}
                            </span>
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div className="bg-tride-hover p-3 rounded-xl">
                                <p className="text-xs text-tride-text-muted mb-1">Fare Amount</p>
                                <p className="text-xl font-bold text-tride-text">${Number(ride.fare).toFixed(2)}</p>
                            </div>
                             <div className="bg-tride-hover p-3 rounded-xl">
                                <p className="text-xs text-tride-text-muted mb-1">Payment</p>
                                <p className="text-sm font-bold text-tride-text">{ride.payment_method}</p>
                                <p className={`text-xs ${ride.payment_status === 'paid' ? 'text-green-500' : 'text-yellow-500'}`}>
                                    {ride.payment_status}
                                </p>
                            </div>
                        </div>
                        {ride.rating && (
                            <div className="mt-4 flex items-center justify-center p-3 bg-yellow-500/10 rounded-xl">
                                <div className="flex gap-1 text-yellow-500">
                                    {[...Array(5)].map((_, i) => (
                                        <Star key={i} size={16} fill={i < ride.rating! ? "currentColor" : "none"} strokeWidth={i < ride.rating! ? 0 : 2} />
                                    ))}
                                </div>
                                <span className="ml-2 font-bold text-tride-text">{ride.rating}.0 Rating</span>
                            </div>
                        )}
                    </div>

                    {/* Timeline */}
                    <div className="bg-tride-card border border-tride-border p-5 rounded-3xl">
                        <h3 className="font-semibold text-tride-text mb-4">Ride Timeline</h3>
                        <div className="space-y-6 relative pl-4 border-l-2 border-tride-border ml-2">
                             <div className="relative">
                                <div className="absolute -left-[21px] top-1 bg-tride-card border-2 border-tride-yellow w-3 h-3 rounded-full"></div>
                                <p className="text-xs text-tride-text-muted mb-0.5">Created At</p>
                                <p className="text-sm font-medium text-tride-text">{new Date(ride.created_at).toLocaleString()}</p>
                            </div>
                            
                            {ride.started_at && (
                                <div className="relative">
                                     <div className="absolute -left-[21px] top-1 bg-blue-500 w-3 h-3 rounded-full border-2 border-tride-card"></div>
                                    <p className="text-xs text-tride-text-muted mb-0.5">Started At</p>
                                    <p className="text-sm font-medium text-tride-text">{new Date(ride.started_at).toLocaleString()}</p>
                                </div>
                            )}

                             {ride.completed_at && (
                                <div className="relative">
                                     <div className="absolute -left-[21px] top-1 bg-green-500 w-3 h-3 rounded-full border-2 border-tride-card"></div>
                                    <p className="text-xs text-tride-text-muted mb-0.5">Completed At</p>
                                    <p className="text-sm font-medium text-tride-text">{new Date(ride.completed_at).toLocaleString()}</p>
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Rider Info */}
                    <div className="bg-tride-card border border-tride-border p-5 rounded-3xl">
                         <h3 className="font-semibold text-tride-text mb-4 flex items-center gap-2">
                             <User size={18} className="text-tride-yellow" />
                             Rider Details
                         </h3>
                         <div className="flex items-center gap-4 mb-4">
                             <div className="w-12 h-12 bg-tride-hover rounded-full flex items-center justify-center font-bold text-xl text-tride-text">
                                 {ride.rider?.name?.charAt(0) || "U"}
                             </div>
                             <div>
                                 <p className="font-bold text-tride-text">{ride.rider?.name}</p>
                                 <p className="text-sm text-tride-text-muted">{ride.rider?.phone_number || "No phone"}</p>
                             </div>
                         </div>
                         <div className="flex gap-2">
                             <Button size="sm" variant="secondary" className="flex-1">
                                 <Phone size={14} className="mr-1" /> Call
                             </Button>
                             <Button size="sm" variant="secondary" className="flex-1">
                                 <MessageSquare size={14} className="mr-1" /> Chat
                             </Button>
                         </div>
                    </div>

                    {/* Driver Info */}
                    {ride.driver ? (
                        <div className="bg-tride-card border border-tride-border p-5 rounded-3xl">
                            <h3 className="font-semibold text-tride-text mb-4 flex items-center gap-2">
                                <Car size={18} className="text-tride-yellow" />
                                Driver Details
                            </h3>
                            <div className="flex items-center gap-4 mb-4">
                                <div className="w-12 h-12 bg-tride-hover rounded-full flex items-center justify-center font-bold text-xl text-tride-text">
                                    {ride.driver?.name?.charAt(0) || "D"}
                                </div>
                                <div>
                                    <p className="font-bold text-tride-text">{ride.driver?.name}</p>
                                    <p className="text-sm text-tride-text-muted">{ride.driver?.phone_number || "No phone"}</p>
                                </div>
                            </div>
                             <div className="mb-4 bg-tride-hover p-3 rounded-xl">
                                <p className="text-xs text-tride-text-muted">Vehicle Type</p>
                                <p className="text-sm font-medium text-tride-text">{ride.vehicleType?.name || "Standard"}</p>
                             </div>
                            <div className="flex gap-2">
                                <Button size="sm" variant="secondary" className="flex-1">
                                    <Phone size={14} className="mr-1" /> Call
                                </Button>
                                <Button size="sm" variant="secondary" className="flex-1">
                                    <MessageSquare size={14} className="mr-1" /> Chat
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <div className="bg-tride-card border border-tride-border p-5 rounded-3xl border-dashed">
                             <div className="text-center py-4 text-tride-text-muted">
                                 <p>No driver assigned yet</p>
                             </div>
                        </div>
                    )}

                </div>

                {/* Right Column: Map */}
                <div className="lg:col-span-2 bg-tride-card border border-tride-border rounded-3xl overflow-hidden shadow-lg relative h-full">
                     {isLoaded ? (
                        <GoogleMap
                            mapContainerStyle={mapContainerStyle}
                            zoom={13}
                            center={{ lat: Number(ride.pickup_lat), lng: Number(ride.pickup_lng) }}
                            options={{
                                styles: [
                                    { elementType: "geometry", stylers: [{ color: "#242f3e" }] },
                                    { elementType: "labels.text.stroke", stylers: [{ color: "#242f3e" }] },
                                    { elementType: "labels.text.fill", stylers: [{ color: "#746855" }] },
                                    // ... simpler dark mode style
                                ],
                                disableDefaultUI: false,
                                zoomControl: true,
                            }}
                        >
                            {/* Pickup Marker */}
                            <Marker 
                                position={{ lat: Number(ride.pickup_lat), lng: Number(ride.pickup_lng) }} 
                                label="A"
                                title={`Pickup: ${ride.pickup_address}`}
                            />
                            
                            {/* Dropoff Marker */}
                            <Marker 
                                position={{ lat: Number(ride.dropoff_lat), lng: Number(ride.dropoff_lng) }} 
                                label="B"
                                title={`Dropoff: ${ride.dropoff_address}`}
                            />

                             {/* Driver Location Marker (if in progress) */}
                             {driverLocation && window.google && (
                                <Marker
                                    position={driverLocation}
                                    icon={{
                                        path: window.google.maps.SymbolPath.FORWARD_CLOSED_ARROW,
                                        scale: 5,
                                        fillColor: "#F5C518", // T-Ride Yellow
                                        fillOpacity: 1,
                                        strokeWeight: 1
                                    }}
                                    title="Driver Location"
                                />
                             )}

                            {/* Standard Route Line */}
                            {window.google && (
                                <Polyline
                                    path={pathCoordinates}
                                    options={{
                                        strokeColor: "#F5C518", // T-Ride Yellow
                                        strokeOpacity: 0.8,
                                        strokeWeight: 4,
                                        icons: [{
                                            icon: { path: window.google.maps.SymbolPath.FORWARD_OPEN_ARROW },
                                            offset: '100%',
                                            repeat: '100px'
                                        }]
                                    }}
                                />
                            )}
                        </GoogleMap>
                     ) : (
                        <div className="h-full w-full flex items-center justify-center text-tride-text-muted">
                            <div className="text-center">
                                <MapPin size={48} className="mx-auto mb-3" />
                                <p>Loading map...</p>
                            </div>
                        </div>
                     )}
                     
                     {/* Overlay Address Details */}
                     <div className="absolute top-4 left-4 right-4 bg-tride-card/90 backdrop-blur-md p-4 rounded-2xl border border-tride-border max-w-xl mx-auto shadow-lg">
                         <div className="flex flex-col gap-3">
                             <div className="flex gap-3">
                                 <div className="mt-1">
                                     <div className="w-2 h-2 rounded-full bg-green-500"></div>
                                     <div className="w-0.5 h-8 bg-tride-border mx-auto my-1"></div>
                                     <div className="w-2 h-2 rounded-full bg-red-500"></div>
                                 </div>
                                 <div className="flex-1 space-y-4">
                                     <div>
                                         <p className="text-xs text-tride-text-muted">Pickup Location</p>
                                         <p className="text-sm font-medium text-tride-text truncate">{ride.pickup_address}</p>
                                     </div>
                                      <div>
                                         <p className="text-xs text-tride-text-muted">Dropoff Location</p>
                                         <p className="text-sm font-medium text-tride-text truncate">{ride.dropoff_address}</p>
                                     </div>
                                 </div>
                             </div>
                         </div>
                     </div>
                </div>
            </div>

            {/* Edit Route Modal */}
            {showRouteModal && (
                <div className="fixed inset-0 z-[100] bg-black/70 flex items-center justify-center p-4">
                    <div className="w-full max-w-4xl bg-tride-card border border-tride-border rounded-3xl shadow-2xl overflow-hidden">

                        <div className="p-6 border-b border-tride-border">
                            <h3 className="text-xl font-bold text-tride-text">
                                Edit Ride Route
                            </h3>
                            <p className="text-sm text-tride-text-muted mt-1">
                                {ride.ride_custom_id} • Fare and distance will be recalculated automatically.
                            </p>
                        </div>

                        <div className="p-6 max-h-[70vh] overflow-y-auto space-y-6">

                            {/* Pickup */}
                            <div>
                                <h4 className="font-bold text-green-500 mb-3">
                                    Pickup
                                </h4>

                                <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                    <input
                                        value={routeForm.pickup_address}
                                        onChange={(e) => setRouteForm(prev => ({
                                            ...prev,
                                            pickup_address: e.target.value
                                        }))}
                                        placeholder="Pickup address"
                                        className="md:col-span-3 bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                    />

                                    <input
                                        type="number"
                                        step="any"
                                        value={routeForm.pickup_lat}
                                        onChange={(e) => setRouteForm(prev => ({
                                            ...prev,
                                            pickup_lat: e.target.value
                                        }))}
                                        placeholder="Latitude"
                                        className="bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                    />

                                    <input
                                        type="number"
                                        step="any"
                                        value={routeForm.pickup_lng}
                                        onChange={(e) => setRouteForm(prev => ({
                                            ...prev,
                                            pickup_lng: e.target.value
                                        }))}
                                        placeholder="Longitude"
                                        className="bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                    />
                                </div>
                            </div>

                            {/* Stop */}
                            <div>
                                <div className="flex items-center justify-between mb-3">
                                    <h4 className="font-bold text-yellow-500">
                                        Stop
                                    </h4>

                                    <label className="flex items-center gap-2 text-xs font-bold text-tride-text-muted">
                                        <input
                                            type="checkbox"
                                            checked={routeForm.remove_stop}
                                            onChange={(e) => setRouteForm(prev => ({
                                                ...prev,
                                                remove_stop: e.target.checked
                                            }))}
                                        />
                                        Remove Stop
                                    </label>
                                </div>

                                {!routeForm.remove_stop && (
                                    <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                        <input
                                            value={routeForm.stop_address}
                                            onChange={(e) => setRouteForm(prev => ({
                                                ...prev,
                                                stop_address: e.target.value
                                            }))}
                                            placeholder="Optional stop address"
                                            className="md:col-span-3 bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                        />

                                        <input
                                            type="number"
                                            step="any"
                                            value={routeForm.stop_lat}
                                            onChange={(e) => setRouteForm(prev => ({
                                                ...prev,
                                                stop_lat: e.target.value
                                            }))}
                                            placeholder="Latitude"
                                            className="bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                        />

                                        <input
                                            type="number"
                                            step="any"
                                            value={routeForm.stop_lng}
                                            onChange={(e) => setRouteForm(prev => ({
                                                ...prev,
                                                stop_lng: e.target.value
                                            }))}
                                            placeholder="Longitude"
                                            className="bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                        />
                                    </div>
                                )}
                            </div>

                            {/* Destination */}
                            <div>
                                <h4 className="font-bold text-red-500 mb-3">
                                    Destination
                                </h4>

                                <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                    <input
                                        value={routeForm.dropoff_address}
                                        onChange={(e) => setRouteForm(prev => ({
                                            ...prev,
                                            dropoff_address: e.target.value
                                        }))}
                                        placeholder="Destination address"
                                        className="md:col-span-3 bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                    />

                                    <input
                                        type="number"
                                        step="any"
                                        value={routeForm.dropoff_lat}
                                        onChange={(e) => setRouteForm(prev => ({
                                            ...prev,
                                            dropoff_lat: e.target.value
                                        }))}
                                        placeholder="Latitude"
                                        className="bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                    />

                                    <input
                                        type="number"
                                        step="any"
                                        value={routeForm.dropoff_lng}
                                        onChange={(e) => setRouteForm(prev => ({
                                            ...prev,
                                            dropoff_lng: e.target.value
                                        }))}
                                        placeholder="Longitude"
                                        className="bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                    />
                                </div>
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-tride-text-muted mb-2">
                                    Administrative Reason
                                </label>

                                <textarea
                                    value={routeReason}
                                    onChange={(e) => setRouteReason(e.target.value)}
                                    rows={3}
                                    placeholder="Why is dispatch changing this route?"
                                    className="w-full bg-tride-hover border border-tride-border rounded-xl px-4 py-3 text-sm text-tride-text"
                                />
                            </div>

                        </div>

                        <div className="p-6 border-t border-tride-border flex justify-end gap-3">
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => setShowRouteModal(false)}
                                disabled={savingRoute}
                            >
                                Close
                            </Button>

                            <Button
                                type="button"
                                onClick={handleAdminRouteUpdate}
                                disabled={savingRoute || !routeReason.trim()}
                            >
                                {savingRoute
                                    ? "Recalculating..."
                                    : "Update Route"}
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            {/* Assign / Reassign Driver Modal */}
            {showDriverModal && (
                <div className="fixed inset-0 z-[100] bg-black/70 flex items-center justify-center p-4">
                    <div className="w-full max-w-2xl bg-tride-card border border-tride-border rounded-3xl shadow-2xl overflow-hidden">
                        <div className="p-6 border-b border-tride-border">
                            <h3 className="text-xl font-bold text-tride-text">
                                {ride.driver ? "Reassign Driver" : "Assign Driver"}
                            </h3>
                            <p className="text-sm text-tride-text-muted mt-1">
                                Ride {ride.ride_custom_id}
                                {ride.driver ? ` • Current driver: ${ride.driver.name}` : ""}
                            </p>
                        </div>

                        <div className="p-6 max-h-[55vh] overflow-y-auto space-y-3">
                            {availableDrivers.length === 0 ? (
                                <div className="text-center py-10 text-tride-text-muted">
                                    No available drivers found.
                                </div>
                            ) : (
                                availableDrivers.map((driver) => (
                                    <button
                                        key={driver.id}
                                        type="button"
                                        onClick={() => setSelectedDriverId(driver.id)}
                                        className={`w-full text-left p-4 rounded-2xl border transition-all ${
                                            selectedDriverId === driver.id
                                                ? "border-tride-yellow bg-tride-yellow/10"
                                                : "border-tride-border bg-tride-hover hover:border-tride-yellow/50"
                                        }`}
                                    >
                                        <div className="flex justify-between gap-4">
                                            <div>
                                                <p className="font-bold text-tride-text">
                                                    {driver.name}
                                                </p>
                                                <p className="text-xs text-tride-text-muted mt-1">
                                                    {driver.vehicle_type || "Vehicle N/A"}
                                                    {driver.location ? ` • ${driver.location}` : ""}
                                                </p>
                                            </div>

                                            <div className="text-right">
                                                <p className="text-sm font-bold text-tride-yellow">
                                                    ★ {Number(driver.rating || 0).toFixed(1)}
                                                </p>
                                                <p className="text-[10px] text-green-500 uppercase font-bold mt-1">
                                                    Available
                                                </p>
                                            </div>
                                        </div>
                                    </button>
                                ))
                            )}

                            {ride.driver && (
                                <div className="pt-3">
                                    <label className="block text-xs font-semibold text-tride-text-muted mb-2">
                                        Reassignment Reason
                                    </label>
                                    <textarea
                                        value={reassignReason}
                                        onChange={(e) => setReassignReason(e.target.value)}
                                        rows={3}
                                        placeholder="Reason for reassignment..."
                                        className="w-full bg-tride-hover border border-tride-border rounded-2xl px-4 py-3 text-sm text-tride-text focus:outline-none focus:border-tride-yellow"
                                    />
                                </div>
                            )}
                        </div>

                        <div className="p-6 border-t border-tride-border flex justify-end gap-3">
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => setShowDriverModal(false)}
                                disabled={savingDriver}
                            >
                                Close
                            </Button>

                            <Button
                                type="button"
                                onClick={handleAssignOrReassign}
                                disabled={!selectedDriverId || savingDriver}
                            >
                                {savingDriver
                                    ? "Saving..."
                                    : ride.driver
                                        ? "Confirm Reassignment"
                                        : "Confirm Assignment"}
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            {/* Cancel Ride Modal */}
            {showCancelModal && (
                <div className="fixed inset-0 z-[100] bg-black/70 flex items-center justify-center p-4">
                    <div className="w-full max-w-lg bg-tride-card border border-tride-border rounded-3xl shadow-2xl">
                        <div className="p-6 border-b border-tride-border">
                            <h3 className="text-xl font-bold text-red-500">
                                Cancel Ride
                            </h3>
                            <p className="text-sm text-tride-text-muted mt-1">
                                Cancel {ride.ride_custom_id}. This action will notify the rider and assigned driver.
                            </p>
                        </div>

                        <div className="p-6">
                            <label className="block text-xs font-semibold text-tride-text-muted mb-2">
                                Cancellation Reason
                            </label>

                            <textarea
                                value={cancelReason}
                                onChange={(e) => setCancelReason(e.target.value)}
                                rows={4}
                                placeholder="Enter reason for cancellation..."
                                className="w-full bg-tride-hover border border-tride-border rounded-2xl px-4 py-3 text-sm text-tride-text focus:outline-none focus:border-red-500"
                            />
                        </div>

                        <div className="p-6 border-t border-tride-border flex justify-end gap-3">
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => setShowCancelModal(false)}
                                disabled={cancellingRide}
                            >
                                Keep Ride
                            </Button>

                            <Button
                                type="button"
                                onClick={handleAdminCancel}
                                disabled={!cancelReason.trim() || cancellingRide}
                                className="bg-red-600 hover:bg-red-700 text-white"
                            >
                                {cancellingRide ? "Cancelling..." : "Cancel Ride"}
                            </Button>
                        </div>
                    </div>
                </div>
            )}

        </AdminLayout>
    )
}
