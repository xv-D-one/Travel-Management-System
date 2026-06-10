<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Models\TmsCluster;
use App\Models\TmsHospital;
use App\Services\AuditLogService;
use App\Services\HospitalClusteringService;
use App\Services\OpenRouteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HospitalController extends Controller
{
    public function __construct(
        private AuditLogService         $audit,
        private HospitalClusteringService $clustering,
        private OpenRouteService         $maps,
    ) {}

    /**
     * List all hospitals with cluster assignments.
     */
    public function index(): \Illuminate\View\View
    {
        $hospitals = TmsHospital::with('cluster')->orderBy('name')->get();
        $clusters  = TmsCluster::active()->orderBy('name')->get();

        return view('tms.hospitals.index', compact('hospitals', 'clusters'));
    }

    /**
     * Create a new hospital — geocodes the address and re-syncs clusters.
     */
    public function store(Request $request): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            'name'    => 'required|string|max:120',
            'address' => 'required|string|min:5',
        ]);

        // Geocode the address
        $geo = $this->maps->validateAddress($validated['address']);
        $lat = $geo['lat'] ?? null;
        $lng = $geo['lng'] ?? null;
        $formattedAddress = $geo['formatted_address'] ?? $validated['address'];

        $hospital = TmsHospital::create([
            'name'      => $validated['name'],
            'address'   => $formattedAddress,
            'lat'       => $lat,
            'lng'       => $lng,
            'is_active' => true,
        ]);

        // Re-sync clusters so this hospital is grouped correctly
        $this->clustering->syncHospitalsToClusters();

        $this->audit->log('hospital', $hospital->id, 'hospital_created', null, [
            'name'    => $hospital->name,
            'address' => $hospital->address,
            'lat'     => $lat,
            'lng'     => $lng,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'hospital' => $hospital->fresh('cluster')]);
        }

        return back()->with('success', "Hospital \"{$hospital->name}\" added and clusters updated.");
    }

    /**
     * Update a hospital and re-geocode if address changed.
     */
    public function update(Request $request, int $id): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $hospital = TmsHospital::findOrFail($id);

        $validated = $request->validate([
            'name'      => 'required|string|max:120',
            'address'   => 'required|string|min:5',
            'is_active' => 'nullable|boolean',
        ]);

        $old = $hospital->toArray();

        // Re-geocode if address changed
        if ($validated['address'] !== $hospital->address) {
            $geo = $this->maps->validateAddress($validated['address']);
            if ($geo) {
                $validated['lat']     = $geo['lat'];
                $validated['lng']     = $geo['lng'];
                $validated['address'] = $geo['formatted_address'] ?? $validated['address'];
            }
        }

        if (isset($validated['is_active'])) {
            $validated['is_active'] = (bool) $validated['is_active'];
        }

        $hospital->update($validated);

        // Re-sync clusters
        $this->clustering->syncHospitalsToClusters();

        $this->audit->log('hospital', $hospital->id, 'hospital_updated', $old, $hospital->toArray());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'hospital' => $hospital->fresh('cluster')]);
        }

        return back()->with('success', "Hospital \"{$hospital->name}\" updated.");
    }

    /**
     * Deactivate a hospital.
     */
    public function destroy(int $id): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $hospital = TmsHospital::findOrFail($id);
        $name     = $hospital->name;
        $old      = $hospital->toArray();

        $hospital->update(['is_active' => false]);

        // Re-sync clusters to remove this hospital from active groups
        $this->clustering->syncHospitalsToClusters();

        $this->audit->log('hospital', $hospital->id, 'hospital_deactivated', $old, null);

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', "Hospital \"{$name}\" deactivated.");
    }

    /**
     * AJAX — Trigger a full hospital re-cluster.
     */
    public function recluster(Request $request): JsonResponse
    {
        $threshold = $request->input('threshold_km');
        if ($threshold !== null) {
            config(['tms.hospital_cluster_threshold_km' => (float) $threshold]);
        }

        $this->clustering->syncHospitalsToClusters();

        $clusters = TmsCluster::active()->withCount('trips')->get();

        return response()->json([
            'success'       => true,
            'cluster_count' => $clusters->count(),
            'clusters'      => $clusters->map(fn($c) => [
                'id'   => $c->id,
                'name' => $c->name,
                'zone' => $c->route_zone,
            ]),
        ]);
    }

    /**
     * AJAX — Return all hospitals as GeoJSON for the Leaflet map.
     */
    public function geojson(): JsonResponse
    {
        $hospitals = TmsHospital::where('is_active', true)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->with('cluster')
            ->get();

        $features = $hospitals->map(fn($h) => [
            'type' => 'Feature',
            'geometry' => [
                'type'        => 'Point',
                'coordinates' => [$h->lng, $h->lat],
            ],
            'properties' => [
                'id'      => $h->id,
                'name'    => $h->name,
                'address' => $h->address,
                'cluster' => $h->cluster?->name,
            ],
        ]);

        return response()->json([
            'type'     => 'FeatureCollection',
            'features' => $features,
        ]);
    }
}
