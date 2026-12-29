<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!admin_is_super_admin()) {
    head();
    echo '<div class="alert alert-danger m-4"><i class="mdi mdi-lock"></i> Only main admin (role=admin) can access Platform Password Centre.</div>';
    foot();
    exit;
}

head();

$apiUrl = '../../../../platform_admin_password_api.php';
?>

<style>
.uap-wrap { max-width: 1100px; margin: 0 auto; }
.uap-card { background: #fff; border-radius: 12px; padding: 24px; margin-bottom: 20px; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
.uap-brands { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.uap-brand { border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; }
.uap-brand.ok { border-color: #22c55e; background: #f0fdf4; }
.uap-brand.bad { border-color: #f87171; background: #fef2f2; }
.uap-log { background: #0f172a; color: #e2e8f0; padding: 14px; border-radius: 8px; font-family: monospace; font-size: 13px; max-height: 260px; overflow: auto; white-space: pre-wrap; }
</style>

<div class="uap-wrap">
  <div class="uap-card">
    <h2 class="mb-1"><i class="mdi mdi-shield-key"></i> Platform Password Centre</h2>
    <p class="text-muted mb-0">Sukoon, Drozly/Oniza, aur King Star ke <strong>admin panel login passwords</strong> ek jagah se change karo.</p>
  </div>

  <div class="uap-card">
    <h5 class="mb-3">Apps status</h5>
    <div class="uap-brands" id="brandStatus">Loading...</div>
  </div>

  <div class="uap-card">
    <h5 class="mb-3">Change admin password</h5>
    <form id="passwordForm" autocomplete="off">
      <div class="mb-3">
        <label class="form-label fw-semibold">Select apps</label><br>
        <label class="me-3"><input type="checkbox" name="targets[]" value="sukoon" checked> Sukoon</label>
        <label class="me-3"><input type="checkbox" name="targets[]" value="oniza" checked> Drozly / Oniza</label>
        <label class="me-3"><input type="checkbox" name="targets[]" value="kingstar" checked> King Star</label>
      </div>

      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">App (load admins)</label>
          <select id="brandSelect" class="form-control">
            <option value="sukoon">Sukoon</option>
            <option value="oniza">Drozly / Oniza</option>
            <option value="kingstar">King Star</option>
          </select>
        </div>
        <div class="col-md-8">
          <label class="form-label">Admin account</label>
          <select id="adminSelect" class="form-control">
            <option value="">Load admins first...</option>
          </select>
        </div>
        <div class="col-12">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="matchUsername" checked>
            <label class="form-check-label" for="matchUsername">Same <code>username</code> on all selected apps (recommended)</label>
          </div>
        </div>
        <div class="col-md-4">
          <label class="form-label">Your current password</label>
          <input type="password" id="currentPassword" class="form-control" required minlength="4" autocomplete="current-password">
        </div>
        <div class="col-md-4">
          <label class="form-label">New password</label>
          <input type="password" id="newPassword" class="form-control" required minlength="8" autocomplete="new-password">
        </div>
        <div class="col-md-4">
          <label class="form-label">Confirm new password</label>
          <input type="password" id="confirmPassword" class="form-control" required minlength="8" autocomplete="new-password">
        </div>
        <div class="col-12">
          <button type="submit" class="btn btn-primary" id="saveBtn">
            <i class="mdi mdi-content-save"></i> Update password on selected apps
          </button>
        </div>
      </div>
    </form>
  </div>

  <div class="uap-card">
    <h5 class="mb-2">Activity log</h5>
    <div class="uap-log" id="logBox">Ready.</div>
  </div>
</div>

<script>
const API = <?= json_encode($apiUrl) ?>;

function log(msg) {
  const box = document.getElementById('logBox');
  const ts = new Date().toLocaleTimeString();
  box.textContent = `[${ts}] ${msg}\n` + box.textContent;
}

function selectedTargets() {
  return [...document.querySelectorAll('input[name="targets[]"]:checked')].map(el => el.value);
}

async function apiCall(body) {
  const res = await fetch(API, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify(body),
  });
  const data = await res.json();
  if (!res.ok || data.status !== 'success') {
    throw new Error(data.message || 'Request failed');
  }
  return data;
}

async function loadStatus() {
  const data = await apiCall({ action: 'status' });
  const box = document.getElementById('brandStatus');
  box.innerHTML = (data.data.brands || []).map(b => `
    <div class="uap-brand ${b.connected ? 'ok' : 'bad'}">
      <strong>${b.label}</strong><br>
      <small>${b.host}</small><br>
      <span class="badge ${b.connected ? 'bg-success' : 'bg-danger'}">${b.connected ? 'Connected' : 'Offline'}</span>
      ${b.db ? `<div class="small text-muted mt-1">${b.db}</div>` : ''}
      ${b.error ? `<div class="small text-danger mt-1">${b.error}</div>` : ''}
    </div>
  `).join('');
}

async function loadAdmins() {
  const brand = document.getElementById('brandSelect').value;
  const sel = document.getElementById('adminSelect');
  sel.innerHTML = '<option>Loading...</option>';
  const data = await apiCall({ action: 'list_admins', brand });
  const admins = data.data.admins || [];
  if (!admins.length) {
    sel.innerHTML = '<option value="">No admins found</option>';
    return;
  }
  sel.innerHTML = admins.map(a => {
    const label = `#${a.id} ${a.username} (${a.role})${a.is_active ? '' : ' [inactive]'}`;
    return `<option value="${a.id}" data-username="${a.username}">${label}</option>`;
  }).join('');
  log(`Loaded ${admins.length} admin(s) from ${brand}`);
}

document.getElementById('brandSelect').addEventListener('change', loadAdmins);

document.getElementById('passwordForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const targets = selectedTargets();
  if (!targets.length) return alert('Select at least one app');

  const adminId = parseInt(document.getElementById('adminSelect').value, 10);
  const opt = document.getElementById('adminSelect').selectedOptions[0];
  const username = opt ? (opt.dataset.username || '') : '';

  const payload = {
    action: 'change_password',
    targets,
    admin_id: adminId,
    username,
    match_username: document.getElementById('matchUsername').checked ? 1 : 0,
    current_password: document.getElementById('currentPassword').value,
    new_password: document.getElementById('newPassword').value,
    confirm_password: document.getElementById('confirmPassword').value,
  };

  const btn = document.getElementById('saveBtn');
  btn.disabled = true;
  try {
    const data = await apiCall(payload);
    const results = data.data.results || {};
    Object.entries(results).forEach(([brand, row]) => {
      log(`${brand}: ${row.ok ? 'OK' : 'FAIL'} — ${row.message || ''}`);
    });
    alert(data.message || 'Done');
    document.getElementById('newPassword').value = '';
    document.getElementById('confirmPassword').value = '';
    document.getElementById('currentPassword').value = '';
  } catch (err) {
    log('ERROR: ' + err.message);
    alert(err.message);
  } finally {
    btn.disabled = false;
  }
});

loadStatus().then(loadAdmins).catch(err => {
  log('ERROR: ' + err.message);
  document.getElementById('brandStatus').textContent = err.message;
});
</script>

<?php foot(); ?>
