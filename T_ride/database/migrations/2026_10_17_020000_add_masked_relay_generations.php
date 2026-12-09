<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('masked_ride_relays')->exists()) {
            throw new RuntimeException(
                'Generation migration requires an empty relay table.'
            );
        }

        Schema::table('masked_ride_relays', function (Blueprint $table) {
            $table->unsignedInteger('generation')
                ->default(1)
                ->after('ride_id');

            $table->unsignedBigInteger('active_ride_id')
                ->nullable()
                ->after('generation');
        });

        Schema::table('masked_ride_relays', function (Blueprint $table) {
            $table->dropUnique(
                'masked_ride_relays_ride_id_unique'
            );

            $table->unique(
                ['ride_id', 'generation'],
                'masked_ride_generation_unique'
            );

            $table->unique(
                'active_ride_id',
                'masked_active_ride_unique'
            );

            $table->index(
                'ride_id',
                'masked_relay_ride_idx'
            );
        });
    }

    public function down(): void
    {
        if (DB::table('masked_ride_relays')->exists()) {
            throw new RuntimeException(
                'Cannot rollback while relay records exist.'
            );
        }

        Schema::table('masked_ride_relays', function (Blueprint $table) {
            $table->dropUnique('masked_active_ride_unique');
            $table->dropUnique('masked_ride_generation_unique');
            $table->dropIndex('masked_relay_ride_idx');

            $table->unique(
                'ride_id',
                'masked_ride_relays_ride_id_unique'
            );
        });

        Schema::table('masked_ride_relays', function (Blueprint $table) {
            $table->dropColumn([
                'generation',
                'active_ride_id',
            ]);
        });
    }
};
