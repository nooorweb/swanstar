<?php
/**
 * One place to turn SUD / HivePlay / WaveGames / LeaderCC ON or OFF for the app.
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../sud_game_visibility_helper.php';
require_once __DIR__ . '/../../../../../server/hiveplay/bootstrap.php';
require_once __DIR__ . '/../../../../../server/wavegames/wavegames_common.php';
require_once __DIR__ . '/../../../../../server/leadercc/leadercc_common.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('game_providers')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

sud_visibility_ensure_schema($conn);
hiveplay_ensure_schema($conn);
wavegames_visibility_ensure_schema($conn);
leadercc_visibility_ensure_schema($conn);

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    $provider = strtolower(trim((string) ($_POST['provider'] ?? '')));
    try {
        if ($action !== 'toggle_provider') {
            throw new Exception('Unknown action');
        }
        $enabled = (int) ($_POST['provider_enabled'] ?? 0) === 1;
        if ($provider === 'sud') {
            sud_set_setting($conn, 'provider_enabled', $enabled ? '1' : '0');
            $message = $enabled ? 'SUD games enabled.' : 'SUD games disabled.';
        } elseif ($provider === 'hiveplay') {
            $row = hiveplay_load_config_row($conn) ?: [];
            hiveplay_save_config($conn, [
                'app_id' => $row['app_id'] ?? '',
                'app_key' => '',
                'env' => $row['env'] ?? 'prod',
                'api_base' => $row['api_base_url'] ?? '',
                'enabled' => $enabled ? 1 : 0,
            ]);
            $message = $enabled ? 'HivePlay games enabled.' : 'HivePlay games disabled.';
        } elseif ($provider === 'wavegames') {
            wavegames_set_provider_enabled($conn, $enabled);
            $message = $enabled ? 'WaveGames enabled.' : 'WaveGames disabled.';
        } elseif ($provider === 'leadercc') {
            leadercc_set_provider_enabled($conn, $enabled);
            $message = $enabled ? 'LeaderCC enabled.' : 'LeaderCC disabled.';
        } else {
            throw new Exception('Unknown provider');
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$providers = [
    [
        'key' => 'sud',
        'name' => 'SUD Games',
        'enabled' => sud_provider_enabled($conn),
        'status_api' => 'sud_games_status.php',
        'detail' => 'sud_game_visibility.php',
        'note' => 'Default ON. OFF hides SUD from the app and blocks game endpoints.',
    ],
    [
        'key' => 'hiveplay',
        'name' => 'HivePlay',
        'enabled' => hiveplay_provider_enabled($conn),
        'status_api' => 'hiveplay_status.php',
        'detail' => 'hiveplay_game_visibility.php',
        'note' => 'OFF → enabled:false + empty catalog. Per-game toggles on detail page.',
    ],
    [
        'key' => 'wavegames',
        'name' => 'WaveGames',
        'enabled' => wavegames_provider_enabled($conn),
        'status_api' => 'wavegames_status.php',
        'detail' => 'wavegames_game_visibility.php',
        'note' => 'OFF → enabled:false + empty catalog + blocked sessions. Per-game toggles on detail page.',
    ],
    [
        'key' => 'leadercc',
        'name' => 'LeaderCC (Quantum)',
        'enabled' => leadercc_provider_enabled($conn),
        'status_api' => 'leadercc_status.php',
        'detail' => 'leadercc_game_visibility.php',
        'note' => 'OFF → enabled:false + empty catalog + blocked sessions. Per-game toggles on detail page.',
    ],
];

$hostBase = function_exists('leadercc_public_host_base')
    ? leadercc_public_host_base()
    : (function_exists('wavegames_public_host_base')
        ? wavegames_public_host_base()
        : ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online')));

head();
?>
<div class="content-wrapper">
  <div class="page-header"><h3 class="page-title">Game Providers</h3></div>
  <p class="text-muted">Turn each games partner ON/OFF for the Flutter Games tab. Providers are independent — toggling one does not affect the others.</p>
  <?php if ($message): ?><div class="alert alert-<?php echo htmlspecialchars($messageType); ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

  <div class="row">
    <?php foreach ($providers as $p): ?>
    <div class="col-md-4 grid-margin">
      <div class="card h-100"><div class="card-body">
        <h4 class="mb-1"><?php echo htmlspecialchars($p['name']); ?></h4>
        <p class="mb-2">
          <span class="badge badge-<?php echo $p['enabled'] ? 'success' : 'secondary'; ?>">
            <?php echo $p['enabled'] ? 'ON' : 'OFF'; ?>
          </span>
        </p>
        <p class="text-muted small"><?php echo htmlspecialchars($p['note']); ?></p>
        <form method="post" class="mb-3">
          <input type="hidden" name="action" value="toggle_provider">
          <input type="hidden" name="provider" value="<?php echo htmlspecialchars($p['key']); ?>">
          <div class="form-row align-items-center">
            <div class="col-auto">
              <select name="provider_enabled" class="form-control form-control-sm">
                <option value="1" <?php echo $p['enabled'] ? 'selected' : ''; ?>>ON</option>
                <option value="0" <?php echo !$p['enabled'] ? 'selected' : ''; ?>>OFF</option>
              </select>
            </div>
            <div class="col-auto">
              <button type="submit" class="btn btn-primary btn-sm">Save</button>
            </div>
          </div>
        </form>
        <p class="mb-1 small"><strong>Status API</strong></p>
        <code class="d-block mb-2 small"><?php echo htmlspecialchars($hostBase . '/' . $p['status_api']); ?></code>
        <a class="btn btn-outline-secondary btn-sm" href="<?php echo BASE_URL; ?>pages/profile/<?php echo htmlspecialchars($p['detail']); ?>">Per-game / details</a>
      </div></div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php foot(); ?>
