<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'external_driver_settlements',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('manual_booking_id')
                    ->constrained('manual_bookings')
                    ->cascadeOnDelete();

                $table->foreignId('external_driver_id')
                    ->constrained('external_drivers')
                    ->restrictOnDelete();

                /*
                 * Immutable financial snapshot.
                 */
                $table->decimal('amount', 10, 2);

                $table->string('currency', 3)
                    ->default('USD');

                /*
                 * pending
                 * transfer_created
                 * payout_created
                 * posted
                 * failed
                 */
                $table->string('status', 40)
                    ->default('pending')
                    ->index();

                /*
                 * Snapshot of the destination used for this settlement.
                 */
                $table->string('stripe_account_id', 191);

                /*
                 * Stable application idempotency identity.
                 * One external settlement per booking.
                 */
                $table->string('idempotency_key', 191)
                    ->unique();

                /*
                 * Stripe-side durable evidence.
                 */
                $table->string('stripe_transfer_id', 191)
                    ->nullable()
                    ->unique();

                $table->string('stripe_payout_id', 191)
                    ->nullable()
                    ->unique();

                /*
                 * Standard by default.
                 */
                $table->string('payout_method', 20)
                    ->default('standard');

                $table->timestamp('transfer_created_at')
                    ->nullable();

                $table->timestamp('payout_created_at')
                    ->nullable();

                $table->timestamp('posted_at')
                    ->nullable();

                $table->timestamp('failed_at')
                    ->nullable();

                $table->text('last_error')
                    ->nullable();

                $table->unsignedInteger('attempt_count')
                    ->default(0);

                $table->timestamps();

                /*
                 * A booking must never acquire a second settlement.
                 */
                $table->unique('manual_booking_id');

                $table->index([
                    'external_driver_id',
                    'status',
                ]);
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'external_driver_settlements'
        );
    }
};
