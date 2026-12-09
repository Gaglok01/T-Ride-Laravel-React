<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'catalog_category')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('catalog_category', 100)->nullable();
            });
        }
        if (!Schema::hasColumn('products', 'catalog_request_key')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('catalog_request_key', 64)->nullable();
                $table->unique(['vendor_id', 'catalog_request_key'], 'products_vendor_catalog_request_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_vendor_catalog_request_unique');
            $table->dropColumn(['catalog_category', 'catalog_request_key']);
        });
    }
};
