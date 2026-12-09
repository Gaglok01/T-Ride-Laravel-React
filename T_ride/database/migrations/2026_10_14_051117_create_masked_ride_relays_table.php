<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('masked_ride_relays', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('ride_id')->unique();
            $table->unsignedBigInteger('rider_user_id');
            $table->unsignedBigInteger('driver_user_id');

            $table->string('relay_number', 16);

            $table->string('status', 16)->default('active');
            $table->unsignedInteger('version')->default(1);

            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();

            $table->timestamps();

            $table->index(
                ['relay_number', 'status', 'expires_at'],
                'masked_relay_lookup_idx'
            );

            $table->index(
                ['rider_user_id', 'status'],
                'masked_relay_rider_idx'
            );

            $table->index(
                ['driver_user_id', 'status'],
                'masked_relay_driver_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('masked_ride_relays');
    }
};
