<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->timestamp('pickup_arrived_at')->nullable();
            $table->json('pickup_wait_rules')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn(['pickup_arrived_at', 'pickup_wait_rules']);
        });
    }
};
