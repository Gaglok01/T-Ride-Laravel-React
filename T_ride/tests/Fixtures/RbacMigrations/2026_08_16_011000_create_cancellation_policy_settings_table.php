<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cancellation_policy_settings', function (Blueprint $table) {
            $table->id();

            $table->string('service_type', 50)->unique();
            $table->boolean('enabled')->default(true);

            // Customer cancellation timing
            $table->unsignedInteger('grace_period_seconds')->default(120);

            // Customer-facing fees by operational stage
            $table->decimal('before_assignment_fee', 10, 2)->default(0);
            $table->decimal('after_assignment_fee', 10, 2)->default(0);
            $table->decimal('en_route_fee', 10, 2)->default(0);
            $table->decimal('near_pickup_fee', 10, 2)->default(0);
            $table->decimal('arrived_fee', 10, 2)->default(0);
            $table->decimal('no_show_fee', 10, 2)->default(0);

            // Stage detection
            $table->unsignedInteger('near_pickup_radius_meters')->default(150);
            $table->unsignedInteger('no_show_wait_minutes')->default(5);

            // Fee boundaries
            $table->decimal('minimum_fee', 10, 2)->default(0);
            $table->decimal('maximum_fee', 10, 2)->default(50);

            // Distribution of collected cancellation fee
            $table->decimal('driver_share_percent', 5, 2)->default(80);
            $table->decimal('platform_share_percent', 5, 2)->default(20);

            // flat | percentage
            $table->string('charge_method', 30)->default('flat');

            // Reasons for which the fee may be waived automatically later.
            $table->json('waive_reasons')->nullable();

            // Driver-side performance policy
            $table->boolean('driver_cancellation_penalty_enabled')->default(true);

            $table->boolean('status')->default(true);

            $table->timestamps();
        });

        $now = now();

        $defaults = [
            [
                'service_type' => 'ride',
                'before_assignment_fee' => 0,
                'after_assignment_fee' => 0,
                'en_route_fee' => 5,
                'near_pickup_fee' => 7,
                'arrived_fee' => 8,
                'no_show_fee' => 10,
            ],
            [
                'service_type' => 'courier',
                'before_assignment_fee' => 0,
                'after_assignment_fee' => 0,
                'en_route_fee' => 5,
                'near_pickup_fee' => 7,
                'arrived_fee' => 8,
                'no_show_fee' => 10,
            ],
            [
                'service_type' => 'delivery',
                'before_assignment_fee' => 0,
                'after_assignment_fee' => 0,
                'en_route_fee' => 5,
                'near_pickup_fee' => 7,
                'arrived_fee' => 8,
                'no_show_fee' => 10,
            ],
            [
                'service_type' => 'rental',
                'before_assignment_fee' => 0,
                'after_assignment_fee' => 0,
                'en_route_fee' => 10,
                'near_pickup_fee' => 15,
                'arrived_fee' => 20,
                'no_show_fee' => 25,
            ],
        ];

        foreach ($defaults as $default) {
            DB::table('cancellation_policy_settings')->insert(array_merge(
                $default,
                [
                    'enabled' => true,
                    'grace_period_seconds' => 120,
                    'near_pickup_radius_meters' => 150,
                    'no_show_wait_minutes' => 5,
                    'minimum_fee' => 0,
                    'maximum_fee' => 50,
                    'driver_share_percent' => 80,
                    'platform_share_percent' => 20,
                    'charge_method' => 'flat',
                    'waive_reasons' => json_encode([
                        'driver_issue',
                        'duplicate_request',
                        'system_error',
                    ]),
                    'driver_cancellation_penalty_enabled' => true,
                    'status' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cancellation_policy_settings');
    }
};
