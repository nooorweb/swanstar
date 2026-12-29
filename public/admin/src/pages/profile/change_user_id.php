<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$adminSessionId = (int) ($_SESSION['user_id'] ?? 0);
if (function_exists('admin_portal_api_base_url')) {
    $apiBase = admin_portal_api_base_url();
} else {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = explode(':', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'))[0];
    $apiBase = $scheme . '://' . $host;
}
$apiBase = rtrim($apiBase, '/');
?>

<h1 class="mb-4">Change Unique User ID</h1>



<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">
            <i class="mdi mdi-identifier me-2"></i>Change Unique User ID
        </h5>
        <span class="badge bg-light text-dark">1 to 12 letters or numbers</span>
    </div>
    <div class="card-body">
        <p class="text-muted mb-2">New unique ID may contain <strong>English letters, numbers, or both</strong>, and must be <strong>1 to 12 characters</strong> (example: <code>king</code>, <code>144</code>, or <code>king144</code>).</p>
        <div class="alert alert-info py-2 mb-3">
            Even short IDs like <code>1</code> or <code>10</code> are allowed, but an ID already assigned to another user cannot be reused.
        </div>
        <form id="changeUniqueIdForm">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label"><strong>User Internal ID</strong></label>
                    <input type="text" class="form-control" id="uniqueUserId" maxlength="50" required placeholder="users.id or unique id e.g. 86951197">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label"><strong>New Unique ID</strong></label>
                    <input type="text" class="form-control" id="newUniqueId" minlength="1" maxlength="12" required inputmode="text" pattern="[A-Za-z0-9]+" placeholder="1 to 12 characters, e.g. king144">
                    <small class="text-muted">English letters and numbers only; maximum 12 characters.</small>
                </div>
                <div class="col-md-4 mb-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100" id="uniqueSubmitBtn">
                        <i class="mdi mdi-identifier me-1"></i> Change Unique ID
                    </button>
                </div>
            </div>
        </form>
        <div id="uniqueChangeResult" class="mt-2" style="display:none;"></div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-info text-white">
        <h5 class="mb-0"><i class="mdi mdi-history me-2"></i>Unique ID Change History</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-sm align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User</th>
                        <th>Previous (Old)</th>
                        <th>Ab (New)</th>
                        <th>Changed By</th>
                        <th>Date</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="uniqueHistoryBody">
                    <tr><td colspan="7" class="text-center text-muted">Loading...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Change History Modal -->
<div class="modal fade" id="changeHistoryModal" tabindex="-1" aria-labelledby="changeHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="changeHistoryModalLabel">
                    <i class="mdi mdi-history me-2"></i>Change History
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="changeHistoryContent">
                    <!-- History will be loaded here -->
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    const API_CONFIG = {
        BASE_URL: (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
            ? String(window.ADMIN_APP_CONFIG.apiBaseUrl).replace(/\/$/, '')
            : <?php echo json_encode($apiBase); ?>,
        AUTH_TOKEN: <?php echo json_encode($API_TOKEN ?? '<CHANGE_ME>'); ?>,
        ADMIN_ID: <?php echo (int) $adminSessionId; ?>,
        ENDPOINTS: {
            CHANGE_UNIQUE_ID: '/Admin_Change_User_ID_API.php',
            UNIQUE_HISTORY: '/unique_id_history_api.php',
            GET_USER: '/get_all_users.php'
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        const uniqueForm = document.getElementById('changeUniqueIdForm');
        if (uniqueForm) {
            uniqueForm.addEventListener('submit', function(e) {
                e.preventDefault();
                changeUniqueUserId();
            });
        }

        loadUniqueHistory();
    });



    function showUniqueResult(type, message) {
        const resultDiv = document.getElementById('uniqueChangeResult');
        resultDiv.style.display = 'block';
        resultDiv.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-2`;
        resultDiv.innerHTML = `<i class="mdi mdi-${type === 'success' ? 'check-circle' : 'alert-circle'} me-2"></i>${message}`;
    }

    function changeUniqueUserId() {
        const userId = document.getElementById('uniqueUserId').value;
        const newUniqueId = document.getElementById('newUniqueId').value.trim();
        const submitBtn = document.getElementById('uniqueSubmitBtn');

        if (!userId || !newUniqueId) {
            showUniqueResult('error', 'Please enter user ID and new unique ID');
            return;
        }
        if (!/^[A-Za-z0-9]+$/.test(newUniqueId)) {
            showUniqueResult('error', 'Unique ID may contain only English letters and numbers, with no spaces or symbols.');
            return;
        }
        if (newUniqueId.length < 1) {
            showUniqueResult('error', 'Unique ID must contain at least 1 character.');
            return;
        }
        if (newUniqueId.length > 12) {
            showUniqueResult('error', newUniqueId + ' is too long (' + newUniqueId.length + ' characters). Unique ID must be 1 to 12 characters.');
            return;
        }

        if (!confirm(`Change unique ID for user ${userId} to "${newUniqueId}"?`)) {
            return;
        }

        submitBtn.disabled = true;
        const formData = new FormData();
        formData.append('admin_id', API_CONFIG.ADMIN_ID);
        formData.append('user_id', userId);
        formData.append('new_unique_id', newUniqueId);

        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.CHANGE_UNIQUE_ID}`, {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                showUniqueResult('success', data.message || 'Unique ID updated');
                document.getElementById('changeUniqueIdForm').reset();
                loadUniqueHistory();
            } else {
                showUniqueResult('error', data.message || 'Failed');
            }
        })
        .catch(err => showUniqueResult('error', err.message))
        .finally(() => { submitBtn.disabled = false; });
    }

    function escapeHtml(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function loadUniqueHistory() {
        const body = document.getElementById('uniqueHistoryBody');
        if (!body) return;
        body.innerHTML = '<tr><td colspan="7" class="text-center text-muted">Loading...</td></tr>';

        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UNIQUE_HISTORY}?action=list&limit=100`, {
            headers: { 'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}` }
        })
        .then(r => r.json())
        .then(data => {
            if (data.status !== 'success') {
                body.innerHTML = '<tr><td colspan="7" class="text-danger text-center">Failed to load history</td></tr>';
                return;
            }
            const items = (data.data && data.data.items) ? data.data.items : [];
            if (!items.length) {
                body.innerHTML = '<tr><td colspan="7" class="text-center text-muted">No history yet.</td></tr>';
                return;
            }
            body.innerHTML = items.map(row => `
                <tr>
                    <td>${row.id}</td>
                    <td>${escapeHtml(row.user_name || ('User #' + row.user_id))}</td>
                    <td><code>${escapeHtml(row.old_unique_id || '-')}</code></td>
                    <td><code>${escapeHtml(row.new_unique_id || '-')}</code></td>
                    <td>${escapeHtml(row.admin_username || '-')}</td>
                    <td><small>${escapeHtml(row.created_at || '-')}</small></td>
                    <td><button class="btn btn-sm btn-outline-danger" onclick="deleteUniqueHistory(${row.id})">Delete</button></td>
                </tr>
            `).join('');
        })
        .catch(() => {
            body.innerHTML = '<tr><td colspan="7" class="text-danger text-center">Error loading history</td></tr>';
        });
    }

    function deleteUniqueHistory(id) {
        if (!confirm('Delete this history record only? User current ID will NOT change.')) return;

        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UNIQUE_HISTORY}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action: 'delete', id })
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                loadUniqueHistory();
            } else {
                alert(data.message || 'Delete failed');
            }
        })
        .catch(err => alert(err.message));
    }
</script>

<style>
    .card {
        border-radius: 0.5rem;
    }

    .form-label {
        font-weight: 600;
        color: #333;
    }

    .alert {
        border-radius: 0.5rem;
    }

    #userInfoCard {
        border-left: 4px solid #0d6efd;
    }
</style>

<?php
foot();
?>
