<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_job_queues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->foreignId('ride_id')->nullable()->constrained('rides')->nullOnDelete();
            $table->string('order_type')->default('ride');
            $table->string('status')->default('pending');
            $table->unsignedInteger('position')->default(1);
            $table->timestamp('offered_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'status']);
            $table->index(['ride_id', 'order_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_job_queues');
    }
};
