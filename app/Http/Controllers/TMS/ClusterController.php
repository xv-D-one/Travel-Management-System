<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Services\ClusterPoolService;
use App\Services\HospitalClusteringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClusterController extends Controller
{
    public function __construct(
        private ClusterPoolService        $pools,
        private AuditLogService           $audit,
        private HospitalClusteringService $clustering,
    ) {}

    /**
     * Cluster pool Kanban board.
     */
    public function index(Request $request): \Illuminate\View\View
    {
        $orgId    = 1;
        $clusters = $this->pools->getAvailableClusters($orgId);

        return view('tms.clusters', compact('clusters'));
    }

    /**
     * AJAX: drag-and-drop reassign a booking to a different cluster.
     */
    public function assign(Request $request): JsonResponse
    {
        $request->validate([
            'booking_id' => 'required|exists:tms_bookings,id',
            'cluster_id' => 'required|exists:tms_clusters,id',
        ]);

        try {
            $this->pools->dragDropReassign(
                bookingId:    (int) $request->booking_id,
                newClusterId: (int) $request->cluster_id,
                performedBy:  auth()->user()->email ?? 'system',
            );

            return response()->json(['success' => true]);

        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /**
     * AJAX: Re-run hospital clustering algorithm.
     * Optionally accepts a new threshold_km to change the grouping radius.
     */
    public function recluster(Request $request): JsonResponse
    {
        $threshold = $request->input('threshold_km');
        if ($threshold !== null) {
            config(['tms.hospital_cluster_threshold_km' => (float) $threshold]);
        }

        $this->clustering->syncHospitalsToClusters();

        $orgId    = 1;
        $clusters = $this->pools->getAvailableClusters($orgId);

        return response()->json([
            'success'       => true,
            'cluster_count' => $clusters->count(),
            'message'       => 'Hospitals re-clustered successfully.',
        ]);
    }

    /**
     * AJAX: Update the clustering radius threshold (persisted in session for now).
     */
    public function updateThreshold(Request $request): JsonResponse
    {
        $request->validate(['threshold_km' => 'required|numeric|min:0.5|max:100']);

        config(['tms.hospital_cluster_threshold_km' => (float) $request->threshold_km]);

        // Re-run clustering with new threshold
        $this->clustering->syncHospitalsToClusters();

        return response()->json([
            'success'      => true,
            'threshold_km' => $request->threshold_km,
        ]);
    }
}

