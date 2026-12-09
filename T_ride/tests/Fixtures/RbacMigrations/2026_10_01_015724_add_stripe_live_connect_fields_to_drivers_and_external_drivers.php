<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->string('stripe_live_account_id')
                ->nullable()
                ->unique();

            $table->boolean('stripe_live_details_submitted')
                ->default(false);

            $table->boolean('stripe_live_charges_enabled')
                ->default(false);

            $table->boolean('stripe_live_payouts_enabled')
                ->default(false);

            $table->timestamp('stripe_live_onboarding_completed_at')
                ->nullable();
        });

        Schema::table('external_drivers', function (Blueprint $table) {
            $table->string('stripe_live_account_id')
                ->nullable()
                ->unique();

            $table->boolean('stripe_live_details_submitted')
                ->default(false);

            $table->boolean('stripe_live_charges_enabled')
                ->default(false);

            $table->boolean('stripe_live_payouts_enabled')
                ->default(false);

            $table->timestamp('stripe_live_onboarding_completed_at')
                ->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->dropUnique(['stripe_live_account_id']);

            $table->dropColumn([
                'stripe_live_account_id',
                'stripe_live_details_submitted',
                'stripe_live_charges_enabled',
                'stripe_live_payouts_enabled',
                'stripe_live_onboarding_completed_at',
            ]);
        });

        Schema::table('external_drivers', function (Blueprint $table) {
            $table->dropUnique(['stripe_live_account_id']);

            $table->dropColumn([
                'stripe_live_account_id',
                'stripe_live_details_submitted',
                'stripe_live_charges_enabled',
                'stripe_live_payouts_enabled',
                'stripe_live_onboarding_completed_at',
            ]);
        });
    }
};
