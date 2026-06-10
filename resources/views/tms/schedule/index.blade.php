@extends('tms.layout')

@section('title', 'Schedule Configuration')

@section('content')

<div class="page-header" style="margin-bottom:var(--sp-md)">
  <h1>Signature House - Schedule Configuration</h1>
  <p>Configure shifts, time windows, breaks, and hour rules for role RGN</p>
</div>

@if(session('success'))
  <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="glass-card" style="padding:25px;border-radius:var(--r-sm)">
  <h2 style="font-size:var(--text-base);font-weight:700;color:var(--tms-accent);margin-bottom:20px;border-bottom:1px solid var(--tms-border);padding-bottom:10px">RGN Shift Schedule</h2>

  <div style="overflow-x:auto">
    <table style="width:100%;border-collapse:collapse;font-size:var(--text-sm)">
      <thead>
        <tr style="border-bottom:2px solid var(--tms-border);color:var(--tms-text-muted);text-align:left">
          <th style="padding:10px 4px;font-size:11px;font-weight:700;width:120px">Shift</th>
          <th style="padding:10px 4px;font-size:11px;font-weight:700">Start Time</th>
          <th style="padding:10px 4px;font-size:11px;font-weight:700">End Time</th>
          <th style="padding:10px 4px;font-size:11px;font-weight:700">Unit Break</th>
          <th style="padding:10px 4px;font-size:11px;font-weight:700">Staff Break</th>
          <th style="padding:10px 4px;font-size:11px;font-weight:700">Units Hours</th>
          <th style="padding:10px 4px;font-size:11px;font-weight:700">Staffs Hours</th>
          <th style="padding:10px 4px;font-size:11px;font-weight:700;text-align:center;width:100px">Actions</th>
        </tr>
      </thead>
      <tbody>
        @php
          // Color coding matching Screen 2
          $colors = [
            'Early'      => '#00bcd4',
            'Late'       => '#ffeb3b',
            'Longday'    => '#4caf50',
            'Night'      => '#ff9800',
            'Half Night' => '#9c27b0',
            'SLP Night'  => '#795548',
            'HC Shift'   => '#a1887f',
            'Live-in'    => '#5d4037',
          ];
        @endphp

        @foreach($shifts as $shift)
        <tr style="border-bottom:1px solid rgba(255,255,255,0.05)">
          <form action="{{ route('tms.schedule.save') }}" method="POST">
            @csrf
            <input type="hidden" name="shift_name" value="{{ $shift->shift_name }}">
            
            <td style="padding:12px 4px">
              <span style="background:{{ $colors[$shift->shift_name] ?? '#9e9e9e' }};color:#000;font-weight:700;padding:4px 8px;border-radius:2px;font-size:11px;display:inline-block;width:100px;text-align:center">
                {{ $shift->shift_name }}
              </span>
            </td>
            
            <td style="padding:12px 4px">
              <input type="text" name="start_time" class="form-input" style="padding:4px 8px;font-size:var(--text-xs);width:100px;background:rgba(255,255,255,0.02);border:1px solid var(--tms-border)" value="{{ $shift->start_time }}" placeholder="00:00">
            </td>

            <td style="padding:12px 4px">
              <input type="text" name="end_time" class="form-input" style="padding:4px 8px;font-size:var(--text-xs);width:100px;background:rgba(255,255,255,0.02);border:1px solid var(--tms-border)" value="{{ $shift->end_time }}" placeholder="00:00">
            </td>

            <td style="padding:12px 4px">
              <input type="text" name="unit_break" class="form-input" style="padding:4px 8px;font-size:var(--text-xs);width:100px;background:rgba(255,255,255,0.02);border:1px solid var(--tms-border)" value="{{ $shift->unit_break }}" placeholder="00:00">
            </td>

            <td style="padding:12px 4px">
              <input type="text" name="staff_break" class="form-input" style="padding:4px 8px;font-size:var(--text-xs);width:100px;background:rgba(255,255,255,0.02);border:1px solid var(--tms-border)" value="{{ $shift->staff_break }}" placeholder="00:00">
            </td>

            <td style="padding:12px 4px">
              <input type="number" name="units_hours" class="form-input" style="padding:4px 8px;font-size:var(--text-xs);width:80px;background:rgba(255,255,255,0.02);border:1px solid var(--tms-border)" value="{{ $shift->units_hours }}">
            </td>

            <td style="padding:12px 4px">
              <input type="number" name="staffs_hours" class="form-input" style="padding:4px 8px;font-size:var(--text-xs);width:80px;background:rgba(255,255,255,0.02);border:1px solid var(--tms-border)" value="{{ $shift->staffs_hours }}">
            </td>

            <td style="padding:12px 4px;text-align:center">
              <button type="submit" class="btn btn-primary" style="padding:4px 12px;font-size:11px;background:#0288d1;border:0;box-shadow:none">Save</button>
            </td>
          </form>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>

</div>

@endsection
