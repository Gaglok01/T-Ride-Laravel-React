<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE dispatch_logs
            MODIFY action VARCHAR(50) NOT NULL
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE dispatch_logs
            MODIFY action ENUM(
                'created',
                'assigned',
                'reassigned',
                'unassigned',
                'completed',
                'cancelled'
            ) NOT NULL
        ");
    }
};
