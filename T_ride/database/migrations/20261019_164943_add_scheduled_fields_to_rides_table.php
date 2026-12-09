<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dateTime('scheduled_at')->nullable();
            $table->string('scheduled_timezone', 64)->nullable();
            $table->dateTime('scheduled_dispatch_at')->nullable();
            $table->dateTime('scheduled_released_at')->nullable();

            $table->index(
                ['status', 'scheduled_dispatch_at'],
                'rides_scheduled_dispatch_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropIndex('rides_scheduled_dispatch_idx');

            $table->dropColumn([
                'scheduled_at',
                'scheduled_timezone',
                'scheduled_dispatch_at',
                'scheduled_released_at',
            ]);
        });
    }
};
