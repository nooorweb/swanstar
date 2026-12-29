<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();
?>

<h1 class="mb-4">Password Centre</h1>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-key"></i> User Passwords</h5>
        <button class="btn btn-light btn-sm" id="refreshUsers">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
    <div class="card-body">
        <div class="row mb-3">
            <div class="col-md-6">
                <input type="text" class="form-control" id="userSearch" placeholder="Search by ID, name, username, email, phone...">
            </div>
            <div class="col-md-6 text-md-end mt-2 mt-md-0">
                <span id="apiStatus" class="badge bg-secondary">Checking...</span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th>Visible Password</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="usersTableBody">
                    <tr>
                        <td colspan="7" class="text-center">
                            <div class="spinner-border text-primary" role="status"></div>
                            <p class="mt-2">Loading users...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-between align-items-center mt-3">
            <div class="text-muted" id="paginationInfo">Showing 0 to 0 of 0 entries</div>
            <nav><ul class="pagination mb-0" id="pagination"></ul></nav>
        </div>
    </div>
</div>

<div class="modal fade" id="passwordModal" tabindex="-1" aria-labelledby="passwordModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="passwordModalLabel">
                    <i class="mdi mdi-key me-2"></i>Set User Password
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="passwordUserInfo" class="mb-3 p-3 bg-light rounded"></div>

                <div class="mb-3">
                    <label class="form-label"><strong>Current Admin Visible Password</strong></label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="currentVisiblePassword" readonly>
                        <button class="btn btn-outline-secondary" type="button" id="copyVisiblePasswordBtn">
                            <i class="mdi mdi-content-copy"></i>
                        </button>
                    </div>
                    <div class="form-text" id="passwordHelpText"></div>
                </div>

                <form id="passwordForm">
                    <input type="hidden" id="passwordUserId" name="user_id">
                    <div class="mb-3">
                        <label class="form-label"><strong>New Password</strong></label>
                        <input type="text" class="form-control" id="newUserPassword" minlength="6" placeholder="Enter new password">
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><strong>Confirm Password</strong></label>
                        <input type="text" class="form-control" id="confirmUserPassword" minlength="6" placeholder="Confirm new password">
                    </div>
                </form>

                <div id="passwordResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="setPasswordBtn">
                    <i class="mdi mdi-content-save"></i> Set Password
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const API_CONFIG = {
    BASE_URL: 'https://swanstarvoice.online',
    AUTH_TOKEN: '<CHANGE_ME>',
    ENDPOINTS: {
        GET_ALL_USERS: '/get_all_users.php',
        USER_PASSWORD: '/admin_user_password.php'
    }
};

let allUsers = [];
let filteredUsers = [];
let currentPage = 1;
const itemsPerPage = 20;

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function userLabel(user) {
    return user.name || user.username || user.email || `User ${user.id}`;
}

function loadUsers() {
    document.getElementById('apiStatus').className = 'badge bg-warning';
    document.getElementById('apiStatus').textContent = 'Loading...';
    document.getElementById('usersTableBody').innerHTML = `
        <tr><td colspan="7" class="text-center">
            <div class="spinner-border text-primary" role="status"></div>
            <p class="mt-2">Loading users...</p>
        </td></tr>`;

    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS}`, {
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }
    })
        .then(response => response.json())
        .then(data => {
            if (data.status !== 'success') {
                throw new Error(data.message || 'Failed to fetch users');
            }
            allUsers = data.users || [];
            applySearch();
            document.getElementById('apiStatus').className = 'badge bg-success';
            document.getElementById('apiStatus').textContent = 'Connected';
        })
        .catch(error => {
            document.getElementById('apiStatus').className = 'badge bg-danger';
            document.getElementById('apiStatus').textContent = 'Failed';
            document.getElementById('usersTableBody').innerHTML = `
                <tr><td colspan="7" class="text-center text-danger">${escapeHtml(error.message)}</td></tr>`;
        });
}

function applySearch() {
    const q = document.getElementById('userSearch').value.trim().toLowerCase();
    filteredUsers = !q ? allUsers : allUsers.filter(user => {
        return [user.id, user.old_user_id, user.name, user.username, user.email, user.phone, user.country]
            .some(value => String(value ?? '').toLowerCase().includes(q));
    });
    currentPage = 1;
    displayUsers();
}

function displayUsers() {
    const tbody = document.getElementById('usersTableBody');
    if (!filteredUsers.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted">No users found.</td></tr>';
        updatePagination();
        return;
    }

    const start = (currentPage - 1) * itemsPerPage;
    const pageUsers = filteredUsers.slice(start, start + itemsPerPage);
    tbody.innerHTML = pageUsers.map(user => {
        const visiblePassword = user.admin_visible_password || '';
        const hasPassword = user.has_password == 1;
        return `
            <tr>
                <td><strong>${user.id}</strong>${user.old_user_id ? `<br><small class="text-muted">Old: ${user.old_user_id}</small>` : ''}</td>
                <td>${escapeHtml(userLabel(user))}</td>
                <td>${escapeHtml(user.email || 'N/A')}</td>
                <td>${escapeHtml(user.phone || 'N/A')}</td>
                <td>${hasPassword ? '<span class="badge bg-success">Set</span>' : '<span class="badge bg-secondary">Not Set</span>'}</td>
                <td>${visiblePassword ? `<code>${escapeHtml(visiblePassword)}</code>` : (hasPassword ? '<small class="text-muted">Hidden hash</small>' : '-')}</td>
                <td>
                    <button class="btn btn-sm btn-primary" onclick="openPasswordModal(${user.id})">
                        <i class="mdi mdi-key"></i> Set / View
                    </button>
                </td>
            </tr>`;
    }).join('');
    updatePagination();
}

function updatePagination() {
    const totalPages = Math.ceil(filteredUsers.length / itemsPerPage);
    const start = filteredUsers.length ? ((currentPage - 1) * itemsPerPage) + 1 : 0;
    const end = Math.min(currentPage * itemsPerPage, filteredUsers.length);
    document.getElementById('paginationInfo').textContent = `Showing ${start} to ${end} of ${filteredUsers.length} entries`;

    const pagination = document.getElementById('pagination');
    if (totalPages <= 1) {
        pagination.innerHTML = '';
        return;
    }

    let html = '';
    html += `<li class="page-item ${currentPage === 1 ? 'disabled' : ''}"><a class="page-link" href="#" onclick="changePage(${currentPage - 1});return false;">&lt;</a></li>`;
    for (let i = 1; i <= totalPages; i++) {
        if (i === 1 || i === totalPages || Math.abs(i - currentPage) <= 2) {
            html += `<li class="page-item ${currentPage === i ? 'active' : ''}"><a class="page-link" href="#" onclick="changePage(${i});return false;">${i}</a></li>`;
        } else if (Math.abs(i - currentPage) === 3) {
            html += '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
    }
    html += `<li class="page-item ${currentPage === totalPages ? 'disabled' : ''}"><a class="page-link" href="#" onclick="changePage(${currentPage + 1});return false;">&gt;</a></li>`;
    pagination.innerHTML = html;
}

function changePage(page) {
    const totalPages = Math.ceil(filteredUsers.length / itemsPerPage);
    if (page < 1 || page > totalPages) return;
    currentPage = page;
    displayUsers();
}

function openPasswordModal(userId) {
    const user = allUsers.find(row => row.id == userId) || { id: userId };
    document.getElementById('passwordModalLabel').textContent = `Password: ${userLabel(user)}`;
    document.getElementById('passwordUserInfo').innerHTML = `
        <strong>User:</strong> ${escapeHtml(userLabel(user))}<br>
        <strong>User ID:</strong> ${userId}<br>
        <strong>Email:</strong> ${escapeHtml(user.email || 'N/A')}`;
    document.getElementById('passwordUserId').value = userId;
    document.getElementById('newUserPassword').value = '';
    document.getElementById('confirmUserPassword').value = '';
    document.getElementById('currentVisiblePassword').value = 'Loading...';
    document.getElementById('passwordResult').style.display = 'none';

    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.USER_PASSWORD}?action=get&user_id=${userId}`, {
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }
    })
        .then(response => response.json())
        .then(data => {
            if (data.status !== 'success') throw new Error(data.message || 'Failed to load password');
            const info = data.data || {};
            const visible = info.admin_visible_password || '';
            const hasPassword = info.has_password == 1 || info.has_password === true;
            document.getElementById('currentVisiblePassword').value = visible || (hasPassword ? 'Password set, not visible' : 'No password set');
            document.getElementById('passwordHelpText').textContent = visible
                ? 'This password was created/reset from Password Centre and can be shown here.'
                : (hasPassword ? 'Password exists but only as secure hash. Set a new password to make it visible here.' : 'No password is set. Create one below.');
        })
        .catch(error => showPasswordResult('error', error.message || 'Failed to load password'));

    new bootstrap.Modal(document.getElementById('passwordModal')).show();
}

function setUserPassword() {
    const userId = document.getElementById('passwordUserId').value;
    const password = document.getElementById('newUserPassword').value;
    const confirmPassword = document.getElementById('confirmUserPassword').value;
    if (!userId || !password || !confirmPassword) return showPasswordResult('error', 'Password and confirm password are required');
    if (password !== confirmPassword) return showPasswordResult('error', 'Password and confirm password do not match');
    if (password.length < 6) return showPasswordResult('error', 'Password must be at least 6 characters');

    const btn = document.getElementById('setPasswordBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Saving...';

    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.USER_PASSWORD}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            action: 'set',
            user_id: parseInt(userId),
            password,
            confirm_password: confirmPassword
        })
    })
        .then(response => response.json())
        .then(data => {
            if (data.status !== 'success') throw new Error(data.message || 'Failed to set password');
            const visible = data.data?.admin_visible_password || password;
            document.getElementById('currentVisiblePassword').value = visible;
            document.getElementById('passwordHelpText').textContent = 'This password was created/reset from Password Centre and can be shown here.';
            document.getElementById('newUserPassword').value = '';
            document.getElementById('confirmUserPassword').value = '';

            [allUsers, filteredUsers].forEach(list => {
                const row = list.find(user => user.id == userId);
                if (row) {
                    row.has_password = 1;
                    row.admin_visible_password = visible;
                }
            });
            displayUsers();
            showPasswordResult('success', data.message || 'Password set successfully');
        })
        .catch(error => showPasswordResult('error', error.message || 'Failed to set password'))
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="mdi mdi-content-save"></i> Set Password';
        });
}

function showPasswordResult(type, message) {
    const result = document.getElementById('passwordResult');
    result.style.display = 'block';
    result.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
    result.innerHTML = escapeHtml(message);
}

document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('refreshUsers').addEventListener('click', loadUsers);
    document.getElementById('userSearch').addEventListener('input', applySearch);
    document.getElementById('setPasswordBtn').addEventListener('click', setUserPassword);
    document.getElementById('copyVisiblePasswordBtn').addEventListener('click', () => {
        const value = document.getElementById('currentVisiblePassword').value;
        if (value) navigator.clipboard?.writeText(value);
    });
    loadUsers();
});
</script>

<style>
    .table td {
        vertical-align: middle;
        white-space: nowrap;
    }
    .table-responsive {
        border-radius: 0.375rem;
        overflow-x: auto;
    }
    code {
        color: #0d6efd;
        background: #eef4ff;
        border-radius: 4px;
        padding: 2px 6px;
    }
</style>

<?php
foot();
?>
