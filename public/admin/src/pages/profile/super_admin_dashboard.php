<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '../login/');
    exit;
}
if (!check_access('dashboard')) {
    echo '<div class="alert alert-danger"><i class="mdi mdi-lock"></i> Access denied.</div>';
    exit;
}

head();

$adminCountry = admin_get_country();
$isSuperAdmin = admin_is_super_admin();
$countryLabel = ($isSuperAdmin || $adminCountry === '' || strcasecmp($adminCountry, 'Global') === 0)
    ? 'All Countries' : htmlspecialchars($adminCountry);
?>

<h1 class="mb-1"><i class="mdi mdi-shield-crown"></i> Super Admin Dashboard</h1>
<p class="text-muted mb-4">Country scope: <strong><?php echo $countryLabel; ?></strong></p>

<!-- Stat cards -->
<div class="row mb-4" id="statCards">
  <div class="col-md-3 col-6 mb-3">
    <div class="card text-center p-3 shadow-sm border-primary">
      <div class="text-muted small">Total Users</div>
      <h3 class="mb-0" id="statTotal">—</h3>
    </div>
  </div>
  <div class="col-md-3 col-6 mb-3">
    <div class="card text-center p-3 shadow-sm border-success">
      <div class="text-muted small">Active Users</div>
      <h3 class="mb-0" id="statActive">—</h3>
    </div>
  </div>
  <div class="col-md-3 col-6 mb-3">
    <div class="card text-center p-3 shadow-sm border-danger">
      <div class="text-muted small">Banned Users</div>
      <h3 class="mb-0" id="statBanned">—</h3>
    </div>
  </div>
  <div class="col-md-3 col-6 mb-3">
    <div class="card text-center p-3 shadow-sm border-warning">
      <div class="text-muted small">Agencies</div>
      <h3 class="mb-0" id="statAgencies">—</h3>
    </div>
  </div>
</div>

<!-- Quick links -->
<div class="row mb-4">
  <div class="col-12">
    <div class="card shadow-sm">
      <div class="card-body d-flex flex-wrap gap-2">
        <a href="<?php echo BASE_URL; ?>pages/profile/super_admin_ban.php" class="btn btn-danger"><i class="mdi mdi-block-helper"></i> Country Ban</a>
        <a href="<?php echo BASE_URL; ?>pages/profile/agency_stats.php" class="btn btn-warning"><i class="mdi mdi-chart-bar"></i> Agency Stats</a>
        <a href="<?php echo BASE_URL; ?>pages/profile/user-management.php" class="btn btn-primary"><i class="mdi mdi-account-group"></i> User Management</a>
        <a href="<?php echo BASE_URL; ?>pages/profile/bulk_user_tools.php" class="btn btn-dark"><i class="mdi mdi-account-convert"></i> Bulk User Tools</a>
        <a href="<?php echo BASE_URL; ?>pages/profile/user_ban.php" class="btn btn-outline-danger"><i class="mdi mdi-account-cancel"></i> Ban List</a>
        <a href="<?php echo BASE_URL; ?>pages/profile/user_coin_report.php" class="btn btn-outline-success"><i class="mdi mdi-coin"></i> Coin Report</a>
        <a href="<?php echo BASE_URL; ?>pages/profile/track_activity.php" class="btn btn-outline-secondary"><i class="mdi mdi-history"></i> Track Activity</a>
      </div>
    </div>
  </div>
</div>

<!-- User list -->
<div class="card shadow-sm mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h5 class="mb-0"><i class="mdi mdi-account-group"></i> Users — <?php echo $countryLabel; ?></h5>
    <div class="d-flex gap-2">
      <select id="banFilter" class="form-control form-control-sm" style="max-width:160px">
        <option value="">All Users</option>
        <option value="active">Active Only</option>
        <option value="banned">Banned Only</option>
      </select>
      <input id="searchInput" type="text" class="form-control form-control-sm" style="max-width:220px" placeholder="Search name / ID">
      <button id="refreshBtn" class="btn btn-sm btn-dark"><i class="mdi mdi-refresh"></i></button>
    </div>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-dark">
          <tr>
            <th>ID</th>
            <th>Name / Username</th>
            <th>Country</th>
            <th>Gold Coins</th>
            <th>Level</th>
            <th>Ban Status</th>
            <th>Joined</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="usersBody">
          <tr><td colspan="8" class="text-center p-4 text-muted">Loading...</td></tr>
        </tbody>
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
        <h5 class="modal-title">Ban User</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p id="banTargetName" class="fw-bold mb-3"></p>
        <div class="mb-3">
          <label class="form-label fw-semibold">Duration</label>
          <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-outline-danger dur-btn" data-days="3">3 Days</button>
            <button class="btn btn-outline-danger dur-btn" data-days="7">7 Days</button>
            <button class="btn btn-outline-secondary dur-btn" data-days="30">30 Days</button>
            <button class="btn btn-outline-dark dur-btn" data-days="0">Permanent</button>
          </div>
          <div class="mt-2">
            <input type="number" id="customDays" class="form-control form-control-sm" placeholder="Or custom days (1–365)" min="1" max="365">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Reason</label>
          <textarea id="banReason" class="form-control" rows="2" placeholder="Reason for ban..."></textarea>
        </div>
        <div id="banMsg" class="alert d-none"></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-danger" id="confirmBanBtn">Confirm Ban</button>
      </div>
    </div>
  </div>
</div>

<script>
const API_BASE = '<?php echo admin_site_origin(); ?>';
const ADMIN_ID = <?php echo (int) $_SESSION['user_id']; ?>;
const COUNTRY_SCOPE = <?php echo json_encode($adminCountry); ?>;
const IS_SUPER_ADMIN = <?php echo $isSuperAdmin ? 'true' : 'false'; ?>;

let currentPage = 1;
const perPage = 50;
let totalUsers = 0;
let banTargetId = null;
let selectedDays = 3;

function escapeHtml(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
}

function loadStats() {
  const params = new URLSearchParams({ action: 'super_admin_stats' });
  if (!IS_SUPER_ADMIN && COUNTRY_SCOPE) params.set('country', COUNTRY_SCOPE);
  fetch(API_BASE + '/super_admin_api.php?' + params, { credentials: 'same-origin' })
    .then(r => r.json())
    .then(d => {
      if (d.status === 'success') {
        document.getElementById('statTotal').textContent = (d.data.total_users || 0).toLocaleString();
        document.getElementById('statActive').textContent = (d.data.active_users || 0).toLocaleString();
        document.getElementById('statBanned').textContent = (d.data.banned_users || 0).toLocaleString();
        document.getElementById('statAgencies').textContent = (d.data.total_agencies || 0).toLocaleString();
      }
    }).catch(() => {});
}

function loadUsers() {
  const body = document.getElementById('usersBody');
  body.innerHTML = '<tr><td colspan="8" class="text-center p-3 text-muted">Loading...</td></tr>';
  const params = new URLSearchParams({
    action: 'super_admin_users',
    page: currentPage,
    per_page: perPage,
    search: document.getElementById('searchInput').value.trim(),
    ban_filter: document.getElementById('banFilter').value,
  });
  if (!IS_SUPER_ADMIN && COUNTRY_SCOPE) params.set('country', COUNTRY_SCOPE);

  fetch(API_BASE + '/super_admin_api.php?' + params, { credentials: 'same-origin' })
    .then(r => r.json())
    .then(d => {
      if (d.status !== 'success') {
        body.innerHTML = `<tr><td colspan="8" class="text-center text-danger p-3">${escapeHtml(d.message || 'Error')}</td></tr>`;
        return;
      }
      totalUsers = d.total || 0;
      const users = d.users || [];
      document.getElementById('pageInfo').textContent = `Showing ${(currentPage-1)*perPage+1}–${Math.min(currentPage*perPage,totalUsers)} of ${totalUsers}`;
      document.getElementById('prevBtn').disabled = currentPage <= 1;
      document.getElementById('nextBtn').disabled = currentPage * perPage >= totalUsers;

      if (!users.length) {
        body.innerHTML = '<tr><td colspan="8" class="text-center p-3 text-muted">No users found.</td></tr>';
        return;
      }
      body.innerHTML = users.map(u => {
        const banned = u.is_banned ? '<span class="badge bg-danger">Banned</span>' : '<span class="badge bg-success">Active</span>';
        return `<tr>
          <td>${u.id}</td>
          <td><strong>${escapeHtml(u.name||u.username||'-')}</strong><br><small class="text-muted">${escapeHtml(u.username||'')}</small></td>
          <td>${escapeHtml(u.country||'-')}</td>
          <td>${Number(u.gold_coins||0).toLocaleString()}</td>
          <td>${u.level||0}</td>
          <td>${banned}</td>
          <td><small>${escapeHtml(u.created_at||'')}</small></td>
          <td>
            ${!u.is_banned ? `<button class="btn btn-sm btn-danger" onclick="openBan(${u.id},'${escapeHtml(u.name||u.username||'')}')">Ban</button>` : ''}
          </td>
        </tr>`;
      }).join('');
    }).catch(() => {
      body.innerHTML = '<tr><td colspan="8" class="text-center text-danger p-3">Network error.</td></tr>';
    });
}

function openBan(uid, name) {
  banTargetId = uid;
  selectedDays = 3;
  document.getElementById('banTargetName').textContent = 'User: ' + name + ' (#' + uid + ')';
  document.getElementById('banReason').value = '';
  document.getElementById('customDays').value = '';
  document.getElementById('banMsg').className = 'alert d-none';
  document.querySelectorAll('.dur-btn').forEach(b => b.classList.remove('active'));
  document.querySelector('.dur-btn[data-days="3"]').classList.add('active');
  new bootstrap.Modal(document.getElementById('banModal')).show();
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

  fetch(API_BASE + '/super_admin_api.php', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'super_admin_ban', target_user_id: banTargetId, ban_duration: days, ban_reason: reason, admin_id: ADMIN_ID }),
  })
  .then(r => r.json())
  .then(d => {
    msg.className = 'alert alert-' + (d.status === 'success' ? 'success' : 'danger');
    msg.textContent = d.message || (d.status === 'success' ? 'User banned.' : 'Failed.');
    if (d.status === 'success') {
      setTimeout(() => {
        bootstrap.Modal.getInstance(document.getElementById('banModal')).hide();
        loadUsers();
        loadStats();
      }, 1000);
    }
  }).catch(() => {
    msg.className = 'alert alert-danger';
    msg.textContent = 'Network error.';
  });
};

document.getElementById('refreshBtn').onclick = () => { currentPage = 1; loadUsers(); loadStats(); };
document.getElementById('prevBtn').onclick = () => { if (currentPage > 1) { currentPage--; loadUsers(); } };
document.getElementById('nextBtn').onclick = () => { currentPage++; loadUsers(); };
document.getElementById('banFilter').onchange = () => { currentPage = 1; loadUsers(); };
let searchTimer;
document.getElementById('searchInput').oninput = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => { currentPage = 1; loadUsers(); }, 400);
};

loadStats();
loadUsers();
</script>

<?php foot(); ?>
