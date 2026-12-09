<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\DriverJobQueue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DriverJobQueueController extends Controller
{
    public function next()
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (!$driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $job = DriverJobQueue::where('driver_id', $driver->id)
            ->whereIn('status', ['pending', 'accepted'])
            ->with(['ride.rider', 'ride.vehicleType'])
            ->orderBy('position')
            ->oldest()
            ->first();

        return response()->json([
            'status' => true,
            'data' => $job,
        ]);
    }

    public function accept($id)
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (!$driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $job = DriverJobQueue::where('id', $id)
            ->where('driver_id', $driver->id)
            ->where('status', 'pending')
            ->first();

        if (!$job) {
            return response()->json(['status' => false, 'message' => 'Queued job not found'], 404);
        }

        $job->update([
            'status' => 'accepted',
            'responded_at' => now(),
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Next job accepted',
            'data' => $job->fresh(['ride.rider', 'ride.vehicleType']),
        ]);
    }

    public function decline($id)
    {
        $driver = Driver::where('user_id', Auth::id())->first();

        if (!$driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $job = DriverJobQueue::where('id', $id)
            ->where('driver_id', $driver->id)
            ->whereIn('status', ['pending', 'accepted'])
            ->first();

        if (!$job) {
            return response()->json(['status' => false, 'message' => 'Queued job not found'], 404);
        }

        $job->update([
            'status' => 'declined',
            'responded_at' => now(),
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Next job declined',
        ]);
    }
}
