<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rentable_bookings', function (Blueprint $table) {
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();

            $table->decimal('daily_rate', 15, 2)->nullable();
            $table->unsignedInteger('rental_days')->nullable();

            $table->decimal('base_amount', 15, 2)->nullable();
            $table->decimal('commission_amount', 15, 2)->nullable();
            $table->decimal('owner_amount', 15, 2)->nullable();

            $table->string('currency', 3)->default('USD');
            $table->string('payment_status')->default('unpaid');

            $table->string('stripe_payment_intent_id')
                ->nullable()
                ->unique();

            $table->timestamp('expires_at')->nullable();

            $table->index(
                ['rentable_item_id', 'start_date', 'end_date'],
                'rental_booking_dates_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('rentable_bookings', function (Blueprint $table) {
            $table->dropIndex('rental_booking_dates_idx');
            $table->dropUnique(
                'rentable_bookings_stripe_payment_intent_id_unique'
            );

            $table->dropColumn([
                'start_date',
                'end_date',
                'daily_rate',
                'rental_days',
                'base_amount',
                'commission_amount',
                'owner_amount',
                'currency',
                'payment_status',
                'stripe_payment_intent_id',
                'expires_at',
            ]);
        });
    }
};
