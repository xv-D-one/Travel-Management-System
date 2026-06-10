<?php

namespace App\Services;

use App\Models\TmsBooking;
use App\Models\TmsCluster;
use App\Models\TmsDriver;
use App\Models\TmsNurse;
use App\Models\TmsOrganisation;
use App\Models\TmsTrip;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class PoolingEngineService
{
    public function __construct(
        private TripAssignmentService $tripAssignment,
        private FareCalculatorService $fares,
        private AuditLogService       $audit,
    ) {}

    /**
     * Build optimal nurse pools for a given org + date + direction.
     *
     * Logic:
     * 1. Load all active nurses for the org.
     * 2. Group by cluster (hospital proximity group).
     * 3. Within each cluster, sort nurses by home proximity to the driver's base.
     * 4. Chunk into pools of driver car_capacity.
     * 5. For each pool, compute total fare — if total_fare > £70, tag high_cost.
     * 6. Return array of pool suggestions (not yet persisted).
     */
    public function buildSuggestedPools(
        int    $orgId,
        TmsDriver $driver,
        string $direction = 'inbound',
    ): array {
        $org = TmsOrganisation::findOrFail($orgId);

        $nurses = TmsNurse::active()
            ->where('org_id', $orgId)
            ->whereNotNull('home_lat')
            ->whereNotNull('home_lng')
            ->with('cluster')
            ->get();

        if ($nurses->isEmpty()) {
            return [];
        }

        // Group nurses by cluster_id
        $byCluster = $nurses->groupBy('cluster_id');
        $capacity  = max(1, $driver->car_capacity);
        $pools     = [];

        foreach ($byCluster as $clusterId => $clusterNurses) {
            $cluster = TmsCluster::find($clusterId);
            if (!$cluster) continue;

            // Sort by proximity to driver base (if available)
            if ($driver->base_lat !== null && $driver->base_lng !== null) {
                $clusterNurses = $clusterNurses->sortBy(function ($nurse) use ($driver) {
                    return $this->haversineDistance(
                        $driver->base_lat, $driver->base_lng,
                        $nurse->home_lat,  $nurse->home_lng
                    );
                })->values();
            }

            // Chunk into pools of capacity
            $chunks = $clusterNurses->chunk($capacity);

            foreach ($chunks as $chunkIndex => $chunk) {
                // Build a temporary trip to calculate distance
                $nurseList = $chunk->map(fn($n) => [
                    'id'          => $n->id,
                    'full_name'   => $n->full_name,
                    'home_address'=> $n->home_address,
                    'home_lat'    => $n->home_lat,
                    'home_lng'    => $n->home_lng,
                    'direction'   => $direction,
                ])->values()->all();

                // Estimate distance using Haversine across waypoints
                $estimatedKm = $this->estimatePoolDistance($driver, $chunk, $cluster, $direction);

                $fareBreakdown = $this->fares->calculate(
                    driverDistanceKm: $estimatedKm,
                    waitingMinutes:   0,
                    nurseCount:       $chunk->count(),
                    org:              $org,
                );

                $pools[] = [
                    'pool_key'        => "cluster-{$clusterId}-chunk-{$chunkIndex}",
                    'cluster_id'      => $clusterId,
                    'cluster_name'    => $cluster->name,
                    'nurse_count'     => $chunk->count(),
                    'capacity'        => $capacity,
                    'nurses'          => $nurseList,
                    'estimated_km'    => $estimatedKm,
                    'total_fare'      => $fareBreakdown['total_fare'],
                    'per_nurse'       => $fareBreakdown['per_nurse'],
                    'threshold_exceeded' => $fareBreakdown['threshold_exceeded'],
                    'direction'       => $direction,
                ];
            }
        }

        return $pools;
    }

    /**
     * Persist a pool — find or create a trip and book all nurses onto it.
     * If total_fare > £70, tags the trip as high_cost and writes audit entry.
     */
    public function assignPool(
        array           $nurseIds,
        TmsDriver       $driver,
        TmsCluster      $cluster,
        TmsOrganisation $org,
        Carbon          $scheduledAt,
        string          $direction = 'inbound',
        float           $addons = 0.0,
        ?int            $bookingAgentId = null,
    ): TmsTrip {
        $trip = $this->tripAssignment->findOrCreateTrip(
            cluster:     $cluster,
            driver:      $driver,
            org:         $org,
            scheduledAt: $scheduledAt,
            direction:   $direction,
        );

        $nurses = TmsNurse::whereIn('id', $nurseIds)->get()->keyBy('id');

        foreach ($nurseIds as $nurseId) {
            $nurse = $nurses[$nurseId] ?? null;

            if ($direction === 'outbound') {
                $pickup    = $trip->pickup_zone_address ?? $driver->base_address;
                $pickupLat = $trip->pickup_zone_lat;
                $pickupLng = $trip->pickup_zone_lng;
                $dropoff    = $nurse?->home_address ?? '';
                $dropoffLat = $nurse?->home_lat;
                $dropoffLng = $nurse?->home_lng;
            } else {
                $pickup    = $nurse?->home_address ?? '';
                $pickupLat = $nurse?->home_lat;
                $pickupLng = $nurse?->home_lng;
                $dropoff    = $trip->dropoff_zone_address ?? '';
                $dropoffLat = $trip->dropoff_zone_lat;
                $dropoffLng = $trip->dropoff_zone_lng;
            }

            TmsBooking::create([
                'booking_ref'      => TmsBooking::generateRef(),
                'nurse_trip_id'    => TmsBooking::generateNurseTripId($direction),
                'direction'        => $direction,
                'trip_id'          => $trip->id,
                'org_id'           => $org->id,
                'booking_agent_id' => $bookingAgentId,
                'nurse_id'         => $nurseId,
                'hospital_id'      => $nurse?->hospital_id,
                'pickup_address'   => $pickup,
                'pickup_lat'       => $pickupLat,
                'pickup_lng'       => $pickupLng,
                'dropoff_address'  => $dropoff,
                'dropoff_lat'      => $dropoffLat,
                'dropoff_lng'      => $dropoffLng,
                'distance_km'      => 0.0,
                'waiting_minutes'  => 0,
                'fare_share'       => 0.0,
                'status'           => 'confirmed',
                'confirmed_at'     => now(),
            ]);
        }

        // Recalculate fare for all bookings on this trip
        \App\Jobs\RecalculateFareShareJob::dispatchSync($trip->id, 'pool_assignment');

        // Reload to get fresh fare allocation
        $trip->refresh()->load(['fareAllocation', 'bookings']);
        $totalFare = $trip->fareAllocation?->total_fare ?? 0.0;

        // Tag high_cost if total exceeds £150 threshold
        $threshold = (float) config('tms.cost_threshold_gbp', 150.0);
        if ($totalFare > $threshold) {
            $trip->update(['high_cost' => true]);

            $this->audit->log('trip', $trip->id, 'high_cost_flagged', null, [
                'trip_id'       => $trip->trip_id,
                'total_fare'    => $totalFare,
                'threshold'     => $threshold,
                'nurse_count'   => count($nurseIds),
                'driver'        => $driver->full_name,
            ]);

            Log::warning("TMS High-Cost Trip: {$trip->trip_id} — Total fare £{$totalFare} exceeds £{$threshold} threshold.");
        }

        return $trip;
    }

    /**
     * Estimate the total route distance for a pool of nurses.
     * Inbound: Driver Base → Pick up all nurses (nearest-neighbor sorted) → Hospital → Driver Base.
     * Outbound: Driver Base → Hospital → Drop off all nurses (nearest-neighbor sorted starting from hospital) → Driver Base.
     */
    private function estimatePoolDistance(TmsDriver $driver, Collection $nurses, TmsCluster $cluster, string $direction): float
    {
        $waypoints = [];
        $currentLat = $driver->base_lat;
        $currentLng = $driver->base_lng;

        if ($currentLat !== null && $currentLng !== null) {
            $waypoints[] = [$currentLat, $currentLng];
        }

        $firstHospital = $nurses->first()?->hospital;
        $hospLat = $firstHospital?->lat;
        $hospLng = $firstHospital?->lng;

        if ($direction === 'outbound') {
            // Outbound routing: Base -> Hospital -> Nurse homes (sorted nearest-neighbor starting from hospital) -> Base
            if ($hospLat !== null && $hospLng !== null) {
                $waypoints[] = [$hospLat, $hospLng];
                $currentLat = $hospLat;
                $currentLng = $hospLng;
            }

            $remainingNurses = $nurses->values()->all();
            while (!empty($remainingNurses)) {
                $bestIndex = null;
                $minDist = null;

                foreach ($remainingNurses as $idx => $nurse) {
                    if ($nurse->home_lat === null || $nurse->home_lng === null) {
                        $dist = 0.0;
                    } else if ($currentLat === null || $currentLng === null) {
                        $dist = 0.0;
                    } else {
                        $dist = $this->haversineDistance($currentLat, $currentLng, (float) $nurse->home_lat, (float) $nurse->home_lng);
                    }

                    if ($minDist === null || $dist < $minDist) {
                        $minDist = $dist;
                        $bestIndex = $idx;
                    }
                }

                if ($bestIndex !== null) {
                    $n = $remainingNurses[$bestIndex];
                    if ($n->home_lat !== null && $n->home_lng !== null) {
                        $waypoints[] = [$n->home_lat, $n->home_lng];
                        $currentLat = $n->home_lat;
                        $currentLng = $n->home_lng;
                    }
                    array_splice($remainingNurses, $bestIndex, 1);
                }
            }

            // Return to driver base
            if ($driver->base_lat !== null && $driver->base_lng !== null) {
                $waypoints[] = [$driver->base_lat, $driver->base_lng];
            }
        } else {
            // Inbound routing: Base -> Nurse homes (sorted nearest-neighbor starting from base) -> Hospital -> Base
            $remainingNurses = $nurses->values()->all();
            while (!empty($remainingNurses)) {
                $bestIndex = null;
                $minDist = null;

                foreach ($remainingNurses as $idx => $nurse) {
                    if ($nurse->home_lat === null || $nurse->home_lng === null) {
                        $dist = 0.0;
                    } else if ($currentLat === null || $currentLng === null) {
                        $dist = 0.0;
                    } else {
                        $dist = $this->haversineDistance($currentLat, $currentLng, (float) $nurse->home_lat, (float) $nurse->home_lng);
                    }

                    if ($minDist === null || $dist < $minDist) {
                        $minDist = $dist;
                        $bestIndex = $idx;
                    }
                }

                if ($bestIndex !== null) {
                    $n = $remainingNurses[$bestIndex];
                    if ($n->home_lat !== null && $n->home_lng !== null) {
                        $waypoints[] = [$n->home_lat, $n->home_lng];
                        $currentLat = $n->home_lat;
                        $currentLng = $n->home_lng;
                    }
                    array_splice($remainingNurses, $bestIndex, 1);
                }
            }

            // Hospital stop
            if ($hospLat !== null && $hospLng !== null) {
                $waypoints[] = [$hospLat, $hospLng];
            }

            // Return to driver base
            if ($driver->base_lat !== null && $driver->base_lng !== null) {
                $waypoints[] = [$driver->base_lat, $driver->base_lng];
            }
        }

        if (count($waypoints) < 2) {
            return 1.0;
        }

        $total = 0.0;
        for ($i = 0; $i < count($waypoints) - 1; $i++) {
            $total += $this->haversineDistance(
                $waypoints[$i][0], $waypoints[$i][1],
                $waypoints[$i + 1][0], $waypoints[$i + 1][1]
            );
        }

        return max(1.0, round($total, 2));
    }

    private function haversineDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $R    = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a    = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
