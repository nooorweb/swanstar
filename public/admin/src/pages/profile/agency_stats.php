<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) { header('Location: ' . BASE_URL . '../login/'); exit; }
if (!check_access('agency_manage') && !check_access('agency_view') && !check_access('dashboard')) {
    echo '<div class="alert alert-danger"><i class="mdi mdi-lock"></i> Access denied.</div>'; exit;
}

head();

$adminCountry = admin_get_country();
$isSuperAdmin = admin_is_super_admin();
$countryLabel = ($isSuperAdmin || $adminCountry === '' || strcasecmp($adminCountry, 'Global') === 0) ? 'All Countries' : htmlspecialchars($adminCountry);
?>

<h1 class="mb-1"><i class="mdi mdi-chart-bar text-warning"></i> Agency Statistics & Reports</h1>
<p class="text-muted mb-4">Country scope: <strong><?php echo $countryLabel; ?></strong></p>

<!-- Summary cards -->
<div class="row mb-4">
  <div class="col-md-2 col-6 mb-2"><div class="card text-center p-3 border-warning shadow-sm"><div class="text-muted small">Total Agencies</div><h3 id="cntAgencies">—</h3></div></div>
  <div class="col-md-2 col-6 mb-2"><div class="card text-center p-3 border-primary shadow-sm"><div class="text-muted small">Total Members</div><h3 id="cntMembers">—</h3></div></div>
  <div class="col-md-2 col-6 mb-2"><div class="card text-center p-3 border-success shadow-sm"><div class="text-muted small">Total Gold Coins</div><h3 id="cntCoins">—</h3></div></div>
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-info shadow-sm"><div class="text-muted small">Wallet Diamonds</div><h3 id="cntDiamonds">—</h3></div></div>
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-dark shadow-sm"><div class="text-muted small">Diamonds Received</div><h3 id="cntDiamondsReceived">—</h3></div></div>
</div>

<!-- Filter -->
<div class="card shadow-sm mb-3">
  <div class="card-body d-flex flex-wrap gap-2 align-items-center">
    <input type="text" id="searchAgency" class="form-control form-control-sm" style="max-width:250px" placeholder="Search agency name / code">
    <select id="sortBy" class="form-control form-control-sm" style="max-width:200px">
      <option value="members">Sort: Members</option>
      <option value="gold_coins">Sort: Gold Coins</option>
      <option value="diamonds">Sort: Diamonds</option>
      <option value="diamonds_received">Sort: Diamonds Received</option>
      <option value="created">Sort: Newest</option>
    </select>
    <button id="refreshBtn" class="btn btn-sm btn-dark"><i class="mdi mdi-refresh"></i> Refresh</button>
  </div>
</div>

<!-- Agency table -->
<div class="card shadow-sm mb-4">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-dark">
          <tr>
            <th>#</th>
            <th>Agency</th>
            <th>Code</th>
            <th>Country</th>
            <th>Owner</th>
            <th>Members</th>
            <th>Gold Coins</th>
            <th>Diamonds</th>
            <th>Diamonds Received</th>
            <th>Created</th>
          </tr>
        </thead>
        <tbody id="agencyBody">
          <tr><td colspan="10" class="text-center p-4 text-muted">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Agency detail modal -->
<div class="modal fade" id="detailModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title">Agency Details</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="detailBody">Loading...</div>
    </div>
  </div>
</div>

<script>
const API = '<?php echo admin_site_origin(); ?>/super_admin_api.php';
const COUNTRY_SCOPE = <?php echo json_encode($adminCountry); ?>;
const IS_SUPER_ADMIN = <?php echo $isSuperAdmin ? 'true' : 'false'; ?>;

function esc(s) { return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c])); }

function fmt(n) { return Number(n||0).toLocaleString(); }

function loadAgencies() {
  const body = document.getElementById('agencyBody');
  body.innerHTML = '<tr><td colspan="10" class="text-center p-3 text-muted">Loading...</td></tr>';
  const p = new URLSearchParams({
    action: 'agency_stats',
    search: document.getElementById('searchAgency').value.trim(),
    sort_by: document.getElementById('sortBy').value,
  });
  if (!IS_SUPER_ADMIN && COUNTRY_SCOPE) p.set('country', COUNTRY_SCOPE);

  fetch(API + '?' + p, { credentials: 'same-origin' }).then(r => r.json()).then(d => {
    if (d.status !== 'success') { body.innerHTML = `<tr><td colspan="10" class="text-center text-danger p-3">${esc(d.message||'Error')}</td></tr>`; return; }
    const sum = d.summary || {};
    document.getElementById('cntAgencies').textContent = fmt(sum.total_agencies);
    document.getElementById('cntMembers').textContent = fmt(sum.total_members);
    document.getElementById('cntCoins').textContent = fmt(sum.total_gold_coins);
    document.getElementById('cntDiamonds').textContent = fmt(sum.total_diamonds);
    document.getElementById('cntDiamondsReceived').textContent = fmt(sum.total_diamonds_received);

    const items = d.agencies || [];
    if (!items.length) { body.innerHTML = '<tr><td colspan="10" class="text-center p-3 text-muted">No agencies.</td></tr>'; return; }
    body.innerHTML = items.map((a, i) => `<tr>
      <td>${i+1}</td>
      <td><strong>${esc(a.agency_name)}</strong></td>
      <td><code>${esc(a.agency_code||'-')}</code></td>
      <td>${esc(a.country||'-')}</td>
      <td>${esc(a.owner_name||'-')}</td>
      <td><span class="badge bg-primary">${fmt(a.member_count)}</span></td>
      <td>${fmt(a.total_gold_coins)}</td>
      <td>${fmt(a.total_diamonds)}</td>
      <td>${fmt(a.total_diamonds_received)}</td>
      <td><small>${esc(a.created_at||'')}</small></td>
    </tr>`).join('');
  }).catch(() => { body.innerHTML = '<tr><td colspan="10" class="text-center text-danger p-3">Network error.</td></tr>'; });
}

document.getElementById('refreshBtn').onclick = loadAgencies;
document.getElementById('sortBy').onchange = loadAgencies;
let st;
document.getElementById('searchAgency').oninput = () => { clearTimeout(st); st = setTimeout(loadAgencies, 400); };

loadAgencies();
</script>

<?php foot(); ?>
