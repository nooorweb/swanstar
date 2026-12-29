<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();
?>

<h1 class="mb-4">IP / Device Ban Management</h1>

<!-- Stats Cards -->
<div class="row mb-4" id="statsRow">
    <div class="col-md-3 grid-margin stretch-card">
        <div class="card bg-primary text-white">
            <div class="card-body">
                <h6 class="card-title text-white">Total Active Bans</h6>
                <h2 class="mb-0" id="statTotalBans">-</h2>
            </div>
        </div>
    </div>
    <div class="col-md-3 grid-margin stretch-card">
        <div class="card bg-warning text-dark">
            <div class="card-body">
                <h6 class="card-title text-dark">IP Bans</h6>
                <h2 class="mb-0" id="statIpBans">-</h2>
            </div>
        </div>
    </div>
    <div class="col-md-3 grid-margin stretch-card">
        <div class="card bg-info text-white">
            <div class="card-body">
                <h6 class="card-title text-white">Device Bans</h6>
                <h2 class="mb-0" id="statDeviceBans">-</h2>
            </div>
        </div>
    </div>
    <div class="col-md-3 grid-margin stretch-card">
        <div class="card bg-danger text-white">
            <div class="card-body">
                <h6 class="card-title text-white">Permanent Bans</h6>
                <h2 class="mb-0" id="statPermanentBans">-</h2>
            </div>
        </div>
    </div>
</div>

<!-- Add Ban Card -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-ban me-2"></i>Add New IP / Device Ban</h5>
    </div>
    <div class="card-body">
        <form id="addBanForm" class="row g-3">
            <div class="col-md-3">
                <label class="form-label"><strong>Ban Type</strong></label>
                <select class="form-control" id="banType" name="ban_type" required>
                    <option value="device">Device ID (recommended)</option>
                    <option value="ip">IP Address</option>
                    <option value="mac">MAC Address (legacy)</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label"><strong>Value</strong></label>
                <input type="text" class="form-control" id="banValue" name="ban_value"
                       placeholder="device_id from app" required>
                <div class="form-text" id="banValueHint">Stable device_id (Android SSAID / iOS IDFV)</div>
            </div>
            <div class="col-md-2">
                <label class="form-label"><strong>Duration</strong></label>
                <select class="form-control" id="banDuration" name="ban_duration">
                    <option value="1day">1 Day</option>
                    <option value="3days">3 Days</option>
                    <option value="7days">7 Days</option>
                    <option value="1month">1 Month</option>
                    <option value="permanent" selected>Permanent</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label"><strong>Reason</strong></label>
                <input type="text" class="form-control" id="banReason" name="ban_reason"
                       placeholder="Reason for ban">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-danger w-100" id="addBanBtn">
                    <i class="fas fa-ban me-1"></i> Ban Now
                </button>
            </div>
        </form>
        <div id="addBanResult" class="mt-3" style="display:none;"></div>
    </div>
</div>

<!-- Check IP/Device Card -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-search me-2"></i>Check IP / Device Status</h5>
    </div>
    <div class="card-body">
        <form id="checkForm" class="row g-3">
            <div class="col-md-3">
                <label class="form-label"><strong>IP Address</strong></label>
                <input type="text" class="form-control" id="checkIp" name="ip_address" placeholder="192.168.1.100">
            </div>
            <div class="col-md-4">
                <label class="form-label"><strong>Device ID</strong></label>
                <input type="text" class="form-control" id="checkDevice" name="device_id" placeholder="SSAID / IDFV">
            </div>
            <div class="col-md-3">
                <label class="form-label"><strong>MAC (legacy)</strong></label>
                <input type="text" class="form-control" id="checkMac" name="mac_address" placeholder="aa:bb:cc:dd:ee:ff">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-info w-100 text-white">
                    <i class="fas fa-search me-1"></i> Check
                </button>
            </div>
        </form>
        <div id="checkResult" class="mt-3" style="display:none;"></div>
    </div>
</div>

<!-- Active Bans Table -->
<div class="card shadow-sm">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Active Bans</h5>
        <div>
            <select class="form-select form-select-sm d-inline-block w-auto me-2" id="filterType">
                <option value="">All Types</option>
                <option value="device">Device Only</option>
                <option value="ip">IP Only</option>
                <option value="mac">MAC Only</option>
            </select>
            <button class="btn btn-light btn-sm" id="refreshBans">
                <i class="fas fa-sync-alt"></i> Refresh
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover" id="bansTable">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Type</th>
                        <th>Value</th>
                        <th>Reason</th>
                        <th>Banned By</th>
                        <th>Banned At</th>
                        <th>Expires</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="bansTableBody">
                    <tr>
                        <td colspan="9" class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading bans...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Users IP/MAC Table -->
<div class="card shadow-sm mt-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-users me-2"></i>Users — Latest Login IP / Device</h5>
        <div>
            <input type="text" class="form-control form-control-sm d-inline-block" id="userSearch"
                   placeholder="Search user, IP, or device_id..." style="width: 250px;">
            <div class="form-check form-check-inline ms-2 mb-0">
                <input class="form-check-input" type="checkbox" id="onlyBanned">
                <label class="form-check-label text-white" for="onlyBanned">Banned IP/Device only</label>
            </div>
            <button class="btn btn-light btn-sm ms-2" id="refreshUsers">
                <i class="fas fa-sync-alt"></i> Refresh
            </button>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-striped table-hover mb-0" id="usersIpTable">
                <thead class="table-dark">
                    <tr>
                        <th>User ID</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Country</th>
                        <th>Device</th>
                        <th>Device ID</th>
                        <th>IP Address</th>
                        <th>MAC</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="usersIpTableBody">
                    <tr>
                        <td colspan="10" class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading users...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Remove Ban Confirmation Modal -->
<div class="modal fade" id="removeBanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Remove Ban</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to remove this ban?</p>
                <div id="removeBanInfo" class="p-3 bg-light rounded mb-3"></div>
                <input type="hidden" id="removeBanId">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="confirmRemoveBan">
                    <i class="fas fa-check me-1"></i> Remove Ban
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// API endpoint for IP/MAC ban operations
(function () {
    const cfg = window.ADMIN_APP_CONFIG || {};
    let base = (cfg.apiBaseUrl || window.location.origin || '').replace(/\/$/, '');
    const host = (window.location.hostname || '').toLowerCase();
    // Admin sometimes opens on swanstarvoice.online; APIs live on swanstarvoice.online.
    if (host.includes('sukoonstarlive') || !base) {
        base = 'https://swanstarvoice.online';
    }
    window.IP_BAN_API_URL = base + '/admin_ban_ip.php';
})();
const API_URL = window.IP_BAN_API_URL;
const API_TOKEN = '<?php echo $API_TOKEN; ?>';

// ─── Helper: API call ────────────────────────────────────
async function apiCall(action, data = {}) {
    try {
        const response = await fetch(API_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': 'Bearer ' + API_TOKEN
            },
            body: JSON.stringify({ action, ...data })
        });
        const text = await response.text();
        try {
            return JSON.parse(text);
        } catch (parseError) {
            console.error('API non-JSON response', API_URL, response.status, text.slice(0, 180));
            return {
                status: 'error',
                message: 'Server error while loading data (HTTP ' + response.status + '). Please hard-refresh and retry.'
            };
        }
    } catch (error) {
        console.error('API Error:', error);
        return { status: 'error', message: 'Network error: ' + error.message };
    }
}

// ─── Load stats ──────────────────────────────────────────
async function loadStats() {
    const result = await apiCall('list', { limit: 1000 });
    if (result.status === 'success') {
        const bans = result.data.bans;
        document.getElementById('statTotalBans').textContent = bans.length;
        document.getElementById('statIpBans').textContent = bans.filter(b => b.ban_type === 'ip').length;
        document.getElementById('statDeviceBans').textContent = bans.filter(b => b.ban_type === 'device').length;
        document.getElementById('statPermanentBans').textContent = bans.filter(b => !b.ban_expires_at).length;
    }
}

// ─── Load bans table ─────────────────────────────────────
async function loadBans() {
    const filterType = document.getElementById('filterType').value;
    const params = { limit: 200 };
    if (filterType) params.ban_type = filterType;

    const result = await apiCall('list', params);
    const tbody = document.getElementById('bansTableBody');

    if (result.status !== 'success') {
        tbody.innerHTML = `<tr><td colspan="9" class="text-center text-danger">Failed to load bans: ${result.message}</td></tr>`;
        return;
    }

    const bans = result.data.bans;
    if (bans.length === 0) {
        tbody.innerHTML = `<tr><td colspan="9" class="text-center text-muted">
            <i class="fas fa-check-circle text-success"></i> No active bans found.
        </td></tr>`;
        return;
    }

    let html = '';
    bans.forEach(ban => {
        const typeBadge = ban.ban_type === 'ip'
            ? '<span class="badge bg-primary">IP</span>'
            : (ban.ban_type === 'device'
                ? '<span class="badge bg-dark">DEVICE</span>'
                : '<span class="badge bg-info">MAC</span>');

        const now = new Date();
        const expiresAt = ban.ban_expires_at ? new Date(ban.ban_expires_at) : null;
        const isExpired = expiresAt && expiresAt < now;

        let statusBadge;
        if (isExpired) {
            statusBadge = '<span class="badge bg-secondary">Expired</span>';
        } else if (!ban.ban_expires_at) {
            statusBadge = '<span class="badge bg-danger">Active (Permanent)</span>';
        } else {
            const daysLeft = Math.ceil((expiresAt - now) / (1000 * 60 * 60 * 24));
            statusBadge = `<span class="badge bg-warning text-dark">Active (${daysLeft}d left)</span>`;
        }

        const expiresText = ban.ban_expires_at
            ? new Date(ban.ban_expires_at).toLocaleDateString()
            : '<span class="text-danger fw-bold">Never</span>';

        const bannedBy = ban.banned_by_name || (ban.banned_by ? 'Admin #' + ban.banned_by : 'System');
        const bannedAt = new Date(ban.banned_at).toLocaleDateString();

        html += `
            <tr>
                <td>#${ban.id}</td>
                <td>${typeBadge}</td>
                <td><code>${escapeHtml(ban.ban_value)}</code></td>
                <td>${escapeHtml(ban.ban_reason || '-')}</td>
                <td>${escapeHtml(bannedBy)}</td>
                <td>${bannedAt}</td>
                <td>${expiresText}</td>
                <td>${statusBadge}</td>
                <td>
                    <button class="btn btn-sm btn-success" onclick="showRemoveModal(${ban.id}, '${escapeHtml(ban.ban_type)}', '${escapeHtml(ban.ban_value)}')" title="Remove Ban">
                        <i class="fas fa-check"></i> Remove
                    </button>
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

// ─── Add Ban ─────────────────────────────────────────────
document.getElementById('addBanForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('addBanBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Banning...';

    const result = await apiCall('add', {
        ban_type: document.getElementById('banType').value,
        ban_value: document.getElementById('banValue').value.trim(),
        ban_duration: document.getElementById('banDuration').value,
        ban_reason: document.getElementById('banReason').value.trim(),
        admin_id: <?php echo $_SESSION['user_id'] ?? 1; ?>
    });

    const resultDiv = document.getElementById('addBanResult');
    resultDiv.style.display = 'block';

    if (result.status === 'success') {
        resultDiv.innerHTML = `<div class="alert alert-success">
            <i class="fas fa-check-circle me-2"></i> ${result.message}
        </div>`;
        document.getElementById('banValue').value = '';
        document.getElementById('banReason').value = '';
        loadBans();
        loadStats();
    } else {
        resultDiv.innerHTML = `<div class="alert alert-danger">
            <i class="fas fa-exclamation-circle me-2"></i> ${result.message}
        </div>`;
    }

    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-ban me-1"></i> Ban Now';

    setTimeout(() => { resultDiv.style.display = 'none'; }, 5000);
});

// ─── Check IP/MAC ────────────────────────────────────────
document.getElementById('checkForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    const ip = document.getElementById('checkIp').value.trim();
    const mac = document.getElementById('checkMac').value.trim();
    const deviceId = document.getElementById('checkDevice').value.trim();

    if (!ip && !mac && !deviceId) {
        alert('Please enter at least an IP, Device ID, or MAC to check.');
        return;
    }

    const result = await apiCall('check', {
        ip_address: ip,
        mac_address: mac,
        device_id: deviceId
    });

    const resultDiv = document.getElementById('checkResult');
    resultDiv.style.display = 'block';

    if (result.status === 'success') {
        if (result.data.is_banned) {
            let banHtml = result.data.bans.map(b => `
                <tr>
                    <td><span class="badge ${b.ban_type === 'ip' ? 'bg-primary' : (b.ban_type === 'device' ? 'bg-dark' : 'bg-info')}">${b.ban_type.toUpperCase()}</span></td>
                    <td><code>${escapeHtml(b.ban_value)}</code></td>
                    <td>${escapeHtml(b.ban_reason || '-')}</td>
                    <td>${b.ban_expires_at ? new Date(b.ban_expires_at).toLocaleDateString() : 'Never'}</td>
                </tr>
            `).join('');

            resultDiv.innerHTML = `
                <div class="alert alert-danger">
                    <h6><i class="fas fa-ban me-2"></i>BLOCKED — Active Bans Found</h6>
                    <table class="table table-sm table-bordered mt-2 mb-0">
                        <thead><tr><th>Type</th><th>Value</th><th>Reason</th><th>Expires</th></tr></thead>
                        <tbody>${banHtml}</tbody>
                    </table>
                </div>`;
        } else {
            resultDiv.innerHTML = `<div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i>
                <strong>Clean</strong> — No active bans found for the provided IP/Device/MAC.
            </div>`;
        }
    } else {
        resultDiv.innerHTML = `<div class="alert alert-warning">${result.message}</div>`;
    }

    setTimeout(() => { resultDiv.style.display = 'none'; }, 10000);
});

// ─── Remove Ban ──────────────────────────────────────────
function showRemoveModal(banId, banType, banValue) {
    document.getElementById('removeBanId').value = banId;
    document.getElementById('removeBanInfo').innerHTML = `
        <strong>Type:</strong> <span class="badge ${banType === 'ip' ? 'bg-primary' : (banType === 'device' ? 'bg-dark' : 'bg-info')}">${banType.toUpperCase()}</span><br>
        <strong>Value:</strong> <code>${escapeHtml(banValue)}</code>
    `;
    new bootstrap.Modal(document.getElementById('removeBanModal')).show();
}

document.getElementById('confirmRemoveBan').addEventListener('click', async function() {
    const banId = document.getElementById('removeBanId').value;
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Removing...';

    const result = await apiCall('remove', { ban_id: parseInt(banId) });

    if (result.status === 'success') {
        bootstrap.Modal.getInstance(document.getElementById('removeBanModal')).hide();
        loadBans();
        loadStats();
        // Show success toast-like message
        const alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-success alert-dismissible fade show position-fixed';
        alertDiv.style.cssText = 'top: 20px; right: 20px; z-index: 9999;';
        alertDiv.innerHTML = `
            <i class="fas fa-check-circle me-2"></i> ${result.message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        document.body.appendChild(alertDiv);
        setTimeout(() => alertDiv.remove(), 4000);
    } else {
        alert('Failed to remove ban: ' + result.message);
    }

    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-check me-1"></i> Remove Ban';
});

// ─── Filters & Refresh ───────────────────────────────────
document.getElementById('filterType').addEventListener('change', loadBans);
document.getElementById('refreshBans').addEventListener('click', () => {
    loadBans();
    loadStats();
});

// Ban type change — update placeholder and hint
document.getElementById('banType').addEventListener('change', function() {
    const hint = document.getElementById('banValueHint');
    const input = document.getElementById('banValue');
    if (this.value === 'ip') {
        input.placeholder = 'e.g. 192.168.1.100';
        hint.textContent = 'Enter a valid IPv4 or IPv6 address';
    } else if (this.value === 'device') {
        input.placeholder = 'device_id from app login';
        hint.textContent = 'Stable device_id (Android SSAID / iOS IDFV) — not MAC';
    } else {
        input.placeholder = 'e.g. aa:bb:cc:dd:ee:ff';
        hint.textContent = 'Legacy MAC only (usually empty on modern phones)';
    }
});

// ─── Users IP/MAC Table ──────────────────────────────────
async function loadUsersIp() {
    const search = document.getElementById('userSearch').value.trim();
    const onlyBanned = document.getElementById('onlyBanned').checked;
    const tbody = document.getElementById('usersIpTableBody');

    const params = { limit: 200 };
    if (search) params.search = search;
    if (onlyBanned) params.only_banned_ip = '1';

    const result = await apiCall('user_ips', params);

    if (result.status !== 'success') {
        tbody.innerHTML = `<tr><td colspan="11" class="text-center text-danger">Failed: ${result.message}</td></tr>`;
        return;
    }

    const users = result.data.users;
    if (users.length === 0) {
        tbody.innerHTML = `<tr><td colspan="11" class="text-center text-muted">
            <i class="fas fa-info-circle"></i> No users found.
        </td></tr>`;
        return;
    }

    let html = '';
    users.forEach(user => {
        const accountBadge = user.account_banned == 1
            ? ' <span class="badge bg-warning text-dark">Banned</span>'
            : '';

        const lastLogin = user.last_login
            ? new Date(user.last_login).toLocaleString()
            : '<span class="text-muted">Never</span>';

        // IP cell
        let ipCell;
        if (!user.ip_address) {
            ipCell = '<span class="text-muted">—</span>';
        } else if (user.ip_banned) {
            ipCell = `
                <code class="text-danger">${escapeHtml(user.ip_address)}</code>
                <span class="badge bg-danger ms-1">Banned</span>
                <br><button class="btn btn-success btn-sm mt-1" onclick="quickToggleBan('remove','ip','${escapeHtml(user.ip_address)}')">
                    <i class="fas fa-unlock"></i> Unban IP
                </button>`;
        } else {
            ipCell = `
                <code>${escapeHtml(user.ip_address)}</code>
                <span class="badge bg-success ms-1">Clean</span>
                <br><button class="btn btn-outline-danger btn-sm mt-1" onclick="quickToggleBan('add','ip','${escapeHtml(user.ip_address)}','${user.user_id}')">
                    <i class="fas fa-ban"></i> Ban IP
                </button>`;
        }

        // Device ID cell
        let deviceCell;
        if (!user.device_id) {
            deviceCell = '<span class="text-muted">—</span><br><small class="text-muted">App must send device_id</small>';
        } else if (user.device_banned) {
            deviceCell = `
                <code class="text-danger" style="word-break:break-all;">${escapeHtml(user.device_id)}</code>
                <span class="badge bg-danger ms-1">Banned</span>
                ${user.device_platform ? `<br><small>${escapeHtml(user.device_platform)}</small>` : ''}
                <br><button class="btn btn-success btn-sm mt-1" onclick="quickToggleBan('remove','device','${escapeHtml(user.device_id)}')">
                    <i class="fas fa-unlock"></i> Unban Device
                </button>`;
        } else {
            deviceCell = `
                <code style="word-break:break-all;">${escapeHtml(user.device_id)}</code>
                <span class="badge bg-success ms-1">Clean</span>
                ${user.device_platform ? `<br><small>${escapeHtml(user.device_platform)}</small>` : ''}
                <br><button class="btn btn-outline-dark btn-sm mt-1" onclick="quickToggleBan('add','device','${escapeHtml(user.device_id)}','${user.user_id}')">
                    <i class="fas fa-ban"></i> Ban Device
                </button>`;
        }

        // MAC cell
        let macCell;
        if (!user.mac_address) {
            macCell = '<span class="text-muted">—</span>';
        } else if (user.mac_banned) {
            macCell = `
                <code class="text-danger">${escapeHtml(user.mac_address)}</code>
                <span class="badge bg-danger ms-1">Banned</span>
                <br><button class="btn btn-success btn-sm mt-1" onclick="quickToggleBan('remove','mac','${escapeHtml(user.mac_address)}')">
                    <i class="fas fa-unlock"></i> Unban MAC
                </button>`;
        } else {
            macCell = `
                <code>${escapeHtml(user.mac_address)}</code>
                <span class="badge bg-success ms-1">Clean</span>
                <br><button class="btn btn-outline-warning btn-sm mt-1" onclick="quickToggleBan('add','mac','${escapeHtml(user.mac_address)}','${user.user_id}')">
                    <i class="fas fa-ban"></i> Ban MAC
                </button>`;
        }

        // Combined status
        let combinedStatus;
        if (!user.ip_address && !user.mac_address && !user.device_id) {
            combinedStatus = '<span class="badge bg-secondary">No data</span>';
        } else if (user.ip_banned || user.mac_banned || user.device_banned) {
            combinedStatus = '<span class="badge bg-danger">Blocked</span>';
        } else {
            combinedStatus = '<span class="badge bg-success">All Clean</span>';
        }

        const isBlocked = user.ip_banned || user.mac_banned || user.device_banned;
        const rowStyle = isBlocked ? 'style="background-color: #fff5f5;"' : '';

        html += `
            <tr ${rowStyle}>
                <td><strong>#${user.user_id}</strong>${accountBadge}</td>
                <td>${escapeHtml(user.username || '-')}</td>
                <td>${escapeHtml(user.email || '-')}</td>
                <td>${escapeHtml(user.country || '-')}</td>
                <td><small>${escapeHtml(user.device_name || '—')}</small></td>
                <td>${deviceCell}</td>
                <td>${ipCell}</td>
                <td>${macCell}</td>
                <td>${combinedStatus}</td>
                <td><small>${lastLogin}</small></td>
                <td>
                    ${user.device_id ? (user.device_banned
                        ? `<button class="btn btn-success btn-sm" onclick="quickToggleBan('remove','device','${escapeHtml(user.device_id)}')" title="Unban Device"><i class="fas fa-unlock"></i></button>
                           <button class="btn btn-outline-success btn-sm ms-1" onclick="unbanAllDevicesForUser(${user.user_id})" title="Clear ALL device bans for this user"><i class="fas fa-broom"></i></button>`
                        : `<button class="btn btn-dark btn-sm" onclick="quickToggleBan('add','device','${escapeHtml(user.device_id)}','${user.user_id}')" title="Ban Device"><i class="fas fa-mobile-alt"></i></button>`
                    ) : `<button class="btn btn-outline-success btn-sm" onclick="unbanAllDevicesForUser(${user.user_id})" title="Clear ALL device bans for this user"><i class="fas fa-broom"></i></button>`}
                    ${user.ip_address ? (user.ip_banned
                        ? `<button class="btn btn-success btn-sm ms-1" onclick="quickToggleBan('remove','ip','${escapeHtml(user.ip_address)}')"><i class="fas fa-unlock"></i></button>`
                        : `<button class="btn btn-danger btn-sm ms-1" onclick="quickToggleBan('add','ip','${escapeHtml(user.ip_address)}','${user.user_id}')"><i class="fas fa-ban"></i></button>`
                    ) : ''}
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

// Quick one-click ban/unban toggle from the users table
async function unbanAllDevicesForUser(userId) {
    if (!confirm(`Clear ALL device bans linked to user #${userId}?\n\nThis also clears API ban cache so check_ban updates immediately.`)) return;
    const result = await apiCall('unban_user_devices', { user_id: userId });
    if (result.status === 'success') {
        showToast('success', result.message || 'Device bans cleared');
    } else {
        showToast('error', result.message || 'Failed to clear device bans');
    }
    loadUsersIp();
    loadBans();
    loadStats();
}

async function quickToggleBan(action, type, value, userId) {
    if (action === 'add') {
        if (!confirm(`Ban this ${type.toUpperCase()}?\n\n${value}\n\nThis blocks login/register from this ${type}.`)) return;

        const reason = prompt(`Reason for banning this ${type.toUpperCase()}:`, userId ? `User #${userId}` : '');
        if (reason === null) return;

        const result = await apiCall('add', {
            ban_type: type,
            ban_value: value,
            ban_duration: 'permanent',
            ban_reason: reason || 'Quick ban from user list',
            admin_id: <?php echo $_SESSION['user_id'] ?? 1; ?>
        });

        if (result.status === 'success') {
            showToast('success', result.message);
        } else {
            showToast('error', result.message);
        }
    } else if (action === 'remove') {
        if (!confirm(`Remove ${type.toUpperCase()} ban?\n\n${value}\n\nUsers with this ${type.toUpperCase()} will be able to login again.`)) return;

        const removeResult = await apiCall('remove', { ban_type: type, ban_value: value });
        if (removeResult.status === 'success') {
            showToast('success', 'Ban removed successfully');
        } else {
            showToast('error', removeResult.message || 'Ban not found in active list.');
        }
    }
    loadUsersIp();
    loadBans();
    loadStats();
}

// Toast notification
function showToast(type, message) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type === 'success' ? 'success' : 'danger'} alert-dismissible fade show position-fixed`;
    alertDiv.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
    alertDiv.innerHTML = `
        <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i> ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.body.appendChild(alertDiv);
    setTimeout(() => alertDiv.remove(), 4000);
}

// Debounced search
let userSearchTimer;
document.getElementById('userSearch').addEventListener('input', function() {
    clearTimeout(userSearchTimer);
    userSearchTimer = setTimeout(loadUsersIp, 400);
});
document.getElementById('onlyBanned').addEventListener('change', loadUsersIp);
document.getElementById('refreshUsers').addEventListener('click', loadUsersIp);

// ─── Initial Load ────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    loadBans();
    loadStats();
    loadUsersIp();
});
</script>

<?php
foot();
