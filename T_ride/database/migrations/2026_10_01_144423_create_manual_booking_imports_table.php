<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_booking_imports', function (Blueprint $table) {
            $table->id();

            /*
             * Source of the PO.
             *
             * admin_upload = uploaded manually by dispatcher/admin
             * email        = received through the future inbound-email pipeline
             */
            $table->string('source', 30)->default('admin_upload')->index();

            /*
             * Import lifecycle only.
             *
             * This is deliberately separate from ManualBooking operational
             * statuses. Nothing in this table is dispatchable.
             */
            $table->string('status', 30)
                ->default('uploaded')
                ->index();

            /*
             * Original PO file.
             *
             * stored_path points to PRIVATE Laravel storage.
             */
            $table->string('original_filename');
            $table->string('stored_path');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();

            /*
             * SHA-256 provides deterministic file-level duplicate detection.
             */
            $table->char('sha256', 64)->index();

            /*
             * Email provenance.
             *
             * These remain nullable for admin uploads.
             */
            $table->string('email_message_id', 512)
                ->nullable()
                ->unique();

            $table->string('email_from', 512)->nullable();
            $table->text('email_subject')->nullable();
            $table->timestamp('email_received_at')->nullable();

            /*
             * Agency / PO reference extracted from the document.
             */
            $table->string('reference_number', 255)
                ->nullable()
                ->index();

            /*
             * Parser output.
             */
            $table->json('parsed_data')->nullable();
            $table->json('parse_confidence')->nullable();
            $table->json('parse_warnings')->nullable();

            $table->text('parse_error')->nullable();
            $table->timestamp('parsed_at')->nullable();

            /*
             * Normalized geographic result.
             */
            $table->string('detected_timezone', 100)->nullable();

            $table->decimal('pickup_lat', 10, 8)->nullable();
            $table->decimal('pickup_lng', 11, 8)->nullable();

            $table->decimal('dropoff_lat', 10, 8)->nullable();
            $table->decimal('dropoff_lng', 11, 8)->nullable();

            /*
             * A ManualBooking is created ONLY after admin approval.
             */
            $table->foreignId('manual_booking_id')
                ->nullable()
                ->unique()
                ->constrained('manual_bookings')
                ->nullOnDelete();

            /*
             * Review audit.
             *
             * Keep reviewer nullable so imports survive user deletion.
             */
            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('reviewed_at')->nullable();

            $table->text('review_notes')->nullable();

            $table->timestamps();

            /*
             * Useful for duplicate investigation without making every
             * identical file globally impossible. The application layer
             * will decide whether a duplicate should be rejected/reused.
             */
            $table->index(
                ['sha256', 'source'],
                'manual_booking_imports_sha_source_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_booking_imports');
    }
};
