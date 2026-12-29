<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$hasAccess = check_access('user_exchange');
$adminId = (int) ($_SESSION['user_id'] ?? 0);
?>

<style>
.uex-stat { border-radius: 10px; padding: 16px; height: 100%; }
.uex-stat h3 { margin: 0; font-size: 1.25rem; }
.uex-table-wrap { max-height: 420px; overflow: auto; }
</style>

<h1 class="mb-3 notranslate" translate="no"><i class="mdi mdi-wallet"></i> Wallet Block</h1>
<p class="text-muted mb-4 notranslate" translate="no">
    Exchange rate <strong>2 diamond = 1 gold</strong>.
    Use this page to block a user from <strong>exchange</strong>, <strong>wallet coins</strong> (gifts, mall, and any coin spend), or <strong>withdraw</strong>.
</p>

<?php if (!$hasAccess): ?>
    <div class="alert alert-danger">You do not have permission for Wallet Block.</div>
<?php else: ?>

<div class="row mb-3">
    <div class="col-md-4 mb-2">
        <div class="uex-stat bg-primary text-white">
            <small>Exchange rate</small>
            <h3>2 Diamond = 1 Gold</h3>
        </div>
    </div>
    <div class="col-md-4 mb-2">
        <div class="uex-stat bg-danger text-white">
            <small>Currently blocked</small>
            <h3 id="uexBlockedCount">—</h3>
        </div>
    </div>
    <div class="col-md-4 mb-2">
        <div class="uex-stat bg-success text-white">
            <small>Minimum exchange</small>
            <h3>2 Diamonds</h3>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-dark text-white">
        <h5 class="mb-0"><i class="mdi mdi-account-search"></i> Find user &amp; block exchange</h5>
    </div>
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label"><strong>User ID / Unique ID</strong></label>
                <input type="text" class="form-control" id="uexUserId" placeholder="e.g. 80057608">
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary w-100" id="uexLoadBtn" type="button">
                    <i class="mdi mdi-magnify"></i> Load user
                </button>
            </div>
        </div>
        <div id="uexError" class="alert alert-danger mt-3" style="display:none;"></div>
        <div id="uexOk" class="alert alert-success mt-3" style="display:none;"></div>
        <div id="uexUserCard" class="mt-3" style="display:none;"></div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-block-helper"></i> Blocked users</h5>
        <button class="btn btn-sm btn-outline-dark" type="button" id="uexRefreshBlocked">Refresh</button>
    </div>
    <div class="card-body">
        <div class="row g-2 mb-3">
            <div class="col-md-4">
                <input type="text" class="form-control" id="uexBlockedSearch" placeholder="Search name, ID...">
            </div>
        </div>
        <div class="uex-table-wrap" id="uexBlockedTable"></div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-history"></i> Recent exchanges</h5>
        <button class="btn btn-sm btn-outline-dark" type="button" id="uexRefreshHist">Refresh</button>
    </div>
    <div class="card-body">
        <div class="uex-table-wrap" id="uexHistTable"></div>
    </div>
</div>

<script>
(function () {
    const API_BASE = (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
        ? String(window.ADMIN_APP_CONFIG.apiBaseUrl).replace(/\/$/, '')
        : window.location.origin;
    const API = API_BASE + '/admin_user_exchange_api.php';
    const ADMIN_ID = <?php echo (int) $adminId; ?>;

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
    function num(n) {
        const v = parseFloat(n || 0);
        return isNaN(v) ? '0.00' : v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function showErr(msg) {
        const el = document.getElementById('uexError');
        const ok = document.getElementById('uexOk');
        ok.style.display = 'none';
        el.style.display = msg ? 'block' : 'none';
        el.textContent = msg || '';
    }
    function showOk(msg) {
        const el = document.getElementById('uexOk');
        const err = document.getElementById('uexError');
        err.style.display = 'none';
        el.style.display = msg ? 'block' : 'none';
        el.textContent = msg || '';
    }
    function api(action, extra) {
        const body = Object.assign({ action: action, admin_id: ADMIN_ID }, extra || {});
        return fetch(API, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(body)
        }).then(function (r) { return r.json(); });
    }

    function badge(on, onText, offText) {
        return on
            ? '<span class="badge bg-danger me-1">' + onText + '</span>'
            : '<span class="badge bg-success me-1">' + offText + '</span>';
    }
    function toggleBtn(on, type, onLabel, offLabel) {
        if (on) {
            return '<button type="button" class="btn btn-success btn-sm w-100 mb-1 uex-toggle" data-action="unblock" data-type="' + type + '">' + offLabel + '</button>';
        }
        return '<button type="button" class="btn btn-danger btn-sm w-100 mb-1 uex-toggle" data-action="block" data-type="' + type + '">' + onLabel + '</button>';
    }
    function renderUser(d) {
        const reason = d.exchange_block && d.exchange_block.reason ? esc(d.exchange_block.reason) : '';
        document.getElementById('uexUserCard').style.display = 'block';
        document.getElementById('uexUserCard').innerHTML =
            '<div class="border rounded p-3">'
            + '<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">'
            + '<div><strong>' + esc(d.name || d.username || 'User') + '</strong>'
            + '<div class="mt-1">'
            + badge(!!d.exchange_blocked, 'Exchange blocked', 'Can exchange')
            + badge(!!d.wallet_blocked, 'Wallet blocked', 'Can use wallet')
            + badge(!!d.withdraw_blocked, 'Withdraw blocked', 'Can withdraw')
            + '</div>'
            + '<div class="text-muted small mt-1">ID: ' + esc(d.user_id) + ' &nbsp; Unique: ' + esc(d.unique_user_id || '-') + '</div>'
            + '<div class="mt-2">Diamond: <strong>' + num(d.diamond_coins) + '</strong> &nbsp; Gold: <strong>' + num(d.gold_coins) + '</strong></div>'
            + '<div class="small text-muted">Rate: ' + esc(d.exchange_rate) + '</div>'
            + (reason ? '<div class="small text-danger mt-1">Reason: ' + reason + '</div>' : '')
            + '</div><div style="min-width:260px;">'
            + '<input type="text" class="form-control mb-2" id="uexReason" placeholder="Reason (optional)" value="">'
            + toggleBtn(!!d.exchange_blocked, 'exchange', 'Block exchange', 'Unblock exchange')
            + toggleBtn(!!d.wallet_blocked, 'wallet', 'Block wallet coins', 'Unblock wallet')
            + toggleBtn(!!d.withdraw_blocked, 'withdraw', 'Block withdraw', 'Unblock withdraw')
            + '</div></div></div>';

        document.querySelectorAll('.uex-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setBlock(d.user_id, btn.getAttribute('data-action'), btn.getAttribute('data-type'));
            });
        });
    }

    function setBlock(userId, action, blockType) {
        const reasonEl = document.getElementById('uexReason');
        const reason = reasonEl ? reasonEl.value : '';
        api(action, { user_id: userId, reason: reason, block_type: blockType || 'exchange' }).then(function (json) {
            if (!json || json.status !== 'success') {
                showErr((json && json.message) || 'Failed');
                return;
            }
            showOk(json.message);
            loadUser(String(userId));
            loadBlocked();
        }).catch(function (e) {
            showErr('Network error: ' + e);
        });
    }

    function loadUser(forcedId) {
        const id = forcedId || document.getElementById('uexUserId').value.trim();
        if (!id) {
            showErr('Enter a user ID');
            return;
        }
        showErr('');
        api('lookup', { user_id: id }).then(function (json) {
            if (!json || json.status !== 'success') {
                document.getElementById('uexUserCard').style.display = 'none';
                showErr((json && json.message) || 'User not found');
                return;
            }
            renderUser(json.data || {});
        }).catch(function (e) {
            showErr('Network error: ' + e);
        });
    }

    function loadBlocked() {
        const search = document.getElementById('uexBlockedSearch').value.trim();
        api('blocked_list', { search: search, limit: 100 }).then(function (json) {
            const data = (json && json.data) || {};
            const rows = data.rows || [];
            document.getElementById('uexBlockedCount').textContent = data.total != null ? data.total : rows.length;
            if (!rows.length) {
                document.getElementById('uexBlockedTable').innerHTML = '<p class="text-muted mb-0">No blocked users.</p>';
                return;
            }
            let html = '<table class="table table-sm table-striped mb-0"><thead><tr>'
                + '<th>User</th><th>Diamond</th><th>Gold</th><th>Blocks</th><th>Reason</th><th></th>'
                + '</tr></thead><tbody>';
            rows.forEach(function (r) {
                const flags = []
                    .concat(r.exchange_blocked ? ['Exchange'] : [])
                    .concat(r.wallet_blocked ? ['Wallet'] : [])
                    .concat(r.withdraw_blocked ? ['Withdraw'] : [])
                    .join(', ') || '-';
                html += '<tr><td>' + esc(r.unique_user_id || r.user_id)
                    + '<div class="small text-muted">' + esc(r.name || r.username || '') + '</div></td>'
                    + '<td>' + num(r.diamond_coins) + '</td><td>' + num(r.gold_coins) + '</td>'
                    + '<td>' + esc(flags) + '</td>'
                    + '<td>' + esc(r.reason || '') + '</td>'
                    + '<td><button type="button" class="btn btn-sm btn-outline-dark uex-load" data-id="' + esc(r.user_id) + '">Open</button></td></tr>';
            });
            html += '</tbody></table>';
            document.getElementById('uexBlockedTable').innerHTML = html;
            document.querySelectorAll('.uex-load').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    document.getElementById('uexUserId').value = btn.getAttribute('data-id');
                    loadUser(btn.getAttribute('data-id'));
                });
            });
        });
    }

    function loadHist() {
        api('history', { limit: 50 }).then(function (json) {
            const rows = ((json && json.data && json.data.rows) || []);
            if (!rows.length) {
                document.getElementById('uexHistTable').innerHTML = '<p class="text-muted mb-0">No exchanges yet.</p>';
                return;
            }
            let html = '<table class="table table-sm table-striped mb-0"><thead><tr>'
                + '<th>Time</th><th>User</th><th>Diamond spent</th><th>Gold received</th><th>After</th>'
                + '</tr></thead><tbody>';
            rows.forEach(function (r) {
                html += '<tr><td>' + esc(r.created_at) + '</td><td>' + esc(r.unique_user_id || r.user_id)
                    + '<div class="small text-muted">' + esc(r.name || r.username || '') + '</div></td>'
                    + '<td>' + num(r.diamond_spent) + '</td><td>' + num(r.gold_received) + '</td>'
                    + '<td>D ' + num(r.diamond_after) + ' / G ' + num(r.gold_after) + '</td></tr>';
            });
            html += '</tbody></table>';
            document.getElementById('uexHistTable').innerHTML = html;
        });
    }

    document.getElementById('uexLoadBtn').addEventListener('click', function () { loadUser(); });
    document.getElementById('uexUserId').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') loadUser();
    });
    document.getElementById('uexRefreshBlocked').addEventListener('click', loadBlocked);
    document.getElementById('uexRefreshHist').addEventListener('click', loadHist);
    document.getElementById('uexBlockedSearch').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') loadBlocked();
    });

    loadBlocked();
    loadHist();
})();
</script>

<?php endif; ?>

<?php
if (function_exists('foot')) {
    foot();
}
?>
