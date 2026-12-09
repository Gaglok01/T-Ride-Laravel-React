<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->string('service_type', 30)
                ->nullable()
                ->after('code');

            $table->unsignedBigInteger('vendor_id')
                ->nullable()
                ->after('service_type');

            $table->decimal('minimum_amount', 10, 2)
                ->nullable()
                ->after('value');

            $table->decimal('maximum_discount', 10, 2)
                ->nullable()
                ->after('minimum_amount');

            $table->boolean('free_delivery')
                ->default(false)
                ->after('maximum_discount');

            $table->boolean('is_featured')
                ->default(false)
                ->after('free_delivery');

            $table->string('title')
                ->nullable()
                ->after('is_featured');

            $table->text('description')
                ->nullable()
                ->after('title');

            $table->foreign('vendor_id')
                ->references('id')
                ->on('vendors')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropForeign(['vendor_id']);

            $table->dropColumn([
                'service_type',
                'vendor_id',
                'minimum_amount',
                'maximum_discount',
                'free_delivery',
                'is_featured',
                'title',
                'description',
            ]);
        });
    }
};
