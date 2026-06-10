<?php

namespace App\Services;

use App\Models\TmsBooking;
use App\Models\TmsCluster;
use App\Models\TmsTrip;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ClusterPoolService
{
    public function __construct(private AuditLogService $audit) {}

    /**
     * Return all active clusters with enriched capacity data.
     * Pool size is driven by the assigned driver's car_capacity.
     */
    public function getAvailableClusters(int $orgId): Collection
    {
        return TmsCluster::active()
            ->with([
                'trips' => function ($q) use ($orgId) {
                    $q->where('org_id', $orgId)
                      ->whereIn('status', ['pending', 'active'])
                      ->with(['driver', 'bookings' => fn($q) => $q->active()]);
                }
            ])
            ->get()
            ->each(function (TmsCluster $cluster) {
                $cluster->setRelation('trips', $cluster->trips->map(function (TmsTrip $trip) {
                    $trip->setAttribute('capacity',         $trip->driver?->car_capacity ?? 0);
                    $trip->setAttribute('booked_count',     $trip->bookings->count());
                    $trip->setAttribute('available_seats',  $trip->availableSeats());
                    return $trip;
                }));
            });
    }

    /**
     * Assign a booking to a cluster's trip (AJAX drag-and-drop endpoint).
     * Validates capacity using driver's car_capacity before committing.
     *
     * @throws \RuntimeException if target cluster trip is full
     */
    public function dragDropReassign(int $bookingId, int $newClusterId, string $performedBy): void
    {
        DB::transaction(function () use ($bookingId, $newClusterId, $performedBy) {

            $booking = TmsBooking::with('trip.driver')->findOrFail($bookingId);
            $oldTripId = $booking->trip_id;
            $old     = $booking->trip->toArray();

            // Find an active trip in the target cluster with capacity
            $targetTrip = TmsTrip::where('cluster_id', $newClusterId)
                ->where('org_id', $booking->org_id)
                ->whereIn('status', ['pending', 'active'])
                ->with(['driver', 'bookings' => fn($q) => $q->active()])
                ->get()
                ->first(fn(TmsTrip $t) => $t->hasCapacity());

            if (!$targetTrip) {
                throw new \RuntimeException('Target cluster has no trips with available capacity.');
            }

            $booking->update(['trip_id' => $targetTrip->id]);

            $this->audit->log('booking', $booking->id, 'cluster_reassign', $old, [
                'new_cluster_id' => $newClusterId,
                'new_trip_id'    => $targetTrip->trip_id,
            ], $performedBy);

            // Recalculate fare split for the old trip (source)
            if ($oldTripId) {
                \App\Jobs\RecalculateFareShareJob::dispatchSync($oldTripId, 'reassignment');
            }

            // Recalculate fare split for the target trip
            \App\Jobs\RecalculateFareShareJob::dispatchSync($targetTrip->id, 'reassignment');
        });
    }
}
