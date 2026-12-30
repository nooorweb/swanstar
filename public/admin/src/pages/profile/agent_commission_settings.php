<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

$message = '';
$message_type = '';

@$conn->query("
    CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(100) NOT NULL,
        setting_value TEXT NULL,
        PRIMARY KEY (setting_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enabled_val = isset($_POST['agent_commission_collect_enabled']) && $_POST['agent_commission_collect_enabled'] === '1' ? '1' : '0';
    $disabled_msg = trim($_POST['agent_commission_collect_disabled_message'] ?? 'Agent commission collect is temporarily disabled. Please try again later.');
    if ($disabled_msg === '') {
        $disabled_msg = 'Agent commission collect is temporarily disabled. Please try again later.';
    }

    $stmt1 = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('agent_commission_collect_enabled', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt1->bind_param('ss', $enabled_val, $enabled_val);
    $ok1 = $stmt1->execute();
    $stmt1->close();

    $legacy = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('agent_commission_enabled', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    if ($legacy) {
        $legacy->bind_param('ss', $enabled_val, $enabled_val);
        $legacy->execute();
        $legacy->close();
    }

    $stmt2 = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('agent_commission_collect_disabled_message', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt2->bind_param('ss', $disabled_msg, $disabled_msg);
    $ok2 = $stmt2->execute();
    $stmt2->close();

    if ($ok1 && $ok2) {
        $message = 'Agent commission collect settings updated.';
        $message_type = 'success';
    } else {
        $message = 'Database error: ' . $conn->error;
        $message_type = 'danger';
    }
}

$current_enabled = false;
$current_disabled_message = 'Agent commission collect is temporarily disabled. Please try again later.';
$saw_collect_flag = false;

$stmt = $conn->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('agent_commission_collect_enabled', 'agent_commission_enabled', 'agent_commission_collect_disabled_message')");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    $legacy_enabled = null;
    while ($row = $result->fetch_assoc()) {
        if ($row['setting_key'] === 'agent_commission_collect_enabled') {
            $saw_collect_flag = true;
            $current_enabled = ($row['setting_value'] === '1' || strtolower((string) $row['setting_value']) === 'true');
        } elseif ($row['setting_key'] === 'agent_commission_enabled') {
            $legacy_enabled = ($row['setting_value'] === '1' || in_array(strtolower((string) $row['setting_value']), ['true', 'on', 'yes'], true));
        } elseif ($row['setting_key'] === 'agent_commission_collect_disabled_message') {
            $current_disabled_message = (string) $row['setting_value'];
        }
    }
    $stmt->close();
    if (!$saw_collect_flag && $legacy_enabled !== null) {
        $current_enabled = $legacy_enabled;
    }
}

head();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="mb-1"><i class="mdi mdi-cash-multiple me-2"></i>Agent Commission Collect</h1>
    <p class="text-muted mb-0">On/off for agency-owner self-collect APIs in <code>agency_manager.php</code>.</p>
  </div>
  <span class="badge <?php echo $current_enabled ? 'bg-success' : 'bg-danger'; ?> fs-6 px-3 py-2">
    <?php echo $current_enabled ? 'ENABLED' : 'DISABLED'; ?>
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
    <h5 class="mb-0"><i class="mdi mdi-toggle-switch me-2"></i>Mobile Collect Kill Switch</h5>
  </div>
  <div class="card-body">
    <form method="post" action="">
      <div class="mb-4">
        <label class="form-label fw-bold fs-5">Collect Status</label>
        <div class="form-check form-switch mt-2">
            <input class="form-check-input" type="checkbox" role="switch" id="agentCommissionSwitch" name="agent_commission_collect_enabled" value="1"
                <?php echo $current_enabled ? 'checked' : ''; ?>
                style="width: 3.5em; height: 1.8em;" onchange="updateLabel(this)">
            <label class="form-check-label ms-2 fw-semibold" for="agentCommissionSwitch" id="switchLabel" style="line-height: 1.8em; padding-top: 2px; font-size: 1.05rem;">
                <?php echo $current_enabled
                    ? 'ON — agency owners can preview/collect commission'
                    : 'OFF — preview/collect APIs return error'; ?>
            </label>
        </div>
        <small class="text-muted d-block mt-2 mb-4">
          Rate: 1,000,000 host diamonds = $0.20 = 200,000 diamonds credited to <code>diamond_coins</code>.
          Admin-paid host diamonds are excluded from pending.
        </small>

        <label class="form-label fw-bold">Disabled Message</label>
        <input type="text" class="form-control form-control-lg" name="agent_commission_collect_disabled_message"
            value="<?php echo htmlspecialchars($current_disabled_message); ?>">
      </div>

      <button type="submit" class="btn btn-primary px-5 py-2 mt-2 fs-5">
          <i class="mdi mdi-content-save me-2"></i>Save Settings
      </button>
    </form>
  </div>
</div>

<div class="card mt-4 border-info">
  <div class="card-header bg-info text-white">
    <h6 class="mb-0">Mobile API</h6>
  </div>
  <div class="card-body">
    <p class="mb-2"><code>POST /agency_manager.php</code></p>
    <ul class="mb-0">
      <li><code>action=preview_agent_commission</code> — <code>agency_id</code>, <code>user_id</code> (owner). No credit.</li>
      <li><code>action=collect_agent_commission</code> — same body. Credits whole pending balance once.</li>
    </ul>
  </div>
</div>

<script>
function updateLabel(el) {
  const label = document.getElementById('switchLabel');
  if (!label) return;
  label.textContent = el.checked
    ? 'ON — agency owners can preview/collect commission'
    : 'OFF — preview/collect APIs return error';
}
</script>

<?php footer(); ?>
