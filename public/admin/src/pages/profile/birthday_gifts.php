<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
head();
$adminId = (int) ($_SESSION['user_id'] ?? 0);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
$apiBase = $scheme . '://' . $host . '/birthday_gift_admin_api.php';
$userApi = $scheme . '://' . $host . '/birthday_gift_api.php';
?>
<div class="container-fluid py-3">
    <h2><i class="fas fa-birthday-cake"></i> Birthday Gift Campaign</h2>
    <p class="text-muted mb-3">
        Login ke baad user ko card dikhega. Naya user: Welcome message + first-time free VIP.
        Birthday window me birthday card. Flutter UI/images khud lagayega.
        Admin yahan message + rewards (Headwear / Ride / Bubble / VIP / <strong>Badge</strong>) add kare.
        Placeholders: <code>{name}</code>, <code>{id}</code>
    </p>

    <div class="row">
        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header">Campaign</div>
                <div class="card-body">
                    <form id="campForm">
                        <input type="hidden" name="campaign_id" id="campaign_id" value="0">
                        <input type="hidden" name="admin_id" value="<?= $adminId ?>">
                        <div class="mb-2">
                            <label class="small">Name</label>
                            <input class="form-control" name="name" id="name" value="Birthday Gift" required>
                        </div>
                        <div class="mb-2">
                            <label class="small">Type</label>
                            <select class="form-control" name="campaign_type" id="campaign_type">
                                <option value="birthday">Birthday</option>
                                <option value="welcome">Welcome (first-time free VIP)</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="small">Card title</label>
                            <input class="form-control" name="title" id="title" value="Come and claim your birthday gift now!">
                        </div>
                        <div class="mb-2">
                            <label class="small">Greeting</label>
                            <input class="form-control" name="greeting_template" id="greeting_template" value="Dear {name}, Happy Birthday!">
                        </div>
                        <div class="mb-2">
                            <label class="small">Body message</label>
                            <textarea class="form-control" name="body_template" id="body_template" rows="4">Wishing you a year ahead filled with joy, good health, and all the success you deserve. Thank you for your continued companionship. Come and claim your birthday gift now!</textarea>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="small">Sign-off</label>
                                <input class="form-control" name="signoff" id="signoff" value="Best regards">
                            </div>
                            <div class="col-6">
                                <label class="small">Sign-off name</label>
                                <input class="form-control" name="signoff_name" id="signoff_name" placeholder="Swan Star">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="small">Logo URL (optional)</label>
                            <input class="form-control" name="logo_url" id="logo_url" placeholder="https://...">
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-4">
                                <label class="small">Days before DOB</label>
                                <input class="form-control" type="number" name="window_days_before" id="window_days_before" value="0" min="0">
                            </div>
                            <div class="col-4">
                                <label class="small">Days after DOB</label>
                                <input class="form-control" type="number" name="window_days_after" id="window_days_after" value="0" min="0">
                            </div>
                            <div class="col-4">
                                <label class="small">Active</label>
                                <select class="form-control" name="is_active" id="is_active">
                                    <option value="1">Yes</option>
                                    <option value="0">No</option>
                                </select>
                            </div>
                        </div>
                        <button class="btn btn-primary" type="submit">Save campaign</button>
                        <button class="btn btn-outline-secondary" type="button" onclick="newCampaign()">New</button>
                    </form>
                    <hr>
                    <label class="small">Existing campaigns</label>
                    <select class="form-control" id="campSelect" onchange="loadCampaign(this.value)">
                        <option value="0">— select —</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header">Add reward (mall / VIP / badge)</div>
                <div class="card-body">
                    <form id="rewardForm" class="row g-2 align-items-end">
                        <input type="hidden" name="campaign_id" id="reward_campaign_id" value="0">
                        <div class="col-md-3">
                            <label class="small">Type</label>
                            <select class="form-control" name="reward_type" id="reward_type" onchange="toggleRewardFields()">
                                <option value="mall_item">Mall item (headwear/ride/bubble)</option>
                                <option value="vip">VIP</option>
                                <option value="badge">Badge</option>
                            </select>
                        </div>
                        <div class="col-md-3" id="fld_mall">
                            <label class="small">Mall item ID</label>
                            <input class="form-control" name="mall_item_id" id="mall_item_id" placeholder="from Mall">
                        </div>
                        <div class="col-md-3 d-none" id="fld_vip">
                            <label class="small">VIP level</label>
                            <input class="form-control" name="vip_level" id="vip_level" type="number" min="1" max="10" placeholder="4">
                        </div>
                        <div class="col-md-3 d-none" id="fld_badge">
                            <label class="small">Badge ID</label>
                            <input class="form-control" name="badge_id" id="badge_id" placeholder="from Badges">
                        </div>
                        <div class="col-md-2">
                            <label class="small">Label</label>
                            <input class="form-control" name="label" id="label" placeholder="Headwear">
                        </div>
                        <div class="col-md-2">
                            <label class="small">Display value</label>
                            <input class="form-control" name="display_value" id="display_value" placeholder="999.9K">
                        </div>
                        <div class="col-md-2">
                            <label class="small">Days</label>
                            <input class="form-control" name="duration_days" id="duration_days" type="number" value="7" min="1">
                        </div>
                        <div class="col-md-3">
                            <label class="small">Image URL (optional)</label>
                            <input class="form-control" name="image_url" id="image_url" placeholder="override image">
                        </div>
                        <div class="col-md-2">
                            <label class="small">Sort</label>
                            <input class="form-control" name="sort_order" id="sort_order" type="number" value="0">
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-success w-100" type="submit">Add reward</button>
                        </div>
                    </form>
                    <p class="small text-muted mt-2 mb-0">
                        Mall categories: headwear, ride, bubble. Badge IDs from Badge Management.
                        Image blank ho to mall/badge image use hogi — Flutter apna art bhi laga sakta hai.
                    </p>
                </div>
            </div>

            <div class="card">
                <div class="card-header">Rewards
                    <button class="btn btn-sm btn-outline-secondary float-end" onclick="loadRewards()">Refresh</button>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-sm" id="rewardTable">
                        <thead>
                        <tr>
                            <th>ID</th><th>Type</th><th>Label</th><th>Value</th><th>Days</th><th>Ref</th><th></th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <p class="small text-muted mt-2">
                User API: <code><?= htmlspecialchars($userApi) ?></code>
                — <code>action=check&amp;user_id=</code> after login; <code>action=claim&amp;user_id=</code> on Claim.
            </p>
        </div>
    </div>
</div>
<script>
const API = <?= json_encode($apiBase) ?>;
const ADMIN_ID = <?= (int) $adminId ?>;

function toggleRewardFields() {
    const t = document.getElementById('reward_type').value;
    document.getElementById('fld_mall').classList.toggle('d-none', t !== 'mall_item');
    document.getElementById('fld_vip').classList.toggle('d-none', t !== 'vip');
    document.getElementById('fld_badge').classList.toggle('d-none', t !== 'badge');
}

async function post(action, extra = {}) {
    const fd = new FormData();
    fd.append('action', action);
    fd.append('admin_id', ADMIN_ID);
    Object.keys(extra).forEach(k => fd.append(k, extra[k]));
    const r = await fetch(API, { method: 'POST', body: fd });
    return r.json();
}

async function loadCampaignList() {
    const j = await post('list_campaigns');
    const sel = document.getElementById('campSelect');
    const cur = sel.value;
    sel.innerHTML = '<option value="0">— select —</option>';
    (j.data?.campaigns || []).forEach(c => {
        const o = document.createElement('option');
        o.value = c.id;
        o.textContent = `#${c.id} ${c.name} [${c.campaign_type || 'birthday'}]${c.is_active == 1 ? ' (active)' : ''}`;
        sel.appendChild(o);
    });
    if (cur && cur !== '0') sel.value = cur;
}

async function loadCampaign(id) {
    id = parseInt(id || '0', 10);
    if (!id) return;
    const j = await post('get_campaign', { campaign_id: id });
    const c = j.data?.campaign;
    if (!c) return;
    document.getElementById('campaign_id').value = c.id;
    document.getElementById('reward_campaign_id').value = c.id;
    ['name','campaign_type','title','greeting_template','body_template','signoff','signoff_name','logo_url','window_days_before','window_days_after','is_active']
        .forEach(k => { if (document.getElementById(k)) document.getElementById(k).value = c[k] ?? ''; });
    renderRewards(j.data?.rewards || []);
}

function newCampaign() {
    document.getElementById('campaign_id').value = '0';
    document.getElementById('reward_campaign_id').value = '0';
    document.getElementById('campForm').reset();
    document.getElementById('is_active').value = '1';
    renderRewards([]);
}

function renderRewards(list) {
    const tb = document.querySelector('#rewardTable tbody');
    tb.innerHTML = '';
    list.forEach(r => {
        const ref = r.reward_type === 'mall_item' ? ('mall#' + r.mall_item_id)
            : (r.reward_type === 'vip' ? ('VIP' + r.vip_level) : ('badge#' + r.badge_id));
        const tr = document.createElement('tr');
        tr.innerHTML = `<td>${r.reward_id}</td><td>${r.reward_type}</td><td>${r.label}</td>
            <td>${r.display_value || ''}</td><td>${r.duration_days}</td><td>${ref}</td>
            <td><button class="btn btn-sm btn-danger" onclick="delReward(${r.reward_id})">Del</button></td>`;
        tb.appendChild(tr);
    });
}

async function loadRewards() {
    const id = parseInt(document.getElementById('reward_campaign_id').value || '0', 10);
    if (!id) { alert('Save/select campaign first'); return; }
    const j = await post('list_rewards', { campaign_id: id });
    renderRewards(j.data?.rewards || []);
}

async function delReward(id) {
    if (!confirm('Delete reward?')) return;
    await post('delete_reward', { reward_id: id });
    loadRewards();
}

document.getElementById('campForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    const extra = {};
    ['campaign_id','name','campaign_type','title','greeting_template','body_template','signoff','signoff_name','logo_url','window_days_before','window_days_after','is_active']
        .forEach(k => extra[k] = f[k]?.value ?? document.getElementById(k).value);
    extra.claim_once_per_year = 1;
    const j = await post('save_campaign', extra);
    if (j.status !== 'success') { alert(j.message || 'Failed'); return; }
    document.getElementById('campaign_id').value = j.data.campaign_id;
    document.getElementById('reward_campaign_id').value = j.data.campaign_id;
    await loadCampaignList();
    document.getElementById('campSelect').value = j.data.campaign_id;
    alert('Campaign saved #' + j.data.campaign_id);
});

document.getElementById('rewardForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const cid = parseInt(document.getElementById('reward_campaign_id').value || '0', 10);
    if (!cid) { alert('Save campaign first'); return; }
    const extra = {
        campaign_id: cid,
        reward_type: document.getElementById('reward_type').value,
        label: document.getElementById('label').value,
        display_value: document.getElementById('display_value').value,
        image_url: document.getElementById('image_url').value,
        mall_item_id: document.getElementById('mall_item_id').value || 0,
        vip_level: document.getElementById('vip_level').value || 0,
        badge_id: document.getElementById('badge_id').value || 0,
        duration_days: document.getElementById('duration_days').value || 7,
        sort_order: document.getElementById('sort_order').value || 0,
        is_active: 1,
    };
    const j = await post('save_reward', extra);
    if (j.status !== 'success') { alert(j.message || 'Failed'); return; }
    e.target.reset();
    document.getElementById('duration_days').value = 7;
    document.getElementById('reward_campaign_id').value = cid;
    toggleRewardFields();
    loadRewards();
});

toggleRewardFields();
loadCampaignList();
</script>
<?php foot(); ?>
