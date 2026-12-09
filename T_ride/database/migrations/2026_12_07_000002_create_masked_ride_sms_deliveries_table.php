<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('masked_ride_sms_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('inbound_message_sid', 34)->unique();
            $table->unsignedBigInteger('ride_id');
            $table->string('status', 24)->default('reserved');
            $table->string('outbound_message_sid', 34)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('masked_ride_sms_deliveries');
    }
};
