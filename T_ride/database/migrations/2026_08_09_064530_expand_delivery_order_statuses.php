<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE delivery_orders
            MODIFY status ENUM(
                'pending',
                'accepted',
                'preparing',
                'assigned',
                'arrived_pickup',
                'picked_up',
                'on_the_way',
                'delivered',
                'cancelled'
            ) NOT NULL DEFAULT 'pending'
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE delivery_orders
            MODIFY status ENUM(
                'pending',
                'preparing',
                'on_the_way',
                'delivered',
                'cancelled'
            ) NOT NULL DEFAULT 'pending'
        ");
    }
};
