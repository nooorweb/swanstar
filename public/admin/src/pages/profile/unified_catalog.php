<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('gifting') && !check_access('mall') && ($_SESSION['role'] ?? '') !== 'admin') {
    die('Access denied — gifting or mall permission required.');
}

head();

$apiUrl = '../../../../multi_app_catalog_api.php';
$giftCategories = ['normal', 'lucky', 'tiktok', 'special', 'vip', 'country', 'unique', 'agency', 'event'];
$mallCategories = ['headwear', 'ride', 'unique_id', 'business_card', 'bubble', 'theme', 'room_headwear'];
?>

<style>
.uc-wrap { padding: 20px; max-width: 1200px; margin: 0 auto; }
.uc-card { background: #fff; border-radius: 12px; padding: 24px; margin-bottom: 20px; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
.uc-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
.uc-stat { background: linear-gradient(135deg, #1e3a5f, #0d9488); color: #fff; border-radius: 10px; padding: 16px; }
.uc-stat h4 { margin: 0 0 8px; font-size: 14px; opacity: .9; }
.uc-stat .num { font-size: 28px; font-weight: 700; }
.uc-tabs { display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap; }
.uc-tab { padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer; background: #e2e8f0; font-weight: 600; }
.uc-tab.active { background: #0d9488; color: #fff; }
.uc-panel { display: none; }
.uc-panel.active { display: block; }
.uc-targets label { margin-right: 16px; font-weight: 500; }
.uc-log { background: #0f172a; color: #e2e8f0; padding: 16px; border-radius: 8px; font-family: monospace; font-size: 13px; max-height: 320px; overflow: auto; white-space: pre-wrap; }
.btn-sync { background: #7c3aed; color: #fff; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; cursor: pointer; }
.btn-sync:hover { background: #6d28d9; }
</style>

<div class="uc-wrap">
  <div class="uc-card">
    <h2 style="margin:0 0 8px;">🎁 Unified Catalog — All 3 Apps</h2>
    <p style="color:#64748b;margin:0;">Add gifts and mall items in one place. They will sync to Sukoon, Oniza, and Foor Party.</p>
  </div>

  <div class="uc-card">
    <h5>Current Data (per app)</h5>
    <div class="uc-stats" id="statsBox">Loading...</div>
    <div style="margin-top:16px;">
      <button class="btn-sync" id="btnSyncOniza">⬇️ Copy ALL Gifts + Mall from Oniza → Sukoon + Foor Party</button>
      <p style="font-size:13px;color:#64748b;margin-top:8px;">Copies or updates Oniza's full catalog (including images) to Sukoon and Foor Party.</p>
    </div>
  </div>

  <div class="uc-tabs">
    <button class="uc-tab active" data-tab="gift">Add Gift (All Apps)</button>
    <button class="uc-tab" data-tab="mall">Add Mall Item (All Apps)</button>
    <button class="uc-tab" data-tab="log">Sync Log</button>
  </div>

  <div class="uc-card uc-panel active" id="panel-gift">
    <h5>Add New Gift — All 3 Apps</h5>
    <form id="giftForm" enctype="multipart/form-data">
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Gift Name *</label><input name="gift_name" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label">Price *</label><input name="gift_price" type="number" step="0.01" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label">Coin Type</label>
          <select name="coin_type" class="form-control"><option value="gold">Gold</option><option value="diamond">Diamond</option></select>
        </div>
        <div class="col-md-4"><label class="form-label">Category</label>
          <select name="category" class="form-control"><?php foreach ($giftCategories as $c): ?><option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-8"><label class="form-label">Description</label><input name="description" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Image (PNG/JPG)</label><input name="image" type="file" class="form-control" accept="image/*,.svga,.svg"></div>
        <div class="col-md-6"><label class="form-label">Animation (SVGA/MP4)</label><input name="animation_file" type="file" class="form-control" accept=".svga,.svg,.mp4,.mov,.webm"></div>
        <div class="col-12 uc-targets">
          <strong>Target Apps:</strong>
          <label><input type="checkbox" name="targets[]" value="sukoon" checked> Sukoon</label>
          <label><input type="checkbox" name="targets[]" value="oniza" checked> Oniza</label>
          <label><input type="checkbox" name="targets[]" value="foorparty" checked> Foor Party</label>
        </div>
        <div class="col-12"><button type="submit" class="btn btn-success">Add Gift to Selected Apps</button></div>
      </div>
    </form>
  </div>

  <div class="uc-card uc-panel" id="panel-mall">
    <h5>Add Mall Item — All 3 Apps</h5>
    <form id="mallForm" enctype="multipart/form-data">
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Item Name *</label><input name="item_name" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label">Category *</label>
          <select name="category" class="form-control" required><?php foreach ($mallCategories as $c): ?><option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-3"><label class="form-label">Price 7 Days</label><input name="price_7_days" type="number" step="0.01" class="form-control" value="0"></div>
        <div class="col-md-3"><label class="form-label">Price 30 Days</label><input name="price_30_days" type="number" step="0.01" class="form-control" value="0"></div>
        <div class="col-md-6"><label class="form-label">Description</label><input name="description" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Image</label><input name="image_file" type="file" class="form-control" accept="image/*"></div>
        <div class="col-md-6"><label class="form-label">Animation (SVGA/MP4)</label><input name="svga_file" type="file" class="form-control" accept=".svga,.mp4"></div>
        <div class="col-12 uc-targets">
          <strong>Target Apps:</strong>
          <label><input type="checkbox" name="targets[]" value="sukoon" checked> Sukoon</label>
          <label><input type="checkbox" name="targets[]" value="oniza" checked> Oniza</label>
          <label><input type="checkbox" name="targets[]" value="foorparty" checked> Foor Party</label>
        </div>
        <div class="col-12"><button type="submit" class="btn btn-primary">Add Mall Item to Selected Apps</button></div>
      </div>
    </form>
  </div>

  <div class="uc-card uc-panel" id="panel-log">
    <h5>Activity Log</h5>
    <div class="uc-log" id="logBox">Ready.</div>
  </div>
</div>

<script>
const API = <?= json_encode($apiUrl) ?>;

function log(msg) {
  const box = document.getElementById('logBox');
  const ts = new Date().toLocaleTimeString();
  box.textContent = `[${ts}] ${msg}\n` + box.textContent;
}

async function loadStats() {
  const r = await fetch(API + '?action=stats', { credentials: 'same-origin' });
  const d = await r.json();
  const box = document.getElementById('statsBox');
  if (!d.ok) { box.innerHTML = '<div class="text-danger">Failed to load stats</div>'; return; }
  box.innerHTML = Object.entries(d.stats).map(([k, s]) => {
    if (!s.ok) return `<div class="uc-stat" style="background:#991b1b"><h4>${s.label||k}</h4><div>DB Error</div></div>`;
    return `<div class="uc-stat"><h4>${s.label}</h4><div class="num">${s.gifts} gifts</div><div>${s.mall} mall · ${s.categories} cats</div></div>`;
  }).join('');
}

document.querySelectorAll('.uc-tab').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.uc-tab').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.uc-panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('panel-' + btn.dataset.tab).classList.add('active');
  });
});

document.getElementById('btnSyncOniza').addEventListener('click', async () => {
  if (!confirm('This will copy Oniza\'s full Gifts + Mall data to Sukoon and Foor Party. Continue?')) return;
  log('Syncing from Oniza...');
  const r = await fetch(API, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'sync_from_oniza', targets: ['sukoon', 'foorparty'] })
  });
  const d = await r.json();
  log(JSON.stringify(d, null, 2));
  loadStats();
  alert(d.ok ? 'Sync complete!' : 'Sync failed: ' + (d.message || 'unknown'));
});

function getTargets(form) {
  return [...form.querySelectorAll('input[name="targets[]"]:checked')].map(c => c.value);
}

document.getElementById('giftForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  fd.append('action', 'add_gift');
  getTargets(e.target).forEach(t => fd.append('targets[]', t));
  log('Adding gift...');
  const r = await fetch(API, { method: 'POST', credentials: 'same-origin', body: fd });
  const d = await r.json();
  log(JSON.stringify(d, null, 2));
  if (d.ok) { alert('Gift added to all selected apps!'); e.target.reset(); loadStats(); }
  else alert('Error: ' + (d.message || 'failed'));
});

document.getElementById('mallForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  fd.append('action', 'add_mall');
  getTargets(e.target).forEach(t => fd.append('targets[]', t));
  log('Adding mall item...');
  const r = await fetch(API, { method: 'POST', credentials: 'same-origin', body: fd });
  const d = await r.json();
  log(JSON.stringify(d, null, 2));
  if (d.ok) { alert('Mall item added!'); e.target.reset(); loadStats(); }
  else alert('Error: ' + (d.message || 'failed'));
});

loadStats();
</script>

<?php foot(); ?>
