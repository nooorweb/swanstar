<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
head();
$adminId = (int) ($_SESSION['user_id'] ?? 0);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
$apiBase = $scheme . '://' . $host . '/admin_mic_theme_api.php';
$mobileApi = $scheme . '://' . $host . '/mic_theme_api.php';
?>
<div class="container-fluid py-3">
    <h2><i class="fas fa-microphone"></i> Mic Themes</h2>
    <p class="text-muted">Flutter app keeps theme files locally. Admin only adds <strong>Theme name</strong>, <strong>Days</strong>, and <strong>Price (coins)</strong>.</p>

    <div class="card mb-3">
        <div class="card-header">Add mic theme package</div>
        <div class="card-body">
            <form id="packageForm">
                <input type="hidden" name="action" value="add_package">
                <input type="hidden" name="admin_id" value="<?= $adminId ?>">
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="small">Theme name</label>
                        <input class="form-control" name="name" placeholder="e.g. Gold Mic" required>
                    </div>
                    <div class="col-md-2">
                        <label class="small">Theme key (Flutter)</label>
                        <input class="form-control" name="theme_key" placeholder="gold_mic">
                    </div>
                    <div class="col-md-2">
                        <label class="small">Days</label>
                        <input class="form-control" name="days" type="number" min="1" max="365" required placeholder="7">
                    </div>
                    <div class="col-md-2">
                        <label class="small">Price (coins)</label>
                        <input class="form-control" name="price_coins" type="number" step="1" min="0" required placeholder="500">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100" type="submit">Add</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Packages <button class="btn btn-sm btn-outline-secondary float-end" onclick="loadPackages()">Refresh</button></div>
        <div class="card-body table-responsive">
            <table class="table table-sm" id="pkgTable">
                <thead><tr><th>Package ID</th><th>Name</th><th>Theme key</th><th>Days</th><th>Price (coins)</th><th></th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
    <p class="small text-muted mt-2">Mobile API: <code><?= htmlspecialchars($mobileApi) ?></code></p>
</div>
<script>
const API = '<?= htmlspecialchars($apiBase) ?>';
const ADMIN_ID = <?= $adminId ?>;

async function loadPackages() {
    const fd = new FormData();
    fd.append('action', 'list_packages');
    fd.append('admin_id', ADMIN_ID);
    const r = await fetch(API, { method: 'POST', body: fd });
    const j = await r.json();
    const pkgs = j.data?.packages || [];
    const tb = document.querySelector('#pkgTable tbody');
    tb.innerHTML = '';
    pkgs.forEach(p => {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td>${p.package_id}</td><td>${p.name}</td><td><code>${p.theme_key}</code></td>
            <td>${p.days}</td><td>${p.price_coins}</td>
            <td><button class="btn btn-sm btn-danger" onclick="removePkg(${p.package_id})">Remove</button></td>`;
        tb.appendChild(tr);
    });
}

async function removePkg(id) {
    const fd = new FormData();
    fd.append('action', 'delete_duration_price');
    fd.append('admin_id', ADMIN_ID);
    fd.append('duration_id', id);
    await fetch(API, { method: 'POST', body: fd });
    loadPackages();
}

document.getElementById('packageForm').addEventListener('submit', async e => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const r = await fetch(API, { method: 'POST', body: fd });
    const j = await r.json();
    alert(j.message || j.status);
    if (j.status === 'success') { e.target.reset(); loadPackages(); }
});

loadPackages();
</script>
<?php footer(); ?>
