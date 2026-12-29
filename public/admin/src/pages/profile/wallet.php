<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$hasWalletAccess = check_access('wallet');
?>

<h1 class="mb-4"><i class="mdi mdi-wallet"></i> <?php echo t('Wallet'); ?></h1>

<?php if (!$hasWalletAccess): ?>
    <div class="alert alert-danger">
        <i class="mdi mdi-lock"></i>
        <?php echo t('You do not have permission to access the Wallet section. Please contact the app owner.'); ?>
    </div>
<?php else: ?>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-dark text-white">
        <h5 class="mb-0"><i class="mdi mdi-account-search"></i> <?php echo t('Find User'); ?></h5>
    </div>
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-6">
                <label class="form-label"><strong><?php echo t('User ID'); ?></strong></label>
                <input type="number" class="form-control" id="walletUserId" placeholder="<?php echo t('Enter user ID (e.g. 90039510)'); ?>">
            </div>
            <div class="col-md-3">
                <button class="btn btn-dark w-100" id="loadUserBtn">
                    <i class="mdi mdi-magnify"></i> <?php echo t('Load'); ?>
                </button>
            </div>
        </div>
        <div id="walletUserInfo" class="mt-3"></div>
    </div>
</div>

<div class="card shadow-sm mb-4" id="walletManageCard" style="display:none;">
    <div class="card-header bg-primary text-white">
        <h5 class="mb-0"><i class="mdi mdi-cash-multiple"></i> <?php echo t('Manage Balance'); ?></h5>
    </div>
    <div class="card-body">
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card bg-warning text-dark">
                    <div class="card-body text-center">
                        <h6 class="card-title"><i class="fas fa-coins me-2"></i><?php echo t('Gold Coins'); ?></h6>
                        <h3 id="currentGoldCoins" class="mb-0">0.00</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card bg-info text-white">
                    <div class="card-body text-center">
                        <h6 class="card-title"><i class="fas fa-gem me-2"></i><?php echo t('Diamond Coins'); ?></h6>
                        <h3 id="currentDiamondCoins" class="mb-0">0.00</h3>
                    </div>
                </div>
            </div>
        </div>

        <form id="walletForm">
            <input type="hidden" id="walletTargetUserId" name="user_id">
            <input type="hidden" name="admin_id" id="walletAdminId" value="<?php echo (int) ($_SESSION['user_id'] ?? 0); ?>">

            <div class="mb-3">
                <label class="form-label"><strong><?php echo t('Operation Type'); ?></strong></label>
                <select class="form-control" id="walletOperation" name="action">
                    <option value="add"><?php echo t('Add Coins'); ?></option>
                    <option value="deduct"><?php echo t('Deduct Coins'); ?></option>
                    <option value="update"><?php echo t('Set Exact Amount'); ?></option>
                </select>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label"><strong><?php echo t('Gold Coins Amount'); ?></strong></label>
                    <input type="number" class="form-control" id="walletGold" name="gold_coins" min="0" step="0.01" value="0">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label"><strong>Diamond Coins Amount</strong></label>
                    <input type="number" class="form-control" id="walletDiamond" name="diamond_coins" min="0" step="0.01" value="0">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label"><strong>Reason (Optional)</strong></label>
                <textarea class="form-control" id="walletReason" name="reason" rows="2" placeholder="Enter reason for balance adjustment..."></textarea>
            </div>

            <button type="button" class="btn btn-success" id="walletUpdateBtn">
                <i class="fas fa-sync-alt me-1"></i> Update Balance
            </button>
        </form>

        <div id="walletResult" class="mt-3" style="display:none;"></div>
    </div>
</div>


<div class="card shadow-sm mb-4" id="walletSendAllCard">
    <div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-earth"></i> Send Coins to All Users</h5>
        <small>One click — Swan Star Assistant notice</small>
    </div>
    <div class="card-body">
        <p class="text-muted mb-3">
            Credits gold/diamond coins to <strong>all users</strong> (or your country scope).
            Each user also receives a message in <strong>Swan Star Assistant</strong>.
        </p>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Gold Coins Amount</strong></label>
                <input type="number" class="form-control" id="sendAllGold" min="0" step="0.01" value="0">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Diamond Coins Amount</strong></label>
                <input type="number" class="form-control" id="sendAllDiamond" min="0" step="0.01" value="0">
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label"><strong>Assistant Message</strong></label>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="sendAllMsgMode" id="sendAllMsgHardcoded" value="hardcoded" checked>
                <label class="form-check-label" for="sendAllMsgHardcoded">Hardcoded message</label>
            </div>
            <div class="form-check mb-2">
                <input class="form-check-input" type="radio" name="sendAllMsgMode" id="sendAllMsgCustom" value="custom">
                <label class="form-check-label" for="sendAllMsgCustom">Custom message</label>
            </div>
            <div id="sendAllHardcodedPreview" class="alert alert-secondary mb-0 py-2">
                <strong>Gift from Sukoon App Assistant</strong><br>
                These coins (amount) are the gifts from Sukoon App Assistant.
            </div>
            <div id="sendAllCustomFields" style="display:none;">
                <div class="mb-2">
                    <label class="form-label"><strong>Message Title</strong></label>
                    <input type="text" class="form-control" id="sendAllMsgTitle" value="Account Credited" maxlength="120">
                </div>
                <div>
                    <label class="form-label"><strong>Message Content</strong></label>
                    <textarea class="form-control" id="sendAllMsgContent" rows="2" placeholder="Write custom message for Swan Star Assistant..."></textarea>
                </div>
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label"><strong>Reason (Optional)</strong></label>
            <input type="text" class="form-control" id="sendAllReason" placeholder="Festival reward / promotion...">
        </div>
        <button type="button" class="btn btn-warning" id="sendAllBtn">
            <i class="mdi mdi-send"></i> Send to All Users
        </button>
        <div id="sendAllResult" class="mt-3" style="display:none;"></div>
    </div>
</div>

<div class="card shadow-sm mb-4" id="walletBulkCard">
    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-account-multiple-plus"></i> Bulk Add Coins</h5>
        <small>Multiple users — one submit</small>
    </div>
    <div class="card-body">
        <p class="text-muted mb-3 mb-md-2">
            Har row pe <strong>User ID</strong> (ya unique ID) aur coins likho. Submit pe sabko coins chale jayenge.
        </p>
        <div class="row g-2 mb-3">
            <div class="col-md-4">
                <label class="form-label"><strong>Operation</strong></label>
                <select class="form-control" id="bulkOperation">
                    <option value="add" selected>Add Coins</option>
                    <option value="deduct">Deduct Coins</option>
                </select>
            </div>
            <div class="col-md-8">
                <label class="form-label"><strong>Reason (Optional)</strong></label>
                <input type="text" class="form-control" id="bulkReason" placeholder="Bulk reward / adjustment...">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered align-middle" id="bulkRowsTable">
                <thead class="table-light">
                    <tr>
                        <th style="width:32%">User ID</th>
                        <th style="width:28%">Gold Coins</th>
                        <th style="width:28%">Diamond Coins</th>
                        <th style="width:12%"></th>
                    </tr>
                </thead>
                <tbody id="bulkRowsBody"></tbody>
            </table>
        </div>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="button" class="btn btn-outline-primary btn-sm" id="bulkAddRowBtn">
                <i class="mdi mdi-plus"></i> Add Row
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="bulkAdd5Btn">+5 Rows</button>
            <button type="button" class="btn btn-success" id="bulkSubmitBtn">
                <i class="mdi mdi-send"></i> Submit All
            </button>
        </div>
        <div id="bulkResult" style="display:none;"></div>
    </div>
</div>

<script>
    const WALLET_API = {
        BASE_URL: (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin,
        AUTH_TOKEN: '<CHANGE_ME>'
    };

    function showWalletResult(type, html) {
        const el = document.getElementById('walletResult');
        el.style.display = 'block';
        el.className = 'alert mt-3 ' + (type === 'success' ? 'alert-success' : 'alert-danger');
        el.innerHTML = html;
    }

    function setBalanceCards(gold, diamond) {
        document.getElementById('currentGoldCoins').textContent = parseFloat(gold || 0).toFixed(2);
        document.getElementById('currentDiamondCoins').textContent = parseFloat(diamond || 0).toFixed(2);
    }

    function loadUserBalance() {
        const userId = document.getElementById('walletUserId').value.trim();
        const infoEl = document.getElementById('walletUserInfo');
        if (!userId) {
            infoEl.innerHTML = '<div class="alert alert-warning mb-0">Please enter a user ID.</div>';
            return;
        }

        infoEl.innerHTML = '<div class="text-muted"><span class="spinner-border spinner-border-sm"></span> Loading...</div>';

        fetch(`${WALLET_API.BASE_URL}/admin_user_balance.php?user_id=${encodeURIComponent(userId)}&action=get`, {
            method: 'GET',
            headers: { 'Authorization': `Bearer ${WALLET_API.AUTH_TOKEN}` }
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                const d = data.data || {};
                document.getElementById('walletTargetUserId').value = userId;
                setBalanceCards(d.gold_coins, d.diamond_coins);
                infoEl.innerHTML = `<div class="alert alert-secondary mb-0"><strong>User ID:</strong> ${userId}</div>`;
                document.getElementById('walletManageCard').style.display = 'block';
                document.getElementById('walletResult').style.display = 'none';
            } else {
                infoEl.innerHTML = `<div class="alert alert-danger mb-0">${data.message || 'User not found'}</div>`;
                document.getElementById('walletManageCard').style.display = 'none';
            }
        })
        .catch(err => {
            infoEl.innerHTML = `<div class="alert alert-danger mb-0">Failed to load: ${err.message}</div>`;
        });
    }

    document.getElementById('loadUserBtn').addEventListener('click', loadUserBalance);
    document.getElementById('walletUserId').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') { e.preventDefault(); loadUserBalance(); }
    });

    document.getElementById('walletUpdateBtn').addEventListener('click', function() {
        const btn = this;
        const formData = new FormData(document.getElementById('walletForm'));
        formData.set('action', document.getElementById('walletOperation').value || 'add');

        if (!document.getElementById('walletTargetUserId').value) {
            showWalletResult('error', '<i class="fas fa-exclamation-triangle me-2"></i> Load a user first.');
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Updating...';

        fetch(`${WALLET_API.BASE_URL}/admin_user_balance.php`, {
            method: 'POST',
            body: formData
        })
        .then(r => r.text())
        .then(text => {
            let data;
            try { data = JSON.parse(text); } catch (e) { throw new Error('Invalid server response'); }

            if (data.status === 'success') {
                const nb = data.data && data.data.new_balance;
                if (nb) setBalanceCards(nb.gold_coins, nb.diamond_coins);
                showWalletResult('success', `<i class="fas fa-check-circle me-2"></i> ${data.message}`);
                document.getElementById('walletGold').value = '0';
                document.getElementById('walletDiamond').value = '0';
            } else {
                showWalletResult('error', `<i class="fas fa-exclamation-triangle me-2"></i> ${data.message || 'Update failed'}`);
            }
        })
        .catch(err => {
            showWalletResult('error', `<i class="fas fa-exclamation-triangle me-2"></i> ${err.message}`);
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-sync-alt me-1"></i> Update Balance';
        });
    });

    // ——— Send to all users ———
    function showSendAllResult(type, html) {
        const el = document.getElementById('sendAllResult');
        el.style.display = 'block';
        el.className = 'alert mt-3 ' + (type === 'success' ? 'alert-success' : 'alert-danger');
        el.innerHTML = html;
    }

    function syncSendAllMessageMode() {
        const mode = (document.querySelector('input[name="sendAllMsgMode"]:checked') || {}).value || 'hardcoded';
        document.getElementById('sendAllHardcodedPreview').style.display = mode === 'hardcoded' ? 'block' : 'none';
        document.getElementById('sendAllCustomFields').style.display = mode === 'custom' ? 'block' : 'none';
    }
    document.querySelectorAll('input[name="sendAllMsgMode"]').forEach(function (el) {
        el.addEventListener('change', syncSendAllMessageMode);
    });
    syncSendAllMessageMode();

    document.getElementById('sendAllBtn').addEventListener('click', function () {
        const btn = this;
        const gold = parseFloat(document.getElementById('sendAllGold').value || '0') || 0;
        const diamond = parseFloat(document.getElementById('sendAllDiamond').value || '0') || 0;
        if (!(gold > 0 || diamond > 0)) {
            showSendAllResult('error', 'Enter gold or diamond amount greater than 0.');
            return;
        }

        const messageMode = (document.querySelector('input[name="sendAllMsgMode"]:checked') || {}).value || 'hardcoded';
        if (messageMode === 'custom') {
            const customBody = (document.getElementById('sendAllMsgContent').value || '').trim();
            if (!customBody) {
                showSendAllResult('error', 'Please enter a custom message content.');
                return;
            }
        }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Checking...';

        fetch(WALLET_API.BASE_URL + '/admin_user_balance.php?action=user_count', { method: 'GET', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (countData) {
                const count = (countData.data && countData.data.count) ? countData.data.count : '?';
                const scope = (countData.data && countData.data.scope) ? countData.data.scope : 'all';
                const scopeLabel = scope === 'all' ? 'ALL users' : ('users in ' + scope);
                const parts = [];
                if (gold > 0) parts.push(gold + ' gold');
                if (diamond > 0) parts.push(diamond + ' diamond');
                const msgLabel = messageMode === 'custom' ? 'custom message' : 'hardcoded Sukoon App Assistant message';
                const ok = confirm(
                    'Send ' + parts.join(' + ') + ' coins to ' + count + ' ' + scopeLabel + '?\n\n'
                    + 'Assistant notice: ' + msgLabel + '\nThis cannot be undone.'
                );
                if (!ok) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="mdi mdi-send"></i> Send to All Users';
                    return null;
                }

                btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Sending...';
                const fd = new FormData();
                fd.set('action', 'add_all');
                fd.set('gold_coins', String(gold));
                fd.set('diamond_coins', String(diamond));
                fd.set('admin_id', document.getElementById('walletAdminId').value || '0');
                fd.set('reason', document.getElementById('sendAllReason').value || 'Admin send coins to all users');
                fd.set('message_mode', messageMode);
                fd.set('message_title', document.getElementById('sendAllMsgTitle').value || 'Account Credited');
                fd.set('message_content', document.getElementById('sendAllMsgContent').value || '');

                return fetch(WALLET_API.BASE_URL + '/admin_user_balance.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.text(); });
            })
            .then(function (text) {
                if (text === null) return;
                let data;
                try { data = JSON.parse(text); } catch (e) { throw new Error('Invalid server response'); }
                if (data.status === 'success') {
                    const d = data.data || {};
                    showSendAllResult('success',
                        '<i class="fas fa-check-circle me-2"></i> ' + (data.message || 'Done')
                        + '<div class="mt-2 small">Credited: <strong>' + (d.users_affected || 0) + '</strong>'
                        + ' · Assistant notices: <strong>' + (d.users_notified || 0) + '</strong>'
                        + ' · Mode: <strong>' + (d.message_mode || messageMode) + '</strong></div>'
                    );
                    document.getElementById('sendAllGold').value = '0';
                    document.getElementById('sendAllDiamond').value = '0';
                } else {
                    showSendAllResult('error', '<i class="fas fa-exclamation-triangle me-2"></i> ' + (data.message || 'Failed'));
                }
            })
            .catch(function (err) {
                showSendAllResult('error', '<i class="fas fa-exclamation-triangle me-2"></i> ' + (err.message || 'Failed'));
            })
            .finally(function () {
                btn.disabled = false;
                btn.innerHTML = '<i class="mdi mdi-send"></i> Send to All Users';
            });
    });

    // ——— Bulk rows ———
    function bulkEsc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    function addBulkRow(userId, gold, diamond) {
        const tr = document.createElement('tr');
        tr.innerHTML =
            '<td><input type="text" class="form-control form-control-sm bulk-uid" inputmode="numeric" placeholder="User / unique ID" value="' + bulkEsc(userId || '') + '"></td>'
            + '<td><input type="number" class="form-control form-control-sm bulk-gold" min="0" step="0.01" value="' + (gold != null ? gold : '0') + '"></td>'
            + '<td><input type="number" class="form-control form-control-sm bulk-diamond" min="0" step="0.01" value="' + (diamond != null ? diamond : '0') + '"></td>'
            + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger bulk-remove" title="Remove">&times;</button></td>';
        document.getElementById('bulkRowsBody').appendChild(tr);
    }
    function collectBulkItems() {
        const items = [];
        document.querySelectorAll('#bulkRowsBody tr').forEach(function (tr) {
            const uid = (tr.querySelector('.bulk-uid').value || '').trim();
            const gold = parseFloat(tr.querySelector('.bulk-gold').value || '0') || 0;
            const diamond = parseFloat(tr.querySelector('.bulk-diamond').value || '0') || 0;
            if (!uid && gold <= 0 && diamond <= 0) return;
            items.push({ user_id: uid, gold_coins: gold, diamond_coins: diamond });
        });
        return items;
    }
    function showBulkResult(type, html) {
        const el = document.getElementById('bulkResult');
        el.style.display = 'block';
        el.className = 'alert mt-2 ' + (type === 'success' ? 'alert-success' : (type === 'warn' ? 'alert-warning' : 'alert-danger'));
        el.innerHTML = html;
    }

    // start with 3 empty rows
    for (let i = 0; i < 3; i++) addBulkRow();

    document.getElementById('bulkAddRowBtn').addEventListener('click', function () { addBulkRow(); });
    document.getElementById('bulkAdd5Btn').addEventListener('click', function () {
        for (let i = 0; i < 5; i++) addBulkRow();
    });
    document.getElementById('bulkRowsBody').addEventListener('click', function (e) {
        const btn = e.target.closest('.bulk-remove');
        if (!btn) return;
        const tr = btn.closest('tr');
        if (tr) tr.remove();
        if (!document.querySelectorAll('#bulkRowsBody tr').length) addBulkRow();
    });

    document.getElementById('bulkSubmitBtn').addEventListener('click', function () {
        const btn = this;
        const items = collectBulkItems().filter(function (x) { return x.user_id; });
        if (!items.length) {
            showBulkResult('error', 'Kam az kam 1 User ID likho.');
            return;
        }
        const bad = items.filter(function (x) { return !(x.gold_coins > 0 || x.diamond_coins > 0); });
        if (bad.length) {
            showBulkResult('error', 'Har user ke liye gold ya diamond amount > 0 hona chahiye.');
            return;
        }
        if (!confirm('Submit ' + items.length + ' user(s)?')) return;

        const fd = new FormData();
        fd.set('action', 'bulk');
        fd.set('operation', document.getElementById('bulkOperation').value || 'add');
        fd.set('admin_id', document.getElementById('walletAdminId').value || '0');
        fd.set('reason', document.getElementById('bulkReason').value || 'Bulk admin adjustment');
        fd.set('items', JSON.stringify(items));

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Submitting...';

        fetch(WALLET_API.BASE_URL + '/admin_user_balance.php', { method: 'POST', body: fd })
            .then(function (r) { return r.text(); })
            .then(function (text) {
                let data;
                try { data = JSON.parse(text); } catch (e) { throw new Error('Invalid server response'); }
                const d = data.data || {};
                const rows = (d.results || []).map(function (r) {
                    const cls = r.status === 'success' ? 'text-success' : 'text-danger';
                    const bal = r.new_balance
                        ? (' → gold ' + parseFloat(r.new_balance.gold_coins || 0).toFixed(2))
                        : '';
                    return '<li class="' + cls + '"><strong>' + bulkEsc(r.input) + '</strong>'
                        + (r.user_id && String(r.user_id) !== String(r.input) ? ' (db#' + r.user_id + ')' : '')
                        + ': ' + bulkEsc(r.message) + bal + '</li>';
                }).join('');
                const type = (d.failed > 0 && d.ok > 0) ? 'warn' : (data.status === 'success' ? 'success' : 'error');
                showBulkResult(type,
                    '<div><strong>' + bulkEsc(data.message || '') + '</strong></div>'
                    + '<ul class="mb-0 mt-2">' + rows + '</ul>'
                );
                if (d.ok > 0) {
                    // clear successful rows only
                    const okInputs = {};
                    (d.results || []).forEach(function (r) {
                        if (r.status === 'success') okInputs[String(r.input)] = true;
                    });
                    document.querySelectorAll('#bulkRowsBody tr').forEach(function (tr) {
                        const uid = (tr.querySelector('.bulk-uid').value || '').trim();
                        if (okInputs[uid]) tr.remove();
                    });
                    if (!document.querySelectorAll('#bulkRowsBody tr').length) {
                        addBulkRow(); addBulkRow(); addBulkRow();
                    }
                }
            })
            .catch(function (err) {
                showBulkResult('error', err.message || 'Bulk failed');
            })
            .finally(function () {
                btn.disabled = false;
                btn.innerHTML = '<i class="mdi mdi-send"></i> Submit All';
            });
    });

</script>

<?php endif; ?>

<?php foot(); ?>
