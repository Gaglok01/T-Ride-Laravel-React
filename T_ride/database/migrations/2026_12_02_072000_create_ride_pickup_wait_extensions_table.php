<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ride_pickup_wait_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->unique()->constrained('rides')->cascadeOnDelete();
            $table->unsignedBigInteger('requested_by_driver_id');
            $table->unsignedSmallInteger('offered_minutes');
            $table->unsignedInteger('rate_cents_per_minute');
            $table->string('status', 16)->default('pending');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_pickup_wait_extensions');
    }
};
