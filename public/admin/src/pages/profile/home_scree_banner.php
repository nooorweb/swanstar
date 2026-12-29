<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../app_config.php';
require_once __DIR__ . '/../../../../banner_redirect_helper.php';

if (!check_access('banners')) {
    echo '<div class="container mt-5"><div class="alert alert-danger">You do not have permission to manage banners.</div></div>';
    foot();
    exit;
}

$BANNER_API_BASE = admin_banner_api_base_url();
$API_BASE = $BANNER_API_BASE;
$API_URL = rtrim($API_BASE, '/') . '/banner.php';
$GET_BANNERS_URL = rtrim($API_BASE, '/') . '/get_user_banners.php?nocache=1';
$EDIT_URL = rtrim($API_BASE, '/') . '/edit_home_banner.php';
$DELETE_URL = rtrim($API_BASE, '/') . '/delete_home_banner.php';
$API_TOKEN = '<CHANGE_ME>';
$BANNER_PUBLIC_BASE = rtrim(banner_app_base_url(), '/');
$UPLOAD_PATH = banner_upload_filesystem_dir();

if (!is_dir($UPLOAD_PATH)) {
    @mkdir($UPLOAD_PATH, 0755, true);
}

$responseMessage = '';

banner_ensure_schema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_banner'])) {
    $country = trim($_POST['country'] ?? '');
    $redirect_url = trim($_POST['redirect_url'] ?? '');
    $image_path = '';
    $audio_path = '';
    $uploadError = '';

    if (!empty($_FILES['image']['name'])) {
        if (!empty($_FILES['image']['error']) && (int) $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $uploadError = 'Image upload failed (error code ' . (int) $_FILES['image']['error'] . ').';
        } elseif ((int) ($_FILES['image']['size'] ?? 0) > 10 * 1024 * 1024) {
            $uploadError = 'Image must be 10 MB or smaller.';
        } else {
            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($_FILES['image']['name']));
            $fileName = time() . '_' . $safeName;
            $targetFilePath = $UPLOAD_PATH . $fileName;

            if (@move_uploaded_file($_FILES['image']['tmp_name'], $targetFilePath)) {
                $image_path = $BANNER_PUBLIC_BASE . '/admin/src/assets/banners/' . $fileName;
            } else {
                $uploadError = 'Could not save image. Check folder permissions on assets/banners.';
            }
        }
    } else {
        $uploadError = 'Please choose a banner image.';
    }

    if ($uploadError === '' && !empty($_FILES['audio']['name'])) {
        if (!empty($_FILES['audio']['error']) && (int) $_FILES['audio']['error'] !== UPLOAD_ERR_OK) {
            $uploadError = 'Audio upload failed (error code ' . (int) $_FILES['audio']['error'] . ').';
        } elseif ((int) ($_FILES['audio']['size'] ?? 0) > 25 * 1024 * 1024) {
            $uploadError = 'Audio must be 25 MB or smaller.';
        } else {
            $allowedAudioExt = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'mpeg'];
            $ext = strtolower(pathinfo($_FILES['audio']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedAudioExt, true)) {
                $uploadError = 'Invalid audio format. Allowed: MP3, WAV, OGG, M4A, AAC.';
            } else {
                $safeAudioName = 'audio_' . time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($_FILES['audio']['name']));
                $targetAudioPath = $UPLOAD_PATH . $safeAudioName;
                if (@move_uploaded_file($_FILES['audio']['tmp_name'], $targetAudioPath)) {
                    $audio_path = $BANNER_PUBLIC_BASE . '/admin/src/assets/banners/' . $safeAudioName;
                } else {
                    $uploadError = 'Could not save audio. Check folder permissions on assets/banners.';
                }
            }
        }
    }

    if ($uploadError !== '') {
        $responseMessage = "<div class='alert alert-danger'>" . htmlspecialchars($uploadError) . "</div>";
    } elseif ($country && $image_path) {
        $postData = [
            'country' => $country,
            'image_path' => $image_path,
            'audio_path' => $audio_path,
            'redirect_url' => $redirect_url,
        ];

        $ch = curl_init($API_URL);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $API_TOKEN"]);
        $apiResponse = curl_exec($ch);
        curl_close($ch);

        $result = json_decode((string) $apiResponse, true);
        if (isset($result['status']) && $result['status'] === 'success') {
            header('Location: ' . strtok($_SERVER['REQUEST_URI'] ?? '', '?') . '?added=1');
            exit;
        }
        $responseMessage = "<div class='alert alert-danger'>" . htmlspecialchars($result['message'] ?? 'Could not save banner.') . "</div>";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_banner'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $country = trim((string) ($_POST['country'] ?? ''));
    // Save redirect_url exactly as the admin typed it — do NOT normalize here.
    // normalize_banner_redirect_url() is for mobile-app output only.
    // Normalizing on save silently wipes or rewrites valid URLs.
    $redirect_url = trim((string) ($_POST['redirect_url'] ?? ''));
    if ($redirect_url === '#') {
        $redirect_url = '';
    }
    $remove_audio = !empty($_POST['remove_audio']);

    if ($id > 0 && $country !== '') {
        $check = $conn->query("SELECT * FROM banners WHERE id = '$id'");
        if ($check && $check->num_rows > 0) {
            $row = $check->fetch_assoc();
            $image_path = $row['image_path'];
            $audio_path = $row['audio_path'] ?? '';

            if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($_FILES['image']['name']));
                $fileName = time() . '_' . $safeName;
                $targetFilePath = $UPLOAD_PATH . $fileName;
                if (@move_uploaded_file($_FILES['image']['tmp_name'], $targetFilePath)) {
                    $image_path = $BANNER_PUBLIC_BASE . '/admin/src/assets/banners/' . $fileName;
                }
            }

            if ($remove_audio) {
                $audio_path = '';
            } elseif (!empty($_FILES['audio']['name']) && $_FILES['audio']['error'] === UPLOAD_ERR_OK) {
                $allowedAudioExt = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'mpeg'];
                $ext = strtolower(pathinfo($_FILES['audio']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedAudioExt, true)) {
                    $safeAudioName = 'audio_' . time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($_FILES['audio']['name']));
                    $targetAudioPath = $UPLOAD_PATH . $safeAudioName;
                    if (@move_uploaded_file($_FILES['audio']['tmp_name'], $targetAudioPath)) {
                        $audio_path = $BANNER_PUBLIC_BASE . '/admin/src/assets/banners/' . $safeAudioName;
                    }
                }
            }

            $countryEsc = $conn->real_escape_string($country);
            $imageEsc = $conn->real_escape_string($image_path);
            $redirectEsc = $conn->real_escape_string($redirect_url);
            $audioSql = ($audio_path !== '') ? ("'" . $conn->real_escape_string($audio_path) . "'") : "NULL";

            $conn->query("
                UPDATE banners
                SET country = '$countryEsc',
                    image_path = '$imageEsc',
                    audio_path = $audioSql,
                    redirect_url = '$redirectEsc'
                WHERE id = '$id'
            ");

            banner_api_clear_cache();
            header('Location: ' . strtok($_SERVER['REQUEST_URI'] ?? '', '?') . '?updated=1');
            exit;
        }
    }
}

if (!empty($_GET['added'])) {
    $responseMessage = "<div class='alert alert-success'>Banner added successfully.</div>";
}
if (!empty($_GET['updated'])) {
    $responseMessage = "<div class='alert alert-success'>Banner updated successfully.</div>";
}

$banners = [];
$res = $conn->query("SELECT * FROM banners ORDER BY id DESC");
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $banners[] = $row;
    }
}

head();
?>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="mb-1">Banners</h3>
            <p class="text-muted mb-0 small">App banners (staff form, payment links, etc.) — home slider is a separate section.</p>
        </div>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addBannerModal">
            + Add New Banner
        </button>
    </div>

    <?= $responseMessage ?>

    <div class="card shadow-sm">
        <div class="card-body">
            <h5 class="card-title">All Banners</h5>
            <?php if (empty($banners)): ?>
                <div class="alert alert-info mb-0">No banners found. Add your first banner.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-bordered align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Location</th>
                                <th>Image</th>
                                <th>Music</th>
                                <th>Redirect URL</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($banners as $index => $banner): 
                                $bannerAudio = trim((string) ($banner['audio_path'] ?? ''));
                                $hasAudio = ($bannerAudio !== '');
                                $audioUrl = $hasAudio ? normalize_banner_audio_url($bannerAudio, $BANNER_PUBLIC_BASE) : '';
                            ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td><strong><?= htmlspecialchars($banner['location'] ?? $banner['country'] ?? 'Global') ?></strong></td>
                                    <td>
                                        <?php if (!empty($banner['image_path'])): ?>
                                            <img src="<?= htmlspecialchars($banner['image_path']) ?>" alt="Banner" style="width:100px;height:60px;object-fit:cover;border-radius:5px;">
                                        <?php else: ?>
                                            <span class="text-muted">No Image</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($hasAudio && $audioUrl !== ''): ?>
                                            <div class="d-flex flex-column gap-1">
                                                <span class="badge bg-success text-white py-1 px-2" style="font-size:11px; width:fit-content; border-radius:4px;">
                                                    <i class="mdi mdi-music-note"></i> Music Active
                                                </span>
                                                <audio controls preload="none" src="<?= htmlspecialchars($audioUrl) ?>" style="height:28px; width:160px;"></audio>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border py-1 px-2" style="font-size:11px; border-radius:4px;">
                                                <i class="mdi mdi-volume-off"></i> No Music
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($banner['redirect_url'])): ?>
                                            <a href="<?= htmlspecialchars($banner['redirect_url']) ?>" target="_blank" rel="noopener" class="text-truncate d-inline-block" style="max-width:200px;">
                                                <?= htmlspecialchars($banner['redirect_url']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-2 flex-wrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-edit"
                                                data-banner-id="<?= (int) ($banner['id'] ?? 0) ?>"
                                                data-country="<?= htmlspecialchars($banner['country'] ?? '', ENT_QUOTES) ?>"
                                                data-image="<?= htmlspecialchars($banner['image_path'] ?? '', ENT_QUOTES) ?>"
                                                data-audio="<?= htmlspecialchars($audioUrl, ENT_QUOTES) ?>"
                                                data-url="<?= htmlspecialchars($banner['redirect_url'] ?? '', ENT_QUOTES) ?>">
                                                Edit
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger btn-delete"
                                                data-banner-id="<?= (int) ($banner['id'] ?? 0) ?>"
                                                data-country="<?= htmlspecialchars($banner['country'] ?? '', ENT_QUOTES) ?>">
                                                Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="addBannerModal" tabindex="-1" aria-labelledby="addBannerModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addBannerModalLabel">Add New Banner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="bannerForm">
                <input type="hidden" name="add_banner" value="1">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="country" class="form-label">Location (Country) *</label>
                        <input type="text" name="country" id="country" class="form-control" required placeholder="Global or Pakistan, India, etc.">
                        <div class="form-text">Use <strong>Global</strong> for all countries, or a specific country name for country-based visibility.</div>
                    </div>
                    <div class="mb-3">
                        <label for="redirect_url" class="form-label">Redirect URL <span class="text-muted">(optional)</span></label>
                        <input type="text" name="redirect_url" id="redirect_url" class="form-control" placeholder="https://...">
                        <div class="mt-1 d-flex gap-1 flex-wrap">
                            <button type="button" class="btn btn-sm rounded-pill py-1 px-2" style="font-size:11.5px; border:1px solid #c7d2fe; background:#f8faff; color:#1e293b; font-weight:500;" onclick="document.getElementById('redirect_url').value='https://swanstarvoice.online/cumulative_recharge.php?user_id={user_id}'">
                                + Cumulative Recharge URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-primary py-0 px-2" style="font-size:11px;" onclick="document.getElementById('redirect_url').value='https://swanstarvoice.online/game_king.php?user_id={user_id}'">
                                + Game King URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-info py-0 px-2" style="font-size:11px;" onclick="document.getElementById('redirect_url').value='https://swanstarvoice.online/weekly_stars_reward.php?user_id={user_id}'">
                                + Weekly Stars URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-warning py-0 px-2" style="font-size:11px;" onclick="document.getElementById('redirect_url').value='https://swanstarvoice.online/coins_seller.php?user_id={user_id}'">
                                + Coins Seller URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-success py-0 px-2" style="font-size:11px;" onclick="document.getElementById('redirect_url').value='https://swanstarvoice.online/agency_pk.php?user_id={user_id}'">
                                + Agency PK URL ({user_id})
                            </button>
                        </div>
                        <div class="form-text">For Cumulative Recharge, Game King, Weekly Stars, Coins Seller, and Agency PK, {user_id} is automatically replaced with the user's ID.</div>
                    </div>
                    <div class="mb-3">
                        <label for="image" class="form-label">Banner Image *</label>
                        <input type="file" name="image" id="image" class="form-control" accept="image/*" required>
                    </div>
                    <div class="mb-3">
                        <label for="audio" class="form-label">Background Music <span class="text-muted">(optional, MP3/WAV/AAC)</span></label>
                        <input type="file" name="audio" id="audio" class="form-control" accept="audio/*,.mp3,.wav,.ogg,.m4a,.aac">
                        <div class="form-text">Optional audio for linked pages (e.g. Cumulative Recharge). Uploading music here will automatically play it on the event page.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Upload Banner</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editBannerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Banner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="editBannerForm" method="POST" enctype="multipart/form-data" action="">
                <input type="hidden" name="update_banner" value="1">
                <div class="modal-body">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="mb-3">
                        <label for="edit_country" class="form-label">Location (Country) *</label>
                        <input type="text" name="country" id="edit_country" class="form-control" required placeholder="Global or country name">
                    </div>
                    <div class="mb-3">
                        <label for="edit_redirect_url" class="form-label">Redirect URL <span class="text-muted">(leave empty for no action)</span></label>
                        <input type="text" name="redirect_url" id="edit_redirect_url" class="form-control" placeholder="https://... or empty">
                        <div class="mt-1 d-flex gap-1 flex-wrap">
                            <button type="button" class="btn btn-sm rounded-pill py-1 px-2" style="font-size:11.5px; border:1px solid #c7d2fe; background:#f8faff; color:#1e293b; font-weight:500;" onclick="document.getElementById('edit_redirect_url').value='https://swanstarvoice.online/cumulative_recharge.php?user_id={user_id}'">
                                + Cumulative Recharge URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-primary py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_redirect_url').value='https://swanstarvoice.online/game_king.php?user_id={user_id}'">
                                + Game King URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-info py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_redirect_url').value='https://swanstarvoice.online/weekly_stars_reward.php?user_id={user_id}'">
                                + Weekly Stars URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-warning py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_redirect_url').value='https://swanstarvoice.online/coins_seller.php?user_id={user_id}'">
                                + Coins Seller URL ({user_id})
                            </button>
                            <button type="button" class="btn btn-outline-success py-0 px-2" style="font-size:11px;" onclick="document.getElementById('edit_redirect_url').value='https://swanstarvoice.online/agency_pk.php?user_id={user_id}'">
                                + Agency PK URL ({user_id})
                            </button>
                        </div>
                        <div class="form-text">For Cumulative Recharge, Game King, Weekly Stars, Coins Seller, and Agency PK, {user_id} is automatically replaced with the user's ID.</div>
                    </div>
                    <div class="mb-3">
                        <label for="edit_image" class="form-label">Banner Image (optional)</label><br>
                        <img id="current_image_preview" src="" alt="Banner" style="width:120px;height:72px;object-fit:cover;border-radius:5px;margin-bottom:10px;">
                        <input type="file" name="image" id="edit_image" class="form-control" accept="image/*">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Background Music <span class="text-muted">(optional)</span></label>
                        
                        <!-- Active music preview and remove control -->
                        <div id="edit_audio_current_wrap" class="p-2 mb-2 rounded bg-light border" style="display:none;">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="small fw-bold text-dark">
                                    <i class="mdi mdi-music-note me-1 text-primary"></i> Current Music
                                </span>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="remove_audio" id="edit_remove_audio" value="1">
                                    <label class="form-check-label text-danger small fw-semibold" for="edit_remove_audio">Remove Music</label>
                                </div>
                            </div>
                            <audio id="edit_audio_preview" controls preload="none" src="" style="width:100%;height:32px;"></audio>
                            <div id="edit_remove_audio_hint" class="small text-danger mt-1" style="display:none;">
                                Music will be removed when you save this banner.
                            </div>
                        </div>

                        <label for="edit_audio" class="form-label small text-muted">Upload / Replace Music:</label>
                        <input type="file" name="audio" id="edit_audio" class="form-control" accept="audio/*,.mp3,.wav,.ogg,.m4a,.aac">
                        <div class="form-text">Choose a file to replace existing music, or leave blank to keep current music. Check "Remove Music" above to remove existing audio.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="edit_submit_btn">Update Banner</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const API_BASE = window.location.origin;
    const API_TOKEN = <?= json_encode($API_TOKEN) ?>;
    const EDIT_URL = '/edit_home_banner.php';
    const DELETE_URL = '/delete_home_banner.php';

    document.querySelectorAll('.btn-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit_id').value = btn.dataset.bannerId || '';
            document.getElementById('edit_country').value = btn.dataset.country || '';
            document.getElementById('edit_redirect_url').value = btn.dataset.url || '';
            document.getElementById('current_image_preview').src = btn.dataset.image || '';

            // Audio preview & remove toggle setup
            const audioUrl = btn.dataset.audio || '';
            const audioWrap = document.getElementById('edit_audio_current_wrap');
            const audioPlayer = document.getElementById('edit_audio_preview');
            const removeCheck = document.getElementById('edit_remove_audio');
            const removeHint = document.getElementById('edit_remove_audio_hint');
            const audioInput = document.getElementById('edit_audio');

            if (audioInput) audioInput.value = '';
            if (removeCheck) removeCheck.checked = false;
            if (removeHint) removeHint.style.display = 'none';

            if (audioUrl !== '') {
                audioWrap.style.display = 'block';
                audioPlayer.src = audioUrl;
                audioPlayer.style.opacity = '1';
            } else {
                audioWrap.style.display = 'none';
                audioPlayer.src = '';
            }

            bootstrap.Modal.getOrCreateInstance(document.getElementById('editBannerModal')).show();
        });
    });

    const removeCheckEl = document.getElementById('edit_remove_audio');
    if (removeCheckEl) {
        removeCheckEl.addEventListener('change', function () {
            const hint = document.getElementById('edit_remove_audio_hint');
            const audioPlayer = document.getElementById('edit_audio_preview');
            if (this.checked) {
                if (hint) hint.style.display = 'block';
                if (audioPlayer) audioPlayer.style.opacity = '0.4';
            } else {
                if (hint) hint.style.display = 'none';
                if (audioPlayer) audioPlayer.style.opacity = '1';
            }
        });
    }

    const editModalEl = document.getElementById('editBannerModal');
    if (editModalEl) {
        editModalEl.addEventListener('hidden.bs.modal', function () {
            const audioPlayer = document.getElementById('edit_audio_preview');
            if (audioPlayer) {
                audioPlayer.pause();
                audioPlayer.currentTime = 0;
            }
        });
    }

    document.getElementById('editBannerForm').addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('edit_submit_btn');
        if (btn) { btn.disabled = true; btn.textContent = 'Updating...'; }

        const formData = new FormData(this);
        formData.append('api_token', API_TOKEN);
        formData.append('update_banner', '1');

        fetch(EDIT_URL + '?api_token=' + encodeURIComponent(API_TOKEN), {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + API_TOKEN },
            body: formData
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (btn) { btn.disabled = false; btn.textContent = 'Update Banner'; }
            if (res.status === 'success') {
                bootstrap.Modal.getInstance(document.getElementById('editBannerModal')).hide();
                location.reload();
            } else {
                alert(res.message || 'Update failed');
            }
        })
        .catch(function (err) {
            console.warn('AJAX update failed, submitting directly to page:', err);
            document.getElementById('editBannerForm').submit();
        });
    });

    document.querySelectorAll('.btn-delete').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!confirm('Delete this banner?')) return;
            const body = new URLSearchParams();
            body.append('id', btn.dataset.bannerId || '');
            body.append('api_token', API_TOKEN);
            fetch(DELETE_URL + '?api_token=' + encodeURIComponent(API_TOKEN), {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + API_TOKEN, 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res.status === 'success') location.reload();
                else alert(res.message || 'Delete failed');
            }).catch(function (err) {
                alert('Request failed: ' + err.message);
            });
        });
    });
})();
</script>

<?php foot(); ?>
