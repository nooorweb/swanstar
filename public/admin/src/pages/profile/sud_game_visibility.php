<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../sud_game_visibility_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('sud_games')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

sud_visibility_ensure_schema($conn);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    try {
        if ($action === 'toggle_provider') {
            $enabled = (int) ($_POST['provider_enabled'] ?? 0) === 1 ? '1' : '0';
            sud_set_setting($conn, 'provider_enabled', $enabled);
            $message = $enabled === '1' ? 'SUD games enabled.' : 'SUD games disabled.';
        } elseif ($action === 'be_create') {
            require_once __DIR__ . '/../../../../sud_big_eater_helper.php';
            $res = sud_be_game_create($conn);
            $message = 'Big Eater service created. Mode ID: ' . ($res['mode_id'] ?? 'unknown');
        } elseif ($action === 'be_delete') {
            require_once __DIR__ . '/../../../../sud_big_eater_helper.php';
            $res = sud_be_game_delete($conn);
            $message = 'Big Eater service stopped (delete-game event pushed).';
        } elseif ($action === 'be_update_chips') {
            require_once __DIR__ . '/../../../../sud_big_eater_helper.php';
            $chipsStr = trim((string) ($_POST['be_chips'] ?? ''));
            $chipsArr = array_map('intval', array_filter(array_map('trim', explode(',', $chipsStr))));
            if (empty($chipsArr)) {
                $chipsArr = [100, 500, 1000, 5000];
            }
            $res = sud_be_change_chips($conn, $chipsArr);
            $message = 'Big Eater chips updated. Deleted previous mode and created new Mode ID: ' . ($res['mode_id'] ?? '');
        } else {
            throw new Exception('Unknown action');
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$providerEnabled = sud_provider_enabled($conn);

require_once __DIR__ . '/../../../../sud_big_eater_helper.php';
$beStatus = sud_be_get_service_status($conn);

head();
?>
<div class="content-wrapper">
  <div class="page-header"><h3 class="page-title">SUD Games</h3></div>
  <?php if ($message): ?><div class="alert alert-<?php echo htmlspecialchars($messageType); ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

  <div class="row">
    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Global switch</h4>
        <p class="text-muted">OFF = the app gets <code>enabled: false</code> from <code>sud_games_status.php</code> and <code>games.php</code> / <code>get_sstoken.php</code> are blocked.</p>
        <p class="text-muted mb-3"><strong>Default ON</strong> — stays as it is now until you turn it OFF.</p>
        <form method="post" class="form-inline">
          <input type="hidden" name="action" value="toggle_provider">
          <select name="provider_enabled" class="form-control mr-2">
            <option value="1" <?php echo $providerEnabled ? 'selected' : ''; ?>>ON — SUD games allowed</option>
            <option value="0" <?php echo !$providerEnabled ? 'selected' : ''; ?>>OFF — hide &amp; block SUD games</option>
          </select>
          <button type="submit" class="btn btn-primary">Save</button>
        </form>
        <hr>
        <p class="mb-1"><strong>App flag API:</strong></p>
        <code>GET https://swanstarvoice.online/sud_games_status.php</code>
        <p class="mt-2 mb-0"><small>Env override: <code>SUD_ENABLED=false</code> (separate from Fahswe)</small></p>
      </div></div>
    </div>

    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Big Eater Service (mg_id: 1641330097642704898)</h4>
        <p class="text-muted">Manage the background game service and food tap bet configuration.</p>
        <p class="mb-2"><strong>Status:</strong> <span class="badge badge-<?php echo ($beStatus['status'] === 'running' ? 'success' : 'secondary'); ?>"><?php echo htmlspecialchars(strtoupper($beStatus['status'])); ?></span></p>
        <p class="mb-2"><strong>Active Mode ID:</strong> <code><?php echo htmlspecialchars($beStatus['mode_id'] ?: 'None (Not created)'); ?></code></p>
        <p class="mb-3"><strong>Current Chips:</strong> <code><?php echo htmlspecialchars(implode(', ', $beStatus['chips'])); ?></code></p>

        <div class="d-flex flex-wrap gap-2 mb-3">
          <form method="post" class="mr-2 mb-2">
            <input type="hidden" name="action" value="be_create">
            <button type="submit" class="btn btn-success btn-sm"><i class="mdi mdi-play"></i> Start / Create Service</button>
          </form>
          <form method="post" class="mr-2 mb-2">
            <input type="hidden" name="action" value="be_delete">
            <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Stop Big Eater service?');"><i class="mdi mdi-stop"></i> Stop / Delete Service</button>
          </form>
        </div>

        <form method="post">
          <input type="hidden" name="action" value="be_update_chips">
          <label class="form-label"><strong>Change Chip Amounts (comma separated):</strong></label>
          <div class="input-group">
            <input type="text" name="be_chips" class="form-control" value="<?php echo htmlspecialchars(implode(',', $beStatus['chips'])); ?>" placeholder="100,500,1000,5000">
            <div class="input-group-append">
              <button type="submit" class="btn btn-warning btn-sm">Update Chips (Recreate)</button>
            </div>
          </div>
          <small class="form-text text-muted">Per SUD spec: deletes existing mode first, then pushes game_create with new chips.</small>
        </form>
      </div></div>
    </div>
  </div>
</div>
<?php foot(); ?>
