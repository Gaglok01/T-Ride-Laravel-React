<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_ride_releases', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('ride_id')->unique();

            $table->string('state', 32)->default('pending');

            $table->unsignedInteger('attempt_count')->default(0);

            $table->dateTime('next_attempt_at')->nullable();

            $table->dateTime('last_attempt_at')->nullable();

            $table->dateTime('completed_at')->nullable();

            $table->string('last_error', 500)->nullable();

            $table->timestamps();

            $table->index(
                ['state', 'next_attempt_at'],
                'scheduled_release_retry_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_ride_releases');
    }
};
