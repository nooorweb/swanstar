<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../zego_config_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('zego_settings')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $saved = zego_save_credentials(
        $conn,
        (string) ($_POST['zego_app_id'] ?? ''),
        (string) ($_POST['zego_server_secret'] ?? '')
    );
    $message = $saved['message'];
    $messageType = $saved['ok'] ? 'success' : 'danger';
}

$creds = zego_load_credentials($conn);
$secretMasked = zego_mask_secret((string) $creds['server_secret']);

head();
?>
<div class="content-wrapper">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h1 class="mb-1">ZEGO Cloud</h1>
      <p class="text-muted mb-0">Save App ID and Server Secret here. You do not need to edit code. The token API uses these values automatically.</p>
    </div>
  </div>

  <?php if ($message !== ''): ?>
  <div class="alert alert-<?php echo htmlspecialchars($messageType); ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
  <?php endif; ?>

  <div class="card shadow-sm">
    <div class="card-header bg-dark text-white">
      <i class="mdi mdi-video"></i> ZEGOCLOUD credentials
    </div>
    <div class="card-body">
      <p class="text-muted">ZEGO console → Project → AppID + ServerSecret. The Flutter token already includes <code>app_id</code> (<code>get_zego_token.php</code>).</p>
      <form method="POST" action="">
        <div class="row">
          <div class="col-md-6 mb-3">
            <label class="form-label fw-bold">App ID</label>
            <input type="text" inputmode="numeric" class="form-control" name="zego_app_id" required
                   value="<?php echo htmlspecialchars((string) $creds['app_id']); ?>"
                   placeholder="e.g. 1899622966">
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label fw-bold">Server Secret</label>
            <input type="password" class="form-control" name="zego_server_secret" autocomplete="new-password"
                   placeholder="Leave blank to keep current">
            <div class="form-text">Current: <code><?php echo htmlspecialchars($secretMasked); ?></code> — paste a new secret only if you want to change it.</div>
          </div>
        </div>
        <button type="submit" class="btn btn-primary">
          <i class="mdi mdi-content-save"></i> Save
        </button>
      </form>
    </div>
  </div>
</div>
<?php foot(); ?>
