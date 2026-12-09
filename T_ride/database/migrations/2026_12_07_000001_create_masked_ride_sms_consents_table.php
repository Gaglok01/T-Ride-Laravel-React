<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('masked_ride_sms_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('policy_version', 32);
            $table->char('phone_fingerprint', 64);
            $table->timestamp('accepted_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['user_id', 'policy_version'],
                'masked_ride_sms_consents_user_version_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('masked_ride_sms_consents');
    }
};
