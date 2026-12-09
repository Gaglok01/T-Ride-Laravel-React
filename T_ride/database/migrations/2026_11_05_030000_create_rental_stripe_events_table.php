<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_stripe_events', function (Blueprint $table) {
            $table->id();

            $table->string('stripe_event_id', 255)->unique();

            $table->string('event_type', 120);

            $table->string(
                'stripe_payment_intent_id',
                255
            )->nullable()->index();

            $table->unsignedBigInteger(
                'rental_booking_id'
            )->nullable()->index();

            $table->string('processing_status', 40)
                ->default('received');

            $table->string('payload_sha256', 64);

            $table->unsignedInteger('attempts')
                ->default(0);

            $table->timestamp('processed_at')
                ->nullable();

            $table->timestamp('last_attempt_at')
                ->nullable();

            $table->text('last_error')
                ->nullable();

            $table->timestamps();

            $table->index([
                'processing_status',
                'created_at'
            ], 'rental_stripe_events_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_stripe_events');
    }
};
