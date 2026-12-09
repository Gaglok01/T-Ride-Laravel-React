<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_booking_broadcasts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('manual_booking_id')
                ->constrained('manual_bookings')
                ->cascadeOnDelete();

            $table->string('status', 30)
                ->default('draft')
                ->index();

            /*
             * Snapshot of the audience criteria used by the dispatcher.
             * Never use this JSON as the source of truth for recipients:
             * recipients are snapshotted in the recipient table.
             */
            $table->json('filters')->nullable();

            $table->unsignedBigInteger('created_by')->nullable();

            $table->foreignId('accepted_recipient_id')
                ->nullable();

            $table->timestamp('sent_at')->nullable();
            $table->timestamp('closed_at')->nullable();

            $table->timestamps();

            $table->index(
                ['manual_booking_id', 'status'],
                'mb_broadcast_booking_status_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_booking_broadcasts');
    }
};
