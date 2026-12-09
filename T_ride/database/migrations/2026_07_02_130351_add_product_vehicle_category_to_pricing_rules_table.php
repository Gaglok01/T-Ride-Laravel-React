<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pricing_rules', function (Blueprint $table) {
            if (!Schema::hasColumn('pricing_rules', 'product')) {
                $table->string('product')->default('ride')->after('name');
            }

            if (!Schema::hasColumn('pricing_rules', 'vehicle_category')) {
                $table->string('vehicle_category')->default('standard')->after('product');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pricing_rules', function (Blueprint $table) {
            if (Schema::hasColumn('pricing_rules', 'vehicle_category')) {
                $table->dropColumn('vehicle_category');
            }

            if (Schema::hasColumn('pricing_rules', 'product')) {
                $table->dropColumn('product');
            }
        });
    }
};
