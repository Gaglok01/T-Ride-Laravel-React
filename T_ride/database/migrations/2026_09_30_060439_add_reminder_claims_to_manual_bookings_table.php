<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->timestamp('reminder_24h_claimed_at')
                ->nullable()
                ->after('reminder_24h_sent_at');

            $table->timestamp('reminder_2h_claimed_at')
                ->nullable()
                ->after('reminder_2h_sent_at');

            $table->index(
                'reminder_24h_claimed_at',
                'manual_bookings_reminder_24h_claimed_idx'
            );

            $table->index(
                'reminder_2h_claimed_at',
                'manual_bookings_reminder_2h_claimed_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->dropIndex(
                'manual_bookings_reminder_24h_claimed_idx'
            );

            $table->dropIndex(
                'manual_bookings_reminder_2h_claimed_idx'
            );

            $table->dropColumn([
                'reminder_24h_claimed_at',
                'reminder_2h_claimed_at',
            ]);
        });
    }
};
