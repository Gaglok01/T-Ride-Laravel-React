<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RentalOwnerProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RentalOwnerController extends Controller
{
    public function show(Request $request)
    {
        $profile = RentalOwnerProfile::where(
            'user_id',
            $request->user()->id
        )->first();

        return response()->json([
            'status' => true,
            'data' => $profile,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'business_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'max:255'],
        ]);

        $userId = $request->user()->id;

        $profile = DB::transaction(function () use ($userId, $data) {
            return RentalOwnerProfile::firstOrCreate(
                ['user_id' => $userId],
                array_merge($data, [
                    'verification_status' => 'pending',
                ])
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Rental owner profile available',
            'data' => $profile,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'business_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'required', 'string', 'max:30'],
            'city' => ['sometimes', 'required', 'string', 'max:255'],
            'state' => ['sometimes', 'required', 'string', 'max:255'],
        ]);

        $profile = RentalOwnerProfile::where(
            'user_id',
            $request->user()->id
        )->firstOrFail();

        if (!empty($data) && $profile->verification_status === 'approved') {
            $data['verification_status'] = 'pending';
        }

        $profile->update($data);

        return response()->json([
            'status' => true,
            'message' => 'Rental owner profile updated',
            'data' => $profile->fresh(),
        ]);
    }
}
