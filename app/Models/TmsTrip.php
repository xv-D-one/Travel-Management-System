<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class TmsTrip extends Model
{
    use SoftDeletes;

    protected $table = 'tms_trips';

    protected $fillable = [
        'trip_id', 'org_id', 'booking_agent_id', 'cluster_id', 'driver_id', 'direction', 'status',
        'pickup_zone_address', 'pickup_zone_lat', 'pickup_zone_lng',
        'dropoff_zone_address', 'dropoff_zone_lat', 'dropoff_zone_lng',
        'driver_distance_km', 'scheduled_at', 'high_cost',
        // Trip timing (Phase 3)
        'trip_start_time', 'trip_end_time', 'trip_duration_minutes',
        'total_km', 'per_passenger_km',
        // Fare Calculation Fix columns
        'total_approved_miles', 'mileage_rate', 'waiting_minutes', 'add_ons',
        'mileage_correction', 'fuel_surcharge', 'driver_pay', 'cost_pool',
        'per_passenger_share', 'org_wallet_contribution',
    ];

    protected $casts = [
        'scheduled_at'           => 'datetime',
        'trip_start_time'        => 'datetime',
        'trip_end_time'          => 'datetime',
        'trip_duration_minutes'  => 'integer',
        'total_km'               => 'float',
        'per_passenger_km'       => 'array',
        'pickup_zone_lat'        => 'float',
        'pickup_zone_lng'        => 'float',
        'dropoff_zone_lat'       => 'float',
        'dropoff_zone_lng'       => 'float',
        'driver_distance_km'     => 'float',
        'high_cost'              => 'boolean',
        // Fare casts
        'total_approved_miles'   => 'float',
        'mileage_rate'           => 'float',
        'waiting_minutes'        => 'integer',
        'add_ons'                => 'array',
        'mileage_correction'     => 'float',
        'fuel_surcharge'         => 'float',
        'driver_pay'             => 'float',
        'cost_pool'              => 'float',
        'per_passenger_share'    => 'float',
        'org_wallet_contribution'=> 'float',
    ];

    // Direction labels
    const DIRECTION_INBOUND  = 'inbound';
    const DIRECTION_OUTBOUND = 'outbound';

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(TmsOrganisation::class, 'org_id');
    }

    public function bookingAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booking_agent_id');
    }

    public function cluster(): BelongsTo
    {
        return $this->belongsTo(TmsCluster::class, 'cluster_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(TmsDriver::class, 'driver_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(TmsBooking::class, 'trip_id');
    }

    public function fareAllocation(): HasOne
    {
        return $this->hasOne(TmsFareAllocation::class, 'trip_id');
    }

    // ── Trip Timing Helpers ──────────────────────────────────────────────

    /**
     * Returns duration as "HH:mm" string, or null if not computable.
     */
    public function getTripDurationFormattedAttribute(): ?string
    {
        if ($this->trip_duration_minutes !== null) {
            $h = intdiv($this->trip_duration_minutes, 60);
            $m = $this->trip_duration_minutes % 60;
            return sprintf('%02d:%02d', $h, $m);
        }
        if ($this->trip_start_time && $this->trip_end_time) {
            $minutes = (int) $this->trip_start_time->diffInMinutes($this->trip_end_time);
            return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }
        return null;
    }

    /**
     * Compute per-nurse km by segmenting each booking's pickup→dropoff distance
     * using Haversine, then store the result in per_passenger_km.
     * Returns the computed array.
     */
    public function computeAndStorePerPassengerKm(): array
    {
        if ($this->relationLoaded('bookings')) {
            $activeBookings = $this->bookings->filter(fn($b) => in_array($b->status, ['pending', 'confirmed'], true));
        } else {
            $activeBookings = $this->bookings()
                ->whereIn('status', ['pending', 'confirmed'])
                ->with(['nurse'])
                ->get();
        }

        $result = [];
        $totalKm = 0.0;

        foreach ($activeBookings as $b) {
            if ($b->pickup_lat && $b->pickup_lng && $b->dropoff_lat && $b->dropoff_lng) {
                $km = round($this->haversineDistance(
                    (float) $b->pickup_lat,  (float) $b->pickup_lng,
                    (float) $b->dropoff_lat, (float) $b->dropoff_lng
                ), 2);
            } else {
                $km = max(0, (float) ($b->distance_km ?? 0));
            }

            $result[] = [
                'staff_id'     => $b->nurse_id,
                'staff_name'   => $b->nurse?->full_name ?? 'Unknown',
                'role'         => $b->role ?? $b->nurse?->role ?? '—',
                'pickup_point' => $b->pickup_address,
                'drop_point'   => $b->dropoff_address,
                'shift_start'  => $b->shift_start?->format('H:i'),
                'shift_end'    => $b->shift_end?->format('H:i'),
                'km'           => $km,
            ];
            $totalKm += $km;
        }

        // Add driver base-to-first-pickup + last-drop-to-base legs
        $driverKm = max(0, (float) ($this->driver_distance_km ?? 0));
        $totalKm  = $driverKm > 0 ? $driverKm : max($totalKm, 1.0);

        $this->update([
            'per_passenger_km' => $result,
            'total_km'         => round($totalKm, 2),
        ]);

        return $result;
    }

    /** Active nurse count (confirmed + pending) */
    public function activeNurseCount(): int
    {
        if ($this->relationLoaded('bookings')) {
            return $this->bookings->filter(fn($b) => in_array($b->status, ['pending', 'confirmed'], true))->count();
        }
        return $this->bookings()->whereIn('status', ['pending', 'confirmed'])->count();
    }

    /** Available seats based on driver car_capacity */
    public function availableSeats(): int
    {
        if (!$this->driver) return 0;
        return max(0, $this->driver->car_capacity - $this->activeNurseCount());
    }

    public function hasCapacity(): bool
    {
        return $this->availableSeats() > 0;
    }

    /** Human-readable direction label */
    public function getDirectionLabelAttribute(): string
    {
        if ($this->relationLoaded('bookings')) {
            $directions = $this->bookings->filter(fn($b) => in_array($b->status, ['pending', 'confirmed'], true))->pluck('direction')->filter()->unique()->toArray();
        } else {
            $directions = $this->bookings()->whereIn('status', ['pending', 'confirmed'])->pluck('direction')->filter()->unique()->toArray();
        }
        if (count($directions) > 1) {
            return 'Mixed';
        }
        if (count($directions) === 1) {
            return ucfirst(reset($directions));
        }
        return ucfirst($this->direction);
    }

    /** Optimized sequence of route waypoints */
    public function getRouteWaypointsAttribute(): array
    {
        $waypoints = [];
        $driver = $this->driver;

        // 1. Start point
        if ($driver) {
            $waypoints[] = [
                'type' => 'start',
                'name' => 'Driver Base',
                'address' => $driver->base_address,
                'lat' => $driver->base_lat !== null ? (float) $driver->base_lat : null,
                'lng' => $driver->base_lng !== null ? (float) $driver->base_lng : null,
                'action' => 'Depart',
            ];
        }

        // Active bookings
        if ($this->relationLoaded('bookings')) {
            $activeBookings = $this->bookings->filter(fn($b) => in_array($b->status, ['pending', 'confirmed'], true));
        } else {
            $activeBookings = $this->bookings()
                ->whereIn('status', ['pending', 'confirmed'])
                ->with(['nurse', 'hospital'])
                ->get();
        }

        // Separate by direction
        $inbound = $activeBookings->filter(fn($b) => $b->direction === 'inbound');
        $outbound = $activeBookings->filter(fn($b) => $b->direction === 'outbound');
        $mixed = $activeBookings->filter(fn($b) => $b->direction === 'mixed');

        $currentLat = $driver && $driver->base_lat !== null ? (float) $driver->base_lat : null;
        $currentLng = $driver && $driver->base_lng !== null ? (float) $driver->base_lng : null;

        // 2. Inbound pickups (home addresses) - sorted optimally using nearest-neighbor starting from driver base
        $sortedInbound = [];
        $remainingInbound = $inbound->values()->all();

        while (!empty($remainingInbound)) {
            $bestIndex = null;
            $minDist = null;

            foreach ($remainingInbound as $idx => $b) {
                if ($b->pickup_lat === null || $b->pickup_lng === null) {
                    $dist = 0.0;
                } else if ($currentLat === null || $currentLng === null) {
                    $dist = 0.0;
                } else {
                    $dist = $this->haversineDistance($currentLat, $currentLng, (float) $b->pickup_lat, (float) $b->pickup_lng);
                }

                if ($minDist === null || $dist < $minDist) {
                    $minDist = $dist;
                    $bestIndex = $idx;
                }
            }

            if ($bestIndex !== null) {
                $b = $remainingInbound[$bestIndex];
                $sortedInbound[] = $b;
                if ($b->pickup_lat !== null && $b->pickup_lng !== null) {
                    $currentLat = (float) $b->pickup_lat;
                    $currentLng = (float) $b->pickup_lng;
                }
                array_splice($remainingInbound, $bestIndex, 1);
            }
        }

        foreach ($sortedInbound as $b) {
            $waypoints[] = [
                'type' => 'pickup',
                'booking_id' => $b->id,
                'name' => $b->nurse?->full_name ?? 'Nurse',
                'address' => $b->pickup_address,
                'lat' => $b->pickup_lat !== null ? (float) $b->pickup_lat : null,
                'lng' => $b->pickup_lng !== null ? (float) $b->pickup_lng : null,
                'action' => 'Pick up (Inbound)',
            ];
        }

        // 3. Hospital stops (drops for inbound, pickups for outbound, mixed pickups/drops)
        $hospitalStops = [];

        // Drops for inbound
        foreach ($inbound as $b) {
            $key = $b->dropoff_address;
            if (!isset($hospitalStops[$key])) {
                $hospitalStops[$key] = [
                    'type' => 'hospital',
                    'name' => $b->hospital?->name ?? 'Hospital',
                    'address' => $b->dropoff_address,
                    'lat' => $b->dropoff_lat !== null ? (float) $b->dropoff_lat : null,
                    'lng' => $b->dropoff_lng !== null ? (float) $b->dropoff_lng : null,
                    'actions' => [],
                    'booking_ids' => [],
                ];
            }
            $hospitalStops[$key]['actions'][] = 'Drop off ' . ($b->nurse?->full_name ?? 'Nurse');
        }

        // Pickups for outbound
        foreach ($outbound as $b) {
            $key = $b->pickup_address;
            if (!isset($hospitalStops[$key])) {
                $hospitalStops[$key] = [
                    'type' => 'hospital',
                    'name' => $b->hospital?->name ?? 'Hospital',
                    'address' => $b->pickup_address,
                    'lat' => $b->pickup_lat !== null ? (float) $b->pickup_lat : null,
                    'lng' => $b->pickup_lng !== null ? (float) $b->pickup_lng : null,
                    'actions' => [],
                    'booking_ids' => [],
                ];
            }
            $hospitalStops[$key]['actions'][] = 'Pick up ' . ($b->nurse?->full_name ?? 'Nurse') . ' (Outbound)';
            $hospitalStops[$key]['booking_ids'][] = $b->id;
        }

        // Mixed pickups/drops
        foreach ($mixed as $b) {
            if ($b->hospital && str_contains(strtolower($b->pickup_address), strtolower($b->hospital->name))) {
                $key = $b->pickup_address;
                if (!isset($hospitalStops[$key])) {
                    $hospitalStops[$key] = [
                        'type' => 'hospital',
                        'name' => $b->hospital->name,
                        'address' => $b->pickup_address,
                        'lat' => $b->pickup_lat !== null ? (float) $b->pickup_lat : null,
                        'lng' => $b->pickup_lng !== null ? (float) $b->pickup_lng : null,
                        'actions' => [],
                        'booking_ids' => [],
                    ];
                }
                $hospitalStops[$key]['actions'][] = 'Pick up ' . ($b->nurse?->full_name ?? 'Nurse') . ' (Mixed)';
                $hospitalStops[$key]['booking_ids'][] = $b->id;
            }
        }

        // Sort hospital stops starting from the last inbound pickup (or driver base)
        $sortedHospitalStops = [];
        $remainingHospitals = array_values($hospitalStops);

        while (!empty($remainingHospitals)) {
            $bestIndex = null;
            $minDist = null;

            foreach ($remainingHospitals as $idx => $stop) {
                if ($stop['lat'] === null || $stop['lng'] === null || $currentLat === null || $currentLng === null) {
                    $dist = 0.0;
                } else {
                    $dist = $this->haversineDistance($currentLat, $currentLng, (float) $stop['lat'], (float) $stop['lng']);
                }

                if ($minDist === null || $dist < $minDist) {
                    $minDist = $dist;
                    $bestIndex = $idx;
                }
            }

            if ($bestIndex !== null) {
                $stop = $remainingHospitals[$bestIndex];
                $sortedHospitalStops[] = $stop;
                if ($stop['lat'] !== null && $stop['lng'] !== null) {
                    $currentLat = (float) $stop['lat'];
                    $currentLng = (float) $stop['lng'];
                }
                array_splice($remainingHospitals, $bestIndex, 1);
            }
        }

        foreach ($sortedHospitalStops as $stop) {
            $waypoints[] = [
                'type' => $stop['type'],
                'name' => $stop['name'],
                'address' => $stop['address'],
                'lat' => $stop['lat'],
                'lng' => $stop['lng'],
                'action' => implode(', ', $stop['actions']),
                'booking_ids' => $stop['booking_ids'] ?? [],
            ];
        }

        // 4. Outbound & Mixed drops (home addresses) - sorted optimally starting from the last hospital stop
        $drops = collect();
        foreach ($outbound as $b) {
            $drops->push($b);
        }
        foreach ($mixed as $b) {
            $drops->push($b);
        }

        $sortedDrops = [];
        $remainingDrops = $drops->values()->all();

        while (!empty($remainingDrops)) {
            $bestIndex = null;
            $minDist = null;

            foreach ($remainingDrops as $idx => $b) {
                if ($b->dropoff_lat === null || $b->dropoff_lng === null) {
                    $dist = 0.0;
                } else if ($currentLat === null || $currentLng === null) {
                    $dist = 0.0;
                } else {
                    $dist = $this->haversineDistance($currentLat, $currentLng, (float) $b->dropoff_lat, (float) $b->dropoff_lng);
                }

                if ($minDist === null || $dist < $minDist) {
                    $minDist = $dist;
                    $bestIndex = $idx;
                }
            }

            if ($bestIndex !== null) {
                $b = $remainingDrops[$bestIndex];
                $sortedDrops[] = $b;
                if ($b->dropoff_lat !== null && $b->dropoff_lng !== null) {
                    $currentLat = (float) $b->dropoff_lat;
                    $currentLng = (float) $b->dropoff_lng;
                }
                array_splice($remainingDrops, $bestIndex, 1);
            }
        }

        foreach ($sortedDrops as $b) {
            $isMixed = ($b->direction === 'mixed');
            $waypoints[] = [
                'type' => 'dropoff',
                'name' => $b->nurse?->full_name ?? 'Nurse',
                'address' => $b->dropoff_address,
                'lat' => $b->dropoff_lat !== null ? (float) $b->dropoff_lat : null,
                'lng' => $b->dropoff_lng !== null ? (float) $b->dropoff_lng : null,
                'action' => $isMixed ? 'Drop off (Mixed)' : 'Drop off (Outbound)',
            ];
        }

        // 5. End point
        if ($driver) {
            $waypoints[] = [
                'type' => 'end',
                'name' => 'Driver Base',
                'address' => $driver->base_address,
                'lat' => $driver->base_lat !== null ? (float) $driver->base_lat : null,
                'lng' => $driver->base_lng !== null ? (float) $driver->base_lng : null,
                'action' => 'Return & Complete Trip',
            ];
        }

        return $waypoints;
    }

    /** Calculate total optimized distance (km) based on waypoints */
    public function calculateTotalDistanceKm(\App\Services\OpenRouteService $maps): float
    {
        $waypoints = $this->route_waypoints;
        if (count($waypoints) < 2) {
            return 0.0;
        }

        $coords = [];
        foreach ($waypoints as $wp) {
            if ($wp['lat'] !== null && $wp['lng'] !== null) {
                $coords[] = [$wp['lng'], $wp['lat']];
            }
        }

        if (count($coords) < 2) {
            return 0.0;
        }

        if (config('tms.mock_distance', true) || empty(config('services.openroute.key', ''))) {
            $totalDist = 0.0;
            for ($i = 0; $i < count($coords) - 1; $i++) {
                $totalDist += $this->haversineDistance(
                    $coords[$i][1], $coords[$i][0],
                    $coords[$i+1][1], $coords[$i+1][0]
                );
            }
            return max(1.0, round($totalDist, 2));
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(8)
                ->withHeaders([
                    'Authorization' => config('services.openroute.key', ''),
                    'Content-Type'  => 'application/json',
                ])
                ->post('https://api.openrouteservice.org/v2/directions/driving-car/json', [
                    'coordinates' => $coords
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $route = $data['routes'][0] ?? null;
                if ($route && isset($route['summary']['distance'])) {
                    return round($route['summary']['distance'] / 1000, 2);
                }
            }
        } catch (\Throwable $e) {
            // fallback to Haversine
        }

        $totalDist = 0.0;
        for ($i = 0; $i < count($coords) - 1; $i++) {
            $totalDist += $this->haversineDistance(
                $coords[$i][1], $coords[$i][0],
                $coords[$i+1][1], $coords[$i+1][0]
            );
        }
        return max(1.0, round($totalDist, 2));
    }

    private function haversineDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLng / 2) * sin($dLng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    /**
     * Dynamically calculate and save the pickup times of each nurse booked on this trip.
     * Starts from the scheduled departure of the driver, calculating travel times at 50 km/h.
     */
    public function calculateDynamicPickupTimes(): void
    {
        $driver = $this->driver;
        if (!$driver || !$this->scheduled_at) {
            return;
        }

        $currentTime = \Carbon\Carbon::parse($this->scheduled_at);
        $waypoints = $this->route_waypoints;
        if (count($waypoints) < 2) {
            return;
        }

        $prevLat = $waypoints[0]['lat'];
        $prevLng = $waypoints[0]['lng'];

        for ($i = 1; $i < count($waypoints); $i++) {
            $wp = $waypoints[$i];
            $currLat = $wp['lat'];
            $currLng = $wp['lng'];

            if ($prevLat !== null && $prevLng !== null && $currLat !== null && $currLng !== null) {
                $dist = $this->haversineDistance($prevLat, $prevLng, $currLat, $currLng);
                // travel time in minutes at 50 km/h (1.2 minutes per km)
                $travelTimeMinutes = (int) round($dist * 1.2);
                $currentTime = $currentTime->copy()->addMinutes($travelTimeMinutes);
            }

            $prevLat = $currLat;
            $prevLng = $currLng;

            if ($wp['type'] === 'pickup' && !empty($wp['booking_id'])) {
                TmsBooking::where('id', $wp['booking_id'])->update(['pickup_time' => $currentTime]);
            } elseif ($wp['type'] === 'hospital' && !empty($wp['booking_ids'])) {
                TmsBooking::whereIn('id', $wp['booking_ids'])->update(['pickup_time' => $currentTime]);
            }
        }

        $startTime = \Carbon\Carbon::parse($this->scheduled_at);
        $durationMinutes = (int) max(0, $startTime->diffInMinutes($currentTime));

        $this->update([
            'trip_start_time'       => $startTime,
            'trip_end_time'         => $currentTime,
            'trip_duration_minutes' => $durationMinutes,
        ]);
    }
}
