<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the operational profile collected from the
     * T-Ride Partner Driver Application.
     */
    public function up(): void
    {
        Schema::table('external_drivers', function (Blueprint $table) {
            // Driver address
            $table->string('address')->nullable()->after('email_normalized');
            $table->string('address_line2')->nullable()->after('address');
            $table->string('city')->nullable()->after('address_line2');
            $table->string('state', 100)->nullable()->after('city');
            $table->string('postal_code', 20)->nullable()->after('state');

            // Vehicle
            $table->string('vehicle_make', 100)->nullable()->after('postal_code');
            $table->string('vehicle_model', 100)->nullable()->after('vehicle_make');
            $table->unsignedSmallInteger('vehicle_year')->nullable()->after('vehicle_model');
            $table->string('vehicle_color', 100)->nullable()->after('vehicle_year');
            $table->string('license_plate', 50)->nullable()->after('vehicle_color');
            $table->string('plate_state', 100)->nullable()->after('license_plate');

            // Driver license
            $table->string('drivers_license_number', 100)->nullable()->after('plate_state');
            $table->string('drivers_license_state', 100)->nullable()->after('drivers_license_number');
            $table->date('drivers_license_expiration')->nullable()->after('drivers_license_state');

            // Insurance
            $table->string('insurance_company')->nullable()->after('drivers_license_expiration');
            $table->string('insurance_policy_number', 150)->nullable()->after('insurance_company');
            $table->date('insurance_expiration')->nullable()->after('insurance_policy_number');
        });
    }

    /**
     * Reverse the profile extension without touching the
     * original ExternalDriver identity / Stripe fields.
     */
    public function down(): void
    {
        Schema::table('external_drivers', function (Blueprint $table) {
            $table->dropColumn([
                'address',
                'address_line2',
                'city',
                'state',
                'postal_code',

                'vehicle_make',
                'vehicle_model',
                'vehicle_year',
                'vehicle_color',
                'license_plate',
                'plate_state',

                'drivers_license_number',
                'drivers_license_state',
                'drivers_license_expiration',

                'insurance_company',
                'insurance_policy_number',
                'insurance_expiration',
            ]);
        });
    }
};
