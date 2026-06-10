@extends('tms.layout')
@section('title', 'Hospitals — NSG TMS')

@push('head')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
@endpush

@section('content')
<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem">
  <div>
    <h1 style="margin:0;font-size:1.4rem;font-weight:700">Hospital Management</h1>
    <p style="margin:4px 0 0;color:#718096;font-size:13px">Manage hospital sites and their cluster assignments</p>
  </div>
  <div style="display:flex;gap:.5rem">
    <button onclick="reclusterAll()" class="btn btn-secondary" id="btn-recluster" style="font-size:13px">🔄 Re-cluster All</button>
    <button onclick="document.getElementById('add-hospital-modal').style.display='flex'" class="btn btn-primary" id="btn-add-hospital" style="font-size:13px">+ Add Hospital</button>
  </div>
</div>

{{-- Cluster Threshold Slider --}}
<div class="glass-card" style="padding:1rem 1.25rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
  <span style="font-size:12px;font-weight:700;color:#475569;white-space:nowrap">Cluster Radius:</span>
  <input type="range" id="threshold-slider" min="1" max="30" value="5" step="0.5" style="flex:1;min-width:120px;accent-color:#4f46e5" oninput="document.getElementById('threshold-val').textContent=this.value+' km'">
  <span id="threshold-val" style="font-size:13px;font-weight:700;color:#4f46e5;width:50px">5 km</span>
  <button onclick="applyThreshold()" class="btn btn-primary" style="font-size:12px;padding:.35rem .8rem">Apply</button>
  <div id="recluster-msg" style="font-size:12px;color:#10b981"></div>
</div>

{{-- Grid: Table + Map --}}
<div style="display:grid;grid-template-columns:1.4fr 1fr;gap:1.25rem;align-items:start">

  {{-- Hospitals Table --}}
  <div class="glass-card" style="padding:0;overflow:hidden">
    <table style="width:100%;border-collapse:collapse;font-size:13px">
      <thead>
        <tr style="background:rgba(0,0,0,0.04);border-bottom:1px solid #e2e8f0">
          @foreach(['Hospital', 'Address', 'Cluster', 'Coordinates', 'Status', ''] as $h)
          <th style="padding:.75rem 1rem;text-align:left;font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;letter-spacing:.04em">{{ $h }}</th>
          @endforeach
        </tr>
      </thead>
      <tbody>
        @forelse($hospitals as $h)
        <tr style="border-bottom:1px solid #f1f5f9;transition:background .15s" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background=''">
          <td style="padding:.75rem 1rem;font-weight:600;color:#1e293b">{{ $h->name }}</td>
          <td style="padding:.75rem 1rem;color:#64748b;font-size:12px;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="{{ $h->address }}">{{ $h->address }}</td>
          <td style="padding:.75rem 1rem;font-size:12px">
            <span style="background:#ede9fe;color:#5b21b6;padding:2px 8px;border-radius:9999px;font-size:11px;font-weight:600">{{ $h->cluster?->name ?? 'Unclustered' }}</span>
          </td>
          <td style="padding:.75rem 1rem;font-size:11px;color:#94a3b8;font-family:monospace">
            @if($h->lat){{ number_format($h->lat,4) }}, {{ number_format($h->lng,4) }}@else —@endif
          </td>
          <td style="padding:.75rem 1rem">
            <span style="font-size:11px;padding:2px 8px;border-radius:9999px;background:{{ $h->is_active ? '#dcfce7' : '#fee2e2' }};color:{{ $h->is_active ? '#166534' : '#991b1b' }};font-weight:700">
              {{ $h->is_active ? 'Active' : 'Inactive' }}
            </span>
          </td>
          <td style="padding:.75rem 1rem;white-space:nowrap">
            <button onclick="editHospital({{ $h->id }}, '{{ addslashes($h->name) }}', '{{ addslashes($h->address) }}')" class="btn btn-secondary" style="padding:.25rem .6rem;font-size:11px">Edit</button>
            @if($h->is_active)
            <form method="POST" action="{{ route('tms.hospitals.destroy', $h->id) }}" style="display:inline" onsubmit="return confirm('Deactivate this hospital?')">
              @csrf
              <button type="submit" class="btn btn-secondary" style="padding:.25rem .6rem;font-size:11px;color:#ef4444;border-color:#ef4444">Deactivate</button>
            </form>
            @endif
          </td>
        </tr>
        @empty
        <tr><td colspan="6" style="padding:2rem;text-align:center;color:#94a3b8">No hospitals found. Add your first hospital.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>

  {{-- Leaflet Map --}}
  <div class="glass-card" style="padding:1.25rem">
    <h2 style="font-size:13px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.05em;margin:0 0 .75rem">Hospital Map</h2>
    <div id="hospital-map" style="height:380px;border-radius:8px;overflow:hidden;background:#e2e8f0"></div>
    <p style="font-size:11px;color:#94a3b8;margin:.5rem 0 0">Colours indicate cluster groups. Click a marker for details.</p>
  </div>
</div>

{{-- Add Hospital Modal --}}
<div id="add-hospital-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:12px;padding:2rem;width:480px;max-width:95vw;box-shadow:0 20px 60px rgba(0,0,0,.3)">
    <h2 style="margin:0 0 1.25rem;font-size:1.1rem;font-weight:700">Add New Hospital</h2>
    <form method="POST" action="{{ route('tms.hospitals.store') }}">
      @csrf
      <div class="form-group" style="margin-bottom:1rem">
        <label class="form-label">Hospital Name *</label>
        <input type="text" name="name" class="form-input" required placeholder="e.g. St Thomas' Hospital">
      </div>
      <div class="form-group" style="margin-bottom:1.25rem">
        <label class="form-label">Address * <small style="color:#94a3b8">(will be geocoded automatically)</small></label>
        <input type="text" name="address" class="form-input" required placeholder="e.g. Westminster Bridge Rd, London SE1 7EH">
      </div>
      <div style="display:flex;gap:.75rem;justify-content:flex-end">
        <button type="button" onclick="document.getElementById('add-hospital-modal').style.display='none'" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Add Hospital</button>
      </div>
    </form>
  </div>
</div>

{{-- Edit Hospital Modal --}}
<div id="edit-hospital-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:12px;padding:2rem;width:480px;max-width:95vw;box-shadow:0 20px 60px rgba(0,0,0,.3)">
    <h2 style="margin:0 0 1.25rem;font-size:1.1rem;font-weight:700">Edit Hospital</h2>
    <form id="edit-hospital-form" method="POST">
      @csrf
      <div class="form-group" style="margin-bottom:1rem">
        <label class="form-label">Hospital Name *</label>
        <input type="text" name="name" id="edit-name" class="form-input" required>
      </div>
      <div class="form-group" style="margin-bottom:1.25rem">
        <label class="form-label">Address *</label>
        <input type="text" name="address" id="edit-address" class="form-input" required>
      </div>
      <div style="display:flex;gap:.75rem;justify-content:flex-end">
        <button type="button" onclick="document.getElementById('edit-hospital-modal').style.display='none'" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

@if(session('success'))
  <div class="alert alert-success" style="position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;max-width:360px">{{ session('success') }}</div>
@endif
@endsection

@push('scripts')
<script>
const hospitals = {!! json_encode($hospitals->map(fn($h) => ['id'=>$h->id,'name'=>$h->name,'address'=>$h->address,'lat'=>$h->lat,'lng'=>$h->lng,'cluster'=>$h->cluster?->name])->values()) !!};
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

// ── Map ────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const map = L.map('hospital-map').setView([51.505, -0.12], 11);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution:'© OpenStreetMap' }).addTo(map);

  const clusterColors = ['#ef4444','#3b82f6','#10b981','#f59e0b','#8b5cf6','#06b6d4'];
  const clusterMap = {};
  let ci = 0;

  hospitals.forEach(h => {
    if (!h.lat || !h.lng) return;
    if (!clusterMap[h.cluster]) clusterMap[h.cluster] = clusterColors[ci++ % clusterColors.length];
    const color = clusterMap[h.cluster];

    L.circleMarker([h.lat, h.lng], { radius:10, color:'white', weight:2, fillColor:color, fillOpacity:.9 })
      .addTo(map)
      .bindPopup(`<b>${h.name}</b><br><small style="color:#64748b">${h.address}</small><br><small style="color:#5b21b6;font-weight:600">Cluster: ${h.cluster||'None'}</small>`);
  });
});

// ── Edit Hospital ──────────────────────────────────────────────────────────
function editHospital(id, name, address) {
  document.getElementById('edit-name').value = name;
  document.getElementById('edit-address').value = address;
  document.getElementById('edit-hospital-form').action = `/tms/hospitals/${id}/update`;
  document.getElementById('edit-hospital-modal').style.display = 'flex';
}

// ── Re-cluster ─────────────────────────────────────────────────────────────
async function reclusterAll() {
  const btn = document.getElementById('btn-recluster');
  btn.disabled = true; btn.textContent = '⏳ Clustering...';
  const res = await fetch('/tms/hospitals/recluster', {
    method:'POST', headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json'}
  });
  const d = await res.json();
  btn.disabled = false; btn.textContent = '🔄 Re-cluster All';
  if (d.success) { document.getElementById('recluster-msg').textContent = `✓ ${d.cluster_count} clusters created`; setTimeout(()=>location.reload(),1000); }
}

async function applyThreshold() {
  const km = document.getElementById('threshold-slider').value;
  const res = await fetch('/tms/clusters/threshold', {
    method:'POST',
    headers:{'X-CSRF-TOKEN':csrfToken,'Accept':'application/json','Content-Type':'application/json'},
    body: JSON.stringify({threshold_km: km})
  });
  const d = await res.json();
  if (d.success) { document.getElementById('recluster-msg').textContent = `✓ Threshold set to ${km}km, re-clustered`; setTimeout(()=>location.reload(),1000); }
}
</script>
@endpush
