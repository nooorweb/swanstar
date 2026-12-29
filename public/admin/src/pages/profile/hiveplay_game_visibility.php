<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../../server/hiveplay/bootstrap.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('hiveplay_games')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

hiveplay_ensure_schema($conn);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    try {
        if ($action === 'toggle_provider') {
            $row = hiveplay_load_config_row($conn) ?: [];
            $enabled = (int) ($_POST['provider_enabled'] ?? 0) === 1 ? 1 : 0;
            hiveplay_save_config($conn, [
                'app_id' => $row['app_id'] ?? '',
                'app_key' => '',
                'env' => $row['env'] ?? 'prod',
                'api_base' => $row['api_base_url'] ?? '',
                'enabled' => $enabled,
            ]);
            $message = $enabled === 1 ? 'HivePlay games enabled globally.' : 'HivePlay games disabled globally.';
        } elseif ($action === 'save_credentials') {
            $appKey = trim((string) ($_POST['app_key'] ?? ''));
            hiveplay_save_config($conn, [
                'app_id' => trim((string) ($_POST['app_id'] ?? '')),
                'app_key' => $appKey,
                'env' => trim((string) ($_POST['env'] ?? 'prod')),
                'api_base' => trim((string) ($_POST['api_base'] ?? '')),
                'enabled' => hiveplay_provider_enabled($conn) ? 1 : 0,
            ]);
            $message = 'HivePlay credentials saved. App build not required.';
        } elseif ($action === 'toggle_game') {
            $engameId = trim((string) ($_POST['engame_id'] ?? ''));
            $enabled = (int) ($_POST['is_enabled'] ?? 0) === 1;
            if ($engameId === '') {
                throw new Exception('engame_id required');
            }
            if (!hiveplay_set_game_enabled($conn, $engameId, $enabled)) {
                throw new Exception('Could not update game visibility');
            }
            $message = 'Game visibility updated.';
        } elseif ($action === 'sync_catalog') {
            $games = hiveplay_fetch_catalog($conn, true);
            $message = 'Synced ' . count($games) . ' enabled HivePlay game(s) from catalog.';
        } else {
            throw new Exception('Unknown action');
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$providerEnabled = hiveplay_provider_enabled($conn);
$configRow = hiveplay_load_config_row($conn) ?: [];
$games = hiveplay_list_managed_games($conn);
$transactions = hiveplay_list_transactions($conn, 80);
$callbacks = hiveplay_callback_urls();
$appKey = (string) ($configRow['app_key'] ?? '');
$appKeyMasked = $appKey === '' ? '(not set)' : (str_repeat('*', max(0, strlen($appKey) - 4)) . substr($appKey, -4));

head();
?>
<div class="content-wrapper">
  <div class="page-header"><h3 class="page-title">HivePlay Games</h3></div>
  <p class="text-muted">Independent provider — not mixed with SUD or Fahswe.</p>
  <?php if ($message): ?><div class="alert alert-<?php echo htmlspecialchars($messageType); ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

  <div class="row">
    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Global switch</h4>
        <p class="text-muted mb-3">OFF = the app gets <code>enabled: false</code> from <code>hiveplay_status.php</code> and the catalog is empty.</p>
        <form method="post" class="form-inline">
          <input type="hidden" name="action" value="toggle_provider">
          <select name="provider_enabled" class="form-control mr-2">
            <option value="1" <?php echo $providerEnabled ? 'selected' : ''; ?>>ON — show enabled games</option>
            <option value="0" <?php echo !$providerEnabled ? 'selected' : ''; ?>>OFF — hide all HivePlay games</option>
          </select>
          <button type="submit" class="btn btn-primary">Save</button>
        </form>
        <p class="mt-3 mb-1"><strong>App flag API:</strong></p>
        <code>GET <?php echo htmlspecialchars(hiveplay_public_base_url() . '/hiveplay_status.php'); ?></code>
        <p class="mt-2 mb-0"><small>Env override: <code>HIVEPLAY_ENABLED=false</code></small></p>
      </div></div>
    </div>

    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Callback URLs</h4>
        <p class="text-muted">Paste these into HivePlay console → Edit application.</p>
        <p class="mb-1"><small>SSTOKEN</small><br><code><?php echo htmlspecialchars($callbacks['sstoken']); ?></code></p>
        <p class="mb-1"><small>User Info</small><br><code><?php echo htmlspecialchars($callbacks['user_info']); ?></code></p>
        <p class="mb-0"><small>Asset Change</small><br><code><?php echo htmlspecialchars($callbacks['change_balance']); ?></code></p>
        <p class="mt-3 mb-0"><small>Console: <a href="https://console.hiveplaygame.com/" target="_blank">console.hiveplaygame.com</a> — also set betting gears (×20) and prize pools, or mobile shows 10006.</small></p>
      </div></div>
    </div>

    <div class="col-md-12 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Credentials</h4>
        <p class="text-muted">Stored on server only. Changing these does not require a new app build. Current key: <code><?php echo htmlspecialchars($appKeyMasked); ?></code></p>
        <form method="post">
          <input type="hidden" name="action" value="save_credentials">
          <div class="form-row">
            <div class="form-group col-md-3">
              <label>App ID</label>
              <input type="text" name="app_id" class="form-control" value="<?php echo htmlspecialchars((string) ($configRow['app_id'] ?? '<CHANGE_ME>')); ?>" required>
            </div>
            <div class="form-group col-md-3">
              <label>App Key (leave blank to keep)</label>
              <input type="password" name="app_key" class="form-control" placeholder="••••••••" autocomplete="new-password">
            </div>
            <div class="form-group col-md-2">
              <label>Environment</label>
              <select name="env" class="form-control">
                <?php $env = hiveplay_normalize_env((string) ($configRow['env'] ?? 'prod')); ?>
                <option value="prod" <?php echo $env === 'prod' ? 'selected' : ''; ?>>prod</option>
                <option value="test" <?php echo $env === 'test' ? 'selected' : ''; ?>>test</option>
                <option value="dev" <?php echo $env === 'dev' ? 'selected' : ''; ?>>dev</option>
              </select>
            </div>
            <div class="form-group col-md-4">
              <label>API base URL</label>
              <input type="text" name="api_base" class="form-control" value="<?php echo htmlspecialchars((string) ($configRow['api_base_url'] ?? 'https://api2023.duolepoker.com')); ?>">
            </div>
          </div>
          <button type="submit" class="btn btn-primary">Save credentials</button>
        </form>
      </div></div>
    </div>

    <div class="col-md-12 grid-margin">
      <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h4 class="mb-0">Per-game ON/OFF</h4>
          <form method="post">
            <input type="hidden" name="action" value="sync_catalog">
            <button type="submit" class="btn btn-outline-secondary btn-sm">Sync from HivePlay</button>
          </form>
        </div>
        <?php if (!$games): ?>
          <div class="alert alert-info mb-0">No games yet. Click <strong>Sync from HivePlay</strong> to import catalog.</div>
        <?php else: ?>
        <table class="table table-sm table-striped">
          <thead><tr><th>Name</th><th>engame_id</th><th>third_party_id</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($games as $g): ?>
            <tr>
              <td><?php echo htmlspecialchars((string) ($g['name'] ?? '')); ?></td>
              <td><code><?php echo htmlspecialchars((string) $g['engame_id']); ?></code></td>
              <td><small><?php echo htmlspecialchars((string) ($g['third_party_id'] ?? '')); ?></small></td>
              <td><?php echo ((int) $g['enabled'] === 1) ? '<span class="badge badge-success">ON</span>' : '<span class="badge badge-secondary">OFF</span>'; ?></td>
              <td>
                <form method="post" class="d-inline">
                  <input type="hidden" name="action" value="toggle_game">
                  <input type="hidden" name="engame_id" value="<?php echo htmlspecialchars((string) $g['engame_id']); ?>">
                  <input type="hidden" name="is_enabled" value="<?php echo ((int) $g['enabled'] === 1) ? '0' : '1'; ?>">
                  <button type="submit" class="btn btn-sm <?php echo ((int) $g['enabled'] === 1) ? 'btn-warning' : 'btn-success'; ?>">
                    <?php echo ((int) $g['enabled'] === 1) ? 'Turn OFF' : 'Turn ON'; ?>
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

    <div class="col-md-12 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Transaction log</h4>
        <?php if (!$transactions): ?>
          <p class="text-muted mb-0">No HivePlay bets/wins yet.</p>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table table-sm table-striped">
          <thead><tr><th>Time</th><th>order_id</th><th>User</th><th>Game</th><th>diff_msg</th><th>diff</th><th>balance_after</th></tr></thead>
          <tbody>
          <?php foreach ($transactions as $tx): ?>
            <tr>
              <td><?php echo htmlspecialchars((string) $tx['created_at']); ?></td>
              <td><small><code><?php echo htmlspecialchars((string) $tx['order_id']); ?></code></small></td>
              <td><?php echo htmlspecialchars((string) $tx['user_id']); ?></td>
              <td><?php echo htmlspecialchars((string) ($tx['game_id'] ?? '')); ?></td>
              <td><?php echo htmlspecialchars((string) ($tx['diff_msg'] ?? '')); ?></td>
              <td><?php echo htmlspecialchars((string) $tx['currency_diff']); ?></td>
              <td><?php echo htmlspecialchars((string) $tx['balance_after']); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
        <?php endif; ?>
      </div></div>
    </div>
  </div>
</div>
<?php foot(); ?>
