<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('masked_relay_calls', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('ride_id')->index();

            $table->unsignedInteger('relay_generation');

            $table->string('parent_call_sid', 64)->unique();

            $table->string('child_call_sid', 64)
                ->nullable()
                ->unique();

            $table->string('status', 32)->default('initiated');

            $table->string('direction', 16);

            $table->timestamp('connected_at')->nullable();

            $table->timestamp('ended_at')->nullable();

            $table->timestamp('termination_requested_at')->nullable();

            $table->timestamp('termination_confirmed_at')->nullable();

            $table->timestamps();

            $table->index([
                'ride_id',
                'relay_generation',
                'status',
            ], 'masked_calls_ride_generation_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('masked_relay_calls');
    }
};
