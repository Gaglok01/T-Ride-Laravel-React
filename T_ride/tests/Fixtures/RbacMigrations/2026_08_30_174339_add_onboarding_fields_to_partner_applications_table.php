<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_applications', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->after('reviewed_by')->index();
            $table->timestamp('onboarding_completed_at')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('partner_applications', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropColumn([
                'user_id',
                'onboarding_completed_at',
            ]);
        });
    }
};
