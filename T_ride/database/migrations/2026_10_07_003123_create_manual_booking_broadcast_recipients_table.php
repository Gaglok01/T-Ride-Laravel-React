<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'manual_booking_broadcast_recipients',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('broadcast_id')
                    ->constrained('manual_booking_broadcasts')
                    ->cascadeOnDelete();

                /*
                 * Exactly one identity source should be populated:
                 *
                 * - driver_id          => registered T-Ride driver
                 * - external_driver_id => registered external driver
                 */
                $table->foreignId('driver_id')
                    ->nullable()
                    ->constrained('drivers')
                    ->nullOnDelete();

                $table->foreignId('external_driver_id')
                    ->nullable()
                    ->constrained('external_drivers')
                    ->nullOnDelete();

                /*
                 * Contact snapshot used for this specific broadcast.
                 * Profile changes later must not rewrite history.
                 */
                $table->string('name')->nullable();
                $table->string('phone', 50)->nullable();
                $table->string('email')->nullable();

                /*
                 * Plain token is NEVER persisted.
                 * Only SHA-256 digest is stored.
                 */
                $table->char('token_hash', 64)->unique();

                $table->timestamp('token_expires_at')->nullable();

                $table->string('status', 30)
                    ->default('pending')
                    ->index();

                $table->timestamp('sms_sent_at')->nullable();
                $table->timestamp('email_sent_at')->nullable();

                $table->timestamp('opened_at')->nullable();
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('declined_at')->nullable();
                $table->timestamp('expired_at')->nullable();

                $table->timestamps();

                $table->unique(
                    ['broadcast_id', 'driver_id'],
                    'mb_broadcast_registered_driver_unique'
                );

                $table->unique(
                    ['broadcast_id', 'external_driver_id'],
                    'mb_broadcast_external_driver_unique'
                );

                $table->index(
                    ['broadcast_id', 'status'],
                    'mb_broadcast_recipient_status_idx'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'manual_booking_broadcast_recipients'
        );
    }
};
