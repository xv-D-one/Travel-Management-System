<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TmsOrganisation extends Model
{
    protected $table = 'tms_organisations';

    protected $fillable = [
        'name', 'contact_email', 'contact_phone',
        'fuel_adjustment_type', 'fuel_adjustment_value', 'is_active',
    ];

    protected $casts = [
        'fuel_adjustment_value' => 'float',
        'is_active'             => 'boolean',
    ];

    public function drivers(): HasMany
    {
        return $this->hasMany(TmsDriver::class, 'org_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(TmsTrip::class, 'org_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(TmsBooking::class, 'org_id');
    }

    /**
     * Compute the fuel adjustment amount for a given base fare.
     */
    public function computeFuelAdjustment(float $baseFare): float
    {
        return match ($this->fuel_adjustment_type) {
            'percentage' => round($baseFare * ($this->fuel_adjustment_value / 100), 2),
            'flat'       => round($this->fuel_adjustment_value, 2),
            default      => 0.0,
        };
    }
}
