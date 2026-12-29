<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ' . BASE_URL);
    exit;
}

head();
$publicUrl = rtrim(admin_site_origin(), '/') . '/review-reward.html';
?>

<h1 class="mb-2"><i class="mdi mdi-star-circle"></i> Review Rewards</h1>
<p class="text-muted mb-4">Users submit screenshot, review, and WhatsApp. Approve to credit <strong>5,000 gold coins</strong>.</p>

<div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2">
  <div>
    <strong>Public page:</strong>
    <a href="<?php echo htmlspecialchars($publicUrl); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($publicUrl); ?></a>
  </div>
  <button class="btn btn-sm btn-outline-primary" type="button" id="copyLink">Copy link</button>
</div>

<div class="row mb-3">
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-warning"><div class="text-muted small">Pending</div><h4 id="cntPending">0</h4></div></div>
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-success"><div class="text-muted small">Approved</div><h4 id="cntApproved">0</h4></div></div>
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-danger"><div class="text-muted small">Rejected</div><h4 id="cntRejected">0</h4></div></div>
  <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3"><div class="text-muted small">Total</div><h4 id="cntTotal">0</h4></div></div>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-body d-flex align-items-center gap-2 flex-wrap">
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
          <tr>
            <th>#</th>
            <th>User</th>
            <th>WhatsApp</th>
            <th>Review</th>
            <th>Screenshot</th>
            <th>Status</th>
            <th>Submitted</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody id="rows"><tr><td colspan="8" class="text-center p-4 text-muted">Loading...</td></tr></tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal fade" id="detailModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title">Review Reward Details</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="detailBody"></div>
      <div class="modal-footer" id="detailFooter"></div>
    </div>
  </div>
</div>

<script>
const API = '/review_reward_api.php';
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

document.getElementById('copyLink').onclick = () => {
  navigator.clipboard.writeText(PUBLIC_URL).then(() => alert('Link copied!')).catch(() => prompt('Copy:', PUBLIC_URL));
};

function showModal() {
  const el = document.getElementById('detailModal');
  if (window.bootstrap && bootstrap.Modal) {
    let inst = bootstrap.Modal.getInstance(el);
    if (!inst) inst = new bootstrap.Modal(el);
    inst.show();
  } else if (window.$ && $.fn.modal) {
    $(el).modal('show');
  }
}

function hideModal() {
  const el = document.getElementById('detailModal');
  if (window.bootstrap && bootstrap.Modal) {
    const inst = bootstrap.Modal.getInstance(el);
    if (inst) inst.hide();
  } else if (window.$ && $.fn.modal) {
    $(el).modal('hide');
  }
}

function loadList() {
  const status = document.getElementById('statusFilter').value;
  const body = document.getElementById('rows');
  body.innerHTML = '<tr><td colspan="8" class="text-center p-4 text-muted">Loading...</td></tr>';

  fetch(API + '?action=list&status=' + encodeURIComponent(status), { credentials: 'same-origin' })
    .then(r => r.json())
    .then(data => {
      if (data.status !== 'success') {
        body.innerHTML = `<tr><td colspan="8" class="text-center text-danger p-4">${escapeHtml(data.message || 'Failed')}</td></tr>`;
        return;
      }
      const c = data.counts || {};
      document.getElementById('cntPending').textContent = c.pending || 0;
      document.getElementById('cntApproved').textContent = c.approved || 0;
      document.getElementById('cntRejected').textContent = c.rejected || 0;
      document.getElementById('cntTotal').textContent = c.total || 0;

      items = data.submissions || [];
      if (!items.length) {
        body.innerHTML = '<tr><td colspan="8" class="text-center p-4 text-muted">No submissions</td></tr>';
        return;
      }

      body.innerHTML = items.map(it => {
        const name = it.user_name || it.username || '-';
        const review = (it.review_text || '').slice(0, 80);
        const wa = (it.whatsapp_number || '').trim();
        const waDigits = wa.replace(/\D/g, '');
        const waLink = waDigits
          ? `<a href="https://wa.me/${waDigits}" target="_blank" rel="noopener">${escapeHtml(wa)}</a>`
          : '<span class="text-muted">-</span>';
        return `<tr>
          <td>${it.id}</td>
          <td><strong>${escapeHtml(name)}</strong><br><small class="text-muted">${it.user_id}</small></td>
          <td>${waLink}</td>
          <td>${escapeHtml(review)}${(it.review_text || '').length > 80 ? '…' : ''}</td>
          <td><a href="${escapeHtml(it.screenshot_url)}" target="_blank">View</a></td>
          <td>${badge(it.status)}</td>
          <td>${escapeHtml(it.created_at || '')}</td>
          <td><button class="btn btn-sm btn-outline-dark" data-id="${it.id}">Open</button></td>
        </tr>`;
      }).join('');

      body.querySelectorAll('button[data-id]').forEach(btn => {
        btn.onclick = () => openDetail(parseInt(btn.getAttribute('data-id'), 10));
      });
    })
    .catch(() => {
      body.innerHTML = '<tr><td colspan="8" class="text-center text-danger p-4">Network error</td></tr>';
    });
}

function openDetail(id) {
  selected = items.find(x => x.id === id);
  if (!selected) return;

  const wa = (selected.whatsapp_number || '').trim();
  const waDigits = wa.replace(/\D/g, '');
  const waHtml = wa
    ? (waDigits ? `<a href="https://wa.me/${waDigits}" target="_blank" rel="noopener">${escapeHtml(wa)}</a>` : escapeHtml(wa))
    : '-';

  document.getElementById('detailBody').innerHTML = `
    <p><strong>User:</strong> ${escapeHtml(selected.user_name || selected.username || '')} (#${selected.user_id})</p>
    <p><strong>WhatsApp:</strong> ${waHtml}</p>
    <p><strong>Status:</strong> ${badge(selected.status)}</p>
    <p><strong>Submitted:</strong> ${escapeHtml(selected.created_at || '')}</p>
    <p><strong>Review:</strong></p>
    <div class="p-3 bg-light rounded mb-3">${escapeHtml(selected.review_text || '')}</div>
    <p><strong>Screenshot:</strong></p>
    <img src="${escapeHtml(selected.screenshot_url)}" alt="screenshot" style="max-width:100%;border-radius:8px;border:1px solid #ddd">
    ${selected.status === 'pending' ? `
      <div class="mt-3">
        <label class="form-label">Admin note (optional)</label>
        <textarea id="adminNote" class="form-control" rows="2"></textarea>
      </div>
    ` : `
      <p class="mt-3"><strong>Coins awarded:</strong> ${selected.coins_awarded || 0}</p>
      <p><strong>Admin note:</strong> ${escapeHtml(selected.admin_note || '-')}</p>
    `}
  `;

  const footer = document.getElementById('detailFooter');
  if (selected.status === 'pending') {
    footer.innerHTML = `
      <button class="btn btn-danger" id="btnReject">Reject</button>
      <button class="btn btn-success" id="btnApprove">Approve (+5,000 coins)</button>
    `;
    document.getElementById('btnApprove').onclick = () => decide('approve');
    document.getElementById('btnReject').onclick = () => decide('reject');
  } else {
    footer.innerHTML = `<button class="btn btn-secondary" data-bs-dismiss="modal" onclick="hideModal()">Close</button>`;
  }

  showModal();
}

function decide(action) {
  if (!selected) return;
  const note = (document.getElementById('adminNote') || {}).value || '';
  if (action === 'approve' && !confirm('Approve and credit 5,000 gold coins to user #' + selected.user_id + '?')) return;
  if (action === 'reject' && !confirm('Reject this submission?')) return;

  fetch(API, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action, id: selected.id, admin_note: note })
  })
    .then(r => r.json())
    .then(data => {
      alert(data.message || (data.status === 'success' ? 'Done' : 'Failed'));
      if (data.status === 'success') {
        hideModal();
        loadList();
      }
    })
    .catch(() => alert('Network error'));
}

document.getElementById('refreshBtn').onclick = loadList;
document.getElementById('statusFilter').onchange = loadList;
loadList();
</script>

<?php
foot();
