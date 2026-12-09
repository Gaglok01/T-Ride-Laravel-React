<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->string('pickup_country_code', 2)->nullable()->index();
            $table->string('pickup_state_code', 10)->nullable()->index();
            $table->string('pickup_city', 120)->nullable()->index();
            $table->string('pickup_location_status', 20)
                ->default('unknown')->index();
            $table->string('commercial_partner', 100)
                ->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->dropColumn([
                'pickup_country_code',
                'pickup_state_code',
                'pickup_city',
                'pickup_location_status',
                'commercial_partner',
            ]);
        });
    }
};
