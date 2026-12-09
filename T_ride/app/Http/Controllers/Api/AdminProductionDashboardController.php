<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class AdminProductionDashboardController extends Controller
{
    public function index(\Illuminate\Http\Request $request)
    {
        // V4F GLOBAL FILTER ENGINE
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'country' => ['nullable', 'string', 'max:2'],
            'state' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'string', 'max:120'],
            'service' => ['nullable', 'in:all,rides,manual_bookings,delivery_orders,orders,rentals'],
            'partner' => ['nullable', 'string', 'max:100'],
        ]);

        $service = $filters['service'] ?? 'all';

        $base = DB::table('manual_bookings')
            ->where('is_test', 0);

        if (!in_array($service, ['all', 'manual_bookings'], true)) {
            $base->whereRaw('1 = 0');
        }

        if (!empty($filters['from'])) {
            $base->whereDate('created_at', '>=', $filters['from']);
        }

        if (!empty($filters['to'])) {
            $base->whereDate('created_at', '<=', $filters['to']);
        }

        foreach ([
            'country' => 'pickup_country_code',
            'state' => 'pickup_state_code',
            'city' => 'pickup_city',
            'partner' => 'commercial_partner',
        ] as $parameter => $column) {
            if (!empty($filters[$parameter])) {
                $base->where($column, $filters[$parameter]);
            }
        }

        $geographicFilter = !empty($filters['country'])
            || !empty($filters['state'])
            || !empty($filters['city']);

        $partnerFilter = !empty($filters['partner']);

        $productionCount = function (string $table) use (
            $filters,
            $service,
            $geographicFilter,
            $partnerFilter
        ): int {
            if (!in_array($service, ['all', $table], true)) {
                return 0;
            }

            // Partner attribution is not yet structured for app services.
            if ($partnerFilter) {
                return 0;
            }

            $query = DB::table($table)->where('is_test', 0);

            if (!empty($filters['from'])) {
                $query->whereDate('created_at', '>=', $filters['from']);
            }

            if (!empty($filters['to'])) {
                $query->whereDate('created_at', '<=', $filters['to']);
            }

            if ($geographicFilter) {
                if ($table !== 'rides') {
                    // No verified structured pickup geography yet.
                    return 0;
                }

                $query->join(
                    'cities as dashboard_cities',
                    'rides.pickup_city_id',
                    '=',
                    'dashboard_cities.id'
                );

                if (!empty($filters['country'])) {
                    $query->where(
                        'dashboard_cities.country_code',
                        $filters['country']
                    );
                }

                if (!empty($filters['state'])) {
                    $query->where(
                        'dashboard_cities.state_code',
                        $filters['state']
                    );
                }

                if (!empty($filters['city'])) {
                    $query->where(
                        'dashboard_cities.name',
                        $filters['city']
                    );
                }
            }

            return $query->count();
        };

        $bookings = (clone $base)->count();

        $bookedValue = (float) (clone $base)->sum('fare');

        $completed = (clone $base)
            ->whereNotNull('completed_at')
            ->whereNotNull('admin_approved_at');

        $completedCount = (clone $completed)->count();
        $completedValue = (float) (clone $completed)->sum('fare');

        $completedDriverPay = (float) (clone $completed)
            ->sum('driver_total_pay');

        $received = (float) (clone $base)
            ->sum('customer_amount_received');

        $invoiced = (float) (clone $base)
            ->whereIn('invoice_status', [
                'outstanding',
                'partially_paid',
                'paid',
            ])
            ->sum('fare');

        $driverPayable = (float) (clone $base)
            ->where('payout_status', 'payable')
            ->sum('driver_total_pay');

        $activeBookings = (clone $base)
            ->whereNull('completed_at')
            ->whereNotIn('status', [
                'cancelled',
                'no_show',
                'approved',
            ])
            ->count();

        $recentBookings = (clone $base)
            ->select(
                'booking_id',
                'status',
                'fare',
                'invoice_status',
                'payout_status',
                'scheduled_at',
                'completed_at',
                'created_at'
            )
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();


        // V4C: Real production bookings only.
        // Group by the date the booking was created.
        $dailyRows = (clone $base)
            ->selectRaw('DATE(created_at) as booking_date')
            ->selectRaw('COUNT(*) as booking_count')
            ->selectRaw('COALESCE(SUM(fare), 0) as booked_value')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('booking_date')
            ->get();

        $bookingTrend = $dailyRows->map(function ($row) {
            return [
                'date' => $row->booking_date,
                'bookings' => (int) $row->booking_count,
                'value' => round((float) $row->booked_value, 2),
            ];
        })->values();

        $statusRows = (clone $base)
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $bookingStatus = $statusRows->map(function ($row) {
            return [
                'name' => $row->status,
                'value' => (int) $row->total,
            ];
        })->values();

        $financialOverview = [
            ['name' => 'Booked', 'value' => round($bookedValue, 2)],
            ['name' => 'Approved', 'value' => round($completedValue, 2)],
            ['name' => 'Invoiced', 'value' => round($invoiced, 2)],
            ['name' => 'Received', 'value' => round($received, 2)],
        ];


        // V4E-2: Production-only service volumes.
        // Revenue for application services will be integrated
        // after their payment and completion rules are verified.
        $servicePerformance = [
            [
                'service' => 'Rides',
                'source' => 'rides',
                'bookings' => $productionCount('rides'),
                'revenue' => null,
            ],
            [
                'service' => 'Manual Bookings',
                'source' => 'manual_bookings',
                'bookings' => (clone $base)->count(),
                'revenue' => round($bookedValue, 2),
            ],
            [
                'service' => 'Deliveries',
                'source' => 'delivery_orders',
                'bookings' => $productionCount('delivery_orders'),
                'revenue' => null,
            ],
            [
                'service' => 'Couriers',
                'source' => 'orders',
                'bookings' => $productionCount('orders'),
                'revenue' => null,
            ],
            [
                'service' => 'Rentals',
                'source' => 'rentals',
                'bookings' => $productionCount('rentals'),
                'revenue' => null,
            ],
        ];


        // T-RIDE V4H-4E VERIFIED ANALYTICS
        // Only recorded customer receipts are recognized as revenue.
        // Group receipts by customer_paid_at, never booking creation date.

        $analyticsMonthlyRows = DB::table('manual_bookings')
            ->where('is_test', 0)
            ->where('customer_amount_received', '>', 0)
            ->whereNotNull('customer_paid_at')
            ->selectRaw("DATE_FORMAT(customer_paid_at, '%Y-%m') as period")
            ->addSelect('type')
            ->selectRaw('SUM(customer_amount_received) as received')
            ->groupByRaw("DATE_FORMAT(customer_paid_at, '%Y-%m')")
            ->groupBy('type')
            ->orderBy('period')
            ->get();

        $analyticsRevenueTrend = $analyticsMonthlyRows
            ->groupBy('period')
            ->map(function ($rows, $period) {
                $result = [
                    'period' => $period,
                    'rides' => 0,
                    'delivery' => 0,
                    'courier' => 0,
                    'rentals' => 0,
                ];

                foreach ($rows as $row) {
                    $key = match ($row->type) {
                        'ride' => 'rides',
                        'delivery' => 'delivery',
                        'courier' => 'courier',
                        'rental' => 'rentals',
                        default => null,
                    };

                    if ($key !== null) {
                        $result[$key] += (float) $row->received;
                    }
                }

                return $result;
            })
            ->values();

        $analyticsDistribution = collect([
            ['name' => 'Rides', 'key' => 'rides'],
            ['name' => 'Food Delivery', 'key' => 'delivery'],
            ['name' => 'Courier', 'key' => 'courier'],
            ['name' => 'Rentals', 'key' => 'rentals'],
        ])->map(function ($service) use ($analyticsRevenueTrend) {
            return [
                'name' => $service['name'],
                'value' => round(
                    $analyticsRevenueTrend->sum($service['key']),
                    2
                ),
            ];
        });

        return response()->json([
            'status' => true,
            'data' => [
                'mode' => 'production',
                'source' => 'manual_bookings',
                'metrics' => [
                    'bookings' => $bookings,
                    'booked_value' => round($bookedValue, 2),
                    'completed_count' => $completedCount,
                    'completed_value' => round($completedValue, 2),
                    'received' => round($received, 2),
                    'invoiced_value' => round($invoiced, 2),
                    'driver_payable' => round($driverPayable, 2),
                    'completed_driver_pay' => round($completedDriverPay, 2),
                    'estimated_completed_margin' =>
                        round($completedValue - $completedDriverPay, 2),
                    'active_bookings' => $activeBookings,
                ],
                'recent_bookings' => $recentBookings,
                'booking_trend' => $bookingTrend,
                'booking_status' => $bookingStatus,
                'financial_overview' => $financialOverview,
                'analytics_revenue_trend' => $analyticsRevenueTrend,
                'analytics_revenue_distribution' => $analyticsDistribution,
                'analytics_revenue_summary' => [
                    'booked' => round($bookedValue, 2),
                    'approved' => round($completedValue, 2),
                    'received' => round($received, 2),
                ],
                'service_performance' => $servicePerformance,
                  'applied_filters' => $filters,
                  'geo_registry' => collect(
                      DB::table('cities')
                          ->where('status', 'active')
                          ->select(
                              'country_code',
                              'state_code',
                              'name'
                          )
                          ->get()
                  )->merge(
                      DB::table('manual_bookings')
                          ->where('is_test', 0)
                          ->whereNotNull('pickup_country_code')
                          ->selectRaw('pickup_country_code as country_code')
                          ->selectRaw('pickup_state_code as state_code')
                          ->selectRaw('pickup_city as name')
                          ->get()
                  )->map(function ($location) {
                      // V4G CASCADING GEO REGISTRY
                      return [
                          'country' => $location->country_code,
                          'state' => $location->state_code,
                          'city' => $location->name,
                      ];
                  })->filter(function ($location) {
                      return !empty($location['country'])
                          && !empty($location['city']);
                  })->unique(function ($location) {
                      return implode('|', [
                          $location['country'],
                          $location['state'],
                          $location['city'],
                      ]);
                  })->sortBy(function ($location) {
                      return implode('|', [
                          $location['country'],
                          $location['state'],
                          $location['city'],
                      ]);
                  })->values(),

                  'filter_options' => [
                      // V4G INTERNATIONAL GEO REGISTRY
                      'countries' => collect(
                          DB::table('cities')
                              ->where('status', 'active')
                              ->whereNotNull('country_code')
                              ->pluck('country_code')
                      )->merge(
                          DB::table('manual_bookings')
                              ->where('is_test', 0)
                              ->whereNotNull('pickup_country_code')
                              ->pluck('pickup_country_code')
                      )->filter()->unique()->sort()->values(),

                      'states' => collect(
                          DB::table('cities')
                              ->where('status', 'active')
                              ->whereNotNull('state_code')
                              ->pluck('state_code')
                      )->merge(
                          DB::table('manual_bookings')
                              ->where('is_test', 0)
                              ->whereNotNull('pickup_state_code')
                              ->pluck('pickup_state_code')
                      )->filter()->unique()->sort()->values(),

                      'cities' => collect(
                          DB::table('cities')
                              ->where('status', 'active')
                              ->pluck('name')
                      )->merge(
                          DB::table('manual_bookings')
                              ->where('is_test', 0)
                              ->whereNotNull('pickup_city')
                              ->pluck('pickup_city')
                      )->filter()->unique()->sort()->values(),

                      'partners' => DB::table('manual_bookings')
                          ->where('is_test', 0)
                          ->whereNotNull('commercial_partner')
                          ->distinct()
                          ->orderBy('commercial_partner')
                          ->pluck('commercial_partner'),

                  ],
                  'geographic_performance' => (clone $base)
                      ->selectRaw("COALESCE(pickup_country_code, 'Unknown') as country")
                      ->selectRaw("COALESCE(pickup_state_code, 'Unknown') as state")
                      ->selectRaw("COALESCE(pickup_city, 'Unknown') as city")
                      ->selectRaw('COUNT(*) as bookings')
                      ->selectRaw('COALESCE(SUM(fare), 0) as booked_value')
                      ->groupBy(
                          'pickup_country_code',
                          'pickup_state_code',
                          'pickup_city'
                      )
                      ->orderByDesc('booked_value')
                      ->get(),
            ],
        ]);
    }
}
