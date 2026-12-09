<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->decimal('base_fare', 10, 2)->nullable()->after('distance_unit');
            $table->decimal('per_km', 10, 2)->nullable()->after('base_fare');
            $table->decimal('per_mile', 10, 2)->nullable()->after('per_km');
            $table->decimal('per_minute', 10, 2)->nullable()->after('per_mile');
            $table->decimal('min_fare', 10, 2)->nullable()->after('per_minute');
            $table->decimal('price_multiplier', 8, 2)->default(1)->after('min_fare');
            $table->decimal('surge_multiplier', 8, 2)->default(1)->after('price_multiplier');
        });

        Schema::table('service_zones', function (Blueprint $table) {
            $table->boolean('use_city_pricing')->default(true)->after('city_id');
            $table->string('place_id')->nullable()->after('name');
            $table->string('formatted_address')->nullable()->after('place_id');
        });
    }

    public function down(): void
    {
        Schema::table('service_zones', function (Blueprint $table) {
            $table->dropColumn(['use_city_pricing', 'place_id', 'formatted_address']);
        });

        Schema::table('cities', function (Blueprint $table) {
            $table->dropColumn([
                'base_fare',
                'per_km',
                'per_mile',
                'per_minute',
                'min_fare',
                'price_multiplier',
                'surge_multiplier',
            ]);
        });
    }
};
