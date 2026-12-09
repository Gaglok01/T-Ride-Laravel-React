<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->unsignedInteger('wait_duration_seconds')
                ->nullable()
                ->after('wait_ended_at');

            $table->decimal('wait_amount', 10, 2)
                ->nullable()
                ->after('wait_rate');

            $table->decimal('driver_total_pay', 10, 2)
                ->nullable()
                ->after('wait_amount');
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->dropColumn([
                'wait_duration_seconds',
                'wait_amount',
                'driver_total_pay',
            ]);
        });
    }
};
