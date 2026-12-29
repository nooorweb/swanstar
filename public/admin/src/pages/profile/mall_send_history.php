<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!check_access('mall_history')) {
    head();
    echo '<div class="alert alert-danger"><i class="mdi mdi-lock"></i> You do not have permission to access Mall History.</div>';
    foot();
    exit;
}

head();
$apiBase = (defined('BASE_URL') ? preg_replace('#/admin/src/?$#', '', BASE_URL) : '') ?: '';
if ($apiBase === '') {
    $apiBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}
?>
<div class="main-panel">
  <div class="content-wrapper">
    <div class="card shadow-sm">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <div>
            <h4 class="card-title mb-1"><i class="mdi mdi-history text-primary"></i> Mall Send / Purchase History</h4>
            <p class="text-muted mb-0">User purchases, admin sends, and sub-admin sends. Delete revokes item from user backpack.</p>
          </div>
          <a href="mall_send.php" class="btn btn-outline-primary btn-sm"><i class="mdi mdi-gift-outline"></i> Mall Send</a>
        </div>

        <ul class="nav nav-tabs mb-3" id="historyTabs">
          <li class="nav-item">
            <button class="nav-link active" data-source="" type="button">All</button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-source="user_purchase" type="button">User Purchases</button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-source="admin_send" type="button">Admin Sends</button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-source="sub_admin_send" type="button">Sub-Admin Sends</button>
          </li>
        </ul>

        <div class="row mb-3">
          <div class="col-md-4">
            <label class="mb-1" for="historyUserId">User ID / Unique ID</label>
            <input type="text" id="historyUserId" class="form-control" placeholder="Search by ID" autocomplete="off">
          </div>
        </div>

        <div id="historyAlert" class="alert d-none"></div>

        <div class="table-responsive">
          <table id="mallHistoryTable" class="table table-striped table-sm align-middle no-datatable">
            <thead>
              <tr>
                <th>ID</th>
                <th>User</th>
                <th>Unique ID</th>
                <th>Item</th>
                <th>Days</th>
                <th>Price</th>
                <th>Expires</th>
                <th>By</th>
                <th>Date</th>
                <th></th>
              </tr>
            </thead>
            <tbody id="historyBody">
              <tr><td colspan="10" class="text-center text-muted">Loading...</td></tr>
            </tbody>
          </table>
        </div>

        <div class="d-flex justify-content-between align-items-center">
          <small class="text-muted" id="historyMeta"></small>
          <div>
            <button class="btn btn-sm btn-outline-secondary" id="prevPageBtn" disabled>Prev</button>
            <button class="btn btn-sm btn-outline-secondary" id="nextPageBtn" disabled>Next</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const MALL_HISTORY_API = {
  BASE_URL: <?php echo json_encode(rtrim($apiBase, '/')); ?>,
  TOKEN: <?php echo json_encode($API_TOKEN ?? '<CHANGE_ME>'); ?>,
  source: '',
  page: 1,
  limit: 200,
  dt: null
};

function showAlert(type, msg) {
  const el = document.getElementById('historyAlert');
  el.className = 'alert alert-' + type;
  el.textContent = msg;
  el.classList.remove('d-none');
  setTimeout(() => el.classList.add('d-none'), 4000);
}

function sourceLabel(source) {
  if (source === 'user_purchase') return 'User';
  if (source === 'admin_send') return 'Admin';
  if (source === 'sub_admin_send') return 'Sub-Admin';
  return source || '-';
}

function destroyHistoryDt() {
  if (MALL_HISTORY_API.dt && window.jQuery && jQuery.fn.DataTable && jQuery.fn.DataTable.isDataTable('#mallHistoryTable')) {
    MALL_HISTORY_API.dt.destroy();
    MALL_HISTORY_API.dt = null;
  }
}

function initHistoryDt() {
  if (!window.jQuery || !jQuery.fn.DataTable) return;
  destroyHistoryDt();
  MALL_HISTORY_API.dt = jQuery('#mallHistoryTable').DataTable({
    pageLength: 25,
    order: [[0, 'desc']],
    autoWidth: false,
    language: { search: '', searchPlaceholder: 'Search…' }
  });
  const q = (document.getElementById('historyUserId').value || '').trim();
  if (q) MALL_HISTORY_API.dt.search(q).draw();
}

async function loadHistory() {
  const body = document.getElementById('historyBody');
  destroyHistoryDt();
  body.innerHTML = '<tr><td colspan="10" class="text-center text-muted">Loading...</td></tr>';

  let url = `${MALL_HISTORY_API.BASE_URL}/mall_history_api.php?action=list&page=${MALL_HISTORY_API.page}&limit=${MALL_HISTORY_API.limit}`;
  if (MALL_HISTORY_API.source) {
    url += `&source_type=${encodeURIComponent(MALL_HISTORY_API.source)}`;
  }
  try {
    const res = await fetch(url, {
      headers: { 'Authorization': 'Bearer ' + MALL_HISTORY_API.TOKEN }
    });
    const json = await res.json();
    if (json.status !== 'success') {
      body.innerHTML = '<tr><td colspan="10" class="text-danger text-center">' + (json.message || 'Failed to load') + '</td></tr>';
      return;
    }

    const data = json.data || {};
    const items = data.items || [];
    if (!items.length) {
      body.innerHTML = '<tr><td colspan="10" class="text-center text-muted">No records found.</td></tr>';
    } else {
      body.innerHTML = items.map(row => `
        <tr>
          <td>${row.id}</td>
          <td>${escapeHtml(row.user_name || ('User #' + row.user_id))}</td>
          <td><code>${escapeHtml(String(row.unique_user_id || row.user_id || '-'))}</code></td>
          <td>${escapeHtml(row.item_name || ('Item #' + row.item_id))}<br><small class="text-muted">${escapeHtml(row.item_category || '')}</small></td>
          <td>${row.days || '-'}</td>
          <td>${row.price_paid != null ? Number(row.price_paid).toLocaleString() : '-'}</td>
          <td><small>${escapeHtml(row.expires_at || '-')}</small></td>
          <td>${escapeHtml(row.admin_username || sourceLabel(row.source_type))}${row.is_legacy == 1 ? ' <span class="badge bg-secondary">Legacy</span>' : ''}</td>
          <td><small>${escapeHtml(row.created_at || '-')}</small></td>
          <td><button class="btn btn-sm btn-outline-danger" onclick="deleteHistory(${row.id})">Delete</button></td>
        </tr>
      `).join('');
      initHistoryDt();
    }

    document.getElementById('historyMeta').textContent =
      `Page ${data.page || 1} / ${Math.max(1, data.pages || 1)} — ${data.total || 0} total`;
    document.getElementById('prevPageBtn').disabled = (data.page || 1) <= 1;
    document.getElementById('nextPageBtn').disabled = (data.page || 1) >= (data.pages || 1);
  } catch (e) {
    body.innerHTML = '<tr><td colspan="10" class="text-danger text-center">Error loading history</td></tr>';
  }
}

function escapeHtml(v) {
  return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

async function deleteHistory(id) {
  if (!confirm('Delete this record and remove the item from user backpack?')) return;
  try {
    const res = await fetch(`${MALL_HISTORY_API.BASE_URL}/mall_history_api.php`, {
      method: 'POST',
      headers: {
        'Authorization': 'Bearer ' + MALL_HISTORY_API.TOKEN,
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({ action: 'delete', id })
    });
    const json = await res.json();
    if (json.status === 'success') {
      showAlert('success', json.message || 'Deleted');
      loadHistory();
    } else {
      showAlert('danger', json.message || 'Delete failed');
    }
  } catch (e) {
    showAlert('danger', 'Delete failed');
  }
}

document.getElementById('historyTabs').addEventListener('click', (e) => {
  const btn = e.target.closest('[data-source]');
  if (!btn) return;
  document.querySelectorAll('#historyTabs .nav-link').forEach(el => el.classList.remove('active'));
  btn.classList.add('active');
  MALL_HISTORY_API.source = btn.getAttribute('data-source');
  MALL_HISTORY_API.page = 1;
  loadHistory();
});

document.getElementById('prevPageBtn').addEventListener('click', () => {
  if (MALL_HISTORY_API.page > 1) {
    MALL_HISTORY_API.page--;
    loadHistory();
  }
});
document.getElementById('nextPageBtn').addEventListener('click', () => {
  MALL_HISTORY_API.page++;
  loadHistory();
});

document.getElementById('historyUserId').addEventListener('input', function () {
  const q = (this.value || '').trim();
  if (MALL_HISTORY_API.dt) {
    MALL_HISTORY_API.dt.search(q).draw();
  }
});
document.getElementById('historyUserId').addEventListener('keydown', function (e) {
  if (e.key === 'Enter') e.preventDefault();
});

document.addEventListener('DOMContentLoaded', loadHistory);
</script>
<?php foot(); ?>
