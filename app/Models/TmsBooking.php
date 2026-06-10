<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TmsBooking extends Model
{
    protected $table = 'tms_bookings';

    protected $fillable = [
        'booking_ref', 'crm_booking_id', 'nurse_trip_id', 'direction', 'trip_id', 'org_id', 'booking_agent_id', 'nurse_id', 'hospital_id',
        'pickup_address', 'pickup_lat', 'pickup_lng',
        'dropoff_address', 'dropoff_lat', 'dropoff_lng',
        'distance_km', 'waiting_minutes', 'fare_share',
        'status', 'confirmed_at',
        // Shift details (Phase 3)
        'role', 'shift_date', 'shift_start', 'shift_end', 'pickup_time',
    ];

    protected $casts = [
        'pickup_lat'        => 'float',
        'pickup_lng'        => 'float',
        'dropoff_lat'       => 'float',
        'dropoff_lng'       => 'float',
        'distance_km'       => 'float',
        'waiting_minutes'   => 'integer',
        'fare_share'        => 'float',
        'confirmed_at'      => 'datetime',
        'shift_date'        => 'date',
        'shift_start'       => 'datetime',
        'shift_end'         => 'datetime',
        'pickup_time'       => 'datetime',
    ];

    /**
     * Returns a human-readable shift window, e.g. "07:00 – 19:00".
     */
    public function getShiftWindowAttribute(): ?string
    {
        if ($this->shift_start && $this->shift_end) {
            return $this->shift_start->format('H:i') . ' – ' . $this->shift_end->format('H:i');
        }
        return null;
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(TmsTrip::class, 'trip_id');
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(TmsOrganisation::class, 'org_id');
    }

    public function bookingAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booking_agent_id');
    }

    public function nurse(): BelongsTo
    {
        return $this->belongsTo(TmsNurse::class, 'nurse_id');
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(TmsHospital::class, 'hospital_id');
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', ['pending', 'confirmed']);
    }

    public function scopeConfirmed($query)
    {
        return $query->where('status', 'confirmed');
    }

    /** Generate a unique booking reference */
    public static function generateRef(): string
    {
        $date  = now()->format('Ymd');
        $count = static::whereDate('created_at', today())->count() + 1;
        return 'BK-' . $date . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);
    }

    /** Generate a unique sequential trip ID per nurse booking */
    public static function generateNurseTripId(string $direction): string
    {
        $dirCode = match (strtolower($direction)) {
            'inbound'  => 'IN',
            'outbound' => 'OUT',
            default    => 'MIX',
        };
        $prefix = 'NSG_' . $dirCode . '_';

        $last = static::where('nurse_trip_id', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->first();

        if (!$last) {
            $sequence = 1;
        } else {
            $parts = explode('_', $last->nurse_trip_id);
            $numeric = (int) end($parts);
            $sequence = $numeric + 1;
        }

        return $prefix . str_pad($sequence, 4, '0', STR_PAD_LEFT);
    }
}
