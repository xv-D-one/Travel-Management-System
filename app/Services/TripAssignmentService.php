<?php

namespace App\Services;

use App\Models\TmsCluster;
use App\Models\TmsDriver;
use App\Models\TmsOrganisation;
use App\Models\TmsTrip;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TripAssignmentService
{
    public function __construct(private AuditLogService $audit) {}

    /**
     * Find an existing trip with capacity in this cluster, or create a new one.
     *
     * Pool capacity is governed by driver->car_capacity (NOT a hardcoded constant).
     * A new NSG_TRIPnnnn ID is minted if no trip has seats remaining.
     */
    public function findOrCreateTrip(
        TmsCluster      $cluster,
        TmsDriver       $driver,
        TmsOrganisation $org,
        Carbon          $scheduledAt,
        string          $direction = 'inbound',
    ): TmsTrip {
        return DB::transaction(function () use ($cluster, $driver, $org, $scheduledAt, $direction) {

            // Look for an active trip on this cluster/driver that still has seats
            $existing = TmsTrip::query()
                ->where('cluster_id', $cluster->id)
                ->where('driver_id', $driver->id)
                ->where('org_id', $org->id)
                ->whereIn('status', ['pending', 'active'])
                ->whereDate('scheduled_at', $scheduledAt->toDateString())
                ->with('bookings')
                ->get()
                ->first(fn(TmsTrip $t) => $t->hasCapacity());

            if ($existing) {
                return $existing;
            }

            // Create a new trip with a unique NSG_TRIPnnnn ID
            $trip = TmsTrip::create([
                'trip_id'      => $this->generateTripId(),
                'org_id'       => $org->id,
                'cluster_id'   => $cluster->id,
                'driver_id'    => $driver->id,
                'direction'    => $direction,
                'status'       => 'pending',
                'scheduled_at' => $scheduledAt,
            ]);

            $this->audit->log('trip', $trip->id, 'trip_created', null, [
                'trip_id'    => $trip->trip_id,
                'cluster'    => $cluster->name,
                'driver'     => $driver->full_name,
                'capacity'   => $driver->car_capacity,
            ]);

            return $trip;
        });
    }

    /**
     * Generate a sequential zero-padded trip ID: NSG_TRIP0001, NSG_TRIP0002 …
     */
    public function generateTripId(): string
    {
        $prefix = config('tms.trip_id_prefix', 'NSG_TRIP');
        $pad    = config('tms.trip_id_pad', 4);

        // Locking the row prevents race-condition duplicates under concurrent requests
        $last = TmsTrip::lockForUpdate()->orderByDesc('id')->first();

        if (!$last) {
            $sequence = 1;
        } else {
            // Extract numeric part from e.g. "NSG_TRIP0023"
            $numeric  = (int) ltrim(str_replace($prefix, '', $last->trip_id), '0');
            $sequence = $numeric + 1;
        }

        return $prefix . str_pad($sequence, $pad, '0', STR_PAD_LEFT);
    }
}
