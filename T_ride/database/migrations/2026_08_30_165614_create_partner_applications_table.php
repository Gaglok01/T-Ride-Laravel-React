<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_applications', function (Blueprint $table) {
            $table->id();

            $table->string('type', 30)->index();

            $table->string('name');
            $table->string('email')->index();
            $table->string('phone', 50)->nullable();

            $table->string('company_name')->nullable();
            $table->string('website')->nullable();

            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->nullable();

            $table->unsignedInteger('fleet_size')->nullable();

            $table->text('message')->nullable();

            $table->string('status', 30)
                ->default('pending')
                ->index();

            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();

            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_applications');
    }
};
