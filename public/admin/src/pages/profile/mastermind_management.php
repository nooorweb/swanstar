<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!check_access('mastermind')) {
    echo '<div class="alert alert-danger m-4">You do not have permission to access Master Mind.</div>';
    foot();
    exit;
}

head();
$adminId = (int) ($_SESSION['user_id'] ?? 0);
$apiBase = defined('ADMIN_API_BASE_URL') ? ADMIN_API_BASE_URL : ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online'));
$apiUrl = rtrim($apiBase, '/') . '/admin_mastermind_api.php';
$mobileApi = rtrim($apiBase, '/') . '/mastermind_api.php';
?>

<style>
.mm-wrap { max-width: 1200px; }
.mm-page-title { font-size: 1.5rem; font-weight: 600; color: #1e283d; }
.mm-subtitle { color: #6c757d; font-size: 0.95rem; max-width: 720px; }
.mm-card {
    border: 1px solid #e8ecf3;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 1px 3px rgba(30, 40, 61, 0.06);
}
.mm-card-head {
    padding: 1rem 1.25rem;
    border-bottom: 1px solid #eef1f6;
    font-weight: 600;
    color: #1e283d;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}
.mm-card-head i { color: #5b6b8a; font-size: 1.15rem; }
.mm-card-body { padding: 1.25rem; }
.mm-stat {
    background: #f8fafc;
    border: 1px solid #e8ecf3;
    border-radius: 10px;
    padding: 1rem 1.1rem;
    height: 100%;
}
.mm-stat-label { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.04em; color: #8892a6; margin-bottom: 0.35rem; }
.mm-stat-value { font-size: 1.05rem; font-weight: 600; color: #1e283d; }
.mm-package-preview {
    border: 1px solid #e0e7f1;
    border-radius: 12px;
    padding: 1.1rem;
    background: linear-gradient(180deg, #fafbfd 0%, #fff 100%);
    height: 100%;
}
.mm-package-preview .days { font-size: 0.8rem; color: #6c757d; text-transform: uppercase; letter-spacing: 0.05em; }
.mm-package-preview .usd { font-size: 1.75rem; font-weight: 700; color: #1e283d; line-height: 1.2; }
.mm-package-preview .coins { font-size: 0.9rem; color: #5b6b8a; margin-top: 0.25rem; }
.mm-hint { font-size: 0.82rem; color: #6c757d; margin-top: 0.35rem; }
.mm-badge-on { background: #d1e7dd; color: #0f5132; }
.mm-badge-off { background: #f8d7da; color: #842029; }
.mm-info-box {
    background: #f0f6ff;
    border: 1px solid #cfe2ff;
    border-radius: 10px;
    padding: 0.9rem 1rem;
    font-size: 0.88rem;
    color: #364152;
}
.mm-table th { font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.03em; color: #6c757d; font-weight: 600; border-bottom-width: 1px; }
.mm-table td { vertical-align: middle; font-size: 0.92rem; }
.mm-section-label { font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #9aa3b2; margin-bottom: 0.75rem; }
.mm-api-toggle { cursor: pointer; user-select: none; }
.mm-api-box { display: none; margin-top: 0.75rem; }
.mm-api-box.show { display: block; }
</style>

<div class="container-fluid py-4 mm-wrap">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <div class="mm-page-title"><i class="mdi mdi-brain me-1"></i> Master Mind</div>
            <p class="mm-subtitle mb-0 mt-1">
                The user's real name is hidden — the room only shows <strong>display name</strong> and <strong>country</strong>.
                Manage price and free access here.
            </p>
        </div>
        <div>
            <span id="featureBadge" class="badge mm-badge-on px-3 py-2">Loading…</span>
        </div>
    </div>

    <div id="mmAlert" class="alert d-none mb-4" role="alert"></div>

  <!-- Quick stats -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="mm-stat">
                <div class="mm-stat-label">Coin Rate</div>
                <div class="mm-stat-value" id="coinRateText">1 USD = …</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="mm-stat">
                <div class="mm-stat-label">Room Display Name</div>
                <div class="mm-stat-value" id="displayNameText">Master Mind</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="mm-stat">
                <div class="mm-stat-label">Active Subscribers</div>
                <div class="mm-stat-value" id="subsCountText">0</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Left: Settings -->
        <div class="col-lg-7">
            <div class="mm-card mb-4">
                <div class="mm-card-head"><i class="mdi mdi-tune-vertical"></i> Pricing & Settings</div>
                <div class="mm-card-body">
                    <div class="mm-info-box mb-4">
                        <i class="mdi mdi-information-outline me-1"></i>
                        <strong>Set here:</strong> USD price (7 & 30 days), display name, coin rate.
                        Profile image / URL is added by the Flutter app developer — it is not uploaded here.
                    </div>

                    <div class="mm-section-label">Step 1 — Coin conversion</div>
                    <div class="row g-2 align-items-end mb-4">
                        <div class="col-sm-8">
                            <label class="form-label">1 USD equals how many coins?</label>
                            <input type="number" min="1" step="1" class="form-control" id="coinsPerUsd" placeholder="1000">
                            <div class="mm-hint">The user buys with coins in the app — this rate applies to all packages.</div>
                        </div>
                        <div class="col-sm-4">
                            <button class="btn btn-outline-dark w-100" type="button" id="saveRateBtn">
                                <i class="mdi mdi-content-save"></i> Save Rate
                            </button>
                        </div>
                    </div>

                    <form id="settingsForm">
                        <div class="mm-section-label">Step 2 — Master Mind packages</div>
                        <div class="mb-3">
                            <label class="form-label">Display name <span class="text-muted">(shown in the room)</span></label>
                            <input class="form-control form-control-lg" name="display_name" id="displayName" placeholder="Master Mind">
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">7 Days Price (USD)</label>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text">$</span>
                                    <input class="form-control" name="price_usd_7" id="priceUsd7" type="number" min="0" step="0.01" placeholder="2.99">
                                </div>
                                <div class="mm-hint coins-hint" data-for="7"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">30 Days Price (USD)</label>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text">$</span>
                                    <input class="form-control" name="price_usd_30" id="priceUsd30" type="number" min="0" step="0.01" placeholder="9.99">
                                </div>
                                <div class="mm-hint coins-hint" data-for="30"></div>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <div class="mm-package-preview text-center" id="preview7">
                                    <div class="days">7 Days Package</div>
                                    <div class="usd">$0.00</div>
                                    <div class="coins">0 coins</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mm-package-preview text-center" id="preview30">
                                    <div class="days">30 Days Package</div>
                                    <div class="usd">$0.00</div>
                                    <div class="coins">0 coins</div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pt-2 border-top">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="isEnabled" checked>
                                <label class="form-check-label" for="isEnabled">Users can buy from app</label>
                            </div>
                            <button class="btn btn-primary px-4" type="submit">
                                <i class="mdi mdi-check"></i> Save All Settings
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Right: Grant + Subscribers -->
        <div class="col-lg-5">
            <div class="mm-card mb-4">
                <div class="mm-card-head"><i class="mdi mdi-gift-outline"></i> Grant Free Access</div>
                <div class="mm-card-body">
                    <p class="text-muted small mb-3">Grant Master Mind without payment — for promo or VIP gift.</p>
                    <div class="mb-3">
                        <label class="form-label">User ID</label>
                        <input class="form-control" id="grantUserId" placeholder="Internal ID ya unique_user_id">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Duration</label>
                        <select class="form-select" id="grantDays">
                            <option value="7">7 Days — Free</option>
                            <option value="30" selected>30 Days — Free</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Note <span class="text-muted">(optional)</span></label>
                        <input class="form-control" id="grantNote" placeholder="e.g. Promo gift, VIP reward">
                    </div>
                    <button class="btn btn-success w-100" type="button" id="grantBtn">
                        <i class="mdi mdi-account-check"></i> Grant Master Mind
                    </button>
                </div>
            </div>

            <div class="mm-card">
                <div class="mm-card-head justify-content-between">
                    <span><i class="mdi mdi-account-group-outline"></i> Active Users</span>
                    <button class="btn btn-sm btn-light border" type="button" id="refreshSubs"><i class="mdi mdi-refresh"></i></button>
                </div>
                <div class="mm-card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mm-table mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">User</th>
                                    <th>Expires</th>
                                    <th class="pe-3 text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody id="subsBody">
                                <tr><td colspan="3" class="text-center text-muted py-4">Loading…</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- API (collapsed) -->
    <div class="mm-card mt-4">
        <div class="mm-card-head mm-api-toggle" id="apiToggle">
            <i class="mdi mdi-api"></i> Developer API Reference
            <i class="mdi mdi-chevron-down ms-auto" id="apiChevron"></i>
        </div>
        <div class="mm-card-body mm-api-box" id="apiBox">
            <p class="small text-muted mb-2">For the Flutter developer:</p>
            <code class="d-block mb-2 p-2 bg-light rounded"><?= htmlspecialchars($mobileApi) ?></code>
            <div class="row small">
                <div class="col-md-4"><strong>get_settings</strong><br>List 7 & 30 day packages (USD + coins)</div>
                <div class="col-md-4"><strong>buy</strong><br><code>user_id</code> + <code>days</code> (7 or 30)</div>
                <div class="col-md-4"><strong>toggle</strong><br>User on/off kare Master Mind</div>
            </div>
        </div>
    </div>
</div>

<script>
const API = <?= json_encode($apiUrl) ?>;
const ADMIN_ID = <?= json_encode($adminId) ?>;
let coinsPerUsd = 1000;

function escapeHtml(v) {
    return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function showAlert(type, msg) {
    const el = document.getElementById('mmAlert');
    el.className = 'alert alert-' + type + ' mb-4';
    el.textContent = msg;
    el.classList.remove('d-none');
    setTimeout(() => el.classList.add('d-none'), 5000);
}

function post(action, extra = {}) {
    const body = new URLSearchParams({ action, admin_id: ADMIN_ID, ...extra });
    return fetch(API, { method: 'POST', body }).then(r => r.json());
}

function updatePreviews() {
    const u7 = parseFloat(document.getElementById('priceUsd7').value) || 0;
    const u30 = parseFloat(document.getElementById('priceUsd30').value) || 0;
    const c7 = Math.round(u7 * coinsPerUsd);
    const c30 = Math.round(u30 * coinsPerUsd);

    document.getElementById('preview7').innerHTML =
        `<div class="days">7 Days Package</div><div class="usd">$${u7.toFixed(2)}</div><div class="coins">${c7.toLocaleString()} coins</div>`;
    document.getElementById('preview30').innerHTML =
        `<div class="days">30 Days Package</div><div class="usd">$${u30.toFixed(2)}</div><div class="coins">${c30.toLocaleString()} coins</div>`;

    document.querySelectorAll('.coins-hint').forEach(el => {
        const d = el.dataset.for;
        const usd = d === '7' ? u7 : u30;
        el.textContent = usd > 0 ? `The user will be charged ${Math.round(usd * coinsPerUsd).toLocaleString()} coins in the app` : '';
    });
}

function fillSettings(d) {
    coinsPerUsd = Number(d.coins_per_usd || 1000);
    document.getElementById('coinsPerUsd').value = coinsPerUsd;
    document.getElementById('coinRateText').textContent = `1 USD = ${coinsPerUsd.toLocaleString()} coins`;
    document.getElementById('displayName').value = d.display_name || 'Master Mind';
    document.getElementById('displayNameText').textContent = d.display_name || 'Master Mind';
    document.getElementById('priceUsd7').value = d.price_usd_7 ?? '';
    document.getElementById('priceUsd30').value = d.price_usd_30 ?? '';
    document.getElementById('isEnabled').checked = !!d.is_enabled;

    const badge = document.getElementById('featureBadge');
    if (d.is_enabled) {
        badge.className = 'badge mm-badge-on px-3 py-2';
        badge.textContent = 'Feature ON — Users can buy';
    } else {
        badge.className = 'badge mm-badge-off px-3 py-2';
        badge.textContent = 'Feature OFF';
    }
    updatePreviews();
}

async function loadSettings() {
    const r = await post('get_settings');
    if (r.status === 'success') fillSettings(r.data);
}

function renderSubs(rows) {
    const tb = document.getElementById('subsBody');
    document.getElementById('subsCountText').textContent = String(rows.length);
    if (!rows.length) {
        tb.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-4">No active users</td></tr>';
        return;
    }
    tb.innerHTML = rows.map(r => {
        const free = r.is_free == 1 || (parseFloat(r.coins_paid || 0) <= 0 && r.granted_by_admin);
        return `<tr>
            <td class="ps-3">
                <div class="fw-semibold">${escapeHtml(r.name || r.username || 'User')}</div>
                <small class="text-muted">ID ${r.user_id}${free ? ' · <span class="text-success">Free</span>' : ''}</small>
            </td>
            <td><small class="text-nowrap">${escapeHtml(r.expires_at || '—')}</small></td>
            <td class="pe-3 text-end">
                <button class="btn btn-sm btn-outline-danger" onclick="deactivateUser(${r.user_id})">Deactivate</button>
            </td>
        </tr>`;
    }).join('');
}

window.deactivateUser = async function(userId) {
    if (!confirm('Turn off Master Mind for this user?')) return;
    const r = await post('deactivate', { user_id: String(userId) });
    showAlert(r.status === 'success' ? 'success' : 'danger', r.message || 'Done');
    loadSubs();
};

async function loadSubs() {
    const r = await post('list_subscribers', { filter: 'active' });
    renderSubs(r.data?.subscribers || []);
}

document.getElementById('saveRateBtn').addEventListener('click', async () => {
    const r = await post('update_coin_rate', { coins_per_usd: document.getElementById('coinsPerUsd').value });
    showAlert(r.status === 'success' ? 'success' : 'danger', r.message || 'Coin rate saved');
    loadSettings();
});

document.getElementById('settingsForm').addEventListener('submit', async e => {
    e.preventDefault();
    const r = await post('update_settings', {
        display_name: document.getElementById('displayName').value,
        price_usd_7: document.getElementById('priceUsd7').value,
        price_usd_30: document.getElementById('priceUsd30').value,
        is_enabled: document.getElementById('isEnabled').checked ? '1' : '0',
    });
    showAlert(r.status === 'success' ? 'success' : 'danger', r.message || 'Settings saved');
    loadSettings();
});

document.getElementById('grantBtn').addEventListener('click', async () => {
    const uid = document.getElementById('grantUserId').value.trim();
    if (!uid) { showAlert('warning', 'Enter a User ID'); return; }
    const r = await post('grant_free', {
        user_id: uid,
        duration_days: document.getElementById('grantDays').value,
        grant_note: document.getElementById('grantNote').value.trim() || 'Free grant',
    });
    showAlert(r.status === 'success' ? 'success' : 'danger', r.message || 'Granted');
    if (r.status === 'success') {
        document.getElementById('grantUserId').value = '';
        loadSubs();
    }
});

document.getElementById('refreshSubs').addEventListener('click', loadSubs);
document.getElementById('priceUsd7').addEventListener('input', updatePreviews);
document.getElementById('priceUsd30').addEventListener('input', updatePreviews);
document.getElementById('coinsPerUsd').addEventListener('input', () => { coinsPerUsd = parseFloat(document.getElementById('coinsPerUsd').value) || 1000; updatePreviews(); });

document.getElementById('apiToggle').addEventListener('click', () => {
    document.getElementById('apiBox').classList.toggle('show');
    document.getElementById('apiChevron').classList.toggle('mdi-chevron-down');
    document.getElementById('apiChevron').classList.toggle('mdi-chevron-up');
});

loadSettings();
loadSubs();
</script>

<?php foot(); ?>
