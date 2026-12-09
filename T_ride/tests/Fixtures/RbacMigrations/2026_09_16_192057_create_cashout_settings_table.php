<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashout_settings', function (Blueprint $table) {
            $table->id();

            $table->boolean('standard_enabled')->default(true);
            $table->boolean('instant_enabled')->default(true);

            $table->decimal('minimum_cashout', 15, 2)
                ->default(0.01);

            $table->decimal('maximum_cashout', 15, 2)
                ->nullable();

            $table->decimal('standard_fee_percent', 8, 4)
                ->default(0);

            $table->decimal('standard_fee_fixed', 15, 2)
                ->default(0);

            $table->decimal('instant_fee_percent', 8, 4)
                ->default(0);

            $table->decimal('instant_fee_fixed', 15, 2)
                ->default(0);

            $table->decimal('instant_fee_minimum', 15, 2)
                ->default(0);

            $table->decimal('instant_fee_maximum', 15, 2)
                ->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashout_settings');
    }
};
