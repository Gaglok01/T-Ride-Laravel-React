<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\RentableItem;
use App\Models\RentalVehicleDetail;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class PublicRentalCatalogController extends Controller
{
    private function approvedVehicles()
    {
        return RentableItem::query()
            ->where('approval_status', 'approved')
            ->whereIn(
                'id',
                RentalVehicleDetail::query()
                    ->select('rentable_item_id')
            );
    }

    public function index()
    {
        $items = $this->approvedVehicles()
            ->orderByDesc('id')
            ->limit(100)
            ->get([
                'id',
                'name',
                'description',
                'price',
                'price_unit',
                'location',
                'images',
            ]);

        $details = RentalVehicleDetail::query()
            ->whereIn('rentable_item_id', $items->pluck('id'))
            ->get([
                'rentable_item_id',
                'make',
                'model',
                'year',
                'color',
                'mileage',
                'transmission',
                'fuel_type',
                'seats',
            ])
            ->keyBy('rentable_item_id');

        $vehicles = $items->map(function ($item) use ($details) {
            $photos = collect($item->images ?? [])
                ->filter(function ($path) use ($item) {
                    return is_string($path)
                        && preg_match(
                            '#^rental-vehicle-photos/'
                            . $item->id
                            . '/[a-f0-9-]{36}\.webp$#',
                            $path
                        );
                })
                ->map(function ($path) use ($item) {
                    return route('rental.catalog.photo', [
                        'id' => $item->id,
                        'photo' => basename($path),
                    ]);
                })
                ->values()
                ->all();

            $detail = $details->get($item->id);

            return [
                'id' => $item->id,
                'name' => $item->name,
                'description' => $item->description,
                'price' => $item->price,
                'price_unit' => $item->price_unit,
                'location' => $item->location,
                'photos' => $photos,
                'specifications' => $detail
                    ? $detail->only([
                        'make',
                        'model',
                        'year',
                        'color',
                        'mileage',
                        'transmission',
                        'fuel_type',
                        'seats',
                    ])
                    : null,
            ];
        })->values()->all();

        return Inertia::render('rental/catalog', [
            'vehicles' => $vehicles,
        ]);
    }


    // R1.21B: public read-only detail for approved vehicles.
    public function show(int $id)
    {
        $item = $this->approvedVehicles()->findOrFail($id);

        $detail = RentalVehicleDetail::query()
            ->where('rentable_item_id', $id)
            ->first([
                'make', 'model', 'year', 'color',
                'mileage', 'transmission', 'fuel_type', 'seats',
            ]);

        $photos = collect($item->images ?? [])
            ->filter(function ($path) use ($id) {
                return is_string($path)
                    && preg_match(
                        '#^rental-vehicle-photos/'
                        . $id
                        . '/[a-f0-9-]{36}\.webp$#',
                        $path
                    )
                    && Storage::disk('local')->exists($path);
            })
            ->map(function ($path) use ($id) {
                return route('rental.catalog.photo', [
                    'id' => $id,
                    'photo' => basename($path),
                ]);
            })
            ->values()
            ->all();

        return Inertia::render('rental/vehicle-detail', [
            'vehicle' => [
                'id' => $item->id,
                'name' => $item->name,
                'description' => $item->description,
                'price' => $item->price,
                'price_unit' => $item->price_unit,
                'location' => $item->location,
                'photos' => $photos,
                'specifications' => $detail
                    ? $detail->only([
                        'make', 'model', 'year', 'color',
                        'mileage', 'transmission', 'fuel_type',
                        'seats',
                    ])
                    : null,
            ],
        ]);
    }

    public function photo(int $id, string $photo)
    {
        abort_unless(
            preg_match('/^[a-f0-9-]{36}\.webp$/', $photo),
            404
        );

        $item = $this->approvedVehicles()->findOrFail($id);

        $path = 'rental-vehicle-photos/'
            . $item->id . '/' . $photo;

        abort_unless(
            in_array($path, $item->images ?? [], true),
            404
        );

        abort_unless(
            Storage::disk('local')->exists($path),
            404
        );

        return response()->file(
            Storage::disk('local')->path($path),
            [
                'Content-Type' => 'image/webp',
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
}
