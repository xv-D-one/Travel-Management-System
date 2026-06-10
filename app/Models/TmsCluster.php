<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TmsCluster extends Model
{
    protected $table = 'tms_clusters';

    protected $fillable = ['name', 'route_zone', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function trips(): HasMany
    {
        return $this->hasMany(TmsTrip::class, 'cluster_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
