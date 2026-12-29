<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../../server/fahswe/bootstrap.php';
require_once __DIR__ . '/../../../../../server/fahswe/game_visibility_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('fahswe_games')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

fahswe_visibility_ensure_schema($conn);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    try {
        if ($action === 'toggle_provider') {
            $enabled = (int) ($_POST['provider_enabled'] ?? 0) === 1 ? '1' : '0';
            fahswe_set_setting($conn, 'provider_enabled', $enabled);
            $message = $enabled === '1' ? 'Fahswe games enabled globally.' : 'Fahswe games disabled globally.';
        } elseif ($action === 'toggle_game') {
            $slug = trim((string) ($_POST['game_slug'] ?? ''));
            $enabled = (int) ($_POST['is_enabled'] ?? 0) === 1;
            if ($slug === '') {
                throw new Exception('game_slug required');
            }
            if (!fahswe_set_game_enabled($conn, $slug, $enabled)) {
                throw new Exception('Could not update game visibility');
            }
            $message = 'Game visibility updated.';
        } elseif ($action === 'sync_catalog') {
            $catalog = fahswe_fetch_catalog();
            fahswe_sync_catalog_games($conn, $catalog);
            $count = is_array($catalog['games'] ?? null) ? count($catalog['games']) : 0;
            $message = 'Synced ' . $count . ' games from Fahswe catalog.';
        } else {
            throw new Exception('Unknown action');
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$providerEnabled = fahswe_provider_enabled($conn);
$games = fahswe_list_managed_games($conn);

head();
?>
<div class="content-wrapper">
  <div class="page-header"><h3 class="page-title">Fahswe Game Visibility</h3></div>
  <?php if ($message): ?><div class="alert alert-<?php echo htmlspecialchars($messageType); ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

  <div class="row">
    <div class="col-md-12 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Global switch</h4>
        <p class="text-muted mb-3">OFF = the app gets an empty <code>games[]</code> from <code>fahswe_catalog.php</code>. Sessions are also blocked.</p>
        <form method="post" class="form-inline">
          <input type="hidden" name="action" value="toggle_provider">
          <select name="provider_enabled" class="form-control mr-2">
            <option value="1" <?php echo $providerEnabled ? 'selected' : ''; ?>>ON — show enabled games</option>
            <option value="0" <?php echo !$providerEnabled ? 'selected' : ''; ?>>OFF — hide all Fahswe games</option>
          </select>
          <button type="submit" class="btn btn-primary">Save</button>
        </form>
        <p class="mt-2 mb-0"><small>Env override: <code>FAHSWE_ENABLED=false</code></small></p>
      </div></div>
    </div>

    <div class="col-md-12 grid-margin">
      <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h4 class="mb-0">Per-game ON/OFF</h4>
          <form method="post">
            <input type="hidden" name="action" value="sync_catalog">
            <button type="submit" class="btn btn-outline-secondary btn-sm">Sync from Fahswe</button>
          </form>
        </div>
        <?php if (!$games): ?>
          <div class="alert alert-info mb-0">No games yet. Click <strong>Sync from Fahswe</strong> to import catalog.</div>
        <?php else: ?>
        <table class="table table-sm table-striped">
          <thead><tr><th>Name</th><th>Slug</th><th>Game ID</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($games as $g): ?>
            <tr>
              <td><?php echo htmlspecialchars((string) ($g['game_name'] ?? '')); ?></td>
              <td><code><?php echo htmlspecialchars((string) $g['game_slug']); ?></code></td>
              <td><small><?php echo htmlspecialchars((string) ($g['game_id'] ?? '')); ?></small></td>
              <td><?php echo ((int) $g['is_enabled'] === 1) ? '<span class="badge badge-success">ON</span>' : '<span class="badge badge-secondary">OFF</span>'; ?></td>
              <td>
                <form method="post" class="d-inline">
                  <input type="hidden" name="action" value="toggle_game">
                  <input type="hidden" name="game_slug" value="<?php echo htmlspecialchars((string) $g['game_slug']); ?>">
                  <input type="hidden" name="is_enabled" value="<?php echo ((int) $g['is_enabled'] === 1) ? '0' : '1'; ?>">
                  <button type="submit" class="btn btn-sm <?php echo ((int) $g['is_enabled'] === 1) ? 'btn-warning' : 'btn-success'; ?>">
                    <?php echo ((int) $g['is_enabled'] === 1) ? 'Turn OFF' : 'Turn ON'; ?>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div></div>
    </div>
  </div>
</div>
<?php foot(); ?>
