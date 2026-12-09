<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_vehicle_details', function (Blueprint $table) {
            $table->id();

            $table->foreignId('rentable_item_id')
                ->unique()
                ->constrained('rentable_items')
                ->cascadeOnDelete();

            $table->string('make', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('color', 80)->nullable();

            $table->unsignedInteger('mileage')->nullable();
            $table->string('transmission', 50)->nullable();
            $table->string('fuel_type', 50)->nullable();
            $table->unsignedTinyInteger('seats')->nullable();

            // Sensitive operational information.
            // Never return these fields in public listing APIs.
            $table->text('vin_encrypted')->nullable();
            $table->text('license_plate_encrypted')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_vehicle_details');
    }
};
