@extends('tms.layout')
@section('title', 'All Trips — NSG TMS')

@section('content')
<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem">
  <div>
    <h1 style="margin:0;font-size:1.4rem;font-weight:700">Trip Management</h1>
    <p style="margin:4px 0 0;color:#718096;font-size:13px">All trips — filter by status, direction, driver, shift date or date</p>
  </div>
  <a href="{{ route('tms.book') }}" class="btn btn-primary" id="trips-btn-new">+ New Booking</a>
</div>

{{-- Filter Bar --}}
<form method="GET" action="{{ route('tms.trips.index') }}" class="glass-card" style="padding:1rem 1.25rem;margin-bottom:1.5rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" id="trips-filter-form">
  <div style="flex:1;min-width:120px">
    <label style="font-size:11px;font-weight:600;color:#718096;display:block;margin-bottom:4px">STATUS</label>
    <select name="status" class="form-select" style="font-size:13px;padding:.4rem .6rem">
      <option value="">All</option>
      @foreach(['pending','active','completed','cancelled'] as $s)
        <option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>
      @endforeach
    </select>
  </div>
  <div style="flex:1;min-width:110px">
    <label style="font-size:11px;font-weight:600;color:#718096;display:block;margin-bottom:4px">DIRECTION</label>
    <select name="direction" class="form-select" style="font-size:13px;padding:.4rem .6rem">
      <option value="">All</option>
      <option value="inbound"  @selected(request('direction')==='inbound')>Inbound</option>
      <option value="outbound" @selected(request('direction')==='outbound')>Outbound</option>
    </select>
  </div>
  <div style="flex:1;min-width:130px">
    <label style="font-size:11px;font-weight:600;color:#718096;display:block;margin-bottom:4px">DRIVER</label>
    <select name="driver_id" class="form-select" style="font-size:13px;padding:.4rem .6rem">
      <option value="">All Drivers</option>
      @foreach($drivers as $d)
        <option value="{{ $d->id }}" @selected(request('driver_id') == $d->id)>{{ $d->full_name }}</option>
      @endforeach
    </select>
  </div>
  <div style="flex:1;min-width:120px">
    <label style="font-size:11px;font-weight:600;color:#718096;display:block;margin-bottom:4px">DATE</label>
    <input type="date" name="date" class="form-input" value="{{ request('date') }}" style="font-size:13px;padding:.4rem .6rem">
  </div>
  <div style="flex:1;min-width:120px">
    <label style="font-size:11px;font-weight:600;color:#718096;display:block;margin-bottom:4px">SHIFT DATE</label>
    <input type="date" name="shift_date" class="form-input" value="{{ request('shift_date') }}" style="font-size:13px;padding:.4rem .6rem">
  </div>
  <div style="display:flex;align-items:center;gap:6px;padding-bottom:2px">
    <input type="checkbox" name="high_cost" value="1" id="filter-high-cost" @checked(request('high_cost')) style="accent-color:#f59e0b;width:14px;height:14px">
    <label for="filter-high-cost" style="font-size:12px;color:#718096;cursor:pointer">⚠ High Cost only</label>
  </div>
  <button type="submit" class="btn btn-primary" style="padding:.45rem 1rem;font-size:13px">Filter</button>
  <a href="{{ route('tms.trips.index') }}" class="btn btn-secondary" style="padding:.45rem 1rem;font-size:13px">Reset</a>
</form>

{{-- Trips Table --}}
<div class="glass-card" style="padding:0;overflow:hidden">
  <div class="tms-table-wrapper">
    <table class="tms-table-sticky tms-table-full" style="border-collapse:collapse;font-size:13px">
      <thead>
        <tr style="background:#f8fafc;border-bottom:1px solid #e2e8f0">
          @foreach(['Trip ID','Scheduled','Shift Date','Direction','Driver','Cluster','Nurses','Total Fare','Status','Actions'] as $h)
            <th style="padding:.75rem 1rem;text-align:left;font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;letter-spacing:.04em;white-space:nowrap;min-width:{{ in_array($h,['Trip ID','Actions']) ? '120' : '90' }}px">{{ $h }}</th>
          @endforeach
        </tr>
      </thead>
      <tbody>
        @forelse($trips as $trip)
          @php
            $fareTotal    = $trip->fareAllocation?->total_fare ?? 0;
            $threshold    = config('tms.cost_threshold_gbp', 150.0);
            $statusClass  = match($trip->status) {
              'pending'   => 'pending',
              'active'    => 'active',
              'completed' => 'completed',
              'cancelled' => 'cancelled',
              default     => 'draft',
            };
            // First active booking's shift date
            $firstShift = $trip->bookings->whereIn('status', ['pending','confirmed'])->first();
          @endphp
          <tr style="border-bottom:1px solid #f1f5f9;transition:background .15s" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background=''">
            <td style="padding:.75rem 1rem;font-family:monospace;font-weight:700;color:#4f46e5;font-size:12px;white-space:nowrap">
              <a href="{{ route('tms.trips.show', $trip->trip_id) }}" style="color:#4f46e5;text-decoration:none">{{ $trip->trip_id }}</a>
              @if($trip->high_cost)
                <span style="display:inline-block;background:#fef3c7;color:#92400e;font-size:10px;font-weight:700;padding:1px 5px;border-radius:4px;margin-left:4px;border:1px solid #fcd34d">⚠ HIGH</span>
              @endif
            </td>
            <td style="padding:.75rem 1rem;color:#64748b;white-space:nowrap">{{ $trip->scheduled_at?->format('d M Y H:i') ?? '—' }}</td>
            <td style="padding:.75rem 1rem;color:#64748b;white-space:nowrap;font-size:12px">
              @if($firstShift?->shift_date)
                <span style="font-weight:600">{{ $firstShift->shift_date->format('d M Y') }}</span>
                @if($firstShift->shift_window)
                  <br><span style="color:#94a3b8;font-size:11px">{{ $firstShift->shift_window }}</span>
                @endif
              @else
                <span style="color:#cbd5e1">—</span>
              @endif
            </td>
            <td style="padding:.75rem 1rem;text-transform:capitalize;color:#475569;white-space:nowrap">{{ $trip->direction }}</td>
            <td style="padding:.75rem 1rem;font-weight:600;color:#1e293b;white-space:nowrap">
              {{ $trip->driver?->full_name ?? '—' }}<br>
              <span style="font-size:11px;color:#94a3b8;font-weight:400">{{ $trip->driver?->vehicle_label ?? '' }}</span>
            </td>
            <td style="padding:.75rem 1rem;color:#64748b;white-space:nowrap">{{ $trip->cluster?->name ?? '—' }}</td>
            <td style="padding:.75rem 1rem;text-align:center;font-weight:700;color:#1e293b">{{ $trip->active_nurse_count ?? 0 }}</td>
            <td style="padding:.75rem 1rem;font-weight:700;color:{{ $trip->high_cost ? '#92400e' : '#10b981' }};white-space:nowrap">
              £{{ number_format($fareTotal, 2) }}
              @if($fareTotal > 0)
                <div style="height:3px;background:#e2e8f0;border-radius:2px;margin-top:3px;width:56px">
                  <div style="height:3px;background:{{ $fareTotal > $threshold ? '#f59e0b' : '#10b981' }};border-radius:2px;width:{{ min(100, round($fareTotal/$threshold*100)) }}%"></div>
                </div>
              @endif
            </td>
            <td style="padding:.75rem 1rem;white-space:nowrap">
              <span class="status-chip {{ $statusClass }}">{{ ucfirst($trip->status) }}</span>
            </td>
            <td style="padding:.75rem 1rem;white-space:nowrap">
              <a href="{{ route('tms.trips.show', $trip->trip_id) }}" class="btn btn-secondary" style="padding:.25rem .6rem;font-size:11px">View</a>
              @if($trip->status === 'pending' || $trip->status === 'active')
                <button onclick="tripAction('complete', {{ $trip->id }})" class="btn btn-primary" style="padding:.25rem .6rem;font-size:11px;background:#10b981;border-color:#10b981" id="btn-complete-{{ $trip->id }}">✓</button>
                <button onclick="tripAction('cancel', {{ $trip->id }})" class="btn btn-secondary" style="padding:.25rem .6rem;font-size:11px;background:#ef444420;color:#ef4444;border-color:#ef4444" id="btn-cancel-{{ $trip->id }}">✕</button>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="10" style="padding:3rem;text-align:center;color:#94a3b8">No trips found. <a href="{{ route('tms.book') }}" style="color:#4f46e5">Create first booking →</a></td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>

{{-- Pagination --}}
<div style="margin-top:1rem">{{ $trips->links() }}</div>
@endsection

@push('scripts')
<script>
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

async function tripAction(action, tripId) {
  if (!confirm(`Are you sure you want to ${action} this trip?`)) return;
  const btn = document.getElementById(`btn-${action}-${tripId}`);
  if (btn) btn.disabled = true;
  try {
    const res = await fetch(`/tms/trips/${tripId}/${action}`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
    });
    const data = await res.json();
    if (data.success) {
      window.location.reload();
    } else {
      alert(data.error || 'Action failed.');
      if (btn) btn.disabled = false;
    }
  } catch (e) {
    alert('Network error. Please try again.');
    if (btn) btn.disabled = false;
  }
}
</script>
@endpush
