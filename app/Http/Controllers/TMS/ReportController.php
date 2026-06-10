<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Models\TmsBooking;
use App\Models\TmsDriver;
use App\Models\TmsOrganisation;
use App\Models\TmsTrip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class ReportController extends Controller
{
    /**
     * Fare report view — filterable by date range, org, driver.
     */
    public function index(Request $request): \Illuminate\View\View
    {
        $dateFrom = $request->get('date_from', now()->startOfMonth()->toDateString());
        $dateTo   = $request->get('date_to', now()->addDays(30)->toDateString());
        $driverId = $request->get('driver_id');
        $orgId    = $request->get('org_id');

        $bookings = $this->buildBookingQuery($dateFrom, $dateTo, $driverId, $orgId)->paginate(30)->withQueryString();

        // KPI aggregates (un-paginated)
        $stats = $this->buildStats($dateFrom, $dateTo, $driverId, $orgId);

        $drivers = TmsDriver::where('is_active', true)->orderBy('full_name')->get();
        $orgs    = TmsOrganisation::where('is_active', true)->get();

        return view('tms.reports.index', compact('bookings', 'stats', 'drivers', 'orgs', 'dateFrom', 'dateTo'));
    }

    /**
     * Export bookings as CSV.
     */
    public function exportCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $dateFrom = $request->get('date_from', now()->startOfMonth()->toDateString());
        $dateTo   = $request->get('date_to', now()->addDays(30)->toDateString());
        $driverId = $request->get('driver_id');
        $orgId    = $request->get('org_id');

        $bookings = $this->buildBookingQuery($dateFrom, $dateTo, $driverId, $orgId)->get();

        $filename = "tms-report-{$dateFrom}-to-{$dateTo}.csv";

        return Response::streamDownload(function () use ($bookings) {
            $handle = fopen('php://output', 'w');

            // Header row
            fputcsv($handle, [
                'Booking Ref', 'Nurse Trip ID', 'Nurse', 'Hospital', 'Direction',
                'Trip ID', 'Driver', 'Vehicle', 'Scheduled At',
                'Distance (km)', 'Fare Share (£)', 'Total Fare (£)', 'High Cost', 'Status',
            ]);

            foreach ($bookings as $b) {
                fputcsv($handle, [
                    $b->booking_ref,
                    $b->nurse_trip_id,
                    $b->nurse?->full_name ?? '—',
                    $b->hospital?->name ?? '—',
                    ucfirst($b->direction),
                    $b->trip?->trip_id ?? '—',
                    $b->trip?->driver?->full_name ?? '—',
                    $b->trip?->driver?->vehicle_label ?? '—',
                    $b->trip?->scheduled_at?->format('d/m/Y H:i') ?? '—',
                    number_format($b->distance_km, 2),
                    number_format($b->fare_share, 2),
                    number_format($b->trip?->fareAllocation?->total_fare ?? 0, 2),
                    $b->trip?->high_cost ? 'YES' : 'No',
                    ucfirst($b->status),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Export bookings as PDF using a Blade-rendered HTML → response.
     * (No Dompdf required — uses a print-optimized HTML page.)
     */
    public function exportPdf(Request $request): \Illuminate\Http\Response
    {
        $dateFrom = $request->get('date_from', now()->startOfMonth()->toDateString());
        $dateTo   = $request->get('date_to', now()->addDays(30)->toDateString());
        $driverId = $request->get('driver_id');
        $orgId    = $request->get('org_id');

        $bookings = $this->buildBookingQuery($dateFrom, $dateTo, $driverId, $orgId)->get();
        $stats    = $this->buildStats($dateFrom, $dateTo, $driverId, $orgId);

        $html = view('tms.reports.pdf', compact('bookings', 'stats', 'dateFrom', 'dateTo'))->render();

        return response($html, 200, [
            'Content-Type'        => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'inline',
        ]);
    }

    /**
     * Trip summary report — aggregate stats grouped by driver / cluster.
     */
    public function tripSummary(Request $request): \Illuminate\View\View
    {
        $dateFrom = $request->get('date_from', now()->startOfMonth()->toDateString());
        $dateTo   = $request->get('date_to', now()->addDays(30)->toDateString());

        $trips = TmsTrip::with(['driver', 'cluster', 'fareAllocation'])
            ->withCount(['bookings as active_nurse_count' => fn($q) => $q->whereIn('status', ['pending', 'confirmed'])])
            ->whereBetween('scheduled_at', [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'])
            ->orderByDesc('scheduled_at')
            ->get();

        $highCostCount  = $trips->where('high_cost', true)->count();
        $totalTripFare  = $trips->sum(fn($t) => $t->fareAllocation?->total_fare ?? 0);
        $avgNursesPerTrip = $trips->count() > 0 ? round($trips->avg('active_nurse_count'), 1) : 0;

        return view('tms.reports.index', compact('trips', 'highCostCount', 'totalTripFare', 'avgNursesPerTrip', 'dateFrom', 'dateTo'));
    }

    // ───────────────────────────────────────────────────────────
    // Private helpers
    // ───────────────────────────────────────────────────────────

    private function buildBookingQuery(string $dateFrom, string $dateTo, ?string $driverId, ?string $orgId)
    {
        $query = TmsBooking::with(['nurse', 'hospital', 'trip.driver', 'trip.cluster', 'trip.fareAllocation'])
            ->whereHas('trip', function ($q) use ($dateFrom, $dateTo) {
                $q->whereBetween('scheduled_at', [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59']);
            })
            ->orderByDesc('created_at');

        if ($driverId) {
            $query->whereHas('trip', fn($q) => $q->where('driver_id', $driverId));
        }

        if ($orgId) {
            $query->where('org_id', $orgId);
        }

        return $query;
    }

    private function buildStats(string $dateFrom, string $dateTo, ?string $driverId, ?string $orgId): array
    {
        $baseQuery = TmsTrip::whereBetween('scheduled_at', [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59']);

        if ($driverId) $baseQuery->where('driver_id', $driverId);
        if ($orgId)    $baseQuery->where('org_id', $orgId);

        $trips = $baseQuery->with(['fareAllocation'])->get();

        $totalFare      = $trips->sum(fn($t) => $t->fareAllocation?->total_fare ?? 0);
        $highCostCount  = $trips->where('high_cost', true)->count();
        $avgNurses      = TmsBooking::whereHas('trip', function($q) use ($dateFrom, $dateTo, $driverId, $orgId) {
                $q->whereBetween('scheduled_at', [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59']);
                if ($driverId) $q->where('driver_id', $driverId);
            })
            ->whereIn('status', ['confirmed', 'pending'])
            ->selectRaw('AVG(1) as avg_count')
            ->value('avg_count');

        return [
            'total_trips'      => $trips->count(),
            'total_fare'       => round($totalFare, 2),
            'high_cost_trips'  => $highCostCount,
            'avg_nurses'       => round((float) ($avgNurses ?? 0), 1),
            'date_from'        => $dateFrom,
            'date_to'          => $dateTo,
            'threshold_gbp'    => (float) config('tms.cost_threshold_gbp', 150.0),
        ];
    }
}
