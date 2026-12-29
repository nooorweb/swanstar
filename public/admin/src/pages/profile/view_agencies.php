<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
if ($user_id <= 0) {
  header("Location: " . BASE_URL . "../login/");
  exit();
}

head();
$panel_admin_role = strtolower(trim((string) ($user_role ?? '')));
$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGodAdmin = function_exists('admin_is_super_admin') ? admin_is_super_admin() : false;
$lockedCountry = (!$isGodAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';
?>
<script>
  const PANEL_ADMIN_ID = <?php echo (int) $user_id; ?>;
  const PANEL_ADMIN_ROLE = <?php echo json_encode($panel_admin_role, JSON_UNESCAPED_UNICODE); ?>;
  const LOCKED_COUNTRY = <?php echo json_encode($lockedCountry, JSON_UNESCAPED_UNICODE); ?>;
</script>

<div class="container-fluid py-4">
  <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
      <h1 class="h3 mb-1">View Agencies</h1>
      <p class="text-muted mb-0">Filter by All or by country. Expand a row to view members.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap align-items-center page-header-actions">
      <div class="input-group input-group-sm" style="min-width: 200px; max-width: 260px;">
        <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
        <input type="text" id="agencySearchInput" class="form-control" placeholder="Search User ID, Name, Code..." oninput="onAgencySearchInput()" onkeydown="if(event.key==='Enter'){event.preventDefault();clearTimeout(viewSearchTimeout);loadAgencies(1);}">
      </div>
      <select id="agencyCountryFilter" class="form-select form-select-sm" style="min-width:180px;" onchange="onAgencyCountryChange()" <?php echo $lockedCountry !== '' ? 'disabled' : ''; ?>>
        <?php if ($lockedCountry !== ''): ?>
        <option value="<?php echo htmlspecialchars($lockedCountry); ?>" selected><?php echo htmlspecialchars($lockedCountry); ?></option>
        <?php else: ?>
        <option value="all">All countries</option>
        <?php endif; ?>
      </select>
      <button class="btn btn-danger btn-sm" id="pdfReportBtn" onclick="downloadPdfReport()">
        <i class="fas fa-file-pdf me-1"></i> PDF
      </button>
      <button class="btn btn-outline-primary btn-sm" onclick="loadAgencies()">
        <i class="fas fa-sync-alt me-1"></i> Refresh
      </button>
    </div>
  </div>

  <div class="card shadow">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <strong id="agencyListTitle">All Agencies</strong>
      <div class="d-flex align-items-center gap-2">
        <label class="small text-muted mb-0" for="agencyPageSize">Rows:</label>
        <select id="agencyPageSize" class="form-select form-select-sm" style="width:auto;" onchange="changeAgencyPageSize()">
          <option value="10">10</option>
          <option value="25" selected>25</option>
          <option value="50">50</option>
          <option value="100">100</option>
        </select>
      </div>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-bordered table-hover mb-0 align-middle">
          <thead class="table-light">
            <tr>
              <th>User ID</th>
              <th>Agency Name</th>
              <th>Country</th>
              <th>Agency Code</th>
              <th>Members</th>
              <th>Diamonds</th>
              <th style="width:160px;">Action</th>
            </tr>
          </thead>
          <tbody id="agenciesTableBody">
            <tr><td colspan="7" class="text-center text-muted py-4">Loading agencies...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <small id="agencySummary" class="text-muted">Showing 0 of 0 agencies</small>
      <div class="btn-group btn-group-sm">
        <button type="button" class="btn btn-outline-primary" id="agencyPrevBtn" onclick="changeAgencyPage(-1)" disabled>Previous</button>
        <button type="button" class="btn btn-outline-secondary disabled" id="agencyPageLabel">Page 1 of 1</button>
        <button type="button" class="btn btn-outline-primary" id="agencyNextBtn" onclick="changeAgencyPage(1)" disabled>Next</button>
      </div>
    </div>
  </div>
</div>

<div id="pdfReportContainer" aria-hidden="true"></div>

<style>
.member-collapse-row td {
  background: #f8f9fc;
  padding: 0 !important;
}
.member-panel {
  padding: 1rem 1.25rem;
  border-top: 1px solid #e3e6f0;
}
.member-panel .table {
  margin-bottom: 0;
  background: #fff;
}
.member-role-badge {
  font-size: 0.75rem;
}
#pdfReportContainer {
  position: absolute;
  left: -9999px;
  top: 0;
  width: 794px;
  background: #ffffff !important;
  color: #111111 !important;
  z-index: -1;
  opacity: 1 !important;
  visibility: visible !important;
  pointer-events: none;
}
#pdfReportContainer,
#pdfReportContainer * {
  color: #111111 !important;
  -webkit-print-color-adjust: exact !important;
  print-color-adjust: exact !important;
}
.pdf-agency-block {
  page-break-inside: auto;
  margin-bottom: 28px;
}
.pdf-agency-block table {
  width: 100%;
  border-collapse: collapse;
  font-size: 11px;
  margin-bottom: 12px;
}
.pdf-agency-block th,
.pdf-agency-block td {
  border: 1px solid #ccc;
  padding: 6px 8px;
  text-align: left;
  color: #111 !important;
}
.pdf-agency-block th {
  background: #f0f0f0 !important;
}
.pdf-report-title {
  font-size: 20px;
  font-weight: bold;
  margin-bottom: 4px;
  color: #111 !important;
}
.pdf-report-meta {
  font-size: 11px;
  color: #444 !important;
  margin-bottom: 20px;
}
.pdf-section-title {
  font-size: 14px;
  font-weight: bold;
  margin: 14px 0 8px;
  color: #111 !important;
}
</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
function getAdminApiBase() {
  const cfg = window.ADMIN_APP_CONFIG || {};
  const base = (cfg.apiBaseUrl || window.location.origin || '').replace(/\/$/, '');
  return base;
}

const API_URL = `${getAdminApiBase()}/agency_manager.php`;
let agencyPage = 1;
let agencyPageSize = 25;
let agencyTotalPages = 1;
let agencyTotal = 0;
const expandedAgencies = new Set();
const membersCache = {};
let agencyCountry = (typeof LOCKED_COUNTRY !== 'undefined' && LOCKED_COUNTRY) ? LOCKED_COUNTRY : 'all';

async function callAgencyApi(formData) {
  if (typeof PANEL_ADMIN_ID !== 'undefined' && PANEL_ADMIN_ID > 0) {
    formData.append('created_by_admin_id', String(PANEL_ADMIN_ID));
    formData.append('admin_id', String(PANEL_ADMIN_ID));
  }
  if (typeof PANEL_ADMIN_ROLE !== 'undefined' && PANEL_ADMIN_ROLE) {
    formData.append('created_by_role', PANEL_ADMIN_ROLE);
    formData.append('actor_role', PANEL_ADMIN_ROLE);
  }
  let url = API_URL;
  if (typeof window.normalizeAdminApiUrl === 'function') {
    url = window.normalizeAdminApiUrl(url);
  }
  const res = await fetch(url, { method: 'POST', body: formData });
  const text = await res.text();
  try {
    return JSON.parse(text);
  } catch (e) {
    const m = text.match(/\{[\s\S]*\}/);
    if (m) return JSON.parse(m[0]);
    throw new Error('Agency API invalid response');
  }
}

function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function formatDate(value) {
  if (!value) return '—';
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return value;
  return d.toLocaleString();
}

function formatDiamondsPlain(value) {
  const num = Number(value || 0);
  return num.toLocaleString(undefined, { maximumFractionDigits: 2 });
}

function buildPdfReportHtml(reportData) {
  const generatedAt = reportData.generated_at || new Date().toLocaleString();
  const agencies = reportData.agencies || [];
  const countryLabel = (!reportData.country || reportData.country === 'all') ? 'All countries' : reportData.country;

  let body = agencies.map((agency, index) => {
    const members = agency.members || [];
    const memberRows = members.length
      ? members.map(m => `
          <tr>
            <td>${escapeHtml(m.id)}</td>
            <td>${escapeHtml(m.user_name || m.username || '—')}</td>
            <td>${escapeHtml(m.email || '—')}</td>
            <td>${escapeHtml(m.country || '—')}</td>
            <td>${escapeHtml(formatDate(m.joined_at))}</td>
            <td>${escapeHtml(formatDiamondsPlain(m.diamond_coins))}</td>
            <td>${escapeHtml(m.member_role === 'owner' ? 'Owner' : 'Member')}</td>
          </tr>
        `).join('')
      : '<tr><td colspan="7" style="text-align:center;color:#666;">No members</td></tr>';

    return `
      <div class="pdf-agency-block">
        <div class="pdf-section-title">Agency ${index + 1}: ${escapeHtml(agency.agency_name || '—')} (${escapeHtml(agency.country || countryLabel)})</div>
        <table>
          <thead>
            <tr>
              <th>User ID</th>
              <th>Agency Name</th>
              <th>Agency Code</th>
              <th>Agency Members</th>
              <th>Total Diamonds</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>${escapeHtml(agency.user_id)}</td>
              <td>${escapeHtml(agency.agency_name || '—')}</td>
              <td>${escapeHtml(agency.agency_code || '—')}</td>
              <td>${escapeHtml(agency.member_count)}</td>
              <td>${escapeHtml(formatDiamondsPlain(agency.total_member_diamonds))}</td>
            </tr>
          </tbody>
        </table>
        <div class="pdf-section-title" style="font-size:12px;">Members</div>
        <table>
          <thead>
            <tr>
              <th>User ID</th>
              <th>User Name</th>
              <th>Email</th>
              <th>Country</th>
              <th>Joined At</th>
              <th>Diamonds</th>
              <th>Role</th>
            </tr>
          </thead>
          <tbody>${memberRows}</tbody>
        </table>
      </div>
    `;
  }).join('');

  if (!agencies.length) {
    body = '<p style="color:#666;">No agencies found.</p>';
  }

  return `
    <div style="font-family: Arial, sans-serif; padding: 16px; color: #111111 !important; background: #ffffff !important;">
      <div class="pdf-report-title">Agencies Report — ${escapeHtml(countryLabel)}</div>
      <div class="pdf-report-meta">Generated: ${escapeHtml(generatedAt)} · Country: ${escapeHtml(countryLabel)} · Total agencies: ${agencies.length}</div>
      ${body}
    </div>
  `;
}

async function downloadPdfReport() {
  const btn = document.getElementById('pdfReportBtn');
  const originalHtml = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Generating...';

  try {
    const formData = new FormData();
    formData.append('action', 'get_agencies_report');
    formData.append('country', agencyCountry || 'all');
    const data = await callAgencyApi(formData);

    if (data.status !== 'success') {
      throw new Error(data.message || 'Failed to load report data');
    }

    const countrySlug = (!agencyCountry || agencyCountry === 'all') ? 'all' : String(agencyCountry).replace(/[^\w\-]+/g, '_');
    const filename = `agencies-report-${countrySlug}-${new Date().toISOString().slice(0, 10)}.pdf`;
    const wrap = document.createElement('div');
    wrap.setAttribute('style',
      'position:fixed;left:0;top:0;width:794px;padding:12px;box-sizing:border-box;'
      + 'background:#ffffff;color:#111111;z-index:2147483646;opacity:1;visibility:visible;'
      + 'pointer-events:none;'
    );
    wrap.innerHTML = buildPdfReportHtml(data.data);
    document.body.appendChild(wrap);
    await new Promise(function (r) { requestAnimationFrame(function () { requestAnimationFrame(r); }); });
    await new Promise(function (r) { setTimeout(r, 120); });
    try {
      await html2pdf().set({
        margin: [10, 10, 10, 10],
        filename,
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: {
          scale: 2,
          useCORS: true,
          backgroundColor: '#ffffff',
          scrollX: 0,
          scrollY: 0,
          onclone: function (clonedDoc, el) {
            if (!el) return;
            el.style.setProperty('opacity', '1', 'important');
            el.style.setProperty('visibility', 'visible', 'important');
            el.style.setProperty('position', 'static', 'important');
            el.style.setProperty('background', '#ffffff', 'important');
            el.style.setProperty('color', '#111111', 'important');
            el.querySelectorAll('*').forEach(function (n) {
              n.style.setProperty('color', '#111111', 'important');
              if (n.tagName === 'TH') n.style.setProperty('background', '#f0f0f0', 'important');
            });
          }
        },
        jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
        pagebreak: { mode: ['css', 'legacy'] }
      }).from(wrap).save();
    } finally {
      if (wrap && wrap.parentNode) wrap.parentNode.removeChild(wrap);
    }
    document.getElementById('pdfReportContainer').innerHTML = '';
  } catch (err) {
    alert(err.message || 'Failed to generate PDF report');
  } finally {
    btn.disabled = false;
    btn.innerHTML = originalHtml;
  }
}

function formatDiamonds(value) {
  const num = Number(value || 0);
  return `💎 ${num.toLocaleString(undefined, { maximumFractionDigits: 2 })}`;
}

function renderMembersTable(agencyId, members, agencyName, totalDiamonds) {
  if (!members.length) {
    return `<div class="member-panel text-muted">No members found for ${escapeHtml(agencyName)}.</div>`;
  }

  const rows = members.map(m => `
    <tr>
      <td>${escapeHtml(m.id)}</td>
      <td>${escapeHtml(m.user_name || m.username || '—')}</td>
      <td>${escapeHtml(m.email || '—')}</td>
      <td>${escapeHtml(m.country || '—')}</td>
      <td>${formatDate(m.joined_at)}</td>
      <td>${formatDiamonds(m.diamond_coins)}</td>
      <td>
        <span class="badge ${m.member_role === 'owner' ? 'bg-primary' : 'bg-secondary'} member-role-badge">
          ${m.member_role === 'owner' ? 'Owner' : 'Member'}
        </span>
      </td>
    </tr>
  `).join('');

  return `
    <div class="member-panel">
      <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <strong>Members of ${escapeHtml(agencyName)}</strong>
        <small class="text-muted">${members.length} user(s) · ${formatDiamonds(totalDiamonds)} total</small>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-bordered">
          <thead class="table-light">
            <tr>
              <th>User ID</th>
              <th>User Name</th>
              <th>Email</th>
              <th>Country</th>
              <th>Joined At</th>
              <th>Diamonds</th>
              <th>Role</th>
            </tr>
          </thead>
          <tbody>${rows}</tbody>
        </table>
      </div>
    </div>
  `;
}

async function loadAgencyMembers(agencyId) {
  if (membersCache[agencyId]) {
    return membersCache[agencyId];
  }

  const formData = new FormData();
  formData.append('action', 'get_members');
  formData.append('agency_id', agencyId);

  const data = await callAgencyApi(formData);
  if (data.status !== 'success') {
    throw new Error(data.message || 'Failed to load members');
  }

  membersCache[agencyId] = data.data;
  return data.data;
}

async function openAgencyMembers(agencyId) {
  const panelId = `members-panel-${agencyId}`;
  const panel = document.getElementById(panelId);
  const btn = document.getElementById(`view-members-btn-${agencyId}`);
  if (!panel || !btn) return;

  expandedAgencies.add(Number(agencyId));
  panel.closest('tr').classList.remove('d-none');
  panel.innerHTML = '<div class="member-panel text-muted">Loading members...</div>';
  btn.innerHTML = '<i class="fas fa-chevron-up me-1"></i> Hide Members';
  btn.classList.remove('btn-outline-primary');
  btn.classList.add('btn-secondary');

  try {
    const memberData = await loadAgencyMembers(agencyId);
    panel.innerHTML = renderMembersTable(
      agencyId,
      memberData.members || [],
      memberData.agency_name || 'Agency',
      memberData.total_member_diamonds || 0
    );
  } catch (err) {
    expandedAgencies.delete(Number(agencyId));
    panel.innerHTML = `<div class="member-panel text-danger">${escapeHtml(err.message)}</div>`;
    btn.innerHTML = '<i class="fas fa-users me-1"></i> View Members';
    btn.classList.remove('btn-secondary');
    btn.classList.add('btn-outline-primary');
  }
}

async function toggleAgencyMembers(agencyId) {
  const panelId = `members-panel-${agencyId}`;
  const panel = document.getElementById(panelId);
  const btn = document.getElementById(`view-members-btn-${agencyId}`);
  if (!panel || !btn) return;

  const isOpen = expandedAgencies.has(Number(agencyId));
  if (isOpen) {
    expandedAgencies.delete(Number(agencyId));
    panel.innerHTML = '';
    panel.closest('tr').classList.add('d-none');
    btn.innerHTML = '<i class="fas fa-users me-1"></i> View Members';
    btn.classList.remove('btn-secondary');
    btn.classList.add('btn-outline-primary');
    return;
  }

  await openAgencyMembers(agencyId);
}

let viewSearchTimeout = null;
function onAgencySearchInput() {
  clearTimeout(viewSearchTimeout);
  viewSearchTimeout = setTimeout(() => {
    loadAgencies(1);
  }, 400);
}

async function loadAgencies(page = agencyPage) {
  agencyPage = Math.max(1, page);
  const limit = agencyPageSize;
  const offset = (agencyPage - 1) * limit;
  const body = document.getElementById('agenciesTableBody');
  body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Loading agencies...</td></tr>';

  const formData = new FormData();
  formData.append('action', 'get_all');
  formData.append('limit', limit);
  formData.append('offset', offset);
  formData.append('country', agencyCountry || 'all');
  const searchTerm = (document.getElementById('agencySearchInput')?.value || '').trim();
  if (searchTerm) formData.append('search', searchTerm);

  const data = await callAgencyApi(formData);
  if (data.status !== 'success') {
    body.innerHTML = `<tr><td colspan="7" class="text-danger text-center py-4">${escapeHtml(data.message)}</td></tr>`;
    return;
  }

  fillCountryFilter(data.data.countries || []);
  const title = document.getElementById('agencyListTitle');
  if (title) {
    title.textContent = (!agencyCountry || agencyCountry === 'all') ? 'All Agencies' : ('Agencies · ' + agencyCountry);
  }

  agencyTotal = Number(data.data.total_agencies || 0);
  agencyTotalPages = Math.max(1, Math.ceil(agencyTotal / limit));
  agencyPage = Math.min(agencyPage, agencyTotalPages);

  const agencies = data.data.agencies || [];
  if (!agencies.length) {
    body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No agencies found</td></tr>';
  } else {
    body.innerHTML = '';
    agencies.forEach(agency => {
      const agencyId = agency.id;
      const agencyName = agency.agency_name || '—';
      const ownerId = agency.user_id || '—';
      const memberCount = Number(agency.member_count || 0);
      const totalDiamonds = Number(agency.total_member_diamonds || 0);
      const country = agency.country || agency.location || '—';
      const isExpanded = expandedAgencies.has(Number(agencyId));

      const ownerDisplay = agency.owner_unique_id && String(agency.owner_unique_id) !== String(agency.user_id)
        ? `${escapeHtml(agency.user_id)} <span class="badge bg-light text-secondary ms-1">App: ${escapeHtml(agency.owner_unique_id)}</span>`
        : escapeHtml(agency.user_id || '—');

      body.innerHTML += `
        <tr>
          <td>${ownerDisplay}</td>
          <td><strong>${escapeHtml(agencyName)}</strong></td>
          <td><span class="badge bg-light text-dark">${escapeHtml(country)}</span></td>
          <td><code>${escapeHtml(agency.agency_code || '—')}</code></td>
          <td><span class="badge bg-info text-dark">${memberCount}</span></td>
          <td>${formatDiamonds(totalDiamonds)}</td>
          <td>
            <button
              type="button"
              id="view-members-btn-${agencyId}"
              class="btn btn-sm ${isExpanded ? 'btn-secondary' : 'btn-outline-primary'}"
              onclick="toggleAgencyMembers(${agencyId})">
              <i class="fas fa-${isExpanded ? 'chevron-up' : 'users'} me-1"></i>
              ${isExpanded ? 'Hide' : 'Members'}
            </button>
          </td>
        </tr>
        <tr class="member-collapse-row ${isExpanded ? '' : 'd-none'}">
          <td colspan="7">
            <div id="members-panel-${agencyId}">
              ${isExpanded ? '<div class="member-panel text-muted">Loading members...</div>' : ''}
            </div>
          </td>
        </tr>
      `;
    });

    agencies.forEach(agency => {
      if (expandedAgencies.has(Number(agency.id))) {
        openAgencyMembers(Number(agency.id));
      }
    });
  }

  const start = agencyTotal === 0 ? 0 : offset + 1;
  const end = offset + agencies.length;
  document.getElementById('agencySummary').textContent =
    `Showing ${start}-${end} of ${agencyTotal.toLocaleString()} agencies`;
  document.getElementById('agencyPageLabel').textContent =
    `Page ${agencyPage} of ${agencyTotalPages}`;
  document.getElementById('agencyPrevBtn').disabled = agencyPage <= 1;
  document.getElementById('agencyNextBtn').disabled = agencyPage >= agencyTotalPages;
}

function changeAgencyPage(delta) {
  const nextPage = agencyPage + delta;
  if (nextPage < 1 || nextPage > agencyTotalPages) return;
  loadAgencies(nextPage);
}

function changeAgencyPageSize() {
  agencyPageSize = Number(document.getElementById('agencyPageSize').value) || 25;
  loadAgencies(1);
}

function fillCountryFilter(countries) {
  const sel = document.getElementById('agencyCountryFilter');
  if (!sel || (typeof LOCKED_COUNTRY !== 'undefined' && LOCKED_COUNTRY)) return;
  const current = agencyCountry || 'all';
  const opts = ['all', ...countries.filter(c => c && String(c).toLowerCase() !== 'all')];
  sel.innerHTML = opts.map(c => {
    const val = c === 'all' ? 'all' : c;
    const label = c === 'all' ? 'All countries' : c;
    const selAttr = String(current) === String(val) ? ' selected' : '';
    return `<option value="${escapeHtml(val)}"${selAttr}>${escapeHtml(label)}</option>`;
  }).join('');
}

function onAgencyCountryChange() {
  agencyCountry = (typeof LOCKED_COUNTRY !== 'undefined' && LOCKED_COUNTRY) ? LOCKED_COUNTRY : (document.getElementById('agencyCountryFilter').value || 'all');
  loadAgencies(1);
}

loadAgencies();
</script>

<?php foot(); ?>
