<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('ride_id')
                ->nullable()
                ->after('user_id');

            $table->string('provider_payment_id')
                ->nullable()
                ->after('ride_id');

            $table->string('provider_charge_id')
                ->nullable()
                ->after('provider_payment_id');

            $table->string('purpose')
                ->nullable()
                ->after('type');

            $table->timestamp('authorized_at')
                ->nullable()
                ->after('processed_at');

            $table->timestamp('captured_at')
                ->nullable()
                ->after('authorized_at');

            $table->timestamp('failed_at')
                ->nullable()
                ->after('captured_at');

            $table->timestamp('refunded_at')
                ->nullable()
                ->after('failed_at');

            $table->foreign('ride_id')
                ->references('id')
                ->on('rides')
                ->nullOnDelete();

            $table->index(
                ['ride_id', 'type', 'status'],
                'payment_transactions_ride_type_status_idx'
            );

            $table->unique(
                'provider_payment_id',
                'payment_transactions_provider_payment_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropUnique(
                'payment_transactions_provider_payment_unique'
            );

            $table->dropIndex(
                'payment_transactions_ride_type_status_idx'
            );

            $table->dropForeign(['ride_id']);

            $table->dropColumn([
                'ride_id',
                'provider_payment_id',
                'provider_charge_id',
                'purpose',
                'authorized_at',
                'captured_at',
                'failed_at',
                'refunded_at',
            ]);
        });
    }
};
