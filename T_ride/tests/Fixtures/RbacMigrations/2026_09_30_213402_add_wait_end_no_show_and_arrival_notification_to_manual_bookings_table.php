<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->timestamp('wait_ended_at')
                ->nullable()
                ->after('wait_started_at');

            $table->timestamp('no_show_at')
                ->nullable()
                ->after('arrived_pickup_at');

            /*
             * Makes ARRIVED -> customer notification idempotent.
             * We record successful delivery so repeated progress requests
             * do not repeatedly notify the passenger.
             */
            $table->timestamp('customer_arrival_notified_at')
                ->nullable()
                ->after('assignment_notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->dropColumn([
                'wait_ended_at',
                'no_show_at',
                'customer_arrival_notified_at',
            ]);
        });
    }
};
