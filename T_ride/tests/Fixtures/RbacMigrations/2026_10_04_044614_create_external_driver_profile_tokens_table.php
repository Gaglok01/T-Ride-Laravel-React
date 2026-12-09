<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'external_driver_profile_tokens',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('external_driver_id')
                    ->constrained('external_drivers')
                    ->cascadeOnDelete();

                /*
                 * Never store the raw public token.
                 * Only SHA-256(token) is persisted.
                 */
                $table->string('token_hash', 64)->unique();

                $table->timestamp('expires_at');

                /*
                 * A token may remain usable while the driver is
                 * completing the form. Once the profile is saved
                 * successfully, it is marked used.
                 */
                $table->timestamp('used_at')->nullable();

                $table->timestamps();

                $table->index(
                    [
                        'external_driver_id',
                        'expires_at',
                    ],
                    'ext_driver_profile_exp_idx'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'external_driver_profile_tokens'
        );
    }
};
