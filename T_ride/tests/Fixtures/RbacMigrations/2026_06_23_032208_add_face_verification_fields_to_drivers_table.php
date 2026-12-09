<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            if (!Schema::hasColumn('drivers', 'face_match_score')) {
                $table->decimal('face_match_score', 5, 2)->nullable()->after('image');
            }

            if (!Schema::hasColumn('drivers', 'face_verification_status')) {
                $table->string('face_verification_status')->nullable()->after('face_match_score');
            }

            if (!Schema::hasColumn('drivers', 'face_verification_reason')) {
                $table->text('face_verification_reason')->nullable()->after('face_verification_status');
            }

            if (!Schema::hasColumn('drivers', 'face_verified_at')) {
                $table->timestamp('face_verified_at')->nullable()->after('face_verification_reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            if (Schema::hasColumn('drivers', 'face_verified_at')) {
                $table->dropColumn('face_verified_at');
            }

            if (Schema::hasColumn('drivers', 'face_verification_reason')) {
                $table->dropColumn('face_verification_reason');
            }

            if (Schema::hasColumn('drivers', 'face_verification_status')) {
                $table->dropColumn('face_verification_status');
            }

            if (Schema::hasColumn('drivers', 'face_match_score')) {
                $table->dropColumn('face_match_score');
            }
        });
    }
};
