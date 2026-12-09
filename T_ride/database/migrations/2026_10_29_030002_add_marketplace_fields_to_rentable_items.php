<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rentable_items', function (Blueprint $table) {
            $table->foreignId('owner_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('approval_status')
                ->default('pending');

            $table->decimal('commission_percent', 5, 2)
                ->nullable();

            $table->timestamp('approved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rentable_items', function (Blueprint $table) {
            $table->dropForeign(['owner_id']);

            $table->dropColumn([
                'owner_id',
                'approval_status',
                'commission_percent',
                'approved_at'
            ]);
        });
    }
};
