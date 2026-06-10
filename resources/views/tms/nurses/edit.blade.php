@extends('tms.layout')

@section('title', 'Edit Staff — ' . $nurse->full_name)

@section('content')

<div class="page-header" style="margin-bottom:var(--sp-md)">
  <h1>Edit Staff — {{ $nurse->full_name }}</h1>
  <p>Update personal info, transport mode, shift preference, and database placement parameters</p>
</div>

<form action="{{ route('tms.nurses.update', $nurse->id) }}" method="POST">
  @csrf

  <div style="display:grid;grid-template-columns:1fr 3fr;gap:var(--sp-md);align-items:start">
    
    {{-- Left Column: Avatar & Login Credentials --}}
    <div style="display:flex;flex-direction:column;gap:var(--sp-md)">
      
      <div class="glass-card text-center" style="padding:20px;border-radius:var(--r-sm)">
        <div style="width:120px;height:120px;border-radius:50%;background:#e0e0e0;margin:0 auto 15px;display:flex;align-items:center;justify-content:center;border:3px solid var(--tms-accent);overflow:hidden;position:relative">
          {{-- Styled SVG icon representing profile photo --}}
          <span style="font-size:3rem;color:#757575">👤</span>
        </div>
        <div style="font-weight:700;font-size:var(--text-sm);color:var(--tms-text);margin-bottom:4px">{{ $nurse->full_name }}</div>
        <div style="font-size:var(--text-xs);color:var(--tms-text-dim);margin-bottom:12px">{{ $nurse->employee_id }}</div>
        
        <input type="file" id="photo" style="display:none">
        <label for="photo" class="btn btn-secondary" style="font-size:10px;padding:4px 8px;width:100%;justify-content:center">Choose file</label>
        <span style="font-size:9px;color:var(--tms-text-dim);display:block;margin-top:4px">No file chosen</span>
      </div>

      <div class="glass-card" style="padding:20px;border-radius:var(--r-sm)">
        <div style="font-weight:700;font-size:var(--text-xs);text-transform:uppercase;color:var(--tms-text-muted);margin-bottom:15px;border-bottom:1px solid var(--tms-border);padding-bottom:5px">Login Account</div>
        
        <div class="form-group">
          <label class="form-label" style="font-size:11px">Username</label>
          <input type="text" name="username" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('username', $nurse->username) }}">
        </div>

        <div class="form-group">
          <label class="form-label" style="font-size:11px">Password</label>
          <div style="display:flex;gap:4px">
            <input type="password" name="password_masked" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('password_masked', $nurse->password_masked) }}">
            <button type="button" class="btn btn-danger" style="padding:6px 12px;font-size:11px;background:#d32f2f;border:0" onclick="alert('Account revoked.')">Revoke</button>
          </div>
        </div>
      </div>

    </div>

    {{-- Right Column: Detailed Form --}}
    <div style="display:flex;flex-direction:column;gap:var(--sp-md)">
      
      {{-- Personal details card --}}
      <div class="glass-card" style="padding:25px;border-radius:var(--r-sm)">
        <div style="font-weight:700;font-size:var(--text-xs);text-transform:uppercase;color:var(--tms-accent);margin-bottom:20px;border-bottom:1px solid var(--tms-border);padding-bottom:8px">Personal Details</div>
        
        <div style="display:grid;grid-template-columns:repeat(3, 1fr);gap:15px">
          
          <div class="form-group">
            <label class="form-label" style="font-size:11px">Full Name</label>
            <input type="text" name="full_name" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('full_name', $nurse->full_name) }}" required>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Gender</label>
            <div style="display:flex;gap:15px;align-items:center;height:34px">
              <label style="font-size:var(--text-xs);color:var(--tms-text-muted);margin:0"><input type="radio" name="gender" value="Male" {{ old('gender', $nurse->gender) === 'Male' ? 'checked' : '' }}> Male</label>
              <label style="font-size:var(--text-xs);color:var(--tms-text-muted);margin:0"><input type="radio" name="gender" value="Female" {{ old('gender', $nurse->gender) === 'Female' ? 'checked' : '' }}> Female</label>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">WhatsApp Number</label>
            <input type="text" name="whatsapp_number" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('whatsapp_number', $nurse->whatsapp_number) }}">
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Mobile (Phone)</label>
            <input type="text" name="phone" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('phone', $nurse->phone) }}">
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Working Type</label>
            <select name="working_type" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="Part Time" {{ old('working_type', $nurse->working_type) === 'Part Time' ? 'selected' : '' }}>Part Time</option>
              <option value="Full Time" {{ old('working_type', $nurse->working_type) === 'Full Time' ? 'selected' : '' }}>Full Time</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Max Hours Per Week</label>
            <input type="number" name="max_hours_week" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('max_hours_week', $nurse->max_hours_week) }}">
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Is Permanent</label>
            <div style="display:flex;gap:15px;align-items:center;height:34px">
              <label style="font-size:var(--text-xs);color:var(--tms-text-muted);margin:0"><input type="radio" name="is_permanent" value="0" {{ old('is_permanent', $nurse->is_permanent) == 0 ? 'checked' : '' }}> No</label>
              <label style="font-size:var(--text-xs);color:var(--tms-text-muted);margin:0"><input type="radio" name="is_permanent" value="1" {{ old('is_permanent', $nurse->is_permanent) == 1 ? 'checked' : '' }}> Yes</label>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Responsible Colleague (RC)</label>
            <select name="responsible_colleague" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="Ava R">Ava R</option>
              <option value="John D">John D</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">NI Number</label>
            <input type="text" name="ni_number" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('ni_number', $nurse->ni_number) }}">
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">First Dose Vaccine</label>
            <input type="date" name="first_vaccine_dose" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ $nurse->first_vaccine_dose ? $nurse->first_vaccine_dose->format('Y-m-d') : '' }}">
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Second Dose Vaccine</label>
            <input type="date" name="second_vaccine_dose" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ $nurse->second_vaccine_dose ? $nurse->second_vaccine_dose->format('Y-m-d') : '' }}">
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Company Assigned</label>
            <select name="company_assigned" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="Wonder Staff" {{ old('company_assigned', $nurse->company_assigned) === 'Wonder Staff' ? 'selected' : '' }}>Wonder Staff</option>
              <option value="NursesGroup" {{ old('company_assigned', $nurse->company_assigned) === 'NursesGroup' ? 'selected' : '' }}>NursesGroup</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Home Type</label>
            <select name="home_type" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="HC Staff">HC Staff</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Covid Pass</label>
            <select name="covid_pass" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="0" {{ old('covid_pass', $nurse->covid_pass) == 0 ? 'selected' : '' }}>No</option>
              <option value="1" {{ old('covid_pass', $nurse->covid_pass) == 1 ? 'selected' : '' }}>Yes</option>
            </select>
          </div>

        </div>

      </div>

      {{-- Placement / Transport parameters card --}}
      <div class="glass-card" style="padding:25px;border-radius:var(--r-sm)">
        <div style="font-weight:700;font-size:var(--text-xs);text-transform:uppercase;color:var(--tms-accent);margin-bottom:20px;border-bottom:1px solid var(--tms-border);padding-bottom:8px">Placement &amp; Parameters</div>
        
        <div style="display:grid;grid-template-columns:repeat(3, 1fr);gap:15px">
          
          <div class="form-group">
            <label class="form-label" style="font-size:11px">Preferred Shift</label>
            <select name="preferred_shift" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="Night" {{ old('preferred_shift', $nurse->preferred_shift) === 'Night' ? 'selected' : '' }}>Night</option>
              <option value="Day" {{ old('preferred_shift', $nurse->preferred_shift) === 'Day' ? 'selected' : '' }}>Day</option>
              <option value="Both" {{ old('preferred_shift', $nurse->preferred_shift) === 'Both' ? 'selected' : '' }}>Both</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Booking Team</label>
            <select name="booking_team" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="A - Team" {{ old('booking_team', $nurse->booking_team) === 'A - Team' ? 'selected' : '' }}>A - Team</option>
              <option value="B - Team" {{ old('booking_team', $nurse->booking_team) === 'B - Team' ? 'selected' : '' }}>B - Team</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Mode Of Transport</label>
            <select name="mode_of_transport" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="Self Transport" {{ old('mode_of_transport', $nurse->mode_of_transport) === 'Self Transport' ? 'selected' : '' }}>Self Transport</option>
              <option value="Required" {{ old('mode_of_transport', $nurse->mode_of_transport) === 'Required' ? 'selected' : '' }}>Required</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Latitude</label>
            <input type="text" name="home_lat" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('home_lat', $nurse->home_lat) }}">
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Longitude</label>
            <input type="text" name="home_lng" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('home_lng', $nurse->home_lng) }}">
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Home Branch</label>
            <select name="home_branch" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="Yeovil" {{ old('home_branch', $nurse->home_branch) === 'Yeovil' ? 'selected' : '' }}>Yeovil</option>
              <option value="Poole" {{ old('home_branch', $nurse->home_branch) === 'Poole' ? 'selected' : '' }}>Poole</option>
              <option value="Salisbury" {{ old('home_branch', $nurse->home_branch) === 'Salisbury' ? 'selected' : '' }}>Salisbury</option>
              <option value="Bournemouth" {{ old('home_branch', $nurse->home_branch) === 'Bournemouth' ? 'selected' : '' }}>Bournemouth</option>
              <option value="Plymouth" {{ old('home_branch', $nurse->home_branch) === 'Plymouth' ? 'selected' : '' }}>Plymouth</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Zone</label>
            <select name="zone" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="Yeovil - Center" {{ old('zone', $nurse->zone) === 'Yeovil - Center' ? 'selected' : '' }}>Yeovil - Center</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Band</label>
            <select name="band" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="NHA" {{ old('band', $nurse->band) === 'NHA' ? 'selected' : '' }}>NHA</option>
              <option value="NHB" {{ old('band', $nurse->band) === 'NHB' ? 'selected' : '' }}>NHB</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Tier</label>
            <select name="tier" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="Tier 3" {{ old('tier', $nurse->tier) === 'Tier 3' ? 'selected' : '' }}>Tier 3</option>
              <option value="Tier 2" {{ old('tier', $nurse->tier) === 'Tier 2' ? 'selected' : '' }}>Tier 2</option>
              <option value="Tier 1" {{ old('tier', $nurse->tier) === 'Tier 1' ? 'selected' : '' }}>Tier 1</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Organisation</label>
            <select name="org_id" class="form-select" style="padding:6px 12px;font-size:var(--text-sm)">
              @foreach($orgs as $o)
                <option value="{{ $o->id }}" {{ old('org_id', $nurse->org_id) == $o->id ? 'selected' : '' }}>{{ $o->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Hospital</label>
            <select name="hospital_id" class="form-select" id="hospital-select" onchange="updateCluster(this)" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="">— None —</option>
              @foreach($hospitals as $h)
                <option value="{{ $h->id }}" data-cluster="{{ $h->cluster_id }}" {{ old('hospital_id', $nurse->hospital_id) == $h->id ? 'selected' : '' }}>{{ $h->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" style="font-size:11px">Cluster</label>
            <select name="cluster_id" class="form-select" id="cluster-select" style="padding:6px 12px;font-size:var(--text-sm)">
              <option value="">— Auto-assigned from hospital —</option>
              @foreach($clusters as $c)
                <option value="{{ $c->id }}" {{ old('cluster_id', $nurse->cluster_id) == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="form-group" style="grid-column:span 3">
            <label class="form-label" style="font-size:11px">Home Address</label>
            <input type="text" name="home_address" class="form-input" style="padding:6px 12px;font-size:var(--text-sm)" value="{{ old('home_address', $nurse->home_address) }}" required>
          </div>

        </div>

      </div>

      {{-- Notes --}}
      <div class="glass-card" style="padding:25px;border-radius:var(--r-sm)">
        <div style="font-weight:700;font-size:var(--text-xs);text-transform:uppercase;color:var(--tms-text-muted);margin-bottom:15px;border-bottom:1px solid var(--tms-border);padding-bottom:5px">Quick Notes &amp; Onboarding</div>
        
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px">
          <div class="form-group">
            <label class="form-label" style="font-size:11px">Quick Notes</label>
            <textarea name="quick_notes" class="form-input" style="padding:6px 12px;font-size:var(--text-sm);height:100px;resize:vertical">{{ old('quick_notes', $nurse->quick_notes) }}</textarea>
          </div>
          <div class="form-group">
            <label class="form-label" style="font-size:11px">Onboarding Steps</label>
            <textarea name="onboarding_steps" class="form-input" style="padding:6px 12px;font-size:var(--text-sm);height:100px;resize:vertical">{{ old('onboarding_steps', $nurse->onboarding_steps) }}</textarea>
          </div>
        </div>
      </div>

      {{-- Form Submit --}}
      <div style="display:flex;justify-content:flex-end;gap:10px">
        <a href="{{ route('tms.nurses.index') }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary" style="background:#388e3c;box-shadow:none">Save Changes</button>
      </div>

    </div>

  </div>
</form>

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
