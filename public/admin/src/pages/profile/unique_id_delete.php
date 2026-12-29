<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$hasAccess = check_access('unique_id_delete');
$adminId = (int) ($_SESSION['user_id'] ?? 0);
?>

<h1 class="mb-3 notranslate" translate="no"><i class="mdi mdi-identifier"></i> Remove Unique IDs</h1>
<p class="text-muted mb-4 notranslate" translate="no">
    This removes the <strong>display unique ID only</strong>. The user account is not deleted.
    Coins, gifts, rooms, and the internal user ID stay the same. Old unique IDs remain in history so the app can still find the user.
</p>

<?php if (!$hasAccess): ?>
    <div class="alert alert-danger">You do not have permission to remove unique IDs.</div>
<?php else: ?>

<div class="alert alert-warning notranslate" translate="no">
    Only unique IDs are cleared. User accounts are never deleted.
    Country staff can only clear unique IDs in their own country. Global / super admin can clear all.
</div>

<div id="uidMsg" class="alert" style="display:none;"></div>

<div class="row">
    <div class="col-lg-4 mb-4">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-dark text-white"><strong>1. One user</strong></div>
            <div class="card-body">
                <label class="form-label">User ID or unique ID</label>
                <input type="text" class="form-control mb-2" id="uidSingle" placeholder="e.g. 80057608">
                <button type="button" class="btn btn-outline-primary w-100 mb-2" id="uidLookupBtn">Load user</button>
                <div id="uidSingleInfo" class="small mb-2"></div>
                <button type="button" class="btn btn-danger w-100" id="uidSingleDel">Remove unique ID</button>
            </div>
        </div>
    </div>
    <div class="col-lg-4 mb-4">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-dark text-white"><strong>2. By country</strong></div>
            <div class="card-body">
                <label class="form-label">Select a country to remove unique IDs for every user in that country</label>
                <select class="form-control mb-2" id="uidCountry"></select>
                <div class="small text-muted mb-2" id="uidCountryCount">—</div>
                <p class="small text-muted mb-0">User accounts are not deleted.</p>
            </div>
        </div>
    </div>
    <div class="col-lg-4 mb-4">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-danger text-white"><strong>3. All users</strong></div>
            <div class="card-body">
                <p class="small">Remove unique IDs for every user. Accounts are not deleted. Global / super admin only.</p>
                <div class="small text-muted mb-2" id="uidAllCount">—</div>
                <button type="button" class="btn btn-danger w-100" id="uidAllDel">Remove all unique IDs</button>
                <div class="progress mt-2" style="height:8px;display:none;" id="uidProgWrap">
                    <div class="progress-bar bg-danger" id="uidProg" style="width:0%"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Countries with unique IDs</strong>
        <button type="button" class="btn btn-sm btn-outline-dark" id="uidRefresh">Refresh</button>
    </div>
    <div class="card-body" id="uidCountryTable"></div>
</div>

<script>
(function () {
    const API_BASE = (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
        ? String(window.ADMIN_APP_CONFIG.apiBaseUrl).replace(/\/$/, '')
        : window.location.origin;
    const API = API_BASE + '/admin_unique_id_delete_api.php';
    const ADMIN_ID = <?php echo (int) $adminId; ?>;
    let running = false;

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    function msg(text, ok) {
        const el = document.getElementById('uidMsg');
        el.style.display = text ? 'block' : 'none';
        el.className = 'alert ' + (ok ? 'alert-success' : 'alert-danger');
        el.textContent = text || '';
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

    function loadCountries() {
        api('countries').then(function (json) {
            const data = (json && json.data) || {};
            const rows = data.countries || [];
            const sel = document.getElementById('uidCountry');
            sel.innerHTML = '<option value="">Select country</option>';
            rows.forEach(function (r) {
                const opt = document.createElement('option');
                opt.value = r.country;
                opt.textContent = r.country + ' (' + r.total + ')';
                sel.appendChild(opt);
            });
            document.getElementById('uidAllCount').textContent = 'Users with a unique ID: ' + (data.total || 0);
            if (!data.can_delete_all) {
                document.getElementById('uidAllDel').disabled = true;
                document.getElementById('uidAllCount').textContent =
                    'Limited to country: ' + (data.locked_country || '-') + ' — total ' + (data.total || 0);
            }
            if (!rows.length) {
                document.getElementById('uidCountryTable').innerHTML = '<p class="text-muted mb-0">No unique IDs found.</p>';
                return;
            }
            let html = '<table class="table table-sm table-striped mb-0"><thead><tr><th>Country</th><th>Users with unique ID</th></tr></thead><tbody>';
            rows.forEach(function (r) {
                html += '<tr><td>' + esc(r.country) + '</td><td>' + esc(r.total) + '</td></tr>';
            });
            html += '</tbody></table>';
            document.getElementById('uidCountryTable').innerHTML = html;
        });
    }

    function lookup() {
        const id = document.getElementById('uidSingle').value.trim();
        if (!id) { msg('Enter a user ID or unique ID', false); return; }
        api('lookup', { user_id: id }).then(function (json) {
            if (!json || json.status !== 'success') {
                document.getElementById('uidSingleInfo').textContent = '';
                msg((json && json.message) || 'User not found', false);
                return;
            }
            const u = json.data.user || {};
            document.getElementById('uidSingleInfo').innerHTML =
                'User ID <strong>' + esc(u.user_id) + '</strong> — Unique ID: <strong>' + esc(u.unique_user_id || '(none)') + '</strong>'
                + ' — ' + esc(u.name || u.username || '') + ' — ' + esc(u.country || '-');
            msg('', true);
        });
    }

    async function runBatch(extra) {
        if (running) return;
        running = true;
        let after = 0;
        let totalCleared = 0;
        const wrap = document.getElementById('uidProgWrap');
        const bar = document.getElementById('uidProg');
        wrap.style.display = 'block';
        bar.style.width = '0%';
        try {
            while (true) {
                const json = await api('delete', Object.assign({ after_id: after, limit: 200 }, extra));
                if (!json || json.status !== 'success') {
                    msg((json && json.message) || 'Failed', false);
                    break;
                }
                const d = json.data || {};
                totalCleared += parseInt(d.cleared || 0, 10);
                after = parseInt(d.last_id || after, 10);
                const remaining = parseInt(d.remaining || 0, 10);
                const done = totalCleared + remaining;
                bar.style.width = (done > 0 ? Math.round((totalCleared / Math.max(done, 1)) * 100) : 100) + '%';
                msg('Removed ' + totalCleared + ' unique ID(s). Remaining: ' + remaining + '. User accounts were not deleted.', true);
                if (remaining <= 0) break;
                if (!(parseInt(d.cleared || 0, 10) > 0)) break;
                if (!after) break;
            }
        } catch (e) {
            msg('Network error: ' + e, false);
        }
        running = false;
        loadCountries();
        document.getElementById('uidCountry').value = '';
        document.getElementById('uidCountryCount').textContent = '—';
    }

    document.getElementById('uidLookupBtn').addEventListener('click', lookup);
    document.getElementById('uidSingle').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') lookup();
    });
    document.getElementById('uidSingleDel').addEventListener('click', function () {
        const id = document.getElementById('uidSingle').value.trim();
        if (!id) { msg('Enter a user ID or unique ID', false); return; }
        api('delete', { scope: 'single', user_id: id }).then(function (json) {
            msg((json && json.message) || 'Failed', json && json.status === 'success');
            if (json && json.status === 'success') lookup();
            loadCountries();
        });
    });
    document.getElementById('uidCountry').addEventListener('change', function () {
        const country = this.value;
        const opt = this.options[this.selectedIndex];
        document.getElementById('uidCountryCount').textContent = opt && country ? opt.textContent : '—';
        if (!country || running) {
            return;
        }
        runBatch({ scope: 'country', country: country });
    });
    document.getElementById('uidAllDel').addEventListener('click', function () {
        if (running) return;
        runBatch({ scope: 'all' });
    });
    document.getElementById('uidRefresh').addEventListener('click', loadCountries);
    loadCountries();
})();
</script>

<?php endif; ?>

<?php
if (function_exists('foot')) {
    foot();
}
?>
