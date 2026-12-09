<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\RentableItem;
use App\Models\RentalOwnerProfile;
use App\Models\RentalVehicleDetail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RentalVehicleDetailsController extends Controller
{
    private function ownerItem(Request $request, int $id): RentableItem
    {
        return RentableItem::query()
            ->where('owner_id', $request->user('web')->id)
            ->findOrFail($id);
    }

    private function approvedOwner(Request $request): void
    {
        abort_unless(
            RentalOwnerProfile::query()
                ->where('user_id', $request->user('web')->id)
                ->where('verification_status', 'approved')
                ->exists(),
            403,
            'Approved rental owner required.'
        );
    }

    private function publicData(RentalVehicleDetail $detail): array
    {
        return $detail->only([
            'rentable_item_id',
            'make',
            'model',
            'year',
            'color',
            'mileage',
            'transmission',
            'fuel_type',
            'seats',
        ]);
    }

    public function show(Request $request, int $id)
    {
        $item = $this->ownerItem($request, $id);

        $detail = RentalVehicleDetail::query()
            ->where('rentable_item_id', $item->id)
            ->first();

        return response()->json([
            'status' => true,
            'data' => $detail ? $this->publicData($detail) : null,
        ]);
    }

    public function save(Request $request, int $id)
    {
        $this->approvedOwner($request);

        $data = $request->validate([
            'make' => ['required', 'string', 'max:100'],
            'model' => ['required', 'string', 'max:100'],
            'year' => ['required', 'integer', 'between:1980,2100'],
            'color' => ['nullable', 'string', 'max:80'],
            'mileage' => ['nullable', 'integer', 'min:0'],
            'transmission' => [
                'nullable',
                Rule::in(['automatic', 'manual']),
            ],
            'fuel_type' => [
                'nullable',
                Rule::in([
                    'gasoline',
                    'diesel',
                    'hybrid',
                    'electric',
                ]),
            ],
            'seats' => ['nullable', 'integer', 'between:1,30'],
            'vin' => [
                'nullable',
                'string',
                'size:17',
                'regex:/^[A-HJ-NPR-Z0-9]{17}$/i',
            ],
            'license_plate' => [
                'nullable',
                'string',
                'max:30',
            ],
        ]);

        $result = DB::transaction(function () use ($request, $id, $data) {
            $item = RentableItem::query()
                ->where('owner_id', $request->user('web')->id)
                ->lockForUpdate()
                ->findOrFail($id);

            abort_if(
                $item->bookings()->exists(),
                409,
                'Vehicle has booking history; editing is locked.'
            );

            $details = collect($data)
                ->except(['vin', 'license_plate'])
                ->all();

            $detail = RentalVehicleDetail::query()
                ->firstOrNew(['rentable_item_id' => $item->id]);

            // R1.22A: compare sensitive plaintext values before
            // assigning encrypted attributes. Re-encryption of an
            // identical value must not trigger another review.
            if (array_key_exists('vin', $data) && filled($data['vin'])) {
                $vin = strtoupper($data['vin']);

                if ($detail->vin_encrypted !== $vin) {
                    $details['vin_encrypted'] = $vin;
                }
            }

            if (
                array_key_exists('license_plate', $data)
                && filled($data['license_plate'])
            ) {
                $plate = trim($data['license_plate']);

                if ($detail->license_plate_encrypted !== $plate) {
                    $details['license_plate_encrypted'] = $plate;
                }
            }

            $detail->fill($details);

            $changed = ! $detail->exists || $detail->isDirty();

            if ($changed) {
                $detail->save();

                $item->approval_status = 'pending';
                $item->approved_at = null;
                $item->status = 'unavailable';
                $item->save();
            }

            return [
                'detail' => $detail,
                'changed' => $changed,
            ];
        }, 3);

        return response()->json([
            'status' => true,
            'message' => $result['changed']
                ? 'Vehicle details saved. Review required.'
                : 'No changes detected. Approval preserved.',
            'changed' => $result['changed'],
            'data' => $this->publicData($result['detail']),
        ]);
    }
}
