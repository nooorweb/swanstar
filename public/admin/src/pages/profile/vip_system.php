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
      <h1 class="h3 mb-0 text-gray-800"><i class="mdi mdi-crown me-2"></i>VIP System</h1>
      <p class="text-muted mb-0">New VIP1-VIP8 system (separate tables)</p>
    </div>
  </div>

  <div class="row">
    <div class="col-lg-7 mb-4">
      <div class="card shadow">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
          <strong>VIP Levels (Points / Coins + Daily Coins)</strong>
          <small class="text-muted"><i class="mdi mdi-information-outline me-1"></i>1 Gold Coin = 1 Point</small>
        </div>
        <div class="card-body">
          <div class="table-responsive">
            <table class="table table-bordered table-sm">
              <thead class="table-light">
                <tr>
                  <th>Level</th><th>Points</th><th>Daily Coins</th><th>Duration</th><th>Status</th><th>Action</th>
                </tr>
              </thead>
              <tbody id="vipLevelsBody">
                <tr><td colspan="6" class="text-center text-muted">Loading...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-5 mb-4">
      <div class="card shadow mb-4">
        <div class="card-header bg-white"><strong>Send Free VIP</strong></div>
        <div class="card-body">
          <div class="mb-2"><input id="freeUserId" class="form-control" placeholder="User ID"></div>
          <div class="mb-2">
            <select id="freeVipLevel" class="form-select">
              <option value="">Select VIP Level (active only)</option>
            </select>
          </div>
          <div class="mb-2"><input id="freeDays" class="form-control" value="30" placeholder="Duration Days"></div>
          <button class="btn btn-primary w-100" onclick="sendFreeVip()">Send Free VIP</button>
        </div>
      </div>

      <div class="card shadow">
        <div class="card-header bg-white"><strong>VIP User Monitoring</strong></div>
        <div class="card-body">
          <button class="btn btn-outline-primary mb-3" onclick="loadVipUsers()">Refresh VIP Users</button>
          <div class="table-responsive" style="max-height:300px;">
            <table class="table table-sm">
              <thead><tr><th>User</th><th>VIP</th><th>Expires</th><th>Action</th></tr></thead>
              <tbody id="vipUsersBody"><tr><td colspan="4" class="text-muted text-center">No data</td></tr></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="vipEditModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Edit VIP <span id="editVipLevelLabel"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2">
          <div class="col-md-4">
            <label class="form-label">Points (Coins)</label>
            <input id="edit_price" class="form-control" placeholder="Points / Coins required">
            <small class="text-muted">1 Coin = 1 Point</small>
          </div>
          <div class="col-md-4"><label class="form-label">Daily Coins</label><input id="edit_daily_coins" class="form-control"></div>
          <div class="col-md-4"><label class="form-label">Duration Days</label><input id="edit_duration_days" class="form-control"></div>
          <div class="col-md-4"><label class="form-label">Level status</label><select id="edit_is_active" class="form-select"><option value="1">Active</option><option value="0">Inactive</option></select></div>
          <div class="col-md-6"><label class="form-label">Upload Background File</label><input id="edit_background_file" type="file" class="form-control"></div>
          <div class="col-md-6"><label class="form-label">Upload Entry Effect File</label><input id="edit_entry_effect_file" type="file" class="form-control"></div>
          <div class="col-md-6"><label class="form-label">Upload Frames File</label><input id="edit_frames_file" type="file" class="form-control"></div>
          <div class="col-md-6"><label class="form-label">Upload Medals File</label><input id="edit_medals_file" type="file" class="form-control"></div>
          <div class="col-md-6"><label class="form-label">Upload Mic Outer Frame File</label><input id="edit_mic_outer_frame_file" type="file" class="form-control"></div>
          <div class="col-md-6"><label class="form-label">Upload Profile Header File</label><input id="edit_profile_header_file" type="file" class="form-control"></div>
          <div class="col-md-12"><label class="form-label">Upload Tags File</label><input id="edit_tags_file" type="file" class="form-control"></div>
        </div>
        <div class="mt-3">
          <h6 class="mb-2">Current Assets Preview</h6>
          <div class="row g-2" id="vipAssetPreview"></div>
        </div>
        <input type="hidden" id="edit_vip_level">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" onclick="saveVipModal()">Save VIP</button>
      </div>
    </div>
  </div>
</div>

<script>
const API_URL = `${window.location.origin}/vip_system_api.php`;
const API_TOKEN = '<CHANGE_ME>';
const ADMIN_ID = <?php echo (int)$user_id; ?>;
let vipLevelsMap = {};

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

function rebuildFreeVipLevelSelect(levels) {
  const sel = document.getElementById('freeVipLevel');
  sel.innerHTML = '<option value="">Select VIP Level (active only)</option>';
  const active = (levels || []).filter(v => Number(v.is_active) !== 0);
  active.forEach(v => {
    sel.innerHTML += `<option value="${v.vip_level}">VIP ${v.vip_level}</option>`;
  });
  if (!active.length) {
    sel.innerHTML += '<option value="" disabled>No active levels — enable one in Edit</option>';
  }
}

async function loadVipLevels() {
  const body = document.getElementById('vipLevelsBody');
  body.innerHTML = '<tr><td colspan="6" class="text-center text-muted">Loading...</td></tr>';
  const data = await callApi({ action: 'admin_get_vip_levels', admin_id: ADMIN_ID });
  if (data.status !== 'success') {
    body.innerHTML = `<tr><td colspan="6" class="text-danger text-center">${data.message}</td></tr>`;
    return;
  }
  rebuildFreeVipLevelSelect(data.data.vip_levels);
  body.innerHTML = '';
  data.data.vip_levels.forEach(v => {
    vipLevelsMap[v.vip_level] = v;
    const active = Number(v.is_active) !== 0;
    const statusBadge = active
      ? '<span class="badge bg-success">Active</span>'
      : '<span class="badge bg-secondary">Inactive</span>';
    body.innerHTML += `<tr>
      <td>VIP ${v.vip_level}</td>
      <td>${v.price}</td>
      <td>${v.daily_coins}</td>
      <td>${v.duration_days}</td>
      <td>${statusBadge}</td>
      <td><button class="btn btn-sm btn-primary" onclick="openEditModal(${v.vip_level})">Edit</button></td>
    </tr>`;
  });
}

function openEditModal(level) {
  const v = vipLevelsMap[level];
  if (!v) return;
  document.getElementById('editVipLevelLabel').textContent = level;
  document.getElementById('edit_vip_level').value = level;
  document.getElementById('edit_price').value = v.price ?? '';
  document.getElementById('edit_daily_coins').value = v.daily_coins ?? '';
  document.getElementById('edit_duration_days').value = v.duration_days ?? 30;
  document.getElementById('edit_is_active').value = Number(v.is_active) !== 0 ? '1' : '0';
  document.getElementById('edit_background_file').value = '';
  document.getElementById('edit_entry_effect_file').value = '';
  document.getElementById('edit_frames_file').value = '';
  document.getElementById('edit_medals_file').value = '';
  document.getElementById('edit_mic_outer_frame_file').value = '';
  document.getElementById('edit_profile_header_file').value = '';
  document.getElementById('edit_tags_file').value = '';
  document.getElementById('vipAssetPreview').innerHTML = [
    renderAssetPreview('Background', v.background),
    renderAssetPreview('Entry Effect', v.entry_effect),
    renderAssetPreview('Frames', v.frames),
    renderAssetPreview('Medals', v.medals),
    renderAssetPreview('Mic Outer Frame', v.mic_outer_frame),
    renderAssetPreview('Profile Header', v.profile_header),
    renderAssetPreview('Tags', v.tags)
  ].join('');
  var el = document.getElementById('vipEditModal');
  if (!el) return;
  try {
    if (window.bootstrap && bootstrap.Modal && typeof bootstrap.Modal.getOrCreateInstance === 'function') {
      bootstrap.Modal.getOrCreateInstance(el).show();
      return;
    }
  } catch (e) {}
  try {
    if (window.jQuery && jQuery.fn.modal) {
      jQuery(el).modal('show');
      return;
    }
  } catch (e2) {}
  el.classList.add('show');
  el.style.display = 'block';
}

function normalizeVipNumber(v) {
  v = String(v == null ? '' : v).replace(/\s/g, '').replace(/'/g, '');
  if (!v) return '';
  if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(v)) {
    v = v.replace(/\./g, '').replace(',', '.');
  } else if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(v)) {
    v = v.replace(/,/g, '');
  } else {
    v = v.replace(/,/g, '');
    if ((v.match(/\./g) || []).length > 1) v = v.replace(/\./g, '');
  }
  return v;
}

async function saveVipModal() {
  const level = document.getElementById('edit_vip_level').value;
  const formData = new FormData();
  formData.append('action', 'admin_set_vip_level');
  formData.append('admin_id', ADMIN_ID);
  formData.append('vip_level', level);
  formData.append('price', normalizeVipNumber(document.getElementById('edit_price').value));
  formData.append('daily_coins', normalizeVipNumber(document.getElementById('edit_daily_coins').value));
  formData.append('duration_days', document.getElementById('edit_duration_days').value);
  formData.append('is_active', document.getElementById('edit_is_active').value);

  const bg = document.getElementById('edit_background_file').files[0];
  const ee = document.getElementById('edit_entry_effect_file').files[0];
  const fr = document.getElementById('edit_frames_file').files[0];
  const md = document.getElementById('edit_medals_file').files[0];
  const mof = document.getElementById('edit_mic_outer_frame_file').files[0];
  const ph = document.getElementById('edit_profile_header_file').files[0];
  const tg = document.getElementById('edit_tags_file').files[0];

  if (bg) formData.append('background_file', bg);
  if (ee) formData.append('entry_effect_file', ee);
  if (fr) formData.append('frames_file', fr);
  if (md) formData.append('medals_file', md);
  if (mof) formData.append('mic_outer_frame_file', mof);
  if (ph) formData.append('profile_header_file', ph);
  if (tg) formData.append('tags_file', tg);

  const res = await fetch(API_URL, {
    method: 'POST',
    headers: { 'Authorization': `Bearer ${API_TOKEN}` },
    body: formData
  });
  const data = await res.json();
  alert(data.message);
  if (data.status === 'success') {
    bootstrap.Modal.getInstance(document.getElementById('vipEditModal'))?.hide();
    loadVipLevels();
  }
}

async function sendFreeVip() {
  const data = await callApi({
    action: 'admin_send_free_vip',
    admin_id: ADMIN_ID,
    user_id: document.getElementById('freeUserId').value,
    vip_level: document.getElementById('freeVipLevel').value,
    duration_days: document.getElementById('freeDays').value
  });
  alert(data.message);
}

async function loadVipUsers() {
  const body = document.getElementById('vipUsersBody');
  body.innerHTML = '<tr><td colspan="4" class="text-center text-muted">Loading...</td></tr>';
  const data = await callApi({ action: 'admin_vip_user_report', admin_id: ADMIN_ID, limit: 50, offset: 0 });
  if (data.status !== 'success') {
    body.innerHTML = `<tr><td colspan="4" class="text-danger text-center">${data.message}</td></tr>`;
    return;
  }
  if (!data.data.items.length) {
    body.innerHTML = '<tr><td colspan="4" class="text-center text-muted">No VIP users</td></tr>';
    return;
  }
  body.innerHTML = '';
  data.data.items.forEach(r => {
    body.innerHTML += `<tr>
      <td>${r.user_id} - ${r.name || ''}</td>
      <td>VIP ${r.vip_level}</td>
      <td>${r.expires_at}</td>
      <td><button class="btn btn-sm btn-danger" onclick="removeVip(${r.user_id})">Remove VIP</button></td>
    </tr>`;
  });
}

async function removeVip(userId) {
  if (!confirm(`Remove VIP for user ${userId}?`)) return;
  const data = await callApi({
    action: 'admin_extend_remove_vip',
    admin_id: ADMIN_ID,
    user_id: userId,
    operation: 'remove'
  });
  alert(data.message);
  if (data.status === 'success') {
    loadVipUsers();
  }
}

loadVipLevels();
loadVipUsers();
</script>

<?php foot(); ?>

