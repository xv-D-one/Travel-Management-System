@extends('tms.layout')

@section('title', 'Book Nurse Trip')

@push('head')
<style>
  /* Nurse selector two-panel layout */
  .nurse-selector-wrap {
    display: grid;
    grid-template-columns: 1fr 320px;
    gap: var(--sp-md);
    align-items: start;
  }
  @media (max-width: 900px) {
    .nurse-selector-wrap { grid-template-columns: 1fr; }
    .selected-panel { position: static !important; }
  }
  .nurse-list-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border-radius: var(--r-md);
    border: 1px solid transparent;
    cursor: pointer;
    transition: all 0.15s;
    user-select: none;
  }
  .nurse-list-item:hover {
    background: rgba(255,255,255,0.04);
    border-color: var(--tms-border);
  }
  .nurse-list-item.selected {
    background: rgba(51,153,255,0.08);
    border-color: rgba(51,153,255,0.35);
  }
  .nurse-avatar {
    width: 36px; height: 36px; border-radius: 50%;
    background: linear-gradient(135deg, var(--tms-accent), var(--tms-purple));
    color: #fff; font-weight: 700; font-size: 14px;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
  }
  .nurse-avatar.selected { background: linear-gradient(135deg, var(--tms-green), #0d8a5a); }
  .nurse-check-box {
    width: 20px; height: 20px; border-radius: 4px;
    border: 2px solid var(--tms-border);
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0; transition: all 0.15s;
    margin-left: auto;
  }
  .nurse-list-item.selected .nurse-check-box {
    background: var(--tms-accent); border-color: var(--tms-accent); color: #fff;
  }
  .group-header {
    padding: 6px 12px;
    font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em;
    color: var(--tms-text-dim); border-bottom: 1px solid var(--tms-border);
    margin-bottom: 4px;
  }
  .selected-chip {
    display: flex; align-items: center; gap: 6px;
    background: rgba(51,153,255,0.1);
    border: 1px solid rgba(51,153,255,0.25);
    border-radius: var(--r-full);
    padding: 4px 10px;
    font-size: var(--text-xs); font-weight: 600;
    color: var(--tms-accent);
  }
  .selected-chip button {
    background: none; border: none; cursor: pointer;
    color: var(--tms-text-dim); padding: 0; font-size: 14px; line-height: 1;
    display: flex; align-items: center;
  }
  .selected-chip button:hover { color: #ef4444; }

  /* Direction toggle */
  .dir-toggle {
    display: inline-flex; border-radius: var(--r-full);
    overflow: hidden; border: 1px solid var(--tms-border);
    font-size: 11px; font-weight: 600;
  }
  .dir-toggle label {
    padding: 4px 14px; cursor: pointer;
    background: transparent; color: var(--tms-text-dim);
    transition: all 0.15s;
  }
  .dir-toggle input[type="radio"] { display: none; }
  .dir-toggle input[type="radio"]:checked + label {
    background: var(--tms-accent); color: #fff;
  }
  .dir-inbound input[type="radio"]:checked + label { background: var(--tms-accent); }
  .dir-outbound input[type="radio"]:checked + label { background: #ff9800; }
</style>
@endpush

@section('content')

<div class="page-header">
  <h1>Book Nurse Trip</h1>
  <p>Select nurses, set each nurse's destination and direction, then assign drivers and confirm.</p>
</div>

{{-- Step Progress --}}
<div class="wizard-steps" id="wizard-steps" role="tablist" aria-label="Booking steps">
  <div class="step-item active" id="step-indicator-1" role="tab">
    <div class="step-circle">1</div>
    <span class="step-label">Select Nurses</span>
  </div>
  <div class="step-item" id="step-indicator-2" role="tab">
    <div class="step-circle">2</div>
    <span class="step-label">Hospitals & Direction</span>
  </div>
  <div class="step-item" id="step-indicator-3" role="tab">
    <div class="step-circle">3</div>
    <span class="step-label">Drivers &amp; Confirm</span>
  </div>
</div>

<form id="booking-form" novalidate>
@csrf

{{-- Hidden fields --}}
<input type="hidden" name="pickup_address"     id="pickup_address"     value="">
<input type="hidden" name="pickup_lat"         id="pickup_lat"         value="">
<input type="hidden" name="pickup_lng"         id="pickup_lng"         value="">
<input type="hidden" name="dropoff_address"    id="dropoff_address"    value="">
<input type="hidden" name="dropoff_lat"        id="dropoff_lat"        value="">
<input type="hidden" name="dropoff_lng"        id="dropoff_lng"        value="">
<input type="hidden" name="hospital_id"        id="hospital_id"        value="">
<input type="hidden" name="cluster_id"         id="cluster_id"         value="">
<input type="hidden" name="driver_id"          id="driver_id"          value="">
<input type="hidden" name="driver_distance_km" id="driver_distance_km" value="1.0">
<input type="hidden" name="waiting_minutes"    id="waiting_minutes"    value="0">
<input type="hidden" name="addons"             id="addons"             value="0">
<input type="hidden" name="nurse_ids"          id="nurse_ids_hidden"   value="">
<input type="hidden" name="direction"          id="direction"          value="inbound">

{{-- ════ STEP 1: Select Nurses ════ --}}
<div class="step-panel active glass-card" id="panel-1" style="padding:var(--sp-lg)" role="tabpanel">

  <h2 style="font-size:var(--text-lg);font-weight:600;margin-bottom:4px">Step 1 — Select Nurses &amp; Schedule</h2>
  <p style="font-size:var(--text-sm);color:var(--tms-text-dim);margin-bottom:var(--sp-lg)">
    Choose the booking agent, scheduled time, and tick nurses for this trip.
  </p>

  <div class="form-row" style="margin-bottom:var(--sp-md)">
    <div class="form-group" style="margin-bottom:0">
      <label class="form-label" for="booking_agent_id">Booking Agent</label>
      <select id="booking_agent_id" name="booking_agent_id" class="form-select" required>
        <option value="">— Select booking agent —</option>
        @foreach($bookingAgents as $agent)
          <option value="{{ $agent->id }}">{{ $agent->name }} ({{ $agent->email }})</option>
        @endforeach
      </select>
    </div>
    <div class="form-group" style="margin-bottom:0">
      <label class="form-label" for="scheduled_at">Driver Start Time</label>
      <input id="scheduled_at" name="scheduled_at" type="datetime-local" class="form-input"
             min="{{ now()->format('Y-m-d\TH:i') }}" required>
    </div>
  </div>
  

  <div style="margin-bottom:var(--sp-md)">
    <label class="form-label">Default Trip Direction</label>
    <div class="dir-toggle dir-inbound" style="border-color:rgba(51,153,255,0.3)">
      <input type="radio" name="trip_direction_default" id="dir-default-inbound" value="inbound" checked onchange="setDefaultDirection('inbound')">
      <label for="dir-default-inbound">↪ Inbound (Home → Hospital)</label>
      <input type="radio" name="trip_direction_default" id="dir-default-outbound" value="outbound" onchange="setDefaultDirection('outbound')">
      <label for="dir-default-outbound">↩ Outbound (Hospital → Home)</label>
    </div>
    <div style="font-size:10px;color:var(--tms-text-dim);margin-top:6px">You can override direction per nurse in Step 2.</div>
  </div>

  {{-- Two-panel nurse selector --}}
  <div class="nurse-selector-wrap">
    {{-- Left: searchable nurse list --}}
    <div>
      <div style="margin-bottom:var(--sp-sm);position:relative">
        <span style="position:absolute;left:10px;top:50%;transform:translateY(-50%);font-size:14px;color:var(--tms-text-dim)">🔍</span>
        <input id="nurse-search" type="text" class="form-input"
               style="padding-left:34px"
               placeholder="Search nurses by name or ID..."
               autocomplete="off" aria-label="Search nurses">
      </div>

      <div id="nurse-roster" style="max-height:420px;overflow-y:auto;border:1px solid var(--tms-border);border-radius:var(--r-md);background:rgba(255,255,255,0.01)">
        <div style="padding:var(--sp-xl);text-align:center;color:var(--tms-text-dim);font-size:var(--text-sm)">
          Please select a destination hospital above to see nearby nurses.
        </div>
      </div>
    </div>

    {{-- Right: selected nurses panel --}}
    <div id="selected-panel" style="position:sticky;top:20px">
      <div class="glass-card" style="padding:var(--sp-md)">
        <div style="font-size:var(--text-xs);font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--tms-text-muted);margin-bottom:var(--sp-sm)">
          Selected
          <span id="selected-count" style="color:var(--tms-accent);font-size:var(--text-base);font-weight:800;margin-left:4px">0</span>
        </div>
        <div id="selected-chips" style="display:flex;flex-direction:column;gap:6px;min-height:60px">
          <div id="chips-empty" style="font-size:var(--text-xs);color:var(--tms-text-dim);padding:8px 0">
            No nurses selected yet. Click names on the left.
          </div>
        </div>
      </div>
    </div>
  </div>

  <div style="display:flex;align-items:center;justify-content:flex-end;padding-top:var(--sp-md);border-top:1px solid var(--tms-border);margin-top:var(--sp-md)">
    <button type="button" id="btn-step1-next" class="btn btn-primary" disabled onclick="goToStep(2)">
      Next: Review Direction &amp; Timing &rarr;
    </button>
  </div>
</div>

{{-- ════ STEP 2: Hospitals + Direction per nurse ════ --}}
<div class="step-panel glass-card" id="panel-2" style="padding:var(--sp-lg)" role="tabpanel">

  <h2 style="font-size:var(--text-lg);font-weight:600;margin-bottom:4px">Step 2 — Destination &amp; Direction</h2>
  <p style="font-size:var(--text-sm);color:var(--tms-text-dim);margin-bottom:var(--sp-lg)">
    For each nurse select their destination hospital and set their trip direction individually.
    <strong style="color:var(--tms-accent)">Inbound</strong> = home→hospital, <strong style="color:#ff9800">Outbound</strong> = hospital→home.
  </p>

  <div id="nurse-hospital-rows" style="display:flex;flex-direction:column;gap:var(--sp-sm);margin-bottom:var(--sp-lg)"></div>

  <div style="display:flex;gap:var(--sp-sm);justify-content:space-between;margin-top:var(--sp-lg);padding-top:var(--sp-md);border-top:1px solid var(--tms-border)">
    <button type="button" class="btn btn-secondary" onclick="goToStep(1)">&larr; Back</button>
    <button type="button" id="btn-step2-next" class="btn btn-primary" disabled onclick="goToStep(3)">
      Next: Assign Drivers &rarr;
    </button>
  </div>
</div>

{{-- ════ STEP 3: Driver + Confirm ════ --}}
<div class="step-panel glass-card" id="panel-3" role="tabpanel">

  <div style="padding:var(--sp-lg) var(--sp-lg) var(--sp-md)">
    <h2 style="font-size:var(--text-lg);font-weight:600;margin-bottom:4px">Step 3 — Assign Drivers &amp; Confirm</h2>
    <p style="font-size:var(--text-sm);color:var(--tms-text-dim)">
      Assign a driver to each cluster group. The trip starts from the driver's home address.
    </p>
  </div>

  <div id="step3-zones-container" style="padding:0 var(--sp-lg) var(--sp-md)">
    <!-- Populated by JS -->
  </div>

  <div style="padding:0 var(--sp-lg) var(--sp-lg)">
    <div style="display:flex;gap:var(--sp-sm);justify-content:space-between;align-items:center;flex-wrap:wrap;border-top:1px solid var(--tms-border);padding-top:var(--sp-md)">
      <button type="button" class="btn btn-secondary" onclick="goToStep(2)">&larr; Back</button>
      <button type="button" id="btn-confirm" class="btn btn-success" onclick="submitBooking()" disabled>
        <span id="confirm-spinner" style="display:none" class="spinner"></span>
        Confirm Bookings
      </button>
    </div>
    <div id="booking-error" class="alert alert-error" style="display:none;margin-top:var(--sp-md)" role="alert"></div>
  </div>
</div>

</form>

{{-- Confirmation Modal --}}
<div class="modal-overlay" id="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="modal-trip-id">
  <div class="modal-box">
    <div class="modal-icon" aria-hidden="true">OK</div>
    <div class="modal-trip-id" id="modal-trip-id" style="display:none">NSG_TRIP0001</div>
    <div class="modal-ref" id="modal-booking-ref" style="display:none">BK-20240101-0001</div>
    <div style="font-size: var(--text-base); font-weight: 600; margin-bottom: var(--sp-md); text-align: center;">
      Trips Created Successfully!
    </div>
    <div class="modal-summary" style="max-height: 300px; overflow-y: auto; margin-bottom: var(--sp-md);"></div>
    <p style="font-size:var(--text-xs);color:var(--tms-text-muted);text-align:center;margin-bottom:var(--sp-md)">
      SMS confirmations queued for all booked nurses.
    </p>
    <a id="modal-view-btn" href="#" class="btn btn-primary" style="width:100%;justify-content:center">
      View First Confirmation &rarr;
    </a>
  </div>
</div>

@endsection

@push('scripts')
<script src="{{ asset('js/tms-booking.js') }}"></script>
<script>
const TMS = {
  validateUrl:     '{{ route('tms.validate-address') }}',
  autocompleteUrl: '{{ route('tms.address-autocomplete') }}',
  nearbyNursesUrl: '{{ route('tms.nearby-nurses') }}',
  autoClusterUrl:  '{{ route('tms.auto-cluster') }}',
  estimateUrl:     '{{ route('tms.fare-estimate') }}',
  confirmUrl:      '{{ route('tms.confirm') }}',
  csrfToken:       '{{ csrf_token() }}',

  nurses: {!! $nurses->keyBy('id')->map(fn($n) => [
    'id'          => $n->id,
    'name'        => $n->full_name,
    'employeeId'  => $n->employee_id,
    'phone'       => $n->phone,
    'homeAddress' => $n->home_address,
    'homeLat'     => $n->home_lat,
    'homeLng'     => $n->home_lng,
    'orgId'       => $n->org_id,
    'branch'      => $n->home_branch,
  ])->toJson() !!},

  hospitalsArray: {!! $hospitals->map(fn($h) => [
    'id'          => $h->id,
    'name'        => $h->name,
    'address'     => $h->address,
    'lat'         => $h->lat,
    'lng'         => $h->lng,
    'clusterId'   => $h->cluster_id,
    'clusterName' => $h->cluster?->name ?? '',
  ])->toJson() !!},

  driversArray: {!! $drivers->map(fn($d) => [
    'id'           => $d->id,
    'name'         => $d->full_name,
    'vehicleLabel' => $d->vehicle_label,
    'carCapacity'  => $d->car_capacity,
    'baseLat'      => $d->base_lat,
    'baseLng'      => $d->base_lng,
    'baseAddress'  => $d->base_address,
    'branch'       => $d->branch,
  ])->toJson() !!},
};
</script>
@endpush
