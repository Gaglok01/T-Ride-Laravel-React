<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'rides',
        'delivery_orders',
        'orders',
        'rentals',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (!Schema::hasColumn($table, 'is_test')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->boolean('is_test')
                        ->nullable()
                        ->default(null)
                        ->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasColumn($table, 'is_test')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('is_test');
                });
            }
        }
    }
};
