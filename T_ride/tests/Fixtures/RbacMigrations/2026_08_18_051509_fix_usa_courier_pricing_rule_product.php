<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('pricing_rules')
            ->where('id', 4)
            ->where('name', 'USA Courier Standard')
            ->where('product', 'ride')
            ->update([
                'product' => 'courier',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('pricing_rules')
            ->where('id', 4)
            ->where('name', 'USA Courier Standard')
            ->where('product', 'courier')
            ->update([
                'product' => 'ride',
                'updated_at' => now(),
            ]);
    }
};
