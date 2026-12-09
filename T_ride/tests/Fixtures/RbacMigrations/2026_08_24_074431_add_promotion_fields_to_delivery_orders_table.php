<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->decimal('subtotal', 10, 2)
                ->nullable()
                ->after('total_items');

            $table->decimal('discount_amount', 10, 2)
                ->default(0)
                ->after('subtotal');

            $table->unsignedBigInteger('promotion_id')
                ->nullable()
                ->after('discount_amount');

            $table->string('promo_code')
                ->nullable()
                ->after('promotion_id');

            $table->foreign('promotion_id')
                ->references('id')
                ->on('promotions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->dropForeign(['promotion_id']);

            $table->dropColumn([
                'subtotal',
                'discount_amount',
                'promotion_id',
                'promo_code',
            ]);
        });
    }
};
