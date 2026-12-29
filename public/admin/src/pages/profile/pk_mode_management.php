<?php
/**
 * Admin: PK Mode duration options (5 / 10 / 15 min default).
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!check_access('pk_mode')) {
    header('Location: ' . BASE_URL . '../login/');
    exit;
}

require_once dirname(__DIR__, 3) . '/pk_mode_helpers.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = trim((string) ($_POST['durations'] ?? ''));
    // Accept "5,10,15" as minutes OR "300,600,900" as seconds
    $parts = preg_split('/[\s,;]+/', $raw) ?: [];
    $seconds = [];
    foreach ($parts as $p) {
        $n = (int) $p;
        if ($n <= 0) {
            continue;
        }
        if ($n <= 60) {
            $seconds[] = $n * 60; // treat as minutes
        } else {
            $seconds[] = $n;
        }
    }
    if ($seconds === []) {
        $error = 'Enter at least one duration (e.g. 5,10,15 minutes).';
    } else {
        $saved = pk_mode_set_duration_options($conn, $seconds);
        $message = 'Saved duration options: ' . implode(', ', array_map(static function ($s) {
            return ($s / 60) . ' min';
        }, $saved));
    }
}

$opts = pk_mode_duration_options($conn);
$mins = array_map(static function ($s) {
    return (string) ((int) ($s / 60));
}, $opts);

head();
?>
<h1 class="mb-3">PK Mode Settings</h1>
<p class="text-muted">App duration pills (Figma: 5 / 10 / 15 minutes). Enable PK + invite list are controlled in the room app; here you only manage allowed durations.</p>

<?php if ($message): ?>
<div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<div class="card shadow-sm mb-4">
  <div class="card-body">
    <form method="post">
      <div class="mb-3">
        <label class="form-label">Duration options (minutes, comma-separated)</label>
        <input type="text" name="durations" class="form-control" value="<?php echo htmlspecialchars(implode(',', $mins)); ?>" placeholder="5,10,15">
        <div class="form-text">Default: 5, 10, 15. App reads these via <code>get_pk_status</code> → <code>duration_options</code> (seconds).</div>
      </div>
      <button type="submit" class="btn btn-primary">Save</button>
    </form>
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-header">Current (seconds)</div>
  <div class="card-body">
    <code><?php echo htmlspecialchars(json_encode($opts)); ?></code>
  </div>
</div>
<?php
foot();
