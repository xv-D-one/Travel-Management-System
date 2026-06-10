@extends('tms.layout')
@section('title', 'Add New Staff — NSG TMS')

@section('content')
<div class="page-header" style="margin-bottom:1.5rem">
  <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.25rem">
    <a href="{{ route('tms.nurses.index') }}" style="color:#6366f1;font-size:13px;text-decoration:none">← Back to Staff</a>
  </div>
  <h1 style="margin:0;font-size:1.4rem;font-weight:700">Add New Staff Member</h1>
  <p style="margin:4px 0 0;color:#718096;font-size:13px">Fill in the staff member's details. Home address will be geocoded automatically.</p>
</div>

<form method="POST" action="{{ route('tms.nurses.store') }}" id="create-nurse-form">
@csrf

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem">

  {{-- Personal Information --}}
  <div class="glass-card" style="padding:1.5rem">
    <h2 style="font-size:13px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.05em;margin:0 0 1.25rem">Personal Information</h2>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Full Name *</label>
        <input type="text" name="full_name" class="form-input" required value="{{ old('full_name') }}" placeholder="Surname FIRSTNAME">
      </div>
      <div class="form-group">
        <label class="form-label">Employee ID</label>
        <input type="text" name="employee_id" class="form-input" value="{{ old('employee_id') }}" placeholder="NSE001">
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Gender *</label>
        <select name="gender" class="form-select" required>
          <option value="">— Select —</option>
          <option value="Male"   @selected(old('gender')==='Male')>Male</option>
          <option value="Female" @selected(old('gender')==='Female')>Female</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Working Type *</label>
        <select name="working_type" class="form-select" required>
          <option value="Part Time" @selected(old('working_type')==='Part Time')>Part Time</option>
          <option value="Full Time" @selected(old('working_type')==='Full Time')>Full Time</option>
        </select>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Phone</label>
        <input type="text" name="phone" class="form-input" value="{{ old('phone') }}" placeholder="+44 7xxx xxxxxx">
      </div>
      <div class="form-group">
        <label class="form-label">WhatsApp</label>
        <input type="text" name="whatsapp_number" class="form-input" value="{{ old('whatsapp_number') }}">
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">NI Number</label>
        <input type="text" name="ni_number" class="form-input" value="{{ old('ni_number') }}" placeholder="AB123456C">
      </div>
      <div class="form-group">
        <label class="form-label">Max Hours/Week *</label>
        <input type="number" name="max_hours_week" class="form-input" required value="{{ old('max_hours_week', 40) }}" min="0" max="168">
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label" style="display:flex;align-items:center;gap:.5rem">
          <input type="hidden" name="is_permanent" value="0">
          <input type="checkbox" name="is_permanent" value="1" @checked(old('is_permanent')==='1') style="accent-color:#4f46e5">
          Permanent Staff
        </label>
      </div>
      <div class="form-group">
        <label class="form-label" style="display:flex;align-items:center;gap:.5rem">
          <input type="hidden" name="covid_pass" value="0">
          <input type="checkbox" name="covid_pass" value="1" @checked(old('covid_pass')==='1') style="accent-color:#4f46e5">
          COVID Pass Verified
        </label>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">First Vaccine</label>
        <input type="date" name="first_vaccine_dose" class="form-input" value="{{ old('first_vaccine_dose') }}">
      </div>
      <div class="form-group">
        <label class="form-label">Second Vaccine</label>
        <input type="date" name="second_vaccine_dose" class="form-input" value="{{ old('second_vaccine_dose') }}">
      </div>
    </div>
  </div>

  {{-- Employment & Transport --}}
  <div style="display:flex;flex-direction:column;gap:1.25rem">

    <div class="glass-card" style="padding:1.5rem">
      <h2 style="font-size:13px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.05em;margin:0 0 1.25rem">Employment Details</h2>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Company Assigned *</label>
          <input type="text" name="company_assigned" class="form-input" required value="{{ old('company_assigned', 'Wonder Staff') }}">
        </div>
        <div class="form-group">
          <label class="form-label">Booking Team *</label>
          <input type="text" name="booking_team" class="form-input" required value="{{ old('booking_team') }}" placeholder="A - Team">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Home Branch</label>
          <input type="text" name="home_branch" class="form-input" value="{{ old('home_branch') }}" placeholder="Yeovil">
        </div>
        <div class="form-group">
          <label class="form-label">Zone</label>
          <input type="text" name="zone" class="form-input" value="{{ old('zone') }}" placeholder="Yeovil - Center">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Band</label>
          <select name="band" class="form-select">
            <option value="">— Select —</option>
            @foreach(['NHA','Band 2','Band 3','Band 4','Band 5','Band 6','Band 7'] as $b)
              <option value="{{ $b }}" @selected(old('band')===$b)>{{ $b }}</option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Tier</label>
          <select name="tier" class="form-select">
            <option value="">— Select —</option>
            @foreach(['Tier 1','Tier 2','Tier 3','Tier 4'] as $t)
              <option value="{{ $t }}" @selected(old('tier')===$t)>{{ $t }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Preferred Shift *</label>
          <select name="preferred_shift" class="form-select" required>
            @foreach(['Day','Night','Both','Early','Late','Longday','Half Night','SLP Night','HC Shift','Live-in'] as $s)
              <option value="{{ $s }}" @selected(old('preferred_shift')===$s)>{{ $s }}</option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Payment Mode</label>
          <select name="payment_mode" class="form-select">
            <option value="">— Select —</option>
            @foreach(['Payee','PAYE','Umbrella','Ltd Company'] as $p)
              <option value="{{ $p }}" @selected(old('payment_mode')===$p)>{{ $p }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Mode of Transport *</label>
        <select name="mode_of_transport" class="form-select" required>
          @foreach(['Self Transport','Required','Public Transport','Bike'] as $m)
            <option value="{{ $m }}" @selected(old('mode_of_transport')===$m)>{{ $m }}</option>
          @endforeach
        </select>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Organisation</label>
          <select name="org_id" class="form-select">
            @foreach($orgs as $o)
              <option value="{{ $o->id }}" @selected(old('org_id') == $o->id)>{{ $o->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Hospital</label>
          <select name="hospital_id" class="form-select" id="hospital-select" onchange="updateCluster(this)">
            <option value="">— None —</option>
            @foreach($hospitals as $h)
              <option value="{{ $h->id }}" data-cluster="{{ $h->cluster_id }}" @selected(old('hospital_id') == $h->id)>{{ $h->name }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Cluster</label>
        <select name="cluster_id" class="form-select" id="cluster-select">
          <option value="">— Auto-assigned from hospital —</option>
          @foreach($clusters as $c)
            <option value="{{ $c->id }}" @selected(old('cluster_id') == $c->id)>{{ $c->name }}</option>
          @endforeach
        </select>
      </div>
    </div>

    {{-- Home Address --}}
    <div class="glass-card" style="padding:1.5rem">
      <h2 style="font-size:13px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.05em;margin:0 0 1.25rem">Home Address (Pickup Point)</h2>
      <div class="form-group" style="margin-bottom:.75rem">
        <label class="form-label">Home Address *</label>
        <input type="text" name="home_address" class="form-input" required value="{{ old('home_address') }}" placeholder="14 Baker Street, London NW1 5RT">
        <small style="color:#94a3b8;font-size:11px">Coordinates will be geocoded from this address automatically</small>
      </div>
      <div class="form-row">
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label">Lat (optional)</label>
          <input type="number" step="any" name="home_lat" class="form-input" value="{{ old('home_lat') }}" placeholder="51.5226">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label">Lng (optional)</label>
          <input type="number" step="any" name="home_lng" class="form-input" value="{{ old('home_lng') }}" placeholder="-0.1571">
        </div>
      </div>
    </div>

    {{-- Notes --}}
    <div class="glass-card" style="padding:1.5rem">
      <h2 style="font-size:13px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.05em;margin:0 0 1.25rem">Notes</h2>
      <div class="form-group" style="margin-bottom:.75rem">
        <label class="form-label">Quick Notes</label>
        <textarea name="quick_notes" class="form-input" rows="2" style="resize:vertical">{{ old('quick_notes') }}</textarea>
      </div>
      <div class="form-group" style="margin-bottom:0">
        <label class="form-label">Onboarding Steps</label>
        <textarea name="onboarding_steps" class="form-input" rows="2" style="resize:vertical">{{ old('onboarding_steps') }}</textarea>
      </div>
    </div>
  </div>
</div>

<div style="display:flex;justify-content:flex-end;gap:.75rem;margin-top:1.5rem">
  <a href="{{ route('tms.nurses.index') }}" class="btn btn-secondary">Cancel</a>
  <button type="submit" class="btn btn-primary" id="btn-save">Add Staff Member</button>
</div>

</form>

@if($errors->any())
<div class="alert alert-error" style="margin-top:1rem">
  <ul style="margin:0;padding-left:1.2rem">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
</div>
@endif
@endsection

@push('scripts')
<script>
const hospitalClusters = {!! json_encode($hospitals->pluck('cluster_id','id')) !!};

function updateCluster(sel) {
  const hospitalId = sel.value;
  const clusterId = hospitalClusters[hospitalId];
  if (clusterId) {
    const clusterSelect = document.getElementById('cluster-select');
    const opt = clusterSelect.querySelector(`option[value="${clusterId}"]`);
    if (opt) clusterSelect.value = clusterId;
  }
}
</script>
@endpush
