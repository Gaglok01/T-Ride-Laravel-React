<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_zones', function (Blueprint $table) {
            if (!Schema::hasColumn('service_zones', 'base_fare')) {
                $table->decimal('base_fare', 10, 2)->nullable()->after('price_multiplier');
            }
            if (!Schema::hasColumn('service_zones', 'per_km')) {
                $table->decimal('per_km', 10, 2)->nullable()->after('base_fare');
            }
            if (!Schema::hasColumn('service_zones', 'per_minute')) {
                $table->decimal('per_minute', 10, 2)->nullable()->after('per_km');
            }
            if (!Schema::hasColumn('service_zones', 'min_fare')) {
                $table->decimal('min_fare', 10, 2)->nullable()->after('per_minute');
            }
            if (!Schema::hasColumn('service_zones', 'surge_multiplier')) {
                $table->decimal('surge_multiplier', 4, 2)->default(1.00)->after('min_fare');
            }
            if (!Schema::hasColumn('service_zones', 'dispatch_radius_meters')) {
                $table->integer('dispatch_radius_meters')->nullable()->after('surge_multiplier');
            }
            if (!Schema::hasColumn('service_zones', 'services')) {
                $table->json('services')->nullable()->after('dispatch_radius_meters');
            }
        });
    }

    public function down(): void
    {
        Schema::table('service_zones', function (Blueprint $table) {
            foreach (['base_fare','per_km','per_minute','min_fare','dispatch_radius_meters','services'] as $column) {
                if (Schema::hasColumn('service_zones', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
