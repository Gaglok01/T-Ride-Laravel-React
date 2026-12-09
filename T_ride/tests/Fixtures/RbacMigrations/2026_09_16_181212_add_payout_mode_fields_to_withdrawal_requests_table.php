<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->string('payout_method', 20)
                ->default('standard')
                ->after('stripe_payout_id');

            $table->decimal('payout_fee', 15, 2)
                ->default(0)
                ->after('payout_method');

            $table->decimal('payout_net_amount', 15, 2)
                ->nullable()
                ->after('payout_fee');

            $table->timestamp('payout_created_at')
                ->nullable()
                ->after('processing_at');

            $table->timestamp('payout_arrival_at')
                ->nullable()
                ->after('payout_created_at');
        });
    }

    public function down(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->dropColumn([
                'payout_method',
                'payout_fee',
                'payout_net_amount',
                'payout_created_at',
                'payout_arrival_at',
            ]);
        });
    }
};
