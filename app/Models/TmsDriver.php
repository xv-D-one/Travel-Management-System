<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TmsDriver extends Model
{
    protected $table = 'tms_drivers';

    protected $fillable = [
        'user_id', 'org_id', 'full_name', 'phone', 'licence_number',
        'car_make', 'car_model', 'car_reg', 'car_capacity', 'is_active',
        'base_address', 'base_lat', 'base_lng', 'email', 'branch',
    ];

    protected $casts = [
        'car_capacity' => 'integer',
        'is_active'    => 'boolean',
        'base_lat'     => 'float',
        'base_lng'     => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(TmsOrganisation::class, 'org_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(TmsTrip::class, 'driver_id');
    }

    /**
     * Human-readable vehicle label shown on driver profile card.
     */
    public function getVehicleLabelAttribute(): string
    {
        $parts = array_filter([$this->car_make, $this->car_model, $this->car_reg]);
        $label = implode(' ', $parts) ?: 'Unknown Vehicle';
        return "{$label} ({$this->car_capacity} seats)";
    }

    /**
     * Remaining capacity for a given trip.
     */
    public function remainingCapacityForTrip(TmsTrip $trip): int
    {
        $booked = $trip->bookings()->whereIn('status', ['pending', 'confirmed'])->count();
        return max(0, $this->car_capacity - $booked);
    }
}
