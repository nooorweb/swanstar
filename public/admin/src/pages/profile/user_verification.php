<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!check_access('user_verification')) {
    echo '<div class="alert alert-danger m-4">You do not have permission to access User Verification.</div>';
    foot();
    exit;
}

head();
$adminId = (int) ($_SESSION['user_id'] ?? 1);
?>

<style>
    .badge-verified { background: #0d6efd; }
    .table-actions .btn { margin-right: 4px; margin-bottom: 4px; }
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="mb-1"><i class="mdi mdi-check-decagram me-2"></i>User Verification</h3>
        <p class="text-muted mb-0">Grant or remove the verified tick on user profiles. Mobile app reads <code>is_verified</code> from API.</p>
    </div>
    <button class="btn btn-primary" id="refreshBtn"><i class="mdi mdi-refresh"></i> Refresh</button>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Filter</label>
                <select class="form-select" id="verificationFilter">
                    <option value="all">All users</option>
                    <option value="verified">Verified only</option>
                    <option value="unverified">Not verified</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Search user / ID / email</label>
                <input type="text" class="form-control" id="searchInput" placeholder="Username, name, user id, email">
            </div>
            <div class="col-md-3">
                <button class="btn btn-outline-primary w-100" id="searchBtn"><i class="mdi mdi-magnify"></i> Search</button>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>User</th>
                        <th>Status</th>
                        <th>Verified Since</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="usersBody">
                    <tr><td colspan="4" class="text-center text-muted py-4">Loading...</td></tr>
                </tbody>
            </table>
        </div>
        <div class="d-flex justify-content-between align-items-center mt-3">
            <small class="text-muted" id="resultMeta"></small>
            <div>
                <button class="btn btn-sm btn-outline-secondary" id="prevBtn">Previous</button>
                <button class="btn btn-sm btn-outline-secondary" id="nextBtn">Next</button>
            </div>
        </div>
    </div>
</div>

<script>
const ADMIN_ID = <?= json_encode($adminId) ?>;
const API_URL = window.location.origin + '/admin_user_verification_api.php';
let offset = 0;
const limit = 50;
let currentSearch = '';
let currentFilter = 'all';

function postAction(action, extra = {}) {
    const body = new URLSearchParams({ action, admin_id: ADMIN_ID, ...extra });
    return fetch(API_URL, { method: 'POST', body }).then(async (response) => {
        const text = await response.text();
        try {
            return JSON.parse(text);
        } catch (error) {
            throw new Error('API returned invalid JSON. Check URL: ' + API_URL);
        }
    });
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, ch => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[ch]);
}

function renderRows(rows) {
    const body = document.getElementById('usersBody');
    if (!rows.length) {
        body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">No users found.</td></tr>';
        return;
    }

    body.innerHTML = rows.map(row => {
        const verified = row.is_verified == 1;
        return `
            <tr class="${verified ? 'table-primary' : ''}">
                <td>
                    <strong>${escapeHtml(row.name || row.username || 'User')}</strong><br>
                    <small class="text-muted">ID: ${row.user_id} · @${escapeHtml(row.username || '')}</small>
                    ${row.email ? `<br><small class="text-muted">${escapeHtml(row.email)}</small>` : ''}
                </td>
                <td>${verified
                    ? '<span class="badge badge-verified"><i class="mdi mdi-check-decagram"></i> Verified</span>'
                    : '<span class="badge bg-light text-dark">Not verified</span>'}</td>
                <td><small>${verified ? escapeHtml(row.verified_at || '—') : '—'}</small></td>
                <td class="table-actions">
                    ${verified
                        ? `<button class="btn btn-sm btn-outline-warning" onclick="setVerification(${row.user_id}, 0)">Unverify</button>`
                        : `<button class="btn btn-sm btn-primary" onclick="setVerification(${row.user_id}, 1)"><i class="mdi mdi-check-decagram"></i> Verify</button>`}
                </td>
            </tr>
        `;
    }).join('');
}

function loadUsers() {
    document.getElementById('usersBody').innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">Loading...</td></tr>';
    postAction('get_all_users', {
        search: currentSearch,
        limit,
        offset,
        verification_filter: currentFilter,
    })
        .then(res => {
            if (res.status !== 'success') throw new Error(res.message || 'Failed to load');
            renderRows(res.data.users || []);
            document.getElementById('resultMeta').textContent =
                `Showing ${(res.data.users || []).length} of ${res.data.total} users`;
            document.getElementById('prevBtn').disabled = offset <= 0;
            document.getElementById('nextBtn').disabled = (offset + limit) >= res.data.total;
        })
        .catch(err => {
            document.getElementById('usersBody').innerHTML =
                `<tr><td colspan="4" class="text-center text-danger py-4">${escapeHtml(err.message)}</td></tr>`;
        });
}

function setVerification(userId, flag) {
    const action = flag === 1 ? 'verify_user' : 'unverify_user';
    const label = flag === 1 ? 'verify' : 'unverify';
    if (!confirm(`Are you sure you want to ${label} user ${userId}?`)) return;

    postAction(action, { target_user_id: userId })
        .then(res => {
            if (res.status !== 'success') throw new Error(res.message || 'Failed');
            loadUsers();
        })
        .catch(err => alert(err.message));
}

document.getElementById('refreshBtn').addEventListener('click', () => loadUsers());
document.getElementById('searchBtn').addEventListener('click', () => {
    currentSearch = document.getElementById('searchInput').value.trim();
    offset = 0;
    loadUsers();
});
document.getElementById('verificationFilter').addEventListener('change', (e) => {
    currentFilter = e.target.value;
    offset = 0;
    loadUsers();
});
document.getElementById('prevBtn').addEventListener('click', () => {
    offset = Math.max(0, offset - limit);
    loadUsers();
});
document.getElementById('nextBtn').addEventListener('click', () => {
    offset += limit;
    loadUsers();
});

loadUsers();
</script>

<?php foot(); ?>
