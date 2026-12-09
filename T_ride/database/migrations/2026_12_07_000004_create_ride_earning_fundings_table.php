<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_earning_fundings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ride_id')->unique();
            $table->unsignedBigInteger('wallet_transaction_id')->unique();
            $table->unsignedBigInteger('driver_id');
            $table->string('stripe_charge_id', 255)->unique();
            $table->string('stripe_account_id', 255);
            $table->unsignedBigInteger('amount_cents');
            $table->char('currency', 3);
            $table->string('status', 24)->default('pending_transfer');
            $table->string('stripe_transfer_id', 255)->nullable()->unique();
            $table->timestamp('transfer_attempted_at')->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_earning_fundings');
    }
};
