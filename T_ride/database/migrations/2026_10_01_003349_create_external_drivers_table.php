<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_drivers', function (Blueprint $table) {
            $table->id();

            $table->string('name');

            $table->string('phone')->nullable();
            $table->string('phone_normalized')->nullable()->index();

            $table->string('email')->nullable();
            $table->string('email_normalized')->nullable()->index();

            /*
             * Stripe Connect identity.
             *
             * No raw bank/card details are stored by T-Ride.
             */
            $table->string('stripe_account_id')
                ->nullable()
                ->unique();

            $table->boolean('stripe_details_submitted')
                ->default(false);

            $table->boolean('stripe_charges_enabled')
                ->default(false);

            $table->boolean('stripe_payouts_enabled')
                ->default(false);

            $table->timestamp('stripe_onboarding_completed_at')
                ->nullable();

            $table->string('status')
                ->default('active')
                ->index();

            $table->timestamps();
        });

        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->foreignId('external_driver_id')
                ->nullable()
                ->after('assigned_driver_id')
                ->constrained('external_drivers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('external_driver_id');
        });

        Schema::dropIfExists('external_drivers');
    }
};
