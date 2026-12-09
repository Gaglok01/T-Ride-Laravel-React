<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('otp_settings')) {
            return;
        }

        Schema::create('otp_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('static_otp_enabled')->default(true);
            $table->string('static_otp_code', 10)->default('1234');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_settings');
    }
};
