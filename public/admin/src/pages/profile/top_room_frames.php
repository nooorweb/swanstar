<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../top_room_frames_helper.php';

if (!isset($_SESSION['user_id']) || !check_access('banners')) {
    echo '<div class="container mt-5"><div class="alert alert-danger">You do not have permission to manage top room frames.</div></div>';
    if (function_exists('foot')) {
        foot();
    }
    exit;
}

$adminName = trim(html_entity_decode(strip_tags((string) $login_user_name), ENT_QUOTES, 'UTF-8'));
if ($adminName === '') {
    $adminName = 'admin#' . (int) $_SESSION['user_id'];
}

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rank = (int) ($_POST['rank'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'upload') {
        $result = top_room_frames_save_upload($conn, $rank, $_FILES['frame'] ?? [], $adminName);
        $message = $result['message'];
        $messageType = !empty($result['ok']) ? 'success' : 'danger';
    } elseif ($action === 'clear') {
        $result = top_room_frames_clear_rank($conn, $rank, $adminName);
        $message = $result['message'];
        $messageType = !empty($result['ok']) ? 'success' : 'danger';
    } else {
        $message = 'Unknown action.';
        $messageType = 'danger';
    }
}

$rows = top_room_frames_fetch_rows($conn);
if ($rows === null) {
    $rows = [];
    if ($message === '') {
        $message = 'Could not load top room frames from the database.';
        $messageType = 'danger';
    }
}

$slots = [
    1 => ['rank' => 1, 'frame_url' => null, 'updated_at' => null, 'updated_by' => null],
    2 => ['rank' => 2, 'frame_url' => null, 'updated_at' => null, 'updated_by' => null],
    3 => ['rank' => 3, 'frame_url' => null, 'updated_at' => null, 'updated_by' => null],
];
foreach ($rows as $row) {
    $rank = (int) ($row['rank'] ?? 0);
    if (isset($slots[$rank])) {
        $slots[$rank] = $row;
    }
}

$lastAt = '';
$lastBy = '';
foreach ($slots as $slot) {
    $at = (string) ($slot['updated_at'] ?? '');
    if ($at !== '' && ($lastAt === '' || $at > $lastAt)) {
        $lastAt = $at;
        $lastBy = (string) ($slot['updated_by'] ?? '');
    }
}

$samplePhoto = 'https://swanstarvoice.online/uploads/logos/logo.png';
$photoRes = @$conn->query("SELECT room_profile FROM rooms WHERE room_profile IS NOT NULL AND room_profile <> '' ORDER BY participant_count DESC LIMIT 1");
if ($photoRes && ($photoRow = $photoRes->fetch_assoc())) {
    $rawPhoto = trim((string) ($photoRow['room_profile'] ?? ''));
    if ($rawPhoto !== '') {
        $samplePhoto = top_room_frames_abs_url($rawPhoto) ?? $samplePhoto;
    }
}

head();
?>
<script src="https://cdn.jsdelivr.net/npm/svgaplayerweb@2.3.1/build/svga.min.js"></script>
<style>
.trf-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:1.25rem; }
.trf-card { border:1px solid #e2e8f0; border-radius:14px; background:#fff; box-shadow:0 4px 14px rgba(15,23,42,.06); overflow:hidden; }
.trf-card h4 { margin:0; padding:1rem 1rem .35rem; }
.trf-meta { padding:0 .1rem 0 1rem; color:#64748b; font-size:.85rem; }
.trf-stage-wrap { display:flex; justify-content:center; padding:1rem; }
.trf-stage {
    position:relative; width:256px; height:256px;
    background-color:#dbe4ee;
    background-image:linear-gradient(45deg,#c5d0dc 25%,transparent 25%),linear-gradient(-45deg,#c5d0dc 25%,transparent 25%),linear-gradient(45deg,transparent 75%,#c5d0dc 75%),linear-gradient(-45deg,transparent 75%,#c5d0dc 75%);
    background-size:16px 16px; background-position:0 0,0 8px,8px -8px,-8px 0;
    border-radius:12px; overflow:hidden;
}
.trf-photo {
    position:absolute; left:7%; top:11%; right:7%; bottom:6%;
    width:auto; height:auto; object-fit:cover; border-radius:6%;
    background:#94a3b8;
}
.trf-frame, .trf-frame canvas, .trf-frame img {
    position:absolute; inset:0; width:100%; height:100%; object-fit:fill; pointer-events:none;
}
.trf-safe {
    position:absolute; left:13%; top:19%; right:13%; bottom:11%;
    border:1px dashed rgba(15,23,42,.35); pointer-events:none;
}
.trf-actions { padding:0 1rem 1rem; display:flex; flex-direction:column; gap:.6rem; }
.trf-default { color:#64748b; font-size:.9rem; padding:0 1rem .5rem; }
</style>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-1">Top Room Frames</h3>
            <p class="text-muted mb-0 small">
                Frames for the first three Home All-list cards. Ranking stays in the app
                (Hot: pinned rooms first, then participant count). Same frames apply on every All filter.
                Public read: <code>get_top_room_frames.php</code>.
            </p>
        </div>
        <div class="small text-muted text-end">
            <?php if ($lastAt !== ''): ?>
                Last updated <?= htmlspecialchars($lastAt) ?><?= $lastBy !== '' ? ' by ' . htmlspecialchars($lastBy) : '' ?>
            <?php else: ?>
                No custom frames saved yet
            <?php endif; ?>
        </div>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= $messageType === 'success' ? 'success' : 'danger' ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="alert alert-light border small">
        Transparent square SVGA 2.x (preferred), WEBP, GIF, or PNG. 512×512 recommended, 384–768 allowed.
        Static max 300 KB, animated max 1 MB. Keep the inner text area transparent.
        Photo inset: 7% left, 11% top, 7% right, 6% bottom. Rank crest fits in the top 19%.
    </div>

    <div class="trf-grid">
        <?php foreach ($slots as $rank => $slot): ?>
            <?php
            $url = top_room_frames_abs_url(isset($slot['frame_url']) ? (string) $slot['frame_url'] : null);
            $isSvga = $url && preg_match('/\.svga(\?|$)/i', $url);
            ?>
            <div class="trf-card">
                <h4>Top <?= (int) $rank ?></h4>
                <div class="trf-meta">
                    <?php if (!empty($slot['updated_at'])): ?>
                        Updated <?= htmlspecialchars((string) $slot['updated_at']) ?>
                        <?= !empty($slot['updated_by']) ? ' by ' . htmlspecialchars((string) $slot['updated_by']) : '' ?>
                    <?php else: ?>
                        Never updated
                    <?php endif; ?>
                </div>
                <div class="trf-stage-wrap">
                    <div class="trf-stage">
                        <img class="trf-photo" src="<?= htmlspecialchars($samplePhoto) ?>" alt="Sample room photo">
                        <div class="trf-frame" id="trf-frame-<?= (int) $rank ?>" data-url="<?= htmlspecialchars((string) $url) ?>" data-svga="<?= $isSvga ? '1' : '0' ?>"></div>
                        <div class="trf-safe" title="Keep this area transparent for text and badges"></div>
                    </div>
                </div>
                <?php if ($url): ?>
                    <div class="trf-default text-truncate" title="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars($url) ?></div>
                <?php else: ?>
                    <div class="trf-default">Using app default</div>
                <?php endif; ?>
                <div class="trf-actions">
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="upload">
                        <input type="hidden" name="rank" value="<?= (int) $rank ?>">
                        <input type="file" name="frame" class="form-control mb-2" accept=".svga,.webp,.gif,.png" required>
                        <button type="submit" class="btn btn-warning w-100"><?= $url ? 'Replace' : 'Upload' ?></button>
                    </form>
                    <?php if ($url): ?>
                        <form method="post" onsubmit="return confirm('Clear Top <?= (int) $rank ?> and go back to the app default frame?');">
                            <input type="hidden" name="action" value="clear">
                            <input type="hidden" name="rank" value="<?= (int) $rank ?>">
                            <button type="submit" class="btn btn-outline-danger w-100">Clear / Reset to default</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<script>
(function () {
    document.querySelectorAll('.trf-frame').forEach(function (el) {
        var url = el.getAttribute('data-url') || '';
        if (!url) return;
        if (el.getAttribute('data-svga') === '1' && window.SVGA) {
            var canvas = document.createElement('canvas');
            canvas.width = 512;
            canvas.height = 512;
            el.appendChild(canvas);
            var player = new SVGA.Player(canvas);
            var parser = new SVGA.Parser(canvas);
            parser.load(url, function (videoItem) {
                player.setVideoItem(videoItem);
                player.clearsAfterStop = false;
                player.loops = 0;
                player.startAnimation();
            });
            return;
        }
        var img = document.createElement('img');
        img.src = url;
        img.alt = 'Frame preview';
        el.appendChild(img);
    });
})();
</script>
<?php
foot();
