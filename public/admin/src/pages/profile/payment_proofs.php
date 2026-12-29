<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ' . BASE_URL);
    exit;
}

head();
$publicUrl = admin_site_origin() . '/api-h5/?p=payment-method';
?>

<h1 class="mb-2"><i class="mdi mdi-receipt"></i> Payment Proofs</h1>
<p class="text-muted mb-4">Review USDT TRC20 payment receipts submitted by Sukoon users.</p>

<div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2">
  <div><strong>Public payment link:</strong> <a href="<?php echo htmlspecialchars($publicUrl); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($publicUrl); ?></a></div>
  <button class="btn btn-sm btn-outline-primary" type="button" id="copyLink">Copy link</button>
</div>

<div class="row mb-3">
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-warning"><div class="text-muted small">Pending</div><h4 id="cntPending">0</h4></div></div>
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-success"><div class="text-muted small">Approved</div><h4 id="cntApproved">0</h4></div></div>
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-danger"><div class="text-muted small">Rejected</div><h4 id="cntRejected">0</h4></div></div>
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3"><div class="text-muted small">Total</div><h4 id="cntTotal">0</h4></div></div>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-body d-flex align-items-center gap-2">
    <strong>Filter:</strong>
    <select id="statusFilter" class="form-control form-control-sm" style="max-width:180px">
      <option value="pending" selected>Pending</option>
      <option value="approved">Approved</option>
      <option value="rejected">Rejected</option>
      <option value="all">All</option>
    </select>
    <button id="refreshBtn" class="btn btn-sm btn-dark"><i class="mdi mdi-refresh"></i> Refresh</button>
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-dark">
          <tr><th>#</th><th>User</th><th>Amount</th><th>TXID</th><th>Status</th><th>Submitted</th><th>Action</th></tr>
        </thead>
        <tbody id="rows"><tr><td colspan="7" class="text-center p-4 text-muted">Loading...</td></tr></tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal fade" id="detailModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title">Payment Proof Details</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="detailBody"></div>
      <div class="modal-footer" id="detailFooter"></div>
    </div>
  </div>
</div>

<script>
const API = '/admin_payment_proofs_api.php';
const PUBLIC_URL = <?php echo json_encode($publicUrl); ?>;
let items = [];
let selected = null;

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
}

function badge(status) {
  const cls = status === 'approved' ? 'success' : status === 'rejected' ? 'danger' : 'warning';
  return `<span class="badge bg-${cls}">${escapeHtml(status)}</span>`;
}

async function loadProofs() {
  const status = document.getElementById('statusFilter').value;
  document.getElementById('rows').innerHTML = '<tr><td colspan="7" class="text-center p-4 text-muted">Loading...</td></tr>';
  try {
    const response = await fetch(`${API}?status=${encodeURIComponent(status)}`, {credentials:'same-origin'});
    const data = await response.json();
    if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Unable to load');
    items = data.submissions || [];
    document.getElementById('cntPending').textContent = data.counts.pending || 0;
    document.getElementById('cntApproved').textContent = data.counts.approved || 0;
    document.getElementById('cntRejected').textContent = data.counts.rejected || 0;
    document.getElementById('cntTotal').textContent = data.counts.total || 0;
    document.getElementById('rows').innerHTML = items.length ? items.map(item => `
      <tr>
        <td>${item.id}</td>
        <td><strong>${escapeHtml(item.user_name || item.username || 'User')}</strong><br><small>ID: ${escapeHtml(item.submitted_user_id)}</small></td>
        <td><strong>${escapeHtml(item.amount_usdt)} USDT</strong></td>
        <td><code>${escapeHtml(item.txid).slice(0,18)}…</code></td>
        <td>${badge(item.status)}</td>
        <td>${escapeHtml(item.created_at)}</td>
        <td><button class="btn btn-sm btn-primary" onclick="openProof(${item.id})">Review</button></td>
      </tr>`).join('') : '<tr><td colspan="7" class="text-center p-4 text-muted">No submissions found.</td></tr>';
  } catch (error) {
    document.getElementById('rows').innerHTML = `<tr><td colspan="7" class="text-center p-4 text-danger">${escapeHtml(error.message)}</td></tr>`;
  }
}

function openProof(id) {
  selected = items.find(item => Number(item.id) === Number(id));
  if (!selected) return;
  document.getElementById('detailBody').innerHTML = `
    <div class="row">
      <div class="col-md-6">
        <p><strong>User:</strong> ${escapeHtml(selected.user_name || selected.username || '')}</p>
        <p><strong>Submitted ID:</strong> ${escapeHtml(selected.submitted_user_id)}</p>
        <p><strong>Internal ID:</strong> ${escapeHtml(selected.user_id)}</p>
        <p><strong>Decision Email:</strong> ${escapeHtml(selected.applicant_email || '')}</p>
        <p><strong>Account Email:</strong> ${escapeHtml(selected.email || '')}</p>
        <p><strong>Amount:</strong> ${escapeHtml(selected.amount_usdt)} USDT</p>
        <p><strong>TXID:</strong><br><code style="word-break:break-all">${escapeHtml(selected.txid)}</code></p>
        <p><strong>Status:</strong> ${badge(selected.status)}</p>
        <label><strong>Admin note</strong></label>
        <textarea id="adminNote" class="form-control" rows="3">${escapeHtml(selected.admin_note || '')}</textarea>
      </div>
      <div class="col-md-6 text-center">
        <a href="${escapeHtml(selected.screenshot_url)}" target="_blank" rel="noopener">
          <img src="${escapeHtml(selected.screenshot_url)}" alt="Payment screenshot" style="max-width:100%;max-height:520px;border-radius:10px;border:1px solid #ddd">
        </a>
      </div>
    </div>`;
  document.getElementById('detailFooter').innerHTML = `
    <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
    <button class="btn btn-danger" onclick="review('rejected')">Reject</button>
    <button class="btn btn-success" onclick="review('approved')">Approve</button>`;
  new bootstrap.Modal(document.getElementById('detailModal')).show();
}

async function review(status) {
  if (!selected || !confirm(`Mark this payment as ${status}?`)) return;
  const response = await fetch(API, {
    method:'POST',
    credentials:'same-origin',
    headers:{'Content-Type':'application/json'},
    body:JSON.stringify({id:selected.id,status,admin_note:document.getElementById('adminNote').value})
  });
  const data = await response.json();
  if (!response.ok || data.status !== 'success') return alert(data.message || 'Update failed');
  bootstrap.Modal.getInstance(document.getElementById('detailModal'))?.hide();
  await loadProofs();
}

document.getElementById('statusFilter').addEventListener('change', loadProofs);
document.getElementById('refreshBtn').addEventListener('click', loadProofs);
document.getElementById('copyLink').addEventListener('click', () => navigator.clipboard.writeText(PUBLIC_URL).then(() => alert('Link copied')));
window.__realtimeRefresh = loadProofs;
loadProofs();
</script>
<script src="../../assets/js/realtime_admin.js"></script>

<?php foot(); ?>
