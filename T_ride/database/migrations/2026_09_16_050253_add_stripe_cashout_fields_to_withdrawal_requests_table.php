<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->foreignId('wallet_account_id')
                ->nullable()
                ->after('user_id')
                ->constrained('wallet_accounts')
                ->nullOnDelete();

            $table->foreignId('driver_id')
                ->nullable()
                ->after('wallet_account_id')
                ->constrained('drivers')
                ->nullOnDelete();

            $table->char('currency', 3)
                ->default('USD')
                ->after('amount');

            $table->string('stripe_account_id')
                ->nullable()
                ->after('currency');

            $table->string('stripe_transfer_id')
                ->nullable()
                ->unique()
                ->after('stripe_account_id');

            $table->string('stripe_payout_id')
                ->nullable()
                ->unique()
                ->after('stripe_transfer_id');

            $table->string('failure_code')
                ->nullable()
                ->after('status');

            $table->text('failure_message')
                ->nullable()
                ->after('failure_code');

            $table->timestamp('reserved_at')
                ->nullable()
                ->after('failure_message');

            $table->timestamp('processing_at')
                ->nullable()
                ->after('reserved_at');

            $table->timestamp('paid_at')
                ->nullable()
                ->after('processing_at');

            $table->timestamp('failed_at')
                ->nullable()
                ->after('paid_at');

            $table->timestamp('released_at')
                ->nullable()
                ->after('failed_at');
        });
    }

    public function down(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->dropForeign(['wallet_account_id']);
            $table->dropForeign(['driver_id']);

            $table->dropUnique(['stripe_transfer_id']);
            $table->dropUnique(['stripe_payout_id']);

            $table->dropColumn([
                'wallet_account_id',
                'driver_id',
                'currency',
                'stripe_account_id',
                'stripe_transfer_id',
                'stripe_payout_id',
                'failure_code',
                'failure_message',
                'reserved_at',
                'processing_at',
                'paid_at',
                'failed_at',
                'released_at',
            ]);
        });
    }
};
