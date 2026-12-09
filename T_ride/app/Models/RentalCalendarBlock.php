<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalCalendarBlock extends Model
{
    protected $table = 'rental_calendar_blocks';

    protected $fillable = [
        'rentable_item_id',
        'start_date',
        'end_date',
        'reason',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(
            RentableItem::class,
            'rentable_item_id'
        );
    }
}
