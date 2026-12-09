<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE manual_bookings
            MODIFY status VARCHAR(40) NOT NULL DEFAULT 'pending'
        ");
    }

    public function down(): void
    {
        /*
         * Normalize V2 workflow states before restoring the legacy ENUM.
         * This keeps rollback possible even after V2 has been used.
         */
        DB::table('manual_bookings')
            ->whereNotIn('status', [
                'pending',
                'assigned',
                'in_progress',
                'completed',
                'cancelled',
            ])
            ->update(['status' => 'in_progress']);

        DB::statement("
            ALTER TABLE manual_bookings
            MODIFY status ENUM(
                'pending',
                'assigned',
                'in_progress',
                'completed',
                'cancelled'
            ) NOT NULL DEFAULT 'pending'
        ");
    }
};
