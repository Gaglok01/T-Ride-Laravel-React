<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->foreignId('pickup_city_id')->nullable()->after('dropoff_lng')->constrained('cities')->nullOnDelete();
            $table->foreignId('pickup_zone_id')->nullable()->after('pickup_city_id')->constrained('service_zones')->nullOnDelete();
            $table->string('pricing_source')->nullable()->after('fare');
            $table->string('distance_unit', 10)->nullable()->after('pricing_source');
            $table->decimal('distance_value', 10, 2)->nullable()->after('distance_unit');
            $table->decimal('distance_rate', 10, 2)->nullable()->after('distance_value');
            $table->decimal('surge_multiplier', 4, 2)->default(1.00)->after('distance_rate');
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pickup_city_id');
            $table->dropConstrainedForeignId('pickup_zone_id');
            $table->dropColumn(['pricing_source','distance_unit','distance_value','distance_rate','surge_multiplier']);
        });
    }
};
