<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('customer_service')) {
    head();
    echo '<div class="alert alert-danger m-4">You do not have permission to manage Customer Support Agents.</div>';
    foot();
    exit;
}
head();
?>

<style>
  .cs-stats { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:16px; }
  .cs-stat { border:1px solid #e2e8f0; border-radius:12px; padding:16px; background:#fff; }
  .cs-stat strong { display:block; font-size:1.6rem; line-height:1.2; color:#1e293b; }
  .cs-stat span { color:#475569; font-size:.875rem; }
  .cs-avatar { width:40px; height:40px; border-radius:50%; object-fit:cover; background:#e9eff8; }
  .cs-presence { display:inline-flex; align-items:center; gap:6px; font-weight:600; }
  .cs-presence::before { content:""; width:9px; height:9px; border-radius:50%; background:#94a3b8; }
  .cs-presence.is-online::before { background:#16a34a; box-shadow:0 0 0 3px rgba(22,163,74,.14); }
  .cs-handling { margin:0; padding-left:18px; }
  .cs-status { white-space:nowrap; }
  .cs-empty { color:#64748b; text-align:center; padding:28px 12px !important; }
  .cs-search-row { display:flex; gap:10px; align-items:flex-end; }
  .cs-search-row .form-group { flex:1; margin-bottom:0; }
  .cs-feedback { min-height:24px; margin-top:10px; }
  .cs-feedback:focus { outline:2px solid #2563eb; outline-offset:2px; }
  @media (max-width:767px) {
    .cs-stats { grid-template-columns:1fr; }
    .cs-search-row { align-items:stretch; flex-direction:column; }
    .cs-search-row .btn { min-height:44px; }
  }
  @media (prefers-reduced-motion:reduce) { * { scroll-behavior:auto !important; transition:none !important; } }
</style>

<main aria-labelledby="cs-page-title">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
      <h2 id="cs-page-title" class="mb-1"><i class="mdi mdi-headset me-2" aria-hidden="true"></i>Customer Support Agents</h2>
      <p class="text-muted mb-0">Assign app users to the separate Customer Service channel and monitor open queries.</p>
    </div>
    <button type="button" class="btn btn-primary" id="refreshOverview">
      <i class="mdi mdi-refresh" aria-hidden="true"></i> Refresh overview
    </button>
  </div>

  <section class="cs-stats mb-4" aria-label="Customer Service summary">
    <div class="cs-stat"><strong id="agentCount">—</strong><span>Assigned agents</span></div>
    <div class="cs-stat"><strong id="availableCount">—</strong><span>Available now</span></div>
    <div class="cs-stat"><strong id="waitingCount">—</strong><span>Waiting queries</span></div>
  </section>

  <section class="card shadow-sm mb-4" aria-labelledby="assign-heading">
    <div class="card-body">
      <h3 id="assign-heading" class="h5 mb-3">Find and assign users</h3>
      <form id="userSearchForm" class="cs-search-row">
        <div class="form-group">
          <label for="userSearch" class="form-label">User ID or name</label>
          <input id="userSearch" class="form-control" type="search" autocomplete="off" placeholder="Enter an exact ID or part of a name">
        </div>
        <button class="btn btn-outline-primary" type="submit"><i class="mdi mdi-magnify" aria-hidden="true"></i> Search</button>
      </form>
      <div id="actionFeedback" class="cs-feedback" role="status" aria-live="polite" tabindex="-1"></div>
      <div class="table-responsive mt-2">
        <table class="table table-hover align-middle">
          <thead><tr><th scope="col">User</th><th scope="col">Role</th><th scope="col">Action</th></tr></thead>
          <tbody id="userResults"><tr><td colspan="3" class="cs-empty">Search for an existing app user.</td></tr></tbody>
        </table>
      </div>
    </div>
  </section>

  <section class="card shadow-sm mb-4" aria-labelledby="agents-heading">
    <div class="card-body">
      <h3 id="agents-heading" class="h5 mb-3">Assigned agents</h3>
      <div class="table-responsive">
        <table class="table table-hover align-middle">
          <thead><tr><th scope="col">Agent</th><th scope="col">Availability</th><th scope="col">Open workload</th><th scope="col">Action</th></tr></thead>
          <tbody id="agentsBody"><tr><td colspan="4" class="cs-empty">Loading agents…</td></tr></tbody>
        </table>
      </div>
    </div>
  </section>

  <section class="card shadow-sm" aria-labelledby="queries-heading">
    <div class="card-body">
      <h3 id="queries-heading" class="h5 mb-3">Open customer queries</h3>
      <div class="table-responsive">
        <table class="table table-hover align-middle">
          <thead><tr><th scope="col">Query</th><th scope="col">Customer</th><th scope="col">Last message</th><th scope="col">Status</th><th scope="col">Assigned agent</th><th scope="col">Updated</th></tr></thead>
          <tbody id="queriesBody"><tr><td colspan="6" class="cs-empty">Loading queries…</td></tr></tbody>
        </table>
      </div>
    </div>
  </section>
</main>

<script>
const CS_API = window.location.origin + '/customer_service_api.php';

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
}
function avatar(url, name) {
  return url
    ? `<img class="cs-avatar me-2" src="${escapeHtml(url)}" alt="">`
    : `<span class="cs-avatar me-2 d-inline-flex align-items-center justify-content-center" aria-hidden="true"><i class="mdi mdi-account"></i></span>`;
}
async function api(action, options = {}) {
  const method = options.method || 'GET';
  let url = CS_API + '?action=' + encodeURIComponent(action);
  const fetchOptions = { method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
  if (method === 'GET' && options.params) {
    url += '&' + new URLSearchParams(options.params).toString();
  } else if (method === 'POST') {
    fetchOptions.headers['Content-Type'] = 'application/json';
    fetchOptions.body = JSON.stringify({ action, ...(options.body || {}) });
  }
  const response = await fetch(url, fetchOptions);
  let data;
  try {
    data = await response.json();
  } catch (err) {
    throw new Error('API returned unexpected response (HTTP ' + response.status + ')');
  }
  if (!response.ok || data.status !== 'success') {
    throw new Error(data.message || ('Request failed (' + (data.code || response.status) + ')'));
  }
  return data.data;
}
function setFeedback(message, isError = false) {
  const target = document.getElementById('actionFeedback');
  target.className = 'cs-feedback ' + (isError ? 'text-danger' : 'text-success');
  target.textContent = message;
  if (isError) target.focus();
}
function formatTime(value) {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}
function statusBadge(status) {
  const waiting = status === 'waiting';
  return `<span class="badge cs-status ${waiting ? 'bg-warning text-dark' : 'bg-primary'}">${waiting ? 'Waiting' : 'In progress'}</span>`;
}
async function loadOverview() {
  const refresh = document.getElementById('refreshOverview');
  refresh.disabled = true;
  try {
    const data = await api('admin_overview');
    const agents = data.agents || [];
    const queries = data.queries || [];
    document.getElementById('agentCount').textContent = agents.length;
    document.getElementById('availableCount').textContent = agents.filter(a => a.is_available).length;
    document.getElementById('waitingCount').textContent = queries.filter(q => q.status === 'waiting').length;
    document.getElementById('agentsBody').innerHTML = agents.length ? agents.map(agent => `
      <tr>
        <td><div class="d-flex align-items-center">${avatar(agent.avatar, agent.name)}<div><strong>${escapeHtml(agent.name)}</strong><br><small class="text-muted">ID: ${agent.user_id}</small></div></div></td>
        <td><span class="cs-presence ${agent.is_available ? 'is-online' : ''}">${agent.is_available ? 'Available' : 'Unavailable'}</span><br><small class="text-muted">${agent.last_heartbeat_at ? 'Heartbeat ' + escapeHtml(formatTime(agent.last_heartbeat_at)) : 'No recent heartbeat'}</small></td>
        <td>${agent.handling.length ? `<ul class="cs-handling">${agent.handling.map(item => `<li>#${item.query_id} · ${escapeHtml(item.user_name)} · ${escapeHtml(item.status.replace('_',' '))}</li>`).join('')}</ul>` : '<span class="text-muted">No open queries</span>'}</td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="setAgent(${agent.user_id}, false)">Remove status</button></td>
      </tr>`).join('') : '<tr><td colspan="4" class="cs-empty">No Customer Support Agents are assigned.</td></tr>';
    document.getElementById('queriesBody').innerHTML = queries.length ? queries.map(query => `
      <tr>
        <td><strong>#${query.id}</strong></td>
        <td><strong>${escapeHtml(query.user_name)}</strong><br><small class="text-muted">ID: ${query.user_id}</small></td>
        <td>${escapeHtml(query.last_message || '—')}</td>
        <td>${statusBadge(query.status)}</td>
        <td>${query.assigned_agent_name ? escapeHtml(query.assigned_agent_name) : '<span class="text-muted">Unassigned</span>'}</td>
        <td><small>${escapeHtml(formatTime(query.updated_at))}</small></td>
      </tr>`).join('') : '<tr><td colspan="6" class="cs-empty">There are no open customer queries.</td></tr>';
  } catch (error) {
    setFeedback(error.message, true);
  } finally {
    refresh.disabled = false;
  }
}
async function searchUsers() {
  const q = document.getElementById('userSearch').value.trim();
  const body = document.getElementById('userResults');
  body.innerHTML = '<tr><td colspan="3" class="cs-empty">Searching…</td></tr>';
  try {
    const data = await api('admin_users', {params:{q}});
    const users = data.users || [];
    body.innerHTML = users.length ? users.map(user => `
      <tr>
        <td><div class="d-flex align-items-center">${avatar(user.avatar, user.name)}<div><strong>${escapeHtml(user.name)}</strong><br><small class="text-muted">ID: ${user.user_id}</small></div></div></td>
        <td>${user.is_agent ? '<span class="badge bg-primary">Support agent</span>' : '<span class="badge bg-light text-dark">App user</span>'}</td>
        <td><button type="button" class="btn btn-sm ${user.is_agent ? 'btn-outline-danger' : 'btn-primary'}" onclick="setAgent(${user.user_id}, ${user.is_agent ? 'false' : 'true'})">${user.is_agent ? 'Remove status' : 'Assign as agent'}</button></td>
      </tr>`).join('') : '<tr><td colspan="3" class="cs-empty">No matching users found.</td></tr>';
  } catch (error) {
    body.innerHTML = `<tr><td colspan="3" class="cs-empty text-danger">${escapeHtml(error.message)}</td></tr>`;
  }
}
async function setAgent(userId, assign) {
  const label = assign ? 'assign this user as a Customer Support Agent' : 'remove Customer Support Agent status';
  if (!window.confirm(`Are you sure you want to ${label}?`)) return;
  try {
    await api(assign ? 'assign_agent' : 'unassign_agent', {method:'POST', body:{target_user_id:userId}});
    setFeedback(assign ? 'Customer Support Agent assigned.' : 'Customer Support Agent status removed.');
    await Promise.all([loadOverview(), searchUsers()]);
  } catch (error) { setFeedback(error.message, true); }
}
document.getElementById('userSearchForm').addEventListener('submit', event => { event.preventDefault(); searchUsers(); });
document.getElementById('refreshOverview').addEventListener('click', loadOverview);
loadOverview();
window.setInterval(loadOverview, 30000);
</script>

<?php foot(); ?>
