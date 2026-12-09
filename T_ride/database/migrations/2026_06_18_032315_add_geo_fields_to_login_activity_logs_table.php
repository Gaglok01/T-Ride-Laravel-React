<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('login_activity_logs', function (Blueprint $table) {
            $table->string('city')->nullable()->index()->after('ip_address');
            $table->string('region')->nullable()->index()->after('city');
            $table->string('country')->nullable()->index()->after('region');
            $table->string('timezone')->nullable()->after('country');
            $table->string('isp')->nullable()->index()->after('timezone');
        });
    }

    public function down(): void
    {
        Schema::table('login_activity_logs', function (Blueprint $table) {
            $table->dropColumn([
                'city',
                'region',
                'country',
                'timezone',
                'isp',
            ]);
        });
    }
};
