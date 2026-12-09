<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LoginActivityLog;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAccessLogController extends Controller
{
    public function index(Request $request)
    {
        $query = LoginActivityLog::query()->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('user_type')) {
            $query->where('user_type', $request->user_type);
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('user_agent', 'like', "%{$search}%")
                    ->orWhere('device_name', 'like', "%{$search}%")
                    ->orWhere('app_version', 'like', "%{$search}%")
                    ->orWhere('failure_reason', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate($request->get('per_page', 50));

        $deviceCounts = LoginActivityLog::select('device_fingerprint_hash', DB::raw('COUNT(DISTINCT COALESCE(email, CAST(user_id AS CHAR))) as count'))
            ->whereNotNull('device_fingerprint_hash')
            ->groupBy('device_fingerprint_hash')
            ->pluck('count', 'device_fingerprint_hash');

        $ipCounts = LoginActivityLog::select('ip_address', DB::raw('COUNT(DISTINCT COALESCE(email, CAST(user_id AS CHAR))) as count'))
            ->whereNotNull('ip_address')
            ->groupBy('ip_address')
            ->pluck('count', 'ip_address');

        $logs->getCollection()->transform(function ($log) use ($ipCounts, $deviceCounts) {
            $sameIpCount = (int) ($ipCounts[$log->ip_address] ?? 0);
            $sameDeviceCount = (int) ($deviceCounts[$log->device_fingerprint_hash] ?? 0);
            $riskFlags = [];

            if ($sameIpCount >= 2) {
                $riskFlags[] = 'Multiple accounts/IP';
            }

            if ($sameDeviceCount >= 2) {
                $riskFlags[] = 'Multiple accounts/device';
            }

            if ($log->status === 'failed') {
                $riskFlags[] = 'Failed login';
            }

            $log->setAttribute('same_ip_count', $sameIpCount);
            $log->setAttribute('same_device_count', $sameDeviceCount);
            $log->setAttribute('risk_flags', $riskFlags);

            return $log;
        });

        return response()->json([
            'status' => true,
            'data' => $logs,
        ]);
    }
    public function userHistory(Request $request, $id)
    {
        $user = User::with('roles')->findOrFail($id);

        $logs = LoginActivityLog::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);

                if ($user->email) {
                    $q->orWhere('email', $user->email);
                }

                if ($user->phone_number) {
                    $q->orWhere('phone', $user->phone_number);
                }
            })
            ->latest()
            ->paginate($request->get('per_page', 50));

        $baseQuery = LoginActivityLog::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);

                if ($user->email) {
                    $q->orWhere('email', $user->email);
                }

                if ($user->phone_number) {
                    $q->orWhere('phone', $user->phone_number);
                }
            });

        $successCount = (clone $baseQuery)->where('status', 'success')->count();
        $failedCount = (clone $baseQuery)->where('status', 'failed')->count();
        $uniqueIps = (clone $baseQuery)->whereNotNull('ip_address')->distinct('ip_address')->count('ip_address');
        $uniqueDevices = (clone $baseQuery)->whereNotNull('device_fingerprint_hash')->distinct('device_fingerprint_hash')->count('device_fingerprint_hash');
        $lastSeen = (clone $baseQuery)->max('last_seen_at');

        $knownDevices = (clone $baseQuery)
            ->whereNotNull('device_fingerprint_hash')
            ->selectRaw('device_fingerprint_hash, MAX(device_name) as device_name, MAX(platform) as platform, MAX(app_version) as app_version, COUNT(*) as count, MAX(created_at) as last_used_at')
            ->groupBy('device_fingerprint_hash')
            ->orderByDesc('last_used_at')
            ->get();

        $knownLocations = (clone $baseQuery)
            ->selectRaw('city, region, country, isp, COUNT(*) as count, MAX(created_at) as last_used_at')
            ->where(function ($q) {
                $q->whereNotNull('city')
                  ->orWhereNotNull('region')
                  ->orWhereNotNull('country');
            })
            ->groupBy('city', 'region', 'country', 'isp')
            ->orderByDesc('last_used_at')
            ->get();

        $riskScore = 'low';

        if ($failedCount >= 5 || $uniqueDevices >= 3 || $uniqueIps >= 5) {
            $riskScore = 'high';
        } elseif ($failedCount >= 2 || $uniqueDevices >= 2 || $uniqueIps >= 2) {
            $riskScore = 'medium';
        }

        $activities = ActivityLog::where('user_id', $user->id)
            ->latest()
            ->limit(200)
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone_number' => $user->phone_number,
                    'roles' => $user->roles->pluck('name'),
                    'status' => $user->status,
                    'created_at' => $user->created_at,
                ],
                'summary' => [
                    'success_logins' => $successCount,
                    'failed_logins' => $failedCount,
                    'unique_ips' => $uniqueIps,
                    'unique_devices' => $uniqueDevices,
                    'last_seen_at' => $lastSeen,
                    'risk_score' => $riskScore,
                ],
                'known_devices' => $knownDevices,
                'known_locations' => $knownLocations,
                'logs' => $logs,
                'activities' => $activities,
            ],
        ]);
    }

}
