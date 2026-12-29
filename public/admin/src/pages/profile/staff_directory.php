<?php
/**
 * Admin — Staff Directory & PDF Export UI.
 * Reusable management & export section for Swan Star Staff Roster.
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '../login/');
    exit;
}
if (!check_access('staff_directory')) {
    head();
    echo '<div class="alert alert-danger m-4"><i class="mdi mdi-lock"></i> Access denied. You do not have permission to view the Staff Directory.</div>';
    foot();
    exit;
}

$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isSuperAdmin = admin_is_super_admin();
$lockedCountry = (!$isSuperAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';

head();
?>
<style>
.sdir-wrap { max-width: 1440px; margin: 0 auto; }
.sdir-card { border: 1px solid #e5e7eb; border-radius: 10px; padding: 14px 16px; background: #fff; height: 100%; transition: box-shadow .15s ease; }
.sdir-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
.sdir-label { font-size: 11px; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; font-weight: 600; }
.sdir-num { font-size: 1.45rem; font-weight: 700; color: #111827; line-height: 1.2; margin-top: 4px; }
.sdir-badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; }
.badge-manager { background: #ede9fe; color: #6d28d9; }
.badge-assistant-manager { background: #e0f2fe; color: #0369a1; }
.badge-super-admin { background: #fef3c7; color: #b45309; }
.badge-admin { background: #ccfbf1; color: #0f766e; }
.badge-bd { background: #f1f5f9; color: #334155; }
.badge-sub-admin { background: #fee2e2; color: #b91c1c; }
.badge-secondary { background: #f3f4f6; color: #4b5563; }
.sdir-pager { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; padding: 12px 16px; border-top: 1px solid #e5e7eb; background: #fafafa; }
.uid-pill { font-size: 10px; color: #6b7280; font-family: Consolas, monospace; display: block; margin-top: 2px; }
.creator-id-tag { font-family: Consolas, monospace; font-weight: 600; color: #4b5563; }
</style>

<div class="sdir-wrap">
  <div class="d-flex justify-content-between align-items-start flex-wrap mb-3">
    <div>
      <h1 class="mb-1"><i class="mdi mdi-account-group text-primary"></i> Staff Directory</h1>
      <p class="text-muted mb-0">
        Live official staff roster across all ranks &bull; Manager &bull; Assistant Manager &bull; Super Admin &bull; Admin &bull; BD Team &bull; Admin Panel
      </p>
    </div>
    <div class="mt-2 d-flex flex-wrap gap-2">
      <button type="button" class="btn btn-danger btn-sm" id="btnExportPdf">
        <i class="mdi mdi-file-pdf-box"></i> Export PDF Report
      </button>
      <a class="btn btn-outline-dark btn-sm" href="<?php echo htmlspecialchars(rtrim((string) BASE_URL, '/') . '/pages/profile/app_staff_roles.php'); ?>">
        <i class="mdi mdi-account-cog"></i> In-App Staff Roles
      </a>
      <a class="btn btn-outline-primary btn-sm" href="<?php echo htmlspecialchars(rtrim((string) BASE_URL, '/') . '/pages/profile/staff_payouts.php'); ?>">
        <i class="mdi mdi-account-cash"></i> Staff Payouts
      </a>
    </div>
  </div>

  <!-- Summary Cards -->
  <div class="row mb-3 g-2">
    <div class="col-md-2 col-4 mb-2">
      <div class="sdir-card">
        <div class="sdir-label">Total Staff</div>
        <div class="sdir-num text-dark" id="sumTotal">—</div>
      </div>
    </div>
    <div class="col-md-2 col-4 mb-2">
      <div class="sdir-card">
        <div class="sdir-label text-purple" style="color: #6d28d9;">Managers</div>
        <div class="sdir-num" style="color: #6d28d9;" id="sumManager">—</div>
      </div>
    </div>
    <div class="col-md-2 col-4 mb-2">
      <div class="sdir-card">
        <div class="sdir-label text-info">Asst Managers</div>
        <div class="sdir-num text-info" id="sumAsstManager">—</div>
      </div>
    </div>
    <div class="col-md-2 col-4 mb-2">
      <div class="sdir-card">
        <div class="sdir-label text-warning" style="color: #b45309;">Super Admins</div>
        <div class="sdir-num text-warning" id="sumSuperAdmin">—</div>
      </div>
    </div>
    <div class="col-md-2 col-4 mb-2">
      <div class="sdir-card">
        <div class="sdir-label text-success">Admins</div>
        <div class="sdir-num text-success" id="sumAdmin">—</div>
      </div>
    </div>
    <div class="col-md-1 col-6 mb-2">
      <div class="sdir-card">
        <div class="sdir-label text-secondary">BD Team</div>
        <div class="sdir-num text-secondary" id="sumBd">—</div>
      </div>
    </div>
    <div class="col-md-1 col-6 mb-2">
      <div class="sdir-card">
        <div class="sdir-label text-danger">Panel</div>
        <div class="sdir-num text-danger" id="sumPanel">—</div>
      </div>
    </div>
  </div>

  <!-- Filter Bar -->
  <div class="card shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center">
      <select id="countrySelect" class="form-control form-control-sm" style="max-width:200px" <?php echo $lockedCountry !== '' ? 'disabled' : ''; ?>>
        <?php if ($lockedCountry !== ''): ?>
          <option value="<?php echo htmlspecialchars($lockedCountry); ?>" selected><?php echo htmlspecialchars($lockedCountry); ?></option>
        <?php else: ?>
          <option value="Pakistan" selected>Pakistan</option>
          <option value="all">All Countries</option>
        <?php endif; ?>
      </select>

      <select id="roleSelect" class="form-control form-control-sm" style="max-width:200px">
        <option value="all" selected>All Roles</option>
        <option value="manager">Manager</option>
        <option value="assistant_manager">Assistant Manager</option>
        <option value="super_admin">Super Admin</option>
        <option value="admin">Admin</option>
        <option value="bd">BD Team</option>
        <option value="admin_panel">Sub-Admin (Admin Panel)</option>
      </select>

      <input type="text" id="searchInput" class="form-control form-control-sm" style="max-width:280px" placeholder="Search name, ID, UID, creator...">

      <select id="perPageSelect" class="form-control form-control-sm" style="max-width:130px">
        <option value="25" selected>25 / page</option>
        <option value="50">50 / page</option>
        <option value="100">100 / page</option>
        <option value="250">250 / page</option>
        <option value="1000">All records</option>
      </select>

      <button type="button" class="btn btn-sm btn-dark" id="btnRefresh">
        <i class="mdi mdi-refresh"></i> Refresh
      </button>
    </div>
  </div>

  <!-- Staff Table -->
  <div class="card shadow-sm mb-5">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap py-3">
      <div>
        <strong class="text-dark">Staff Roster</strong>
        <span class="text-muted ms-2 small" id="rosterCount">Loading…</span>
      </div>
      <span class="text-muted small" id="pageLabel"></span>
    </div>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-dark">
          <tr>
            <th style="width: 50px;">#</th>
            <th style="width: 140px;">Staff ID / UID</th>
            <th>Staff Name</th>
            <th style="width: 170px;">Role</th>
            <th style="width: 120px;">Country</th>
            <th style="width: 220px;">Created By Name</th>
            <th style="width: 140px;">Created By ID</th>
            <th style="width: 160px;">Assigned Date</th>
          </tr>
        </thead>
        <tbody id="body">
          <tr><td colspan="8" class="text-center text-muted py-5"><i class="mdi mdi-loading mdi-spin"></i> Loading staff directory…</td></tr>
        </tbody>
      </table>
    </div>
    <div class="sdir-pager">
      <div class="btn-group btn-group-sm">
        <button type="button" class="btn btn-outline-secondary" id="btnFirst">First</button>
        <button type="button" class="btn btn-outline-secondary" id="btnPrev">Prev</button>
        <button type="button" class="btn btn-outline-secondary" id="btnNext">Next</button>
        <button type="button" class="btn btn-outline-secondary" id="btnLast">Last</button>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="small text-muted" id="pagerInfo">Page 1 of 1</span>
        <input type="number" id="pageJump" class="form-control form-control-sm" style="width:75px" min="1" value="1">
        <button type="button" class="btn btn-sm btn-dark" id="btnGoPage">Go</button>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  var API = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/staff_directory_api.php'); ?>;
  var PRINT = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/staff_directory_print.php'); ?>;
  var LOCKED = <?php echo json_encode($lockedCountry); ?>;
  var state = { page: 1, perPage: 25, totalPages: 1, total: 0 };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
    });
  }

  function getBadgeClass(roleKey) {
    switch (roleKey) {
      case 'manager': return 'badge-manager';
      case 'assistant_manager': return 'badge-assistant-manager';
      case 'super_admin': return 'badge-super-admin';
      case 'admin': return 'badge-admin';
      case 'bd': return 'badge-bd';
      case 'admin_panel': return 'badge-sub-admin';
      default: return 'badge-secondary';
    }
  }

  function populateCountries(list) {
    if (LOCKED) return;
    var sel = document.getElementById('countrySelect');
    var current = sel.value || 'Pakistan';
    var seen = { 'all': true, 'Pakistan': true };
    
    // Keep All and Pakistan at the top
    var html = '<option value="all"' + (current === 'all' ? ' selected' : '') + '>All Countries</option>';
    html += '<option value="Pakistan"' + (current === 'Pakistan' ? ' selected' : '') + '>Pakistan</option>';
    
    (list || []).forEach(function (c) {
      if (!c || seen[c]) return;
      seen[c] = true;
      html += '<option value="' + esc(c) + '"' + (current === c ? ' selected' : '') + '>' + esc(c) + '</option>';
    });
    sel.innerHTML = html;
  }

  function loadData() {
    var country = document.getElementById('countrySelect').value;
    var role = document.getElementById('roleSelect').value;
    var search = document.getElementById('searchInput').value.trim();
    var perPage = parseInt(document.getElementById('perPageSelect').value, 10) || 25;

    var tbody = document.getElementById('body');
    tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-5"><i class="mdi mdi-loading mdi-spin"></i> Loading staff records…</td></tr>';

    var params = new URLSearchParams({
      action: 'fetch_staff',
      country: country,
      role: role,
      search: search,
      page: state.page,
      per_page: perPage
    });

    fetch(API + '?' + params.toString())
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || res.status !== 'success') {
          tbody.innerHTML = '<tr><td colspan="8" class="text-center text-danger py-4">' + esc(res && res.message ? res.message : 'Failed to load staff directory') + '</td></tr>';
          return;
        }

        // Summary Cards
        var sum = res.summary || {};
        document.getElementById('sumTotal').textContent = Number(sum.total || 0).toLocaleString();
        document.getElementById('sumManager').textContent = Number(sum.manager || 0).toLocaleString();
        document.getElementById('sumAsstManager').textContent = Number(sum.assistant_manager || 0).toLocaleString();
        document.getElementById('sumSuperAdmin').textContent = Number(sum.super_admin || 0).toLocaleString();
        document.getElementById('sumAdmin').textContent = Number(sum.admin || 0).toLocaleString();
        document.getElementById('sumBd').textContent = Number(sum.bd || 0).toLocaleString();
        document.getElementById('sumPanel').textContent = Number(sum.admin_panel || 0).toLocaleString();

        if (res.countries && res.countries.length) {
          populateCountries(res.countries);
        }

        state.total = res.total || 0;
        state.page = res.page || 1;
        state.totalPages = res.total_pages || 1;
        state.perPage = res.per_page || perPage;

        document.getElementById('rosterCount').textContent = '(' + Number(state.total).toLocaleString() + ' total)';
        document.getElementById('pageLabel').textContent = 'Showing ' + (res.data ? res.data.length : 0) + ' records on Page ' + state.page + ' of ' + state.totalPages;
        document.getElementById('pagerInfo').textContent = 'Page ' + state.page + ' of ' + state.totalPages;
        document.getElementById('pageJump').value = state.page;
        document.getElementById('pageJump').max = state.totalPages;

        var rows = res.data || [];
        if (rows.length === 0) {
          tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-5">No staff members found matching the selected filters.</td></tr>';
          return;
        }

        var offset = (state.page - 1) * state.perPage;
        var html = '';
        rows.forEach(function (r, idx) {
          var rowNum = offset + idx + 1;
          var badgeClass = getBadgeClass(r.role_key);
          var uidHtml = r.unique_id ? '<span class="uid-pill">UID: ' + esc(r.unique_id) + '</span>' : '';
          var dateHtml = r.assigned_at ? esc(r.assigned_at) : '<span class="text-muted">—</span>';
          var creatorIdHtml = (r.creator_id && r.creator_id !== '-') ? '<span class="creator-id-tag">' + esc(r.creator_id) + '</span>' : '<span class="text-muted">—</span>';

          html += '<tr>' +
            '<td class="text-muted">' + rowNum + '</td>' +
            '<td><strong>' + esc(r.id) + '</strong>' + uidHtml + '</td>' +
            '<td><strong class="text-dark">' + esc(r.name) + '</strong></td>' +
            '<td><span class="sdir-badge ' + badgeClass + '">' + esc(r.role) + '</span></td>' +
            '<td>' + esc(r.country || '—') + '</td>' +
            '<td><span class="text-dark font-weight-medium">' + esc(r.creator_name) + '</span></td>' +
            '<td>' + creatorIdHtml + '</td>' +
            '<td class="small text-muted">' + dateHtml + '</td>' +
          '</tr>';
        });

        tbody.innerHTML = html;
      })
      .catch(function (err) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-danger py-4">Network or server error loading staff directory.</td></tr>';
      });
  }

  // Export PDF Button Handler
  document.getElementById('btnExportPdf').addEventListener('click', function () {
    var country = document.getElementById('countrySelect').value;
    var role = document.getElementById('roleSelect').value;
    var search = document.getElementById('searchInput').value.trim();

    var url = PRINT + '?country=' + encodeURIComponent(country) +
      '&role=' + encodeURIComponent(role) +
      '&search=' + encodeURIComponent(search);

    window.open(url, '_blank');
  });

  // Filter Event Listeners
  document.getElementById('countrySelect').addEventListener('change', function () {
    state.page = 1;
    loadData();
  });

  document.getElementById('roleSelect').addEventListener('change', function () {
    state.page = 1;
    loadData();
  });

  document.getElementById('perPageSelect').addEventListener('change', function () {
    state.page = 1;
    loadData();
  });

  document.getElementById('btnRefresh').addEventListener('click', function () {
    loadData();
  });

  var searchTimer = null;
  document.getElementById('searchInput').addEventListener('input', function () {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(function () {
      state.page = 1;
      loadData();
    }, 350);
  });

  // Pagination Event Listeners
  document.getElementById('btnFirst').addEventListener('click', function () {
    if (state.page > 1) { state.page = 1; loadData(); }
  });
  document.getElementById('btnPrev').addEventListener('click', function () {
    if (state.page > 1) { state.page--; loadData(); }
  });
  document.getElementById('btnNext').addEventListener('click', function () {
    if (state.page < state.totalPages) { state.page++; loadData(); }
  });
  document.getElementById('btnLast').addEventListener('click', function () {
    if (state.page < state.totalPages) { state.page = state.totalPages; loadData(); }
  });
  document.getElementById('btnGoPage').addEventListener('click', function () {
    var p = parseInt(document.getElementById('pageJump').value, 10);
    if (p >= 1 && p <= state.totalPages && p !== state.page) {
      state.page = p;
      loadData();
    }
  });

  // Initial Load
  loadData();
})();
</script>

<?php
foot();
?>
