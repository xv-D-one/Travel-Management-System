@extends('tms.layout')
@section('title', 'Reports — NSG TMS')

@section('content')
<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem">
  <div>
    <h1 style="margin:0;font-size:1.4rem;font-weight:700">Fare & Trip Reports</h1>
    <p style="margin:4px 0 0;color:#718096;font-size:13px">Filter bookings by date range, driver or organisation</p>
  </div>
  <div style="display:flex;gap:.5rem">
    <a href="{{ route('tms.reports.csv') }}?{{ http_build_query(request()->only('date_from','date_to','driver_id','org_id')) }}" class="btn btn-secondary" id="btn-export-csv" style="font-size:13px">⬇ CSV Export</a>
    <a href="{{ route('tms.reports.pdf') }}?{{ http_build_query(request()->only('date_from','date_to','driver_id','org_id')) }}" target="_blank" class="btn btn-secondary" id="btn-export-pdf" style="font-size:13px">🖨 PDF View</a>
  </div>
</div>

{{-- Filters --}}
<form method="GET" action="{{ route('tms.reports.index') }}" class="glass-card" style="padding:1rem 1.25rem;margin-bottom:1.5rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" id="report-filter-form">
  <div style="flex:1;min-width:130px">
    <label style="font-size:11px;font-weight:700;color:#718096;display:block;margin-bottom:4px">FROM</label>
    <input type="date" name="date_from" class="form-input" value="{{ $dateFrom }}" style="font-size:13px;padding:.4rem .6rem">
  </div>
  <div style="flex:1;min-width:130px">
    <label style="font-size:11px;font-weight:700;color:#718096;display:block;margin-bottom:4px">TO</label>
    <input type="date" name="date_to" class="form-input" value="{{ $dateTo }}" style="font-size:13px;padding:.4rem .6rem">
  </div>
  <div style="flex:1;min-width:160px">
    <label style="font-size:11px;font-weight:700;color:#718096;display:block;margin-bottom:4px">DRIVER</label>
    <select name="driver_id" class="form-select" style="font-size:13px;padding:.4rem .6rem">
      <option value="">All Drivers</option>
      @foreach($drivers as $d)
        <option value="{{ $d->id }}" @selected(request('driver_id') == $d->id)>{{ $d->full_name }}</option>
      @endforeach
    </select>
  </div>
  <div style="flex:1;min-width:160px">
    <label style="font-size:11px;font-weight:700;color:#718096;display:block;margin-bottom:4px">ORGANISATION</label>
    <select name="org_id" class="form-select" style="font-size:13px;padding:.4rem .6rem">
      <option value="">All Orgs</option>
      @foreach($orgs as $o)
        <option value="{{ $o->id }}" @selected(request('org_id') == $o->id)>{{ $o->name }}</option>
      @endforeach
    </select>
  </div>
  <button type="submit" class="btn btn-primary" style="padding:.45rem 1rem;font-size:13px">Filter</button>
  <a href="{{ route('tms.reports.index') }}" class="btn btn-secondary" style="padding:.45rem 1rem;font-size:13px">Reset</a>
</form>

{{-- KPI Cards --}}
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:1rem;margin-bottom:1.5rem">
  @php
    $kpis = [
      ['label'=>'Total Trips',         'value'=>$stats['total_trips'],                             'color'=>'#4f46e5'],
      ['label'=>'Total Fare',           'value'=>'£'.number_format($stats['total_fare'],2),          'color'=>'#10b981'],
      ['label'=>'⚠ High Cost Trips',   'value'=>$stats['high_cost_trips'],                          'color'=>'#f59e0b'],
      ['label'=>'Avg Nurses / Trip',    'value'=>$stats['avg_nurses'].'×',                          'color'=>'#6366f1'],
      ['label'=>'£'.number_format($stats['threshold_gbp'],0).' Threshold',        'value'=>'£'.number_format($stats['threshold_gbp'],0),       'color'=>'#64748b'],
    ];
  @endphp
  @foreach($kpis as $k)
  <div class="glass-card" style="padding:1rem;text-align:center">
    <div style="font-size:10px;color:#94a3b8;font-weight:700;text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px">{{ $k['label'] }}</div>
    <div style="font-size:1.5rem;font-weight:800;color:{{ $k['color'] }}">{{ $k['value'] }}</div>
  </div>
  @endforeach
</div>

{{-- Bookings Table --}}
<div class="glass-card" style="padding:0;overflow:hidden">
  <table style="width:100%;border-collapse:collapse;font-size:12px">
    <thead>
      <tr style="background:rgba(0,0,0,0.04);border-bottom:1px solid #e2e8f0">
        @foreach(['Booking Ref','Nurse','Hospital','Dir','Trip ID','Driver','Scheduled','Distance','Fare Share','Total Fare','High Cost','Status'] as $h)
        <th style="padding:.6rem .75rem;text-align:left;font-size:10px;font-weight:700;color:#718096;text-transform:uppercase;letter-spacing:.04em;white-space:nowrap">{{ $h }}</th>
        @endforeach
      </tr>
    </thead>
    <tbody>
      @forelse($bookings as $b)
      @php
        $hc = $b->trip?->high_cost;
        $sc = match($b->status){ 'confirmed'=>'#10b981','pending'=>'#f59e0b','cancelled'=>'#ef4444',default=>'#94a3b8'};
      @endphp
      <tr style="border-bottom:1px solid #f1f5f9;transition:background .15s{{ $hc ? ';background:#fffbeb' : '' }}" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='{{ $hc ? '#fffbeb' : '' }}'">
        <td style="padding:.5rem .75rem;font-family:monospace;color:#4f46e5;font-weight:700">
          <a href="{{ route('tms.confirmation', $b->booking_ref) }}" style="color:#4f46e5;text-decoration:none">{{ $b->booking_ref }}</a>
        </td>
        <td style="padding:.5rem .75rem;font-weight:600;color:#1e293b">{{ $b->nurse?->full_name ?? '—' }}</td>
        <td style="padding:.5rem .75rem;color:#64748b">{{ $b->hospital?->name ?? '—' }}</td>
        <td style="padding:.5rem .75rem;color:#64748b;text-transform:capitalize">{{ $b->direction }}</td>
        <td style="padding:.5rem .75rem;font-family:monospace;font-size:11px;color:#6366f1">
          @if($b->trip)
          <a href="{{ route('tms.trips.show', $b->trip->trip_id) }}" style="color:#6366f1;text-decoration:none">{{ $b->trip->trip_id }}</a>
          @else —
          @endif
        </td>
        <td style="padding:.5rem .75rem;color:#475569">{{ $b->trip?->driver?->full_name ?? '—' }}</td>
        <td style="padding:.5rem .75rem;color:#64748b;white-space:nowrap">{{ $b->trip?->scheduled_at?->format('d/m/Y H:i') ?? '—' }}</td>
        <td style="padding:.5rem .75rem;color:#64748b;text-align:right">{{ number_format($b->distance_km,1) }} km</td>
        <td style="padding:.5rem .75rem;text-align:right;font-weight:700;color:#10b981">£{{ number_format($b->fare_share,2) }}</td>
        <td style="padding:.5rem .75rem;text-align:right;font-weight:700;color:{{ $hc ? '#92400e' : '#1e293b' }}">
          £{{ number_format($b->trip?->fareAllocation?->total_fare ?? 0,2) }}
        </td>
        <td style="padding:.5rem .75rem;text-align:center">
          @if($hc)<span style="font-size:12px">⚠</span>@else <span style="color:#10b981;font-size:12px">✓</span>@endif
        </td>
        <td style="padding:.5rem .75rem">
          <span style="font-size:10px;padding:2px 7px;border-radius:9999px;background:{{ $sc }}20;color:{{ $sc }};font-weight:700">{{ ucfirst($b->status) }}</span>
        </td>
      </tr>
      @empty
      <tr><td colspan="12" style="padding:3rem;text-align:center;color:#94a3b8">No bookings found for the selected period.</td></tr>
      @endforelse
    </tbody>
  </table>
</div>

<div style="margin-top:1rem">{{ $bookings->links() }}</div>
@endsection
