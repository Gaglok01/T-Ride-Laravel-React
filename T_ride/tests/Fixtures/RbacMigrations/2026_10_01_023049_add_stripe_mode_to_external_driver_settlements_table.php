<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'external_driver_settlements',
            function (Blueprint $table) {
                $table->string(
                    'stripe_mode',
                    10
                )
                    ->nullable()
                    ->after('currency')
                    ->index();
            }
        );

        /*
         * Every settlement existing before this migration was
         * created while T-Ride Connect was operating in TEST.
         */
        DB::table('external_driver_settlements')
            ->whereNull('stripe_mode')
            ->update([
                'stripe_mode' => 'test',
            ]);
    }

    public function down(): void
    {
        Schema::table(
            'external_driver_settlements',
            function (Blueprint $table) {
                $table->dropIndex([
                    'stripe_mode',
                ]);

                $table->dropColumn(
                    'stripe_mode'
                );
            }
        );
    }
};
