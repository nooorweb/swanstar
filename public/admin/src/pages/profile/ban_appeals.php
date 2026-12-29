<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="mb-1">Ban Appeals</h1>
    <p class="text-muted mb-0">Review banned user appeal text and images, then approve or reject.</p>
  </div>
  <button class="btn btn-primary" onclick="loadAppeals()">
    <i class="mdi mdi-refresh"></i> Refresh
  </button>
</div>

<div class="card shadow-sm">
  <div class="card-header bg-dark text-white d-flex align-items-center justify-content-between">
    <span><i class="mdi mdi-gavel"></i> Appeal Requests</span>
    <select id="statusFilter" class="form-select form-select-sm" style="max-width: 190px;" onchange="loadAppeals()">
      <option value="under_reviewed">Under Reviewed</option>
      <option value="approved">Approved</option>
      <option value="rejected">Rejected</option>
      <option value="">All</option>
    </select>
  </div>
  <div class="card-body">
    <div id="alertBox"></div>
    <div class="table-responsive">
      <table class="table table-striped table-hover align-middle">
        <thead class="table-light">
          <tr>
            <th>ID</th>
            <th>User</th>
            <th>Ban Type</th>
            <th>Appeal</th>
            <th>Image</th>
            <th>Status</th>
            <th>Submitted</th>
            <th style="min-width: 230px;">Admin Action</th>
          </tr>
        </thead>
        <tbody id="appealsBody">
          <tr>
            <td colspan="8" class="text-center py-4">Loading...</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
const apiUrl = '/ban_appeal_api.php';

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, function (m) {
    return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m];
  });
}

function showAlert(type, message) {
  document.getElementById('alertBox').innerHTML =
    `<div class="alert alert-${type} alert-dismissible fade show" role="alert">
      ${escapeHtml(message)}
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>`;
}

async function loadAppeals() {
  const status = document.getElementById('statusFilter').value;
  const tbody = document.getElementById('appealsBody');
  tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4">Loading...</td></tr>';

  try {
    const url = `${apiUrl}?action=list&limit=200${status ? '&status=' + encodeURIComponent(status) : ''}`;
    const response = await fetch(url);
    const json = await response.json();
    if (json.status !== 'success') {
      throw new Error(json.message || 'Failed to load appeals');
    }

    const appeals = json.data?.appeals || [];
    if (!appeals.length) {
      tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">No appeals found</td></tr>';
      return;
    }

    tbody.innerHTML = appeals.map((item) => {
      const displayName = item.username || item.name || 'User';
      const userId = item.unique_user_id || item.user_id;
      const image = item.image_url
        ? `<a href="${escapeHtml(item.image_url)}" target="_blank"><img src="${escapeHtml(item.image_url)}" style="width:54px;height:54px;object-fit:cover;border-radius:8px;"></a>`
        : '<span class="text-muted">No image</span>';
      const canReview = item.status === 'under_reviewed';
      const statusClass = item.status === 'approved' ? 'success' : (item.status === 'rejected' ? 'danger' : 'warning');
      return `<tr>
        <td>#${item.id}</td>
        <td>
          <div class="fw-semibold">${escapeHtml(displayName)}</div>
          <div class="text-muted small">ID: ${escapeHtml(userId)}</div>
        </td>
        <td>
          <span class="badge bg-secondary">${escapeHtml(item.ban_type)}</span>
          ${item.room_id ? `<div class="small text-muted">Room: ${escapeHtml(item.room_id)}</div>` : ''}
        </td>
        <td style="max-width: 330px;">
          <div style="white-space: pre-wrap;">${escapeHtml(item.appeal_text)}</div>
          ${item.admin_note ? `<div class="small text-muted mt-2"><b>Admin:</b> ${escapeHtml(item.admin_note)}</div>` : ''}
        </td>
        <td>${image}</td>
        <td><span class="badge bg-${statusClass}">${escapeHtml(item.status)}</span></td>
        <td class="small">${escapeHtml(item.created_at)}</td>
        <td>
          ${canReview ? `
            <textarea class="form-control form-control-sm mb-2" id="note_${item.id}" rows="2" placeholder="Admin note (optional)"></textarea>
            <button class="btn btn-success btn-sm me-1" onclick="updateAppeal(${item.id}, 'approved')">Approve</button>
            <button class="btn btn-danger btn-sm" onclick="updateAppeal(${item.id}, 'rejected')">Reject</button>
          ` : '<span class="text-muted">Reviewed</span>'}
        </td>
      </tr>`;
    }).join('');
  } catch (error) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger py-4">${escapeHtml(error.message)}</td></tr>`;
  }
}

async function updateAppeal(id, status) {
  const note = document.getElementById(`note_${id}`)?.value || '';
  if (!confirm(`Are you sure you want to mark this appeal as ${status}?`)) return;

  try {
    const form = new FormData();
    form.append('action', 'update_status');
    form.append('appeal_id', id);
    form.append('status', status);
    form.append('admin_note', note);
    form.append('admin_id', '<?php echo (int)($_SESSION['user_id'] ?? 0); ?>');

    const response = await fetch(apiUrl, {method: 'POST', body: form});
    const json = await response.json();
    if (json.status !== 'success') {
      throw new Error(json.message || 'Failed to update appeal');
    }
    showAlert('success', json.message || 'Appeal updated');
    loadAppeals();
  } catch (error) {
    showAlert('danger', error.message);
  }
}

loadAppeals();
</script>

<?php foot(); ?>
