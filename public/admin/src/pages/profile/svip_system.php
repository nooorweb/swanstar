<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
if ($user_id <= 0) {
  header("Location: " . BASE_URL . "../login/");
  exit();
}
head();
?>

<div class="container-fluid py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h1 class="h3 mb-0 text-gray-800"><i class="mdi mdi-crown me-2"></i>SVIP System</h1>
      <p class="text-muted mb-0">New SVIP1-SVIP8 system (separate tables)</p>
    </div>
  </div>

  <div class="row">
    <div class="col-lg-7 mb-4">
      <div class="card shadow">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
          <strong>SVIP Levels (Points / Coins + Daily Coins)</strong>
          <small class="text-muted"><i class="mdi mdi-information-outline me-1"></i>1 Gold Coin = 1 Point</small>
        </div>
        <div class="card-body">
          <div class="table-responsive">
            <table class="table table-bordered table-sm">
              <thead class="table-light">
                <tr>
                  <th>Level</th><th>Points (Coins)</th><th>Daily Coins</th><th>Duration</th><th>EXP Range</th><th>Status</th><th>Action</th>
                </tr>
              </thead>
              <tbody id="svipLevelsBody">
                <tr><td colspan="7" class="text-center text-muted">Loading...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-5 mb-4">
      <div class="card shadow mb-4">
        <div class="card-header bg-white"><strong>Send Free SVIP</strong></div>
        <div class="card-body">
          <div class="mb-2"><input id="freeUserId" class="form-control" placeholder="User ID"></div>
          <div class="mb-2">
            <select id="freeSvipLevel" class="form-select">
              <option value="">Select SVIP Level (active only)</option>
            </select>
          </div>
          <div class="mb-2"><input id="freeDays" class="form-control" value="30" placeholder="Duration Days"></div>
          <button class="btn btn-primary w-100" onclick="sendFreeSvip()">Send Free SVIP</button>
        </div>
      </div>

      <div class="card shadow">
        <div class="card-header bg-white"><strong>SVIP User Monitoring</strong></div>
        <div class="card-body">
          <button class="btn btn-outline-primary mb-3" onclick="loadSvipUsers()">Refresh SVIP Users</button>
          <div class="table-responsive" style="max-height:300px;">
            <table class="table table-sm">
              <thead><tr><th>User</th><th>SVIP</th><th>Expires</th><th>Action</th></tr></thead>
              <tbody id="svipUsersBody"><tr><td colspan="4" class="text-muted text-center">No data</td></tr></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="row">
    <div class="col-12 mb-4">
      <div class="card shadow">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
          <div>
            <strong>User Coins &amp; Exp</strong>
            <small class="text-muted ms-2">1 Gold Coin = 1 EXP</small>
          </div>
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="input-group input-group-sm" style="width: 250px;">
              <input type="text" id="coinsExpSearchInput" class="form-control" placeholder="Search User ID or Name..." onkeydown="if(event.key==='Enter') searchCoinsExp()">
              <button class="btn btn-outline-primary" type="button" onclick="searchCoinsExp()" title="Search"><i class="mdi mdi-magnify"></i> Search</button>
              <button class="btn btn-outline-secondary" type="button" onclick="clearCoinsExpSearch()" title="Clear">Clear</button>
            </div>
            <button class="btn btn-primary btn-sm" onclick="openDirectEditScoreModal()"><i class="mdi mdi-plus-circle-outline me-1"></i>Edit User Score</button>
            <label class="small text-muted mb-0 ms-2" for="coinsExpPageSize">Rows:</label>
            <select id="coinsExpPageSize" class="form-select form-select-sm" style="width:auto;" onchange="changeCoinsExpPageSize()">
              <option value="25">25</option>
              <option value="50" selected>50</option>
              <option value="100">100</option>
            </select>
            <button class="btn btn-outline-secondary btn-sm" onclick="loadUserCoinsExp()">Refresh</button>
          </div>
        </div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-sm table-bordered table-hover mb-0">
              <thead class="table-light">
                <tr>
                  <th>User Id</th>
                  <th>User Name</th>
                  <th>Country</th>
                  <th>Coins</th>
                  <th>Exp</th>
                  <th>SVIP Score</th>
                  <th style="width: 120px;">Action</th>
                </tr>
              </thead>
              <tbody id="userCoinsExpBody"><tr><td colspan="7" class="text-muted text-center py-4">No data</td></tr></tbody>
            </table>
          </div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
          <small id="coinsExpSummary" class="text-muted">Showing 0 of 0 users</small>
          <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-primary" id="coinsExpPrevBtn" onclick="changeCoinsExpPage(-1)" disabled>Previous</button>
            <button type="button" class="btn btn-outline-secondary disabled" id="coinsExpPageLabel">Page 1 of 1</button>
            <button type="button" class="btn btn-outline-primary" id="coinsExpNextBtn" onclick="changeCoinsExpPage(1)" disabled>Next</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="svipEditModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Edit SVIP <span id="editSvipLevelLabel"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2">
          <div class="col-md-6">
            <label class="form-label"><strong>Points Required (Coins)</strong></label>
            <input id="edit_price" type="number" min="0" step="0.01" class="form-control" placeholder="Points / Coins required to unlock">
            <small class="text-muted">1 Coin = 1 Point. User unlocks this SVIP with these points.</small>
          </div>
          <div class="col-md-6">
            <label class="form-label"><strong>Daily Coins Reward</strong></label>
            <input id="edit_daily_coins" type="number" min="0" class="form-control" placeholder="Daily coin bonus">
            <small class="text-muted">Coins granted daily during active subscription.</small>
          </div>
          <div class="col-md-6"><label class="form-label">Duration Days</label><input id="edit_duration_days" class="form-control"></div>
          <div class="col-md-6"><label class="form-label">Level status</label><select id="edit_is_active" class="form-select"><option value="1">Active</option><option value="0">Inactive</option></select></div>
          <div class="col-md-6">
            <label class="form-label">Min EXP</label>
            <input id="edit_min_exp" type="number" min="0" class="form-control" placeholder="Minimum EXP to earn this SVIP">
            <small class="text-muted">1 Gold Coin = 1 EXP</small>
          </div>
          <div class="col-md-6">
            <label class="form-label">Max EXP</label>
            <input id="edit_max_exp" type="number" min="0" class="form-control" placeholder="Maximum EXP for this SVIP">
            <small class="text-muted">User gets this SVIP when EXP is within range</small>
          </div>
          <div class="col-md-6"><label class="form-label">Upload Profile Frame File</label><input id="edit_profile_frame_file" type="file" class="form-control"></div>
          <div class="col-md-6"><label class="form-label">Upload Profile Card File</label><input id="edit_profile_card_style_file" type="file" class="form-control"></div>
          <div class="col-md-6"><label class="form-label">Upload Vehicle Entry File</label><input id="edit_vehicle_effect_file" type="file" class="form-control"></div>
          <div class="col-md-6"><label class="form-label">Upload Chat Bubble File</label><input id="edit_chat_bubble_file" type="file" class="form-control"></div>
          <div class="col-md-12"><label class="form-label">Upload SVIP Badge File</label><input id="edit_svip_badge_file" type="file" class="form-control"></div>
        </div>
        <div class="mt-3">
          <h6 class="mb-2">Current Assets Preview</h6>
          <div class="row g-2" id="svipAssetPreview"></div>
        </div>
        <input type="hidden" id="edit_svip_level">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="saveSvipBtn" onclick="saveSvipModal()">Save SVIP</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="editUserScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="mdi mdi-star-circle text-primary me-2"></i>Edit User SVIP Score</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-bold">User ID</label>
          <div class="input-group">
            <input type="number" id="editScoreUserId" class="form-control" placeholder="Enter User ID">
            <button class="btn btn-outline-secondary" type="button" id="lookupUserBtn" onclick="lookupUserScore()">Fetch User</button>
          </div>
          <small id="editScoreUserFeedback" class="text-muted d-block mt-1"></small>
        </div>

        <div class="card bg-light border-0 mb-3 p-3">
          <div class="d-flex justify-content-between mb-1">
            <span class="text-muted">User:</span>
            <strong id="editScoreUserNameDisplay">—</strong>
          </div>
          <div class="d-flex justify-content-between">
            <span class="text-muted">Current SVIP Score:</span>
            <strong class="text-primary fs-5" id="editScoreCurrentDisplay">0</strong>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-bold">Update Mode</label>
          <select id="editScoreMode" class="form-select" onchange="updateScorePreview()">
            <option value="set" selected>Set Exact Score (Overwrites to target value)</option>
            <option value="add">Add Points (+) (Increase user score)</option>
            <option value="deduct">Deduct Points (-) (Decrease user score)</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label fw-bold" id="editScoreAmountLabel">New SVIP Score</label>
          <input type="number" id="editScoreAmount" class="form-control" min="0" placeholder="e.g. 50000000" oninput="updateScorePreview()">
        </div>

        <div class="alert alert-info py-2 mb-3 d-flex justify-content-between align-items-center">
          <span class="small fw-bold">Preview Result:</span>
          <strong class="fs-6" id="editScorePreviewDisplay">0</strong>
        </div>

        <div class="mb-3">
          <label class="form-label fw-bold">Reason / Note <small class="text-muted">(recorded in ledger)</small></label>
          <input type="text" id="editScoreNote" class="form-control" placeholder="e.g. Admin balance adjustment / VIP promotion">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="saveUserScoreBtn" onclick="submitEditUserScore()">Save Score</button>
      </div>
    </div>
  </div>
</div>

<script>
const API_URL = `${window.location.origin}/svip_system_api.php`;
const API_TOKEN = '<CHANGE_ME>';
const ADMIN_ID = <?php echo (int)$user_id; ?>;
let svipLevelsMap = {};
let coinsExpPage = 1;
let coinsExpPageSize = 50;
let coinsExpTotalPages = 1;
let coinsExpTotal = 0;

function renderAssetPreview(label, path) {
  if (!path) {
    return `<div class="col-md-6"><div class="border rounded p-2 small text-muted"><strong>${label}:</strong> Not set</div></div>`;
  }
  const lower = String(path).toLowerCase();
  let preview = `<a href="/${path}" target="_blank">${path}</a>`;
  if (/\.(png|jpg|jpeg|gif|webp|svg)$/.test(lower)) {
    preview = `<img src="/${path}" alt="${label}" style="max-width:100%;max-height:120px;object-fit:contain;" class="border rounded p-1">`;
  } else if (/\.mp4$/.test(lower)) {
    preview = `<video src="/${path}" controls style="max-width:100%;max-height:140px;"></video>`;
  }
  return `<div class="col-md-6"><div class="border rounded p-2 small"><strong>${label}</strong><div class="mt-1">${preview}</div></div></div>`;
}

async function callApi(payload) {
  const res = await fetch(API_URL, {
    method: 'POST',
    headers: { 'Authorization': `Bearer ${API_TOKEN}` },
    body: new URLSearchParams(payload)
  });
  return res.json();
}

function rebuildFreeSvipLevelSelect(levels) {
  const sel = document.getElementById('freeSvipLevel');
  sel.innerHTML = '<option value="">Select SVIP Level (active only)</option>';
  const active = (levels || []).filter(v => Number(v.is_active) !== 0);
  active.forEach(v => {
    sel.innerHTML += `<option value="${v.svip_level}">SVIP ${v.svip_level}</option>`;
  });
  if (!active.length) {
    sel.innerHTML += '<option value="" disabled>No active levels — enable one in Edit</option>';
  }
}

function formatExpRange(minExp, maxExp) {
  const min = Number(minExp || 0).toLocaleString();
  const max = Number(maxExp || 0).toLocaleString();
  if (!maxExp || Number(maxExp) === 0) {
    return `${min}+`;
  }
  return `${min} - ${max}`;
}

async function loadSvipLevels() {
  const body = document.getElementById('svipLevelsBody');
  body.innerHTML = '<tr><td colspan="7" class="text-center text-muted">Loading...</td></tr>';
  const data = await callApi({ action: 'admin_get_svip_levels', admin_id: ADMIN_ID });
  if (data.status !== 'success') {
    body.innerHTML = `<tr><td colspan="7" class="text-danger text-center">${data.message}</td></tr>`;
    return;
  }
  rebuildFreeSvipLevelSelect(data.data.svip_levels);
  body.innerHTML = '';
  data.data.svip_levels.forEach(v => {
    svipLevelsMap[v.svip_level] = v;
    const active = Number(v.is_active) !== 0;
    const statusBadge = active
      ? '<span class="badge bg-success">Active</span>'
      : '<span class="badge bg-secondary">Inactive</span>';
    const displayPoints = (v.points_required && Number(v.points_required) > 0) ? v.points_required : (v.price ?? 0);
    body.innerHTML += `<tr>
      <td>SVIP ${v.svip_level}</td>
      <td><strong>${displayPoints}</strong></td>
      <td>${v.daily_coins}</td>
      <td>${v.duration_days}</td>
      <td>${formatExpRange(v.min_exp, v.max_exp)}</td>
      <td>${statusBadge}</td>
      <td><button class="btn btn-sm btn-primary" onclick="openSvipEditModal(${v.svip_level})">Edit</button></td>
    </tr>`;
  });
}

function openSvipEditModal(level) {
  const v = svipLevelsMap[level];
  if (!v) return;
  document.getElementById('editSvipLevelLabel').textContent = level;
  document.getElementById('edit_svip_level').value = level;
  const currentPoints = (v.points_required && Number(v.points_required) > 0) ? v.points_required : (v.price ?? 0);
  document.getElementById('edit_price').value = currentPoints;
  document.getElementById('edit_daily_coins').value = v.daily_coins ?? 0;
  document.getElementById('edit_duration_days').value = v.duration_days ?? 30;
  document.getElementById('edit_is_active').value = Number(v.is_active) !== 0 ? '1' : '0';
  document.getElementById('edit_min_exp').value = v.min_exp ?? 0;
  document.getElementById('edit_max_exp').value = v.max_exp ?? 0;
  document.getElementById('edit_profile_frame_file').value = '';
  document.getElementById('edit_profile_card_style_file').value = '';
  document.getElementById('edit_vehicle_effect_file').value = '';
  document.getElementById('edit_chat_bubble_file').value = '';
  document.getElementById('edit_svip_badge_file').value = '';
  document.getElementById('svipAssetPreview').innerHTML = [
    renderAssetPreview('Profile Frame', v.profile_frame),
    renderAssetPreview('Profile Card Style', v.profile_card_style),
    renderAssetPreview('Vehicle Entry Effect', v.vehicle_effect),
    renderAssetPreview('Chat Bubble Style', v.chat_bubble),
    renderAssetPreview('SVIP Badge', v.svip_badge)
  ].join('');
  new bootstrap.Modal(document.getElementById('svipEditModal')).show();
}

async function saveSvipModal() {
  const btn = document.getElementById('saveSvipBtn');
  const originalText = btn ? btn.textContent : 'Save SVIP';
  try {
    if (btn) {
      btn.disabled = true;
      btn.textContent = 'Saving...';
    }

    const level = document.getElementById('edit_svip_level').value;
    const formData = new FormData();
    formData.append('action', 'admin_set_svip_level');
    formData.append('admin_id', ADMIN_ID);
    formData.append('svip_level', level);
    formData.append('price', document.getElementById('edit_price').value);
    formData.append('points_required', document.getElementById('edit_price').value);
    formData.append('daily_coins', document.getElementById('edit_daily_coins').value);
    formData.append('duration_days', document.getElementById('edit_duration_days').value);
    formData.append('is_active', document.getElementById('edit_is_active').value);
    formData.append('min_exp', document.getElementById('edit_min_exp').value);
    formData.append('max_exp', document.getElementById('edit_max_exp').value);

    const pf = document.getElementById('edit_profile_frame_file').files[0];
    const pc = document.getElementById('edit_profile_card_style_file').files[0];
    const ve = document.getElementById('edit_vehicle_effect_file').files[0];
    const cb = document.getElementById('edit_chat_bubble_file').files[0];
    const vb = document.getElementById('edit_svip_badge_file').files[0];
    if (pf) formData.append('profile_frame_file', pf);
    if (pc) formData.append('profile_card_style_file', pc);
    if (ve) formData.append('vehicle_effect_file', ve);
    if (cb) formData.append('chat_bubble_file', cb);
    if (vb) formData.append('svip_badge_file', vb);

    const res = await fetch(API_URL, {
      method: 'POST',
      headers: { 'Authorization': `Bearer ${API_TOKEN}` },
      body: formData
    });

    const data = await res.json();
    alert(data.message || (data.status === 'success' ? 'Saved successfully' : 'Failed to save'));
    if (data.status === 'success') {
      bootstrap.Modal.getInstance(document.getElementById('svipEditModal'))?.hide();
      loadSvipLevels();
    }
  } catch (err) {
    console.error('Save SVIP error:', err);
    alert('Error saving SVIP: ' + (err.message || err));
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.textContent = originalText;
    }
  }
}

async function sendFreeSvip() {
  const data = await callApi({
    action: 'admin_send_free_svip',
    admin_id: ADMIN_ID,
    user_id: document.getElementById('freeUserId').value,
    svip_level: document.getElementById('freeSvipLevel').value,
    duration_days: document.getElementById('freeDays').value
  });
  alert(data.message);
}

async function loadSvipUsers() {
  const body = document.getElementById('svipUsersBody');
  body.innerHTML = '<tr><td colspan="4" class="text-center text-muted">Loading...</td></tr>';
  const data = await callApi({ action: 'admin_svip_user_report', admin_id: ADMIN_ID, limit: 50, offset: 0 });
  if (data.status !== 'success') {
    body.innerHTML = `<tr><td colspan="4" class="text-danger text-center">${data.message}</td></tr>`;
    return;
  }
  if (!data.data.items.length) {
    body.innerHTML = '<tr><td colspan="4" class="text-center text-muted">No SVIP users</td></tr>';
    return;
  }
  body.innerHTML = '';
  data.data.items.forEach(r => {
    body.innerHTML += `<tr>
      <td>${r.user_id} - ${r.name || ''}</td>
      <td>SVIP ${r.svip_level}</td>
      <td>${r.expires_at}</td>
      <td><button class="btn btn-sm btn-danger" onclick="removeSvip(${r.user_id})">Remove SVIP</button></td>
    </tr>`;
  });
}

async function removeSvip(userId) {
  if (!confirm(`Remove SVIP for user ${userId}?`)) return;
  const data = await callApi({
    action: 'admin_extend_remove_svip',
    admin_id: ADMIN_ID,
    user_id: userId,
    operation: 'remove'
  });
  alert(data.message);
  if (data.status === 'success') {
    loadSvipUsers();
  }
}

let coinsExpSearchQuery = '';
let currentEditingUserScore = 0;

function escapeHtml(str) {
  if (!str) return '';
  return String(str).replace(/[&<>"']/g, m => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
  })[m]);
}

function escapeJs(str) {
  if (!str) return '';
  return String(str).replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '\\"');
}

function searchCoinsExp() {
  coinsExpSearchQuery = (document.getElementById('coinsExpSearchInput').value || '').trim();
  loadUserCoinsExp(1);
}

function clearCoinsExpSearch() {
  document.getElementById('coinsExpSearchInput').value = '';
  coinsExpSearchQuery = '';
  loadUserCoinsExp(1);
}

function openEditScoreModal(userId, userName, currentScore) {
  const modalEl = document.getElementById('editUserScoreModal');
  document.getElementById('editScoreUserId').value = userId;
  document.getElementById('editScoreUserId').readOnly = true;
  document.getElementById('lookupUserBtn').style.display = 'none';
  document.getElementById('editScoreUserNameDisplay').textContent = userName || `User #${userId}`;
  currentEditingUserScore = Number(currentScore) || 0;
  document.getElementById('editScoreCurrentDisplay').textContent = currentEditingUserScore.toLocaleString();
  document.getElementById('editScoreMode').value = 'set';
  document.getElementById('editScoreAmount').value = currentEditingUserScore;
  document.getElementById('editScoreNote').value = 'Admin manual adjustment';
  document.getElementById('editScoreUserFeedback').textContent = '';
  updateScorePreview();
  new bootstrap.Modal(modalEl).show();
}

function openDirectEditScoreModal() {
  const modalEl = document.getElementById('editUserScoreModal');
  document.getElementById('editScoreUserId').value = '';
  document.getElementById('editScoreUserId').readOnly = false;
  document.getElementById('lookupUserBtn').style.display = '';
  document.getElementById('editScoreUserNameDisplay').textContent = '—';
  currentEditingUserScore = 0;
  document.getElementById('editScoreCurrentDisplay').textContent = '0';
  document.getElementById('editScoreMode').value = 'set';
  document.getElementById('editScoreAmount').value = '';
  document.getElementById('editScoreNote').value = 'Admin manual adjustment';
  document.getElementById('editScoreUserFeedback').textContent = 'Enter User ID and click Fetch User, or enter ID directly.';
  document.getElementById('editScoreUserFeedback').className = 'text-muted small d-block mt-1';
  updateScorePreview();
  new bootstrap.Modal(modalEl).show();
}

async function lookupUserScore() {
  const userId = parseInt(document.getElementById('editScoreUserId').value, 10);
  const feedback = document.getElementById('editScoreUserFeedback');
  if (!userId || userId <= 0) {
    feedback.textContent = 'Please enter a valid User ID.';
    feedback.className = 'text-danger small d-block mt-1';
    return;
  }
  feedback.textContent = 'Fetching user info...';
  feedback.className = 'text-muted small d-block mt-1';

  const btn = document.getElementById('lookupUserBtn');
  btn.disabled = true;
  try {
    const data = await callApi({
      action: 'admin_get_user_svip_score',
      admin_id: ADMIN_ID,
      user_id: userId
    });
    if (data.status !== 'success') {
      feedback.textContent = data.message || 'User not found.';
      feedback.className = 'text-danger small d-block mt-1';
      return;
    }
    const u = data.data;
    document.getElementById('editScoreUserNameDisplay').textContent = u.user_name || `User #${u.user_id}`;
    currentEditingUserScore = Number(u.score) || 0;
    document.getElementById('editScoreCurrentDisplay').textContent = currentEditingUserScore.toLocaleString();
    if (document.getElementById('editScoreMode').value === 'set') {
      document.getElementById('editScoreAmount').value = currentEditingUserScore;
    }
    feedback.textContent = `User found (${u.country ? u.country + ' | ' : ''}current score: ${currentEditingUserScore.toLocaleString()})`;
    feedback.className = 'text-success small d-block mt-1';
    updateScorePreview();
  } catch (err) {
    feedback.textContent = 'Error connecting to server.';
    feedback.className = 'text-danger small d-block mt-1';
  } finally {
    btn.disabled = false;
  }
}

function updateScorePreview() {
  const mode = document.getElementById('editScoreMode').value;
  const inputVal = Number(document.getElementById('editScoreAmount').value) || 0;
  const label = document.getElementById('editScoreAmountLabel');
  let preview = currentEditingUserScore;

  if (mode === 'set') {
    label.textContent = 'New SVIP Score';
    preview = inputVal;
  } else if (mode === 'add') {
    label.textContent = 'Points to Add (+)';
    preview = currentEditingUserScore + inputVal;
  } else if (mode === 'deduct') {
    label.textContent = 'Points to Deduct (-)';
    preview = Math.max(0, currentEditingUserScore - inputVal);
  }
  document.getElementById('editScorePreviewDisplay').textContent = preview.toLocaleString();
}

async function submitEditUserScore() {
  const userId = parseInt(document.getElementById('editScoreUserId').value, 10);
  if (!userId || userId <= 0) {
    alert('Please provide a valid User ID');
    return;
  }

  const mode = document.getElementById('editScoreMode').value;
  const amount = parseInt(document.getElementById('editScoreAmount').value, 10);
  if (isNaN(amount) || amount < 0) {
    alert('Please enter a valid non-negative number');
    return;
  }
  if ((mode === 'add' || mode === 'deduct') && amount <= 0) {
    alert('Amount must be greater than 0');
    return;
  }
  if (mode === 'deduct' && amount > currentEditingUserScore) {
    alert(`Cannot deduct ${amount.toLocaleString()} points; user only has ${currentEditingUserScore.toLocaleString()}`);
    return;
  }

  const note = (document.getElementById('editScoreNote').value || '').trim() || 'Admin manual adjustment';
  const btn = document.getElementById('saveUserScoreBtn');
  btn.disabled = true;
  btn.textContent = 'Saving...';

  try {
    const data = await callApi({
      action: 'admin_edit_svip_score',
      admin_id: ADMIN_ID,
      user_id: userId,
      mode: mode,
      amount: amount,
      note: note
    });

    if (data.status !== 'success') {
      alert(data.message || 'Failed to update score');
      return;
    }

    alert(`Success: User ${userId} SVIP score updated to ${Number(data.data.new_score).toLocaleString()}!`);
    const modalEl = document.getElementById('editUserScoreModal');
    const modalInstance = bootstrap.Modal.getInstance(modalEl);
    if (modalInstance) {
      modalInstance.hide();
    }
    loadUserCoinsExp();
  } catch (err) {
    alert('Error saving SVIP score: ' + err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = 'Save Score';
  }
}

async function loadUserCoinsExp(page = coinsExpPage) {
  coinsExpPage = Math.max(1, page);
  const limit = coinsExpPageSize;
  const offset = (coinsExpPage - 1) * limit;
  const body = document.getElementById('userCoinsExpBody');
  body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Loading...</td></tr>';

  const payload = {
    action: 'admin_svip_user_coins_exp',
    admin_id: ADMIN_ID,
    limit,
    offset
  };
  if (coinsExpSearchQuery) {
    payload.search = coinsExpSearchQuery;
  }

  const data = await callApi(payload);

  if (data.status !== 'success') {
    body.innerHTML = `<tr><td colspan="7" class="text-danger text-center py-4">${data.message}</td></tr>`;
    return;
  }

  coinsExpTotal = Number(data.data.total || 0);
  coinsExpTotalPages = Number(data.data.total_pages || 1);
  coinsExpPage = Number(data.data.page || 1);

  if (!data.data.items.length) {
    body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No users found</td></tr>';
  } else {
    body.innerHTML = '';
    data.data.items.forEach(r => {
      const coins = Number(r.coins || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
      const exp = Number(r.exp || 0).toLocaleString();
      const score = Number(r.score || 0).toLocaleString();
      body.innerHTML += `<tr>
        <td>${r.user_id}</td>
        <td>${escapeHtml(r.user_name || '—')}</td>
        <td>${escapeHtml(r.country || '—')}</td>
        <td>${coins}</td>
        <td>${exp}</td>
        <td><strong class="text-primary">${score}</strong></td>
        <td>
          <button class="btn btn-sm btn-outline-primary py-0 px-2" onclick="openEditScoreModal(${r.user_id}, '${escapeJs(r.user_name || '')}', ${r.score})">
            <i class="mdi mdi-pencil me-1"></i>Edit
          </button>
        </td>
      </tr>`;
    });
  }

  const start = coinsExpTotal === 0 ? 0 : offset + 1;
  const end = offset + data.data.items.length;
  document.getElementById('coinsExpSummary').textContent =
    `Showing ${start}-${end} of ${coinsExpTotal.toLocaleString()} users`;
  document.getElementById('coinsExpPageLabel').textContent =
    `Page ${coinsExpPage} of ${coinsExpTotalPages}`;
  document.getElementById('coinsExpPrevBtn').disabled = coinsExpPage <= 1;
  document.getElementById('coinsExpNextBtn').disabled = coinsExpPage >= coinsExpTotalPages;
}

function changeCoinsExpPage(delta) {
  const nextPage = coinsExpPage + delta;
  if (nextPage < 1 || nextPage > coinsExpTotalPages) return;
  loadUserCoinsExp(nextPage);
}

function changeCoinsExpPageSize() {
  coinsExpPageSize = Number(document.getElementById('coinsExpPageSize').value) || 50;
  loadUserCoinsExp(1);
}

loadSvipLevels();
loadSvipUsers();
loadUserCoinsExp();
</script>

<?php foot(); ?>

