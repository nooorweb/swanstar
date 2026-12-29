<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$agencyRequestRole = strtolower(trim((string) ($user_role ?? '')));
if (in_array($agencyRequestRole, ['bd', 'sub_admin'], true)) {
    echo '<div class="main-panel"><div class="content-wrapper"><div class="alert alert-danger">Agency approval is not available in the ' . ($agencyRequestRole === 'bd' ? 'BD' : 'Admin') . ' panel.</div></div></div>';
    foot();
    exit;
}
?>

<h1 class="mb-2">Agency Requests</h1>
<p class="text-muted mb-4">
  All agency requests that normally wait for the owner in the app: BD/staff create, host join/quit, and follow invites.
  Approve from here until the app is on Play Store.
</p>
<div id="reqAlert"></div>

<div class="card shadow-sm mb-4">
  <div class="card-header bg-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h5 class="mb-0"><i class="mdi mdi-briefcase-plus"></i> Agency create requests (BD / staff / app)</h5>
    <div class="d-flex flex-wrap gap-2">
      <button class="btn btn-success btn-sm" type="button" onclick="bulkAction('creation', 'approve')"><i class="fas fa-check"></i> Approve Selected</button>
      <button class="btn btn-danger btn-sm" type="button" onclick="bulkAction('creation', 'reject')"><i class="fas fa-times"></i> Reject Selected</button>
      <button class="btn btn-dark btn-sm" type="button" onclick="loadCreations()">
        <i class="fas fa-sync-alt"></i> Refresh
      </button>
    </div>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-striped table-hover align-middle">
        <thead class="table-dark">
          <tr>
            <th><input type="checkbox" class="form-check-input" id="selectAllCreations" onchange="toggleAll(this, 'creation')"> ID</th>
            <th>Agency</th>
            <th>Owner</th>
            <th>Submitted by</th>
            <th>Requested</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="creationTableBody">
          <tr>
            <td colspan="7" class="text-center py-4">Loading...</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card shadow-sm mb-4">
  <div class="card-header bg-primary text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h5 class="mb-0"><i class="mdi mdi-account-check"></i> Host join / quit</h5>
    <div class="d-flex flex-wrap gap-2">
      <button class="btn btn-success btn-sm" type="button" onclick="bulkAction('requests', 'accept')"><i class="fas fa-check"></i> Accept Selected</button>
      <button class="btn btn-danger btn-sm" type="button" onclick="bulkAction('requests', 'reject')"><i class="fas fa-times"></i> Reject Selected</button>
      <select id="filterType" class="form-select form-select-sm" style="width:auto;">
        <option value="all">All types</option>
        <option value="join" selected>Join</option>
        <option value="quit">Quit</option>
      </select>
      <select id="filterStatus" class="form-select form-select-sm" style="width:auto;">
        <option value="pending" selected>Pending</option>
        <option value="accepted">Accepted</option>
        <option value="rejected">Rejected</option>
        <option value="all">All</option>
      </select>
      <button class="btn btn-light btn-sm" id="refreshRequests">
        <i class="fas fa-sync-alt"></i> Refresh
      </button>
    </div>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-striped table-hover align-middle">
        <thead class="table-dark">
          <tr>
            <th><input type="checkbox" class="form-check-input" id="selectAllRequests" onchange="toggleAll(this, 'requests')"> ID</th>
            <th>Type</th>
            <th>Host</th>
            <th>Agency</th>
            <th>Owner</th>
            <th>Requested</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="requestsTableBody">
          <tr>
            <td colspan="8" class="text-center py-4">Loading...</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card shadow-sm mb-4">
  <div class="card-header bg-info text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h5 class="mb-0"><i class="mdi mdi-account-plus"></i> Follow / join invites</h5>
    <div class="d-flex flex-wrap gap-2">
      <button class="btn btn-success btn-sm" type="button" onclick="bulkAction('invite', 'accept')"><i class="fas fa-check"></i> Accept Selected</button>
      <button class="btn btn-danger btn-sm" type="button" onclick="bulkAction('invite', 'decline')"><i class="fas fa-times"></i> Reject Selected</button>
      <button class="btn btn-light btn-sm" type="button" onclick="loadInvites()">
        <i class="fas fa-sync-alt"></i> Refresh
      </button>
    </div>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-striped table-hover align-middle">
        <thead class="table-dark">
          <tr>
            <th><input type="checkbox" class="form-check-input" id="selectAllInvites" onchange="toggleAll(this, 'invite')"> ID</th>
            <th>User</th>
            <th>Agency</th>
            <th>Owner</th>
            <th>Requested</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="inviteTableBody">
          <tr>
            <td colspan="7" class="text-center py-4">Loading...</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function getAdminApiBase() {
  const cfg = window.ADMIN_APP_CONFIG || {};
  let base = (cfg.apiBaseUrl || window.location.origin || '').replace(/\/$/, '');
  const host = (window.location.hostname || '').toLowerCase();
  if (host.includes('sukoonstarlive') || !base) {
    base = 'https://swanstarvoice.online';
  }
  return base + '/';
}
const API_BASE = getAdminApiBase();
const API_URL = API_BASE + 'agency_requests_api.php';
const CREATE_API = API_BASE + 'agency_manager.php';
const FOLLOW_API = API_BASE + 'agency_follow_api.php';

function esc(v) {
  return String(v ?? '').replace(/[&<>"']/g, function (c) {
    return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]);
  });
}

function showAlert(msg, type) {
  const box = document.getElementById('reqAlert');
  box.innerHTML = '<div class="alert alert-' + (type || 'info') + ' alert-dismissible fade show">' +
    esc(msg) + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
}

function loadCreations() {
  const body = document.getElementById('creationTableBody');
  body.innerHTML = '<tr><td colspan="7" class="text-center py-4">Loading...</td></tr>';
  const fd = new FormData();
  fd.append('action', 'get_pending_creations');
  fd.append('status', 'pending');
  fetch(CREATE_API, { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.status !== 'success') {
        body.innerHTML = '<tr><td colspan="7" class="text-center text-danger">' + esc(res.message || 'Failed') + '</td></tr>';
        return;
      }
      const rows = res.data || [];
      if (!rows.length) {
        body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No pending agency create requests.</td></tr>';
        return;
      }
      body.innerHTML = rows.map(function (row) {
        const rid = Number(row.request_id || 0);
        return '<tr>' +
          '<td><input type="checkbox" class="form-check-input cb-creation" value="' + rid + '"> ' + esc(rid) + '</td>' +
          '<td><strong>' + esc(row.agency_name || '—') + '</strong><br><small class="text-muted">' +
            esc(row.agency_code || '') + '</small></td>' +
          '<td>' + esc(row.owner_id || row.owner_unique_id || row.owner_user_id || '') + '</td>' +
          '<td>' + esc(row.submitted_by || row.created_by_role || '') + '</td>' +
          '<td><small>' + esc(row.created_at || '') + '</small></td>' +
          '<td><span class="badge bg-warning text-dark">Pending</span></td>' +
          '<td>' +
            '<button class="btn btn-success btn-sm me-1" onclick="decideCreation(' + rid + ',\'approve\')">Approve</button>' +
            '<button class="btn btn-outline-danger btn-sm" onclick="decideCreation(' + rid + ',\'reject\')">Reject</button>' +
          '</td>' +
          '</tr>';
      }).join('');
    })
    .catch(function () {
      body.innerHTML = '<tr><td colspan="7" class="text-center text-danger">Network error</td></tr>';
    });
}

function decideCreation(requestId, kind) {
  const label = kind === 'approve' ? 'approve and create this agency' : 'reject this agency request';
  if (!confirm('Are you sure you want to ' + label + ' (#' + requestId + ')?')) {
    return;
  }
  const fd = new FormData();
  fd.append('action', kind === 'approve' ? 'approve_agency_creation' : 'reject_agency_creation');
  fd.append('request_id', String(requestId));
  fetch(CREATE_API, { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      showAlert(res.message || (res.status === 'success' ? 'Done' : 'Failed'), res.status === 'success' ? 'success' : 'danger');
      loadCreations();
    })
    .catch(function () {
      showAlert('Network error', 'danger');
    });
}

function loadRequests() {
  const body = document.getElementById('requestsTableBody');
  body.innerHTML = '<tr><td colspan="8" class="text-center py-4">Loading...</td></tr>';
  const fd = new FormData();
  fd.append('action', 'admin_list');
  fd.append('type', document.getElementById('filterType').value);
  fd.append('status', document.getElementById('filterStatus').value);
  fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.status !== 'success') {
        body.innerHTML = '<tr><td colspan="8" class="text-center text-danger">' + esc(res.message || 'Failed') + '</td></tr>';
        return;
      }
      const rows = res.data || [];
      if (!rows.length) {
        body.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No requests found.</td></tr>';
        return;
      }
      body.innerHTML = rows.map(function (row) {
        const type = String(row.type || '');
        const status = String(row.status || '');
        const typeBadge = type === 'quit'
          ? '<span class="badge bg-warning text-dark">Quit</span>'
          : '<span class="badge bg-info">Join</span>';
        let statusBadge = '<span class="badge bg-secondary">' + esc(status) + '</span>';
        if (status === 'pending') statusBadge = '<span class="badge bg-primary">Pending</span>';
        if (status === 'accepted') statusBadge = '<span class="badge bg-success">Accepted</span>';
        if (status === 'rejected') statusBadge = '<span class="badge bg-danger">Rejected</span>';
        const hostName = row.host_name || row.host_username || '—';
        const hostId = row.host_id || row.request_user_id || '';
        const hostUid = row.host_unique_id || '';
        const ownerName = row.owner_name || row.owner_username || '—';
        const actions = status === 'pending'
          ? '<button class="btn btn-success btn-sm me-1" onclick="verifyReq(' + Number(row.request_id) + ',\'accept\')">Accept</button>' +
            '<button class="btn btn-outline-danger btn-sm" onclick="verifyReq(' + Number(row.request_id) + ',\'reject\')">Reject</button>'
          : '—';
        return '<tr>' +
          '<td><input type="checkbox" class="form-check-input cb-requests" value="' + row.request_id + '"> ' + esc(row.request_id) + '</td>' +
          '<td>' + typeBadge + '</td>' +
          '<td><strong>' + esc(hostName) + '</strong><br><small class="text-muted">ID ' + esc(hostId) +
            (hostUid ? ' · ' + esc(hostUid) : '') +
            (row.host_country ? '<br>' + esc(row.host_country) : '') +
            '</small></td>' +
          '<td><strong>' + esc(row.agency_name || '—') + '</strong><br><small class="text-muted">#' +
            esc(row.agency_id) + (row.agency_code ? ' · ' + esc(row.agency_code) : '') + '</small></td>' +
          '<td>' + esc(ownerName) + '<br><small class="text-muted">ID ' + esc(row.owner_id || row.owner_ref || '') + '</small></td>' +
          '<td><small>' + esc(row.created_at || '') + '</small></td>' +
          '<td>' + statusBadge + '</td>' +
          '<td>' + actions + '</td>' +
          '</tr>';
      }).join('');
    })
    .catch(function () {
      body.innerHTML = '<tr><td colspan="8" class="text-center text-danger">Network error</td></tr>';
    });
}

function verifyReq(requestId, kind) {
  const label = kind === 'accept' ? 'accept / verify' : 'reject';
  if (!confirm('Are you sure you want to ' + label + ' request #' + requestId + '?')) {
    return;
  }
  const fd = new FormData();
  fd.append('action', kind === 'accept' ? 'admin_accept' : 'admin_reject');
  fd.append('request_id', String(requestId));
  fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      showAlert(res.message || (res.status === 'success' ? 'Done' : 'Failed'), res.status === 'success' ? 'success' : 'danger');
      loadRequests();
    })
    .catch(function () {
      showAlert('Network error', 'danger');
    });
}

function loadInvites() {
  const body = document.getElementById('inviteTableBody');
  body.innerHTML = '<tr><td colspan="7" class="text-center py-4">Loading...</td></tr>';
  const fd = new FormData();
  fd.append('action', 'admin_list');
  fd.append('status', 'pending');
  fetch(FOLLOW_API, { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.status !== 'success') {
        body.innerHTML = '<tr><td colspan="7" class="text-center text-danger">' + esc(res.message || 'Failed') + '</td></tr>';
        return;
      }
      const rows = res.data || [];
      if (!rows.length) {
        body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No pending follow invites.</td></tr>';
        return;
      }
      body.innerHTML = rows.map(function (row) {
        const rid = Number(row.request_id || row.invite_id || row.id || 0);
        const status = String(row.status || 'pending');
        const actions = status === 'pending'
          ? '<button class="btn btn-success btn-sm me-1" onclick="decideInvite(' + rid + ',\'accept\')">Accept</button>' +
            '<button class="btn btn-outline-danger btn-sm" onclick="decideInvite(' + rid + ',\'decline\')">Reject</button>'
          : '—';
        return '<tr>' +
          '<td><input type="checkbox" class="form-check-input cb-creation" value="' + rid + '"> ' + esc(rid) + '</td>' +
          '<td><strong>' + esc(row.name || row.username || '—') + '</strong><br><small class="text-muted">ID ' +
            esc(row.user_id || '') + (row.unique_user_id ? ' · ' + esc(row.unique_user_id) : '') + '</small></td>' +
          '<td><strong>' + esc(row.agency_name || '—') + '</strong><br><small class="text-muted">' +
            esc(row.agency_code || '') + '</small></td>' +
          '<td>' + esc(row.owner_username || row.owner_id || row.owner_user_id || '') + '</td>' +
          '<td><small>' + esc(row.created_at || '') + '</small></td>' +
          '<td><span class="badge bg-warning text-dark">' + esc(status) + '</span></td>' +
          '<td>' + actions + '</td>' +
          '</tr>';
      }).join('');
    })
    .catch(function () {
      body.innerHTML = '<tr><td colspan="7" class="text-center text-danger">Network error</td></tr>';
    });
}

function decideInvite(requestId, kind) {
  const label = kind === 'accept' ? 'accept this invite and add the user' : 'reject this invite';
  if (!confirm('Are you sure you want to ' + label + ' (#' + requestId + ')?')) {
    return;
  }
  const fd = new FormData();
  fd.append('action', kind === 'accept' ? 'admin_accept' : 'admin_decline');
  fd.append('request_id', String(requestId));
  fetch(FOLLOW_API, { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      showAlert(res.message || (res.status === 'success' ? 'Done' : 'Failed'), res.status === 'success' ? 'success' : 'danger');
      loadInvites();
    })
    .catch(function () {
      showAlert('Network error', 'danger');
    });
}


function toggleAll(checkboxElem, type) {
  const isChecked = checkboxElem.checked;
  document.querySelectorAll('.cb-' + type).forEach(cb => cb.checked = isChecked);
}

async function bulkAction(type, kind) {
  const cbs = document.querySelectorAll('.cb-' + type + ':checked');
  if (!cbs.length) {
    alert('No requests selected');
    return;
  }
  
  const label = kind.replace('admin_', '').replace('_agency_creation', '');
  if (!confirm(`Are you sure you want to ${label} ${cbs.length} selected requests?`)) {
    return;
  }
  
  let successCount = 0;
  let failCount = 0;
  
  // Disable buttons during processing
  const btnDiv = cbs[0].closest('.card').querySelector('.card-header .d-flex');
  const originalHtml = btnDiv.innerHTML;
  btnDiv.innerHTML = '<span class="text-white">Processing ' + cbs.length + ' items... Please wait.</span>';
  
  for (let cb of cbs) {
    const rid = cb.value;
    const fd = new FormData();
    
    let api = '';
    if (type === 'creation') {
        api = CREATE_API;
        fd.append('action', kind === 'approve' ? 'approve_agency_creation' : 'reject_agency_creation');
    } else if (type === 'requests') {
        api = API_URL;
        fd.append('action', kind === 'accept' ? 'admin_accept' : 'admin_reject');
    } else if (type === 'invite') {
        api = FOLLOW_API;
        fd.append('action', kind === 'accept' ? 'admin_accept' : 'admin_decline');
    }
    
    fd.append('request_id', String(rid));
    
    try {
      const r = await fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' });
      const res = await r.json();
      if (res.status === 'success') {
          successCount++;
      } else {
          failCount++;
      }
    } catch(e) {
      failCount++;
    }
  }
  
  btnDiv.innerHTML = originalHtml;
  
  showAlert(`Bulk action complete. Success: ${successCount}, Failed: ${failCount}`, failCount > 0 ? 'warning' : 'success');
  
  if (type === 'creation') {
      loadCreations();
      document.getElementById('selectAllCreations').checked = false;
  } else if (type === 'requests') {
      loadRequests();
      document.getElementById('selectAllRequests').checked = false;
  } else if (type === 'invite') {
      loadInvites();
      document.getElementById('selectAllInvites').checked = false;
  }
}

document.getElementById('refreshRequests').addEventListener('click', loadRequests);

document.getElementById('filterType').addEventListener('change', loadRequests);
document.getElementById('filterStatus').addEventListener('change', loadRequests);
loadCreations();
loadRequests();
loadInvites();
</script>
