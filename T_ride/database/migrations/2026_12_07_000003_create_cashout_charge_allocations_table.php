<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashout_charge_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('withdrawal_request_id');
            $table->unsignedBigInteger('wallet_transaction_id');
            $table->string('stripe_source_charge_id', 255);
            $table->unsignedBigInteger('gross_cents');
            $table->unsignedBigInteger('net_cents');
            $table->string('status', 24)->default('reserved');
            $table->string('stripe_transfer_id', 255)->nullable()->unique();
            $table->timestamps();

            $table->unique(
                ['withdrawal_request_id', 'wallet_transaction_id'],
                'cashout_charge_allocations_withdrawal_credit_unique'
            );
            $table->index(
                ['wallet_transaction_id', 'status'],
                'cashout_charge_allocations_credit_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashout_charge_allocations');
    }
};
