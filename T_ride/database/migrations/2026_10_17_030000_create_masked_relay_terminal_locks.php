<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('masked_relay_terminal_locks', function (Blueprint $table) {
            $table->unsignedBigInteger('ride_id')->primary();
            $table->string('terminal_status', 16);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('masked_relay_terminal_locks');
    }
};
