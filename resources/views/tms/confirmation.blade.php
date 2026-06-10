@extends('tms.layout')

@section('title', 'Booking Confirmed — ' . $booking->booking_ref)

@push('head')
<style>
@media print {
  body {
    background: #ffffff !important;
    color: #000000 !important;
    font-size: 12pt !important;
  }
  .tms-nav,
  .btn,
  form,
  footer,
  #btn-new-booking,
  #btn-view-clusters,
  #btn-print-manifest,
  form button,
  form input {
    display: none !important;
  }
  .glass-card {
    background: none !important;
    border: 1px solid #dddddd !important;
    box-shadow: none !important;
    color: #000000 !important;
    backdrop-filter: none !important;
    -webkit-backdrop-filter: none !important;
    margin-bottom: 20px !important;
    padding: 15px !important;
  }
  .confirm-check {
    border: 2px solid #22c55e !important;
    background: none !important;
    color: #22c55e !important;
    box-shadow: none !important;
  }
  .confirm-trip-badge {
    border: 1px solid #3b82f6 !important;
    background: none !important;
    color: #3b82f6 !important;
    box-shadow: none !important;
  }
  .tms-container {
    max-width: 100% !important;
    padding: 0 !important;
    margin: 0 !important;
  }
  .fare-line {
    border-bottom: 1px dashed #eeeeee !important;
    padding: 6px 0 !important;
  }
  .fare-line.total-line {
    border-top: 2px solid #000000 !important;
    color: #000000 !important;
  }
  .sms-badge {
    display: none !important;
  }
  details summary {
    display: none !important;
  }
}
</style>
@endpush

@section('content')

<div class="confirm-hero">
  <div class="confirm-check" aria-hidden="true" style="font-size: 24px; font-weight: bold; border: 2px solid var(--tms-green); border-radius: 50%; width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; color: var(--tms-green)">OK</div>
  <h1 style="font-size:var(--text-2xl);font-weight:700;letter-spacing:-0.03em;margin-bottom:var(--sp-sm)">
    Booking Confirmed!
  </h1>
  <div class="confirm-trip-badge" aria-label="Trip ID: {{ $booking->nurse_trip_id ?? $booking->trip->trip_id }}" style="display: inline-block; padding: 4px 12px; background: rgba(59, 130, 246, 0.15); color: var(--tms-accent); border-radius: 4px; font-family: monospace; font-size: var(--text-sm); font-weight: 700; margin-bottom: 10px">
    {{ $booking->nurse_trip_id ?? $booking->trip->trip_id }}
  </div>
  <p style="color:var(--tms-text-muted);font-size:var(--text-sm);display:flex;align-items:center;justify-content:center;gap:var(--sp-sm)">
    <span>Booking reference: <strong style="color:var(--tms-text);font-family:monospace">{{ $booking->booking_ref }}</strong></span>
    @if(config('tms.sms.enabled'))
      <span class="sms-badge" title="SMS notification has been queued for dispatch" style="background: rgba(34, 197, 94, 0.15); color: var(--tms-green); padding: 2px 8px; border-radius: 4px; font-size: 11px">SMS Queued</span>
    @else
      <span class="sms-badge" style="background:hsla(0, 80%, 60%, 0.1);border-color:hsla(0, 80%, 60%, 0.3);color:var(--tms-red); padding: 2px 8px; border-radius: 4px; font-size: 11px" title="SMS notifications are disabled">SMS Disabled</span>
    @endif
  </p>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(320px, 1fr));gap:var(--sp-md)">

  {{-- Nurse & Route Details --}}
  <div class="glass-card" style="padding:var(--sp-lg)">
    <h2 style="font-size:var(--text-base);font-weight:600;color:var(--tms-text-muted);margin-bottom:var(--sp-md);text-transform:uppercase;letter-spacing:0.05em">
      Trip Details
    </h2>

    <div class="fare-line">
      <span class="line-label">Nurse</span>
      <span class="line-value">{{ $booking->nurse?->full_name ?? '—' }}</span>
    </div>
    <div class="fare-line">
      <span class="line-label">Employee ID</span>
      <span class="line-value">{{ $booking->nurse?->employee_id ?? '—' }}</span>
    </div>
    <div class="fare-line">
      <span class="line-label">Phone</span>
      <span class="line-value">{{ $booking->nurse?->phone ?? '—' }}</span>
    </div>
    <div class="fare-line">
      <span class="line-label">Direction</span>
      <span class="line-value" style="text-transform:capitalize">{{ $booking->direction ?? $booking->trip->direction }}</span>
    </div>
    @if($booking->role)
    <div class="fare-line">
      <span class="line-label">Role / Grade</span>
      <span class="line-value">{{ $booking->role }}</span>
    </div>
    @endif
    @if($booking->shift_date)
    <div class="fare-line">
      <span class="line-label">Shift Date</span>
      <span class="line-value">{{ $booking->shift_date->format('d M Y') }}</span>
    </div>
    @endif
    @if($booking->shift_start)
    <div class="fare-line">
      <span class="line-label">Shift Start</span>
      <span class="line-value">{{ $booking->shift_start->format('H:i') }}</span>
    </div>
    @endif
    @if($booking->shift_end)
    <div class="fare-line">
      <span class="line-label">Shift End</span>
      <span class="line-value">{{ $booking->shift_end->format('H:i') }}</span>
    </div>
    @endif
    @if($booking->crm_booking_id)
    <div class="fare-line">
      <span class="line-label">CRM Booking ID</span>
      <span class="line-value" style="font-family:monospace">{{ $booking->crm_booking_id }}</span>
    </div>
    @endif
    <div class="fare-line">
      <span class="line-label">Pickup Address</span>
      <span class="line-value" style="font-size:var(--text-xs);max-width:200px;text-align:right">
        {{ $booking->pickup_address }}
      </span>
    </div>
    <div class="fare-line">
      <span class="line-label">Drop-off Address</span>
      <span class="line-value" style="font-size:var(--text-xs);max-width:200px;text-align:right">
        {{ $booking->dropoff_address }}
      </span>
    </div>
    <div class="fare-line">
      <span class="line-label">Driver Distance</span>
      <span class="line-value">{{ number_format($booking->trip->driver_distance_km, 2) }} km</span>
    </div>
    <div class="fare-line">
      <span class="line-label">Driver Departure Time</span>
      <span class="line-value">{{ $booking->trip->scheduled_at?->format('d M Y, H:i') }}</span>
    </div>
    @if($booking->trip->trip_duration_formatted)
    <div class="fare-line">
      <span class="line-label">Total Duration</span>
      <span class="line-value">{{ $booking->trip->trip_duration_formatted }} h ({{ $booking->trip->trip_duration_minutes }} mins)</span>
    </div>
    @endif
    <div class="fare-line">
      <span class="line-label">Booking Agent</span>
      <span class="line-value">{{ $booking->bookingAgent?->name ?? '—' }}</span>
    </div>
    <div class="fare-line">
      <span class="line-label">Hospital Cluster</span>
      <span class="line-value">{{ $booking->trip->cluster?->name ?? '—' }}</span>
    </div>
  </div>

  {{-- Fare Breakdown --}}
  <div class="glass-card" style="padding:var(--sp-lg)">
    <h2 style="font-size:var(--text-base);font-weight:600;color:var(--tms-text-muted);margin-bottom:var(--sp-md);text-transform:uppercase;letter-spacing:0.05em">
      Fare Breakdown
    </h2>

    @if($fareAllocation)
      @if(config('tms.fare_fix_v1'))
        <div class="fare-line">
          <span class="line-label">Approved Miles</span>
          <span class="line-value">{{ number_format($booking->trip->total_approved_miles ?? 0.00, 2) }} mi</span>
        </div>
        <div class="fare-line">
          <span class="line-label">Mileage Rate</span>
          <span class="line-value">£{{ number_format($booking->trip->mileage_rate ?? 0.4500, 4) }}/mi</span>
        </div>
        <div class="fare-line">
          <span class="line-label">Base Pay</span>
          <span class="line-value">£{{ number_format($fareAllocation->base_fare, 2) }}</span>
        </div>
        <div class="fare-line">
          <span class="line-label">Waiting Pay
            <small style="color:var(--tms-text-dim)">
              ({{ $booking->trip->waiting_minutes ?? $fareAllocation->waiting_minutes }} min)
            </small>
          </span>
          <span class="line-value">£{{ number_format($fareAllocation->waiting_charge, 2) }}</span>
        </div>
        @if(($booking->trip->mileage_correction ?? 0.00) != 0)
        <div class="fare-line">
          <span class="line-label">Mileage Correction</span>
          <span class="line-value" style="color:{{ ($booking->trip->mileage_correction ?? 0.00) < 0 ? 'var(--tms-red)' : 'var(--tms-text)' }}">£{{ number_format($booking->trip->mileage_correction, 2) }}</span>
        </div>
        @endif
        @if(($booking->trip->fuel_surcharge ?? 0.00) != 0)
        <div class="fare-line">
          <span class="line-label">Fuel Surcharge</span>
          <span class="line-value">£{{ number_format($booking->trip->fuel_surcharge, 2) }}</span>
        </div>
        @endif
        @if(!empty($booking->trip->add_ons))
          @foreach($booking->trip->add_ons as $ao)
            <div class="fare-line">
              <span class="line-label">{{ $ao['type'] }}
                <small style="color:var(--tms-text-dim)">
                  (Applies to: {{ str_replace('_', ' ', $ao['applied_to']) }})
                </small>
              </span>
              <span class="line-value">£{{ number_format($ao['amount'], 2) }}</span>
            </div>
          @endforeach
        @endif
        <div class="fare-line" style="border-top:1px solid var(--tms-border);padding-top:8px;margin-top:4px">
          <span class="line-label" style="font-weight:700">Driver Pay</span>
          <span class="line-value" style="font-weight:700">£{{ number_format($booking->trip->driver_pay ?? 0.00, 2) }}</span>
        </div>
        <div class="fare-line">
          <span class="line-label" style="font-weight:700">Cost Pool (Total Fare)</span>
          <span class="line-value" style="font-weight:700">£{{ number_format($booking->trip->cost_pool ?? $fareAllocation->total_fare, 2) }}</span>
        </div>
        <div class="fare-line">
          <span class="line-label">Nurses Sharing Cost</span>
          <span class="line-value">{{ $fareAllocation->nurse_count }}</span>
        </div>
        @if(($booking->trip->org_wallet_contribution ?? 0.00) > 0)
        <div class="fare-line">
          <span class="line-label" style="color:var(--tms-accent);font-weight:600">Org Wallet Contribution</span>
          <span class="line-value" style="color:var(--tms-accent);font-weight:700">£{{ number_format($booking->trip->org_wallet_contribution, 2) }}</span>
        </div>
        @endif
        <div class="fare-line total-line">
          <span>Per-Nurse Share</span>
          <span>£{{ number_format($booking->fare_share, 2) }}</span>
        </div>
      @else
        <div class="fare-line">
          <span class="line-label">Mileage Rate</span>
          <span class="line-value">£{{ number_format($fareAllocation->mileage_rate_per_km, 4) }}/km</span>
        </div>
        <div class="fare-line">
          <span class="line-label">Base Fare</span>
          <span class="line-value">£{{ number_format($fareAllocation->base_fare, 2) }}</span>
        </div>
        <div class="fare-line">
          <span class="line-label">Waiting Charge
            <small style="color:var(--tms-text-dim)">
              ({{ $fareAllocation->waiting_minutes }} min)
            </small>
          </span>
          <span class="line-value">£{{ number_format($fareAllocation->waiting_charge, 2) }}</span>
        </div>
        <div class="fare-line">
          <span class="line-label">Fuel Adjustment
            <small style="color:var(--tms-text-dim)">
              ({{ ucfirst($fareAllocation->fuel_adjustment_type) }}: {{ $fareAllocation->fuel_adjustment_value }}{{ $fareAllocation->fuel_adjustment_type === 'percentage' ? '%' : '£' }})
            </small>
          </span>
          <span class="line-value">£{{ number_format($fareAllocation->fuel_adjustment_amt, 2) }}</span>
        </div>
        <div class="fare-line">
          <span class="line-label">Add-ons</span>
          <span class="line-value">£{{ number_format($fareAllocation->addons, 2) }}</span>
        </div>
        <div class="fare-line" style="border-top:1px solid var(--tms-border);padding-top:8px;margin-top:4px">
          <span class="line-label">Total Fare</span>
          <span class="line-value">£{{ number_format($fareAllocation->total_fare, 2) }}</span>
        </div>
        <div class="fare-line" style="padding-top:4px">
          <span class="line-label">Nurses Sharing Cost</span>
          <span class="line-value">{{ $fareAllocation->nurse_count }}</span>
        </div>
        <div class="fare-line total-line">
          <span>Per-Nurse Share</span>
          <span>£{{ number_format($booking->fare_share, 2) }}</span>
        </div>
      @endif
    @else
      <p style="color:var(--tms-text-dim);font-size:var(--text-sm)">
        Fare allocation not yet computed.
      </p>
    @endif
  </div>
</div>

{{-- Full Trip Manifest (All Nurses Booked on this Trip) --}}
<div class="glass-card" style="padding:var(--sp-lg);margin-top:var(--sp-md)">
  <h2 style="font-size:var(--text-base);font-weight:600;color:var(--tms-text-muted);margin-bottom:var(--sp-md);text-transform:uppercase;letter-spacing:0.05em">
    Trip Manifest (Booked Nurses)
  </h2>
  <div class="tms-table-wrapper">
    <table class="tms-table-sticky tms-table-full" style="border-collapse:collapse;text-align:left;font-size:var(--text-sm)">
      <thead>
        <tr style="border-bottom:1px solid var(--tms-border);color:var(--tms-text-muted)">
          <th style="padding:var(--sp-sm) 0;min-width:130px">Nurse Name</th>
          <th style="padding:var(--sp-sm) 0;min-width:110px">Trip ID</th>
          <th style="padding:var(--sp-sm) 0;min-width:70px">Direction</th>
          <th style="padding:var(--sp-sm) 0;min-width:80px">Role</th>
          <th style="padding:var(--sp-sm) 0;min-width:90px">Shift</th>
          <th style="padding:var(--sp-sm) 0;min-width:95px">Pickup Time</th>
          <th style="padding:var(--sp-sm) 0;min-width:90px">Employee ID</th>
          <th style="padding:var(--sp-sm) 0;min-width:140px">Pickup Address</th>
          <th style="padding:var(--sp-sm) 0;min-width:140px">Dropoff Address</th>
          <th style="padding:var(--sp-sm) 0;min-width:70px">Status</th>
          <th style="padding:var(--sp-sm) 0;text-align:right;min-width:80px">Fare Share</th>
          <th style="padding:var(--sp-sm) 0;text-align:right;min-width:80px">Action</th>
        </tr>
      </thead>
      <tbody>
        @foreach($tripNurses as $tn)
          <tr style="border-bottom:1px solid rgba(255,255,255,0.05);color:var(--tms-text)">
            <td style="padding:var(--sp-sm) 0;font-weight:600">
              {{ $tn->nurse?->full_name }}
              @if($tn->id === $booking->id)
                <span style="font-size:10px;background:var(--tms-accent);color:#000;padding:2px 6px;border-radius:4px;margin-left:6px">Current</span>
              @endif
            </td>
            <td style="padding:var(--sp-sm) 0;font-family:monospace;font-size:var(--text-xs)">{{ $tn->nurse_trip_id ?? $tn->trip?->trip_id ?? '—' }}</td>
            <td style="padding:var(--sp-sm) 0;text-transform:capitalize;font-size:var(--text-xs)">{{ $tn->direction ?? 'Inbound' }}</td>
            <td style="padding:var(--sp-sm) 0;font-size:var(--text-xs)">{{ $tn->role ?? $tn->nurse?->role ?? '—' }}</td>
            <td style="padding:var(--sp-sm) 0;font-size:var(--text-xs);white-space:nowrap">{{ $tn->shift_window ?? '—' }}</td>
            <td style="padding:var(--sp-sm) 0;font-size:var(--text-xs);white-space:nowrap">{{ $tn->pickup_time?->format('H:i') ?? '—' }}</td>
            <td style="padding:var(--sp-sm) 0;font-family:monospace">{{ $tn->nurse?->employee_id ?? '—' }}</td>
            <td style="padding:var(--sp-sm) 0;color:var(--tms-text-muted);font-size:var(--text-xs)">{{ $tn->pickup_address }}</td>
            <td style="padding:var(--sp-sm) 0;color:var(--tms-text-muted);font-size:var(--text-xs)">{{ $tn->dropoff_address }}</td>
            <td style="padding:var(--sp-sm) 0">
              <span class="pcard-status status-{{ $tn->status }}" style="font-size:11px">{{ $tn->status }}</span>
            </td>
            <td style="padding:var(--sp-sm) 0;text-align:right;font-weight:600">£{{ number_format($tn->fare_share, 2) }}</td>
            <td style="padding:var(--sp-sm) 0;text-align:right">
              @if($tn->status !== 'cancelled')
                <form action="{{ route('tms.bookings.cancel', $tn->id) }}" method="POST" onsubmit="return confirm('Are you sure you want to cancel this booking? This will recalculate the fare split for other passengers.');" style="display:inline">
                  @csrf
                  <button type="submit" style="
                    background: rgba(239, 68, 68, 0.15);
                    color: #f87171;
                    border: 1px solid rgba(239, 68, 68, 0.35);
                    padding: 3px 8px;
                    border-radius: 4px;
                    font-size: 11px;
                    cursor: pointer;
                    transition: all 0.2s ease;
                  " onmouseover="this.style.background='rgba(239, 68, 68, 0.35)'" onmouseout="this.style.background='rgba(239, 68, 68, 0.15)'">
                    Cancel
                  </button>
                </form>
              @else
                <span style="color:var(--tms-text-dim);font-size:11px">Cancelled</span>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>

{{-- Driver & Vehicle Details --}}
@if($booking->trip->driver)
  <div class="glass-card" style="padding:var(--sp-lg);margin-top:var(--sp-md)">
    <h2 style="font-size:var(--text-base);font-weight:600;color:var(--tms-text-muted);margin-bottom:var(--sp-md);text-transform:uppercase;letter-spacing:0.05em">
      Driver & Vehicle
    </h2>
    <div style="display:flex;gap:var(--sp-lg);flex-wrap:wrap">
      <div>
        <div style="font-size:var(--text-xs);color:var(--tms-text-muted)">Driver</div>
        <div style="font-weight:600">{{ $booking->trip->driver->full_name }}</div>
      </div>
      <div>
        <div style="font-size:var(--text-xs);color:var(--tms-text-muted)">Vehicle</div>
        <div style="font-weight:600">{{ $booking->trip->driver->vehicle_label }}</div>
      </div>
      <div>
        <div style="font-size:var(--text-xs);color:var(--tms-text-muted)">Registration</div>
        <div style="font-weight:600;font-family:monospace">{{ $booking->trip->driver->car_reg ?? '—' }}</div>
      </div>
      <div>
        <div style="font-size:var(--text-xs);color:var(--tms-text-muted)">Car Capacity</div>
        <div style="font-weight:600;color:var(--tms-accent)">{{ $booking->trip->driver->car_capacity }} seats</div>
      </div>
    </div>
  </div>
@endif

<div style="display:flex;gap:var(--sp-sm);margin-top:var(--sp-lg);flex-wrap:wrap">
  <a href="{{ route('tms.book') }}" class="btn btn-primary" id="btn-new-booking">+ Book Nurse Trip</a>
  <a href="{{ route('tms.clusters') }}" class="btn btn-secondary" id="btn-view-clusters">View Cluster Board</a>
  <button onclick="window.print()" class="btn btn-secondary" id="btn-print-manifest">Print Manifest</button>
</div>

@endsection
