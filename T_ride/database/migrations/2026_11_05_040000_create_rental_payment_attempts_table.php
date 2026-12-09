<?php

declare(strict_types=1);

// T_RIDE_RENTAL_R6P_B1
// Schema preparation only. Do not activate payment processing.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_payment_attempts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('rentable_booking_id')
                ->constrained('rentable_bookings')
                ->restrictOnDelete();

            $table->string('idempotency_key', 191)->unique();

            $table->string('stripe_payment_intent_id', 191)
                ->nullable()
                ->unique();

            $table->string('status', 32)
                ->default('initiating');

            $table->unsignedBigInteger('amount_cents');

            $table->char('currency', 3)->default('USD');

            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();

            $table->text('last_error')->nullable();

            $table->timestamps();

            $table->index(
                ['rentable_booking_id', 'status'],
                'rental_attempts_booking_status_idx'
            );

            $table->index(
                ['status', 'created_at'],
                'rental_attempts_status_created_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_payment_attempts');
    }
};
