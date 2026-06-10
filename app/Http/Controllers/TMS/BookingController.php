<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Http\Requests\TMS\BookingRequest;
use App\Jobs\RecalculateFareShareJob;
use App\Jobs\SendSmsNotificationJob;
use App\Models\TmsBooking;
use App\Models\TmsCluster;
use App\Models\TmsDriver;
use App\Models\TmsFareAllocation;
use App\Models\TmsNurse;
use App\Models\TmsOrganisation;
use App\Models\TmsHospital;
use App\Models\TmsTrip;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\AutoClusteringService;
use App\Services\FareCalculatorService;
use App\Services\OpenRouteService;
use App\Services\PoolingEngineService;
use App\Services\TripAssignmentService;
use App\Services\HospitalClusteringService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    public function __construct(
        private OpenRouteService      $maps,
        private FareCalculatorService $fares,
        private TripAssignmentService $trips,
        private AuditLogService       $audit,
        private AutoClusteringService $clustering,
        private PoolingEngineService  $pooling,
    ) {}

    // -----------------------------------------------------------------------
    // Step 1 — Booking form
    // -----------------------------------------------------------------------
    public function showForm(): \Illuminate\View\View
    {
        // Dynamically sync and group hospitals
        (new HospitalClusteringService())->syncHospitalsToClusters();

        $nurses        = TmsNurse::where('is_active', true)
                            ->with(['cluster', 'organisation'])
                            ->orderBy('full_name')
                            ->get();
        $hospitals     = TmsHospital::where('is_active', true)->with('cluster')->get();
        $drivers       = TmsDriver::where('is_active', true)->with('organisation')->get();
        $orgs          = TmsOrganisation::where('is_active', true)->get();
        $bookingAgents = User::all();

        return view('tms.book', compact('nurses', 'hospitals', 'drivers', 'orgs', 'bookingAgents'));
    }

    // -----------------------------------------------------------------------
    // AJAX — Validate & geocode addresses, return distance in km
    // -----------------------------------------------------------------------
    public function validateAddress(Request $request): JsonResponse
    {
        $request->validate([
            'pickup_address'  => 'required|string|min:5',
            'dropoff_address' => 'required|string|min:5',
        ]);

        $pickup  = $this->maps->validateAddress($request->pickup_address);
        $dropoff = $this->maps->validateAddress($request->dropoff_address);

        if (!$pickup || !$dropoff) {
            return response()->json(['error' => 'One or both addresses could not be validated.'], 422);
        }

        $km = $this->maps->getDistanceKm($request->pickup_address, $request->dropoff_address);

        if ($km === null) {
            return response()->json(['error' => 'Could not calculate distance between addresses.'], 422);
        }

        return response()->json([
            'pickup'      => $pickup,
            'dropoff'     => $dropoff,
            'distance_km' => $km,
        ]);
    }

    // -----------------------------------------------------------------------
    // AJAX — Search address suggestions via OpenRouteService autocomplete
    // -----------------------------------------------------------------------
    public function autocomplete(Request $request): JsonResponse
    {
        $request->validate([
            'text' => 'required|string|min:3',
        ]);

        $results = $this->maps->autocomplete($request->text);

        return response()->json($results);
    }

    // -----------------------------------------------------------------------
    // AJAX — Find nearby nurses based on pickup location
    // -----------------------------------------------------------------------
    public function nearbyNurses(Request $request): JsonResponse
    {
        $request->validate([
            'pickup_lat' => 'required|numeric',
            'pickup_lng' => 'required|numeric',
            'org_id'     => 'required|exists:tms_organisations,id',
            'cluster_id' => 'nullable|exists:tms_clusters,id',
            'radius_km'  => 'nullable|numeric|min:1|max:50',
        ]);

        $radius = (float) ($request->radius_km ?? config('tms.nurse_search_radius_km', 10));

        $query = TmsNurse::active()
            ->where('org_id', $request->org_id)
            ->nearby((float) $request->pickup_lat, (float) $request->pickup_lng, $radius)
            ->with('cluster');

        if ($request->cluster_id) {
            $query->where('cluster_id', $request->cluster_id);
        }

        $nurses = $query->get()->map(fn($n) => [
            'id'                    => $n->id,
            'full_name'             => $n->full_name,
            'employee_id'           => $n->employee_id,
            'phone'                 => $n->phone,
            'home_address'          => $n->home_address,
            'home_lat'              => $n->home_lat,
            'home_lng'              => $n->home_lng,
            'cluster'               => $n->cluster?->name,
            'distance_from_pickup_km' => $n->distance_from_pickup_km,
        ]);

        return response()->json([
            'nurses' => $nurses,
            'count'  => $nurses->count(),
            'radius_km' => $radius,
        ]);
    }

    public function autoCluster(Request $request): JsonResponse
    {
        $request->validate([
            'driver_id' => 'nullable|exists:tms_drivers,id',
            'org_id'    => 'required|exists:tms_organisations,id',
            'radius_km' => 'nullable|numeric|min:1|max:100',
        ]);

        $driver = $request->driver_id ? TmsDriver::find($request->driver_id) : null;
        $radius = (float) ($request->radius_km ?? 50.0);

        $clusters = $this->clustering->clusterNurses($driver, (int) $request->org_id, $radius);

        return response()->json([
            'clusters'        => $clusters,
            'driver_capacity' => $driver ? $driver->car_capacity : 4,
            'driver_base'     => $driver ? [
                'address' => $driver->base_address,
                'lat'     => $driver->base_lat,
                'lng'     => $driver->base_lng,
            ] : null,
        ]);
    }

    private function buildTemporaryTrip(
        TmsDriver $driver,
        TmsHospital $hospital,
        array $nurses,
        string $pickupAddress,
        ?float $pickupLat,
        ?float $pickupLng,
        ?array $nurseHospitalIds = null
    ): TmsTrip {
        $trip = new TmsTrip();
        $trip->setRelation('driver', $driver);

        $bookings = collect();
        $nurseModels = TmsNurse::whereIn('id', collect($nurses)->pluck('id'))->get()->keyBy('id');

        // Preload hospitals
        $hospIds = collect($nurses)->map(fn($n) => $nurseHospitalIds[$n['id']] ?? $hospital->id)->unique()->toArray();
        $hospitals = TmsHospital::whereIn('id', $hospIds)->get()->keyBy('id');

        foreach ($nurses as $nData) {
            $nurse = $nurseModels[$nData['id']] ?? null;
            $nurseDir = $nData['direction'] ?? 'inbound';

            $nurseHospitalId = $nurseHospitalIds[$nData['id']] ?? $hospital->id;
            $nurseHospital = $hospitals[$nurseHospitalId] ?? $hospital;

            if ($nurseDir === 'outbound') {
                $nursePickup = $nurseHospital->address;
                $nursePickupLat = $nurseHospital->lat;
                $nursePickupLng = $nurseHospital->lng;
                $nurseDropoff = $nurse?->home_address ?? $nurseHospital->address;
                $nurseDropoffLat = $nurse?->home_lat;
                $nurseDropoffLng = $nurse?->home_lng;
            } else {
                $nursePickup = $nurse?->home_address ?? $nurseHospital->address;
                $nursePickupLat = $nurse?->home_lat;
                $nursePickupLng = $nurse?->home_lng;
                $nurseDropoff = $nurseHospital->address;
                $nurseDropoffLat = $nurseHospital->lat;
                $nurseDropoffLng = $nurseHospital->lng;
            }

            $booking = new TmsBooking([
                'direction'       => $nurseDir,
                'pickup_address'  => $nursePickup,
                'pickup_lat'      => $nursePickupLat,
                'pickup_lng'      => $nursePickupLng,
                'dropoff_address' => $nurseDropoff,
                'dropoff_lat'     => $nurseDropoffLat,
                'dropoff_lng'     => $nurseDropoffLng,
                'status'          => 'confirmed',
                'hospital_id'     => $nurseHospital->id,
            ]);
            $booking->setRelation('nurse', $nurse);
            $booking->setRelation('hospital', $nurseHospital);

            $bookings->push($booking);
        }

        $trip->setRelation('bookings', $bookings);
        return $trip;
    }

    // -----------------------------------------------------------------------
    // AJAX — Live fare estimate with nurse count scenarios
    // -----------------------------------------------------------------------
    public function fareEstimate(Request $request): JsonResponse
    {
        $request->validate([
            'pickup_address'  => 'required|string',
            'pickup_lat'      => 'nullable|numeric',
            'pickup_lng'      => 'nullable|numeric',
            'hospital_id'     => 'required|exists:tms_hospitals,id',
            'hospital_ids'    => 'nullable|array',
            'hospital_ids.*'  => 'integer|exists:tms_hospitals,id',
            'driver_id'       => 'required|exists:tms_drivers,id',
            'org_id'          => 'nullable|exists:tms_organisations,id',
            'booking_agent_id'=> 'nullable|exists:users,id',
            'addons'          => 'nullable|numeric|min:0',
            'nurses'          => 'required|array|min:1',
            'nurses.*.id'     => 'required|exists:tms_nurses,id',
            'nurses.*.direction' => 'required|string|in:inbound,outbound,mixed',
        ]);

        $driver   = TmsDriver::findOrFail($request->driver_id);
        $org      = TmsOrganisation::find($request->org_id) ?? $driver->organisation ?? TmsOrganisation::first();
        $hospital = TmsHospital::findOrFail($request->hospital_id);

        $tempTrip = $this->buildTemporaryTrip(
            driver: $driver,
            hospital: $hospital,
            nurses: $request->nurses,
            pickupAddress: $request->pickup_address,
            pickupLat: $request->pickup_lat !== null ? (float) $request->pickup_lat : null,
            pickupLng: $request->pickup_lng !== null ? (float) $request->pickup_lng : null,
            nurseHospitalIds: $request->hospital_ids,
        );

        $optimizedDistance = $tempTrip->calculateTotalDistanceKm($this->maps);

        $scenarios = $this->fares->scenarios(
            driverDistanceKm: $optimizedDistance,
            waitingMinutes:   0,
            maxNurses:        $driver->car_capacity,
            org:              $org,
            addons:           (float) ($request->addons ?? 0),
        );

        return response()->json([
            'optimized_distance_km'  => $optimizedDistance,
            'waypoints'              => $tempTrip->route_waypoints,
            'scenarios'              => $scenarios,
            'driver_capacity'        => $driver->car_capacity,
            'vehicle_label'          => $driver->vehicle_label,
            'org_fuel_type'          => $org->fuel_adjustment_type,
            'org_fuel_value'         => $org->fuel_adjustment_value,
            'total_threshold_warning' => ($scenarios[count($request->nurses)]['threshold_exceeded'] ?? false),
        ]);
    }

    // -----------------------------------------------------------------------
    // AJAX — Auto-pool suggestions (PoolingEngine)
    // -----------------------------------------------------------------------
    public function autoPool(Request $request): JsonResponse
    {
        $request->validate([
            'driver_id' => 'required|exists:tms_drivers,id',
            'org_id'    => 'required|exists:tms_organisations,id',
            'direction' => 'nullable|string|in:inbound,outbound',
        ]);

        $driver    = TmsDriver::findOrFail($request->driver_id);
        $direction = $request->input('direction', 'inbound');

        $pools = $this->pooling->buildSuggestedPools(
            orgId:     (int) $request->org_id,
            driver:    $driver,
            direction: $direction,
        );

        return response()->json([
            'pools'           => $pools,
            'driver_capacity' => $driver->car_capacity,
            'driver_base'     => [
                'address' => $driver->base_address,
                'lat'     => $driver->base_lat,
                'lng'     => $driver->base_lng,
            ],
            'threshold_gbp'   => (float) config('tms.cost_threshold_gbp', 150.0),
        ]);
    }

    // -----------------------------------------------------------------------
    // Confirm booking — org books nurses onto a trip
    // -----------------------------------------------------------------------
    public function confirm(BookingRequest $request): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $validated = $request->validated();

        $driver  = TmsDriver::findOrFail($validated['driver_id']);
        $org     = TmsOrganisation::find($validated['org_id'] ?? null) ?? $driver->organisation ?? TmsOrganisation::first();
        $cluster = TmsCluster::findOrFail($validated['cluster_id']);
        $bookingAgentId = $validated['booking_agent_id'] ?? auth()->id();

        // nurse_ids is a JSON-encoded array of selected nurse IDs
        $nurseIds = $validated['nurse_ids'] ?? [];

        try {
            $bookings = DB::transaction(function () use ($validated, $org, $driver, $cluster, $nurseIds, $bookingAgentId) {

                // Determine direction
                $firstNurseId = reset($nurseIds);
                $firstNurseDir = $validated['directions'][$firstNurseId] ?? $validated['direction'] ?? 'inbound';
                $tripDirection = in_array($firstNurseDir, ['inbound', 'outbound']) ? $firstNurseDir : 'inbound';

                // 1. Find or create trip
                $trip = $this->trips->findOrCreateTrip(
                    cluster:     $cluster,
                    driver:      $driver,
                    org:         $org,
                    scheduledAt: Carbon::parse($validated['scheduled_at']),
                    direction:   $tripDirection,
                );

                $trip->update([
                    'direction'            => $tripDirection,
                    'pickup_zone_address'  => $validated['pickup_address'],
                    'pickup_zone_lat'      => $validated['pickup_lat'] ?? null,
                    'pickup_zone_lng'      => $validated['pickup_lng'] ?? null,
                    'dropoff_zone_address' => $validated['dropoff_address'],
                    'dropoff_zone_lat'     => $validated['dropoff_lat'] ?? null,
                    'dropoff_zone_lng'     => $validated['dropoff_lng'] ?? null,
                    'booking_agent_id'     => $bookingAgentId,
                    'org_id'               => $org?->id,
                ]);

                if (!$trip->hasCapacity()) {
                    throw new \RuntimeException('Trip is fully booked. Please select another cluster or driver.');
                }

                // 2. Set waiting minutes to zero for Phase 1
                $waitingMinutes = 0;

                // 3. Create one booking record per nurse
                $createdBookings = [];
                $nurses          = TmsNurse::whereIn('id', $nurseIds)->get()->keyBy('id');

                foreach ($nurseIds as $nurseId) {
                    $nurse = $nurses[$nurseId] ?? null;

                    // Determine individual nurse direction
                    $nurseDir = $validated['directions'][$nurseId] ?? $validated['direction'] ?? 'inbound';
                    $nurseTripId = TmsBooking::generateNurseTripId($nurseDir);

                    // Determine individual hospital for this nurse
                    $nurseHospitalId = $validated['hospital_ids'][$nurseId] ?? $validated['hospital_id'];
                    $nurseHospital = TmsHospital::find($nurseHospitalId) ?? TmsHospital::findOrFail($validated['hospital_id']);

                    if ($nurseDir === 'outbound') {
                        $nursePickup = $nurseHospital->address;
                        $nursePickupLat = $nurseHospital->lat;
                        $nursePickupLng = $nurseHospital->lng;
                        $nurseDropoff = $nurse?->home_address ?? $validated['dropoff_address'];
                        $nurseDropoffLat = $nurse?->home_lat ?? null;
                        $nurseDropoffLng = $nurse?->home_lng ?? null;
                    } else {
                        $nursePickup = $nurse?->home_address ?? $validated['pickup_address'];
                        $nursePickupLat = $nurse?->home_lat ?? null;
                        $nursePickupLng = $nurse?->home_lng ?? null;
                        $nurseDropoff = $nurseHospital->address;
                        $nurseDropoffLat = $nurseHospital->lat;
                        $nurseDropoffLng = $nurseHospital->lng;
                    }

                    // Nurse inherits the cluster from the hospital/facility requesting them
                    if ($nurse) {
                        $nurse->update([
                            'hospital_id' => $nurseHospitalId,
                            'cluster_id'  => $cluster->id
                        ]);
                    }

                    $nursePickupTime = isset($validated['pickup_times'][$nurseId])
                        ? \Carbon\Carbon::parse($validated['pickup_times'][$nurseId])
                        : \Carbon\Carbon::parse($validated['scheduled_at']);

                    $scheduledTime = \Carbon\Carbon::parse($validated['scheduled_at']);
                    $scheduledHour = $scheduledTime->hour;

                    // Match closest shift configuration by start_time hour
                    $shiftConfig = \App\Models\TmsShiftConfiguration::all()
                        ->filter(fn($sc) => !empty($sc->start_time))
                        ->sortBy(function ($sc) use ($scheduledHour) {
                            $sh = (int) explode(':', $sc->start_time)[0];
                            return abs($sh - $scheduledHour);
                        })
                        ->first();

                    $shiftDate = $scheduledTime->toDateString();
                    if ($shiftConfig) {
                        $startParts = explode(':', $shiftConfig->start_time);
                        $endParts = explode(':', $shiftConfig->end_time);

                        $shiftStart = $scheduledTime->copy()->setTime((int)$startParts[0], (int)$startParts[1], 0);
                        
                        // Handle overnight shift end
                        $shiftEnd = $scheduledTime->copy()->setTime((int)$endParts[0], (int)$endParts[1], 0);
                        if ($shiftEnd->lessThan($shiftStart)) {
                            $shiftEnd->addDay();
                        }
                    } else {
                        // Fallback: 8 hours starting at scheduled_at
                        $shiftStart = $scheduledTime->copy();
                        $shiftEnd = $shiftStart->copy()->addHours(8);
                    }

                    $booking = TmsBooking::create([
                        'booking_ref'       => TmsBooking::generateRef(),
                        'nurse_trip_id'     => $nurseTripId,
                        'direction'         => $nurseDir,
                        'trip_id'           => $trip->id,
                        'org_id'            => $org?->id,
                        'booking_agent_id'  => $bookingAgentId,
                        'nurse_id'          => $nurseId,
                        'hospital_id'       => $nurseHospitalId,
                        'pickup_address'    => $nursePickup,
                        'pickup_lat'        => $nursePickupLat,
                        'pickup_lng'        => $nursePickupLng,
                        'dropoff_address'   => $nurseDropoff,
                        'dropoff_lat'       => $nurseDropoffLat,
                        'dropoff_lng'       => $nurseDropoffLng,
                        'distance_km'       => 0.0, // calculated below
                        'waiting_minutes'   => $waitingMinutes,
                        'fare_share'        => 0.0, // calculated below
                        'status'            => 'confirmed',
                        'confirmed_at'      => now(),
                        'pickup_time'       => $nursePickupTime,
                        'role'              => $nurse?->role ?? 'Nurse',
                        'shift_date'        => $shiftDate,
                        'shift_start'       => $shiftStart,
                        'shift_end'         => $shiftEnd,
                    ]);

                    $createdBookings[] = $booking;
                }

                // 4. Calculate dynamic optimized route distance
                $optimizedDistance = $trip->calculateTotalDistanceKm($this->maps);

                $existingNurseCount = $trip->activeNurseCount();
                $totalNurses        = max(1, $existingNurseCount);
                $addonsVal          = (float) ($validated['addons'] ?? 0);
                $initialApprovedMiles = round($optimizedDistance * 0.621371, 2);
                $initialAddOns      = $addonsVal > 0 ? [['type' => 'addons', 'amount' => $addonsVal, 'applied_to' => 'both']] : [];

                $fareBreakdown = $this->fares->calculate(
                    driverDistanceKm:   $optimizedDistance,
                    waitingMinutes:     $waitingMinutes,
                    nurseCount:         $totalNurses,
                    org:                $org,
                    addons:             $addonsVal,
                    totalApprovedMiles: $initialApprovedMiles,
                    mileageRate:        0.4500,
                    addOnsArray:        $initialAddOns,
                    mileageCorrection:  0.00,
                    fuelSurcharge:      0.00,
                );

                // Update Trip
                $trip->update([
                    'driver_distance_km'   => $optimizedDistance,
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

                // 5. Update all bookings on this trip with final shares and optimized distance
                $trip->bookings()
                     ->whereIn('status', ['pending', 'confirmed'])
                     ->update([
                          'distance_km' => $optimizedDistance,
                          'fare_share'  => $fareBreakdown['per_nurse']
                     ]);

                // Calculate dynamic pickup times sequentially
                $trip->calculateDynamicPickupTimes();

                // 6. Upsert fare allocation record for this trip
                TmsFareAllocation::updateOrCreate(
                    ['trip_id' => $trip->id],
                    [
                        'driver_distance_km'    => $fareBreakdown['driver_distance_km'],
                        'mileage_rate_per_km'   => $fareBreakdown['mileage_rate_per_km'],
                        'base_fare'             => $fareBreakdown['base_fare'],
                        'waiting_minutes'       => $fareBreakdown['waiting_minutes'],
                        'waiting_charge'        => $fareBreakdown['waiting_charge'],
                        'addons'                => $fareBreakdown['addons'],
                        'fuel_adjustment_type'  => $fareBreakdown['fuel_adjustment_type'],
                        'fuel_adjustment_value' => $fareBreakdown['fuel_adjustment_value'],
                        'fuel_adjustment_amt'   => $fareBreakdown['fuel_adjustment_amt'],
                        'total_fare'            => $fareBreakdown['total_fare'],
                        'nurse_count'           => $totalNurses,
                        'per_nurse'             => $fareBreakdown['per_nurse'],
                        'org_wallet_contribution'=> $fareBreakdown['org_wallet_contribution'],
                        'calculated_at'         => now(),
                    ]
                );

                // Audit each new booking
                foreach ($createdBookings as $booking) {
                    $this->audit->log('booking', $booking->id, 'booking_confirmed', null, [
                        'booking_ref'   => $booking->booking_ref,
                        'nurse_trip_id' => $booking->nurse_trip_id,
                        'trip_id'       => $trip->trip_id,
                        'nurse_id'      => $booking->nurse_id,
                        'nurse_name'    => $booking->nurse?->full_name,
                        'fare_share'    => $fareBreakdown['per_nurse'],
                        'nurse_count'   => $totalNurses,
                    ]);
                }

                // 6. Detect and log manual cluster overrides
                if ($driver->base_lat !== null && $driver->base_lng !== null) {
                    $nBooked = count($nurseIds);
                    if ($nBooked > 0) {
                        $closestNurses = TmsNurse::active()
                            ->where('org_id', $org->id)
                            ->nearby($driver->base_lat, $driver->base_lng, 50.0)
                            ->limit($nBooked)
                            ->pluck('id')
                            ->toArray();

                        $sortedNurseIds = $nurseIds;
                        sort($sortedNurseIds);
                        sort($closestNurses);
                        $isOverride = ($sortedNurseIds !== $closestNurses);

                        if ($isOverride) {
                            $this->audit->log('trip', $trip->id, 'manual_cluster_override', null, [
                                'trip_id'               => $trip->trip_id,
                                'driver_id'             => $driver->id,
                                'selected_nurse_ids'    => $nurseIds,
                                'closest_suggested_ids' => $closestNurses,
                                'details'               => 'Organizer manually customized the nurse cluster assignments.',
                            ]);
                        }
                    }
                }

                return $createdBookings;
            });

            // 6. Queue SMS for each confirmed nurse
            foreach ($bookings as $booking) {
                dispatch(new SendSmsNotificationJob($booking->id));
            }

            $firstBooking = $bookings[0];
            $tripId       = $firstBooking->trip->trip_id;

            if ($request->wantsJson()) {
                return response()->json([
                    'success'      => true,
                    'trip_id'      => $firstBooking->nurse_trip_id,
                    'booking_refs' => collect($bookings)->pluck('booking_ref'),
                    'nurse_count'  => count($bookings),
                    'fare_share'   => $firstBooking->fare_share,
                    'redirect'     => route('tms.confirmation', $firstBooking->booking_ref),
                ]);
            }

            return redirect()->route('tms.confirmation', $firstBooking->booking_ref);

        } catch (\RuntimeException $e) {
            if ($request->wantsJson()) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
            return back()->withErrors(['booking' => $e->getMessage()]);
        }
    }

    // -----------------------------------------------------------------------
    // Confirmation page
    // -----------------------------------------------------------------------
    public function confirmation(string $ref): \Illuminate\View\View
    {
        $booking = TmsBooking::where('booking_ref', $ref)
            ->with(['trip.driver', 'trip.cluster', 'trip.fareAllocation', 'bookingAgent', 'nurse'])
            ->firstOrFail();

        // All bookings on the same trip (including cancelled ones to display status)
        $tripNurses = TmsBooking::where('trip_id', $booking->trip_id)
            ->with('nurse')
            ->get();

        $fareAllocation = $booking->trip->fareAllocation;

        return view('tms.confirmation', compact('booking', 'fareAllocation', 'tripNurses'));
    }

    /**
     * Cancel a booking and dynamically update/re-share remaining fares.
     */
    public function cancel(int $id): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $booking = TmsBooking::findOrFail($id);
        $tripId  = $booking->trip_id;

        if ($booking->status === 'cancelled') {
            if (request()->wantsJson()) {
                return response()->json(['error' => 'Booking is already cancelled.'], 422);
            }
            return back()->with('error', 'This booking is already cancelled.');
        }

        DB::transaction(function () use ($booking) {
            $oldStatus = $booking->status;
            $booking->update(['status' => 'cancelled']);

            $this->audit->log('booking', $booking->id, 'booking_cancelled', ['status' => $oldStatus], [
                'booking_ref' => $booking->booking_ref,
                'trip_id'     => $booking->trip_id,
                'nurse_id'    => $booking->nurse_id,
            ]);
        });

        // Recalculate fare share for remaining active bookings on the trip synchronously
        \App\Jobs\RecalculateFareShareJob::dispatchSync($tripId, 'cancellation');

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Booking cancelled successfully. Remaining fares have been re-shared.');
    }

    /**
     * Mark a booking as a no-show and dynamically update/re-share remaining fares.
     */
    public function noShow(int $id): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $booking = TmsBooking::findOrFail($id);
        $tripId  = $booking->trip_id;

        if ($booking->status === 'no_show') {
            if (request()->wantsJson()) {
                return response()->json(['error' => 'Booking is already marked as no-show.'], 422);
            }
            return back()->with('error', 'This booking is already marked as no-show.');
        }

        DB::transaction(function () use ($booking) {
            $oldStatus = $booking->status;
            $booking->update(['status' => 'no_show']);

            $this->audit->log('booking', $booking->id, 'booking_no_show', ['status' => $oldStatus], [
                'booking_ref' => $booking->booking_ref,
                'trip_id'     => $booking->trip_id,
                'nurse_id'    => $booking->nurse_id,
            ]);
        });

        // Recalculate fare share for remaining active bookings on the trip synchronously
        \App\Jobs\RecalculateFareShareJob::dispatchSync($tripId, 'no_show');

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Booking marked as no-show. Remaining fares have been re-shared.');
    }
}

