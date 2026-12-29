<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../app_config.php';
require_once __DIR__ . '/../../../../banner_redirect_helper.php';

if (!check_access('banners')) {
    echo '<div class="container mt-5"><div class="alert alert-danger">You do not have permission to manage home slider.</div></div>';
    foot();
    exit;
}

$BANNER_API_BASE = admin_banner_api_base_url();
$API_TOKEN = '<CHANGE_ME>';

require_once __DIR__ . '/../../../../home_banner_helpers.php';
$banners = home_banner_fetch_rows($conn);

head();
?>

<style>
.slider-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 1.25rem;
}
.slider-card {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    overflow: hidden;
    background: #fff;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.06);
    display: flex;
    flex-direction: column;
}
.slider-card img {
    width: 100%;
    height: 180px;
    object-fit: cover;
    display: block;
    background: #f1f5f9;
}
.slider-card-body {
    padding: 0.65rem;
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 0.35rem;
}
.slider-card-actions {
    padding: 0.5rem 0.65rem 0.65rem;
    display: flex;
    gap: 0.4rem;
    justify-content: center;
    border-top: 1px solid #f1f5f9;
}
.slider-upload-box {
    border: 2px dashed #d4a853;
    border-radius: 12px;
    min-height: 220px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    background: #fffdf8;
    cursor: pointer;
    transition: background 0.2s ease;
}
.slider-upload-box:hover { background: #fff8e8; }
</style>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="mb-1">Home Screen Slider</h3>
            <p class="text-muted mb-0 small">Home carousel slider banners with optional tap redirect link (<code>get_home_banners.php</code>).</p>
        </div>
        <button type="button" class="btn btn-warning" onclick="openSliderUploadModal()">
            + Upload Slider Banner
        </button>
    </div>

    <div id="sliderPageAlert"></div>

    <input type="file" id="slider_image_input" accept="image/*" class="d-none">

    <div class="card shadow-sm">
        <div class="card-body">
            <?php if (empty($banners)): ?>
                <label class="slider-upload-box w-100 mb-0" for="slider_image_input">
                    <span class="mdi mdi-image-plus" style="font-size:2rem;color:#d4a853;"></span>
                    <span class="mt-2 text-muted">Click to upload first slider banner</span>
                </label>
            <?php else: ?>
                <div class="slider-grid">
                    <?php foreach ($banners as $banner): ?>
                        <?php
                        $img = $banner['image_url'] ?? $banner['image_path'] ?? '';
                        $linkUrl = $banner['redirect_url'] ?? $banner['link'] ?? '';
                        $countryVal = $banner['location'] ?? $banner['country'] ?? 'Global';
                        ?>
                        <div class="slider-card">
                            <img src="<?= htmlspecialchars($img) ?>" alt="Slider" onerror="this.style.opacity='.4'">
                            <div class="slider-card-body">
                                <div class="small text-center fw-bold text-dark">
                                    <span class="badge bg-light text-dark border"><?= htmlspecialchars($countryVal) ?></span>
                                </div>
                                <div class="small text-center text-truncate" style="min-height: 20px;">
                                    <?php if ($linkUrl !== ''): ?>
                                        <a href="<?= htmlspecialchars($linkUrl) ?>" target="_blank" rel="noopener" class="text-decoration-none text-primary" title="<?= htmlspecialchars($linkUrl) ?>">
                                            <i class="mdi mdi-link-variant me-1"></i><?= htmlspecialchars($linkUrl) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted"><i class="mdi mdi-link-variant-off me-1"></i>No link</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="slider-card-actions">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-slider"
                                    data-banner-id="<?= (int) ($banner['id'] ?? 0) ?>"
                                    data-country="<?= htmlspecialchars($countryVal, ENT_QUOTES) ?>"
                                    data-image="<?= htmlspecialchars($img, ENT_QUOTES) ?>"
                                    data-url="<?= htmlspecialchars($linkUrl, ENT_QUOTES) ?>">
                                    Edit
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary btn-replace-slider"
                                    data-banner-id="<?= (int) ($banner['id'] ?? 0) ?>" title="Quick replace image">
                                    Replace
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger btn-delete-slider"
                                    data-banner-id="<?= (int) ($banner['id'] ?? 0) ?>">
                                    Delete
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <label class="slider-upload-box" for="slider_image_input" style="min-height:220px;">
                        <span class="mdi mdi-plus" style="font-size:1.5rem;color:#d4a853;"></span>
                        <span class="text-muted small mt-1">Add banner</span>
                    </label>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<input type="file" id="replace_image_input" accept="image/*" class="d-none">
<input type="hidden" id="replace_banner_id" value="">

<!-- Upload Modal -->
<div class="modal fade" id="sliderUploadModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Upload Slider Banner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-bold">Location (Country) *</label>
                    <input type="text" id="slider_country_input" class="form-control" value="Global" placeholder="Global or Pakistan, India, etc.">
                    <div class="form-text">Global = all users. Country name = only that country.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Redirect URL <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="text" id="slider_redirect_input" class="form-control" placeholder="https://... or in-app link">
                    <div class="mt-1 d-flex gap-1 flex-wrap">
                        <button type="button" class="btn btn-sm rounded-pill py-1 px-2" style="font-size:11.5px; border:1px solid #c7d2fe; background:#f8faff; color:#1e293b; font-weight:500;" onclick="document.getElementById('slider_redirect_input').value='https://swanstarvoice.online/cumulative_recharge.php?user_id={user_id}'">
                            + Cumulative Recharge URL ({user_id})
                        </button>
                        <button type="button" class="btn btn-outline-primary py-0 px-2" style="font-size:11px;" onclick="document.getElementById('slider_redirect_input').value='https://swanstarvoice.online/game_king.php?user_id={user_id}'">
                            + Game King URL ({user_id})
                        </button>
                        <button type="button" class="btn btn-outline-info py-0 px-2" style="font-size:11px;" onclick="document.getElementById('slider_redirect_input').value='https://swanstarvoice.online/weekly_stars_reward.php?user_id={user_id}'">
                            + Weekly Stars URL ({user_id})
                        </button>
                        <button type="button" class="btn btn-outline-warning py-0 px-2" style="font-size:11px;" onclick="document.getElementById('slider_redirect_input').value='https://swanstarvoice.online/coins_seller.php?user_id={user_id}'">
                            + Coins Seller URL ({user_id})
                        </button>
                        <button type="button" class="btn btn-outline-success py-0 px-2" style="font-size:11px;" onclick="document.getElementById('slider_redirect_input').value='https://swanstarvoice.online/agency_pk.php?user_id={user_id}'">
                            + Agency PK URL ({user_id})
                        </button>
                        <button type="button" class="btn btn-outline-dark py-0 px-2" style="font-size:11px;" onclick="document.getElementById('slider_redirect_input').value='https://swanstarvoice.online/official_ranking.php?user_id={user_id}'">
                            + Official Ranking URL ({user_id})
                        </button>
                    </div>
                    <div class="form-text">For Cumulative Recharge, Game King, Weekly Stars, Coins Seller, Agency PK, and Official Ranking, {user_id} is automatically replaced with the user's ID.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Banner Image *</label>
                    <input type="file" id="slider_modal_image_input" accept="image/*" class="form-control">
                    <div class="form-text">PNG, JPG, or WebP up to 10 MB.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning" id="slider_upload_submit_btn">Upload Banner</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="sliderEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Slider Banner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="sliderEditForm" enctype="multipart/form-data">
                <input type="hidden" name="id" id="edit_slider_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Location (Country) *</label>
                        <input type="text" name="country" id="edit_slider_country" class="form-control" required placeholder="Global or country name">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Redirect URL <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" name="redirect_url" id="edit_slider_redirect" class="form-control" placeholder="https://...">
                        <div class="mt-1 d-flex gap-1 flex-wrap">
                            <button type="button" class="btn btn-sm rounded-pill py-1 px-2" style="font-size:11.5px; border:1px solid #c7d2fe; background:#f8faff; color:#1e293b; font-weight:500;" onclick="document.getElementById('edit_slider_redirect').value='https://swanstarvoice.online/cumulative_recharge.php?user_id={user_id}'">
                                + Cumulative Recharge URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-primary py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_slider_redirect').value='https://swanstarvoice.online/game_king.php?user_id={user_id}'">
                                + Game King URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-info py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_slider_redirect').value='https://swanstarvoice.online/weekly_stars_reward.php?user_id={user_id}'">
                                + Weekly Stars URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-warning py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_slider_redirect').value='https://swanstarvoice.online/coins_seller.php?user_id={user_id}'">
                                + Coins Seller URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-success py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_slider_redirect').value='https://swanstarvoice.online/agency_pk.php?user_id={user_id}'">
                                + Agency PK URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-dark py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_slider_redirect').value='https://swanstarvoice.online/official_ranking.php?user_id={user_id}'">
                                + Official Ranking URL ({user_id})
                            </button>
                        </div>
                        <div class="form-text">For Cumulative Recharge, Game King, Weekly Stars, Coins Seller, Agency PK, and Official Ranking, {user_id} is automatically replaced with the user's ID.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Banner Image (optional)</label><br>
                        <img id="edit_slider_preview" src="" alt="Banner Preview" style="width:140px;height:80px;object-fit:cover;border-radius:6px;margin-bottom:10px;background:#f1f5f9;display:block;">
                        <input type="file" name="image" id="edit_slider_image" class="form-control" accept="image/*">
                        <div class="form-text">Leave blank to keep existing image. PNG, JPG, or WebP up to 10 MB.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="edit_slider_submit_btn">Update Slider Banner</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const API_BASE = window.location.origin;
    const API_TOKEN = <?= json_encode($API_TOKEN) ?>;

    function uploadImage(file, url, extraFields, onDone) {
        const formData = new FormData();
        if (file) {
            formData.append('image', file);
        }
        if (extraFields) {
            Object.keys(extraFields).forEach(function (k) { formData.append(k, extraFields[k]); });
        }
        formData.append('api_token', API_TOKEN);
        const reqUrl = url + (url.indexOf('?') === -1 ? '?' : '&') + 'api_token=' + encodeURIComponent(API_TOKEN);
        fetch(reqUrl, {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + API_TOKEN },
            body: formData
        }).then(function (r) { return r.json(); }).then(onDone);
    }

    window.openSliderUploadModal = function () {
        const modal = new bootstrap.Modal(document.getElementById('sliderUploadModal'));
        modal.show();
    };

    window._pendingSliderFile = null;

    document.getElementById('slider_image_input').addEventListener('change', function (e) {
        const file = e.target.files[0];
        if (!file) return;
        window._pendingSliderFile = file;
        openSliderUploadModal();
        e.target.value = '';
    });

    document.getElementById('slider_upload_submit_btn').addEventListener('click', function () {
        const file = window._pendingSliderFile || document.getElementById('slider_modal_image_input').files[0];
        if (!file) {
            alert('Please choose an image');
            return;
        }
        if (file.size > 10 * 1024 * 1024) {
            alert('Image must be 10 MB or smaller');
            return;
        }
        const countryVal = document.getElementById('slider_country_input').value.trim() || 'Global';
        const redirectVal = document.getElementById('slider_redirect_input').value.trim();

        const btn = document.getElementById('slider_upload_submit_btn');
        btn.disabled = true;
        btn.textContent = 'Uploading...';

        uploadImage(file, API_BASE + '/add_home_slider_banner.php', {
            country: countryVal,
            redirect_url: redirectVal
        }, function (res) {
            btn.disabled = false;
            btn.textContent = 'Upload Banner';
            if (res.status === 'success') {
                location.reload();
            } else {
                alert(res.message || 'Upload failed');
            }
        });
        window._pendingSliderFile = null;
    });

    // Edit Slider Banner modal handler
    document.querySelectorAll('.btn-edit-slider').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit_slider_id').value = btn.dataset.bannerId || '';
            document.getElementById('edit_slider_country').value = btn.dataset.country || 'Global';
            document.getElementById('edit_slider_redirect').value = btn.dataset.url || '';
            document.getElementById('edit_slider_preview').src = btn.dataset.image || '';
            document.getElementById('edit_slider_image').value = '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('sliderEditModal')).show();
        });
    });

    document.getElementById('sliderEditForm').addEventListener('submit', function (e) {
        e.preventDefault();
        const editFile = document.getElementById('edit_slider_image').files[0];
        if (editFile && editFile.size > 10 * 1024 * 1024) {
            alert('Image must be 10 MB or smaller');
            return;
        }
        const btn = document.getElementById('edit_slider_submit_btn');
        btn.disabled = true;
        btn.textContent = 'Updating...';

        const formData = new FormData(this);
        formData.append('api_token', API_TOKEN);
        const reqUrl = API_BASE + '/edit_home_slider_banner.php?api_token=' + encodeURIComponent(API_TOKEN);
        fetch(reqUrl, {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + API_TOKEN },
            body: formData
        }).then(function (r) { return r.json(); }).then(function (res) {
            btn.disabled = false;
            btn.textContent = 'Update Slider Banner';
            if (res.status === 'success') {
                bootstrap.Modal.getInstance(document.getElementById('sliderEditModal')).hide();
                location.reload();
            } else {
                alert(res.message || 'Update failed');
            }
        }).catch(function (err) {
            btn.disabled = false;
            btn.textContent = 'Update Slider Banner';
            alert('Request error: ' + err.message);
        });
    });

    // Quick replace image
    let replaceId = '';
    document.querySelectorAll('.btn-replace-slider').forEach(function (btn) {
        btn.addEventListener('click', function () {
            replaceId = btn.dataset.bannerId || '';
            document.getElementById('replace_banner_id').value = replaceId;
            document.getElementById('replace_image_input').click();
        });
    });

    document.getElementById('replace_image_input').addEventListener('change', function (e) {
        const file = e.target.files[0];
        const id = document.getElementById('replace_banner_id').value;
        if (!file || !id) return;
        if (file.size > 10 * 1024 * 1024) {
            alert('Image must be 10 MB or smaller');
            e.target.value = '';
            return;
        }
        uploadImage(file, API_BASE + '/edit_home_slider_banner.php', { id: id }, function (res) {
            if (res.status === 'success') location.reload();
            else alert(res.message || 'Replace failed');
        });
        e.target.value = '';
    });

    // Delete
    document.querySelectorAll('.btn-delete-slider').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!confirm('Delete this slider banner?')) return;
            const body = new URLSearchParams();
            body.append('id', btn.dataset.bannerId || '');
            body.append('api_token', API_TOKEN);
            const reqUrl = API_BASE + '/delete_home_slider_banner.php?api_token=' + encodeURIComponent(API_TOKEN);
            fetch(reqUrl, {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + API_TOKEN, 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res.status === 'success') location.reload();
                else alert(res.message || 'Delete failed');
            });
        });
    });
})();
</script>

<?php foot(); ?>
