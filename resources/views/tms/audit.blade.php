@extends('tms.layout')

@section('title', 'Audit Log — NSG TMS')

@section('content')

<div class="page-header" style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:var(--sp-md)">
  <div>
    <h1>Audit Log</h1>
    <p>Immutable record of all cluster changes, booking confirmations, and fare recalculations</p>
  </div>
  <a href="{{ route('tms.dashboard') }}" class="btn btn-secondary" style="font-size:var(--text-sm)">← Dashboard</a>
</div>

{{-- Filters --}}
<div class="glass-card" style="padding:var(--sp-md);margin-bottom:var(--sp-md)">
  <form method="GET" action="{{ route('tms.audit') }}" style="display:flex;gap:var(--sp-sm);align-items:flex-end;flex-wrap:wrap">
    <div style="flex:1;min-width:160px">
      <label class="form-label" for="entity_type">Entity Type</label>
      <select id="entity_type" name="entity_type" class="form-select" style="padding:0.5rem 0.8rem;font-size:var(--text-sm)">
        <option value="">All types</option>
        @foreach($entityTypes as $et)
          <option value="{{ $et }}" {{ request('entity_type') === $et ? 'selected' : '' }}>{{ ucfirst($et) }}</option>
        @endforeach
      </select>
    </div>
    <div style="flex:1;min-width:160px">
      <label class="form-label" for="action">Action</label>
      <input id="action" name="action" type="text" class="form-input" value="{{ request('action') }}"
             placeholder="e.g. booking_confirmed" style="padding:0.5rem 0.8rem;font-size:var(--text-sm)">
    </div>
    <div style="display:flex;gap:var(--sp-sm)">
      <button type="submit" class="btn btn-primary" style="font-size:var(--text-sm)">Filter</button>
      @if(request()->hasAny(['entity_type', 'action']))
        <a href="{{ route('tms.audit') }}" class="btn btn-secondary" style="font-size:var(--text-sm)">Clear</a>
      @endif
    </div>
  </form>
</div>

{{-- Log Table --}}
<div class="glass-card" style="padding:var(--sp-lg)">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--sp-md)">
    <h2 style="font-size:var(--text-base);font-weight:600;color:var(--tms-text-muted);text-transform:uppercase;letter-spacing:0.05em">
      Log Entries
    </h2>
    <span style="font-size:var(--text-xs);color:var(--tms-text-dim)">{{ $logs->total() }} total records</span>
  </div>

  @if($logs->isEmpty())
    <div style="text-align:center;color:var(--tms-text-dim);padding:var(--sp-xl);font-size:var(--text-sm)">
      No audit records found matching your filters.
    </div>
  @else
    <div style="overflow-x:auto">
      <table class="audit-table">
        <thead>
          <tr>
            <th>Timestamp</th>
            <th>Action</th>
            <th>Entity</th>
            <th>Performed By</th>
            <th>IP</th>
            <th>Changes</th>
          </tr>
        </thead>
        <tbody>
          @foreach($logs as $log)
            <tr>
              <td style="white-space:nowrap;color:var(--tms-text-muted)">
                {{ $log->created_at->format('d M Y') }}<br>
                <span style="font-size:10px;opacity:0.7">{{ $log->created_at->format('H:i:s') }}</span>
              </td>
              <td>
                <span class="audit-action {{ $log->action }}">{{ str_replace('_', ' ', $log->action) }}</span>
              </td>
              <td style="color:var(--tms-text)">
                <span style="font-family:monospace;font-size:var(--text-xs)">{{ $log->entity_type }}</span><br>
                <span style="font-size:10px;color:var(--tms-text-dim)">#{{ $log->entity_id }}</span>
              </td>
              <td style="color:var(--tms-text-muted);font-size:var(--text-xs)">{{ $log->performed_by ?? '—' }}</td>
              <td style="color:var(--tms-text-dim);font-family:monospace;font-size:10px">{{ $log->ip_address ?? '—' }}</td>
              <td style="max-width:300px">
                @if($log->new_value)
                  <details style="cursor:pointer">
                    <summary style="font-size:10px;color:var(--tms-accent);cursor:pointer;user-select:none">View changes</summary>
                    <div style="margin-top:6px;font-size:10px;font-family:monospace;background:rgba(0,0,0,0.3);padding:6px;border-radius:4px;overflow:auto;max-height:120px;white-space:pre">
@if($log->old_value)<span style="color:var(--tms-red)">- {{ json_encode($log->old_value, JSON_PRETTY_PRINT) }}</span>
@endif@if($log->new_value)<span style="color:var(--tms-green)">+ {{ json_encode($log->new_value, JSON_PRETTY_PRINT) }}</span>
@endif</div>
                  </details>
                @else
                  <span style="font-size:10px;color:var(--tms-text-dim)">—</span>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    {{-- Pagination --}}
    @if($logs->hasPages())
      <div style="margin-top:var(--sp-md);display:flex;justify-content:center;gap:var(--sp-sm);flex-wrap:wrap">
        @if($logs->onFirstPage())
          <span class="btn btn-secondary" style="opacity:0.4;font-size:var(--text-xs);padding:0.4rem 0.8rem">← Prev</span>
        @else
          <a href="{{ $logs->previousPageUrl() }}" class="btn btn-secondary" style="font-size:var(--text-xs);padding:0.4rem 0.8rem">← Prev</a>
        @endif

        <span style="font-size:var(--text-xs);color:var(--tms-text-muted);padding:0.4rem 0">
          Page {{ $logs->currentPage() }} of {{ $logs->lastPage() }}
        </span>

        @if($logs->hasMorePages())
          <a href="{{ $logs->nextPageUrl() }}" class="btn btn-secondary" style="font-size:var(--text-xs);padding:0.4rem 0.8rem">Next →</a>
        @else
          <span class="btn btn-secondary" style="opacity:0.4;font-size:var(--text-xs);padding:0.4rem 0.8rem">Next →</span>
        @endif
      </div>
    @endif
  @endif
</div>

@endsection
