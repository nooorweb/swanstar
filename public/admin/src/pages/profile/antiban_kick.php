<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!admin_is_super_admin()) {
    echo '<div class="alert alert-danger m-4">You do not have permission to access Antiban.</div>';
    foot();
    exit;
}

head();
$adminId = (int) ($_SESSION['user_id'] ?? 1);
?>

<style>
    .badge-protected { background: #198754; }
    .table-actions .btn { margin-right: 4px; margin-bottom: 4px; }
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="mb-1"><i class="mdi mdi-shield-account me-2"></i>Antiban</h3>
        <p class="text-muted mb-0">Protect users from room kicks, room bans, and staff account bans. Only the main web admin can change Anti-Ban.</p>
    </div>
    <button class="btn btn-primary" id="refreshBtn"><i class="mdi mdi-refresh"></i> Refresh</button>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Filter</label>
                <select class="form-select" id="protectionFilter">
                    <option value="all">All users</option>
                    <option value="protected">Anti-Ban active</option>
                    <option value="unprotected">Anti-Ban inactive</option>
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
                        <th>Anti-Ban status</th>
                        <th>Protected Since</th>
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
const API_URL = window.location.origin + '/admin_antiban_kick.php';
let offset = 0;
const limit = 50;
let currentSearch = '';
let currentProtectionFilter = 'all';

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

function renderRows(rows) {
    const body = document.getElementById('usersBody');
    if (!rows.length) {
        body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">No users found.</td></tr>';
        return;
    }

    body.innerHTML = rows.map(row => {
        const protectedFlag = Number(row.anti_ban) === 1;
        return `
            <tr class="${protectedFlag ? 'table-success' : ''}">
                <td>
                    <strong>${escapeHtml(row.name || row.username || 'User')}</strong><br>
                    <small class="text-muted">ID: ${row.user_id} · @${escapeHtml(row.username || '')}</small>
                    ${row.email ? `<br><small class="text-muted">${escapeHtml(row.email)}</small>` : ''}
                </td>
                <td>${protectedFlag
                    ? '<span class="badge badge-protected">Active</span>'
                    : '<span class="badge bg-light text-dark">Inactive</span>'}</td>
                <td><small>${protectedFlag ? escapeHtml(row.anti_ban_set_at || 'Not recorded') : '—'}</small></td>
                <td class="table-actions">
                    ${protectedFlag
                        ? `<button class="btn btn-sm btn-outline-warning" onclick="setProtection(${row.user_id}, 0)">Remove Antiban</button>`
                        : `<button class="btn btn-sm btn-success" onclick="setProtection(${row.user_id}, 1)"><i class="mdi mdi-shield-check"></i> Enable Antiban</button>`}
                </td>
            </tr>
        `;
    }).join('');
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, ch => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[ch]);
}

function loadUsers() {
    document.getElementById('usersBody').innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">Loading...</td></tr>';
    postAction('get_all_users', {
        search: currentSearch,
        limit,
        offset,
        protection_filter: currentProtectionFilter,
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

function setProtection(userId, protectedFlag) {
    const label = protectedFlag
        ? 'enable antiban for this user (room owners cannot kick or ban them in ANY room)'
        : 'remove antiban protection from this user';
    if (!confirm(`Are you sure you want to ${label}?`)) return;
    postAction(protectedFlag ? 'set_anti_ban' : 'remove_anti_ban', { target_user_id: userId })
        .then(res => {
            alert(res.message || (res.status === 'success' ? 'Updated' : 'Failed'));
            if (res.status === 'success') loadUsers();
        });
}

document.getElementById('refreshBtn').addEventListener('click', loadUsers);
document.getElementById('searchBtn').addEventListener('click', () => {
    currentSearch = document.getElementById('searchInput').value.trim();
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
document.getElementById('protectionFilter').addEventListener('change', () => {
    currentProtectionFilter = document.getElementById('protectionFilter').value;
    offset = 0;
    loadUsers();
});
document.getElementById('searchInput').addEventListener('keydown', e => {
    if (e.key === 'Enter') document.getElementById('searchBtn').click();
});

loadUsers();
</script>

<?php foot(); ?>
