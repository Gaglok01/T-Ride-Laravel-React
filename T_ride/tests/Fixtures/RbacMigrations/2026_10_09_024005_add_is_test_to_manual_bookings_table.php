<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->boolean('is_test')
                ->nullable()
                ->default(null)
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->dropColumn('is_test');
        });
    }
};
