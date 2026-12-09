<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ride_wait_rules', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedSmallInteger('free_minutes');
            $table->unsignedSmallInteger('max_billable_minutes');
            $table->unsignedInteger('rate_cents_per_minute');
            $table->timestamps();
        });

        DB::table('ride_wait_rules')->insert([
            'id' => 1,
            'free_minutes' => 5,
            'max_billable_minutes' => 15,
            'rate_cents_per_minute' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_wait_rules');
    }
};
