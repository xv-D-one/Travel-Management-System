<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Models\TmsBooking;
use App\Models\TmsDriver;
use App\Models\TmsFareAllocation;
use App\Models\TmsTrip;
use App\Services\AuditLogService;
use App\Services\FareCalculatorService;
use App\Services\OpenRouteService;
use App\Services\SmsNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TripController extends Controller
{
    public function __construct(
        private AuditLogService       $audit,
        private FareCalculatorService $fares,
        private OpenRouteService      $maps,
        private SmsNotificationService $sms,
    ) {}

    /**
     * Paginated trips list with filters.
     */
    public function index(Request $request): \Illuminate\View\View
    {
        $query = TmsTrip::with(['driver', 'cluster', 'organisation', 'bookings'])
            ->withCount(['bookings as active_nurse_count' => fn($q) => $q->whereIn('status', ['pending', 'confirmed'])])
            ->orderByDesc('scheduled_at');

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        if ($direction = $request->get('direction')) {
            $query->where('direction', $direction);
        }

        if ($date = $request->get('date')) {
            $query->whereDate('scheduled_at', $date);
        }

        if ($shiftDate = $request->get('shift_date')) {
            $query->whereHas('bookings', fn($q) => $q->whereDate('shift_date', $shiftDate));
        }

        if ($driverId = $request->get('driver_id')) {
            $query->where('driver_id', $driverId);
        }

        if ($request->get('high_cost')) {
            $query->where('high_cost', true);
        }

        $trips   = $query->paginate(20)->withQueryString();
        $drivers = TmsDriver::where('is_active', true)->orderBy('full_name')->get();

        return view('tms.trips.index', compact('trips', 'drivers'));
    }

    /**
     * Full trip detail with route map, fare breakdown, per-nurse km.
     */
    public function show(string $tripId): \Illuminate\View\View
    {
        $trip = TmsTrip::where('trip_id', $tripId)
            ->with([
                'driver',
                'cluster',
                'organisation',
                'fareAllocation',
                'bookings' => fn($q) => $q->with(['nurse', 'hospital'])->orderBy('direction'),
            ])
            ->firstOrFail();

        $waypoints      = $trip->route_waypoints;
        $activeBookings = $trip->bookings->whereIn('status', ['pending', 'confirmed']);
        $threshold      = (float) config('tms.cost_threshold_gbp', 150.0);

        // Per-passenger km: use stored JSON or compute on-the-fly
        $perPassengerKm = $trip->per_passenger_km ?? [];
        if (empty($perPassengerKm) && $activeBookings->isNotEmpty()) {
            $perPassengerKm = $trip->computeAndStorePerPassengerKm();
        }

        return view('tms.trips.show', compact(
            'trip', 'waypoints', 'activeBookings', 'threshold', 'perPassengerKm'
        ));
    }

    /**
     * Mark a trip as completed and record timing.
     */
    public function complete(int $id): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $trip = TmsTrip::findOrFail($id);

        if ($trip->status === 'completed') {
            if (request()->wantsJson()) {
                return response()->json(['error' => 'Trip is already completed.'], 422);
            }
            return back()->with('error', 'Trip is already completed.');
        }

        $old     = $trip->toArray();
        $endTime = now();

        // Give starting time as 30 min before the pickup time of the first nurse
        $firstBooking = $trip->bookings()
            ->whereIn('status', ['pending', 'confirmed'])
            ->orderBy('pickup_time')
            ->first();

        if ($firstBooking && $firstBooking->pickup_time) {
            $firstPickupTime = \Carbon\Carbon::parse($firstBooking->pickup_time);
        } else {
            $firstPickupTime = $trip->scheduled_at ? \Carbon\Carbon::parse($trip->scheduled_at) : now();
        }

        $startTime = $firstPickupTime->copy()->subMinutes(30);

        $updates = [
            'status'                 => 'completed',
            'trip_start_time'        => $startTime,
            'trip_end_time'          => $endTime,
            'trip_duration_minutes'  => max(0, (int) $startTime->diffInMinutes($endTime)),
        ];

        // Recalculate fare share on completion
        $org = $trip->organisation ?? \App\Models\TmsOrganisation::first();
        $activeNurseCount = $trip->activeNurseCount();

        $fareBreakdown = $this->fares->calculate(
            driverDistanceKm:   $trip->driver_distance_km,
            waitingMinutes:     (int) $trip->waiting_minutes,
            nurseCount:         $activeNurseCount,
            org:                $org,
            addons:             0.00,
            totalApprovedMiles: (float) $trip->total_approved_miles,
            mileageRate:        (float) $trip->mileage_rate,
            addOnsArray:        $trip->add_ons ?? [],
            mileageCorrection:  (float) $trip->mileage_correction,
            fuelSurcharge:      (float) $trip->fuel_surcharge,
        );

        $updates['driver_pay'] = $fareBreakdown['driver_pay'];
        $updates['cost_pool'] = $fareBreakdown['cost_pool'];
        $updates['per_passenger_share'] = $fareBreakdown['per_nurse'];
        $updates['org_wallet_contribution'] = $fareBreakdown['org_wallet_contribution'];

        DB::transaction(function () use ($trip, $updates, $fareBreakdown) {
            $trip->update($updates);

            // Update associated bookings' fare shares
            $trip->bookings()
                 ->whereIn('status', ['pending', 'confirmed'])
                 ->update([
                     'fare_share' => $fareBreakdown['per_nurse']
                 ]);

            // Sync with TmsFareAllocation record to maintain compatibility
            $allocation = TmsFareAllocation::firstOrCreate(['trip_id' => $trip->id], [
                'calculated_at' => now(),
            ]);
            $allocation->update([
                'driver_distance_km' => $trip->driver_distance_km,
                'base_fare'          => $fareBreakdown['base_fare'],
                'fuel_adjustment_amt'=> $fareBreakdown['fuel_adjustment_amt'],
                'total_fare'         => $fareBreakdown['total_fare'],
                'nurse_count'        => $fareBreakdown['nurse_count'],
                'per_nurse'          => $fareBreakdown['per_nurse'],
                'addons'             => $fareBreakdown['addons'],
                'org_wallet_contribution' => $fareBreakdown['org_wallet_contribution'],
                'calculated_at'      => now(),
            ]);
        });

        // Compute and store per-passenger km on completion
        $trip->computeAndStorePerPassengerKm();

        $this->audit->log('trip', $trip->id, 'trip_completed', $old, [
            'trip_id'               => $trip->trip_id,
            'trip_end_time'         => $endTime->toIso8601String(),
            'trip_duration_minutes' => $updates['trip_duration_minutes'] ?? null,
        ]);

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', "Trip {$trip->trip_id} marked as completed.");
    }

    /**
     * Cancel a trip and trigger fare recalculation on active bookings.
     */
    public function cancel(int $id): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $trip = TmsTrip::findOrFail($id);

        if ($trip->status === 'cancelled') {
            if (request()->wantsJson()) {
                return response()->json(['error' => 'Trip is already cancelled.'], 422);
            }
            return back()->with('error', 'Trip is already cancelled.');
        }

        DB::transaction(function () use ($trip) {
            $old = $trip->toArray();
            $trip->update(['status' => 'cancelled']);

            // Cancel all active bookings on this trip
            $trip->bookings()->whereIn('status', ['pending', 'confirmed'])->update(['status' => 'cancelled']);

            $this->audit->log('trip', $trip->id, 'trip_cancelled', $old, ['trip_id' => $trip->trip_id]);
        });

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', "Trip {$trip->trip_id} cancelled.");
    }

    /**
     * Operator manually sets trip start/end times.
     */
    public function updateTiming(Request $request, int $id): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'trip_start_time' => 'nullable|date',
            'trip_end_time'   => 'nullable|date|after_or_equal:trip_start_time',
        ]);

        $trip    = TmsTrip::findOrFail($id);
        $old     = $trip->only(['trip_start_time', 'trip_end_time', 'trip_duration_minutes']);
        $updates = array_filter([
            'trip_start_time' => $request->trip_start_time,
            'trip_end_time'   => $request->trip_end_time,
        ]);

        // Recompute duration when both timestamps present
        if (!empty($updates['trip_start_time']) && !empty($updates['trip_end_time'])) {
            $start = \Carbon\Carbon::parse($updates['trip_start_time']);
            $end   = \Carbon\Carbon::parse($updates['trip_end_time']);
            $updates['trip_duration_minutes'] = (int) $start->diffInMinutes($end);
        }

        $trip->update($updates);
        $trip->refresh();

        $this->audit->log('trip', $trip->id, 'trip_timing_updated', $old, $updates);

        if ($request->wantsJson()) {
            return response()->json([
                'success'           => true,
                'trip_start_time'   => $trip->trip_start_time?->format('d M Y, H:i'),
                'trip_end_time'     => $trip->trip_end_time?->format('d M Y, H:i'),
                'duration_formatted'=> $trip->trip_duration_formatted,
            ]);
        }

        return back()->with('success', 'Trip timing updated.');
    }

    /**
     * Reassign a driver to an existing trip.
     */
    public function reassignDriver(Request $request, int $id): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $request->validate(['driver_id' => 'required|exists:tms_drivers,id']);

        $trip      = TmsTrip::with('driver')->findOrFail($id);
        $oldDriver = $trip->driver?->full_name ?? 'None';

        $trip->update(['driver_id' => $request->driver_id]);
        $trip->refresh()->load('driver');

        $this->audit->log('trip', $trip->id, 'driver_reassigned', ['driver' => $oldDriver], [
            'trip_id'    => $trip->trip_id,
            'new_driver' => $trip->driver?->full_name,
        ]);

        // Recalculate fare since distance may change
        \App\Jobs\RecalculateFareShareJob::dispatchSync($trip->id, 'driver_reassignment');

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'driver'  => $trip->driver?->full_name,
                'vehicle' => $trip->driver?->vehicle_label,
            ]);
        }

        return back()->with('success', "Driver reassigned to {$trip->driver?->full_name}.");
    }

    /**
     * Send SMS to all nurses on a trip (via SMS provider stub/Twilio).
     */
    public function sendSms(int $id): JsonResponse
    {
        $trip = TmsTrip::with(['bookings.nurse'])->findOrFail($id);

        $sent  = 0;
        $skipped = 0;

        foreach ($trip->bookings->whereIn('status', ['pending', 'confirmed']) as $booking) {
            if ($this->sms->sendBookingConfirmation($booking)) {
                $sent++;
            } else {
                $skipped++;
            }
        }

        $this->audit->log('trip', $trip->id, 'sms_dispatched', [], [
            'trip_id' => $trip->trip_id,
            'sent'    => $sent,
            'skipped' => $skipped,
        ]);

        return response()->json([
            'success' => true,
            'sent'    => $sent,
            'skipped' => $skipped,
            'message' => "SMS dispatched to {$sent} nurse(s). {$skipped} skipped (no phone).",
        ]);
    }

    /**
     * Update trip fare calculation values (approved miles, rate, waiting minutes, add-ons, corrections, etc.).
     */
    public function updateFare(Request $request, int $id): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'total_approved_miles' => 'required|numeric|min:0',
            'mileage_rate'         => 'required|numeric|min:0',
            'waiting_minutes'      => 'required|integer|min:0',
            'add_ons'              => 'nullable|array',
            'add_ons.*.type'       => 'required|string',
            'add_ons.*.amount'     => 'required|numeric|min:0',
            'add_ons.*.applied_to' => 'required|string|in:driver,cost_pool,both',
            'mileage_correction'   => 'required|numeric',
            'fuel_surcharge'       => 'required|numeric|min:0',
            'reason'               => 'nullable|string',
        ]);

        $trip = TmsTrip::findOrFail($id);
        $old = $trip->only([
            'total_approved_miles', 'mileage_rate', 'waiting_minutes', 'add_ons',
            'mileage_correction', 'fuel_surcharge', 'driver_pay', 'cost_pool', 'per_passenger_share'
        ]);

        $org = TmsOrganisation::find($trip->org_id) ?? TmsOrganisation::first();
        $activeNurseCount = $trip->activeNurseCount();

        $fareBreakdown = $this->fares->calculate(
            driverDistanceKm:   $trip->driver_distance_km,
            waitingMinutes:     (int) $request->waiting_minutes,
            nurseCount:         $activeNurseCount,
            org:                $org,
            addons:             0.00, // itemized addons array takes care of it
            totalApprovedMiles: (float) $request->total_approved_miles,
            mileageRate:        (float) $request->mileage_rate,
            addOnsArray:        $request->add_ons ?? [],
            mileageCorrection:  (float) $request->mileage_correction,
            fuelSurcharge:      (float) $request->fuel_surcharge,
        );

        DB::transaction(function () use ($trip, $fareBreakdown, $old, $request) {
            // Update trip record
            $trip->update([
                'total_approved_miles' => $fareBreakdown['total_approved_miles'],
                'mileage_rate'         => $fareBreakdown['mileage_rate'],
                'waiting_minutes'      => $fareBreakdown['waiting_minutes'],
                'add_ons'              => $fareBreakdown['add_ons_array'],
                'mileage_correction'   => $fareBreakdown['mileage_correction'],
                'fuel_surcharge'       => $fareBreakdown['fuel_surcharge'],
                'driver_pay'           => $fareBreakdown['driver_pay'],
                'cost_pool'            => $fareBreakdown['cost_pool'],
                'per_passenger_share'  => $fareBreakdown['per_nurse'],
                'org_wallet_contribution' => $fareBreakdown['org_wallet_contribution'],
            ]);

            // Update associated bookings' fare share
            $trip->bookings()
                 ->whereIn('status', ['pending', 'confirmed'])
                 ->update([
                      'fare_share' => $fareBreakdown['per_nurse']
                 ]);

            // Sync with TmsFareAllocation record to maintain compatibility
            $allocation = TmsFareAllocation::firstOrCreate(['trip_id' => $trip->id], [
                'calculated_at' => now(),
            ]);
            $allocation->update([
                'driver_distance_km' => $trip->driver_distance_km,
                'base_fare'          => $fareBreakdown['base_fare'],
                'fuel_adjustment_amt'=> $fareBreakdown['fuel_adjustment_amt'],
                'total_fare'         => $fareBreakdown['total_fare'],
                'nurse_count'        => $fareBreakdown['nurse_count'],
                'per_nurse'          => $fareBreakdown['per_nurse'],
                'addons'             => $fareBreakdown['addons'],
                'org_wallet_contribution' => $fareBreakdown['org_wallet_contribution'],
                'calculated_at'      => now(),
            ]);

            // Log detailed audit log entry
            $this->audit->log('trip', $trip->id, 'fare_updated', $old, [
                'new' => $trip->only([
                    'total_approved_miles', 'mileage_rate', 'waiting_minutes', 'add_ons',
                    'mileage_correction', 'fuel_surcharge', 'driver_pay', 'cost_pool', 'per_passenger_share', 'org_wallet_contribution'
                ]),
                'operator' => auth()->user()?->name ?? 'System',
                'reason' => $request->get('reason', 'Manual override'),
            ]);
        });

        // Notify each remaining nurse about updated fare (similar to job)
        $trip->bookings()
             ->whereIn('status', ['pending', 'confirmed'])
             ->with('nurse')
             ->get()
             ->each(function (TmsBooking $b) use ($fareBreakdown) {
                 if ($b->nurse?->phone) {
                     $this->sms->sendFareUpdateNotification($b, $fareBreakdown['per_nurse']);
                 }
             });

        if ($request->wantsJson()) {
            return response()->json([
                'success'             => true,
                'driver_pay'          => number_format($fareBreakdown['driver_pay'], 2),
                'cost_pool'           => number_format($fareBreakdown['cost_pool'], 2),
                'per_passenger_share' => number_format($fareBreakdown['per_nurse'], 2),
            ]);
        }

        return back()->with('success', 'Trip fare recalculated and persisted successfully.');
    }

    /**
     * AJAX — return trip route waypoints as JSON for Leaflet.
     */
    public function waypoints(string $tripId): JsonResponse
    {
        $trip = TmsTrip::where('trip_id', $tripId)
            ->with(['driver', 'bookings.nurse', 'bookings.hospital'])
            ->firstOrFail();

        return response()->json([
            'waypoints'      => $trip->route_waypoints,
            'total_distance' => $trip->total_km ?? $trip->driver_distance_km,
            'trip_id'        => $trip->trip_id,
        ]);
    }
}
