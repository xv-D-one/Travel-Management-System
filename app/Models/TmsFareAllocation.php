<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TmsFareAllocation extends Model
{
    protected $table = 'tms_fare_allocations';

    protected $fillable = [
        'trip_id', 'driver_distance_km', 'mileage_rate_per_km',
        'base_fare', 'waiting_minutes', 'waiting_charge',
        'addons', 'fuel_adjustment_type', 'fuel_adjustment_value',
        'fuel_adjustment_amt', 'total_fare', 'nurse_count',
        'per_nurse', 'org_wallet_contribution', 'calculated_at',
    ];

    protected $casts = [
        'calculated_at'          => 'datetime',
        'driver_distance_km'     => 'float',
        'mileage_rate_per_km'    => 'float',
        'base_fare'              => 'float',
        'waiting_charge'         => 'float',
        'addons'                 => 'float',
        'fuel_adjustment_value'  => 'float',
        'fuel_adjustment_amt'    => 'float',
        'total_fare'             => 'float',
        'per_nurse'              => 'float',
        'waiting_minutes'        => 'integer',
        'nurse_count'            => 'integer',
        'org_wallet_contribution'=> 'float',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(TmsTrip::class, 'trip_id');
    }
}
