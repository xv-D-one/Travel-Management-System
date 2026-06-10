/**
 * NSG TMS — Cluster Board Drag-and-Drop JS
 * Handles: HTML5 drag/drop, AJAX cluster reassignment, capacity validation, toast feedback
 */

'use strict';

let draggedBookingId = null;
let dragSourceColumn = null;

// ── Drag Start ─────────────────────────────────────────────────────────────
window.handleDragStart = function(event, bookingId) {
  draggedBookingId = bookingId;
  dragSourceColumn = event.currentTarget.closest('.cluster-column');
  event.currentTarget.classList.add('dragging');
  event.dataTransfer.effectAllowed = 'move';
  event.dataTransfer.setData('text/plain', bookingId);
};

// ── Drag End ───────────────────────────────────────────────────────────────
window.handleDragEnd = function(event) {
  event.currentTarget.classList.remove('dragging');
  document.querySelectorAll('.cluster-column').forEach(c => c.classList.remove('drag-over'));
};

// ── Drag Over (target column) ──────────────────────────────────────────────
window.handleDragOver = function(event) {
  event.preventDefault();
  event.dataTransfer.dropEffect = 'move';
  event.currentTarget.closest('.cluster-column')?.classList.add('drag-over');
};

// ── Drag Leave ─────────────────────────────────────────────────────────────
window.handleDragLeave = function(event) {
  const column = event.currentTarget.closest('.cluster-column');
  if (!column.contains(event.relatedTarget)) {
    column.classList.remove('drag-over');
  }
};

// ── Drop ───────────────────────────────────────────────────────────────────
window.handleDrop = function(event, targetClusterId) {
  event.preventDefault();
  const column = event.currentTarget.closest('.cluster-column');
  column.classList.remove('drag-over');

  if (!draggedBookingId) return;

  // Don't do anything if dropped on the same cluster
  if (dragSourceColumn && dragSourceColumn.dataset.clusterId == targetClusterId) {
    showToast('Same cluster — no change.', 'info');
    return;
  }

  reassignBooking(draggedBookingId, targetClusterId);
};

// ── AJAX Reassignment ──────────────────────────────────────────────────────
async function reassignBooking(bookingId, clusterId) {
  showToast('Reassigning...', 'info');

  try {
    const res = await fetch(CLUSTER_CONFIG.assignUrl, {
      method: 'PATCH',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': CLUSTER_CONFIG.csrfToken,
        'Accept':       'application/json',
      },
      body: JSON.stringify({ booking_id: bookingId, cluster_id: clusterId }),
    });

    const data = await res.json();

    if (!res.ok) {
      showToast(data.error || 'Reassignment failed — cluster may be full.', 'error');
      return;
    }

    showToast('Booking moved successfully!', 'success');

    // Move the card in the DOM or trigger reload
    const card   = document.getElementById(`booking-card-${bookingId}`);
    const target = document.querySelector(`#cluster-col-${clusterId} .cluster-cards`);

    if (card && target) {
      const placeholder = target.querySelector('[data-placeholder]');
      if (placeholder) placeholder.remove();

      target.appendChild(card);
      setTimeout(() => { window.location.reload(); }, 1000);
    } else {
      window.location.reload();
    }

  } catch (err) {
    showToast('Network error during reassignment.', 'error');
    console.error('[TMS Clusters] Drop error', err);
  } finally {
    draggedBookingId = null;
    dragSourceColumn = null;
  }
}

// ── Toast ──────────────────────────────────────────────────────────────────
let toastTimer = null;

function showToast(msg, type) {
  const toast = document.getElementById('drag-toast');
  if (!toast) return;

  const colours = {
    success: 'var(--tms-green)',
    error:   'var(--tms-red)',
    info:    'var(--tms-accent)',
  };

  toast.textContent = msg;
  toast.style.borderColor = colours[type] || colours.info;
  toast.style.color       = colours[type] || colours.info;
  toast.style.display     = 'block';

  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { toast.style.display = 'none'; }, 3000);
}
