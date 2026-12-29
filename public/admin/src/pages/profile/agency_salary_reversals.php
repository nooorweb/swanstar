<?php
/**
 * Admin — Agency Salary Reversals and Pre-Reversal Withdrawal Audit Dashboard.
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
if (!check_access('agency_salary_payouts')) {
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
.asr-wrap { max-width: 1440px; margin: 0 auto; }
.asr-card { border: 1px solid #e5e7eb; border-radius: 10px; padding: 14px 16px; background: #fff; height: 100%; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
.asr-card.alert { background: #fef2f2; border-color: #fecaca; }
.asr-label { font-size: 11.5px; color: #6b7280; text-transform: uppercase; font-weight: 600; letter-spacing: .04em; }
.asr-card.alert .asr-label { color: #991b1b; }
.asr-num { font-size: 1.35rem; font-weight: 700; color: #111827; line-height: 1.2; margin-top: 4px; }
.asr-card.alert .asr-num { color: #dc2626; }
.asr-sub { font-size: 12px; color: #9ca3af; margin-top: 2px; }
.asr-pager { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; padding: 12px 16px; border-top: 1px solid #e5e7eb; }
.method-badge { font-size: 10.5px; padding: 2px 6px; border-radius: 4px; background: #f1f5f9; color: #334155; display: inline-block; margin-top: 3px; border: 1px solid #e2e8f0; }
.txn-id-tag { font-family: monospace; font-size: 11px; color: #1e40af; font-weight: 600; }
</style>

<div class="asr-wrap">
  <div class="d-flex justify-content-between align-items-start flex-wrap mb-3">
    <div>
      <h1 class="mb-1"><i class="mdi mdi-cash-refund text-danger"></i> Agency Salary Reversal Audit</h1>
      <p class="text-muted mb-0">
        Verification of agencies that withdrew funds prior to salary reversal &bull; Deficit balances &bull;
        Reversal executed on <strong>Oct 2, 2026, 08:35:26</strong> (Period <code>2026-09-H2</code>)
      </p>
    </div>
    <div class="mt-2 d-flex flex-wrap gap-2">
      <button type="button" class="btn btn-danger btn-sm" id="btnPdf">
        <i class="mdi mdi-file-pdf-box"></i> Download PDF (Country-wise)
      </button>
      <a class="btn btn-outline-dark btn-sm" href="<?php echo htmlspecialchars(rtrim((string) BASE_URL, '/') . '/pages/profile/agency_salary_payouts.php'); ?>">
        <i class="mdi mdi-history"></i> Salary Payouts
      </a>
    </div>
  </div>

  <!-- Clean 4-Card KPI Layout -->
  <div class="row mb-3">
    <div class="col-md-3 col-6 mb-2">
      <div class="asr-card">
        <div class="asr-label">Affected Agencies</div>
        <div class="asr-num" id="sumCount">—</div>
        <div class="asr-sub">In selected scope</div>
      </div>
    </div>
    <div class="col-md-3 col-6 mb-2">
      <div class="asr-card alert">
        <div class="asr-label">Diamonds Withdrawn</div>
        <div class="asr-num" id="sumWithdrawn">—</div>
        <div class="asr-sub" id="sumWithdrawnSub">Cashed out</div>
      </div>
    </div>
    <div class="col-md-3 col-6 mb-2">
      <div class="asr-card">
        <div class="asr-label">Original / Reverted Salary</div>
        <div class="asr-num text-primary" id="sumOrigDiamonds">—</div>
        <div class="asr-sub" id="sumUsd">$— USD Equivalent</div>
      </div>
    </div>
    <div class="col-md-3 col-6 mb-2">
      <div class="asr-card alert">
        <div class="asr-label">Net Balance After Reversal</div>
        <div class="asr-num text-danger" id="sumReverted">—</div>
        <div class="asr-sub" id="sumRevertedSub">Total Deficit Debt</div>
      </div>
    </div>
  </div>

  <div class="card shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center">
      <select id="countrySelect" class="form-control form-control-sm" style="max-width:200px" <?php echo $lockedCountry !== '' ? 'disabled' : ''; ?> title="Filter by Country">
        <?php if ($lockedCountry !== ''): ?>
          <option value="<?php echo htmlspecialchars($lockedCountry); ?>" selected><?php echo htmlspecialchars($lockedCountry); ?></option>
        <?php else: ?>
          <option value="">All Countries</option>
        <?php endif; ?>
      </select>

      <select id="filterTypeSelect" class="form-control form-control-sm" style="max-width:240px" title="Filter Category">
        <option value="withdrawn_minus" selected>Cash Withdrawn (Placed in Minus)</option>
        <option value="all_withdrawn">All Cash Withdrawn (Inc. Positive)</option>
        <option value="all_negative">All 83 Negative Agencies (Deficit)</option>
        <option value="all_reverted">All 602 Reverted Agencies</option>
      </select>

      <input type="text" id="searchInput" class="form-control form-control-sm" style="max-width:260px" placeholder="Search agency / owner / txn / account">

      <select id="perPageSelect" class="form-control form-control-sm" style="max-width:110px">
        <option value="25" selected>25 / page</option>
        <option value="50">50 / page</option>
        <option value="100">100 / page</option>
        <option value="500">All (500)</option>
      </select>

      <button type="button" class="btn btn-sm btn-dark" id="btnRefresh"><i class="mdi mdi-refresh"></i> Refresh</button>
    </div>
  </div>

  <div class="card shadow-sm mb-5">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap">
      <div>
        <strong>Pre-Reversal Withdrawal Audit Records</strong>
        <span class="text-muted small ml-2" id="filterLabel"></span>
      </div>
      <span class="text-muted small" id="pageLabel"></span>
    </div>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-dark">
          <tr>
            <th>#</th>
            <th>Agency Name & ID</th>
            <th>Country</th>
            <th>Owner Details</th>
            <th class="text-right">Original Salary</th>
            <th class="text-right">Reverted Salary</th>
            <th class="text-right">Diamonds Withdrawn</th>
            <th class="text-center">Withdrawal Time</th>
            <th>Transaction ID & Method</th>
            <th class="text-right">Amount in Minus</th>
            <th class="text-right">Live DB Balance</th>
          </tr>
        </thead>
        <tbody id="body">
          <tr><td colspan="11" class="text-center text-muted py-4">Loading audit data…</td></tr>
        </tbody>
      </table>
    </div>

    <div class="asr-pager">
      <div class="btn-group btn-group-sm">
        <button type="button" class="btn btn-outline-secondary" id="btnFirst">First</button>
        <button type="button" class="btn btn-outline-secondary" id="btnPrev">Prev</button>
        <button type="button" class="btn btn-outline-secondary" id="btnNext">Next</button>
        <button type="button" class="btn btn-outline-secondary" id="btnLast">Last</button>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="small text-muted" id="pagerInfo">Page 1</span>
        <input type="number" id="pageJump" class="form-control form-control-sm" style="width:75px" min="1" value="1" title="Go to page">
        <button type="button" class="btn btn-sm btn-dark" id="btnGoPage">Go</button>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  var API = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/agency_salary_reversals_api.php'); ?>;
  var PRINT = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/agency_salary_reversals_print.php'); ?>;
  var LOCKED = <?php echo json_encode($lockedCountry); ?>;
  var state = { page: 1, perPage: 25, totalPages: 1, total: 0 };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
    });
  }
  function fmt(n) {
    return Number(n || 0).toLocaleString(undefined, { maximumFractionDigits: 0 });
  }
  function money(n) {
    return '$' + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function filters() {
    return {
      country: LOCKED || document.getElementById('countrySelect').value,
      filter_type: document.getElementById('filterTypeSelect').value,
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
    document.getElementById('pageLabel').textContent = state.total ? (state.total + ' total records') : '';
  }

  function loadMeta() {
    return fetch(API + '?action=meta', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.status !== 'success') return;
        var cs = document.getElementById('countrySelect');
        if (!LOCKED && cs) {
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
    state.page = page || 1;
    var f = filters();
    state.perPage = f.per_page;
    var p = new URLSearchParams({
      action: 'list',
      page: String(state.page),
      per_page: String(state.perPage)
    });
    if (f.country) p.set('country', f.country);
    if (f.filter_type) p.set('filter_type', f.filter_type);
    if (f.search) p.set('search', f.search);

    document.getElementById('body').innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">Loading audit data…</td></tr>';

    return fetch(API + '?' + p.toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.status !== 'success') {
          document.getElementById('body').innerHTML = '<tr><td colspan="11" class="text-center text-danger py-4">' + esc(d.message || 'Error loading data') + '</td></tr>';
          return;
        }
        var s = d.summary || {};
        var pg = d.pagination || {};
        state.page = pg.page || state.page;
        state.totalPages = pg.total_pages || 1;
        state.total = pg.total || 0;
        updatePager();

        document.getElementById('sumCount').textContent = fmt(s.total_agencies);
        document.getElementById('sumWithdrawn').textContent = fmt(s.total_withdrawn_diamonds);
        document.getElementById('sumWithdrawnSub').textContent = fmt(s.total_withdrawn_approved) + ' Approved \u2022 ' + fmt(s.total_withdrawn_pending) + ' Pending';
        document.getElementById('sumOrigDiamonds').textContent = fmt(s.total_original_diamonds);
        document.getElementById('sumUsd').textContent = money(s.total_usd) + ' USD Equivalent';
        document.getElementById('sumReverted').textContent = (s.total_net_after_reversal < 0 ? '-' : '+') + fmt(Math.abs(s.total_net_after_reversal));
        document.getElementById('sumRevertedSub').textContent = 'Total Deficit Debt: -' + money(s.total_usd) + ' USD';

        var rows = d.rows || [];
        if (!rows.length) {
          document.getElementById('body').innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">No matching agencies found.</td></tr>';
          return;
        }

        var start = (state.page - 1) * state.perPage;
        document.getElementById('body').innerHTML = rows.map(function (r, i) {
          var txns = r.transactions || [];
          var txnHtml = '';
          if (txns.length > 0) {
            var lines = [];
            txns.slice(0, 2).forEach(function (t) {
              var badgeClass = (t.status === 'approved' || t.status === 'completed') ? 'badge-success' : (t.status === 'pending' ? 'badge-warning' : 'badge-danger');
              lines.push('<span class="txn-id-tag">' + esc(t.txn_id) + '</span> <span class="badge ' + badgeClass + '">' + esc(t.status) + '</span><br><span class="method-badge">' + esc(t.method) + ' ' + esc(t.account) + '</span>');
            });
            if (txns.length > 2) {
              lines.push('<span class="text-muted" style="font-size:10px;">+ ' + (txns.length - 2) + ' more transaction(s)</span>');
            }
            txnHtml = lines.join('<div class="mb-1"></div>');
          } else {
            txnHtml = '<span class="text-muted">—</span>';
          }

          var minusBal = r.amount_in_minus || r.amount_put_in_minus || 0;
          var liveBal = r.current_balance_db || 0;

          return '<tr>' +
            '<td class="font-weight-bold text-center">' + (start + i + 1) + '</td>' +
            '<td><strong>#' + r.agency_id + ' ' + esc(r.agency_name) + '</strong>' +
              (r.agency_code ? '<br><small class="text-muted">Code: ' + esc(r.agency_code) + '</small>' : '') + '</td>' +
            '<td><span class="badge badge-light border">' + esc(r.country) + '</span></td>' +
            '<td><strong>' + esc(r.owner_name) + '</strong><br><small class="text-muted">UID: ' + r.owner_user_id +
              (r.owner_unique_id ? ' | ID: ' + esc(r.owner_unique_id) : '') + '</small></td>' +
            '<td class="text-right font-weight-bold">' + fmt(r.original_salary_diamonds) + '<br><small class="text-muted">' + money(r.host_salary_usd) + '</small></td>' +
            '<td class="text-right">' + fmt(r.reverted_salary_diamonds) + '</td>' +
            '<td class="text-right text-danger font-weight-bold">' + fmt(r.diamonds_withdrawn) + '</td>' +
            '<td class="text-center"><small>' + (r.withdrawal_time ? esc(r.withdrawal_time) : '—') + '</small></td>' +
            '<td>' + txnHtml + '</td>' +
            '<td class="text-right font-weight-bold text-danger">' + fmt(minusBal) + '</td>' +
            '<td class="text-right ' + (liveBal < 0 ? 'text-danger font-weight-bold' : 'text-success') + '">' + fmt(liveBal) + '</td>' +
            '</tr>';
        }).join('');
      })
      .catch(function (e) {
        document.getElementById('body').innerHTML = '<tr><td colspan="11" class="text-center text-danger py-4">' + esc(e.message || 'Failed') + '</td></tr>';
      });
  }

  document.getElementById('btnRefresh').addEventListener('click', function () { loadList(state.page); });
  document.getElementById('countrySelect').addEventListener('change', function () { loadList(1); });
  document.getElementById('filterTypeSelect').addEventListener('change', function () { loadList(1); });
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

  // Download PDF / Print Country-wise
  document.getElementById('btnPdf').addEventListener('click', function () {
    var f = filters();
    var p = new URLSearchParams();
    if (f.country) p.set('country', f.country);
    if (f.filter_type) p.set('filter_type', f.filter_type);
    if (f.search) p.set('search', f.search);
    window.open(PRINT + '?' + p.toString(), '_blank');
  });

  loadMeta().then(function () { loadList(1); });
})();
</script>
<?php
foot();
