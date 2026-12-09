<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cancellation_records', function (Blueprint $table) {
            $table->id();

            $table->string('service_type', 30)->index();
            $table->unsignedBigInteger('reference_id')->index();
            $table->string('reference_code')->nullable();

            $table->string('cancelled_by', 30)->index();

            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->unsignedBigInteger('driver_id')->nullable()->index();

            $table->string('reason', 255);

            $table->string('stage_at_cancel', 50)->nullable();
            $table->string('previous_status', 50)->nullable();

            $table->decimal('fee_amount', 10, 2)->default(0);
            $table->decimal('driver_compensation', 10, 2)->default(0);
            $table->decimal('platform_amount', 10, 2)->default(0);

            $table->string('currency', 10)->default('USD');

            $table->decimal(
                'distance_to_pickup_meters',
                10,
                2
            )->nullable();

            /*
             * RC1 records financial liability only.
             * No wallet/card debit occurs here.
             */
            $table->boolean('charged')->default(false);
            $table->timestamp('charged_at')->nullable();

            $table->timestamp('cancelled_at');

            $table->json('metadata')->nullable();

            $table->timestamps();

            /*
             * One rider cancellation execution per ride.
             * This also protects us from accidental double execution.
             */
            $table->unique(
                ['service_type', 'reference_id', 'cancelled_by'],
                'cancellation_reference_actor_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cancellation_records');
    }
};
