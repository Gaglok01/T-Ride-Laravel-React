<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_accounts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->enum('account_type', [
                'rider_wallet',
                'driver_earnings',
            ]);
            $table->char('currency', 3)->default('USD');

            $table->decimal('pending_balance', 15, 2)->default(0);
            $table->decimal('available_balance', 15, 2)->default(0);
            $table->decimal('reserved_balance', 15, 2)->default(0);
            $table->decimal('debt_balance', 15, 2)->default(0);
            $table->decimal('lifetime_earnings', 15, 2)->default(0);

            $table->timestamps();

            $table->unique(
                ['user_id', 'account_type', 'currency'],
                'wallet_accounts_user_type_currency_unique'
            );

            $table->index(
                ['account_type', 'currency'],
                'wallet_accounts_type_currency_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_accounts');
    }
};
