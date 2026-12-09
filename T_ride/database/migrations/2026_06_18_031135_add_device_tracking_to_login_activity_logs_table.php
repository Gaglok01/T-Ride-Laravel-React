<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('login_activity_logs', function (Blueprint $table) {
            $table->string('device_fingerprint_hash')->nullable()->index()->after('app_version');
            $table->string('firebase_token_hash')->nullable()->index()->after('device_fingerprint_hash');
            $table->timestamp('last_seen_at')->nullable()->after('firebase_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('login_activity_logs', function (Blueprint $table) {
            $table->dropColumn([
                'device_fingerprint_hash',
                'firebase_token_hash',
                'last_seen_at',
            ]);
        });
    }
};
