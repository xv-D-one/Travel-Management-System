@extends('tms.layout')
@section('title', $trip->trip_id . ' — Trip Detail')

@push('head')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<style>
@keyframes modalFadeIn {
  from { opacity: 0; transform: translateY(-20px); }
  to { opacity: 1; transform: translateY(0); }
}
.modal-overlay {
  display: flex;
  align-items: center;
  justify-content: center;
  transition: opacity 0.3s ease;
}
.modal-content {
  border-radius: 12px;
  overflow: hidden;
  animation: modalFadeIn 0.3s ease;
}
.btn-no-show {
  padding: 2px 8px;
  background: rgba(239, 68, 68, 0.1);
  color: rgb(239, 68, 68);
  border: 1px solid rgba(239, 68, 68, 0.3);
  border-radius: 4px;
  font-size: 11px;
  font-weight: bold;
  cursor: pointer;
  transition: all 0.2s;
}
.btn-no-show:hover {
  background: rgba(239, 68, 68, 0.2);
}
</style>
@endpush

@section('content')
@php
  $fareAlloc   = $trip->fareAllocation;
  $totalFare   = $fareAlloc?->total_fare ?? 0;
  $threshold   = config('tms.cost_threshold_gbp', 150.0);
  $pct         = $threshold > 0 ? min(100, round($totalFare / $threshold * 100)) : 0;
  $highCost    = $trip->high_cost;
  $statusClass = match($trip->status) {
    'pending'   => 'pending',
    'active'    => 'active',
    'completed' => 'completed',
    'cancelled' => 'cancelled',
    default     => 'draft',
  };
@endphp

{{-- Breadcrumb --}}
<nav class="breadcrumb" aria-label="Breadcrumb">
  <div class="breadcrumb-item"><a href="{{ route('tms.trips.index') }}">Trips</a></div>
  <span class="breadcrumb-sep">/</span>
  <div class="breadcrumb-current">{{ $trip->trip_id }}</div>
</nav>

{{-- Page Header + Action Bar --}}
<div class="page-header" style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem">
  <div>
    <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
      <h1 style="margin:0;font-size:1.5rem;font-weight:800;font-family:monospace;color:#1e293b">{{ $trip->trip_id }}</h1>
      <span class="status-chip {{ $statusClass }}">{{ ucfirst($trip->status) }}</span>
      @if($highCost)
        <span style="background:#fef3c7;color:#92400e;font-size:11px;font-weight:700;padding:3px 10px;border-radius:9999px;border:1px solid #fcd34d">⚠ High Cost</span>
      @endif
    </div>
    <p style="margin:6px 0 0;color:#64748b;font-size:13px">
      {{ ucfirst($trip->direction) }} ·
      {{ $trip->scheduled_at?->format('D d M Y, H:i') ?? 'No date set' }} ·
      {{ $trip->cluster?->name ?? 'No cluster' }}
    </p>
  </div>

  {{-- Action Bar --}}
  <div class="action-bar" id="trip-actions">
    @if(in_array($trip->status, ['pending','active']))
      <button onclick="tripComplete({{ $trip->id }})" class="btn btn-primary" id="btn-complete" style="background:#10b981;border-color:#10b981;font-size:13px">✓ Complete Trip</button>
      <button onclick="tripCancel({{ $trip->id }})"  class="btn btn-secondary" id="btn-cancel" style="background:#ef444420;color:#ef4444;border-color:#ef4444;font-size:13px">✕ Cancel Trip</button>
    @endif
    <button onclick="sendTripSms({{ $trip->id }})" class="btn btn-secondary" id="btn-sms" style="font-size:13px" title="Send SMS confirmation to all nurses on this trip">
      📱 Send SMS
    </button>
    <div id="sms-msg" style="font-size:12px;margin-left:4px"></div>
  </div>
</div>

{{-- KPI Row --}}
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem;margin-bottom:1.5rem">
  <div class="glass-card" style="padding:1rem;text-align:center">
    <div style="font-size:11px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px">Driver</div>
    <div style="font-size:1rem;font-weight:700;color:#1e293b">{{ $trip->driver?->full_name ?? '—' }}</div>
    <div style="font-size:11px;color:#94a3b8">{{ $trip->driver?->vehicle_label ?? '' }}</div>
  </div>
  <div class="glass-card" style="padding:1rem;text-align:center">
    <div style="font-size:11px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px">Nurses</div>
    <div style="font-size:1.4rem;font-weight:800;color:#4f46e5">{{ $activeBookings->count() }}</div>
  </div>
  <div class="glass-card" style="padding:1rem;text-align:center">
    <div style="font-size:11px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px">Total KM</div>
    <div style="font-size:1.4rem;font-weight:800;color:#1e293b">{{ number_format($trip->total_km ?? $trip->driver_distance_km, 1) }}<span style="font-size:13px;font-weight:400"> km</span></div>
  </div>
  <div class="glass-card" style="padding:1rem;text-align:center">
    <div style="font-size:11px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px">Duration</div>
    <div style="font-size:1.4rem;font-weight:800;color:#1e293b">
      @if($trip->trip_duration_formatted)
        {{ $trip->trip_duration_formatted }}
        <span style="font-size:12px;font-weight:400;color:#94a3b8">h</span>
      @else
        <span style="font-size:13px;color:#94a3b8">—</span>
      @endif
    </div>
  </div>
  <div class="glass-card" style="padding:1rem;text-align:center">
    <div style="font-size:11px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px">Total Fare</div>
    <div style="font-size:1.4rem;font-weight:800;color:{{ $highCost ? '#92400e' : '#10b981' }}">£{{ number_format($totalFare, 2) }}</div>
    <div style="font-size:11px;color:#94a3b8">vs £{{ $threshold }} cap</div>
  </div>
</div>

{{-- Cost threshold bar --}}
<div class="glass-card" style="padding:1rem 1.25rem;margin-bottom:1.5rem">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
    <span style="font-size:12px;font-weight:700;color:{{ $highCost ? '#92400e' : '#475569' }}">
      {{ $highCost ? "⚠ Trip exceeds £{$threshold} total cost threshold" : "✓ Trip within £{$threshold} cost threshold" }}
    </span>
    <span style="font-size:12px;font-weight:700;color:#475569">£{{ number_format($totalFare,2) }} / £{{ number_format($threshold, 2) }}</span>
  </div>
  <div style="height:8px;background:#e2e8f0;border-radius:4px;overflow:hidden">
    <div style="height:8px;background:{{ $highCost ? '#f59e0b' : '#10b981' }};border-radius:4px;width:{{ $pct }}%;transition:width .5s ease"></div>
  </div>
</div>

{{-- ── 2-Column Layout: Trip Summary + Nurse Details ── --}}
<div class="trip-detail-grid">

  {{-- LEFT: Trip Summary + Map + Timing --}}
  <div style="display:flex;flex-direction:column;gap:1.25rem">

    {{-- Trip Timing Card --}}
    <div class="glass-card" style="padding:1.25rem">
      <h2 style="font-size:14px;font-weight:700;margin:0 0 1rem;color:#475569;text-transform:uppercase;letter-spacing:.05em">Trip Timing</h2>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-bottom:1rem">
        <div>
          <div style="font-size:10px;color:#94a3b8;font-weight:700;text-transform:uppercase;margin-bottom:4px">Trip Start</div>
          <div style="font-size:14px;font-weight:700;color:#1e293b">
            {{ $trip->trip_start_time?->format('d M Y, H:i') ?? '—' }}
          </div>
        </div>
        <div>
          <div style="font-size:10px;color:#94a3b8;font-weight:700;text-transform:uppercase;margin-bottom:4px">Trip End</div>
          <div style="font-size:14px;font-weight:700;color:#1e293b">
            {{ $trip->trip_end_time?->format('d M Y, H:i') ?? '—' }}
          </div>
        </div>
        <div>
          <div style="font-size:10px;color:#94a3b8;font-weight:700;text-transform:uppercase;margin-bottom:4px">Duration</div>
          <div style="font-size:14px;font-weight:700;color:#4f46e5">
            {{ $trip->trip_duration_formatted ?? '—' }}
          </div>
        </div>
        <div>
          <div style="font-size:10px;color:#94a3b8;font-weight:700;text-transform:uppercase;margin-bottom:4px">Driver Departure Time</div>
          <div style="font-size:13px;font-weight:600;color:#475569">
            {{ $trip->scheduled_at?->format('H:i') ?? '—' }}
          </div>
        </div>
      </div>

      {{-- Inline timing edit (operator entry) --}}
      @if(in_array($trip->status, ['pending','active','completed']))
      <details style="margin-top:.5rem">
        <summary style="font-size:12px;color:#0288d1;cursor:pointer;font-weight:600;list-style:none">✏ Edit Timing</summary>
        <div style="margin-top:.75rem;display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
          <div class="timing-field">
            <label for="timing-start">Trip Start</label>
            <input type="datetime-local" id="timing-start"
                   value="{{ $trip->trip_start_time?->format('Y-m-d\TH:i') }}"
                   placeholder="Start time">
          </div>
          <div class="timing-field">
            <label for="timing-end">Trip End</label>
            <input type="datetime-local" id="timing-end"
                   value="{{ $trip->trip_end_time?->format('Y-m-d\TH:i') }}"
                   placeholder="End time">
          </div>
        </div>
        <button onclick="saveTiming({{ $trip->id }})" class="btn btn-primary" id="btn-save-timing" style="margin-top:.75rem;font-size:12px;padding:.4rem .9rem">
          Save Timing
        </button>
        <span id="timing-msg" style="font-size:12px;margin-left:.5rem"></span>
      </details>
      @endif
    </div>

    {{-- Route Map --}}
    <div class="glass-card" style="padding:1.25rem">
      <h2 style="font-size:14px;font-weight:700;margin:0 0 .75rem;color:#475569;text-transform:uppercase;letter-spacing:.05em">Route Map</h2>
      <div id="trip-map" style="height:280px;border-radius:8px;overflow:hidden;background:#e2e8f0"></div>
    </div>

    {{-- Fare Breakdown --}}
    @if($fareAlloc)
    <div class="glass-card" style="padding:1.25rem">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:.75rem">
        <h2 style="font-size:14px;font-weight:700;margin:0;color:#475569;text-transform:uppercase;letter-spacing:.05em">Fare Breakdown</h2>
        <button onclick="openFareModal()" class="btn btn-secondary" style="font-size:12px; padding:4px 10px; display:flex; align-items:center; gap:4px">
          ⚙ Adjust Fare
        </button>
      </div>

      @if(config('tms.fare_fix_v1'))
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:.65rem;font-size:12px;margin-bottom:1rem">
          <div style="padding:.65rem;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0">
            <div style="font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase;margin-bottom:4px">Approved Miles</div>
            <div style="font-size:1rem;font-weight:700;color:#1e293b">{{ number_format($trip->total_approved_miles ?? 0.00, 2) }} mi</div>
          </div>
          <div style="padding:.65rem;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0">
            <div style="font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase;margin-bottom:4px">Mileage Rate</div>
            <div style="font-size:1rem;font-weight:700;color:#1e293b">£{{ number_format($trip->mileage_rate ?? 0.4500, 4) }}/mi</div>
          </div>
          <div style="padding:.65rem;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0">
            <div style="font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase;margin-bottom:4px">Base Pay</div>
            <div style="font-size:1rem;font-weight:700;color:#1e293b">£{{ number_format($fareAlloc->base_fare ?? 0.00, 2) }}</div>
          </div>
          <div style="padding:.65rem;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0">
            <div style="font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase;margin-bottom:4px">Waiting Pay</div>
            <div style="font-size:1rem;font-weight:700;color:#1e293b">£{{ number_format($fareAlloc->waiting_charge ?? 0.00, 2) }}<span style="font-size:10px;color:#94a3b8;font-weight:400"> ({{ $trip->waiting_minutes ?? 0 }}m)</span></div>
          </div>
          <div style="padding:.65rem;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0">
            <div style="font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase;margin-bottom:4px">Correction</div>
            <div style="font-size:1rem;font-weight:700;color:{{ ($trip->mileage_correction ?? 0.00) < 0 ? '#ef4444' : '#1e293b' }}">£{{ number_format($trip->mileage_correction ?? 0.00, 2) }}</div>
          </div>
          <div style="padding:.65rem;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0">
            <div style="font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase;margin-bottom:4px">Fuel Surcharge</div>
            <div style="font-size:1rem;font-weight:700;color:#1e293b">£{{ number_format($trip->fuel_surcharge ?? 0.00, 2) }}</div>
          </div>
        </div>

        @if(!empty($trip->add_ons))
          <div style="margin-bottom:1rem; border-top: 1px dashed #e2e8f0; padding-top: 0.75rem">
            <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;margin-bottom:0.5rem">Itemised Add-ons</div>
            <div style="display:flex; flex-direction:column; gap:0.4rem">
              @foreach($trip->add_ons as $ao)
                <div style="display:flex; justify-content:space-between; align-items:center; background:#f8fafc; padding:0.5rem 0.75rem; border-radius:6px; border:1px solid #f1f5f9; font-size:12px">
                  <span style="font-weight:600; color:#475569">{{ $ao['type'] }}</span>
                  <div style="display:flex; gap:0.75rem; align-items:center">
                    <span style="font-size:10px; padding:1px 6px; border-radius:4px; background:#e0e7ff; color:#4f46e5; font-weight:600; text-transform:uppercase">Applies to: {{ str_replace('_', ' ', $ao['applied_to']) }}</span>
                    <span style="font-weight:700; color:#1e293b">£{{ number_format($ao['amount'], 2) }}</span>
                  </div>
                </div>
              @endforeach
            </div>
          </div>
        @endif

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(120px, 1fr)); gap:0.75rem; border-top:1px solid #e2e8f0; padding-top:1rem">
          <div style="padding:0.75rem; background:#eff6ff; border-radius:8px; border:1px solid #bfdbfe; text-align:center">
            <div style="font-size:10px; color:#1d4ed8; font-weight:700; text-transform:uppercase; margin-bottom:4px">Driver Pay</div>
            <div style="font-size:1.25rem; font-weight:800; color:#1e40af" id="display-driver-pay">£{{ number_format($trip->driver_pay ?? 0.00, 2) }}</div>
          </div>
          <div style="padding:0.75rem; background:#fef3c7; border-radius:8px; border:1px solid #fde68a; text-align:center">
            <div style="font-size:10px; color:#b45309; font-weight:700; text-transform:uppercase; margin-bottom:4px">Cost Pool</div>
            <div style="font-size:1.25rem; font-weight:800; color:#92400e" id="display-cost-pool">£{{ number_format($trip->cost_pool ?? 0.00, 2) }}</div>
          </div>
          <div style="padding:0.75rem; background:#f0fdf4; border-radius:8px; border:1px solid #bbf7d0; text-align:center">
            <div style="font-size:10px; color:#15803d; font-weight:700; text-transform:uppercase; margin-bottom:4px">Per-Nurse Share</div>
            <div style="font-size:1.25rem; font-weight:800; color:#166534" id="display-per-nurse-share">£{{ number_format($trip->per_passenger_share ?? 0.00, 2) }}</div>
          </div>
          @if(($trip->org_wallet_contribution ?? 0.00) > 0)
          <div style="padding:0.75rem; background:#fdf2f8; border-radius:8px; border:1px solid #fbcfe8; text-align:center" id="box-org-wallet">
            <div style="font-size:10px; color:#db2777; font-weight:700; text-transform:uppercase; margin-bottom:4px">Org Wallet Paid</div>
            <div style="font-size:1.25rem; font-weight:800; color:#9d174d" id="display-org-wallet">£{{ number_format($trip->org_wallet_contribution, 2) }}</div>
          </div>
          @endif
        </div>
      @else
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:.65rem;font-size:12px">
          @foreach([
            ['Base Fare', '£'.number_format($fareAlloc->base_fare,2)],
            ['Distance', number_format($fareAlloc->driver_distance_km,1).' km'],
            ['Rate', '£'.number_format($fareAlloc->mileage_rate_per_km,3).'/km'],
            ['Fuel Adj.', '£'.number_format($fareAlloc->fuel_adjustment_amt,2)],
            ['Waiting', '£'.number_format($fareAlloc->waiting_charge,2)],
            ['Add-ons', '£'.number_format($fareAlloc->addons,2)],
            ['Total', '£'.number_format($fareAlloc->total_fare,2)],
            ['Per Nurse', '£'.number_format($fareAlloc->per_nurse,2)],
          ] as [$label, $val])
          <div style="padding:.65rem;background:{{ $loop->last ? '#f0fdf4' : '#f8fafc' }};border-radius:8px;border:1px solid {{ $loop->last ? '#bbf7d0' : '#e2e8f0' }}">
            <div style="font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase;margin-bottom:4px">{{ $label }}</div>
            <div style="font-size:1rem;font-weight:700;color:{{ $loop->last ? '#10b981' : '#1e293b' }}">{{ $val }}</div>
          </div>
          @endforeach
        </div>
      @endif
    </div>
    @endif

    {{-- Reassign Driver --}}
    @if(in_array($trip->status, ['pending','active']))
    <div class="glass-card" style="padding:1.25rem">
      <h2 style="font-size:14px;font-weight:700;margin:0 0 .75rem;color:#475569;text-transform:uppercase;letter-spacing:.05em">Reassign Driver</h2>
      <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
        <select id="reassign-driver-select" class="form-select" style="flex:1;min-width:200px;font-size:13px">
          <option value="">— Select new driver —</option>
          @foreach(\App\Models\TmsDriver::where('is_active',true)->orderBy('full_name')->get() as $d)
            <option value="{{ $d->id }}" @selected($d->id === $trip->driver_id)>{{ $d->full_name }} ({{ $d->vehicle_label }}, {{ $d->car_capacity }} seats)</option>
          @endforeach
        </select>
        <button onclick="reassignDriver({{ $trip->id }})" class="btn btn-primary" id="btn-reassign" style="font-size:13px">Reassign</button>
      </div>
      <div id="reassign-msg" style="margin-top:.5rem;font-size:13px"></div>
    </div>
    @endif

  </div>

  {{-- RIGHT: Nurse Bookings + Per-nurse KM --}}
  <div style="display:flex;flex-direction:column;gap:1.25rem">

    {{-- Per-nurse KM + Shift Details --}}
    <div class="glass-card" style="padding:1.25rem">
      <h2 style="font-size:14px;font-weight:700;margin:0 0 .75rem;color:#475569;text-transform:uppercase;letter-spacing:.05em">
        Nurse Details & KM ({{ $activeBookings->count() }})
      </h2>

      @if(!empty($perPassengerKm))
        @foreach($perPassengerKm as $pax)
          <div class="nurse-km-card">
            <div class="nurse-km-avatar">{{ substr($pax['staff_name'] ?? '?', 0, 1) }}</div>
            <div style="flex:1;min-width:0">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;flex-wrap:wrap">
                <div>
                  <div style="font-weight:700;font-size:13px;color:#1e293b">{{ $pax['staff_name'] ?? '—' }}</div>
                  <div style="font-size:11px;color:#64748b;margin-top:1px">{{ $pax['role'] ?? '—' }}</div>
                </div>
                <span class="nurse-km-badge">{{ number_format($pax['km'] ?? 0, 1) }} km</span>
              </div>
              <div style="margin-top:.5rem;display:grid;grid-template-columns:1fr 1fr;gap:.25rem;font-size:11px;color:#64748b">
                <div><span style="font-weight:600;color:#94a3b8;font-size:10px;text-transform:uppercase">Pickup</span><br>{{ $pax['pickup_point'] ?? '—' }}</div>
                <div><span style="font-weight:600;color:#94a3b8;font-size:10px;text-transform:uppercase">Drop</span><br>{{ $pax['drop_point'] ?? '—' }}</div>
                @if(!empty($pax['shift_start']))
                <div><span style="font-weight:600;color:#94a3b8;font-size:10px;text-transform:uppercase">Shift Start</span><br>{{ $pax['shift_start'] }}</div>
                @endif
                @if(!empty($pax['shift_end']))
                <div><span style="font-weight:600;color:#94a3b8;font-size:10px;text-transform:uppercase">Shift End</span><br>{{ $pax['shift_end'] }}</div>
                @endif
              </div>
            </div>
          </div>
        @endforeach
        @php $totalPassKm = collect($perPassengerKm)->sum('km'); @endphp
        <div style="margin-top:.5rem;padding:.5rem .75rem;background:#f0f9ff;border-radius:var(--r-sm);font-size:12px;color:#0369a1;font-weight:600;display:flex;justify-content:space-between">
          <span>Total per-nurse KM</span>
          <span>{{ number_format($totalPassKm, 1) }} km</span>
        </div>
      @else
        <p style="color:#94a3b8;font-size:13px;text-align:center;padding:1rem">Per-nurse KM will appear after bookings are confirmed.</p>
      @endif
    </div>

    {{-- Nurse Bookings Table --}}
    <div class="glass-card" style="padding:1.25rem">
      <h2 style="font-size:14px;font-weight:700;margin:0 0 .75rem;color:#475569;text-transform:uppercase;letter-spacing:.05em">Nurse Bookings</h2>
      <div class="tms-table-wrapper">
        <table class="tms-table-sticky tms-table-full" style="border-collapse:collapse;font-size:12px">
          <thead>
            <tr style="border-bottom:1px solid #e2e8f0">
              <th style="padding:.5rem .75rem;text-align:left;color:#94a3b8;font-weight:600;text-transform:uppercase;font-size:10px;min-width:110px">Nurse</th>
              <th style="padding:.5rem .75rem;text-align:left;color:#94a3b8;font-weight:600;text-transform:uppercase;font-size:10px;min-width:60px">Role</th>
              <th style="padding:.5rem .75rem;text-align:left;color:#94a3b8;font-weight:600;text-transform:uppercase;font-size:10px;min-width:70px">Shift</th>
              <th style="padding:.5rem .75rem;text-align:left;color:#94a3b8;font-weight:600;text-transform:uppercase;font-size:10px;min-width:80px">Pickup Time</th>
              <th style="padding:.5rem .75rem;text-align:left;color:#94a3b8;font-weight:600;text-transform:uppercase;font-size:10px;min-width:60px">Dir</th>
              <th style="padding:.5rem .75rem;text-align:left;color:#94a3b8;font-weight:600;text-transform:uppercase;font-size:10px;min-width:80px">Hospital</th>
              <th style="padding:.5rem .75rem;text-align:right;color:#94a3b8;font-weight:600;text-transform:uppercase;font-size:10px;min-width:70px">Fare</th>
              <th style="padding:.5rem .75rem;text-align:left;color:#94a3b8;font-weight:600;text-transform:uppercase;font-size:10px;min-width:70px">Status</th>
              <th style="padding:.5rem .75rem;text-align:center;color:#94a3b8;font-weight:600;text-transform:uppercase;font-size:10px;min-width:90px">Actions</th>
            </tr>
          </thead>
          <tbody>
            @foreach($trip->bookings as $b)
            @php $sc = match($b->status){ 'confirmed'=>'#10b981','pending'=>'#f59e0b','cancelled'=>'#ef4444','no_show'=>'#64748b',default=>'#94a3b8' }; @endphp
            <tr style="border-bottom:1px solid #f8fafc">
              <td style="padding:.5rem .75rem;font-weight:600;color:#1e293b">{{ $b->nurse?->full_name ?? '—' }}</td>
              <td style="padding:.5rem .75rem;color:#64748b;font-size:11px">{{ $b->role ?? $b->nurse?->role ?? '—' }}</td>
              <td style="padding:.5rem .75rem;color:#64748b;font-size:11px;white-space:nowrap">{{ $b->shift_window ?? '—' }}</td>
              <td style="padding:.5rem .75rem;color:#64748b;font-size:11px;white-space:nowrap">{{ $b->pickup_time?->format('H:i') ?? '—' }}</td>
              <td style="padding:.5rem .75rem;color:#64748b;text-transform:capitalize">{{ $b->direction }}</td>
              <td style="padding:.5rem .75rem;color:#64748b">{{ $b->hospital?->name ?? '—' }}</td>
              <td style="padding:.5rem .75rem;text-align:right;font-weight:700;color:#4f46e5">£{{ number_format($b->fare_share, 2) }}</td>
              <td style="padding:.5rem .75rem">
                <span style="font-size:10px;padding:2px 7px;border-radius:9999px;background:{{ $sc }}20;color:{{ $sc }};font-weight:700">{{ ucfirst($b->status === 'no_show' ? 'no show' : $b->status) }}</span>
              </td>
              <td style="padding:.5rem .75rem;text-align:center">
                @if(in_array($b->status, ['pending', 'confirmed']))
                  <button onclick="markNoShow({{ $b->id }}, '{{ $b->nurse?->full_name ?? 'Nurse' }}')" class="btn-no-show">
                    ✕ No Show
                  </button>
                @else
                  <span style="color:#94a3b8; font-size:11px">—</span>
                @endif
              </td>
            </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>

  </div>
</div>

{{-- Cluster Board Panel --}}
<div class="glass-card" style="padding:1.25rem;margin-top:1.25rem">
  <details open>
    <summary style="cursor:pointer;display:flex;align-items:center;gap:.5rem;font-size:14px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.05em;list-style:none;user-select:none">
      <span>&#9654;</span> Cluster Board &mdash; {{ $trip->trip_id }}
      <span style="font-size:11px;font-weight:500;text-transform:none;letter-spacing:0;color:#94a3b8;margin-left:auto">Nurses grouped by hospital cluster</span>
    </summary>

    @php
      $clusterGroups = $trip->bookings->where('status','!=','cancelled')->groupBy(function($b) {
        return $b->nurse?->cluster?->name ?? 'Unassigned';
      });
    @endphp

    <div style="margin-top:1rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.75rem">
      @forelse($clusterGroups as $clusterName => $bookings)
        <div style="background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.08);border-radius:8px;padding:1rem">
          <div style="font-weight:700;font-size:12px;color:#3399ff;text-transform:uppercase;letter-spacing:.05em;margin-bottom:.5rem">
            {{ $clusterName }}
            <span style="float:right;background:rgba(51,153,255,0.12);color:#3399ff;border-radius:999px;padding:1px 8px;font-size:10px;font-weight:600">{{ $bookings->count() }}</span>
          </div>
          @foreach($bookings as $b)
            @php $dir = $b->direction ?? 'inbound'; @endphp
            <div style="display:flex;align-items:center;justify-content:space-between;padding:5px 0;border-bottom:1px solid rgba(255,255,255,0.04)">
              <div>
                <span style="font-size:12px;font-weight:600;color:#e2e8f0">{{ $b->nurse?->full_name ?? '?' }}</span>
                @if($b->pickup_time)
                  <div style="font-size:10px;color:#94a3b8;margin-top:1px">{{ \Carbon\Carbon::parse($b->pickup_time)->format('H:i') }}</div>
                @endif
              </div>
              <span style="font-size:9px;font-weight:700;padding:2px 6px;border-radius:999px;background:{{ $dir === 'outbound' ? 'rgba(255,152,0,0.2)' : 'rgba(51,153,255,0.15)' }};color:{{ $dir === 'outbound' ? '#ff9800' : '#3399ff' }}">
                {{ $dir === 'outbound' ? '&#8617; OUT' : '&#8618; IN' }}
              </span>
            </div>
          @endforeach
        </div>
      @empty
        <div style="color:#94a3b8;font-size:13px;padding:1rem;grid-column:1/-1;text-align:center">No confirmed bookings yet.</div>
      @endforelse
    </div>
  </details>
</div>

{{-- Edit Fare Modal --}}
<div id="edit-fare-modal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(15, 23, 42, 0.6); z-index:9999; justify-content:center; align-items:center; backdrop-filter:blur(4px); transition: opacity 0.3s ease;">
  <div class="modal-content glass-card" style="background:#fff; width:100%; max-width:600px; border-radius:12px; box-shadow:0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04); overflow:hidden; display:flex; flex-direction:column;">
    <!-- Header -->
    <div style="padding:1.25rem 1.5rem; background:#f8fafc; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center">
      <h3 style="margin:0; font-size:16px; font-weight:700; color:#1e293b; display:flex; align-items:center; gap:0.5rem">
        <span>⚙</span> Adjust Trip Fare & Add-ons
      </h3>
      <button onclick="closeFareModal()" style="background:none; border:none; font-size:1.5rem; color:#64748b; cursor:pointer; line-height:1; padding:0">&times;</button>
    </div>
    
    <!-- Body -->
    <form id="edit-fare-form" onsubmit="submitFareForm(event)" style="margin:0; display:flex; flex-direction:column;">
      <div style="padding:1.5rem; max-height:60vh; overflow-y:auto; display:flex; flex-direction:column; gap:1.25rem">
        
        <!-- Base Calculations Row -->
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem">
          <div>
            <label style="display:block; font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:0.35rem">Approved Miles</label>
            <input type="number" step="0.01" name="total_approved_miles" id="form-approved-miles" class="form-control" style="width:100%; padding:0.6rem; border:1px solid #cbd5e1; border-radius:6px; font-size:13px" required>
          </div>
          <div>
            <label style="display:block; font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:0.35rem">Mileage Rate (£/mile)</label>
            <input type="number" step="0.0001" name="mileage_rate" id="form-mileage-rate" class="form-control" style="width:100%; padding:0.6rem; border:1px solid #cbd5e1; border-radius:6px; font-size:13px" required>
          </div>
        </div>

        <!-- Waiting Minutes & Correction & Fuel Surcharge -->
        <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:1rem">
          <div>
            <label style="display:block; font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:0.35rem">Waiting Minutes</label>
            <input type="number" name="waiting_minutes" id="form-waiting-minutes" class="form-control" style="width:100%; padding:0.6rem; border:1px solid #cbd5e1; border-radius:6px; font-size:13px" required>
          </div>
          <div>
            <label style="display:block; font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:0.35rem">Mileage Correction (£)</label>
            <input type="number" step="0.01" name="mileage_correction" id="form-mileage-correction" class="form-control" style="width:100%; padding:0.6rem; border:1px solid #cbd5e1; border-radius:6px; font-size:13px" required>
          </div>
          <div>
            <label style="display:block; font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:0.35rem">Fuel Surcharge (£)</label>
            <input type="number" step="0.01" name="fuel_surcharge" id="form-fuel-surcharge" class="form-control" style="width:100%; padding:0.6rem; border:1px solid #cbd5e1; border-radius:6px; font-size:13px" required>
          </div>
        </div>

        <!-- Add-ons Section -->
        <div>
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.5rem">
            <label style="display:block; font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b">Itemised Add-ons</label>
            <button type="button" onclick="addAddonRow()" style="background:#4f46e5; color:#fff; border:none; padding:3px 10px; border-radius:4px; font-size:11px; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:3px">
              <span>+</span> Add Add-on
            </button>
          </div>
          <div id="addon-rows-container" style="display:flex; flex-direction:column; gap:0.5rem">
            <!-- Dynamic rows will go here -->
          </div>
        </div>

        <!-- Reason -->
        <div>
          <label style="display:block; font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:0.35rem">Reason for Change</label>
          <input type="text" name="reason" id="form-reason" placeholder="e.g. Approved route detour" class="form-control" style="width:100%; padding:0.6rem; border:1px solid #cbd5e1; border-radius:6px; font-size:13px">
        </div>

      </div>

      <!-- Footer -->
      <div style="padding:1rem 1.5rem; background:#f8fafc; border-top:1px solid #e2e8f0; display:flex; justify-content:flex-end; gap:0.75rem">
        <button type="button" onclick="closeFareModal()" class="btn btn-secondary" style="font-size:13px">Cancel</button>
        <button type="submit" class="btn btn-primary" style="font-size:13px; background:#4f46e5; border-color:#4f46e5">Save & Re-calculate</button>
      </div>
    </form>
  </div>
</div>

@endsection

@push('scripts')
<script>
const waypointsData = {!! json_encode($waypoints) !!};
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

// ── Route Map ──────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  if (!waypointsData.length) return;
  const validWps = waypointsData.filter(w => w.lat != null && w.lng != null);
  if (!validWps.length) return;

  const map = L.map('trip-map');
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap contributors'
  }).addTo(map);

  const typeIcon = (type) => {
    const colors = { start:'#10b981', end:'#10b981', pickup:'#3b82f6', dropoff:'#8b5cf6', hospital:'#ef4444' };
    const labels = { start:'🏠', end:'🏠', pickup:'👤', dropoff:'👤', hospital:'🏥' };
    const c = colors[type] || '#94a3b8';
    return L.divIcon({
      html: `<div style="width:32px;height:32px;background:${c};border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:14px;border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,.3)">${labels[type]||'📍'}</div>`,
      className:'', iconSize:[32,32], iconAnchor:[16,16]
    });
  };

  const bounds = [];
  const latlngs = [];
  validWps.forEach(wp => {
    const ll = [wp.lat, wp.lng];
    bounds.push(ll); latlngs.push(ll);
    L.marker(ll, { icon: typeIcon(wp.type) })
      .addTo(map)
      .bindPopup(`<b>${wp.name}</b><br><small>${wp.action}</small><br><small style="color:#64748b">${wp.address||''}</small>`);
  });

  if (latlngs.length > 1) {
    L.polyline(latlngs, { color:'#4f46e5', weight:3, opacity:.75, dashArray:'6 4' }).addTo(map);
  }
  map.fitBounds(bounds, { padding:[20,20] });
});

// ── Trip Actions ───────────────────────────────────────────────────────────
async function tripComplete(id) {
  if (!confirm('Mark this trip as completed?')) return;
  const res = await fetch(`/tms/trips/${id}/complete`, {
    method:'POST', headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'}
  });
  const d = await res.json();
  if (d.success) location.reload(); else alert(d.error);
}

async function tripCancel(id) {
  if (!confirm('Cancel this trip and all active bookings?')) return;
  const res = await fetch(`/tms/trips/${id}/cancel`, {
    method:'POST', headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'}
  });
  const d = await res.json();
  if (d.success) location.reload(); else alert(d.error);
}

async function reassignDriver(tripId) {
  const driverId = document.getElementById('reassign-driver-select').value;
  if (!driverId) { alert('Please select a driver.'); return; }
  const msg = document.getElementById('reassign-msg');
  const res = await fetch(`/tms/trips/${tripId}/reassign`, {
    method:'POST',
    headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json','Content-Type':'application/json'},
    body: JSON.stringify({driver_id: driverId})
  });
  const d = await res.json();
  if (d.success) {
    msg.innerHTML = `<span style="color:#10b981">✓ Reassigned to ${d.driver} (${d.vehicle})</span>`;
    setTimeout(() => location.reload(), 1500);
  } else {
    msg.innerHTML = `<span style="color:#ef4444">✗ ${d.error || 'Failed'}</span>`;
  }
}

async function saveTiming(tripId) {
  const start = document.getElementById('timing-start').value;
  const end   = document.getElementById('timing-end').value;
  const msg   = document.getElementById('timing-msg');
  msg.textContent = 'Saving…';

  const res = await fetch(`/tms/trips/${tripId}/timing`, {
    method:'POST',
    headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json','Content-Type':'application/json'},
    body: JSON.stringify({ trip_start_time: start || null, trip_end_time: end || null })
  });
  const d = await res.json();
  if (d.success) {
    msg.innerHTML = `<span style="color:#10b981">✓ Saved${d.duration_formatted ? ' — Duration: '+d.duration_formatted : ''}</span>`;
    setTimeout(() => location.reload(), 1200);
  } else {
    msg.innerHTML = `<span style="color:#ef4444">✗ ${d.error || 'Failed'}</span>`;
  }
}

async function sendTripSms(tripId) {
  const btn = document.getElementById('btn-sms');
  const msg = document.getElementById('sms-msg');
  btn.disabled = true;
  msg.textContent = 'Sending…';

  const res = await fetch(`/tms/trips/${tripId}/sms`, {
    method:'POST', headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'}
  });
  const d = await res.json();
  msg.innerHTML = d.success
    ? `<span style="color:#10b981">✓ ${d.message}</span>`
    : `<span style="color:#ef4444">✗ ${d.error || 'Failed'}</span>`;
  btn.disabled = false;
}

// ── Fare & Add-on Management ────────────────────────────────────────────────
let currentAddons = {!! json_encode($trip->add_ons ?? []) !!};

function openFareModal() {
  document.getElementById('form-approved-miles').value = "{{ $trip->total_approved_miles ?? round($trip->driver_distance_km * 0.621371, 2) }}";
  document.getElementById('form-mileage-rate').value = "{{ $trip->mileage_rate ?? 0.4500 }}";
  document.getElementById('form-waiting-minutes').value = "{{ $trip->waiting_minutes ?? 0 }}";
  document.getElementById('form-mileage-correction').value = "{{ $trip->mileage_correction ?? 0.00 }}";
  document.getElementById('form-fuel-surcharge').value = "{{ $trip->fuel_surcharge ?? 0.00 }}";
  document.getElementById('form-reason').value = "";
  
  renderAddonRows();
  
  const modal = document.getElementById('edit-fare-modal');
  modal.style.display = 'flex';
  modal.style.opacity = '1';
}

function closeFareModal() {
  const modal = document.getElementById('edit-fare-modal');
  modal.style.opacity = '0';
  setTimeout(() => {
    modal.style.display = 'none';
  }, 150);
}

function renderAddonRows() {
  const container = document.getElementById('addon-rows-container');
  container.innerHTML = '';
  
  if (!currentAddons || currentAddons.length === 0) {
    container.innerHTML = '<div style="color:#94a3b8; font-size:12px; text-align:center; padding:0.5rem; border:1px dashed #cbd5e1; border-radius:6px">No add-ons currently added.</div>';
    return;
  }
  
  currentAddons.forEach((addon, index) => {
    const row = document.createElement('div');
    row.style.display = 'grid';
    row.style.gridTemplateColumns = '1.5fr 1fr 1.2fr auto';
    row.style.gap = '0.5rem';
    row.style.alignItems = 'center';
    
    row.innerHTML = `
      <input type="text" placeholder="Description" value="${addon.type || ''}" onchange="updateAddonField(${index}, 'type', this.value)" class="form-control" style="padding:0.4rem; font-size:12px; border:1px solid #cbd5e1; border-radius:4px; width:100%" required>
      <input type="number" step="0.01" placeholder="Amount" value="${addon.amount || 0}" onchange="updateAddonField(${index}, 'amount', this.value)" class="form-control" style="padding:0.4rem; font-size:12px; border:1px solid #cbd5e1; border-radius:4px; width:100%" required>
      <select onchange="updateAddonField(${index}, 'applied_to', this.value)" class="form-select" style="padding:0.4rem; font-size:12px; border:1px solid #cbd5e1; border-radius:4px; width:100%">
        <option value="both" ${addon.applied_to === 'both' ? 'selected' : ''}>Both</option>
        <option value="driver" ${addon.applied_to === 'driver' ? 'selected' : ''}>Driver only</option>
        <option value="cost_pool" ${addon.applied_to === 'cost_pool' ? 'selected' : ''}>Cost pool only</option>
      </select>
      <button type="button" onclick="removeAddonRow(${index})" style="background:none; border:none; color:#ef4444; font-size:14px; cursor:pointer; padding:4px" title="Remove">&times;</button>
    `;
    container.appendChild(row);
  });
}

function addAddonRow() {
  if (!currentAddons) currentAddons = [];
  currentAddons.push({ type: '', amount: 0.00, applied_to: 'both' });
  renderAddonRows();
}

function updateAddonField(index, field, value) {
  if (field === 'amount') {
    currentAddons[index][field] = parseFloat(value) || 0.00;
  } else {
    currentAddons[index][field] = value;
  }
}

function removeAddonRow(index) {
  currentAddons.splice(index, 1);
  renderAddonRows();
}

async function submitFareForm(event) {
  event.preventDefault();
  const tripId = "{{ $trip->id }}";
  const approvedMiles = document.getElementById('form-approved-miles').value;
  const mileageRate = document.getElementById('form-mileage-rate').value;
  const waitingMinutes = document.getElementById('form-waiting-minutes').value;
  const mileageCorrection = document.getElementById('form-mileage-correction').value;
  const fuelSurcharge = document.getElementById('form-fuel-surcharge').value;
  const reason = document.getElementById('form-reason').value;

  const payload = {
    total_approved_miles: parseFloat(approvedMiles),
    mileage_rate: parseFloat(mileageRate),
    waiting_minutes: parseInt(waitingMinutes),
    mileage_correction: parseFloat(mileageCorrection),
    fuel_surcharge: parseFloat(fuelSurcharge),
    add_ons: currentAddons || [],
    reason: reason
  };

  try {
    const res = await fetch(`/tms/trips/${tripId}/fare`, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json',
        'Content-Type': 'application/json'
      },
      body: JSON.stringify(payload)
    });

    const data = await res.json();
    if (data.success) {
      closeFareModal();
      location.reload();
    } else {
      alert(data.error || 'Failed to update fare calculation.');
    }
  } catch (err) {
    console.error(err);
    alert('An unexpected error occurred while updating fare calculations.');
  }
}

async function markNoShow(bookingId, nurseName) {
  if (!confirm(`Are you sure you want to mark ${nurseName} as a No Show? This will update the status and recalculate/re-share the remaining trip fares.`)) {
    return;
  }

  try {
    const res = await fetch(`/tms/bookings/${bookingId}/no_show`, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json'
      }
    });

    const data = await res.json();
    if (data.success) {
      location.reload();
    } else {
      alert(data.error || 'Failed to mark booking as no show.');
    }
  } catch (err) {
    console.error(err);
    alert('An unexpected error occurred while processing no show request.');
  }
}
</script>
@endpush
