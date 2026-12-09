<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_zone_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_zone_id')->constrained('service_zones')->cascadeOnDelete();
            $table->string('product')->default('ride');
            $table->string('vehicle_type')->default('standard');
            $table->foreignId('pricing_rule_id')->constrained('pricing_rules')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['service_zone_id', 'product', 'vehicle_type'], 'zone_pricing_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_zone_pricing_rules');
    }
};
