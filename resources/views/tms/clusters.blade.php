@extends('tms.layout')

@section('title', 'Hospital Cluster Pool Board')

@section('content')

<div class="page-header">
  <h1>Hospital Cluster Pool Board</h1>
  <p>Drag and drop nurse bookings between hospital clusters to reassign trips. Pool size is determined by each driver's vehicle capacity.</p>
</div>

<div class="cluster-board" id="cluster-board" role="main" aria-label="Hospital cluster board">
  @forelse($clusters as $cluster)
    @php
      $activeBookingsCount = $cluster->trips->sum(fn($t) => $t->bookings->whereIn('status', ['pending', 'confirmed'])->count());
      $activeTripsCount = $cluster->trips->count();
      $assignedDrivers = $cluster->trips->map(fn($t) => $t->driver?->full_name)->filter()->unique()->values()->all();
    @endphp
    <div class="cluster-column"
         id="cluster-col-{{ $cluster->id }}"
         data-cluster-id="{{ $cluster->id }}"
         ondragover="handleDragOver(event)"
         ondragleave="handleDragLeave(event)"
         ondrop="handleDrop(event, {{ $cluster->id }})"
         aria-label="Hospital Cluster: {{ $cluster->name }}">

      <div class="cluster-header" style="flex-direction: column; align-items: flex-start; gap: 4px; margin-bottom: var(--sp-sm)">
        <div style="display:flex; align-items:center; justify-content:space-between; width:100%">
          <div class="cluster-title" style="font-size:var(--text-base); font-weight:700">{{ $cluster->name }}</div>
          <span class="cluster-zone-badge" style="font-size:10px">{{ $cluster->route_zone ?? 'General' }}</span>
        </div>
        <div style="font-size:11px; color:var(--tms-text-muted); display:flex; gap:10px; flex-wrap:wrap; margin-top:4px">
          <span>Active Trips: <strong>{{ $activeTripsCount }}</strong></span>
          <span>Nurses: <strong>{{ $activeBookingsCount }}</strong></span>
          <span>Drivers: <strong>{{ count($assignedDrivers) > 0 ? implode(', ', $assignedDrivers) : 'None' }}</strong></span>
        </div>
      </div>

      @foreach($cluster->trips as $trip)
        <div style="margin-bottom:var(--sp-sm); padding: var(--sp-sm); background: rgba(255,255,255,0.02); border-radius: var(--r-md); border: 1px solid rgba(255,255,255,0.05)">
          {{-- Trip sub-header --}}
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
            <span style="font-size:var(--text-xs);font-weight:700;color:var(--tms-accent);font-family:monospace">
              Physical Trip: {{ $trip->trip_id }}
            </span>
            <span style="font-size:var(--text-xs);color:var(--tms-text-muted)">
              Driver: {{ $trip->driver?->full_name ?? 'No driver' }}
            </span>
          </div>

          <div style="font-size:11px;color:var(--tms-text-dim);margin-bottom:6px">
            Vehicle: {{ $trip->driver?->vehicle_label ?? 'None' }} | Distance: {{ number_format($trip->driver_distance_km, 1) }} km
          </div>

          {{-- Capacity indicator --}}
          @php
            $capacity = $trip->getAttribute('capacity') ?? 0;
            $booked   = $trip->getAttribute('booked_count') ?? 0;
            $available= $trip->getAttribute('available_seats') ?? 0;
            $utilization = $capacity > 0 ? round(($booked / $capacity) * 100) : 0;
            $waypoints = $trip->route_waypoints;
          @endphp
          <div class="capacity-bar" aria-label="{{ $booked }} of {{ $capacity }} seats filled" style="margin-bottom:4px">
            @for($i = 0; $i < $capacity; $i++)
              <div class="capacity-dot {{ $i < $booked ? 'filled' : '' }}"
                   title="{{ $i < $booked ? 'Booked' : 'Available' }}"></div>
            @endfor
          </div>
          <div style="font-size:11px;color:var(--tms-text-muted);margin-bottom:8px;display:flex;justify-content:space-between">
            <span>{{ $available }} / {{ $capacity }} seats available</span>
            <span>Utilization: <strong style="color:var(--tms-accent)">{{ $utilization }}%</strong></span>
          </div>

          {{-- Route waypoints list --}}
          <div style="margin-bottom: 12px; padding: 8px; background: rgba(255,255,255,0.02); border-radius: var(--r-sm); border: 1px solid rgba(255,255,255,0.04)">
            <div style="font-size: 10px; font-weight: 700; color: var(--tms-text-muted); text-transform: uppercase; margin-bottom: 6px">Route Segments</div>
            <div style="display: flex; flex-direction: column; gap: 4px">
              @forelse($waypoints as $wp)
                <div style="font-size: 10px; display: flex; align-items: center; gap: 6px">
                  <span style="width: 6px; height: 6px; border-radius: 50%; background: {{ $wp['type'] === 'start' || $wp['type'] === 'end' ? 'var(--tms-amber)' : ($wp['type'] === 'pickup' ? 'var(--tms-green)' : ($wp['type'] === 'dropoff' ? 'var(--tms-red)' : 'var(--tms-accent)')) }}; flex-shrink:0"></span>
                  <span style="color: var(--tms-text-dim); font-weight: 600; white-space: nowrap">{{ $wp['action'] }}:</span>
                  <span style="color: var(--tms-text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap">{{ $wp['name'] }}</span>
                </div>
              @empty
                <div style="font-size: 10px; color: var(--tms-text-dim)">No route segments</div>
              @endforelse
            </div>
          </div>

          {{-- Nurse cards --}}
          <div class="cluster-cards" id="trip-cards-{{ $trip->id }}" style="min-height:50px">
            @forelse($trip->bookings as $booking)
              <div class="passenger-card"
                   id="booking-card-{{ $booking->id }}"
                   draggable="true"
                   data-booking-id="{{ $booking->id }}"
                   ondragstart="handleDragStart(event, {{ $booking->id }})"
                   ondragend="handleDragEnd(event)"
                   role="listitem"
                   aria-label="Booking {{ $booking->booking_ref }} for {{ $booking->nurse?->full_name }}"
                   style="padding: var(--sp-sm); margin-bottom: 6px">
                <div style="display:flex;justify-content:space-between;align-items:flex-start">
                  <div class="pcard-name" style="font-weight:700;font-size:var(--text-sm);color:var(--tms-text)">{{ $booking->nurse?->full_name ?? 'Unknown Nurse' }}</div>
                  <span class="pcard-status status-{{ $booking->status }}" style="font-size:9px">{{ $booking->status }}</span>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; margin-top:2px">
                  <span style="font-size:11px; font-family:monospace; color:var(--tms-accent); font-weight:600">{{ $booking->nurse_trip_id ?? $booking->booking_ref }}</span>
                  <span style="font-size:9px; background:hsla(210,100%,58%,0.15); color:var(--tms-accent); padding:1px 6px; border-radius:4px; font-weight:600; text-transform:capitalize">{{ $booking->direction ?? 'Inbound' }}</span>
                </div>
                <div style="font-size: 11px; color: var(--tms-accent); font-weight: 600; margin-top: 4px">
                  Hospital: {{ $booking->hospital?->name ?? 'None' }}
                </div>
                <div class="pcard-route" style="font-size:11px;margin:6px 0;color:var(--tms-text-muted); line-height:1.4">
                  From: {{ Str::limit($booking->pickup_address, 38) }}<br>
                  To: {{ Str::limit($booking->dropoff_address, 38) }}
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; border-top:1px solid rgba(255,255,255,0.04); padding-top:6px; margin-top:4px">
                  <span style="font-size:10px; color:var(--tms-text-dim)">Ref: {{ $booking->booking_ref }}</span>
                  <span class="pcard-fare" style="font-weight:700;color:var(--tms-green);font-size:var(--text-sm)">£{{ number_format($booking->fare_share, 2) }}</span>
                </div>
              </div>
            @empty
              <div style="color:var(--tms-text-dim);font-size:var(--text-xs);text-align:center;padding:var(--sp-md)" data-placeholder="true">
                No bookings yet
              </div>
            @endforelse
          </div>
        </div>
      @endforeach

      @if($cluster->trips->isEmpty())
        <div style="flex:1;display:flex;align-items:center;justify-content:center;color:var(--tms-text-dim);font-size:var(--text-sm);min-height:100px">
          No active trips
        </div>
      @endif
    </div>
  @empty
    <div class="alert alert-info" style="grid-column:1/-1">
      No active clusters found. Please seed the database first.
    </div>
  @endforelse
</div>

{{-- Toast notification --}}
<div id="drag-toast" style="
  position:fixed;bottom:2rem;right:2rem;
  background:var(--tms-surface);
  border:1px solid var(--tms-border);
  border-radius:var(--r-md);
  padding:var(--sp-sm) var(--sp-md);
  font-size:var(--text-sm);
  box-shadow:var(--shadow-lg);
  display:none;
  z-index:500;
  animation:slideUp 0.3s ease;
" role="status" aria-live="polite"></div>

@endsection

@push('scripts')
<script src="{{ asset('js/tms-clusters.js') }}"></script>
<script>
  const CLUSTER_CONFIG = {
    assignUrl: '{{ route('tms.clusters.assign') }}',
    csrfToken: '{{ csrf_token() }}',
  };
</script>
@endpush
