<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->timestamp('confirmation_token_expires_at')
                ->nullable()
                ->after('confirmation_token');

            $table->index('confirmation_token_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('manual_bookings', function (Blueprint $table) {
            $table->dropIndex([
                'confirmation_token_expires_at'
            ]);

            $table->dropColumn(
                'confirmation_token_expires_at'
            );
        });
    }
};
