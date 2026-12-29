<?php
/**
 * LeaderCC (Quantum) — admin visibility controls.
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../../server/leadercc/leadercc_common.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('leadercc_games')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

leadercc_visibility_ensure_schema($conn);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    try {
        if ($action === 'toggle_provider') {
            $enabled = (int) ($_POST['provider_enabled'] ?? 0) === 1;
            leadercc_set_provider_enabled($conn, $enabled);
            $message = $enabled ? 'LeaderCC enabled globally.' : 'LeaderCC disabled globally.';
        } elseif ($action === 'toggle_game') {
            $gameId = trim((string) ($_POST['game_id'] ?? ''));
            $enabled = (int) ($_POST['is_enabled'] ?? 0) === 1;
            if ($gameId === '') {
                throw new Exception('game_id required');
            }
            if (!leadercc_set_game_enabled($conn, $gameId, $enabled)) {
                throw new Exception('Could not update game visibility');
            }
            $message = 'Game visibility updated.';
        } elseif ($action === 'sync_catalog') {
            $games = leadercc_fetch_catalog($conn, true);
            $count = count(leadercc_list_managed_games($conn));
            $message = 'Synced ' . $count . ' LeaderCC title(s) from catalog.';
        } else {
            throw new Exception('Unknown action');
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$providerEnabled = leadercc_provider_enabled($conn);
// LeaderCC owns the list. Every page view pulls their JSON and inserts any new game as ON.
// A game already turned OFF stays OFF.
try {
    leadercc_fetch_catalog($conn, true);
} catch (Throwable $e) {
    if ($message === '') {
        $message = 'Could not refresh LeaderCC’s game list. Showing the last imported titles.';
        $messageType = 'warning';
    }
}
$games = leadercc_list_managed_games($conn);
$statusUrl = leadercc_public_host_base() . '/leadercc_status.php';

head();
?>
<div class="content-wrapper">
  <div class="page-header"><h3 class="page-title">LeaderCC (Quantum)</h3></div>
  <p class="text-muted">Independent provider — not mixed with HivePlay, WaveGames, SUD, or Fahswe.</p>
  <?php if ($message): ?><div class="alert alert-<?php echo htmlspecialchars($messageType); ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

  <div class="row">
    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Global switch</h4>
        <p class="text-muted mb-3">OFF = the app gets <code>enabled: false</code> from <code>leadercc_status.php</code>, catalog is empty, and sessions are blocked.</p>
        <form method="post" class="form-inline">
          <input type="hidden" name="action" value="toggle_provider">
          <select name="provider_enabled" class="form-control mr-2">
            <option value="1" <?php echo $providerEnabled ? 'selected' : ''; ?>>ON — show enabled games</option>
            <option value="0" <?php echo !$providerEnabled ? 'selected' : ''; ?>>OFF — hide all LeaderCC</option>
          </select>
          <button type="submit" class="btn btn-primary">Save</button>
        </form>
        <p class="mt-3 mb-1"><strong>App flag API:</strong></p>
        <code>GET <?php echo htmlspecialchars($statusUrl); ?></code>
      </div></div>
    </div>

    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Partner callbacks</h4>
        <p class="text-muted">Registered with LeaderCC (real-time coin mode).</p>
        <p class="mb-1"><small>User Info</small><br><code><?php echo htmlspecialchars(leadercc_public_host_base() . '/leadercc_user_info.php'); ?></code></p>
        <p class="mb-1"><small>Update Coin</small><br><code><?php echo htmlspecialchars(leadercc_public_host_base() . '/leadercc_update_coin.php'); ?></code></p>
        <p class="mb-0"><small>Supply Order</small><br><code><?php echo htmlspecialchars(leadercc_public_host_base() . '/leadercc_supply_order.php'); ?></code></p>
        <p class="mt-3 mb-0"><small>Docs: <a href="https://docs.leadercc.com/web/#/663362711/135425924" target="_blank" rel="noopener">docs.leadercc.com</a></small></p>
      </div></div>
    </div>

    <div class="col-md-12 grid-margin">
      <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <div>
            <h4 class="mb-0">Per-game ON/OFF</h4>
            <p class="text-muted mb-0">New games LeaderCC adds to their list are imported here automatically and turned ON. Refresh this page to see them.</p>
          </div>
        </div>
        <?php if (!$games): ?>
          <div class="alert alert-info mb-0">No games yet. They appear here as soon as LeaderCC’s list includes them.</div>
        <?php else: ?>
        <table class="table table-sm table-striped">
          <thead><tr><th>Name</th><th>Game ID</th><th>Half</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($games as $g): ?>
            <tr>
              <td><?php echo htmlspecialchars((string) ($g['game_name'] ?? $g['game_title'] ?? '')); ?></td>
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
