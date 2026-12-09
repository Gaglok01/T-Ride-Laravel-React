<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->foreignId('wallet_account_id')
                ->nullable()
                ->after('user_id')
                ->constrained('wallet_accounts')
                ->nullOnDelete();

            $table->char('currency', 3)
                ->default('USD')
                ->after('amount');

            $table->string('bucket', 30)
                ->nullable();

            $table->string('source_type', 100)
                ->nullable();

            $table->string('source_id', 191)
                ->nullable();

            $table->string('idempotency_key', 191)
                ->nullable()
                ->unique('wallet_transactions_idempotency_key_unique');

            $table->json('metadata')
                ->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropForeign(['wallet_account_id']);

            $table->dropColumn([
                'wallet_account_id',
                'currency',
                'bucket',
                'source_type',
                'source_id',
                'idempotency_key',
                'metadata',
            ]);
        });
    }
};
