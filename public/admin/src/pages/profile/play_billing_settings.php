<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

$message = '';
$message_type = '';

// Handle save request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enabled_val = isset($_POST['play_billing_enabled']) && $_POST['play_billing_enabled'] === '1' ? '1' : '0';
    $disabled_msg = $_POST['play_billing_disabled_message'] ?? 'Recharge is temporarily unavailable';
    
    // Save enabled status
    $stmt1 = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('play_billing_enabled', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt1->bind_param("ss", $enabled_val, $enabled_val);
    $ok1 = $stmt1->execute();
    $stmt1->close();

    // Save disabled message
    $stmt2 = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('play_billing_disabled_message', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt2->bind_param("ss", $disabled_msg, $disabled_msg);
    $ok2 = $stmt2->execute();
    $stmt2->close();
    
    if ($ok1 && $ok2) {
        $message = "Play Billing settings updated successfully!";
        $message_type = "success";
    } else {
        $message = "Database error: " . $conn->error;
        $message_type = "danger";
    }
}

// Fetch current setting
$current_status = false;
$current_disabled_message = 'Recharge is temporarily unavailable';

$stmt = $conn->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('play_billing_enabled', 'play_billing_disabled_message')");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        if ($row['setting_key'] === 'play_billing_enabled') {
            $current_status = (int)$row['setting_value'] === 1 || strtolower($row['setting_value']) === 'true';
        } else if ($row['setting_key'] === 'play_billing_disabled_message') {
            $current_disabled_message = $row['setting_value'];
        }
    }
    $stmt->close();
}

head();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="mb-1">Google Play Billing Settings</h1>
    <p class="text-muted mb-0">Toggle the global kill switch and customize the message for Google Play IAP coin recharge.</p>
  </div>
</div>

<?php if ($message): ?>
<div class="alert alert-<?php echo htmlspecialchars($message_type); ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm border-0">
  <div class="card-body">
    <form method="post" action="">
      <div class="mb-4">
        <label class="form-label fw-bold">Google Play Billing Status</label>
        <div class="form-check form-switch mt-2">
            <input class="form-check-input" type="checkbox" role="switch" id="playBillingSwitch" name="play_billing_enabled" value="1" <?php echo $current_status ? 'checked' : ''; ?> style="width: 3em; height: 1.5em;">
            <label class="form-check-label ms-2" for="playBillingSwitch" style="line-height: 1.5em; padding-top: 4px;">
                Enable Play Billing (Purchase Sheet)
            </label>
        </div>
        <small class="text-muted d-block mt-2 mb-4">
          If disabled, the app will block the Google Play purchase sheet and display the message below to the user.
        </small>
        
        <label class="form-label fw-bold">Disabled Message</label>
        <input type="text" class="form-control" name="play_billing_disabled_message" value="<?php echo htmlspecialchars($current_disabled_message); ?>" placeholder="e.g. Recharge is temporarily unavailable">
        <small class="text-muted d-block mt-1">This message is shown to users when Play Billing is disabled.</small>
      </div>
      <button type="submit" class="btn btn-primary px-4 py-2 mt-3">
          <i class="mdi mdi-content-save me-1"></i> Save Settings
      </button>
    </form>
  </div>
</div>

<?php foot(); ?>
