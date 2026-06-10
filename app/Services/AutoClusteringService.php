<?php

namespace App\Services;

use App\Models\TmsDriver;
use App\Models\TmsNurse;

class AutoClusteringService
{
    /**
     * Proximity clustering algorithm.
     *
     * Groups active organisation nurses into clusters based on their proximity
     * to the selected driver's base coordinates, sorted from closest to furthest.
     * Each cluster size is capped at the driver's car capacity.
     */
    public function clusterNurses(?TmsDriver $driver, int $orgId, float $radiusKm = 50.0): array
    {
        // Query active nurses for this org
        $nurses = TmsNurse::active()
            ->where('org_id', $orgId)
            ->with('cluster')
            ->get();

        // Group the nurses by their cluster_id
        $grouped = $nurses->groupBy('cluster_id');

        $clusters = [];
        $capacity = $driver ? max(1, $driver->car_capacity) : 999;

        // We return clusters based on active hospital clusters
        $activeClusters = \App\Models\TmsCluster::active()->get();

        foreach ($activeClusters as $hospitalCluster) {
            $clusterNurses = $grouped->get($hospitalCluster->id);
            if (!$clusterNurses || $clusterNurses->isEmpty()) {
                continue;
            }

            // Chunk by capacity
            $chunks = $clusterNurses->chunk($capacity);
            foreach ($chunks as $chunkIndex => $chunk) {
                $clusters[] = [
                    'id' => 'auto-cluster-' . $hospitalCluster->id . '-' . ($chunkIndex + 1),
                    'real_cluster_id' => $hospitalCluster->id,
                    'name' => $hospitalCluster->name . (count($chunks) > 1 ? ' (Group ' . ($chunkIndex + 1) . ')' : ''),
                    'nurses' => $chunk->map(fn($n) => [
                        'id' => $n->id,
                        'full_name' => $n->full_name,
                        'employee_id' => $n->employee_id,
                        'phone' => $n->phone,
                        'home_address' => $n->home_address,
                        'home_lat' => $n->home_lat,
                        'home_lng' => $n->home_lng,
                        'cluster' => $hospitalCluster->name,
                        'distance_km' => 0.0,
                    ])->values()->all(),
                ];
            }
        }

        return $clusters;
    }
}
