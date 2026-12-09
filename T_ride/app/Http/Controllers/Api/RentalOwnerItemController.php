<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RentableItem;
use App\Models\RentalOwnerProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RentalOwnerItemController extends Controller
{
    private function approvedOwner(Request $request): bool
    {
        return RentalOwnerProfile::where(
            'user_id',
            $request->user()->id
        )->where(
            'verification_status',
            'approved'
        )->exists();
    }

    private function itemForOwner(Request $request, int $id)
    {
        return RentableItem::where(
            'owner_id',
            $request->user()->id
        )->findOrFail($id);
    }

    public function index(Request $request)
    {
        return response()->json([
            'status' => true,
            'data' => RentableItem::where(
                'owner_id',
                $request->user()->id
            )->latest()->paginate(20),
        ]);
    }

    public function show(Request $request, int $id)
    {
        return response()->json([
            'status' => true,
            'data' => $this->itemForOwner($request, $id),
        ]);
    }

    public function store(Request $request)
    {
        if (!$this->approvedOwner($request)) {
            return response()->json([
                'status' => false,
                'message' => 'Owner verification required.',
            ], 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(['Car'])],
            'description' => ['nullable', 'string', 'max:10000'],
            'price' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'price_unit' => ['required', Rule::in(['day'])],
            'location' => ['required', 'string', 'max:255'],
            'features' => ['nullable', 'array', 'max:30'],
            'features.*' => ['string', 'max:255'],
        ]);

        $item = DB::transaction(function () use ($request, $data) {
            $item = new RentableItem();

            $item->fill($data);
            $item->owner_id = $request->user()->id;
            $item->status = 'unavailable';
            $item->approval_status = 'pending';
            $item->approved_at = null;
            $item->save();

            return $item;
        });

        return response()->json([
            'status' => true,
            'message' => 'Listing submitted for review.',
            'data' => $item,
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        if (!$this->approvedOwner($request)) {
            return response()->json([
                'status' => false,
                'message' => 'Owner verification required.',
            ], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'category' => ['sometimes', 'required', Rule::in(['Car'])],
            'description' => ['nullable', 'string', 'max:10000'],
            'price' => ['sometimes', 'required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'price_unit' => ['sometimes', 'required', Rule::in(['day'])],
            'location' => ['sometimes', 'required', 'string', 'max:255'],
            'features' => ['nullable', 'array', 'max:30'],
            'features.*' => ['string', 'max:255'],
        ]);

        $item = DB::transaction(function () use ($request, $id, $data) {
            $item = RentableItem::where(
                'owner_id',
                $request->user()->id
            )->lockForUpdate()->findOrFail($id);

            if ($item->bookings()->exists()) {
                abort(409, 'Listing has booking history; editing is locked.');
            }

            $item->fill($data);

            // R1.22A: submitted data alone is not a modification.
            $changed = $item->isDirty();

            if ($changed) {
                $item->approval_status = 'pending';
                $item->approved_at = null;
                $item->status = 'unavailable';
                $item->save();
            }

            return [
                'item' => $item,
                'changed' => $changed,
            ];
        });

        return response()->json([
            'status' => true,
            'message' => $item['changed']
                ? 'Listing updated; review required.'
                : 'No changes detected. Approval preserved.',
            'changed' => $item['changed'],
            'data' => $item['item'],
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        if (!$this->approvedOwner($request)) {
            return response()->json([
                'status' => false,
                'message' => 'Owner verification required.',
            ], 403);
        }

        DB::transaction(function () use ($request, $id) {
            $item = RentableItem::where(
                'owner_id',
                $request->user()->id
            )->lockForUpdate()->findOrFail($id);

            $item->status = 'unavailable';
            $item->save();
        });

        return response()->json([
            'status' => true,
            'message' => 'Listing withdrawn.',
        ]);
    }
}
