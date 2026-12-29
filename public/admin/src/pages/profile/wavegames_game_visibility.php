<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../../server/wavegames/wavegames_common.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('wavegames')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

wavegames_visibility_ensure_schema($conn);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    try {
        if ($action === 'toggle_provider') {
            $enabled = (int) ($_POST['provider_enabled'] ?? 0) === 1;
            wavegames_set_provider_enabled($conn, $enabled);
            $message = $enabled ? 'WaveGames enabled globally.' : 'WaveGames disabled globally.';
        } elseif ($action === 'toggle_game') {
            $gameId = trim((string) ($_POST['game_id'] ?? ''));
            $enabled = (int) ($_POST['is_enabled'] ?? 0) === 1;
            if ($gameId === '') {
                throw new Exception('game_id required');
            }
            if (!wavegames_set_game_enabled($conn, $gameId, $enabled)) {
                throw new Exception('Could not update game visibility');
            }
            $message = 'Game visibility updated.';
        } elseif ($action === 'sync_catalog') {
            $games = wavegames_fetch_catalog($conn, true);
            // fetch_catalog already syncs; recount managed rows
            $count = count(wavegames_list_managed_games($conn));
            $message = 'Synced ' . $count . ' WaveGames title(s) from catalog.';
        } else {
            throw new Exception('Unknown action');
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$providerEnabled = wavegames_provider_enabled($conn);
$games = wavegames_list_managed_games($conn);
$statusUrl = wavegames_public_host_base() . '/wavegames_status.php';

head();
?>
<div class="content-wrapper">
  <div class="page-header"><h3 class="page-title">WaveGames</h3></div>
  <p class="text-muted">Independent provider — not mixed with HivePlay, SUD, or Fahswe.</p>
  <?php if ($message): ?><div class="alert alert-<?php echo htmlspecialchars($messageType); ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

  <div class="row">
    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Global switch</h4>
        <p class="text-muted mb-3">OFF = the app gets <code>enabled: false</code> from <code>wavegames_status.php</code>, catalog is empty, and sessions are blocked.</p>
        <form method="post" class="form-inline">
          <input type="hidden" name="action" value="toggle_provider">
          <select name="provider_enabled" class="form-control mr-2">
            <option value="1" <?php echo $providerEnabled ? 'selected' : ''; ?>>ON — show enabled games</option>
            <option value="0" <?php echo !$providerEnabled ? 'selected' : ''; ?>>OFF — hide all WaveGames</option>
          </select>
          <button type="submit" class="btn btn-primary">Save</button>
        </form>
        <p class="mt-3 mb-1"><strong>App flag API:</strong></p>
        <code>GET <?php echo htmlspecialchars($statusUrl); ?></code>
        <p class="mt-2 mb-0"><small>Env override: <code>WAVEGAMES_ENABLED=false</code></small></p>
      </div></div>
    </div>

    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Wallet callbacks</h4>
        <p class="text-muted">Registered in WaveGames admin dashboard.</p>
        <p class="mb-1"><small>User Info</small><br><code><?php echo htmlspecialchars(wavegames_public_host_base() . '/wave/game/userInfo'); ?></code></p>
        <p class="mb-0"><small>Submit Flow</small><br><code><?php echo htmlspecialchars(wavegames_public_host_base() . '/wave/game/submitFlow'); ?></code></p>
        <p class="mt-3 mb-0"><small>Dashboard: <a href="https://admin.wavegames.online" target="_blank" rel="noopener">admin.wavegames.online</a></small></p>
      </div></div>
    </div>

    <div class="col-md-12 grid-margin">
      <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h4 class="mb-0">Per-game ON/OFF</h4>
          <form method="post">
            <input type="hidden" name="action" value="sync_catalog">
            <button type="submit" class="btn btn-outline-secondary btn-sm">Sync from WaveGames</button>
          </form>
        </div>
        <?php if (!$games): ?>
          <div class="alert alert-info mb-0">No games yet. Click <strong>Sync from WaveGames</strong> to import the catalog.</div>
        <?php else: ?>
        <table class="table table-sm table-striped">
          <thead><tr><th>Name</th><th>Slug</th><th>Game ID</th><th>Half</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($games as $g): ?>
            <tr>
              <td><?php echo htmlspecialchars((string) ($g['game_name'] ?? '')); ?></td>
              <td><code><?php echo htmlspecialchars((string) ($g['game_slug'] ?? '')); ?></code></td>
              <td><code><?php echo htmlspecialchars((string) $g['game_id']); ?></code></td>
              <td><?php echo ((int) ($g['supports_half'] ?? 0) === 1) ? 'Yes' : 'Full only'; ?></td>
              <td><?php echo ((int) $g['is_enabled'] === 1) ? 'ON' : 'OFF'; ?></td>
              <td>
                <form method="post" class="d-inline">
                  <input type="hidden" name="action" value="toggle_game">
                  <input type="hidden" name="game_id" value="<?php echo htmlspecialchars((string) $g['game_id']); ?>">
                  <input type="hidden" name="is_enabled" value="<?php echo ((int) $g['is_enabled'] === 1) ? '0' : '1'; ?>">
                  <button type="submit" class="btn btn-sm <?php echo ((int) $g['is_enabled'] === 1) ? 'btn-outline-danger' : 'btn-outline-success'; ?>">
                    <?php echo ((int) $g['is_enabled'] === 1) ? 'Disable' : 'Enable'; ?>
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
