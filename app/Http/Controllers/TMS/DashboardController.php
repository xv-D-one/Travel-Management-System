<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Models\TmsBooking;
use App\Models\TmsDriver;
use App\Models\TmsNurse;
use App\Models\TmsOrganisation;
use App\Models\TmsTrip;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Main dashboard — KPI overview + analytics charts.
     */
    public function index(): \Illuminate\View\View
    {
        $totalTrips    = TmsTrip::whereIn('status', ['pending', 'active'])->count();
        $totalBookings = TmsBooking::whereIn('status', ['confirmed', 'pending'])->count();
        $totalNurses   = TmsNurse::where('is_active', true)->count();
        $totalDrivers  = TmsDriver::where('is_active', true)->count();
        $totalOrgs     = TmsOrganisation::where('is_active', true)->count();

        $recentBookings = TmsBooking::with(['trip', 'nurse', 'organisation'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        // Fare collected today (sum of confirmed fares)
        $fareToday = TmsBooking::where('status', 'confirmed')
            ->whereDate('confirmed_at', today())
            ->sum('fare_share');

        // Active trips scheduled today
        $tripsToday = TmsTrip::whereIn('status', ['pending', 'active'])
            ->whereDate('scheduled_at', today())
            ->count();

        // ── Analytics Data ──────────────────────────────────────────────────

        // Chart 1: Trips per day — last 7 days
        $last7Days = collect(range(6, 0))->map(fn($d) => Carbon::today()->subDays($d)->toDateString());
        $tripsRaw  = TmsTrip::selectRaw('DATE(scheduled_at) as day, COUNT(*) as cnt')
            ->where('scheduled_at', '>=', Carbon::today()->subDays(6)->startOfDay())
            ->groupBy('day')
            ->pluck('cnt', 'day');

        $tripsPerDay = $last7Days->mapWithKeys(fn($d) => [
            Carbon::parse($d)->format('d M') => (int) ($tripsRaw[$d] ?? 0)
        ]);

        // Chart 2: Revenue by cluster — all time (top 6)
        $revenueByCluster = DB::table('tms_bookings')
            ->join('tms_trips', 'tms_bookings.trip_id', '=', 'tms_trips.id')
            ->join('tms_clusters', 'tms_trips.cluster_id', '=', 'tms_clusters.id')
            ->where('tms_bookings.status', 'confirmed')
            ->selectRaw('tms_clusters.name as cluster_name, SUM(tms_bookings.fare_share) as total')
            ->groupBy('tms_clusters.name')
            ->orderByDesc('total')
            ->limit(6)
            ->pluck('total', 'cluster_name');

        // Chart 3: Booking status distribution
        $bookingStatusCounts = TmsBooking::selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        // Chart 4: Completed vs Pending trips (mini stat for header)
        $completedTrips = TmsTrip::where('status', 'completed')->count();
        $cancelledTrips = TmsTrip::where('status', 'cancelled')->count();

        return view('tms.dashboard', compact(
            'totalTrips', 'totalBookings', 'totalNurses', 'totalDrivers',
            'totalOrgs', 'recentBookings', 'fareToday', 'tripsToday',
            'tripsPerDay', 'revenueByCluster', 'bookingStatusCounts',
            'completedTrips', 'cancelledTrips',
        ));
    }

    /**
     * Full audit log viewer — paginated, filterable by entity type / action.
     */
    public function audit(): \Illuminate\View\View
    {
        $query = \App\Models\TmsAuditLog::orderByDesc('created_at');

        if ($entityType = request('entity_type')) {
            $query->where('entity_type', $entityType);
        }

        if ($action = request('action')) {
            $query->where('action', 'like', "%{$action}%");
        }

        $logs = $query->paginate(30)->withQueryString();

        $entityTypes = \App\Models\TmsAuditLog::select('entity_type')
            ->distinct()
            ->pluck('entity_type');

        return view('tms.audit', compact('logs', 'entityTypes'));
    }
}
