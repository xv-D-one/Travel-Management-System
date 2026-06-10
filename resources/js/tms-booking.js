/**
 * NSG TMS — Booking Wizard
 * Flow:
 *   Step 1 — Select nurses (profiles + home pickup addresses) & Booking Agent
 *   Step 2 — Assign each nurse a destination hospital; system groups by database cluster
 *   Step 3 — Assign driver to each cluster → fare estimate per cluster → Confirm all
 */

'use strict';

// ── State ─────────────────────────────────────────────────────────────────
const state = {
  step:             1,
  bookingAgentId:   null,
  direction:        'inbound',
  scheduledAt:      null,

  // Array of nurse objects from TMS.nurses
  selectedNurses:   [],

  // { [nurseId]: { hospitalId, hospitalName, hospitalAddress, hospitalLat, hospitalLng, clusterId, clusterName } }
  nurseAssignments: {},

  // Per-nurse direction overrides: { [nurseId]: 'inbound'|'outbound' }
  nurseDirections: {},

  // Computed pool zones:
  // [ { clusterId, clusterName, repHospital, nurses[], driverId, driverCapacity, fareData, waypoints, addons } ]
  zones:            [],
};

// ── Utilities ──────────────────────────────────────────────────────────────
function csrfHeaders() {
  return {
    'Content-Type': 'application/json',
    'X-CSRF-TOKEN': TMS.csrfToken,
    'Accept':       'application/json',
  };
}

function fmt(n) {
  return '£' + parseFloat(n).toFixed(2);
}

// ── Step Navigation ────────────────────────────────────────────────────────
window.goToStep = function (target) {
  if (target === 2 && !canProceedStep1()) return;
  if (target === 3 && !canProceedStep2()) {
    alert('Please assign a destination hospital to every selected nurse before continuing.');
    return;
  }

  if (target === 2) renderHospitalAssignmentRows();
  if (target === 3) {
    resolveZones();
    renderStep3Sections();
  }

  document.querySelectorAll('.step-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.step-item').forEach((item, i) => {
    item.classList.remove('active', 'done');
    if (i + 1 < target) item.classList.add('done');
    if (i + 1 === target) item.classList.add('active');
  });

  document.getElementById(`panel-${target}`).classList.add('active');
  state.step = target;
  window.scrollTo({ top: 0, behavior: 'smooth' });
};

// ── Step 1 — Nurse & Agent Selection ───────────────────────────────────────
function canProceedStep1() {
  return state.selectedNurses.length > 0 && !!state.scheduledAt && !!state.bookingAgentId;
}

function refreshStep1Button() {
  const btn = document.getElementById('btn-step1-next');
  if (btn) btn.disabled = !canProceedStep1();
}

window.toggleNurse = function (nurseId) {
  const id  = parseInt(nurseId);
  const idx = state.selectedNurses.findIndex(n => n.id === id);
  const card   = document.getElementById(`nurse-card-${id}`);
  const check  = document.getElementById(`check-${id}`);
  const icon   = document.getElementById(`check-icon-${id}`);
  const avatar = document.getElementById(`nurse-avatar-${id}`);

  if (idx >= 0) {
    // Deselect
    state.selectedNurses.splice(idx, 1);
    delete state.nurseAssignments[id];
    delete state.nurseDirections[id];
    if (card)   { card.classList.remove('selected'); card.setAttribute('aria-checked', 'false'); }
    if (avatar) avatar.classList.remove('selected');
    if (icon)   icon.style.display = 'none';
  } else {
    // Select
    const nurse = TMS.nurses[id];
    if (!nurse) return;
    state.selectedNurses.push(nurse);
    state.nurseDirections[id] = state.direction; // default direction
    state.nurseAssignments[id] = {
      hospitalId: null,
      hospitalName: '',
      hospitalAddress: '',
      hospitalLat: null,
      hospitalLng: null,
      clusterId: null,
      clusterName: '',
      pickupTime: state.scheduledAt || ''
    };
    if (card)   { card.classList.add('selected'); card.setAttribute('aria-checked', 'true'); }
    if (avatar) avatar.classList.add('selected');
    if (icon)   icon.style.display = 'block';
  }

  renderSelectedChips();
  const counter = document.getElementById('selected-count');
  if (counter) counter.textContent = state.selectedNurses.length;
  refreshStep1Button();
};

function renderSelectedChips() {
  const container = document.getElementById('selected-chips');
  const emptyMsg  = document.getElementById('chips-empty');
  if (!container) return;

  // Remove existing chips (but not the empty msg)
  container.querySelectorAll('.selected-chip').forEach(c => c.remove());

  if (state.selectedNurses.length === 0) {
    if (emptyMsg) emptyMsg.style.display = 'block';
    return;
  }
  if (emptyMsg) emptyMsg.style.display = 'none';

  state.selectedNurses.forEach(nurse => {
    const chip = document.createElement('div');
    chip.className = 'selected-chip';
    chip.innerHTML = `
      <span style="flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${nurse.name}</span>
      <button type="button" title="Remove" onclick="toggleNurse(${nurse.id})">&times;</button>
    `;
    container.insertBefore(chip, emptyMsg);
  });
}

window.setDefaultDirection = function(dir) {
  state.direction = dir;
  document.getElementById('direction').value = dir;
  // Update all nurses that haven't been individually overridden (treat all as default)
  state.selectedNurses.forEach(n => {
    state.nurseDirections[n.id] = dir;
  });
};

// Booking Agent selection change
const agentSelect = document.getElementById('booking_agent_id');
if (agentSelect) {
  agentSelect.addEventListener('change', function () {
    state.bookingAgentId = parseInt(this.value) || null;
    refreshStep1Button();
  });
}

// Name / ID search filter
const nurseSearch = document.getElementById('nurse-search');
if (nurseSearch) {
  nurseSearch.addEventListener('input', function () {
    filterNurseCards();
  });
}

function renderNurseRoster() {
  const roster = document.getElementById('nurse-roster');
  if (!roster) return;
  roster.innerHTML = '';

  const search = (nurseSearch?.value || '').toLowerCase().trim();
  const nursesList = Object.values(TMS.nurses);

  // Sort nurses alphabetically by name
  const sortedNurses = nursesList
    .sort((a, b) => a.name.localeCompare(b.name));

  if (sortedNurses.length === 0) {
    roster.innerHTML = `
      <div style="padding:var(--sp-xl);text-align:center;color:var(--tms-text-dim);font-size:var(--text-sm)">
        No active nurses found.
      </div>
    `;
    return;
  }

  let html = '';
  sortedNurses.forEach(nurse => {
    const isSelected = state.selectedNurses.some(sn => sn.id === nurse.id);
    const displayStyle = !search || nurse.name.toLowerCase().includes(search) || (nurse.employeeId || '').toLowerCase().includes(search)
      ? ''
      : 'display:none;';

    html += `
      <div class="nurse-list-item ${isSelected ? 'selected' : ''}"
           id="nurse-card-${nurse.id}"
           data-nurse-id="${nurse.id}"
           data-name="${nurse.name.toLowerCase()}"
           data-employee-id="${(nurse.employeeId || '').toLowerCase()}"
           style="${displayStyle}"
           onclick="toggleNurse(${nurse.id})"
           role="checkbox" aria-checked="${isSelected ? 'true' : 'false'}" tabindex="0"
           onkeydown="if(event.key===' '||event.key==='Enter'){event.preventDefault();toggleNurse(${nurse.id})}">

        <div class="nurse-avatar ${isSelected ? 'selected' : ''}" id="nurse-avatar-${nurse.id}">
          ${nurse.name.charAt(0).toUpperCase()}
        </div>
        <div style="flex:1;min-width:0">
          <div style="font-weight:600;font-size:var(--text-sm);color:var(--tms-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
            ${nurse.name}
          </div>
          <div style="font-size:var(--text-xs);color:var(--tms-text-dim)">
            ${nurse.employeeId} &middot; ${nurse.branch || 'No branch'}
          </div>
          <div style="font-size:10px;color:var(--tms-text-dim);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
            ${nurse.homeAddress || 'No address on file'}
          </div>
        </div>
        ${nurse.clusterName ? `<span style="font-size:9px;background:rgba(51,153,255,0.1);color:var(--tms-accent);padding:2px 6px;border-radius:var(--r-full);flex-shrink:0">${nurse.clusterName}</span>` : ''}
        <div class="nurse-check-box" id="check-${nurse.id}">
          <svg id="check-icon-${nurse.id}" style="display:${isSelected ? 'block' : 'none'};width:12px;height:12px" viewBox="0 0 12 12" fill="none">
            <path d="M2 6l3 3 5-5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
          </svg>
        </div>
      </div>
    `;
  });

  roster.innerHTML = html;
}

function filterNurseCards() {
  const search = (nurseSearch?.value || '').toLowerCase().trim();
  document.querySelectorAll('.nurse-list-item').forEach(card => {
    const matchSearch = !search
      || card.dataset.name.includes(search)
      || card.dataset.employeeId.includes(search);
    card.style.display = matchSearch ? '' : 'none';
  });
}

// Scheduled time
const scheduledEl = document.getElementById('scheduled_at');
if (scheduledEl) {
  scheduledEl.addEventListener('change', function () {
    state.scheduledAt = this.value;
    refreshStep1Button();
  });
}

// Direction
const directionEl = document.getElementById('trip_direction');
if (directionEl) {
  directionEl.addEventListener('change', function () {
    state.direction = this.value;
    document.getElementById('direction').value = this.value;
  });
}

// ── Step 2 — Per-Nurse Hospital Assignment ───────────────────────────────
function canProceedStep2() {
  if (state.selectedNurses.length === 0) return false;
  return state.selectedNurses.every(n => state.nurseAssignments[n.id]?.hospitalId);
}

function refreshStep2Button() {
  const btn = document.getElementById('btn-step2-next');
  if (btn) btn.disabled = !canProceedStep2();
}

function renderHospitalAssignmentRows() {
  const container = document.getElementById('nurse-hospital-rows');
  if (!container) return;
  container.innerHTML = '';

  state.selectedNurses.forEach(nurse => {
    if (!state.nurseAssignments[nurse.id]) {
      state.nurseAssignments[nurse.id] = {
        pickupTime: state.scheduledAt || ''
      };
    } else if (!state.nurseAssignments[nurse.id].pickupTime) {
      state.nurseAssignments[nurse.id].pickupTime = state.scheduledAt || '';
    }

    const current = state.nurseAssignments[nurse.id];
    const row     = document.createElement('div');
    row.className = 'nurse-assignment-row';
    row.id        = `assignment-row-${nurse.id}`;

    const currentDir = state.nurseDirections[nurse.id] || state.direction;

    const nurseLat = nurse.homeLat;
    const nurseLng = nurse.homeLng;

    let eligibleHospitals = (TMS.hospitalsArray || []).map(h => {
      const dist = (nurseLat !== null && nurseLng !== null && h.lat !== null && h.lng !== null)
        ? haversineDistance(nurseLat, nurseLng, h.lat, h.lng)
        : Infinity;
      return { ...h, dist };
    });

    // Sort closest first
    eligibleHospitals.sort((a, b) => a.dist - b.dist);

    const hospitalOptions = eligibleHospitals.map(h => {
      const distLabel = h.dist !== Infinity ? ` (${h.dist.toFixed(1)} km away)` : '';
      const isSel = current.hospitalId === h.id ? 'selected' : '';
      return `<option value="${h.id}" ${isSel} data-address="${h.address}" data-lat="${h.lat}" data-lng="${h.lng}" data-cluster-id="${h.clusterId}" data-cluster-name="${h.clusterName || ''}">${h.name}${distLabel}</option>`;
    }).join('');

    row.innerHTML = `
      <div class="nurse-assignment-info">
        <div class="nurse-assignment-name" style="font-weight:600;font-size:var(--text-sm);color:var(--tms-text)">${nurse.name}</div>
        <div class="nurse-assignment-id" style="font-size:var(--text-xs);color:var(--tms-accent);font-weight:600">${nurse.employeeId || ''}</div>
        <div class="nurse-assignment-address" style="font-size:var(--text-xs);color:var(--tms-text-dim);margin-top:2px">${nurse.homeAddress || 'No address on file'}</div>
      </div>
      <div class="nurse-assignment-arrow" style="align-self:center;font-size:1.2rem;color:var(--tms-text-muted)">&rarr;</div>
      <div style="display:flex;flex-direction:column;gap:var(--sp-xs);min-width:260px">
        <div>
          <label class="form-label" style="font-size:10px;margin-bottom:2px;font-weight:700;color:var(--tms-text-muted);text-transform:uppercase">Direction</label>
          <div class="dir-toggle" style="border-color:rgba(51,153,255,0.3)">
            <input type="radio" name="nurse-dir-${nurse.id}" id="dir-in-${nurse.id}" value="inbound" ${currentDir==='inbound'?'checked':''} onchange="setNurseDirection(${nurse.id},'inbound')">
            <label for="dir-in-${nurse.id}" style="padding:5px 12px;font-size:10px">↪ Inbound</label>
            <input type="radio" name="nurse-dir-${nurse.id}" id="dir-out-${nurse.id}" value="outbound" ${currentDir==='outbound'?'checked':''} onchange="setNurseDirection(${nurse.id},'outbound')">
            <label for="dir-out-${nurse.id}" style="padding:5px 12px;font-size:10px">↩ Outbound</label>
          </div>
        </div>
         <div>
           <label class="form-label" style="font-size:10px;margin-bottom:2px;font-weight:700;color:var(--tms-text-muted);text-transform:uppercase">Destination Hospital</label>
           <select class="form-select" style="font-size:12px;padding:4px 8px;border-color:rgba(51,153,255,0.3)" onchange="assignHospital(${nurse.id}, this)">
             <option value="">— Select hospital —</option>
             ${hospitalOptions}
           </select>
           <div id="assignment-confirmed-${nurse.id}" style="font-size:11px;color:var(--tms-text-dim);margin-top:4px;display:${current.hospitalId ? 'block' : 'none'}">
             ${current.hospitalAddress ? `🏥 ${current.hospitalAddress}` : ''}
           </div>
         </div>
       </div>
    `;
    container.appendChild(row);

    // Add setNurseDirection to window once
    if (!window.setNurseDirection) {
      window.setNurseDirection = function(nurseId, dir) {
        state.nurseDirections[nurseId] = dir;
        updatePoolZones();
      };
    }
  });

  updatePoolZones();
  refreshStep2Button();
}

window.assignHospital = function (nurseId, selectEl) {
  const opt  = selectEl.options[selectEl.selectedIndex];
  const conf = document.getElementById(`assignment-confirmed-${nurseId}`);
  const timeInput = document.getElementById(`pickup-time-${nurseId}`);

  if (!state.nurseAssignments[nurseId]) {
    state.nurseAssignments[nurseId] = {};
  }

  if (!opt || !opt.value) {
    delete state.nurseAssignments[nurseId].hospitalId;
    delete state.nurseAssignments[nurseId].hospitalName;
    delete state.nurseAssignments[nurseId].hospitalAddress;
    delete state.nurseAssignments[nurseId].hospitalLat;
    delete state.nurseAssignments[nurseId].hospitalLng;
    delete state.nurseAssignments[nurseId].clusterId;
    delete state.nurseAssignments[nurseId].clusterName;
    if (conf) {
      conf.innerHTML = '';
      conf.style.display = 'none';
    }
  } else {
    state.nurseAssignments[nurseId].hospitalId = parseInt(opt.value);
    state.nurseAssignments[nurseId].hospitalName = opt.text.split('(')[0].trim();
    state.nurseAssignments[nurseId].hospitalAddress = opt.dataset.address  || '';
    state.nurseAssignments[nurseId].hospitalLat = parseFloat(opt.dataset.lat)  || 0;
    state.nurseAssignments[nurseId].hospitalLng = parseFloat(opt.dataset.lng)  || 0;
    state.nurseAssignments[nurseId].clusterId = parseInt(opt.dataset.clusterId)   || null;
    state.nurseAssignments[nurseId].clusterName = opt.dataset.clusterName || '';
    
    if (!state.nurseAssignments[nurseId].pickupTime) {
      state.nurseAssignments[nurseId].pickupTime = timeInput ? timeInput.value : (state.scheduledAt || '');
    }
    if (conf) {
      conf.innerHTML = `🏥 ${state.nurseAssignments[nurseId].hospitalAddress}`;
      conf.style.display = 'block';
    }
  }

  updatePoolZones();
  refreshStep2Button();
};

window.assignPickupTime = function (nurseId, val) {
  if (!state.nurseAssignments[nurseId]) {
    state.nurseAssignments[nurseId] = {};
  }
  state.nurseAssignments[nurseId].pickupTime = val || null;
  const conf = document.getElementById(`assignment-confirmed-${nurseId}`);
  if (conf && state.nurseAssignments[nurseId].hospitalId) {
    conf.style.display = 'block';
  }
};

// Haversine distance formula in JS
function haversineDistance(lat1, lon1, lat2, lon2) {
  if (lat1 === null || lon1 === null || lat2 === null || lon2 === null) return 0;
  const R = 6371.0; // km
  const dLat = (lat2 - lat1) * Math.PI / 180;
  const dLon = (lon2 - lon1) * Math.PI / 180;
  const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
            Math.sin(dLon / 2) * Math.sin(dLon / 2);
  const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  return R * c;
}

// Find closest active driver with enough capacity for the zone in the nearby locality (<= 50 km)
function findBestDriverForZone(zone) {
  const drivers = TMS.driversArray || [];
  const nurseCount = zone.nurses.length;
  const hospLat = zone.repHospital.hospitalLat;
  const hospLng = zone.repHospital.hospitalLng;

  // Filter drivers that have enough capacity AND are nearby (<= 50 km)
  let eligibleDrivers = drivers.filter(d => {
    const dist = (d.baseLat !== null && d.baseLng !== null && hospLat !== null && hospLng !== null)
      ? haversineDistance(d.baseLat, d.baseLng, hospLat, hospLng)
      : Infinity;
    return d.carCapacity >= nurseCount && dist <= 50.0;
  });

  // Fallback to all drivers with capacity if none in nearby locality
  if (eligibleDrivers.length === 0) {
    eligibleDrivers = drivers.filter(d => d.carCapacity >= nurseCount);
  }

  // If still no driver with enough capacity, look at all drivers
  const driversToSearch = eligibleDrivers.length > 0 ? eligibleDrivers : drivers;

  // Sort drivers by:
  // 1. Capacity eligibility (capacity >= nurseCount comes first)
  // 2. Capacity difference (capacity - nurseCount) ascending (closest match)
  // 3. Proximity to hospital (haversineDistance) ascending
  const sortedDrivers = [...driversToSearch].sort((a, b) => {
    const aEligible = a.carCapacity >= nurseCount;
    const bEligible = b.carCapacity >= nurseCount;

    if (aEligible !== bEligible) {
      return aEligible ? -1 : 1;
    }

    if (aEligible && bEligible) {
      const aDiff = a.carCapacity - nurseCount;
      const bDiff = b.carCapacity - nurseCount;
      if (aDiff !== bDiff) {
        return aDiff - bDiff;
      }
    }

    const distA = (a.baseLat !== null && a.baseLng !== null && hospLat !== null && hospLng !== null)
      ? haversineDistance(a.baseLat, a.baseLng, hospLat, hospLng)
      : Infinity;
    const distB = (b.baseLat !== null && b.baseLng !== null && hospLat !== null && hospLng !== null)
      ? haversineDistance(b.baseLat, b.baseLng, hospLat, hospLng)
      : Infinity;

    return distA - distB;
  });

  return sortedDrivers[0] || null;
}

// Format Date object to HH:mm string
function formatTime(date) {
  if (!date || isNaN(date.getTime())) return '—';
  const hh = String(date.getHours()).padStart(2, '0');
  const mm = String(date.getMinutes()).padStart(2, '0');
  return `${hh}:${mm}`;
}

// Calculate sequential travel route and pickup times for nurses client-side
function calculateZoneRoutes(zone) {
  if (!zone.driverId) return;

  const scheduledTime = state.scheduledAt ? new Date(state.scheduledAt) : new Date();
  const waypoints = [];

  // 1. Driver Base Start
  waypoints.push({
    type: 'start',
    name: 'Driver Base',
    address: zone.driverBaseAddr || 'Driver Base',
    lat: zone.driverBaseLat,
    lng: zone.driverBaseLng,
    action: 'Depart'
  });

  // Filter nurses by direction (inbound / outbound)
  const inboundNurses = zone.nurses.filter(n => (state.nurseDirections[n.id] || state.direction) === 'inbound');
  const outboundNurses = zone.nurses.filter(n => (state.nurseDirections[n.id] || state.direction) === 'outbound');

  let currentLat = zone.driverBaseLat;
  let currentLng = zone.driverBaseLng;

  // Sort inbound nurses optimally (nearest-neighbor starting from driver base)
  const sortedInbound = [];
  const remainingInbound = [...inboundNurses];

  while (remainingInbound.length > 0) {
    let bestIdx = null;
    let minDist = null;
    for (let i = 0; i < remainingInbound.length; i++) {
      const n = remainingInbound[i];
      let dist = 0;
      if (currentLat !== null && currentLng !== null && n.homeLat !== null && n.homeLng !== null) {
        dist = haversineDistance(currentLat, currentLng, n.homeLat, n.homeLng);
      }
      if (minDist === null || dist < minDist) {
        minDist = dist;
        bestIdx = i;
      }
    }
    if (bestIdx !== null) {
      const n = remainingInbound[bestIdx];
      sortedInbound.push(n);
      if (n.homeLat !== null && n.homeLng !== null) {
        currentLat = n.homeLat;
        currentLng = n.homeLng;
      }
      remainingInbound.splice(bestIdx, 1);
    }
  }

  // 2. Inbound pickups
  sortedInbound.forEach(n => {
    waypoints.push({
      type: 'pickup',
      nurseId: n.id,
      name: n.name,
      address: n.homeAddress,
      lat: n.homeLat,
      lng: n.homeLng,
      action: 'Pick up (Inbound)'
    });
  });

  // 3. Hospital stop
  waypoints.push({
    type: 'hospital',
    name: zone.repHospital.hospitalName,
    address: zone.repHospital.hospitalAddress,
    lat: zone.repHospital.hospitalLat,
    lng: zone.repHospital.hospitalLng,
    action: inboundNurses.length > 0 ? 'Drop off inbound' : 'Pick up outbound'
  });

  if (zone.repHospital.hospitalLat !== null && zone.repHospital.hospitalLng !== null) {
    currentLat = zone.repHospital.hospitalLat;
    currentLng = zone.repHospital.hospitalLng;
  }

  // Sort outbound nurses optimally (nearest-neighbor starting from hospital)
  const sortedOutbound = [];
  const remainingOutbound = [...outboundNurses];

  while (remainingOutbound.length > 0) {
    let bestIdx = null;
    let minDist = null;
    for (let i = 0; i < remainingOutbound.length; i++) {
      const n = remainingOutbound[i];
      let dist = 0;
      if (currentLat !== null && currentLng !== null && n.homeLat !== null && n.homeLng !== null) {
        dist = haversineDistance(currentLat, currentLng, n.homeLat, n.homeLng);
      }
      if (minDist === null || dist < minDist) {
        minDist = dist;
        bestIdx = i;
      }
    }
    if (bestIdx !== null) {
      const n = remainingOutbound[bestIdx];
      sortedOutbound.push(n);
      if (n.homeLat !== null && n.homeLng !== null) {
        currentLat = n.homeLat;
        currentLng = n.homeLng;
      }
      remainingOutbound.splice(bestIdx, 1);
    }
  }

  // 4. Outbound drops
  sortedOutbound.forEach(n => {
    waypoints.push({
      type: 'dropoff',
      nurseId: n.id,
      name: n.name,
      address: n.homeAddress,
      lat: n.homeLat,
      lng: n.homeLng,
      action: 'Drop off (Outbound)'
    });
  });

  // 5. Driver Base End
  waypoints.push({
    type: 'end',
    name: 'Driver Base',
    address: zone.driverBaseAddr || 'Driver Base',
    lat: zone.driverBaseLat,
    lng: zone.driverBaseLng,
    action: 'Return & Complete Trip'
  });

  // Calculate sequential times
  let prevLat = waypoints[0].lat;
  let prevLng = waypoints[0].lng;
  let totalDistance = 0;
  let currentTime = new Date(scheduledTime);

  waypoints[0].time = new Date(currentTime);

  for (let i = 1; i < waypoints.length; i++) {
    const wp = waypoints[i];
    if (prevLat !== null && prevLng !== null && wp.lat !== null && wp.lng !== null) {
      const dist = haversineDistance(prevLat, prevLng, wp.lat, wp.lng);
      totalDistance += dist;
      const travelTimeMinutes = Math.round(dist * 1.2);
      currentTime = new Date(currentTime.getTime() + travelTimeMinutes * 60 * 1000);
    }
    wp.time = new Date(currentTime);
    prevLat = wp.lat;
    prevLng = wp.lng;
  }

  zone.totalDistanceKm = totalDistance;
  zone.waypoints = waypoints;

  // Save pickup times in nurseAssignments
  waypoints.forEach(wp => {
    if ((wp.type === 'pickup' || wp.type === 'dropoff') && wp.nurseId) {
      if (!state.nurseAssignments[wp.nurseId]) {
        state.nurseAssignments[wp.nurseId] = {};
      }
      state.nurseAssignments[wp.nurseId].calculatedPickupTime = wp.time;
    }
  });
}

// Update estimated pickup times in Step 2 nurse list
function updatePickupTimeDisplays() {
  state.selectedNurses.forEach(nurse => {
    const container = document.getElementById(`nurse-pickup-time-${nurse.id}`);
    if (!container) return;

    const assignment = state.nurseAssignments[nurse.id];
    if (assignment && assignment.calculatedPickupTime) {
      container.textContent = formatTime(assignment.calculatedPickupTime);
    } else {
      container.textContent = 'No driver assigned';
    }
  });
}

function updatePoolZones() {
  const zones = computePoolZones();
  zones.forEach(zone => {
    calculateZoneRoutes(zone);
  });
  renderPoolZones(zones);
  updatePickupTimeDisplays();
}

/**
 * Group selected nurses by their assigned hospital's database cluster ID.
 * Returns array of zone objects: { clusterId, clusterName, repHospital, nurses[] }.
 */
function computePoolZones() {
  const assigned = state.selectedNurses.filter(n => state.nurseAssignments[n.id]?.hospitalId);
  if (!assigned.length) return [];

  const zonesMap = {};
  assigned.forEach(nurse => {
    const a = state.nurseAssignments[nurse.id];
    const cId = a.clusterId || 99999; // fallback if no cluster
    if (!zonesMap[cId]) {
      zonesMap[cId] = {
        clusterId: a.clusterId,
        clusterName: a.clusterName || 'Unassigned Locality Cluster',
        repHospital: a,
        nurses: [],
      };
    }
    zonesMap[cId].nurses.push(nurse);
  });

  const zones = Object.values(zonesMap);

  // Manual selection of driver for each zone
  zones.forEach(zone => {
    // Check if there is already a driver assigned (to preserve manually changed drivers or previously assigned ones)
    const prev = state.zones.find(pz => pz.clusterId === zone.clusterId);
    if (prev && prev.driverId) {
      zone.driverId = prev.driverId;
      zone.driverCapacity = prev.driverCapacity;
      zone.driverBaseLat = prev.driverBaseLat;
      zone.driverBaseLng = prev.driverBaseLng;
      zone.driverBaseAddr = prev.driverBaseAddr;
      zone.addons = prev.addons || 0;
    } else {
      zone.driverId = null;
      zone.driverCapacity = 4;
      zone.addons = 0;
    }
  });

  return zones;
}

function renderPoolZones(zones) {
  const container = document.getElementById('pool-zones');
  if (!container) return;
  if (!zones.length) { container.innerHTML = ''; return; }

  const allAssigned = state.selectedNurses.every(n => state.nurseAssignments[n.id]?.hospitalId);

  let html = `
    <div style="border-top:1px solid var(--tms-border);padding-top:var(--sp-md)">
      <div style="font-size:var(--text-xs);font-weight:700;color:var(--tms-text-muted);text-transform:uppercase;letter-spacing:0.05em;margin-bottom:var(--sp-sm)">
        Hospital Locality Cluster Grouping
        ${!allAssigned ? '<span style="font-weight:400;text-transform:none;letter-spacing:0"> — assign all hospitals to see the full picture</span>' : ''}
      </div>
  `;

  zones.forEach((zone, i) => {
    const canPool = zone.nurses.length > 1;
    const borderColor = canPool ? 'var(--tms-green)' : 'var(--tms-border)';
    
    // Find driver name and label
    const driver = TMS.driversArray.find(d => d.id === zone.driverId);
    const driverText = driver
      ? `🚗 Driver: <strong>${driver.name}</strong> (${driver.vehicleLabel}, cap: ${driver.carCapacity} seats)`
      : `<span style="color:#ef4444">⚠️ No driver assigned</span>`;

    const distanceText = zone.totalDistanceKm !== undefined
      ? `📏 Route Distance: <strong>${zone.totalDistanceKm.toFixed(2)} km</strong>`
      : '';

    // Generate pickup times list
    const pickupTimesHtml = zone.waypoints
      ? zone.waypoints
          .filter(wp => (wp.type === 'pickup' || wp.type === 'dropoff') && wp.nurseId)
          .map(wp => {
            const timeStr = formatTime(wp.time);
            const actionStr = wp.type === 'pickup' ? 'Pick up' : 'Drop off';
            return `<div style="font-size:11px;color:var(--tms-text-muted)">• ${wp.name}: <strong>${timeStr}</strong> (${actionStr})</div>`;
          }).join('')
      : '';

    html += `
      <div style="background:rgba(255,255,255,0.03);border:1px solid ${borderColor};border-radius:var(--r-md);padding:var(--sp-md);margin-bottom:var(--sp-sm)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--sp-sm)">
          <div style="font-weight:600;font-size:var(--text-sm)">Zone ${i + 1} — ${zone.clusterName}</div>
          ${canPool
            ? `<span style="background:var(--tms-green);color:#000;font-size:var(--text-xs);font-weight:700;padding:2px 10px;border-radius:var(--r-full)">POOL</span>`
            : `<span style="background:rgba(255,255,255,0.06);color:var(--tms-text-muted);font-size:var(--text-xs);padding:2px 10px;border-radius:var(--r-full)">SOLO</span>`
          }
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:var(--sp-sm)">
          ${zone.nurses.map(n => `
            <span style="background:rgba(51,153,255,0.15);color:var(--tms-accent);font-size:var(--text-xs);padding:3px 10px;border-radius:var(--r-full)">
              ${n.name}
            </span>`).join('')}
        </div>
        <div style="border-top:1px solid rgba(255,255,255,0.05);padding-top:8px;margin-top:8px;display:flex;flex-direction:column;gap:4px">
          <div style="font-size:12px;color:var(--tms-text)">${driverText}</div>
          ${distanceText ? `<div style="font-size:12px;color:var(--tms-text)">${distanceText}</div>` : ''}
          ${pickupTimesHtml ? `<div style="margin-top:4px"><div style="font-size:10px;text-transform:uppercase;color:var(--tms-text-dim);font-weight:700;letter-spacing:0.05em;margin-bottom:2px">Estimated Timing Sequence</div>${pickupTimesHtml}</div>` : ''}
        </div>
      </div>
    `;
  });

  html += '</div>';
  container.innerHTML = html;
}

// ── Step 3 — N-Cluster Driver Selection & Estimation ─────────────────────────
function resolveZones() {
  const newZones = computePoolZones();
  // Merge driverId and addons from previous state.zones if they match clusterId
  newZones.forEach(nz => {
    const prev = state.zones.find(pz => pz.clusterId === nz.clusterId);
    if (prev) {
      nz.driverId = prev.driverId;
      nz.driverCapacity = prev.driverCapacity;
      nz.driverBaseLat = prev.driverBaseLat;
      nz.driverBaseLng = prev.driverBaseLng;
      nz.driverBaseAddr = prev.driverBaseAddr;
      nz.fareData = prev.fareData;
      nz.waypoints = prev.waypoints;
      nz.addons = prev.addons;
    } else {
      // Kept null for manual selection by computePoolZones() above
    }
  });
  state.zones = newZones;
}

function renderStep3Sections() {
  const container = document.getElementById('step3-zones-container');
  if (!container) return;
  container.innerHTML = '';

  if (!state.zones.length) {
    container.innerHTML = `<div style="color:var(--tms-text-dim);font-size:var(--text-sm);padding:var(--sp-lg);text-align:center;">No clusters found. Go back and assign hospitals.</div>`;
    return;
  }

  state.zones.forEach((zone, idx) => {
    const hospLat = zone.repHospital.hospitalLat;
    const hospLng = zone.repHospital.hospitalLng;

    // Calculate distance from each driver's base to the hospital centroid
    const driversWithDistance = (TMS.driversArray || []).map(d => {
      const dist = (d.baseLat !== null && d.baseLng !== null && hospLat !== null && hospLng !== null)
        ? haversineDistance(d.baseLat, d.baseLng, hospLat, hospLng)
        : Infinity;
      return { ...d, dist };
    });

    // Sort by distance ascending (closest first)
    driversWithDistance.sort((a, b) => a.dist - b.dist);

    // Build the option elements
    const zoneDriverOptions = driversWithDistance.map(d => {
      const distLabel = d.dist !== Infinity ? ` [${d.dist.toFixed(1)} km away]` : '';
      return `<option value="${d.id}" data-capacity="${d.carCapacity}" data-base-lat="${d.baseLat||''}" data-base-lng="${d.baseLng||''}" data-base-address="${(d.baseAddress||'').replace(/"/g,'&quot;')}" data-branch="${d.branch||''}">${d.name}${distLabel} — ${d.branch||'No branch'} (${d.vehicleLabel})</option>`;
    }).join('');

    const canPool = zone.nurses.length > 1;
    const poolBadge = canPool
      ? `<span style="background:var(--tms-green);color:#000;font-size:var(--text-xs);font-weight:700;padding:2px 10px;border-radius:var(--r-full);margin-left:8px;display:inline-block;vertical-align:middle">POOL</span>`
      : `<span style="background:rgba(255,255,255,0.06);color:var(--tms-text-muted);font-size:var(--text-xs);padding:2px 10px;border-radius:var(--r-full);margin-left:8px;display:inline-block;vertical-align:middle">SOLO</span>`;

    const section = document.createElement('div');
    section.className = 'zone-booking-section glass-card';
    section.style.cssText = 'margin-bottom:var(--sp-md);padding:var(--sp-lg);border:1px solid var(--tms-border);border-radius:var(--r-md);background:var(--tms-glass);';

    section.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;margin-bottom:var(--sp-sm)">
        <div>
          <h3 style="font-size:var(--text-base);font-weight:600;color:var(--tms-accent);margin:0;display:inline-flex;align-items:center;gap:6px">
            Cluster Group ${idx + 1}: ${zone.clusterName}
            ${poolBadge}
          </h3>
          <div style="font-size:var(--text-xs);color:var(--tms-text-muted);margin-top:2px">
            Nurses (${zone.nurses.length}): ${zone.nurses.map(n => n.name).join(', ')}
          </div>
        </div>
        <span style="background:rgba(51,153,255,0.12);color:var(--tms-accent);font-size:11px;font-weight:600;padding:2px 8px;border-radius:4px">
          ${zone.repHospital.hospitalName}
        </span>
      </div>

      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:var(--sp-md);margin-top:var(--sp-md)">
        <div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label" style="font-size:var(--text-xs);margin-bottom:4px">Assign Driver</label>
            <select class="form-select zone-driver-select" id="zone-driver-select-${idx}" onchange="selectDriverForZone(${idx}, this.value)">
              <option value="">— Select driver —</option>
              ${zoneDriverOptions}
            </select>
            <div id="zone-driver-base-${idx}" style="font-size:10px;color:var(--tms-text-dim);margin-top:4px;display:none">
              📍 Trip starts from driver's address
            </div>
          </div>

          <div class="form-group" style="margin-top:var(--sp-md);margin-bottom:0">
            <label class="form-label" style="font-size:var(--text-xs);margin-bottom:4px">Add-on Fee (£, optional)</label>
            <input type="number" class="form-input zone-addons-input" id="zone-addons-${idx}" placeholder="0.00" min="0" step="0.01" value="${zone.addons || 0}" oninput="changeAddonsForZone(${idx}, this.value)">
          </div>
        </div>

        <div>
          <div class="zone-fare-display-box" id="zone-fare-box-${idx}" style="background:rgba(255,255,255,0.02);border:1px solid var(--tms-border);border-radius:var(--r-md);padding:var(--sp-md);min-height:100px;display:flex;flex-direction:column;justify-content:center">
            <div style="display:flex;justify-content:space-between;align-items:center">
              <div>
                <div style="font-size:10px;color:var(--tms-text-muted);text-transform:uppercase;letter-spacing:0.05em">Fare Share Per Nurse</div>
                <div style="font-size:var(--text-2xl);font-weight:700;color:var(--tms-accent)" id="zone-fare-display-${idx}">£—</div>
              </div>
              <div id="zone-fare-spinner-${idx}" style="display:none"><div class="spinner"></div></div>
            </div>
            <div id="zone-fare-breakdown-${idx}" style="margin-top:8px;font-size:var(--text-xs);color:var(--tms-text-muted)">
              Select a driver to view the fare breakdown.
            </div>
          </div>
        </div>
      </div>

      <div id="zone-waypoints-section-${idx}" style="margin-top:var(--sp-md);display:none">
        <label class="form-label" style="font-size:var(--text-xs)">Optimised Route</label>
        <div id="zone-waypoints-list-${idx}" style="font-size:var(--text-xs);background:rgba(255,255,255,0.01);border:1px solid var(--tms-border);border-radius:var(--r-md);padding:var(--sp-sm)"></div>
      </div>
    `;

    container.appendChild(section);

    // Restore selections
    if (zone.driverId) {
      const sel = document.getElementById(`zone-driver-select-${idx}`);
      if (sel) sel.value = zone.driverId;
      renderZoneFareEstimate(idx);
    }
  });

  refreshConfirmButton();
}

window.selectDriverForZone = function(idx, driverId) {
  const zone = state.zones[idx];
  zone.driverId = parseInt(driverId) || null;
  const baseEl = document.getElementById(`zone-driver-base-${idx}`);
  if (zone.driverId) {
    const sel = document.getElementById(`zone-driver-select-${idx}`);
    const opt = sel.options[sel.selectedIndex];
    zone.driverCapacity = parseInt(opt.dataset.capacity) || 4;
    zone.driverBaseLat  = parseFloat(opt.dataset.baseLat) || null;
    zone.driverBaseLng  = parseFloat(opt.dataset.baseLng) || null;
    zone.driverBaseAddr = opt.dataset.baseAddress || '';
    if (baseEl && zone.driverBaseAddr) {
      baseEl.innerHTML = `📍 Starts from: <strong>${zone.driverBaseAddr}</strong>`;
      baseEl.style.display = 'block';
    }
    
    // Recalculate waypoints sequence, total distance, and estimated times client-side
    calculateZoneRoutes(zone);
    renderPoolZones(state.zones);
    updatePickupTimeDisplays();

    renderZoneFareEstimate(idx);
  } else {
    zone.fareData = null;
    zone.waypoints = null;
    if (baseEl) baseEl.style.display = 'none';
    document.getElementById(`zone-fare-display-${idx}`).textContent = '£—';
    document.getElementById(`zone-fare-breakdown-${idx}`).innerHTML = 'Select a driver to view the fare breakdown.';
    document.getElementById(`zone-waypoints-section-${idx}`).style.display = 'none';
    
    // Clear and update timings UI
    renderPoolZones(state.zones);
    updatePickupTimeDisplays();
  }
  refreshConfirmButton();
};

window.changeAddonsForZone = function(idx, val) {
  const zone = state.zones[idx];
  zone.addons = parseFloat(val) || 0;
  if (zone.driverId) {
    renderZoneFareEstimate(idx);
  }
};

async function renderZoneFareEstimate(idx) {
  const zone = state.zones[idx];
  if (!zone.driverId || !zone.nurses.length || !state.bookingAgentId) return;

  const fareDisplay = document.getElementById(`zone-fare-display-${idx}`);
  const breakdown   = document.getElementById(`zone-fare-breakdown-${idx}`);
  const spinner     = document.getElementById(`zone-fare-spinner-${idx}`);
  const wpSection   = document.getElementById(`zone-waypoints-section-${idx}`);
  const wpList      = document.getElementById(`zone-waypoints-list-${idx}`);

  if (spinner)     spinner.style.display = 'block';
  if (fareDisplay) fareDisplay.textContent = '£…';

  const nursesToEstimate = zone.nurses.slice(0, zone.driverCapacity);

  const hospIdsMap = {};
  nursesToEstimate.forEach(n => {
    hospIdsMap[n.id] = state.nurseAssignments[n.id]?.hospitalId;
  });

  const payload = {
    pickup_address:   zone.nurses[0]?.homeAddress || '',
    pickup_lat:       zone.nurses[0]?.homeLat || null,
    pickup_lng:       zone.nurses[0]?.homeLng || null,
    hospital_id:      zone.repHospital.hospitalId,
    hospital_ids:     hospIdsMap,
    driver_id:        zone.driverId,
    booking_agent_id: state.bookingAgentId,
    addons:           zone.addons || 0,
    nurses:           nursesToEstimate.map(n => ({
      id:        parseInt(n.id),
      direction: state.nurseDirections[n.id] || state.direction,
    })),
  };

  try {
    const res  = await fetch(TMS.estimateUrl, { method: 'POST', headers: csrfHeaders(), body: JSON.stringify(payload) });
    const data = await res.json();

    if (!res.ok) {
      if (fareDisplay) fareDisplay.textContent = 'Error';
      if (breakdown)   breakdown.innerHTML = `<div class="alert alert-error">${data.error || 'Fare estimate failed.'}</div>`;
      return;
    }

    zone.fareData = data;
    
    // Calculate sequential times on the server-returned waypoints
    const scheduledTime = state.scheduledAt ? new Date(state.scheduledAt) : new Date();
    let prevLat = data.waypoints && data.waypoints[0] ? data.waypoints[0].lat : null;
    let prevLng = data.waypoints && data.waypoints[0] ? data.waypoints[0].lng : null;
    let currentTime = new Date(scheduledTime);
    
    if (data.waypoints && data.waypoints[0]) {
      data.waypoints[0].time = new Date(currentTime);
    }
    
    if (data.waypoints) {
      for (let i = 1; i < data.waypoints.length; i++) {
        const wp = data.waypoints[i];
        if (prevLat !== null && prevLng !== null && wp.lat !== null && wp.lng !== null) {
          const dist = haversineDistance(prevLat, prevLng, wp.lat, wp.lng);
          const travelTimeMinutes = Math.round(dist * 1.2);
          currentTime = new Date(currentTime.getTime() + travelTimeMinutes * 60 * 1000);
        }
        wp.time = new Date(currentTime);
        prevLat = wp.lat;
        prevLng = wp.lng;
        
        // Match nurse to assign nurseId
        const nurse = zone.nurses.find(n => n.name === wp.name);
        if (nurse) {
          wp.nurseId = nurse.id;
          if (!state.nurseAssignments[nurse.id]) {
            state.nurseAssignments[nurse.id] = {};
          }
          state.nurseAssignments[nurse.id].calculatedPickupTime = wp.time;
        }
      }
    }
    
    zone.waypoints = data.waypoints;
    renderPoolZones(state.zones);
    updatePickupTimeDisplays();

    const count = nursesToEstimate.length;
    const scenario = data.scenarios?.[count];
    if (scenario) {
      if (fareDisplay) fareDisplay.textContent = fmt(scenario.per_nurse);
      
      const fuelLabel = scenario.fuel_adjustment_type === 'percentage'
        ? `${scenario.fuel_adjustment_value}% of base`
        : `Flat ${fmt(scenario.fuel_adjustment_value)}`;

      if (breakdown) {
        breakdown.innerHTML = `
          <div class="fare-line" style="display:flex;justify-content:space-between"><span>Distance:</span><span>${parseFloat(scenario.driver_distance_km).toFixed(2)} km</span></div>
          <div class="fare-line" style="display:flex;justify-content:space-between"><span>Base Fare:</span><span>${fmt(scenario.base_fare)}</span></div>
          <div class="fare-line" style="display:flex;justify-content:space-between"><span>Fuel Adj. (${fuelLabel}):</span><span>${fmt(scenario.fuel_adjustment_amt)}</span></div>
          <div class="fare-line" style="display:flex;justify-content:space-between"><span>Add-ons:</span><span>${fmt(scenario.addons)}</span></div>
          <div class="fare-line total-line" style="display:flex;justify-content:space-between;border-top:1px dashed var(--tms-border);padding-top:4px;margin-top:4px;font-weight:600"><span>Total Trip:</span><span>${fmt(scenario.total_fare)}</span></div>
        `;
      }

      // Render waypoints
      if (wpSection && wpList && data.waypoints) {
        wpSection.style.display = 'block';
        wpList.innerHTML = data.waypoints.map(wp => {
          const timeStr = wp.time ? formatTime(new Date(wp.time)) : '—';
          return `
            <div style="display:flex;justify-content:space-between;padding:2px 0;border-bottom:1px solid rgba(255,255,255,0.02)">
              <strong>${wp.name} <span style="color:var(--tms-accent);font-weight:normal;margin-left:6px">🕒 ${timeStr}</span></strong>
              <span style="color:var(--tms-accent);font-size:10px">${wp.action}</span>
            </div>
            <div style="color:var(--tms-text-dim);font-size:10px;margin-bottom:4px">${wp.address}</div>
          `;
        }).join('');
      }
    }

  } catch (err) {
    if (fareDisplay) fareDisplay.textContent = 'Error';
    console.error('[TMS] Fare estimate error', err);
  } finally {
    if (spinner) spinner.style.display = 'none';
  }
}

function refreshConfirmButton() {
  const btn = document.getElementById('btn-confirm');
  if (!btn) return;
  const allDriversSelected = state.zones.length > 0 && state.zones.every(z => z.driverId);
  btn.disabled = !allDriversSelected;
}

// ── Booking Confirmation ───────────────────────────────────────────────────
window.submitBooking = async function () {
  const btn      = document.getElementById('btn-confirm');
  const spinner  = document.getElementById('confirm-spinner');
  const errorBox = document.getElementById('booking-error');

  // Pre-submit guards
  if (!state.zones.length) {
    alert('No clusters found.');
    return;
  }

  const missingDriver = state.zones.find(z => !z.driverId);
  if (missingDriver) {
    alert(`Please assign a driver to all clusters (missing driver for "${missingDriver.clusterName}").`);
    return;
  }

  btn.disabled = true;
  if (spinner)  spinner.style.display = 'inline-block';
  if (errorBox) errorBox.style.display = 'none';

  const results = [];
  try {
    for (let idx = 0; idx < state.zones.length; idx++) {
      const zone = state.zones[idx];
      const nursesToBook = zone.nurses.slice(0, zone.driverCapacity);
      const nurseIds     = nursesToBook.map(n => n.id);
      const directionsMap = {};
      nurseIds.forEach(id => { directionsMap[id] = state.nurseDirections[id] || state.direction; });

      const pickupTimes = {};
      nurseIds.forEach(id => {
        pickupTimes[id] = state.nurseAssignments[id]?.pickupTime || state.scheduledAt;
      });

      const distKm = Math.max(0.1, zone.fareData?.optimized_distance_km || 1.0);

      const hospitalIdsMap = {};
      nurseIds.forEach(id => {
        hospitalIdsMap[id] = state.nurseAssignments[id]?.hospitalId;
      });

      const payload = {
        direction:          state.direction,
        directions:         directionsMap,
        pickup_times:       pickupTimes,
        pickup_address:     nursesToBook[0]?.homeAddress || '',
        pickup_lat:         nursesToBook[0]?.homeLat || null,
        pickup_lng:         nursesToBook[0]?.homeLng || null,
        dropoff_address:    zone.repHospital.hospitalAddress,
        dropoff_lat:        zone.repHospital.hospitalLat,
        dropoff_lng:        zone.repHospital.hospitalLng,
        hospital_ids:       hospitalIdsMap,
        driver_distance_km: distKm,
        waiting_minutes:    0,
        addons:             zone.addons || 0,
        scheduled_at:       state.scheduledAt,
        cluster_id:         zone.clusterId,
        hospital_id:        zone.repHospital.hospitalId,
        driver_id:          zone.driverId,
        booking_agent_id:   state.bookingAgentId,
        nurse_ids:          nurseIds,
      };

      const res = await fetch(TMS.confirmUrl, { method: 'POST', headers: csrfHeaders(), body: JSON.stringify(payload) });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(`Cluster "${zone.clusterName}": ${data.error || 'Confirmation failed'}`);
      }
      results.push({ zone, data });
    }

    // Success! Show confirmation modal with summary of all confirmed bookings
    const modal = document.getElementById('confirm-modal');
    if (modal) {
      // Hide the single elements
      const singleTripId = document.getElementById('modal-trip-id');
      if (singleTripId) singleTripId.style.display = 'none';
      const singleRef = document.getElementById('modal-booking-ref');
      if (singleRef) singleRef.style.display = 'none';

      const summaryContainer = document.querySelector('.modal-summary');
      if (summaryContainer) {
        summaryContainer.innerHTML = results.map(({ zone, data }) => `
          <div style="border-bottom:1px solid rgba(255,255,255,0.08);padding-bottom:10px;margin-bottom:10px;text-align:left">
            <div style="font-weight:700;color:var(--tms-accent);font-size:var(--text-sm)">${zone.clusterName}</div>
            <div style="display:flex;justify-content:space-between;font-family:monospace;font-size:var(--text-xs);margin-top:4px">
              <span>Trip ID: <strong style="color:var(--tms-text)">${data.trip_id}</strong></span>
              <span>Ref: <strong style="color:var(--tms-text)">${data.booking_refs?.[0] || '—'}</strong></span>
            </div>
            <div style="display:flex;justify-content:space-between;font-size:var(--text-xs);margin-top:3px;color:var(--tms-text-muted)">
              <span>Nurses: ${data.nurse_count} booked</span>
              <span style="color:var(--tms-green);font-weight:600">Share: ${fmt(data.fare_share)}</span>
            </div>
            <div style="margin-top:8px;text-align:right">
              <a href="${data.redirect}" class="btn btn-secondary" style="font-size:10px;padding:3px 8px;display:inline-flex" target="_blank">View Details &rarr;</a>
            </div>
          </div>
        `).join('');
      }

      const viewBtn = document.getElementById('modal-view-btn');
      if (viewBtn && results[0]?.data.redirect) {
        viewBtn.textContent = 'View First Confirmation';
        viewBtn.href = results[0].data.redirect;
      }

      modal.classList.add('open');
    }

  } catch (err) {
    if (errorBox) {
      errorBox.style.display = 'block';
      errorBox.textContent   = err.message || 'Network error — please check your connection.';
    }
    console.error('[TMS] Submit error', err);
    btn.disabled = false;
  } finally {
    if (spinner) spinner.style.display = 'none';
  }
};

// Initial render on load
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => renderNurseRoster());
} else {
  renderNurseRoster();
}
