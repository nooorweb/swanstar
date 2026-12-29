<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

$message = '';
$message_type = '';

// Handle save request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enabled_val = isset($_POST['gift_send_enabled']) && $_POST['gift_send_enabled'] === '1' ? '1' : '0';
    $disabled_msg = trim($_POST['gift_send_disabled_message'] ?? '🚧 We\'re working on the Gift API. This feature will be available very soon. Please try again later.');
    if ($disabled_msg === '') {
        $disabled_msg = '🚧 We\'re working on the Gift API. This feature will be available very soon. Please try again later.';
    }

    $stmt1 = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('gift_send_enabled', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt1->bind_param("ss", $enabled_val, $enabled_val);
    $ok1 = $stmt1->execute();
    $stmt1->close();

    $stmt2 = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('gift_send_disabled_message', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt2->bind_param("ss", $disabled_msg, $disabled_msg);
    $ok2 = $stmt2->execute();
    $stmt2->close();

    if ($ok1 && $ok2) {
        $message = 'Gift Send settings updated successfully!';
        $message_type = 'success';
    } else {
        $message = 'Database error: ' . $conn->error;
        $message_type = 'danger';
    }
}

// Fetch current settings
$current_enabled = true; // default: on
$current_disabled_message = '🚧 We\'re working on the Gift API. This feature will be available very soon. Please try again later.';

$stmt = $conn->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('gift_send_enabled', 'gift_send_disabled_message')");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        if ($row['setting_key'] === 'gift_send_enabled') {
            $current_enabled = ($row['setting_value'] === '1' || strtolower($row['setting_value']) === 'true');
        } elseif ($row['setting_key'] === 'gift_send_disabled_message') {
            $current_disabled_message = $row['setting_value'];
        }
    }
    $stmt->close();
}

head();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="mb-1"><i class="mdi mdi-gift-outline me-2"></i>Gift Send Settings</h1>
    <p class="text-muted mb-0">Toggle the global kill switch for in-app gift sending. When disabled, all gift send attempts will be blocked with a custom message.</p>
  </div>
  <span class="badge <?php echo $current_enabled ? 'bg-success' : 'bg-danger'; ?> fs-6 px-3 py-2">
    <?php echo $current_enabled ? '✅ Gifts ENABLED' : '🚫 Gifts DISABLED'; ?>
  </span>
</div>

<?php if ($message): ?>
<div class="alert alert-<?php echo htmlspecialchars($message_type); ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm border-0">
  <div class="card-header <?php echo $current_enabled ? 'bg-success' : 'bg-danger'; ?> text-white">
    <h5 class="mb-0"><i class="mdi mdi-toggle-switch me-2"></i>Gift Send Kill Switch</h5>
  </div>
  <div class="card-body">
    <form method="post" action="">
      <div class="mb-4">
        <label class="form-label fw-bold fs-5">Gift Sending Status</label>
        <div class="form-check form-switch mt-2">
            <input class="form-check-input" type="checkbox" role="switch" id="giftSendSwitch" name="gift_send_enabled" value="1"
                <?php echo $current_enabled ? 'checked' : ''; ?>
                style="width: 3.5em; height: 1.8em;" onchange="updateLabel(this)">
            <label class="form-check-label ms-2 fw-semibold" for="giftSendSwitch" id="switchLabel" style="line-height: 1.8em; padding-top: 2px; font-size: 1.05rem;">
                <?php echo $current_enabled ? '✅ Gifts are ENABLED — users can send gifts' : '🚫 Gifts are DISABLED — all gift sends are blocked'; ?>
            </label>
        </div>
        <small class="text-muted d-block mt-2 mb-4">
          If disabled, both the HTTP gift API (<code>send_gift.php</code>) and the WebSocket gift handler will immediately return an error without deducting any coins.
        </small>

        <label class="form-label fw-bold">Maintenance Message (shown to users)</label>
        <input type="text" class="form-control form-control-lg" name="gift_send_disabled_message"
            value="<?php echo htmlspecialchars($current_disabled_message); ?>"
            placeholder="e.g. 🚧 We're working on the Gift API...">
        <small class="text-muted d-block mt-1">This message is returned in the API response when gift sending is disabled.</small>
      </div>

      <button type="submit" class="btn btn-primary px-5 py-2 mt-2 fs-5">
          <i class="mdi mdi-content-save me-2"></i>Save Settings
      </button>
    </form>
  </div>
</div>

<div class="card mt-4 border-warning">
  <div class="card-header bg-warning text-dark">
    <h6 class="mb-0"><i class="mdi mdi-information-outline me-1"></i> What gets blocked when disabled</h6>
  </div>
  <div class="card-body">
    <ul class="mb-0">
      <li><strong>HTTP API:</strong> <code>POST /send_gift.php</code> — returns error immediately, no coin deduction</li>
      <li><strong>Seat WebSocket:</strong> <code>send_gift</code> action in <code>seat_websocket.php</code> — returns error to app</li>
      <li><strong>Gift WebSocket:</strong> <code>send_gift</code> action in <code>get_all_gifts_websocket.php</code> — returns error to app</li>
      <li>No coins are deducted, no diamonds are credited when disabled</li>
    </ul>
  </div>
</div>

<script>
function updateLabel(checkbox) {
    const label = document.getElementById('switchLabel');
    if (checkbox.checked) {
        label.textContent = '✅ Gifts are ENABLED — users can send gifts';
    } else {
        label.textContent = '🚫 Gifts are DISABLED — all gift sends are blocked';
    }
}
</script>

<?php foot(); ?>
