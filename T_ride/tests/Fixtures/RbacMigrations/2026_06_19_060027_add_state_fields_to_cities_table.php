<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->string('country_code', 10)->nullable()->after('country');
            $table->string('state')->nullable()->after('country_code');
            $table->string('state_code', 20)->nullable()->after('state');
        });
    }

    public function down(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->dropColumn(['country_code', 'state', 'state_code']);
        });
    }
};
