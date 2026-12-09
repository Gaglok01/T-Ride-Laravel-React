<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_calendar_blocks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('rentable_item_id')
                ->constrained('rentable_items')
                ->cascadeOnDelete();

            $table->date('start_date');
            $table->date('end_date');

            $table->string('reason', 255)->nullable();

            $table->timestamps();

            $table->index(
                ['rentable_item_id', 'start_date', 'end_date'],
                'rental_calendar_blocks_dates_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_calendar_blocks');
    }
};
