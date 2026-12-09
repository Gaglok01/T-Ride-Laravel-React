<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'manual_booking_broadcasts',
            function (Blueprint $table) {
                $table->foreign('accepted_recipient_id')
                    ->references('id')
                    ->on('manual_booking_broadcast_recipients')
                    ->nullOnDelete();
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'manual_booking_broadcasts',
            function (Blueprint $table) {
                $table->dropForeign(
                    ['accepted_recipient_id']
                );
            }
        );
    }
};
