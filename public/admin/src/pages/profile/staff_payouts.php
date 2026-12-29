<?php
/**
 * Admin — Staff commission payout transaction records.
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
if (!check_access('staff_payouts')) {
    head();
    echo '<div class="alert alert-danger m-4"><i class="mdi mdi-lock"></i> Access denied.</div>';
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
.scp-wrap { max-width: 1400px; }
.scp-card { border: 1px solid #e5e7eb; border-radius: 10px; padding: 14px 16px; background: #fff; height: 100%; }
.scp-label { font-size: 12px; color: #6b7280; text-transform: uppercase; letter-spacing: .04em; }
.scp-num { font-size: 1.35rem; font-weight: 700; color: #111827; line-height: 1.2; }
.scp-sub { font-size: 12px; color: #9ca3af; }
.scp-pager { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; padding: 12px 16px; border-top: 1px solid #e5e7eb; }
</style>

<div class="scp-wrap">
  <div class="d-flex justify-content-between align-items-start flex-wrap mb-3">
    <div>
      <h1 class="mb-1"><i class="mdi mdi-account-cash text-primary"></i> Staff Payout</h1>
      <p class="text-muted mb-0">
        Staff commission → diamond credits ·
        Manager <strong>12%</strong> · AM <strong>10%</strong> · SA <strong>3%</strong> · BD <strong>5%</strong> · Admin <strong>tier 3.5–10%</strong> ·
        Base Agency Salary <strong>$0.80 / 1M</strong> · Chart <strong>$0.60 = 1M</strong>
      </p>
    </div>
    <div class="mt-2 d-flex flex-wrap gap-2">
      <button type="button" class="btn btn-danger btn-sm" id="btnPdf">
        <i class="mdi mdi-file-pdf-box"></i> Download PDF (Country-wise)
      </button>
      <a class="btn btn-outline-dark btn-sm" href="<?php echo htmlspecialchars(rtrim((string) BASE_URL, '/') . '/pages/profile/agency_salary_payouts.php'); ?>">
        <i class="mdi mdi-history"></i> Agency Salary Payouts
      </a>
    </div>
  </div>

  <div class="row mb-3">
    <div class="col-md-3 col-6 mb-2"><div class="scp-card"><div class="scp-label">Payouts</div><div class="scp-num" id="sumCount">—</div></div></div>
    <div class="col-md-3 col-6 mb-2"><div class="scp-card"><div class="scp-label">Commission $</div><div class="scp-num text-warning" id="sumUsd">—</div></div></div>
    <div class="col-md-3 col-6 mb-2"><div class="scp-card"><div class="scp-label">Diamonds Credited</div><div class="scp-num text-primary" id="sumDiamonds">—</div></div></div>
    <div class="col-md-3 col-6 mb-2"><div class="scp-card"><div class="scp-label">Messages Sent</div><div class="scp-num text-success" id="sumMsg">—</div><div class="scp-sub" id="sumPeriod">Period: —</div></div></div>
  </div>

  <div class="card shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center">
      <select id="periodSelect" class="form-control form-control-sm" style="max-width:160px">
        <option value="">All periods</option>
      </select>
      <select id="roleSelect" class="form-control form-control-sm" style="max-width:180px">
        <option value="">All roles</option>
        <option value="manager">Manager</option>
        <option value="assistant_manager">Assistant Manager</option>
        <option value="super_admin">Super Admin</option>
        <option value="admin">Admin</option>
        <option value="bd">BD</option>
      </select>
      <select id="countrySelect" class="form-control form-control-sm" style="max-width:200px" <?php echo $lockedCountry !== '' ? 'disabled' : ''; ?>>
        <?php if ($lockedCountry !== ''): ?>
          <option value="<?php echo htmlspecialchars($lockedCountry); ?>" selected><?php echo htmlspecialchars($lockedCountry); ?></option>
        <?php else: ?>
          <option value="">All countries</option>
        <?php endif; ?>
      </select>
      <input type="text" id="searchInput" class="form-control form-control-sm" style="max-width:240px" placeholder="Search staff / id / role">
      <select id="perPageSelect" class="form-control form-control-sm" style="max-width:120px">
        <option value="25" selected>25 / page</option>
        <option value="50">50 / page</option>
        <option value="100">100 / page</option>
      </select>
      <button type="button" class="btn btn-sm btn-dark" id="btnRefresh"><i class="mdi mdi-refresh"></i> Refresh</button>
    </div>
  </div>

  <div class="card shadow-sm mb-5">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap">
      <strong>Transaction records</strong>
      <span class="text-muted small" id="pageLabel"></span>
    </div>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-dark">
          <tr>
            <th>#</th>
            <th>Time</th>
            <th>Period</th>
            <th>Staff</th>
            <th>Role</th>
            <th>Country</th>
            <th class="text-right">Agencies</th>
            <th class="text-right">Period Diamonds</th>
            <th class="text-right">Agency Salary $</th>
            <th class="text-right">Rate</th>
            <th class="text-right">Commission $</th>
            <th class="text-right">Diamonds Paid</th>
            <th>Message</th>
          </tr>
        </thead>
        <tbody id="body">
          <tr><td colspan="13" class="text-center text-muted py-4">Loading…</td></tr>
        </tbody>
      </table>
    </div>
    <div class="scp-pager">
      <div class="btn-group btn-group-sm">
        <button type="button" class="btn btn-outline-secondary" id="btnFirst">First</button>
        <button type="button" class="btn btn-outline-secondary" id="btnPrev">Prev</button>
        <button type="button" class="btn btn-outline-secondary" id="btnNext">Next</button>
        <button type="button" class="btn btn-outline-secondary" id="btnLast">Last</button>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="small text-muted" id="pagerInfo">Page 1</span>
        <input type="number" id="pageJump" class="form-control form-control-sm" style="width:80px" min="1" value="1">
        <button type="button" class="btn btn-sm btn-dark" id="btnGoPage">Go</button>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  var API = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/staff_payouts_api.php'); ?>;
  var PRINT = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/staff_payouts_print.php'); ?>;
  var LOCKED = <?php echo json_encode($lockedCountry); ?>;
  var state = { page: 1, perPage: 25, totalPages: 1, total: 0 };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
    });
  }
  function fmt(n) {
    return Number(n || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
  }
  function money(n) {
    return '$' + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function pct(n) {
    return (Number(n || 0) * 100).toFixed(2) + '%';
  }

  function filters() {
    return {
      period: document.getElementById('periodSelect').value,
      role: document.getElementById('roleSelect').value,
      country: LOCKED || document.getElementById('countrySelect').value,
      search: document.getElementById('searchInput').value.trim(),
      per_page: parseInt(document.getElementById('perPageSelect').value, 10) || 25
    };
  }

  function updatePager() {
    document.getElementById('btnFirst').disabled = state.page <= 1;
    document.getElementById('btnPrev').disabled = state.page <= 1;
    document.getElementById('btnNext').disabled = state.page >= state.totalPages;
    document.getElementById('btnLast').disabled = state.page >= state.totalPages;
    document.getElementById('pageJump').value = state.page;
    document.getElementById('pageJump').max = state.totalPages;
    document.getElementById('pagerInfo').textContent = 'Page ' + state.page + ' of ' + state.totalPages;
    document.getElementById('pageLabel').textContent = state.total ? (state.total + ' records') : '';
  }

  function loadMeta() {
    return fetch(API + '?action=meta', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.status !== 'success') return;
        var ps = document.getElementById('periodSelect');
        (d.periods || []).forEach(function (p) {
          var opt = document.createElement('option');
          opt.value = p;
          opt.textContent = p;
          if (p === d.default_period) opt.selected = true;
          ps.appendChild(opt);
        });
        if (!LOCKED) {
          var cs = document.getElementById('countrySelect');
          (d.countries || []).forEach(function (c) {
            var opt = document.createElement('option');
            opt.value = c;
            opt.textContent = c;
            cs.appendChild(opt);
          });
        }
      });
  }

  function loadList(page) {
    page = Math.max(1, parseInt(page == null ? state.page : page, 10) || 1);
    var f = filters();
    state.page = page;
    state.perPage = f.per_page;
    var p = new URLSearchParams({
      action: 'list',
      page: String(state.page),
      per_page: String(state.perPage)
    });
    if (f.period) p.set('period', f.period);
    if (f.role) p.set('role', f.role);
    if (f.country) p.set('country', f.country);
    if (f.search) p.set('search', f.search);

    document.getElementById('body').innerHTML = '<tr><td colspan="13" class="text-center text-muted py-4">Loading…</td></tr>';

    return fetch(API + '?' + p.toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.status !== 'success') {
          document.getElementById('body').innerHTML = '<tr><td colspan="13" class="text-center text-danger py-4">' + esc(d.message || 'Error') + '</td></tr>';
          return;
        }
        var s = d.summary || {};
        var pg = d.pagination || {};
        state.page = pg.page || state.page;
        state.totalPages = pg.total_pages || 1;
        state.total = pg.total || 0;
        updatePager();

        document.getElementById('sumCount').textContent = fmt(s.total_payouts);
        document.getElementById('sumUsd').textContent = money(s.total_commission_usd);
        document.getElementById('sumDiamonds').textContent = fmt(s.total_diamonds);
        document.getElementById('sumMsg').textContent = fmt(s.messages_ok);
        document.getElementById('sumPeriod').textContent = 'Filter: ' + (f.period || 'all periods');

        var rows = d.rows || [];
        if (!rows.length) {
          document.getElementById('body').innerHTML = '<tr><td colspan="13" class="text-center text-muted py-4">No completed live staff payout records for this filter</td></tr>';
          return;
        }
        var start = (state.page - 1) * state.perPage;
        document.getElementById('body').innerHTML = rows.map(function (r, i) {
          return '<tr>' +
            '<td>' + (start + i + 1) + '</td>' +
            '<td><small>' + esc(r.created_at || '') + '</small></td>' +
            '<td><code>' + esc(r.period_ym) + '</code></td>' +
            '<td><strong>' + esc(r.staff_name || '-') + '</strong><br><small class="text-muted">#' + r.staff_user_id +
              (r.staff_unique_id ? ' · ' + esc(r.staff_unique_id) : '') + '</small></td>' +
            '<td>' + esc(r.staff_role) + '</td>' +
            '<td>' + esc(r.country || '-') + '</td>' +
            '<td class="text-right">' + fmt(r.agency_count) + '</td>' +
            '<td class="text-right">' + fmt(r.period_diamonds) + '</td>' +
            '<td class="text-right">' + money(r.agency_salary_usd) + '</td>' +
            '<td class="text-right">' + pct(r.commission_rate) + '</td>' +
            '<td class="text-right text-warning"><strong>' + money(r.commission_usd) + '</strong></td>' +
            '<td class="text-right text-primary"><strong>' + fmt(r.diamonds_credited) + '</strong></td>' +
            '<td>' + (r.message_ok ? '<span class="badge badge-success">Sent</span>' : '<span class="badge badge-secondary">No</span>') + '</td>' +
            '</tr>';
        }).join('');
      })
      .catch(function (e) {
        document.getElementById('body').innerHTML = '<tr><td colspan="13" class="text-center text-danger py-4">' + esc(e.message || 'Failed') + '</td></tr>';
      });
  }

  document.getElementById('btnRefresh').addEventListener('click', function () { loadList(state.page); });
  document.getElementById('periodSelect').addEventListener('change', function () { loadList(1); });
  document.getElementById('roleSelect').addEventListener('change', function () { loadList(1); });
  document.getElementById('countrySelect').addEventListener('change', function () { loadList(1); });
  document.getElementById('perPageSelect').addEventListener('change', function () { loadList(1); });
  document.getElementById('searchInput').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') loadList(1);
  });
  document.getElementById('btnFirst').addEventListener('click', function () { loadList(1); });
  document.getElementById('btnPrev').addEventListener('click', function () { loadList(state.page - 1); });
  document.getElementById('btnNext').addEventListener('click', function () { loadList(state.page + 1); });
  document.getElementById('btnLast').addEventListener('click', function () { loadList(state.totalPages); });
  document.getElementById('btnGoPage').addEventListener('click', function () {
    loadList(document.getElementById('pageJump').value);
  });
  document.getElementById('btnPdf').addEventListener('click', function () {
    var f = filters();
    var p = new URLSearchParams();
    if (f.period) p.set('period', f.period);
    if (f.role) p.set('role', f.role);
    if (f.country) p.set('country', f.country);
    if (f.search) p.set('search', f.search);
    window.open(PRINT + '?' + p.toString(), '_blank');
  });

  loadMeta().then(function () { loadList(1); });
})();
</script>
<?php
foot();
