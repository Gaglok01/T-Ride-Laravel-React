<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->timestamp('appointment_at')
                ->nullable()
                ->after('scheduled_at');

            $table->index('appointment_at');
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->dropIndex(['appointment_at']);
            $table->dropColumn('appointment_at');
        });
    }
};
