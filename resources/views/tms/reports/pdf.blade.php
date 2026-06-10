<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NSG TMS Report — {{ $dateFrom }} to {{ $dateTo }}</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: 'Segoe UI', Arial, sans-serif; color: #1e293b; font-size: 12px; line-height: 1.4; }
  .header { background: linear-gradient(135deg, #4f46e5, #7c3aed); color: white; padding: 1.5rem 2rem; margin-bottom: 1.5rem; }
  .header h1 { font-size: 1.4rem; font-weight: 800; margin-bottom: .25rem; }
  .header p { opacity: .85; font-size: 13px; }
  .header .meta { margin-top: .75rem; font-size: 11px; opacity: .7; }
  .kpi-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: .75rem; padding: 0 2rem 1.25rem; }
  .kpi-card { border: 1px solid #e2e8f0; border-radius: 8px; padding: .75rem; text-align: center; }
  .kpi-label { font-size: 9px; text-transform: uppercase; letter-spacing: .06em; color: #94a3b8; font-weight: 700; margin-bottom: 4px; }
  .kpi-val { font-size: 1.3rem; font-weight: 800; }
  .kpi-card.green .kpi-val { color: #10b981; }
  .kpi-card.amber .kpi-val { color: #f59e0b; }
  .kpi-card.purple .kpi-val { color: #4f46e5; }
  .section { padding: 0 2rem 2rem; }
  table { width: 100%; border-collapse: collapse; }
  th { background: #f8fafc; padding: .5rem .6rem; text-align: left; font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #718096; border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
  td { padding: .4rem .6rem; border-bottom: 1px solid #f1f5f9; }
  tr.high-cost td { background: #fffbeb; }
  .badge-hc { background: #fef3c7; color: #92400e; padding: 1px 5px; border-radius: 4px; font-size: 9px; font-weight: 700; border: 1px solid #fcd34d; }
  .badge-ok { color: #10b981; font-weight: 700; }
  .mono { font-family: monospace; font-size: 10px; }
  .footer { border-top: 1px solid #e2e8f0; padding: 1rem 2rem; font-size: 10px; color: #94a3b8; margin-top: 1rem; display: flex; justify-content: space-between; }
  @media print {
    @page { margin: 1cm; size: A4 landscape; }
    .no-print { display: none; }
    body { font-size: 10px; }
    .kpi-grid { break-inside: avoid; }
    tr { break-inside: avoid; }
  }
</style>
</head>
<body>

<div class="header">
  <h1>NSG Transport Management System — Fare Report</h1>
  <p>Period: {{ \Carbon\Carbon::parse($dateFrom)->format('d M Y') }} → {{ \Carbon\Carbon::parse($dateTo)->format('d M Y') }}</p>
  <div class="meta">Generated: {{ now()->format('d M Y, H:i') }} UTC</div>
</div>

<div class="kpi-grid">
  <div class="kpi-card purple">
    <div class="kpi-label">Total Trips</div>
    <div class="kpi-val">{{ $stats['total_trips'] }}</div>
  </div>
  <div class="kpi-card green">
    <div class="kpi-label">Total Fare</div>
    <div class="kpi-val">£{{ number_format($stats['total_fare'],2) }}</div>
  </div>
  <div class="kpi-card amber">
    <div class="kpi-label">⚠ High Cost Trips</div>
    <div class="kpi-val">{{ $stats['high_cost_trips'] }}</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Avg Nurses/Trip</div>
    <div class="kpi-val" style="color:#475569">{{ $stats['avg_nurses'] }}×</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">£{{ number_format($stats['threshold_gbp'], 0) }} Threshold</div>
    <div class="kpi-val" style="color:#475569">£{{ number_format($stats['threshold_gbp'], 2) }}</div>
  </div>
</div>

<div class="section">
  <table>
    <thead>
      <tr>
        <th>Booking Ref</th>
        <th>Nurse</th>
        <th>Hospital</th>
        <th>Dir</th>
        <th>Trip ID</th>
        <th>Driver</th>
        <th>Scheduled</th>
        <th style="text-align:right">Distance</th>
        <th style="text-align:right">Fare Share</th>
        <th style="text-align:right">Total Fare</th>
        <th>High Cost</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      @foreach($bookings as $b)
      @php $hc = $b->trip?->high_cost; @endphp
      <tr class="{{ $hc ? 'high-cost' : '' }}">
        <td class="mono">{{ $b->booking_ref }}</td>
        <td style="font-weight:600">{{ $b->nurse?->full_name ?? '—' }}</td>
        <td>{{ $b->hospital?->name ?? '—' }}</td>
        <td style="text-transform:capitalize">{{ $b->direction }}</td>
        <td class="mono">{{ $b->trip?->trip_id ?? '—' }}</td>
        <td>{{ $b->trip?->driver?->full_name ?? '—' }}</td>
        <td style="white-space:nowrap">{{ $b->trip?->scheduled_at?->format('d/m/Y H:i') ?? '—' }}</td>
        <td style="text-align:right">{{ number_format($b->distance_km,1) }} km</td>
        <td style="text-align:right;font-weight:700;color:#10b981">£{{ number_format($b->fare_share,2) }}</td>
        <td style="text-align:right;font-weight:700;color:{{ $hc ? '#92400e' : '#1e293b' }}">£{{ number_format($b->trip?->fareAllocation?->total_fare??0,2) }}</td>
        <td>@if($hc)<span class="badge-hc">⚠ HIGH</span>@else<span class="badge-ok">✓</span>@endif</td>
        <td style="text-transform:capitalize">{{ $b->status }}</td>
      </tr>
      @endforeach
    </tbody>
  </table>
</div>

<div class="footer">
  <span>NSG Transport Management System — Confidential</span>
  <span>Total records: {{ $bookings->count() }} | High cost trips: {{ $stats['high_cost_trips'] }} / {{ $stats['total_trips'] }}</span>
</div>

<div class="no-print" style="padding:1rem 2rem;text-align:center">
  <button onclick="window.print()" style="background:#4f46e5;color:white;border:none;padding:.6rem 1.5rem;border-radius:8px;cursor:pointer;font-size:14px;font-weight:600">🖨 Print / Save as PDF</button>
</div>

</body>
</html>
