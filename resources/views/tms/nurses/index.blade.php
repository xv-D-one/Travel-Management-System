@extends('tms.layout')

@section('title', 'Staff Directory — NSG TMS')

@section('content')

<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--sp-md)">
  <div>
    <h1>Staff Directory</h1>
    <p>Search, filter and manage all active nursing staff</p>
  </div>
  <div style="display:flex;gap:var(--sp-sm)">
    @if(auth()->user()->hasRole('admin', 'booking_agent'))
    <a href="{{ route('tms.nurses.create') }}" class="btn btn-primary" style="font-size:var(--text-sm)">+ Add Staff</a>
    @endif
  </div>
</div>

{{-- Search & Filter Bar --}}
<form method="GET" action="{{ route('tms.nurses.index') }}" id="filter-form">
<div class="glass-card" style="padding:var(--sp-md);margin-bottom:var(--sp-md)">
  <div style="display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:var(--sp-sm);align-items:end">
    <div>
      <label class="form-label" style="font-size:10px;text-transform:uppercase;letter-spacing:.04em">Search Name / Employee ID / Phone</label>
      <div style="position:relative">
        <span style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:var(--tms-text-dim);font-size:14px">🔍</span>
        <input type="text" name="search" id="staff-search" class="form-input"
               style="padding-left:34px;font-size:var(--text-sm)"
               value="{{ request('search') }}"
               placeholder="Type to search..."
               autocomplete="off">
      </div>
    </div>
    <div>
      <label class="form-label" style="font-size:10px;text-transform:uppercase;letter-spacing:.04em">Team</label>
      <select name="booking_team" class="form-select" style="font-size:var(--text-sm)">
        <option value="">All Teams</option>
        @foreach($teams as $team)
          <option value="{{ $team }}" {{ request('booking_team') === $team ? 'selected' : '' }}>{{ $team }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label class="form-label" style="font-size:10px;text-transform:uppercase;letter-spacing:.04em">Cluster</label>
      <select name="cluster_id" class="form-select" style="font-size:var(--text-sm)">
        <option value="">All Clusters</option>
        @foreach($clusters as $cluster)
          <option value="{{ $cluster->id }}" {{ request('cluster_id') == $cluster->id ? 'selected' : '' }}>{{ $cluster->name }}</option>
        @endforeach
      </select>
    </div>
    <div style="display:flex;gap:var(--sp-xs)">
      <button type="submit" class="btn btn-primary" style="padding:0.6rem 1.25rem;font-size:var(--text-sm)">Filter</button>
      <a href="{{ route('tms.nurses.index') }}" class="btn btn-secondary" style="padding:0.6rem 1rem;font-size:var(--text-sm)">Reset</a>
    </div>
  </div>
</div>
</form>

{{-- Staff Table --}}
<div class="glass-card" style="padding:var(--sp-lg)">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--sp-md)">
    <h2 style="font-size:var(--text-base);font-weight:600;color:var(--tms-text-muted);text-transform:uppercase;letter-spacing:0.05em">
      Staff ({{ $nurses->total() }})
    </h2>
    <div style="display:flex;gap:var(--sp-sm);align-items:center">
      <span id="live-search-count" style="font-size:var(--text-xs);color:var(--tms-text-dim)"></span>
    </div>
  </div>

  @if($nurses->isEmpty())
    <div style="text-align:center;padding:var(--sp-xl);color:var(--tms-text-dim)">
      <div style="font-size:2rem;margin-bottom:var(--sp-sm)">👤</div>
      <p>No staff found matching your search.</p>
      <a href="{{ route('tms.nurses.index') }}" style="color:var(--tms-accent)">Clear filters →</a>
    </div>
  @else
    <div style="overflow-x:auto">
      <table style="width:100%;border-collapse:collapse;font-size:var(--text-sm)" id="staff-table">
        <thead>
          <tr style="border-bottom:2px solid var(--tms-border);color:var(--tms-text-muted)">
            <th style="padding:10px 8px;text-align:left;font-size:var(--text-xs);font-weight:600;white-space:nowrap">Name</th>
            <th style="padding:10px 8px;text-align:left;font-size:var(--text-xs);font-weight:600">Emp. ID</th>
            <th style="padding:10px 8px;text-align:left;font-size:var(--text-xs);font-weight:600">Phone</th>
            <th style="padding:10px 8px;text-align:left;font-size:var(--text-xs);font-weight:600">Branch</th>
            <th style="padding:10px 8px;text-align:left;font-size:var(--text-xs);font-weight:600">Cluster</th>
            <th style="padding:10px 8px;text-align:center;font-size:var(--text-xs);font-weight:600">Shift</th>
            <th style="padding:10px 8px;text-align:center;font-size:var(--text-xs);font-weight:600">Transport</th>
            <th style="padding:10px 8px;text-align:center;font-size:var(--text-xs);font-weight:600">Perm.</th>
            <th style="padding:10px 8px;text-align:center;font-size:var(--text-xs);font-weight:600">Bookings</th>
            <th style="padding:10px 8px;text-align:center;font-size:var(--text-xs);font-weight:600">Actions</th>
          </tr>
        </thead>
        <tbody>
          @foreach($nurses as $nurse)
          <tr class="staff-row"
              data-name="{{ strtolower($nurse->full_name) }}"
              data-empid="{{ strtolower($nurse->employee_id) }}"
              style="border-bottom:1px solid rgba(255,255,255,0.05);transition:background .15s"
              onmouseover="this.style.background='rgba(255,255,255,0.025)'"
              onmouseout="this.style.background='transparent'">

            <td style="padding:12px 8px">
              <div style="display:flex;align-items:center;gap:10px">
                <div style="width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--tms-accent),var(--tms-purple));color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0">
                  {{ mb_strtoupper(mb_substr($nurse->full_name, 0, 1)) }}
                </div>
                <div>
                  <div style="font-weight:600;color:var(--tms-text);font-size:var(--text-sm)">{{ $nurse->full_name }}</div>
                  @if($nurse->hospital)
                    <div style="font-size:10px;color:var(--tms-text-dim);margin-top:1px">{{ $nurse->hospital->name }}</div>
                  @endif
                </div>
              </div>
            </td>

            <td style="padding:12px 8px;font-family:monospace;font-size:var(--text-xs);color:var(--tms-accent);font-weight:600">
              {{ $nurse->employee_id ?: '—' }}
            </td>

            <td style="padding:12px 8px;font-size:var(--text-xs);color:var(--tms-text-muted);white-space:nowrap">
              {{ $nurse->phone ?: '—' }}
            </td>

            <td style="padding:12px 8px;font-size:var(--text-xs);color:var(--tms-text-muted)">
              {{ $nurse->home_branch ?: '—' }}
            </td>

            <td style="padding:12px 8px">
              @if($nurse->cluster)
                <span style="background:rgba(51,153,255,0.12);color:var(--tms-accent);font-size:10px;padding:2px 8px;border-radius:var(--r-full);font-weight:500;white-space:nowrap">
                  {{ $nurse->cluster->name }}
                </span>
              @else
                <span style="color:var(--tms-text-dim);font-size:var(--text-xs)">—</span>
              @endif
            </td>

            <td style="padding:12px 8px;text-align:center">
              @php $shift = $nurse->preferred_shift ?? 'Day'; @endphp
              <span style="background:{{ $shift === 'Night' ? 'rgba(103,58,183,0.2)' : ($shift === 'Both' ? 'rgba(0,150,136,0.15)' : 'rgba(2,136,209,0.12)') }};color:{{ $shift === 'Night' ? '#b39ddb' : ($shift === 'Both' ? '#4db6ac' : 'var(--tms-accent)') }};font-size:9px;font-weight:700;padding:2px 7px;border-radius:var(--r-full);text-transform:uppercase">
                {{ $shift }}
              </span>
            </td>

            <td style="padding:12px 8px;text-align:center">
              @php $transport = strtoupper($nurse->mode_of_transport ?? ''); @endphp
              <span style="background:{{ str_contains($transport, 'REQUIRED') ? 'rgba(239,68,68,0.15)' : 'rgba(34,197,94,0.12)' }};color:{{ str_contains($transport, 'REQUIRED') ? '#f87171' : 'var(--tms-green)' }};font-size:9px;font-weight:700;padding:2px 7px;border-radius:var(--r-full)">
                {{ str_contains($transport, 'REQUIRED') ? 'REQUIRED' : 'SELF' }}
              </span>
            </td>

            <td style="padding:12px 8px;text-align:center;font-size:12px">
              @if($nurse->is_permanent)
                <span style="color:var(--tms-green);font-weight:700">✔</span>
              @else
                <span style="color:var(--tms-text-dim)">—</span>
              @endif
            </td>

            <td style="padding:12px 8px;text-align:center;font-family:monospace;font-size:var(--text-xs);color:var(--tms-text-muted)">
              {{ $nurse->bookings_count }}
            </td>

            <td style="padding:12px 8px;text-align:center">
              <div style="display:flex;gap:4px;justify-content:center">
                <button class="btn" style="background:rgba(51,153,255,0.12);color:var(--tms-accent);padding:4px 10px;font-size:10px;border-radius:4px;border:1px solid rgba(51,153,255,0.2)"
                        onclick="openAssignModal({{ $nurse->id }}, '{{ addslashes($nurse->full_name) }}')"
                        title="Assign to trip">
                  Assign
                </button>
                @if(auth()->user()->hasRole('admin', 'booking_agent'))
                <a href="{{ route('tms.nurses.edit', $nurse->id) }}"
                   class="btn" style="background:rgba(255,255,255,0.05);color:var(--tms-text-muted);padding:4px 10px;font-size:10px;border-radius:4px;border:1px solid var(--tms-border)"
                   title="Edit staff">
                  Edit
                </a>
                @endif
              </div>
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    {{-- Pagination --}}
    @if($nurses->hasPages())
    <div style="margin-top:var(--sp-md);display:flex;justify-content:center">
      {{ $nurses->links() }}
    </div>
    @endif
  @endif
</div>

{{-- Assign to Trip Modal --}}
<div id="assign-modal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.6);backdrop-filter:blur(4px);z-index:9999;align-items:center;justify-content:center">
  <div style="background:#1a1c23;border:1px solid var(--tms-border);border-radius:var(--r-lg);padding:var(--sp-xl);width:100%;max-width:480px;box-shadow:0 20px 60px rgba(0,0,0,0.5)">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--sp-lg)">
      <h2 style="font-size:var(--text-base);font-weight:700;margin:0">Assign to Trip</h2>
      <button onclick="closeAssignModal()" style="background:none;border:0;color:var(--tms-text-dim);font-size:20px;cursor:pointer;line-height:1">×</button>
    </div>

    <p style="font-size:var(--text-sm);color:var(--tms-text-muted);margin-bottom:var(--sp-md)">
      Assigning: <strong id="assign-nurse-name" style="color:var(--tms-text)">—</strong>
    </p>

    <form id="assign-form" action="{{ route('tms.nurses.assign') }}" method="POST">
      @csrf
      <input type="hidden" id="assign-nurse-id" name="nurse_id" value="">

      <div class="form-group">
        <label class="form-label">Select Open Trip</label>
        <select name="trip_id" id="assign-trip-select" class="form-select" style="font-size:var(--text-sm)">
          <option value="">— Assign to latest open slot —</option>
          @foreach($openTrips as $trip)
            <option value="{{ $trip->id }}">
              {{ $trip->trip_id }} — {{ $trip->cluster?->name ?? 'No cluster' }} — {{ $trip->scheduled_at?->format('d M H:i') ?? 'No date' }}
            </option>
          @endforeach
        </select>
        <div style="font-size:10px;color:var(--tms-text-dim);margin-top:4px">Leave blank to assign to the latest available open booking slot.</div>
      </div>

      <div style="display:flex;gap:var(--sp-sm);justify-content:flex-end;margin-top:var(--sp-lg)">
        <button type="button" class="btn btn-secondary" onclick="closeAssignModal()">Cancel</button>
        <button type="submit" class="btn btn-primary">Confirm Assignment</button>
      </div>
    </form>
  </div>
</div>

@endsection

@push('scripts')
<script>
  // Live client-side filter (instant, works alongside server-side pagination)
  const searchInput = document.getElementById('staff-search');
  const countEl     = document.getElementById('live-search-count');

  if (searchInput) {
    // Auto-submit on Enter (server filter)
    searchInput.addEventListener('keydown', function(e) {
      if (e.key === 'Enter') {
        document.getElementById('filter-form').submit();
      }
    });

    // Live highlight within current page
    searchInput.addEventListener('input', function() {
      const term = this.value.toLowerCase().trim();
      let visible = 0;
      document.querySelectorAll('.staff-row').forEach(row => {
        const name  = row.dataset.name;
        const empid = row.dataset.empid;
        const show  = !term || name.includes(term) || empid.includes(term);
        row.style.display = show ? '' : 'none';
        if (show) visible++;
      });
      if (countEl) {
        countEl.textContent = term ? `Showing ${visible} on this page` : '';
      }
    });
  }

  // Assign modal
  function openAssignModal(nurseId, nurseName) {
    document.getElementById('assign-nurse-id').value = nurseId;
    document.getElementById('assign-nurse-name').textContent = nurseName;
    document.getElementById('assign-modal').style.display = 'flex';
  }

  function closeAssignModal() {
    document.getElementById('assign-modal').style.display = 'none';
  }

  // Close on outside click
  document.getElementById('assign-modal')?.addEventListener('click', function(e) {
    if (e.target === this) closeAssignModal();
  });
</script>
@endpush
