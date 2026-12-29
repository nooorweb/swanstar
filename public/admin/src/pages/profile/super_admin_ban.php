<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) { header('Location: ' . BASE_URL . '../login/'); exit; }
if (!check_access('user_ban') && !check_access('general_ban')) {
    echo '<div class="alert alert-danger"><i class="mdi mdi-lock"></i> Access denied.</div>'; exit;
}

head();

$adminCountry = admin_get_country();
$isSuperAdmin = admin_is_super_admin();
$countryLabel = ($isSuperAdmin || $adminCountry === '' || strcasecmp($adminCountry, 'Global') === 0) ? 'All Countries' : htmlspecialchars($adminCountry);
?>

<h1 class="mb-1"><i class="mdi mdi-block-helper text-danger"></i> Country Ban Management</h1>
<p class="text-muted mb-4">Country scope: <strong><?php echo $countryLabel; ?></strong> — You can only ban users from your assigned country.</p>

<!-- Stats -->
<div class="row mb-4">
  <div class="col-md-4 col-6 mb-2"><div class="card text-center p-3 border-warning"><div class="text-muted small">Total Users</div><h4 id="cntTotal">—</h4></div></div>
  <div class="col-md-4 col-6 mb-2"><div class="card text-center p-3 border-danger"><div class="text-muted small">Banned</div><h4 id="cntBanned">—</h4></div></div>
  <div class="col-md-4 col-6 mb-2"><div class="card text-center p-3 border-success"><div class="text-muted small">Active</div><h4 id="cntActive">—</h4></div></div>
</div>

<!-- Filter bar -->
<div class="card shadow-sm mb-3">
  <div class="card-body d-flex flex-wrap gap-2 align-items-center">
    <select id="banFilter" class="form-control form-control-sm" style="max-width:160px">
      <option value="">All</option>
      <option value="active">Active Only</option>
      <option value="banned">Banned Only</option>
    </select>
    <input id="searchInput" type="text" class="form-control form-control-sm" style="max-width:250px" placeholder="Search name / User ID">
    <button id="refreshBtn" class="btn btn-sm btn-dark"><i class="mdi mdi-refresh"></i> Refresh</button>
  </div>
</div>

<!-- User table -->
<div class="card shadow-sm mb-4">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-dark">
          <tr>
            <th>ID</th>
            <th>Name</th>
            <th>Country</th>
            <th>Status</th>
            <th>Joined</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody id="rows"><tr><td colspan="6" class="text-center p-4 text-muted">Loading...</td></tr></tbody>
      </table>
    </div>
  </div>
  <div class="card-footer d-flex justify-content-between align-items-center">
    <span id="pageInfo" class="text-muted small">-</span>
    <div class="d-flex gap-2">
      <button id="prevBtn" class="btn btn-sm btn-outline-secondary" disabled>Prev</button>
      <button id="nextBtn" class="btn btn-sm btn-outline-secondary" disabled>Next</button>
    </div>
  </div>
</div>

<!-- Ban Modal -->
<div class="modal fade" id="banModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title"><i class="mdi mdi-block-helper"></i> Ban User</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p id="banTargetInfo" class="fw-bold border-bottom pb-2 mb-3"></p>
        <p class="text-muted small mb-2">Select ban duration:</p>
        <div class="d-flex gap-2 flex-wrap mb-3">
          <button class="btn btn-outline-danger dur-btn active" data-days="3">3 Days</button>
          <button class="btn btn-outline-danger dur-btn" data-days="7">7 Days</button>
          <button class="btn btn-outline-secondary dur-btn" data-days="30">30 Days</button>
          <button class="btn btn-outline-dark dur-btn" data-days="0">Permanent</button>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Custom days (optional)</label>
          <input type="number" id="customDays" class="form-control form-control-sm" placeholder="1 – 365" min="1" max="365">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Reason</label>
          <textarea id="banReason" class="form-control" rows="2" placeholder="Reason...">Policy violation</textarea>
        </div>
        <div id="banMsg" class="alert d-none"></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-danger" id="confirmBanBtn"><i class="mdi mdi-block-helper"></i> Confirm Ban</button>
      </div>
    </div>
  </div>
</div>

<!-- Unban Modal -->
<div class="modal fade" id="unbanModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-success text-white">
        <h5 class="modal-title">Unban User</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p id="unbanTargetInfo" class="fw-bold"></p>
        <p>Remove ban and restore access?</p>
        <div id="unbanMsg" class="alert d-none"></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success" id="confirmUnbanBtn">Confirm Unban</button>
      </div>
    </div>
  </div>
</div>

<script>
const API = '<?php echo admin_site_origin(); ?>/super_admin_api.php';
const ADMIN_ID = <?php echo (int) $_SESSION['user_id']; ?>;
const COUNTRY_SCOPE = <?php echo json_encode($adminCountry); ?>;
const IS_SUPER_ADMIN = <?php echo admin_is_super_admin() ? 'true' : 'false'; ?>;

let currentPage = 1;
const perPage = 50;
let totalRows = 0;
let banTarget = null;
let unbanTarget = null;
let selectedDays = 3;

function esc(s) { return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c])); }

function loadStats() {
  const p = new URLSearchParams({ action: 'super_admin_stats' });
  if (!IS_SUPER_ADMIN && COUNTRY_SCOPE) p.set('country', COUNTRY_SCOPE);
  fetch(API + '?' + p, { credentials: 'same-origin' }).then(r => r.json()).then(d => {
    if (d.status === 'success') {
      document.getElementById('cntTotal').textContent = (d.data.total_users||0).toLocaleString();
      document.getElementById('cntBanned').textContent = (d.data.banned_users||0).toLocaleString();
      document.getElementById('cntActive').textContent = (d.data.active_users||0).toLocaleString();
    }
  }).catch(()=>{});
}

function loadUsers() {
  const body = document.getElementById('rows');
  body.innerHTML = '<tr><td colspan="6" class="text-center p-3 text-muted">Loading...</td></tr>';
  const p = new URLSearchParams({
    action: 'super_admin_users',
    page: currentPage,
    per_page: perPage,
    search: document.getElementById('searchInput').value.trim(),
    ban_filter: document.getElementById('banFilter').value,
  });
  if (!IS_SUPER_ADMIN && COUNTRY_SCOPE) p.set('country', COUNTRY_SCOPE);

  fetch(API + '?' + p, { credentials: 'same-origin' }).then(r => r.json()).then(d => {
    if (d.status !== 'success') { body.innerHTML = `<tr><td colspan="6" class="text-center text-danger p-3">${esc(d.message||'Error')}</td></tr>`; return; }
    totalRows = d.total || 0;
    const users = d.users || [];
    document.getElementById('pageInfo').textContent = `${(currentPage-1)*perPage+1}–${Math.min(currentPage*perPage,totalRows)} of ${totalRows}`;
    document.getElementById('prevBtn').disabled = currentPage <= 1;
    document.getElementById('nextBtn').disabled = currentPage * perPage >= totalRows;

    if (!users.length) { body.innerHTML = '<tr><td colspan="6" class="text-center p-3 text-muted">No users.</td></tr>'; return; }
    body.innerHTML = users.map(u => {
      const badge = u.is_banned ? '<span class="badge bg-danger">Banned</span>' : '<span class="badge bg-success">Active</span>';
      const action = u.is_banned
        ? `<button class="btn btn-sm btn-outline-success" onclick="openUnban(${u.id},'${esc(u.name||u.username||'')}')">Unban</button>`
        : `<button class="btn btn-sm btn-danger" onclick="openBan(${u.id},'${esc(u.name||u.username||'')}')">Ban</button>`;
      return `<tr>
        <td>${u.id}</td>
        <td><strong>${esc(u.name||u.username||'-')}</strong><br><small class="text-muted">${esc(u.username||'')}</small></td>
        <td>${esc(u.country||'-')}</td>
        <td>${badge}</td>
        <td><small>${esc(u.created_at||'')}</small></td>
        <td>${action}</td>
      </tr>`;
    }).join('');
  }).catch(() => { body.innerHTML = '<tr><td colspan="6" class="text-center text-danger p-3">Network error.</td></tr>'; });
}

function openBan(id, name) {
  banTarget = id;
  selectedDays = 3;
  document.getElementById('banTargetInfo').textContent = name + ' (#' + id + ')';
  document.getElementById('banReason').value = 'Policy violation';
  document.getElementById('customDays').value = '';
  document.getElementById('banMsg').className = 'alert d-none';
  document.querySelectorAll('.dur-btn').forEach(b => b.classList.remove('active'));
  document.querySelector('.dur-btn[data-days="3"]').classList.add('active');
  new bootstrap.Modal(document.getElementById('banModal')).show();
}

function openUnban(id, name) {
  unbanTarget = id;
  document.getElementById('unbanTargetInfo').textContent = name + ' (#' + id + ')';
  document.getElementById('unbanMsg').className = 'alert d-none';
  new bootstrap.Modal(document.getElementById('unbanModal')).show();
}

document.querySelectorAll('.dur-btn').forEach(btn => {
  btn.onclick = () => {
    selectedDays = parseInt(btn.dataset.days, 10);
    document.getElementById('customDays').value = '';
    document.querySelectorAll('.dur-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
  };
});

document.getElementById('confirmBanBtn').onclick = () => {
  const custom = parseInt(document.getElementById('customDays').value, 10);
  const days = !isNaN(custom) && custom > 0 ? custom : selectedDays;
  const reason = document.getElementById('banReason').value.trim() || 'Policy violation';
  const msg = document.getElementById('banMsg');
  fetch(API, {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'super_admin_ban', target_user_id: banTarget, ban_duration: days, ban_reason: reason, admin_id: ADMIN_ID }),
  }).then(r => r.json()).then(d => {
    msg.className = 'alert alert-' + (d.status === 'success' ? 'success' : 'danger');
    msg.textContent = d.message || (d.status === 'success' ? 'Banned.' : 'Failed.');
    if (d.status === 'success') setTimeout(() => { bootstrap.Modal.getInstance(document.getElementById('banModal')).hide(); loadUsers(); loadStats(); }, 900);
  }).catch(() => { msg.className = 'alert alert-danger'; msg.textContent = 'Network error.'; });
};

document.getElementById('confirmUnbanBtn').onclick = () => {
  const msg = document.getElementById('unbanMsg');
  fetch(API, {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'super_admin_unban', target_user_id: unbanTarget, admin_id: ADMIN_ID }),
  }).then(r => r.json()).then(d => {
    msg.className = 'alert alert-' + (d.status === 'success' ? 'success' : 'danger');
    msg.textContent = d.message || (d.status === 'success' ? 'Unbanned.' : 'Failed.');
    if (d.status === 'success') setTimeout(() => { bootstrap.Modal.getInstance(document.getElementById('unbanModal')).hide(); loadUsers(); loadStats(); }, 900);
  }).catch(() => { msg.className = 'alert alert-danger'; msg.textContent = 'Network error.'; });
};

document.getElementById('refreshBtn').onclick = () => { currentPage = 1; loadUsers(); loadStats(); };
document.getElementById('prevBtn').onclick = () => { if (currentPage > 1) { currentPage--; loadUsers(); } };
document.getElementById('nextBtn').onclick = () => { currentPage++; loadUsers(); };
document.getElementById('banFilter').onchange = () => { currentPage = 1; loadUsers(); };
let st;
document.getElementById('searchInput').oninput = () => { clearTimeout(st); st = setTimeout(() => { currentPage = 1; loadUsers(); }, 400); };

loadStats();
loadUsers();
</script>

<?php foot(); ?>
