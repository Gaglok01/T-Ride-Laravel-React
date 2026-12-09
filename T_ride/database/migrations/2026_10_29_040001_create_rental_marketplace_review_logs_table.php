<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_marketplace_review_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_user_id');
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id');
            $table->string('previous_status', 30);
            $table->string('new_status', 30);
            $table->string('decision', 30);
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
            $table->index('admin_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_marketplace_review_logs');
    }
};
