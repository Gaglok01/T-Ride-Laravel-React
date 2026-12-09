<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_booking_payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('manual_booking_id')
                ->constrained('manual_bookings')
                ->cascadeOnDelete();

            /*
             * Positive customer/agency payment received by T-Ride.
             */
            $table->decimal('amount', 10, 2);

            $table->string('currency', 3)
                ->default('USD');

            /*
             * Flexible because agencies may pay by ACH, check,
             * card, wire, Zelle, etc.
             */
            $table->string('payment_method', 50)
                ->nullable();

            /*
             * Check number, ACH trace, transaction reference,
             * remittance reference, etc.
             */
            $table->string('payment_reference', 191)
                ->nullable();

            $table->timestamp('received_at');

            /*
             * Admin/dispatcher who recorded the payment.
             */
            $table->foreignId('recorded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->text('notes')
                ->nullable();

            /*
             * Optional idempotency protection for future automated
             * imports/webhooks. Manual endpoints can also supply it.
             */
            $table->string('idempotency_key', 191)
                ->nullable()
                ->unique();

            $table->timestamps();

            $table->index([
                'manual_booking_id',
                'received_at'
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_booking_payments');
    }
};
