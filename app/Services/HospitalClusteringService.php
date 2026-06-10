<?php

namespace App\Services;

use App\Models\TmsCluster;
use App\Models\TmsHospital;

class HospitalClusteringService
{
    /**
     * Runs single-linkage distance-based clustering on hospitals,
     * syncs the resulting clusters to the tms_clusters table,
     * and associates each hospital with its corresponding cluster.
     */
    public function syncHospitalsToClusters(): void
    {
        $hospitals = TmsHospital::where('is_active', true)->get();
        if ($hospitals->isEmpty()) {
            return;
        }

        $threshold = (float) config('tms.hospital_cluster_threshold_km', 5.0);

        // 1. Compute distance matrix & adjacency list
        $adj = [];
        $n = count($hospitals);
        for ($i = 0; $i < $n; $i++) {
            $adj[$i] = [];
        }

        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $d = $this->haversineDistance(
                    $hospitals[$i]->lat, $hospitals[$i]->lng,
                    $hospitals[$j]->lat, $hospitals[$j]->lng
                );
                if ($d <= $threshold) {
                    $adj[$i][] = $j;
                    $adj[$j][] = $i;
                }
            }
        }

        // 2. Find connected components using BFS/DFS
        $visited = array_fill(0, $n, false);
        $components = [];

        for ($i = 0; $i < $n; $i++) {
            if (!$visited[$i]) {
                $comp = [];
                $queue = [$i];
                $visited[$i] = true;

                while (!empty($queue)) {
                    $curr = array_shift($queue);
                    $comp[] = $hospitals[$curr];

                      foreach ($adj[$curr] as $neighbor) {
                          if (!$visited[$neighbor]) {
                              $visited[$neighbor] = true;
                              $queue[] = $neighbor;
                          }
                      }
                  }
                  $components[] = $comp;
              }
          }

          // 3. Synchronize with tms_clusters table
          $activeClusterIds = [];

          foreach ($components as $compHospitals) {
              $names = collect($compHospitals)->pluck('name')->all();
              sort($names);
              
              $clusterName = implode(' / ', $names) . ' Locality Cluster';
              if (strlen($clusterName) > 80) {
                  $clusterName = $compHospitals[0]->name . ' & others Locality Cluster';
              }

              $routeZone = $this->determineRouteZone($compHospitals);

              $cluster = TmsCluster::updateOrCreate(
                  ['name' => $clusterName],
                  ['route_zone' => $routeZone, 'is_active' => true]
              );

              $activeClusterIds[] = $cluster->id;

              // Assign cluster_id to each hospital in the component
              foreach ($compHospitals as $hosp) {
                  $hosp->update(['cluster_id' => $cluster->id]);
              }
          }

          // Deactivate old clusters that are no longer active/used
          TmsCluster::whereNotIn('id', $activeClusterIds)
              ->where('name', 'like', '%Locality Cluster')
              ->update(['is_active' => false]);
    }

    private function haversineDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371.0; // km
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLng / 2) * sin($dLng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    private function determineRouteZone(array $hospitals): string
    {
        $hosp = $hospitals[0];
        $lat = $hosp->lat;
        $lng = $hosp->lng;

        if ($lat > 51.53) {
            return 'North';
        }
        if ($lat < 51.48) {
            return 'South';
        }
        if ($lng < -0.15) {
            return 'West';
        }
        if ($lng > -0.08) {
            return 'East';
        }
        return 'Central';
    }
}
