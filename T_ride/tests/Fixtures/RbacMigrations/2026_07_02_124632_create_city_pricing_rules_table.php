<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('city_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained('cities')->cascadeOnDelete();
            $table->string('product')->default('ride');
            $table->string('vehicle_type')->default('standard');
            $table->foreignId('pricing_rule_id')->constrained('pricing_rules')->cascadeOnDelete();
            $table->boolean('is_default')->default(true);
            $table->timestamps();

            $table->unique(['city_id', 'product', 'vehicle_type'], 'city_pricing_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('city_pricing_rules');
    }
};
