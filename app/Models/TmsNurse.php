<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TmsNurse extends Model
{
    protected $table = 'tms_nurses';

    protected $fillable = [
        'org_id', 'cluster_id', 'hospital_id', 'full_name', 'role', 'phone',
        'employee_id', 'home_address', 'home_lat', 'home_lng', 'is_active',
        'home_branch', 'zone', 'band', 'tier', 'payment_mode',
        'preferred_shift', 'booking_team', 'mode_of_transport',
        'quick_notes', 'onboarding_steps', 'gender', 'whatsapp_number',
        'working_type', 'max_hours_week', 'is_permanent', 'ni_number',
        'first_vaccine_dose', 'second_vaccine_dose', 'company_assigned',
        'home_type', 'covid_pass', 'username', 'password_masked',
    ];


    protected $casts = [
        'home_lat'  => 'float',
        'home_lng'  => 'float',
        'is_active' => 'boolean',
        'is_permanent' => 'boolean',
        'covid_pass' => 'boolean',
        'max_hours_week' => 'integer',
        'first_vaccine_dose' => 'date',
        'second_vaccine_dose' => 'date',
    ];

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(TmsOrganisation::class, 'org_id');
    }

    public function cluster(): BelongsTo
    {
        return $this->belongsTo(TmsCluster::class, 'cluster_id');
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(TmsHospital::class, 'hospital_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(TmsBooking::class, 'nurse_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Find nurses near a given lat/lng within a radius (km).
     * Uses Haversine formula approximation via MySQL.
     */
    public function scopeNearby($query, float $lat, float $lng, float $radiusKm = 10)
    {
        $haversine = "
            ROUND(
              6371 * 2 * ASIN(SQRT(
                POWER(SIN(RADIANS(home_lat - ?) / 2), 2) +
                COS(RADIANS(?)) * COS(RADIANS(home_lat)) *
                POWER(SIN(RADIANS(home_lng - ?) / 2), 2)
              )), 2
            )
        ";

        if (\Illuminate\Support\Facades\DB::connection() instanceof \Illuminate\Database\SQLiteConnection) {
            return $query
                ->whereNotNull('home_lat')
                ->whereNotNull('home_lng')
                ->selectRaw("*, {$haversine} AS distance_from_pickup_km", [$lat, $lat, $lng])
                ->whereRaw("{$haversine} <= ?", [$lat, $lat, $lng, $radiusKm])
                ->orderBy('distance_from_pickup_km');
        }

        return $query
            ->whereNotNull('home_lat')
            ->whereNotNull('home_lng')
            ->selectRaw("*, {$haversine} AS distance_from_pickup_km", [$lat, $lat, $lng])
            ->having('distance_from_pickup_km', '<=', $radiusKm)
            ->orderBy('distance_from_pickup_km');
    }
}
