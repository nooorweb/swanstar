<?php
/**
 * Admin: Rooms-Tab Launch Popup Banners
 * Manage the popup banner carousel shown once per app-open on the Rooms tab.
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../app_config.php';
require_once __DIR__ . '/../../../../banner_redirect_helper.php';
require_once __DIR__ . '/../../../../rooms_launch_banner_helpers.php';

if (!check_access('banners')) {
    echo '<div class="container mt-5"><div class="alert alert-danger">You do not have permission to manage Rooms banners.</div></div>';
    foot();
    exit;
}

$BANNER_API_BASE = admin_banner_api_base_url();
$API_TOKEN       = '<CHANGE_ME>';
$GET_URL         = rtrim($BANNER_API_BASE, '/') . '/get_rooms_launch_banners.php?nocache=1&all=1';
$ADD_URL         = rtrim($BANNER_API_BASE, '/') . '/add_rooms_launch_banner.php';
$EDIT_URL        = rtrim($BANNER_API_BASE, '/') . '/edit_rooms_launch_banner.php';
$DELETE_URL      = rtrim($BANNER_API_BASE, '/') . '/delete_rooms_launch_banner.php';

// Fetch existing banners
$banners = [];
$ch = curl_init($GET_URL);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 20);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $API_TOKEN"]);
$raw      = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode === 200 && $raw) {
    $data = json_decode($raw, true);
    if (isset($data['status']) && $data['status'] === 'success') {
        $banners = $data['banners'] ?? [];
    }
}

head();
?>

<style>
.rlb-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 1rem;
}
.rlb-card {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    overflow: hidden;
    background: #fff;
    box-shadow: 0 4px 14px rgba(15,23,42,.06);
    position: relative;
}
.rlb-card img {
    width: 100%;
    height: 200px;
    object-fit: cover;
    display: block;
    background: #f1f5f9;
}
.rlb-badge {
    position: absolute;
    top: 8px;
    right: 8px;
}
.rlb-card-meta {
    padding: 0.5rem 0.65rem;
    font-size: 0.8rem;
    color: #475569;
    border-top: 1px solid #f1f5f9;
}
.rlb-card-actions {
    padding: 0.5rem 0.65rem;
    display: flex;
    gap: 0.4rem;
    justify-content: center;
    flex-wrap: wrap;
}
</style>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="mb-1">Rooms Launch Popup Banners</h3>
            <p class="text-muted mb-0 small">
                Shown once per app-open on the Rooms tab (<code>get_rooms_launch_banners.php</code>).
                Separate from the Home carousel and splash slider.
            </p>
        </div>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addRlbModal">
            + Add Banner
        </button>
    </div>

    <div id="rlbPageAlert"></div>

    <div class="card shadow-sm">
        <div class="card-body">
            <?php if (empty($banners)): ?>
                <div class="alert alert-info mb-0">
                    No Rooms launch banners yet.
                    <a href="#" data-bs-toggle="modal" data-bs-target="#addRlbModal">Add the first one.</a>
                </div>
            <?php else: ?>
                <div class="rlb-grid">
                    <?php foreach ($banners as $b): ?>
                        <?php
                            $img     = htmlspecialchars($b['image_url'] ?? $b['image_path'] ?? '', ENT_QUOTES);
                            $bid     = (int) ($b['id'] ?? 0);
                            $country = htmlspecialchars($b['country'] ?? 'Global', ENT_QUOTES);
                            $rurl    = htmlspecialchars($b['redirect_url'] ?? '', ENT_QUOTES);
                            $title   = htmlspecialchars($b['title'] ?? '', ENT_QUOTES);
                            $sort    = (int) ($b['sort_order'] ?? 0);
                            $active  = (int) ($b['is_active'] ?? 1);
                        ?>
                        <div class="rlb-card">
                            <img src="<?= $img ?>" alt="Banner" onerror="this.style.opacity='.3'">
                            <span class="rlb-badge badge <?= $active ? 'bg-success' : 'bg-secondary' ?>">
                                <?= $active ? 'Active' : 'Hidden' ?>
                            </span>
                            <div class="rlb-card-meta">
                                <?php if ($title !== ''): ?>
                                    <div class="fw-semibold mb-1"><?= $title ?></div>
                                <?php endif; ?>
                                <div>🌍 <?= $country ?></div>
                                <div>Order: <?= $sort ?></div>
                                <?php if ($rurl !== ''): ?>
                                    <div class="text-truncate"><a href="<?= $rurl ?>" target="_blank" rel="noopener">Link ↗</a></div>
                                <?php endif; ?>
                            </div>
                            <div class="rlb-card-actions">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-rlb-edit"
                                    data-id="<?= $bid ?>"
                                    data-title="<?= $title ?>"
                                    data-country="<?= $country ?>"
                                    data-url="<?= $rurl ?>"
                                    data-image="<?= $img ?>"
                                    data-sort="<?= $sort ?>"
                                    data-active="<?= $active ?>">
                                    Edit
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger btn-rlb-delete"
                                    data-id="<?= $bid ?>"
                                    data-title="<?= $title !== '' ? $title : "Banner #{$bid}" ?>">
                                    Delete
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Add Banner Modal -->
<div class="modal fade" id="addRlbModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Rooms Launch Banner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="addRlbForm" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Title <span class="text-muted">(optional)</span></label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Invite Friends">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Location (Country) *</label>
                        <input type="text" name="country" class="form-control" value="Global"
                            placeholder="Global or Pakistan, India, etc." required>
                        <div class="form-text">Global = all users. A country name = that country only.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Redirect URL <span class="text-muted">(optional)</span></label>
                        <input type="text" name="redirect_url" id="add_rlb_url" class="form-control" placeholder="https://...">
                        <div class="mt-1 d-flex gap-1 flex-wrap">
                            <button type="button" class="btn btn-sm rounded-pill py-1 px-2" style="font-size:11.5px; border:1px solid #c7d2fe; background:#f8faff; color:#1e293b; font-weight:500;" onclick="document.getElementById('add_rlb_url').value='https://swanstarvoice.online/cumulative_recharge.php?user_id={user_id}'">
                                + Cumulative Recharge URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-primary py-0 px-2" style="font-size:11px;" onclick="document.getElementById('add_rlb_url').value='https://swanstarvoice.online/game_king.php?user_id={user_id}'">
                                + Game King URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-info py-0 px-2" style="font-size:11px;" onclick="document.getElementById('add_rlb_url').value='https://swanstarvoice.online/weekly_stars_reward.php?user_id={user_id}'">
                                + Weekly Stars URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-warning py-0 px-2" style="font-size:11px;" onclick="document.getElementById('add_rlb_url').value='https://swanstarvoice.online/coins_seller.php?user_id={user_id}'">
                                + Coins Seller URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-success py-0 px-2" style="font-size:11px;" onclick="document.getElementById('add_rlb_url').value='https://swanstarvoice.online/agency_pk.php?user_id={user_id}'">
                                + Agency PK URL ({user_id})
                            </button>
                        </div>
                        <div class="form-text">For Cumulative Recharge, Game King, Weekly Stars, Coins Seller, and Agency PK, {user_id} is automatically replaced with the user's ID.</div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" class="form-control" value="0" min="0">
                            <div class="form-text">Lower = shown first (left).</div>
                        </div>
                        <div class="col">
                            <label class="form-label">Status</label>
                            <select name="is_active" class="form-select">
                                <option value="1">Active</option>
                                <option value="0">Hidden</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Banner Image *</label>
                        <input type="file" name="image" class="form-control" accept="image/*" required>
                        <div class="form-text">Max 5 MB. WebP, JPG, or PNG recommended.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="addRlbSubmitBtn">Upload Banner</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Banner Modal -->
<div class="modal fade" id="editRlbModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Rooms Launch Banner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="editRlbForm" enctype="multipart/form-data">
                <input type="hidden" name="id" id="edit_rlb_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Title <span class="text-muted">(optional)</span></label>
                        <input type="text" name="title" id="edit_rlb_title" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Location (Country) *</label>
                        <input type="text" name="country" id="edit_rlb_country" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Redirect URL</label>
                        <input type="text" name="redirect_url" id="edit_rlb_url" class="form-control">
                        <div class="mt-1 d-flex gap-1 flex-wrap">
                            <button type="button" class="btn btn-sm rounded-pill py-1 px-2" style="font-size:11.5px; border:1px solid #c7d2fe; background:#f8faff; color:#1e293b; font-weight:500;" onclick="document.getElementById('edit_rlb_url').value='https://swanstarvoice.online/cumulative_recharge.php?user_id={user_id}'">
                                + Cumulative Recharge URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-primary py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_rlb_url').value='https://swanstarvoice.online/game_king.php?user_id={user_id}'">
                                + Game King URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-info py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_rlb_url').value='https://swanstarvoice.online/weekly_stars_reward.php?user_id={user_id}'">
                                + Weekly Stars URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-warning py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_rlb_url').value='https://swanstarvoice.online/coins_seller.php?user_id={user_id}'">
                                + Coins Seller URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-success py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_rlb_url').value='https://swanstarvoice.online/agency_pk.php?user_id={user_id}'">
                                + Agency PK URL ({user_id})
                            </button>
                        </div>
                        <div class="form-text">For Cumulative Recharge, Game King, Weekly Stars, Coins Seller, and Agency PK, {user_id} is automatically replaced with the user's ID.</div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" id="edit_rlb_sort" class="form-control" min="0">
                        </div>
                        <div class="col">
                            <label class="form-label">Status</label>
                            <select name="is_active" id="edit_rlb_active" class="form-select">
                                <option value="1">Active</option>
                                <option value="0">Hidden</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Replace Image <span class="text-muted">(optional)</span></label>
                        <img id="edit_rlb_preview" src="" alt="Current banner"
                            style="width:100%;max-height:140px;object-fit:cover;border-radius:8px;margin-bottom:8px;display:block;">
                        <input type="file" name="image" id="edit_rlb_image" class="form-control" accept="image/*">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="editRlbSubmitBtn">Update Banner</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const API_BASE  = (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.bannerApiBaseUrl) || window.location.origin;
    const API_TOKEN = <?= json_encode($API_TOKEN) ?>;
    const ADD_URL   = API_BASE + '/add_rooms_launch_banner.php';
    const EDIT_URL  = API_BASE + '/edit_rooms_launch_banner.php';
    const DEL_URL   = API_BASE + '/delete_rooms_launch_banner.php';

    function showAlert(msg, type) {
        document.getElementById('rlbPageAlert').innerHTML =
            '<div class="alert alert-' + type + ' alert-dismissible fade show">' +
            msg + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }

    function postForm(url, formEl, submitBtn, onDone) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Saving…';
        fetch(url, {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + API_TOKEN },
            body: new FormData(formEl)
        })
        .then(r => r.json())
        .then(onDone)
        .catch(() => {
            showAlert('Network error. Please try again.', 'danger');
            submitBtn.disabled = false;
            submitBtn.textContent = 'Save';
        });
    }

    // ── Add ──────────────────────────────────────────────────────────────────
    document.getElementById('addRlbForm').addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('addRlbSubmitBtn');
        postForm(ADD_URL, this, btn, function (res) {
            if (res.status === 'success') {
                location.reload();
            } else {
                showAlert(res.message || 'Upload failed', 'danger');
                btn.disabled = false;
                btn.textContent = 'Upload Banner';
                bootstrap.Modal.getInstance(document.getElementById('addRlbModal')).hide();
            }
        });
    });

    // ── Edit ─────────────────────────────────────────────────────────────────
    document.querySelectorAll('.btn-rlb-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit_rlb_id').value      = btn.dataset.id      || '';
            document.getElementById('edit_rlb_title').value   = btn.dataset.title   || '';
            document.getElementById('edit_rlb_country').value = btn.dataset.country || 'Global';
            document.getElementById('edit_rlb_url').value     = btn.dataset.url     || '';
            document.getElementById('edit_rlb_sort').value    = btn.dataset.sort    || '0';
            document.getElementById('edit_rlb_active').value  = btn.dataset.active  || '1';
            document.getElementById('edit_rlb_preview').src   = btn.dataset.image   || '';
            document.getElementById('edit_rlb_image').value   = '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('editRlbModal')).show();
        });
    });

    document.getElementById('editRlbForm').addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('editRlbSubmitBtn');
        postForm(EDIT_URL, this, btn, function (res) {
            if (res.status === 'success') {
                location.reload();
            } else {
                showAlert(res.message || 'Update failed', 'danger');
                btn.disabled = false;
                btn.textContent = 'Update Banner';
                bootstrap.Modal.getInstance(document.getElementById('editRlbModal')).hide();
            }
        });
    });

    // ── Delete ───────────────────────────────────────────────────────────────
    document.querySelectorAll('.btn-rlb-delete').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!confirm('Delete "' + btn.dataset.title + '"? This cannot be undone.')) return;
            const body = new URLSearchParams();
            body.append('id', btn.dataset.id || '');
            fetch(DEL_URL, {
                method:  'POST',
                headers: { 'Authorization': 'Bearer ' + API_TOKEN, 'Content-Type': 'application/x-www-form-urlencoded' },
                body:    body.toString()
            }).then(r => r.json()).then(function (res) {
                if (res.status === 'success') location.reload();
                else showAlert(res.message || 'Delete failed', 'danger');
            });
        });
    });
})();
</script>

<?php foot(); ?>
