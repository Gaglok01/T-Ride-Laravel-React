<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashoutSetting extends Model
{
    protected $fillable = [
        'standard_enabled',
        'instant_enabled',
        'minimum_cashout',
        'maximum_cashout',
        'standard_fee_percent',
        'standard_fee_fixed',
        'instant_fee_percent',
        'instant_fee_fixed',
        'instant_fee_minimum',
        'instant_fee_maximum',
    ];

    protected $casts = [
        'standard_enabled' => 'boolean',
        'instant_enabled' => 'boolean',

        'minimum_cashout' => 'decimal:2',
        'maximum_cashout' => 'decimal:2',

        'standard_fee_percent' => 'decimal:4',
        'standard_fee_fixed' => 'decimal:2',

        'instant_fee_percent' => 'decimal:4',
        'instant_fee_fixed' => 'decimal:2',
        'instant_fee_minimum' => 'decimal:2',
        'instant_fee_maximum' => 'decimal:2',
    ];

    public static function current(): self
    {
        /*
         * Cashout settings are global singleton settings.
         *
         * Do not depend on a hard-coded primary key. The table uses an
         * auto-incrementing id, so the authoritative row may legitimately
         * have an id other than 1 in tests or after database maintenance.
         */
        $settings = static::query()
            ->orderBy('id')
            ->first();

        if ($settings) {
            return $settings;
        }

        return static::query()->create([
            'standard_enabled' => true,
            'instant_enabled' => true,

            'minimum_cashout' => '0.01',
            'maximum_cashout' => null,

            'standard_fee_percent' => '0.0000',
            'standard_fee_fixed' => '0.00',

            /*
             * Initial T-Ride policy.
             *
             * Fees remain zero until explicitly configured by admin.
             */
            'instant_fee_percent' => '0.0000',
            'instant_fee_fixed' => '0.00',
            'instant_fee_minimum' => '0.00',
            'instant_fee_maximum' => null,
        ]);
    }
}
