<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Models\TmsBooking;
use App\Models\TmsCluster;
use App\Models\TmsHospital;
use App\Models\TmsNurse;
use App\Models\TmsOrganisation;
use App\Models\TmsTrip;
use App\Services\AuditLogService;
use App\Services\OpenRouteService;
use Illuminate\Http\Request;

class NurseController extends Controller
{
    public function __construct(
        private AuditLogService  $audit,
        private OpenRouteService $maps,
    ) {}

    /**
     * Staff directory — decoupled from any booking context.
     * Optional: pass ?hospital_id=X to show distance from that hospital.
     */
    public function index(Request $request)
    {
        $query = TmsNurse::with(['cluster', 'organisation', 'hospital'])
            ->withCount('bookings')
            ->orderBy('full_name');

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('employee_id', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($clusterId = $request->get('cluster_id')) {
            $query->where('cluster_id', $clusterId);
        }

        if ($team = $request->get('booking_team')) {
            $query->where('booking_team', $team);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', (bool) $request->get('is_active'));
        } else {
            $query->where('is_active', true);
        }

        $nurses    = $query->paginate(25)->withQueryString();
        $clusters  = TmsCluster::active()->orderBy('name')->get();
        $teams     = TmsNurse::select('booking_team')->distinct()->pluck('booking_team')->filter()->sort()->values();
        $openTrips = TmsTrip::whereIn('status', ['pending', 'active'])
            ->with('cluster')
            ->orderByDesc('scheduled_at')
            ->limit(20)
            ->get();

        // Optional: distance from a given hospital (query param hospital_id)
        if ($hospitalId = $request->get('hospital_id')) {
            $hospital = TmsHospital::find($hospitalId);
            if ($hospital) {
                $nurses->each(function ($nurse) use ($hospital) {
                    if ($nurse->home_lat && $nurse->home_lng && $hospital->lat && $hospital->lng) {
                        $nurse->distance_from_unit = $this->calculateDistance(
                            (float) $nurse->home_lat, (float) $nurse->home_lng,
                            (float) $hospital->lat,   (float) $hospital->lng,
                        );
                    } else {
                        $nurse->distance_from_unit = null;
                    }
                });
            }
        }

        return view('tms.nurses.index', compact('nurses', 'clusters', 'teams', 'openTrips'));
    }

    /**
     * Show create nurse form.
     */
    public function create()
    {
        $clusters  = TmsCluster::active()->orderBy('name')->get();
        $hospitals = TmsHospital::where('is_active', true)->orderBy('name')->get();
        $orgs      = TmsOrganisation::where('is_active', true)->get();

        return view('tms.nurses.create', compact('clusters', 'hospitals', 'orgs'));
    }

    /**
     * Store a new nurse.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name'          => 'required|string|max:120',
            'employee_id'        => 'nullable|string|max:20',
            'phone'              => 'nullable|string|max:20',
            'whatsapp_number'    => 'nullable|string|max:20',
            'gender'             => 'required|string|in:Male,Female',
            'working_type'       => 'required|string|in:Part Time,Full Time',
            'max_hours_week'     => 'required|integer|min:0|max:168',
            'is_permanent'       => 'required|boolean',
            'ni_number'          => 'nullable|string|max:20',
            'first_vaccine_dose' => 'nullable|date',
            'second_vaccine_dose'=> 'nullable|date',
            'company_assigned'   => 'required|string|max:60',
            'home_type'          => 'nullable|string|max:60',
            'covid_pass'         => 'required|boolean',
            'username'           => 'nullable|string|max:60',
            'password_masked'    => 'nullable|string|max:60',
            'home_branch'        => 'nullable|string|max:60',
            'zone'               => 'nullable|string|max:60',
            'band'               => 'nullable|string|max:20',
            'tier'               => 'nullable|string|max:20',
            'payment_mode'       => 'nullable|string|max:20',
            'preferred_shift'    => 'required|string|max:40',
            'booking_team'       => 'required|string|max:40',
            'mode_of_transport'  => 'required|string|max:40',
            'home_address'       => 'required|string',
            'home_lat'           => 'nullable|numeric|between:-90,90',
            'home_lng'           => 'nullable|numeric|between:-180,180',
            'quick_notes'        => 'nullable|string',
            'onboarding_steps'   => 'nullable|string',
            'org_id'             => 'nullable|exists:tms_organisations,id',
            'cluster_id'         => 'nullable|exists:tms_clusters,id',
            'hospital_id'        => 'nullable|exists:tms_hospitals,id',
        ]);

        // Geocode home address if coords not provided
        if (empty($validated['home_lat']) || empty($validated['home_lng'])) {
            $geo = $this->maps->validateAddress($validated['home_address']);
            if ($geo) {
                $validated['home_lat']     = $geo['lat'];
                $validated['home_lng']     = $geo['lng'];
                $validated['home_address'] = $geo['formatted_address'] ?? $validated['home_address'];
            }
        }

        $validated['org_id']    = $validated['org_id'] ?? TmsOrganisation::first()?->id;
        $validated['is_active'] = true;

        $nurse = TmsNurse::create($validated);

        $this->audit->log('nurse', $nurse->id, 'nurse_created', null, [
            'full_name'   => $nurse->full_name,
            'employee_id' => $nurse->employee_id,
        ]);

        return redirect()->route('tms.nurses.index')->with('success', "Staff member {$nurse->full_name} added successfully.");
    }

    /**
     * Show edit form.
     */
    public function edit($id)
    {
        $nurse     = TmsNurse::findOrFail($id);
        $clusters  = TmsCluster::active()->orderBy('name')->get();
        $hospitals = TmsHospital::where('is_active', true)->orderBy('name')->get();
        $orgs      = TmsOrganisation::where('is_active', true)->get();

        return view('tms.nurses.edit', compact('nurse', 'clusters', 'hospitals', 'orgs'));
    }

    /**
     * Update nurse.
     */
    public function update(Request $request, $id)
    {
        $nurse = TmsNurse::findOrFail($id);

        $data = $request->all();
        // Convert empty strings to null for nullable / optional fields
        foreach (['first_vaccine_dose', 'second_vaccine_dose', 'home_lat', 'home_lng', 'org_id', 'cluster_id', 'hospital_id'] as $field) {
            if (isset($data[$field]) && $data[$field] === '') {
                $data[$field] = null;
            }
        }

        $validated = validator($data, [
            'full_name'          => 'sometimes|required|string|max:120',
            'phone'              => 'nullable|string|max:20',
            'whatsapp_number'    => 'nullable|string|max:20',
            'gender'             => 'sometimes|required|string|in:Male,Female',
            'working_type'       => 'sometimes|required|string|in:Part Time,Full Time',
            'max_hours_week'     => 'sometimes|required|integer|min:0|max:168',
            'is_permanent'       => 'sometimes|required|boolean',
            'ni_number'          => 'nullable|string|max:20',
            'first_vaccine_dose' => 'nullable|date',
            'second_vaccine_dose'=> 'nullable|date',
            'company_assigned'   => 'sometimes|required|string|max:60',
            'home_type'          => 'nullable|string|max:60',
            'covid_pass'         => 'sometimes|required|boolean',
            'username'           => 'nullable|string|max:60',
            'password_masked'    => 'nullable|string|max:60',
            'home_branch'        => 'nullable|string|max:60',
            'zone'               => 'nullable|string|max:60',
            'band'               => 'nullable|string|max:20',
            'tier'               => 'nullable|string|max:20',
            'payment_mode'       => 'nullable|string|max:20',
            'preferred_shift'    => 'sometimes|required|string|max:40',
            'booking_team'       => 'sometimes|required|string|max:40',
            'mode_of_transport'  => 'sometimes|required|string|max:40',
            'home_lat'           => 'nullable|numeric|between:-90,90',
            'home_lng'           => 'nullable|numeric|between:-180,180',
            'home_address'       => 'sometimes|required|string',
            'quick_notes'        => 'nullable|string',
            'onboarding_steps'   => 'nullable|string',
            'org_id'             => 'nullable|exists:tms_organisations,id',
            'cluster_id'         => 'nullable|exists:tms_clusters,id',
            'hospital_id'        => 'nullable|exists:tms_hospitals,id',
        ])->validate();

        $old = $nurse->toArray();
        $nurse->update($validated);
        $this->audit->log('nurse', $nurse->id, 'nurse_updated', $old, $nurse->toArray());

        return redirect()->route('tms.nurses.index')->with('success', 'Staff details updated successfully.');
    }

    /**
     * Soft-delete (deactivate) a nurse.
     */
    public function destroy($id)
    {
        $nurse = TmsNurse::findOrFail($id);
        $name  = $nurse->full_name;
        $old   = $nurse->toArray();

        $nurse->update(['is_active' => false]);

        $this->audit->log('nurse', $nurse->id, 'nurse_deactivated', $old, ['is_active' => false]);

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', "{$name} has been deactivated.");
    }

    // ─────────────────────────────────────────────────────────────────────
    // Shift assignment helpers
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Assign a nurse to a specific trip booking.
     * Expects: nurse_id, trip_id (optional, falls back to latest open booking)
     */
    public function assignShift(Request $request)
    {
        $request->validate([
            'nurse_id' => 'required|exists:tms_nurses,id',
            'trip_id'  => 'nullable|exists:tms_trips,id',
        ]);

        $nurse = TmsNurse::findOrFail($request->nurse_id);

        // Find booking to assign
        if ($request->trip_id) {
            $booking = TmsBooking::where('trip_id', $request->trip_id)
                ->where('nurse_id', null)
                ->first();
            if (!$booking) {
                // Create a booking slot for this nurse on the trip
                $trip = TmsTrip::findOrFail($request->trip_id);
                $booking = TmsBooking::create([
                    'booking_ref'    => TmsBooking::generateRef(),
                    'trip_id'        => $trip->id,
                    'org_id'         => $trip->org_id,
                    'nurse_id'       => $nurse->id,
                    'status'         => 'confirmed',
                    'confirmed_at'   => now(),
                    'pickup_address' => $nurse->home_address,
                    'pickup_lat'     => $nurse->home_lat,
                    'pickup_lng'     => $nurse->home_lng,
                    'dropoff_address'=> $trip->dropoff_zone_address ?? '',
                    'fare_share'     => 0,
                    'distance_km'    => 0,
                    'waiting_minutes'=> 0,
                ]);
            } else {
                $old = ['nurse_id' => $booking->nurse_id];
                $booking->update([
                    'nurse_id'       => $nurse->id,
                    'status'         => 'confirmed',
                    'confirmed_at'   => now(),
                    'pickup_address' => $nurse->home_address,
                    'pickup_lat'     => $nurse->home_lat,
                    'pickup_lng'     => $nurse->home_lng,
                ]);
                $this->audit->log('booking', $booking->id, 'booking_confirmed', $old, [
                    'nurse_id' => $nurse->id, 'nurse_name' => $nurse->full_name,
                ]);
            }
        } else {
            // Fallback: find the latest open booking for this nurse's cluster
            $booking = TmsBooking::whereIn('status', ['pending'])
                ->whereNull('nurse_id')
                ->latest()
                ->first();

            if (!$booking) {
                return back()->with('error', 'No open booking slots found. Please create a booking first.');
            }

            $old = ['nurse_id' => null];
            $booking->update([
                'nurse_id'       => $nurse->id,
                'status'         => 'confirmed',
                'confirmed_at'   => now(),
                'pickup_address' => $nurse->home_address,
                'pickup_lat'     => $nurse->home_lat,
                'pickup_lng'     => $nurse->home_lng,
            ]);
            $this->audit->log('booking', $booking->id, 'booking_confirmed', $old, [
                'nurse_id' => $nurse->id, 'nurse_name' => $nurse->full_name,
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'nurse_name' => $nurse->full_name]);
        }

        return back()->with('success', "Assigned {$nurse->full_name} to the trip.");
    }

    public function clearAssignment(Request $request)
    {
        $request->validate(['booking_ref' => 'required|exists:tms_bookings,booking_ref']);

        $booking    = TmsBooking::where('booking_ref', $request->booking_ref)->firstOrFail();
        $oldNurseId = $booking->nurse_id;
        $nurse      = TmsNurse::find($oldNurseId);

        $booking->update(['nurse_id' => null, 'status' => 'pending', 'confirmed_at' => null]);

        $this->audit->log('booking', $booking->id, 'booking_cancelled', ['nurse_id' => $oldNurseId], [
            'booking_ref' => $booking->booking_ref,
            'nurse_name'  => $nurse?->full_name,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Cleared shift assignment.');
    }

    public function saveStatus(Request $request)
    {
        $request->validate([
            'booking_ref' => 'required|exists:tms_bookings,booking_ref',
            'status'      => 'required|string|in:Potential,Assigned,Declined',
        ]);

        $booking   = TmsBooking::where('booking_ref', $request->booking_ref)->firstOrFail();
        $oldStatus = $booking->status;

        $dbStatus = match ($request->status) {
            'Potential' => 'pending',
            'Assigned'  => 'confirmed',
            'Declined'  => 'cancelled',
        };

        $booking->update([
            'status'       => $dbStatus,
            'confirmed_at' => $dbStatus === 'confirmed' ? now() : $booking->confirmed_at,
        ]);

        $this->audit->log('booking', $booking->id, 'status_updated', ['status' => $oldStatus], [
            'booking_ref' => $booking->booking_ref,
            'status'      => $dbStatus,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'status' => $request->status]);
        }

        return back()->with('success', "Shift status updated to {$request->status}.");
    }

    // ───────────────────────────────────────────────────────────
    private function calculateDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $R    = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a    = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return round($R * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
    }
}
