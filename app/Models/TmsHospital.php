<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TmsHospital extends Model
{
    protected $table = 'tms_hospitals';

    protected $fillable = ['name', 'address', 'lat', 'lng', 'cluster_id', 'is_active'];

    protected $casts = [
        'lat'       => 'float',
        'lng'       => 'float',
        'is_active' => 'boolean',
    ];

    public function cluster(): BelongsTo
    {
        return $this->belongsTo(TmsCluster::class, 'cluster_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(TmsBooking::class, 'hospital_id');
    }

    public function nurses(): HasMany
    {
        return $this->hasMany(TmsNurse::class, 'hospital_id');
    }
}
