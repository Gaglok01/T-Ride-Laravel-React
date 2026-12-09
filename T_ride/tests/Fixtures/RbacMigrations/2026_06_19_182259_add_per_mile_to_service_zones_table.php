<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_zones', function (Blueprint $table) {
            $table->decimal('per_mile', 10, 2)
                  ->nullable()
                  ->after('per_km');
        });
    }

    public function down(): void
    {
        Schema::table('service_zones', function (Blueprint $table) {
            $table->dropColumn('per_mile');
        });
    }
};
