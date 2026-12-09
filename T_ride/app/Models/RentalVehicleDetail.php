<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RentalVehicleDetail extends Model
{
    protected $table = 'rental_vehicle_details';

    protected $fillable = [
        'rentable_item_id',
        'make',
        'model',
        'year',
        'color',
        'mileage',
        'transmission',
        'fuel_type',
        'seats',
        'vin_encrypted',
        'license_plate_encrypted',
    ];

    protected $hidden = [
        'vin_encrypted',
        'license_plate_encrypted',
    ];

    protected $casts = [
        'year' => 'integer',
        'mileage' => 'integer',
        'seats' => 'integer',
        'vin_encrypted' => 'encrypted',
        'license_plate_encrypted' => 'encrypted',
    ];

    public function rentableItem()
    {
        return $this->belongsTo(
            RentableItem::class,
            'rentable_item_id'
        );
    }
}
