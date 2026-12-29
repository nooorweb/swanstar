<?php
/**
 * Admin dashboard — agencies country-wise with Host/Agent salary $ (target table).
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
if (!check_access('agency_country_salary')) {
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
.acs-wrap { max-width: 1400px; }
.acs-card { border: 1px solid #e5e7eb; border-radius: 10px; padding: 14px 16px; background: #fff; height: 100%; }
.acs-label { font-size: 12px; color: #6b7280; text-transform: uppercase; letter-spacing: .04em; }
.acs-num { font-size: 1.45rem; font-weight: 700; color: #111827; line-height: 1.2; }
.acs-sub { font-size: 12px; color: #9ca3af; }
.acs-country-row td { background: #f8fafc; font-weight: 600; }
.acs-rates { font-size: 13px; color: #374151; }
.acs-rates strong { color: #111; }
.acs-pager { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; padding: 12px 16px; border-top: 1px solid #e5e7eb; }
.acs-pager .btn[disabled] { opacity: .45; pointer-events: none; }
</style>

<div class="acs-wrap">
  <div class="d-flex justify-content-between align-items-start flex-wrap mb-3">
    <div>
      <h1 class="mb-1"><i class="mdi mdi-cash-multiple text-success"></i> Agency Country Salary</h1>
      <p class="text-muted mb-0 acs-rates">
        <strong>Current full month</strong> (Asia/Karachi) ·
        Host <strong>$0.60</strong> · Agent <strong>$0.20</strong> · Total <strong>$0.80</strong> per 1M ·
        Zero Host/Agent/diamonds apply for the current month
      </p>
    </div>
    <div class="mt-2">
      <button type="button" class="btn btn-danger btn-lg" id="btnPdf"><i class="mdi mdi-file-pdf-box"></i> Download PDF</button>
    </div>
  </div>

  <div class="row mb-3">
    <div class="col-md-2 col-6 mb-2"><div class="acs-card"><div class="acs-label">Agencies</div><div class="acs-num" id="sumAgencies">—</div><div class="acs-sub">All matching</div></div></div>
    <div class="col-md-2 col-6 mb-2"><div class="acs-card"><div class="acs-label">Members</div><div class="acs-num" id="sumMembers">—</div><div class="acs-sub">All matching</div></div></div>
    <div class="col-md-2 col-6 mb-2"><div class="acs-card"><div class="acs-label">This Month Diamonds</div><div class="acs-num" id="sumDiamonds">—</div><div class="acs-sub" id="sumLastMonth">Overall filter</div></div></div>
    <div class="col-md-2 col-6 mb-2"><div class="acs-card"><div class="acs-label">Host $</div><div class="acs-num text-primary" id="sumHost">—</div><div class="acs-sub">Overall · × $0.60 / 1M</div></div></div>
    <div class="col-md-2 col-6 mb-2"><div class="acs-card"><div class="acs-label">Agent $</div><div class="acs-num text-warning" id="sumAgent">—</div><div class="acs-sub">Overall · × $0.20 / 1M</div></div></div>
    <div class="col-md-2 col-6 mb-2"><div class="acs-card"><div class="acs-label">Total $</div><div class="acs-num text-success" id="sumTotal">—</div><div class="acs-sub">Overall · Host+Agent</div></div></div>
  </div>

  <div class="card shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center">
      <select id="countrySelect" class="form-control form-control-sm" style="max-width:220px" <?php echo $lockedCountry !== '' ? 'disabled' : ''; ?>>
        <?php if ($lockedCountry !== ''): ?>
          <option value="<?php echo htmlspecialchars($lockedCountry); ?>" selected><?php echo htmlspecialchars($lockedCountry); ?></option>
        <?php else: ?>
          <option value="">All countries</option>
        <?php endif; ?>
      </select>
      <input type="text" id="searchInput" class="form-control form-control-sm" style="max-width:260px" placeholder="Search name / code / id">
      <select id="perPageSelect" class="form-control form-control-sm" style="max-width:120px" title="Rows per page">
        <option value="25" selected>25 / page</option>
        <option value="50">50 / page</option>
        <option value="100">100 / page</option>
      </select>
      <button type="button" class="btn btn-sm btn-dark" id="btnRefresh"><i class="mdi mdi-refresh"></i> Refresh</button>
    </div>
  </div>

  <div class="card shadow-sm mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <strong>Country summary</strong>
      <span class="text-muted small" id="countryCountLabel"></span>
    </div>
    <div class="table-responsive">
      <table class="table table-sm table-hover mb-0">
        <thead class="thead-light">
          <tr>
            <th>Country</th>
            <th class="text-right">Agencies</th>
            <th class="text-right">Members</th>
            <th class="text-right">This Month Diamonds</th>
            <th class="text-right">Host $</th>
            <th class="text-right">Agent $</th>
            <th class="text-right">Total $</th>
          </tr>
        </thead>
        <tbody id="countryBody">
          <tr><td colspan="7" class="text-center text-muted py-3">Loading…</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card shadow-sm mb-5">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap">
      <div>
        <strong>Agencies (this month)</strong>
        <span class="text-muted small ml-2" id="agencyCountLabel"></span>
      </div>
      <span class="text-muted small" id="pageLabel"></span>
    </div>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-dark">
          <tr>
            <th>#</th>
            <th>Agency</th>
            <th>Code</th>
            <th>Country</th>
            <th>Owner</th>
            <th class="text-right">Members</th>
            <th class="text-right">This Month Diamonds</th>
            <th class="text-right">Host $</th>
            <th class="text-right">Agent $</th>
            <th class="text-right">Total $</th>
            <th>Salary controls</th>
          </tr>
        </thead>
        <tbody id="agencyBody">
          <tr><td colspan="11" class="text-center text-muted py-4">Loading…</td></tr>
        </tbody>
      </table>
    </div>
    <div class="acs-pager">
      <div class="btn-group btn-group-sm">
        <button type="button" class="btn btn-outline-secondary" id="btnFirst">First</button>
        <button type="button" class="btn btn-outline-secondary" id="btnPrev">Prev</button>
        <button type="button" class="btn btn-outline-secondary" id="btnNext">Next</button>
        <button type="button" class="btn btn-outline-secondary" id="btnLast">Last</button>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="small text-muted" id="pagerInfo">Page 1</span>
        <input type="number" id="pageJump" class="form-control form-control-sm" style="width:80px" min="1" value="1" title="Go to page">
        <button type="button" class="btn btn-sm btn-dark" id="btnGoPage">Go</button>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  var API = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/agency_country_salary_api.php'); ?>;
  var PRINT = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/agency_country_salary_print.php'); ?>;
  var LOCKED = <?php echo json_encode($lockedCountry); ?>;
  var state = { page: 1, perPage: 25, totalPages: 1, total: 0 };
  var totalsCache = { key: '', data: null, loading: false, req: 0 };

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

  function currentFilters() {
    return {
      country: LOCKED || document.getElementById('countrySelect').value,
      search: document.getElementById('searchInput').value.trim(),
      per_page: parseInt(document.getElementById('perPageSelect').value, 10) || 25
    };
  }

  function filterKey(f) {
    return String(f.country || '') + '|' + String(f.search || '');
  }

  function updatePagerUi() {
    document.getElementById('btnFirst').disabled = state.page <= 1;
    document.getElementById('btnPrev').disabled = state.page <= 1;
    document.getElementById('btnNext').disabled = state.page >= state.totalPages;
    document.getElementById('btnLast').disabled = state.page >= state.totalPages;
    document.getElementById('pageJump').value = state.page;
    document.getElementById('pageJump').max = state.totalPages;
    document.getElementById('pagerInfo').textContent = 'Page ' + state.page + ' of ' + state.totalPages;
    document.getElementById('pageLabel').textContent = state.total
      ? ('Showing page ' + state.page + ' · ' + state.total + ' total')
      : '';
  }

  function setCardsLoading() {
    document.getElementById('sumDiamonds').textContent = '…';
    document.getElementById('sumLastMonth').textContent = 'Computing overall on server…';
    document.getElementById('sumHost').textContent = '…';
    document.getElementById('sumAgent').textContent = '…';
    document.getElementById('sumTotal').textContent = '…';
    document.getElementById('countryBody').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Computing overall totals on server…</td></tr>';
  }

  function applyTotals(d) {
    var s = d.summary || {};
    document.getElementById('sumAgencies').textContent = fmt(s.total_agencies);
    document.getElementById('sumMembers').textContent = fmt(s.total_members);
    document.getElementById('sumDiamonds').textContent = fmt(s.this_month_agency_diamonds != null ? s.this_month_agency_diamonds : s.total_diamonds);
    document.getElementById('sumLastMonth').textContent = 'Overall (server) · last month: ' + fmt(s.last_month_agency_diamonds || 0);
    document.getElementById('sumHost').textContent = money(s.host_salary_usd);
    document.getElementById('sumAgent').textContent = money(s.agent_salary_usd);
    document.getElementById('sumTotal').textContent = money(s.total_salary_usd);

    var countries = d.countries || [];
    document.getElementById('countryCountLabel').textContent = countries.length + ' countries';
    if (!countries.length) {
      document.getElementById('countryBody').innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">No data</td></tr>';
    } else {
      document.getElementById('countryBody').innerHTML = countries.map(function (c) {
        return '<tr class="acs-country-row">' +
          '<td>' + esc(c.country) + '</td>' +
          '<td class="text-right">' + fmt(c.agency_count) + '</td>' +
          '<td class="text-right">' + fmt(c.member_count) + '</td>' +
          '<td class="text-right">' + fmt(c.total_diamonds) + '</td>' +
          '<td class="text-right text-primary">' + money(c.host_salary_usd) + '</td>' +
          '<td class="text-right text-warning">' + money(c.agent_salary_usd) + '</td>' +
          '<td class="text-right text-success">' + money(c.total_salary_usd) + '</td>' +
          '</tr>';
      }).join('');
    }
  }

  function loadTotals(force) {
    var f = currentFilters();
    var key = filterKey(f);
    if (!force && totalsCache.key === key && totalsCache.data) {
      applyTotals(totalsCache.data);
      return Promise.resolve(totalsCache.data);
    }
    if (!force && totalsCache.key === key && totalsCache.loading) {
      return Promise.resolve(null);
    }

    totalsCache.key = key;
    totalsCache.loading = true;
    totalsCache.data = null;
    var reqId = ++totalsCache.req;
    setCardsLoading();

    var p = new URLSearchParams({ action: 'totals' });
    if (f.country) p.set('country', f.country);
    if (f.search) p.set('search', f.search);

    return fetch(API + '?' + p.toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (reqId !== totalsCache.req) return null;
        totalsCache.loading = false;
        if (d.status !== 'success') {
          document.getElementById('sumDiamonds').textContent = '—';
          document.getElementById('sumLastMonth').textContent = esc(d.message || 'Totals failed');
          document.getElementById('sumHost').textContent = '—';
          document.getElementById('sumAgent').textContent = '—';
          document.getElementById('sumTotal').textContent = '—';
          return null;
        }
        totalsCache.data = d;
        applyTotals(d);
        return d;
      })
      .catch(function (e) {
        if (reqId !== totalsCache.req) return null;
        totalsCache.loading = false;
        document.getElementById('sumLastMonth').textContent = esc(e.message || 'Totals failed');
        return null;
      });
  }

  function loadCountries() {
    if (LOCKED) return Promise.resolve();
    return fetch(API + '?action=countries', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.status !== 'success') return;
        var sel = document.getElementById('countrySelect');
        (d.countries || []).forEach(function (c) {
          var opt = document.createElement('option');
          opt.value = c;
          opt.textContent = c;
          sel.appendChild(opt);
        });
      });
  }

  function setZero(agencyId, which, zero) {
    var label = (zero ? 'ZERO' : 'RESTORE') + ' ' + which.toUpperCase() + ' $ for agency #' + agencyId + '?';
    if (which === 'both') label = (zero ? 'ZERO' : 'RESTORE') + ' BOTH Host+Agent $ for agency #' + agencyId + '?';
    label += zero ? '\n\nThis will show $0 on mobile Host/Agent Centre.' : '\n\nThis restores calculated salary on mobile.';
    if (!confirm(label)) return;
    fetch(API, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'set_salary_zero', agency_id: agencyId, which: which, zero: zero ? 1 : 0 })
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (d.status !== 'success') {
        alert(d.message || 'Failed');
        return;
      }
      totalsCache.data = null;
      loadList(state.page);
      loadTotals(true);
    }).catch(function (e) {
      alert(e.message || 'Failed');
    });
  }
  window.acsSetZero = setZero;

  function loadList(page) {
    if (page == null) page = state.page;
    page = Math.max(1, parseInt(page, 10) || 1);
    var f = currentFilters();
    state.perPage = f.per_page;
    state.page = page;

    var p = new URLSearchParams({
      action: 'list',
      page: String(state.page),
      per_page: String(state.perPage)
    });
    if (f.country) p.set('country', f.country);
    if (f.search) p.set('search', f.search);

    document.getElementById('agencyBody').innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">Loading…</td></tr>';

    return fetch(API + '?' + p.toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.status !== 'success') {
          document.getElementById('agencyBody').innerHTML = '<tr><td colspan="11" class="text-center text-danger py-4">' + esc(d.message || 'Error') + '</td></tr>';
          return;
        }
        var s = d.summary || {};
        var pg = d.pagination || {};
        state.page = pg.page || state.page;
        state.perPage = pg.per_page || state.perPage;
        state.totalPages = pg.total_pages || 1;
        state.total = pg.total || 0;
        updatePagerUi();

        // Agency/member counts available immediately; diamond/$ come from BE totals
        document.getElementById('sumAgencies').textContent = fmt(s.total_agencies);
        document.getElementById('sumMembers').textContent = fmt(s.total_members);

        var agencies = d.agencies || [];
        var startN = ((state.page - 1) * state.perPage);
        document.getElementById('agencyCountLabel').textContent = agencies.length + ' on this page';
        if (!agencies.length) {
          document.getElementById('agencyBody').innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">No agencies</td></tr>';
        } else {
          var lastCountry = null;
          var html = '';
          var n = startN;
          agencies.forEach(function (a) {
            if (a.country !== lastCountry) {
              lastCountry = a.country;
              html += '<tr class="acs-country-row"><td colspan="11">' + esc(a.country) + '</td></tr>';
            }
            n++;
            var hz = !!a.salary_host_zeroed;
            var az = !!a.salary_agent_zeroed;
            html += '<tr>' +
              '<td>' + n + '</td>' +
              '<td><strong>' + esc(a.agency_name) + '</strong><br><small class="text-muted">#' + a.id + '</small></td>' +
              '<td><code>' + esc(a.agency_code || '-') + '</code></td>' +
              '<td>' + esc(a.country) + '</td>' +
              '<td>' + esc(a.owner_name || '-') + '<br><small class="text-muted">' + esc(a.owner_unique_id || '') + '</small></td>' +
              '<td class="text-right">' + fmt(a.member_count) + '</td>' +
              '<td class="text-right"><strong>' + fmt(a.total_diamonds) + '</strong></td>' +
              '<td class="text-right text-primary">' + money(a.host_salary_usd) +
                (hz ? '<br><span class="badge badge-secondary">ZEROED</span>' : '') + '</td>' +
              '<td class="text-right text-warning">' + money(a.agent_salary_usd) +
                (az ? '<br><span class="badge badge-secondary">ZEROED</span>' : '') + '</td>' +
              '<td class="text-right text-success"><strong>' + money(a.total_salary_usd) + '</strong></td>' +
              '<td class="text-nowrap">' +
                '<button type="button" class="btn btn-sm ' + (hz ? 'btn-outline-success' : 'btn-outline-danger') + ' mr-1" onclick="acsSetZero(' + a.id + ',\'host\',' + (hz ? '0' : '1') + ')">' +
                  (hz ? 'Restore Host $' : 'Zero Host $') + '</button>' +
                '<button type="button" class="btn btn-sm ' + (az ? 'btn-outline-success' : 'btn-outline-warning') + ' mr-1" onclick="acsSetZero(' + a.id + ',\'agent\',' + (az ? '0' : '1') + ')">' +
                  (az ? 'Restore Agent $' : 'Zero Agent $') + '</button>' +
                '<button type="button" class="btn btn-sm btn-outline-dark" onclick="acsSetZero(' + a.id + ',\'both\',' + ((hz && az) ? '0' : '1') + ')">' +
                  ((hz && az) ? 'Restore Both' : 'Zero Both') + '</button>' +
              '</td>' +
              '</tr>';
          });
          document.getElementById('agencyBody').innerHTML = html;
        }

        // Overall totals always from BE (never summed from page rows in browser)
        loadTotals(false);
      })
      .catch(function (e) {
        document.getElementById('agencyBody').innerHTML = '<tr><td colspan="11" class="text-center text-danger py-4">' + esc(e.message || 'Failed') + '</td></tr>';
      });
  }

  function resetToFirstPage() {
    totalsCache.data = null;
    totalsCache.key = '';
    loadList(1);
  }

  document.getElementById('btnRefresh').addEventListener('click', function () {
    totalsCache.data = null;
    loadList(state.page);
    loadTotals(true);
  });
  document.getElementById('countrySelect').addEventListener('change', resetToFirstPage);
  document.getElementById('perPageSelect').addEventListener('change', function () { loadList(1); });
  document.getElementById('searchInput').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') resetToFirstPage();
  });
  document.getElementById('btnFirst').addEventListener('click', function () { loadList(1); });
  document.getElementById('btnPrev').addEventListener('click', function () { loadList(state.page - 1); });
  document.getElementById('btnNext').addEventListener('click', function () { loadList(state.page + 1); });
  document.getElementById('btnLast').addEventListener('click', function () { loadList(state.totalPages); });
  document.getElementById('btnGoPage').addEventListener('click', function () {
    loadList(document.getElementById('pageJump').value);
  });
  document.getElementById('pageJump').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') loadList(document.getElementById('pageJump').value);
  });
  document.getElementById('btnPdf').addEventListener('click', function () {
    var f = currentFilters();
    var p = new URLSearchParams();
    if (f.country) p.set('country', f.country);
    if (f.search) p.set('search', f.search);
    window.open(PRINT + '?' + p.toString(), '_blank');
  });

  loadCountries().then(function () { loadList(1); });
})();
</script>
<?php
foot();
