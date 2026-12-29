<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../room_voice_engine_helper.php';
require_once __DIR__ . '/../../../../livekit_config_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('voice_engine')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

$message = '';
$messageType = 'success';
$labels = voice_provider_mode_labels();
$mode = voice_provider_mode_get($conn);
$quota = zego_quota_status($conn);
$lk = livekit_load_credentials();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newMode = voice_provider_mode_set($conn, (string) ($_POST['voice_provider_mode'] ?? VOICE_PROVIDER_AUTO));

    if (isset($_POST['zego_minutes_limit'])) {
        voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_LIMIT, (string) max(0, (int) $_POST['zego_minutes_limit']));
    }
    if (isset($_POST['zego_failover_threshold'])) {
        voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_THRESHOLD, (string) max(0, (int) $_POST['zego_failover_threshold']));
    }
    if (isset($_POST['zego_minutes_used']) && $_POST['zego_minutes_used'] !== '') {
        voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_USED, (string) max(0, (int) $_POST['zego_minutes_used']));
    }

    $mode = $newMode;
    $quota = zego_quota_status($conn);
    $message = 'Voice engine settings saved. Active mode: ' . ($labels[$mode] ?? $mode);
    $messageType = 'success';
}

head();
?>
<div class="content-wrapper">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h1 class="mb-1">Voice Engine</h1>
      <p class="text-muted mb-0">Choose which provider runs room voice app-wide. Rooms always use one engine at a time.</p>
    </div>
  </div>

  <?php if ($message !== ''): ?>
  <div class="alert alert-<?php echo htmlspecialchars($messageType); ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
  <?php endif; ?>

  <div class="row">
    <div class="col-lg-7 mb-4">
      <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">
          <i class="mdi mdi-toggle-switch"></i> Provider switch
        </div>
        <div class="card-body">
          <form method="POST" action="">
            <?php foreach ($labels as $value => $label): ?>
            <div class="form-check mb-3 p-3 border rounded <?php echo $mode === $value ? 'border-primary bg-light' : ''; ?>">
              <input class="form-check-input" type="radio" name="voice_provider_mode" id="mode_<?php echo htmlspecialchars($value); ?>"
                     value="<?php echo htmlspecialchars($value); ?>" <?php echo $mode === $value ? 'checked' : ''; ?>>
              <label class="form-check-label fw-semibold" for="mode_<?php echo htmlspecialchars($value); ?>">
                <?php echo htmlspecialchars($label); ?>
              </label>
              <?php if ($value === VOICE_PROVIDER_ZEGO): ?>
                <div class="small text-muted mt-1">All rooms use Zego. LiveKit tokens are blocked.</div>
              <?php elseif ($value === VOICE_PROVIDER_LIVEKIT): ?>
                <div class="small text-muted mt-1">All rooms use LiveKit. Zego tokens are blocked.</div>
              <?php else: ?>
                <div class="small text-muted mt-1">Zego by default; new rooms switch to LiveKit when monthly minutes run out.</div>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>

            <hr>
            <h6 class="fw-bold">Zego quota (Auto mode only)</h6>
            <div class="row">
              <div class="col-md-4 mb-3">
                <label class="form-label">Monthly limit (minutes)</label>
                <input type="number" min="0" class="form-control" name="zego_minutes_limit"
                       value="<?php echo (int) $quota['limit']; ?>">
              </div>
              <div class="col-md-4 mb-3">
                <label class="form-label">Used (minutes)</label>
                <input type="number" min="0" class="form-control" name="zego_minutes_used"
                       value="<?php echo (int) $quota['used']; ?>">
              </div>
              <div class="col-md-4 mb-3">
                <label class="form-label">Failover threshold</label>
                <input type="number" min="0" class="form-control" name="zego_failover_threshold"
                       value="<?php echo (int) $quota['threshold']; ?>">
                <div class="form-text">Switch when remaining ≤ this value</div>
              </div>
            </div>

            <button type="submit" class="btn btn-primary">
              <i class="mdi mdi-content-save"></i> Save settings
            </button>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-5 mb-4">
      <div class="card shadow-sm mb-4">
        <div class="card-header">Current status</div>
        <div class="card-body">
          <p class="mb-2"><strong>Active mode:</strong> <?php echo htmlspecialchars($labels[$mode] ?? $mode); ?></p>
          <p class="mb-2"><strong>Zego remaining:</strong> <?php echo (int) $quota['remaining']; ?> / <?php echo (int) $quota['limit']; ?> min</p>
          <p class="mb-2"><strong>Period:</strong> <?php echo htmlspecialchars($quota['period']); ?></p>
          <p class="mb-2"><strong>LiveKit configured:</strong> <?php echo $lk['api_secret'] !== '' ? 'Yes' : 'No'; ?></p>
          <p class="mb-0 small text-muted"><strong>LiveKit URL:</strong> <?php echo htmlspecialchars((string) ($lk['url'] ?? '')); ?></p>
        </div>
      </div>
      <div class="card shadow-sm">
        <div class="card-header">API</div>
        <div class="card-body small">
          <p class="mb-1"><code>GET voice_engine_quota.php</code></p>
          <p class="mb-1"><code>POST get_voice_token.php</code></p>
          <p class="mb-0 text-muted">Clients read <code>voice_engine</code> on join and request tokens from the unified API.</p>
        </div>
      </div>
    </div>
  </div>
</div>
<?php foot(); ?>
