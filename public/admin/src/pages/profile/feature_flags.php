<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

$conn->query("
    CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(50) PRIMARY KEY,
        setting_value TEXT,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $flag = trim((string) ($_POST['flag'] ?? ''));

    if ($flag === 'lucky_gift') {
        $enabled_val = isset($_POST['lucky_gift_enabled']) && $_POST['lucky_gift_enabled'] === '1' ? '1' : '0';
        $disabled_msg = trim((string) ($_POST['lucky_gift_disabled_message'] ?? ''));
        if ($disabled_msg === '') {
            $disabled_msg = 'Lucky Gift is temporarily disabled.';
        }

        $stmt1 = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('lucky_gift_enabled', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt1->bind_param('ss', $enabled_val, $enabled_val);
        $ok1 = $stmt1->execute();
        $stmt1->close();

        $stmt2 = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('lucky_gift_disabled_message', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt2->bind_param('ss', $disabled_msg, $disabled_msg);
        $ok2 = $stmt2->execute();
        $stmt2->close();

        if ($ok1 && $ok2) {
            $message = 'Lucky Gift feature flag updated successfully.';
            $message_type = 'success';
        } else {
            $message = 'Database error: ' . $conn->error;
            $message_type = 'danger';
        }
    } elseif ($flag === 'agent_commission') {
        $enabled_val = isset($_POST['agent_commission_enabled']) && $_POST['agent_commission_enabled'] === '1' ? '1' : '0';

        $stmt = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('agent_commission_enabled', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $sync = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('agent_commission_collect_enabled', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        if ($sync) {
            $sync->bind_param('ss', $enabled_val, $enabled_val);
            $sync->execute();
            $sync->close();
        }
        $stmt->bind_param('ss', $enabled_val, $enabled_val);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            $message = 'Agent Commission feature flag updated successfully.';
            $message_type = 'success';
        } else {
            $message = 'Database error: ' . $conn->error;
            $message_type = 'danger';
        }
    } else {
        $message = 'Unknown feature flag.';
        $message_type = 'danger';
    }
}

$lucky_enabled = false;
$lucky_disabled_message = 'Lucky Gift is temporarily disabled.';
$commission_enabled = true;

$stmt = $conn->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('lucky_gift_enabled', 'lucky_gift_disabled_message', 'agent_commission_enabled')");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        if ($row['setting_key'] === 'lucky_gift_enabled') {
            $raw = strtolower(trim((string) $row['setting_value']));
            $lucky_enabled = ($raw === '1' || $raw === 'true' || $raw === 'yes' || $raw === 'on');
        } elseif ($row['setting_key'] === 'lucky_gift_disabled_message') {
            $msg = trim((string) $row['setting_value']);
            if ($msg !== '') {
                $lucky_disabled_message = $msg;
            }
        } elseif ($row['setting_key'] === 'agent_commission_enabled') {
            $raw = strtolower(trim((string) $row['setting_value']));
            $commission_enabled = ($raw === '1' || $raw === 'true' || $raw === 'yes' || $raw === 'on');
        }
    }
    $stmt->close();
}

head();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="mb-1"><i class="mdi mdi-flag-variant me-2"></i>Feature Flags</h1>
    <p class="text-muted mb-0">Toggle product features without deploying code. Changes apply immediately to API / WebSocket checks.</p>
  </div>
</div>

<?php if ($message): ?>
<div class="alert alert-<?php echo htmlspecialchars($message_type); ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm border-0 mb-4">
  <div class="card-header <?php echo $lucky_enabled ? 'bg-success' : 'bg-danger'; ?> text-white d-flex justify-content-between align-items-center">
    <h5 class="mb-0"><i class="mdi mdi-dice-multiple me-2"></i>Lucky Gift</h5>
    <span class="badge <?php echo $lucky_enabled ? 'bg-light text-success' : 'bg-light text-danger'; ?> fs-6">
      <?php echo $lucky_enabled ? 'ENABLED' : 'DISABLED'; ?>
    </span>
  </div>
  <div class="card-body">
    <form method="post" action="">
      <input type="hidden" name="flag" value="lucky_gift">

      <div class="mb-4">
        <label class="form-label fw-bold fs-5">Lucky Gift Status</label>
        <div class="form-check form-switch mt-2">
          <input class="form-check-input" type="checkbox" role="switch" id="luckyGiftSwitch"
              name="lucky_gift_enabled" value="1"
              <?php echo $lucky_enabled ? 'checked' : ''; ?>
              style="width: 3.5em; height: 1.8em;"
              onchange="updateLuckyLabel(this)">
          <label class="form-check-label ms-2 fw-semibold" for="luckyGiftSwitch" id="luckyGiftLabel"
              style="line-height: 1.8em; padding-top: 2px; font-size: 1.05rem;">
            <?php echo $lucky_enabled
                ? 'Lucky Gift is ENABLED — users can spin'
                : 'Lucky Gift is DISABLED — spins and lucky category are blocked'; ?>
          </label>
        </div>
        <small class="text-muted d-block mt-2 mb-4">
          Only affects Lucky Gift. Normal gifts and Lucky Bag are not changed.
        </small>

        <label class="form-label fw-bold">Disabled Message (shown to users)</label>
        <input type="text" class="form-control form-control-lg" name="lucky_gift_disabled_message"
            value="<?php echo htmlspecialchars($lucky_disabled_message); ?>"
            placeholder="Lucky Gift is temporarily disabled.">
        <small class="text-muted d-block mt-1">Returned by API / WebSocket when Lucky Gift is off.</small>
      </div>

      <button type="submit" class="btn btn-primary px-5 py-2 fs-5">
        <i class="mdi mdi-content-save me-2"></i>Save Lucky Gift Flag
      </button>
    </form>
  </div>
</div>

<div class="card border-warning mb-4">
  <div class="card-header bg-warning text-dark">
    <h6 class="mb-0"><i class="mdi mdi-information-outline me-1"></i> What Lucky Gift disabled blocks</h6>
  </div>
  <div class="card-body">
    <ul class="mb-0">
      <li><code>POST /lucky_gift_api.php</code> — spin requests rejected</li>
      <li>Gift WebSocket — lucky category sends rejected</li>
      <li><code>POST /send_gift.php</code> — lucky category gifts rejected</li>
      <li>Gift listings — <code>lucky</code> category hidden from panels</li>
    </ul>
  </div>
</div>

<div class="card shadow-sm border-0 mb-4">
  <div class="card-header <?php echo $commission_enabled ? 'bg-success' : 'bg-danger'; ?> text-white d-flex justify-content-between align-items-center">
    <h5 class="mb-0"><i class="mdi mdi-cash-multiple me-2"></i>Agent Commission Self-Collection</h5>
    <span class="badge <?php echo $commission_enabled ? 'bg-light text-success' : 'bg-light text-danger'; ?> fs-6">
      <?php echo $commission_enabled ? 'ENABLED' : 'DISABLED'; ?>
    </span>
  </div>
  <div class="card-body">
    <form method="post" action="">
      <input type="hidden" name="flag" value="agent_commission">

      <div class="mb-4">
        <label class="form-label fw-bold fs-5">Agent Commission Status</label>
        <div class="form-check form-switch mt-2">
          <input class="form-check-input" type="checkbox" role="switch" id="commissionSwitch"
              name="agent_commission_enabled" value="1"
              <?php echo $commission_enabled ? 'checked' : ''; ?>
              style="width: 3.5em; height: 1.8em;"
              onchange="updateCommissionLabel(this)">
          <label class="form-check-label ms-2 fw-semibold" for="commissionSwitch" id="commissionLabel"
              style="line-height: 1.8em; padding-top: 2px; font-size: 1.05rem;">
            <?php echo $commission_enabled
                ? 'Commission collection is ENABLED — agency owners can preview and collect'
                : 'Commission collection is DISABLED — API returns enabled: false (app hides Commission card)'; ?>
          </label>
        </div>
        <small class="text-muted d-block mt-2">
          When disabled, <code>POST /agency_manager.php?action=preview_agent_commission</code> and <code>collect_agent_commission</code> return <code>{"status":"error","message":"Commission collection is off","enabled":false}</code>. The mobile app hides the entire Commission card.
        </small>
      </div>

      <button type="submit" class="btn btn-primary px-5 py-2 fs-5">
        <i class="mdi mdi-content-save me-2"></i>Save Commission Flag
      </button>
    </form>
  </div>
</div>

<script>
function updateLuckyLabel(checkbox) {
    const label = document.getElementById('luckyGiftLabel');
    if (checkbox.checked) {
        label.textContent = 'Lucky Gift is ENABLED — users can spin';
    } else {
        label.textContent = 'Lucky Gift is DISABLED — spins and lucky category are blocked';
    }
}

function updateCommissionLabel(checkbox) {
    const label = document.getElementById('commissionLabel');
    if (checkbox.checked) {
        label.textContent = 'Commission collection is ENABLED — agency owners can preview and collect';
    } else {
        label.textContent = 'Commission collection is DISABLED — API returns enabled: false (app hides Commission card)';
    }
}
</script>

<?php foot(); ?>
