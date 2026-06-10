@extends('tms.layout')

@section('title', 'Dashboard — NSG TMS')

@push('head')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
  .analytics-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--sp-md);
    margin-bottom: var(--sp-lg);
  }
  @media (max-width: 900px) {
    .analytics-grid { grid-template-columns: 1fr; }
  }
  .chart-card {
    background: var(--tms-glass);
    border: 1px solid var(--tms-glass-edge);
    border-radius: var(--r-lg);
    backdrop-filter: blur(18px);
    padding: var(--sp-lg);
  }
  .chart-title {
    font-size: var(--text-xs);
    font-weight: 700;
    color: var(--tms-text-muted);
    text-transform: uppercase;
    letter-spacing: 0.06em;
    margin-bottom: var(--sp-md);
    display: flex;
    align-items: center;
    justify-content: space-between;
  }
  .chart-canvas-wrap { position: relative; height: 200px; }
  .stat-chip {
    background: rgba(255,255,255,0.06);
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: var(--r-full);
    padding: 2px 10px;
    font-size: 10px;
    font-weight: 700;
    color: var(--tms-text-muted);
  }
</style>
@endpush

@section('content')

{{-- Page Header --}}
<div class="page-header" style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:var(--sp-md)">
  <div>
    <h1>NSG TMS — Dashboard</h1>
    <p>Live overview — bookings, trips, fare, and cluster activity</p>
  </div>
  <div style="display:flex;gap:var(--sp-sm);align-items:center">
    <span class="phase-badge">Phase 2</span>
    <a href="{{ route('tms.book') }}" class="btn btn-primary" id="dash-btn-book-hero" style="font-size:var(--text-sm)">
      + New Booking
    </a>
  </div>
</div>

{{-- KPI Cards --}}
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:var(--sp-md);margin-bottom:var(--sp-lg)">

  <div class="glass-card kpi-card" style="background:linear-gradient(135deg,hsla(210,100%,58%,0.08),hsla(210,100%,58%,0.03))">
    <div class="kpi-icon" style="background:linear-gradient(135deg,var(--tms-accent),hsl(210,100%,45%))">🚌</div>
    <div>
      <div class="kpi-label">Active Trips</div>
      <div class="kpi-value" style="color:var(--tms-accent)">{{ $totalTrips }}</div>
      @if($tripsToday > 0)
        <div style="font-size:10px;color:var(--tms-accent);margin-top:4px">{{ $tripsToday }} today</div>
      @endif
    </div>
  </div>

  <div class="glass-card kpi-card" style="background:linear-gradient(135deg,hsla(158,72%,46%,0.08),hsla(158,72%,46%,0.03))">
    <div class="kpi-icon" style="background:linear-gradient(135deg,var(--tms-green),hsl(158,72%,36%))">📋</div>
    <div>
      <div class="kpi-label">Confirmed Bookings</div>
      <div class="kpi-value" style="color:var(--tms-green)">{{ $totalBookings }}</div>
    </div>
  </div>

  <div class="glass-card kpi-card" style="background:linear-gradient(135deg,hsla(265,80%,65%,0.08),hsla(265,80%,65%,0.03))">
    <div class="kpi-icon" style="background:linear-gradient(135deg,var(--tms-purple),hsl(265,80%,50%))">👤</div>
    <div>
      <div class="kpi-label">Active Nurses</div>
      <div class="kpi-value" style="color:var(--tms-purple)">{{ $totalNurses }}</div>
    </div>
  </div>

  <div class="glass-card kpi-card" style="background:linear-gradient(135deg,hsla(40,100%,60%,0.08),hsla(40,100%,60%,0.03))">
    <div class="kpi-icon" style="background:linear-gradient(135deg,var(--tms-amber),hsl(40,100%,45%))">🚗</div>
    <div>
      <div class="kpi-label">Active Drivers</div>
      <div class="kpi-value" style="color:var(--tms-amber)">{{ $totalDrivers }}</div>
    </div>
  </div>

  <div class="glass-card kpi-card" style="background:linear-gradient(135deg,hsla(158,72%,46%,0.06),hsla(210,100%,58%,0.06))">
    <div class="kpi-icon" style="background:linear-gradient(135deg,var(--tms-green),var(--tms-accent))">£</div>
    <div>
      <div class="kpi-label">Fare Collected Today</div>
      <div class="kpi-value" style="color:var(--tms-green)">£{{ number_format($fareToday, 2) }}</div>
    </div>
  </div>

  <div class="glass-card kpi-card" style="background:linear-gradient(135deg,hsla(0,80%,65%,0.06),hsla(0,80%,65%,0.02))">
    <div class="kpi-icon" style="background:linear-gradient(135deg,hsl(0,70%,55%),hsl(0,60%,40%))">✓</div>
    <div>
      <div class="kpi-label">Completed Trips</div>
      <div class="kpi-value" style="color:hsl(158,72%,50%)">{{ $completedTrips }}</div>
      @if($cancelledTrips > 0)
        <div style="font-size:10px;color:var(--tms-text-dim);margin-top:4px">{{ $cancelledTrips }} cancelled</div>
      @endif
    </div>
  </div>

</div>

{{-- Analytics Charts Grid --}}
<div class="analytics-grid">

  {{-- Chart 1: Trips per day --}}
  <div class="chart-card">
    <div class="chart-title">
      Trips — Last 7 Days
      <span class="stat-chip">Line</span>
    </div>
    <div class="chart-canvas-wrap">
      <canvas id="chart-trips-day"></canvas>
    </div>
  </div>

  {{-- Chart 2: Revenue by cluster --}}
  <div class="chart-card">
    <div class="chart-title">
      Revenue by Cluster
      <span class="stat-chip">Bar</span>
    </div>
    <div class="chart-canvas-wrap">
      <canvas id="chart-revenue-cluster"></canvas>
    </div>
  </div>

  {{-- Chart 3: Booking status doughnut --}}
  <div class="chart-card" style="display:flex;flex-direction:column">
    <div class="chart-title">
      Booking Status Distribution
      <span class="stat-chip">Doughnut</span>
    </div>
    <div style="display:flex;align-items:center;gap:var(--sp-lg);flex:1">
      <div style="position:relative;width:160px;height:160px;flex-shrink:0">
        <canvas id="chart-status"></canvas>
      </div>
      <div id="status-legend" style="display:flex;flex-direction:column;gap:8px;font-size:var(--text-xs)"></div>
    </div>
  </div>

  {{-- Quick Actions panel --}}
  <div class="chart-card" style="display:flex;flex-direction:column;gap:var(--sp-md)">
    <div class="chart-title">Quick Actions</div>
    <a href="{{ route('tms.book') }}" class="btn btn-primary" id="dash-btn-book" style="width:100%;justify-content:center;text-align:center">
      📅 &nbsp; New Nurse Booking
    </a>
    <a href="{{ route('tms.trips.index') }}" class="btn btn-secondary" id="dash-btn-trips" style="width:100%;justify-content:center;text-align:center">
      🚌 &nbsp; View All Trips
    </a>
    <a href="{{ route('tms.nurses.index') }}" class="btn btn-secondary" id="dash-btn-staff" style="width:100%;justify-content:center;text-align:center">
      👤 &nbsp; Staff Directory
    </a>
    @if(auth()->user()->isAdmin())
    <a href="{{ route('tms.drivers.index') }}" class="btn btn-secondary" id="dash-btn-drivers" style="width:100%;justify-content:center;text-align:center">
      🚗 &nbsp; Manage Drivers
    </a>
    <a href="{{ route('tms.reports.index') }}" class="btn btn-secondary" id="dash-btn-reports" style="width:100%;justify-content:center;text-align:center">
      📈 &nbsp; Reports & Export
    </a>
    @endif
  </div>

</div>

{{-- Recent Bookings table --}}
<div class="glass-card" style="padding:var(--sp-lg)">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--sp-md)">
    <h2 style="font-size:var(--text-base);font-weight:600;color:var(--tms-text-muted);text-transform:uppercase;letter-spacing:0.05em">Recent Bookings</h2>
    <span style="font-size:var(--text-xs);color:var(--tms-text-dim)">Last 10</span>
  </div>

  @if($recentBookings->isEmpty())
    <div style="text-align:center;color:var(--tms-text-dim);padding:var(--sp-xl);font-size:var(--text-sm)">
      No bookings yet. <a href="{{ route('tms.book') }}" style="color:var(--tms-accent)">Create the first booking →</a>
    </div>
  @else
    <div style="overflow-x:auto">
      <table style="width:100%;border-collapse:collapse;font-size:var(--text-sm)">
        <thead>
          <tr style="border-bottom:1px solid var(--tms-border);color:var(--tms-text-muted)">
            <th style="padding:var(--sp-sm) 0;text-align:left;font-weight:500;font-size:var(--text-xs)">Ref</th>
            <th style="padding:var(--sp-sm) 0;text-align:left;font-weight:500;font-size:var(--text-xs)">Nurse</th>
            <th style="padding:var(--sp-sm) 0;text-align:left;font-weight:500;font-size:var(--text-xs)">Trip ID</th>
            <th style="padding:var(--sp-sm) 0;text-align:left;font-weight:500;font-size:var(--text-xs)">Direction</th>
            <th style="padding:var(--sp-sm) 0;text-align:left;font-weight:500;font-size:var(--text-xs)">Scheduled</th>
            <th style="padding:var(--sp-sm) 0;text-align:left;font-weight:500;font-size:var(--text-xs)">Status</th>
            <th style="padding:var(--sp-sm) 0;text-align:right;font-weight:500;font-size:var(--text-xs)">Fare Share</th>
          </tr>
        </thead>
        <tbody>
          @foreach($recentBookings as $b)
            <tr style="border-bottom:1px solid rgba(255,255,255,0.04);transition:background 0.1s"
                onmouseover="this.style.background='rgba(255,255,255,0.02)'"
                onmouseout="this.style.background='transparent'">
              <td style="padding:10px 0;font-family:monospace;font-size:var(--text-xs);color:var(--tms-text-muted)">
                <a href="{{ route('tms.confirmation', $b->booking_ref) }}" style="color:var(--tms-accent);text-decoration:none">{{ $b->booking_ref }}</a>
              </td>
              <td style="padding:10px 0;font-weight:600;font-size:var(--text-sm)">{{ $b->nurse?->full_name ?? '—' }}</td>
              <td style="padding:10px 0;font-family:monospace;color:var(--tms-text-muted);font-size:var(--text-xs)">
                {{ $b->nurse_trip_id ?? $b->trip?->trip_id ?? '—' }}
              </td>
              <td style="padding:10px 0;font-size:var(--text-xs)">
                @php $dir = $b->direction ?? 'inbound'; @endphp
                <span style="background:{{ $dir === 'outbound' ? 'rgba(255,152,0,0.15)' : 'rgba(51,153,255,0.12)' }};color:{{ $dir === 'outbound' ? '#ff9800' : 'var(--tms-accent)' }};padding:2px 8px;border-radius:var(--r-full);font-size:10px;font-weight:600;text-transform:capitalize">
                  {{ $dir === 'outbound' ? '↩ Outbound' : '↪ Inbound' }}
                </span>
              </td>
              <td style="padding:10px 0;font-size:var(--text-xs);color:var(--tms-text-muted)">
                {{ $b->trip?->scheduled_at?->format('d M, H:i') ?? '—' }}
              </td>
              <td style="padding:10px 0">
                <span class="pcard-status status-{{ $b->status }}" style="font-size:10px">{{ $b->status }}</span>
              </td>
              <td style="padding:10px 0;text-align:right;font-weight:700;color:var(--tms-green)">£{{ number_format($b->fare_share, 2) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</div>

@endsection

@push('scripts')
<script>
const CHART_DEFAULTS = {
  font: { family: "'Inter', system-ui, sans-serif" },
  color: 'rgba(160,174,192,0.7)',
};
Chart.defaults.font.family = CHART_DEFAULTS.font.family;
Chart.defaults.color = CHART_DEFAULTS.color;

const gridColor = 'rgba(255,255,255,0.05)';

// ── Chart 1: Trips per day ─────────────────────────────────────────────────
const tripsPerDay = @json($tripsPerDay);
(function() {
  const ctx = document.getElementById('chart-trips-day');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'line',
    data: {
      labels: Object.keys(tripsPerDay),
      datasets: [{
        label: 'Trips',
        data: Object.values(tripsPerDay),
        borderColor: '#3399ff',
        backgroundColor: 'rgba(51,153,255,0.08)',
        pointBackgroundColor: '#3399ff',
        pointRadius: 4,
        tension: 0.4,
        fill: true,
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { color: gridColor }, ticks: { font: { size: 10 } } },
        y: { grid: { color: gridColor }, ticks: { stepSize: 1, font: { size: 10 } }, beginAtZero: true },
      }
    }
  });
})();

// ── Chart 2: Revenue by cluster ────────────────────────────────────────────
const revenueByCluster = @json($revenueByCluster);
(function() {
  const ctx = document.getElementById('chart-revenue-cluster');
  if (!ctx) return;
  const palette = ['#3399ff','#22c55e','#a78bfa','#fb923c','#f43f5e','#06b6d4'];
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: Object.keys(revenueByCluster),
      datasets: [{
        label: '£ Revenue',
        data: Object.values(revenueByCluster),
        backgroundColor: palette.slice(0, Object.keys(revenueByCluster).length),
        borderRadius: 6,
        borderSkipped: false,
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { color: gridColor }, ticks: { font: { size: 9 } } },
        y: { grid: { color: gridColor }, ticks: { font: { size: 10 }, callback: v => '£' + v.toFixed(0) }, beginAtZero: true },
      }
    }
  });
})();

// ── Chart 3: Status distribution doughnut ──────────────────────────────────
const statusCounts = @json($bookingStatusCounts);
(function() {
  const ctx = document.getElementById('chart-status');
  if (!ctx) return;

  const statusColors = {
    confirmed: '#22c55e',
    pending:   '#3399ff',
    cancelled: '#ef4444',
    no_show:   '#f97316',
  };
  const labels = Object.keys(statusCounts);
  const values = Object.values(statusCounts);
  const colors = labels.map(l => statusColors[l] || '#94a3b8');

  new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels,
      datasets: [{ data: values, backgroundColor: colors, borderWidth: 2, borderColor: 'transparent', hoverOffset: 6 }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      cutout: '68%',
      plugins: { legend: { display: false } },
    }
  });

  // Custom legend
  const legend = document.getElementById('status-legend');
  if (legend) {
    legend.innerHTML = labels.map((l, i) => `
      <div style="display:flex;align-items:center;gap:8px">
        <span style="width:10px;height:10px;border-radius:50%;background:${colors[i]};flex-shrink:0"></span>
        <span style="color:var(--tms-text-muted);text-transform:capitalize">${l.replace('_',' ')}</span>
        <span style="margin-left:auto;font-weight:700;color:var(--tms-text)">${values[i]}</span>
      </div>
    `).join('');
  }
})();
</script>
@endpush
