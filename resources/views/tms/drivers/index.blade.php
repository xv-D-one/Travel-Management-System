@extends('tms.layout')

@section('title', 'Drivers')

@section('content')

<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--sp-md)">
  <div>
    <h1>Drivers</h1>
    <p>Registered drivers, branch locations, and system status</p>
  </div>
  <div>
    <button class="btn btn-primary" style="font-size:var(--text-xs);background:#0288d1;box-shadow:none" onclick="openNewDriverModal()">+ New Driver</button>
  </div>
</div>

@push('head')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
<style>
  .modal-overlay {
    background: rgba(0,0,0,0.5);
    backdrop-filter: blur(2px);
  }
  .modal-box {
    background: #fff;
    color: #333;
  }
</style>
@endpush

<div class="glass-card" style="padding:20px;border-radius:var(--r-sm)">
  
  {{-- Search and filters --}}
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;gap:10px">
    <div style="display:flex;gap:6px;flex:1">
      <input type="text" id="driver-search" class="form-input" style="padding:6px 12px;font-size:var(--text-sm);max-width:300px" placeholder="Search Here..." oninput="filterDrivers()">
      <button class="btn btn-primary" style="background:#388e3c;padding:6px 15px;font-size:var(--text-sm);border:0" onclick="filterDrivers()">Filter</button>
      <button class="btn btn-secondary" style="padding:6px 15px;font-size:var(--text-sm)" onclick="resetSearch()">Reset</button>
    </div>
    <div style="font-size:var(--text-xs);color:var(--tms-text-muted)">
      Show 
      <select class="form-select" style="display:inline-block;width:auto;padding:2px 20px 2px 8px;font-size:var(--text-xs);margin:0 4px">
        <option>50</option>
        <option>100</option>
      </select>
    </div>
  </div>

  {{-- Drivers Table --}}
  <div style="overflow-x:auto">
    <table style="width:100%;border-collapse:collapse;font-size:var(--text-sm)">
      <thead>
        <tr style="border-bottom:2px solid var(--tms-border);color:var(--tms-text-muted);text-align:left">
          <th style="padding:10px 6px;font-size:11px;font-weight:700">No</th>
          <th style="padding:10px 6px;font-size:11px;font-weight:700">Name</th>
          <th style="padding:10px 6px;font-size:11px;font-weight:700">Email</th>
          <th style="padding:10px 6px;font-size:11px;font-weight:700">Mobile</th>
          <th style="padding:10px 6px;font-size:11px;font-weight:700">Branch</th>
          <th style="padding:10px 6px;font-size:11px;font-weight:700;text-align:center">Status</th>
          <th style="padding:10px 6px;font-size:11px;font-weight:700;text-align:center">Actions</th>
        </tr>
      </thead>
      <tbody>
        @foreach($drivers as $idx => $driver)
        <tr style="border-bottom:1px solid rgba(255,255,255,0.05)" class="driver-row" data-name="{{ strtolower($driver->full_name) }}">
          <td style="padding:12px 6px;color:var(--tms-text-dim);font-family:monospace">{{ $idx + 1 }}</td>
          <td style="padding:12px 6px;font-weight:600">{{ $driver->full_name }}</td>
          <td style="padding:12px 6px;color:var(--tms-text-muted)">{{ $driver->email ?: '—' }}</td>
          <td style="padding:12px 6px;font-family:monospace">{{ $driver->phone ?: '—' }}</td>
          <td style="padding:12px 6px">{{ $driver->branch ?: 'Poole' }}</td>
          <td style="padding:12px 6px;text-align:center">
            @if($driver->is_active)
              <span style="background:#388e3c;color:#fff;padding:2px 8px;border-radius:2px;font-size:9px;font-weight:700">Active</span>
            @else
              <span style="background:#ff9800;color:#000;padding:2px 8px;border-radius:2px;font-size:9px;font-weight:700">Inactive</span>
            @endif
          </td>
          <td style="padding:12px 6px;text-align:center">
            <div style="display:flex;gap:4px;justify-content:center">
              <button class="btn btn-secondary" style="padding:3px 8px;font-size:10px;border-radius:3px;background:#388e3c;color:#fff;border:0"
                      onclick="openEditModal(this)"
                      data-id="{{ $driver->id }}"
                      data-fullname="{{ $driver->full_name }}"
                      data-email="{{ $driver->email }}"
                      data-phone="{{ $driver->phone }}"
                      data-branch="{{ $driver->branch }}"
                      data-licence="{{ $driver->licence_number }}"
                      data-make="{{ $driver->car_make }}"
                      data-model="{{ $driver->car_model }}"
                      data-reg="{{ $driver->car_reg }}"
                      data-capacity="{{ $driver->car_capacity }}"
                      data-address="{{ $driver->base_address }}"
                      data-active="{{ $driver->is_active ? 1 : 0 }}">📝</button>
              <button class="btn btn-secondary" style="padding:3px 8px;font-size:10px;border-radius:3px;background:#d32f2f;color:#fff;border:0"
                      onclick="confirmDelete('{{ route('tms.drivers.destroy', $driver->id) }}', this.getAttribute('data-name'))"
                      data-name="{{ $driver->full_name }}">🗑</button>
              <button class="btn btn-secondary" style="padding:3px 8px;font-size:10px;border-radius:3px;background:#0288d1;color:#fff;border:0"
                      onclick="openVehicleModal(this)"
                      data-id="{{ $driver->id }}"
                      data-fullname="{{ $driver->full_name }}"
                      data-make="{{ $driver->car_make }}"
                      data-model="{{ $driver->car_model }}"
                      data-reg="{{ $driver->car_reg }}"
                      data-capacity="{{ $driver->car_capacity }}">🚗</button>
              <button class="btn btn-secondary" style="padding:3px 8px;font-size:10px;border-radius:3px;background:#0097a7;color:#fff;border:0" onclick="openLocationModal({{ $driver->id }})">📍</button>
            </div>
          </td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>

</div>

{{-- Add/Edit Driver Modal --}}
<div id="driver-modal" class="modal-overlay" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;align-items:center;justify-content:center;z-index:9999">
  <div style="background:#fff;padding:25px;border-radius:6px;width:100%;max-width:550px;max-height:90vh;overflow-y:auto;box-shadow:0 10px 25px rgba(0,0,0,0.2)">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;border-bottom:1px solid #e0e0e0;padding-bottom:10px">
      <h2 id="modal-title" style="font-size:16px;font-weight:700;margin:0">Add New Driver</h2>
      <button type="button" onclick="closeDriverModal()" style="background:none;border:0;font-size:20px;cursor:pointer;color:#757575">&times;</button>
    </div>
    <form id="driver-form" method="POST" action="{{ route('tms.drivers.store') }}">
      @csrf
      <input type="hidden" id="driver-method" name="_method" value="POST" disabled>
      
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px">
        <div class="form-group" style="grid-column:span 2;margin-bottom:0">
          <label class="form-label" style="font-size:11px">Full Name</label>
          <input type="text" name="full_name" id="field-full_name" class="form-input" style="padding:6px 12px;font-size:13px" required>
        </div>
        
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Email</label>
          <input type="email" name="email" id="field-email" class="form-input" style="padding:6px 12px;font-size:13px">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Phone</label>
          <input type="text" name="phone" id="field-phone" class="form-input" style="padding:6px 12px;font-size:13px">
        </div>

        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Branch</label>
          <select name="branch" id="field-branch" class="form-select" style="padding:6px 12px;font-size:13px">
            <option value="Poole">Poole</option>
            <option value="Yeovil">Yeovil</option>
            <option value="Salisbury">Salisbury</option>
            <option value="Bournemouth">Bournemouth</option>
          </select>
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Licence Number</label>
          <input type="text" name="licence_number" id="field-licence_number" class="form-input" style="padding:6px 12px;font-size:13px">
        </div>

        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Car Make</label>
          <input type="text" name="car_make" id="field-car_make" class="form-input" style="padding:6px 12px;font-size:13px">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Car Model</label>
          <input type="text" name="car_model" id="field-car_model" class="form-input" style="padding:6px 12px;font-size:13px">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Registration No.</label>
          <input type="text" name="car_reg" id="field-car_reg" class="form-input" style="padding:6px 12px;font-size:13px">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Seats Capacity</label>
          <input type="number" name="car_capacity" id="field-car_capacity" class="form-input" style="padding:6px 12px;font-size:13px" min="1" max="20" value="4" required>
        </div>

        <div class="form-group" style="grid-column:span 2;margin-bottom:0">
          <label class="form-label" style="font-size:11px">Base Address</label>
          <input type="text" name="base_address" id="field-base_address" class="form-input" style="padding:6px 12px;font-size:13px" required>
        </div>
        
        <div class="form-group" id="group-active" style="grid-column:span 2; display:none;margin-bottom:0">
          <label class="form-label" style="font-size:11px">Status</label>
          <select name="is_active" id="field-is_active" class="form-select" style="padding:6px 12px;font-size:13px">
            <option value="1">Active</option>
            <option value="0">Inactive</option>
          </select>
        </div>
      </div>
      
      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:20px;border-top:1px solid #e0e0e0;padding-top:15px">
        <button type="button" class="btn btn-secondary" onclick="closeDriverModal()">Cancel</button>
        <button type="submit" class="btn btn-primary" style="background:#0288d1;border:0">Save Driver</button>
      </div>
    </form>
  </div>
</div>

{{-- Vehicle Specs Modal --}}
<div id="vehicle-modal" class="modal-overlay" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;align-items:center;justify-content:center;z-index:9999">
  <div style="background:#fff;padding:25px;border-radius:6px;width:100%;max-width:450px;box-shadow:0 10px 25px rgba(0,0,0,0.2)">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;border-bottom:1px solid #e0e0e0;padding-bottom:10px">
      <h2 style="font-size:16px;font-weight:700;margin:0">Vehicle Specifications</h2>
      <button type="button" onclick="closeVehicleModal()" style="background:none;border:0;font-size:20px;cursor:pointer;color:#757575">&times;</button>
    </div>
    <form id="vehicle-form" method="POST" action="">
      @csrf
      <div style="display:flex;flex-direction:column;gap:12px">
        <div>
          <strong>Driver:</strong> <span id="vehicle-driver-name">—</span>
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Car Make</label>
          <input type="text" name="car_make" id="veh-car_make" class="form-input" style="padding:6px 12px;font-size:13px">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Car Model</label>
          <input type="text" name="car_model" id="veh-car_model" class="form-input" style="padding:6px 12px;font-size:13px">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Registration Number</label>
          <input type="text" name="car_reg" id="veh-car_reg" class="form-input" style="padding:6px 12px;font-size:13px">
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label" style="font-size:11px">Car Capacity (Seats)</label>
          <input type="number" name="car_capacity" id="veh-car_capacity" class="form-input" style="padding:6px 12px;font-size:13px" min="1" max="20" required>
        </div>
      </div>
      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:20px;border-top:1px solid #e0e0e0;padding-top:15px">
        <button type="button" class="btn btn-secondary" onclick="closeVehicleModal()">Close</button>
        <button type="submit" class="btn btn-primary" style="background:#388e3c;border:0">Save Specification</button>
      </div>
    </form>
  </div>
</div>

{{-- Location Map Modal --}}
<div id="location-modal" class="modal-overlay" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;align-items:center;justify-content:center;z-index:9999">
  <div style="background:#fff;padding:25px;border-radius:6px;width:100%;max-width:600px;box-shadow:0 10px 25px rgba(0,0,0,0.2)">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;border-bottom:1px solid #e0e0e0;padding-bottom:10px">
      <h2 style="font-size:16px;font-weight:700;margin:0">Driver Base Location</h2>
      <button type="button" onclick="closeLocationModal()" style="background:none;border:0;font-size:20px;cursor:pointer;color:#757575">&times;</button>
    </div>
    <div id="driver-location-details" style="font-size:12px;color:#555;margin-bottom:12px">
      <strong>Driver:</strong> <span id="loc-driver-name">—</span> | <strong>Base Address:</strong> <span id="loc-base-address">—</span>
    </div>
    {{-- Map Container --}}
    <div id="driver-map" style="height:350px;background:#e3f2fd;border-radius:4px;border:1px solid #ddd"></div>
    <div style="display:flex;justify-content:flex-end;margin-top:15px">
      <button type="button" class="btn btn-secondary" onclick="closeLocationModal()">Close</button>
    </div>
  </div>
</div>

{{-- Hidden Delete Form --}}
<form id="delete-driver-form" method="POST" action="" style="display:none">
  @csrf
</form>

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
  let driverMap = null;
  let driverMarker = null;

  function openNewDriverModal() {
    document.getElementById('modal-title').innerText = "Add New Driver";
    document.getElementById('driver-form').action = "{{ route('tms.drivers.store') }}";
    document.getElementById('driver-method').disabled = true;
    
    document.getElementById('field-full_name').value = '';
    document.getElementById('field-email').value = '';
    document.getElementById('field-phone').value = '';
    document.getElementById('field-branch').value = 'Poole';
    document.getElementById('field-licence_number').value = '';
    document.getElementById('field-car_make').value = '';
    document.getElementById('field-car_model').value = '';
    document.getElementById('field-car_reg').value = '';
    document.getElementById('field-car_capacity').value = 4;
    document.getElementById('field-base_address').value = '';
    document.getElementById('group-active').style.display = 'none';
    
    document.getElementById('driver-modal').style.display = 'flex';
  }

  function openEditModal(btn) {
    const id = btn.getAttribute('data-id');
    const fullname = btn.getAttribute('data-fullname') || '';
    const email = btn.getAttribute('data-email') || '';
    const phone = btn.getAttribute('data-phone') || '';
    const branch = btn.getAttribute('data-branch') || 'Poole';
    const licence = btn.getAttribute('data-licence') || '';
    const make = btn.getAttribute('data-make') || '';
    const model = btn.getAttribute('data-model') || '';
    const reg = btn.getAttribute('data-reg') || '';
    const capacity = btn.getAttribute('data-capacity') || 4;
    const address = btn.getAttribute('data-address') || '';
    const active = btn.getAttribute('data-active') || '1';

    document.getElementById('modal-title').innerText = "Edit Driver: " + fullname;
    document.getElementById('driver-form').action = "{{ route('tms.drivers.update', ':id') }}".replace(':id', id);
    document.getElementById('driver-method').disabled = true;
    
    document.getElementById('field-full_name').value = fullname;
    document.getElementById('field-email').value = email;
    document.getElementById('field-phone').value = phone;
    document.getElementById('field-branch').value = branch;
    document.getElementById('field-licence_number').value = licence;
    document.getElementById('field-car_make').value = make;
    document.getElementById('field-car_model').value = model;
    document.getElementById('field-car_reg').value = reg;
    document.getElementById('field-car_capacity').value = capacity;
    document.getElementById('field-base_address').value = address;
    
    document.getElementById('field-is_active').value = active;
    document.getElementById('group-active').style.display = 'block';
    
    document.getElementById('driver-modal').style.display = 'flex';
  }

  function closeDriverModal() {
    document.getElementById('driver-modal').style.display = 'none';
  }

  function confirmDelete(url, name) {
    if (confirm("Are you sure you want to delete / archive driver " + name + "?")) {
      const form = document.getElementById('delete-driver-form');
      form.action = url;
      form.submit();
    }
  }

  function openVehicleModal(btn) {
    const id = btn.getAttribute('data-id');
    const fullname = btn.getAttribute('data-fullname') || '';
    const make = btn.getAttribute('data-make') || '';
    const model = btn.getAttribute('data-model') || '';
    const reg = btn.getAttribute('data-reg') || '';
    const capacity = btn.getAttribute('data-capacity') || 4;

    document.getElementById('vehicle-driver-name').innerText = fullname;
    document.getElementById('veh-car_make').value = make;
    document.getElementById('veh-car_model').value = model;
    document.getElementById('veh-car_reg').value = reg;
    document.getElementById('veh-car_capacity').value = capacity;
    
    document.getElementById('vehicle-form').action = "{{ route('tms.drivers.update', ':id') }}".replace(':id', id);
    document.getElementById('vehicle-modal').style.display = 'flex';
  }

  function closeVehicleModal() {
    document.getElementById('vehicle-modal').style.display = 'none';
  }

  function openLocationModal(driverId) {
    document.getElementById('location-modal').style.display = 'flex';
    
    fetch("{{ route('tms.drivers.location', ':id') }}".replace(':id', driverId))
      .then(r => r.json())
      .then(data => {
        document.getElementById('loc-driver-name').innerText = data.full_name;
        document.getElementById('loc-base-address').innerText = data.base_address || 'Not specified';
        
        const lat = data.lat || 51.5074;
        const lng = data.lng || -0.1278;
        
        setTimeout(() => {
          if (!driverMap) {
            driverMap = L.map('driver-map').setView([lat, lng], 13);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
              attribution: '© OpenStreetMap'
            }).addTo(driverMap);
          } else {
            driverMap.setView([lat, lng], 13);
            driverMap.invalidateSize();
          }
          
          if (driverMarker) {
            driverMap.removeLayer(driverMarker);
          }
          
          if (data.lat && data.lng) {
            driverMarker = L.marker([lat, lng]).addTo(driverMap)
              .bindPopup(`<strong>${data.full_name}</strong><br>${data.vehicle}`)
              .openPopup();
          } else {
            alert('Coordinates not resolved for this address. Showing default center.');
          }
        }, 150);
      });
  }

  function closeLocationModal() {
    document.getElementById('location-modal').style.display = 'none';
  }

  function filterDrivers() {
    const search = document.getElementById('driver-search').value.toLowerCase().trim();
    document.querySelectorAll('.driver-row').forEach(row => {
      const name = row.dataset.name;
      row.style.display = !search || name.includes(search) ? '' : 'none';
    });
  }

  function resetSearch() {
    document.getElementById('driver-search').value = '';
    filterDrivers();
  }
</script>
@endpush

@endsection
