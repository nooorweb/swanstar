<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../lucky_gift_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

ensure_lucky_gift_dynamic_tables($conn);

$message = '';
$message_type = '';

// Load current configuration
$config = lucky_gift_get_dynamic_config($conn);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_lucky_settings') {
    try {
        // 1. Streak settings
        $historyLength = max(1, min(50, (int) ($_POST['history_length'] ?? 10)));
        $maxWins = max(1, min(10, (int) ($_POST['max_consecutive_wins'] ?? 2)));
        $maxLosses = max(1, min(10, (int) ($_POST['max_consecutive_losses'] ?? 2)));
        $batchWindowMs = max(50, min(1000, (int) ($_POST['batch_window_ms'] ?? 200)));

        $newStreak = [
            'history_length' => $historyLength,
            'max_consecutive_wins' => $maxWins,
            'max_consecutive_losses' => $maxLosses,
        ];

        // 2. Thresholds
        $newThresholds = [];
        $postedMin = $_POST['thresh_min'] ?? [];
        $postedMax = $_POST['thresh_max'] ?? [];
        $postedProb = $_POST['thresh_prob'] ?? [];
        $postedW50 = $_POST['thresh_w50'] ?? [];
        $postedW1000 = $_POST['thresh_w1000'] ?? [];
        $postedW2000 = $_POST['thresh_w2000'] ?? [];
        $postedW5000 = $_POST['thresh_w5000'] ?? [];

        if (is_array($postedMin)) {
            foreach ($postedMin as $idx => $minVal) {
                $minR = max(1, (int) $minVal);
                $maxR = max($minR, (int) ($postedMax[$idx] ?? $minR));
                $prob = max(0.0, min(100.0, (float) ($postedProb[$idx] ?? 50.0)));
                $w50 = max(0, (int) ($postedW50[$idx] ?? 0));
                $w1000 = max(0, (int) ($postedW1000[$idx] ?? 0));
                $w2000 = max(0, (int) ($postedW2000[$idx] ?? 0));
                $w5000 = max(0, (int) ($postedW5000[$idx] ?? 0));

                $newThresholds[] = [
                    'min_recipients' => $minR,
                    'max_recipients' => $maxR,
                    'win_prob' => $prob,
                    'weights' => [
                        'type_50' => $w50,
                        'type_1000' => $w1000,
                        'type_2000' => $w2000,
                        'type_5000' => $w5000,
                    ],
                ];
            }
        }

        if (empty($newThresholds)) {
            $newThresholds = $config['thresholds'];
        } else {
            usort($newThresholds, static function ($a, $b) {
                return $a['min_recipients'] <=> $b['min_recipients'];
            });
        }

        // 3. Types config
        $newTypes = $config['types'];
        foreach (['type_50', 'type_1000', 'type_2000', 'type_5000'] as $k) {
            if (isset($_POST["type_{$k}_default_multiplier"])) {
                $newTypes[$k]['default_multiplier'] = max(1, (int) $_POST["type_{$k}_default_multiplier"]);
            }
            if (isset($_POST["type_{$k}_default_win_coins"])) {
                $newTypes[$k]['default_win_coins'] = max(1, (int) $_POST["type_{$k}_default_win_coins"]);
            }
            if (isset($_POST["type_{$k}_base_weight"])) {
                $newTypes[$k]['base_weight'] = max(0, (int) $_POST["type_{$k}_base_weight"]);
            }
        }

        $fullNewConfig = [
            'streak' => $newStreak,
            'batch_window_ms' => $batchWindowMs,
            'thresholds' => $newThresholds,
            'types' => $newTypes,
        ];

        if (lucky_gift_save_dynamic_config($conn, $fullNewConfig)) {
            $config = $fullNewConfig;
            $message = 'Lucky Gift winning logic settings updated successfully!';
            $message_type = 'success';
        } else {
            $message = 'Failed to save configuration to database.';
            $message_type = 'danger';
        }
    } catch (Throwable $e) {
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'danger';
    }
}

// Fetch recent batch activity for admin monitoring
$recentBatches = [];
try {
    $res = $conn->query("SELECT * FROM lucky_gift_send_batches ORDER BY id DESC LIMIT 15");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $recentBatches[] = $row;
        }
    }
} catch (Throwable $e) {
    // ignore
}

head();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="mb-1"><i class="mdi mdi-gift-outline text-warning me-2"></i>Lucky Gift — Dynamic Winning Settings</h1>
    <p class="text-muted mb-0">Configure dynamic win chances by recipient count, streak prevention, and prize weights for the 4 winning banner types.</p>
  </div>
  <a href="gift_send_settings.php" class="btn btn-outline-secondary">
    <i class="mdi mdi-toggle-switch me-1"></i>Gift Kill Switch
  </a>
</div>

<?php if ($message): ?>
<div class="alert alert-<?php echo htmlspecialchars($message_type); ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<form method="post" action="">
  <input type="hidden" name="action" value="save_lucky_settings">

  <!-- 1. STREAK CONTROL -->
  <div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-primary text-white">
      <h5 class="mb-0"><i class="mdi mdi-history me-2"></i>Sender Streak Prevention</h5>
    </div>
    <div class="card-body">
      <p class="text-muted small">
        Prevents long runs of consecutive wins or losses for the same sender. Alternates outcomes (e.g. Win, Loss, Win, Loss) inside the configured limits.
      </p>
      <div class="row g-3">
        <div class="col-md-3">
          <label class="form-label fw-bold">Recent Results to Remember</label>
          <input type="number" class="form-control" name="history_length" min="2" max="50"
                 value="<?php echo (int) ($config['streak']['history_length'] ?? 10); ?>" required>
          <div class="form-text">Number of recent spins tracked per sender.</div>
        </div>
        <div class="col-md-3">
          <label class="form-label fw-bold">Max Consecutive Wins</label>
          <input type="number" class="form-control" name="max_consecutive_wins" min="1" max="10"
                 value="<?php echo (int) ($config['streak']['max_consecutive_wins'] ?? 2); ?>" required>
          <div class="form-text">After reaching this limit, a loss is forced.</div>
        </div>
        <div class="col-md-3">
          <label class="form-label fw-bold">Max Consecutive Losses</label>
          <input type="number" class="form-control" name="max_consecutive_losses" min="1" max="10"
                 value="<?php echo (int) ($config['streak']['max_consecutive_losses'] ?? 2); ?>" required>
          <div class="form-text">After reaching this limit, a win is forced.</div>
        </div>
        <div class="col-md-3">
          <label class="form-label fw-bold">Multi-Receiver Batch Window (ms)</label>
          <input type="number" class="form-control" name="batch_window_ms" min="50" max="1000" step="50"
                 value="<?php echo (int) ($config['batch_window_ms'] ?? 200); ?>" required>
          <div class="form-text">Collects concurrent receiver calls into 1 send.</div>
        </div>
      </div>
    </div>
  </div>

  <!-- 2. RECIPIENT COUNT THRESHOLDS & WIN PROBABILITY -->
  <div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
      <h5 class="mb-0"><i class="mdi mdi-account-multiple-outline me-2"></i>Recipient-Count Thresholds & Win Probability</h5>
      <button type="button" class="btn btn-sm btn-light" onclick="addThresholdRow()">
        <i class="mdi mdi-plus me-1"></i>Add Threshold Tier
      </button>
    </div>
    <div class="card-body">
      <p class="text-muted small">
        More recipients increase the chance to win and allow reaching higher prize tiers (1000+, 2000+, 5000+). Each threshold defines its win probability and type weights.
      </p>

      <div class="table-responsive">
        <table class="table table-bordered align-middle" id="thresholdsTable">
          <thead class="table-light">
            <tr>
              <th style="width: 14%;">Min Recipients</th>
              <th style="width: 14%;">Max Recipients</th>
              <th style="width: 16%;">Win Probability (%)</th>
              <th style="width: 13%;">Weight: 50+</th>
              <th style="width: 13%;">Weight: 1000+</th>
              <th style="width: 13%;">Weight: 2000+</th>
              <th style="width: 13%;">Weight: 5000+</th>
              <th style="width: 4%;"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (($config['thresholds'] ?? []) as $idx => $th): ?>
            <tr>
              <td>
                <input type="number" class="form-control form-control-sm" name="thresh_min[]" min="1" max="999"
                       value="<?php echo (int) $th['min_recipients']; ?>" required>
              </td>
              <td>
                <input type="number" class="form-control form-control-sm" name="thresh_max[]" min="1" max="999"
                       value="<?php echo (int) $th['max_recipients']; ?>" required>
              </td>
              <td>
                <div class="input-group input-group-sm">
                  <input type="number" class="form-control" name="thresh_prob[]" min="0" max="100" step="0.5"
                         value="<?php echo (float) $th['win_prob']; ?>" required>
                  <span class="input-group-text">%</span>
                </div>
              </td>
              <td>
                <input type="number" class="form-control form-control-sm" name="thresh_w50[]" min="0" max="1000"
                       value="<?php echo (int) ($th['weights']['type_50'] ?? 25); ?>" required>
              </td>
              <td>
                <input type="number" class="form-control form-control-sm" name="thresh_w1000[]" min="0" max="1000"
                       value="<?php echo (int) ($th['weights']['type_1000'] ?? 25); ?>" required>
              </td>
              <td>
                <input type="number" class="form-control form-control-sm" name="thresh_w2000[]" min="0" max="1000"
                       value="<?php echo (int) ($th['weights']['type_2000'] ?? 25); ?>" required>
              </td>
              <td>
                <input type="number" class="form-control form-control-sm" name="thresh_w5000[]" min="0" max="1000"
                       value="<?php echo (int) ($th['weights']['type_5000'] ?? 25); ?>" required>
              </td>
              <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)">
                  <i class="mdi mdi-delete"></i>
                </button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- 3. THE 4 EXISTING WINNING TYPES -->
  <div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-dark text-white">
      <h5 class="mb-0"><i class="mdi mdi-trophy-variant me-2"></i>The 4 Winning Types (App Banner Notice Mapping)</h5>
    </div>
    <div class="card-body">
      <div class="alert alert-info py-2 small mb-3">
        <i class="mdi mdi-information me-1"></i>
        The app selects the banner from <code>win_coins</code>. Multipliers 5 and 100 hide global notices in the app, so the system automatically ensures banner wins use eligible multipliers.
      </div>

      <div class="row g-3">
        <?php foreach (['type_50', 'type_1000', 'type_2000', 'type_5000'] as $k):
            $typeData = $config['types'][$k] ?? [];
            $cardColor = $k === 'type_50' ? 'secondary' : ($k === 'type_1000' ? 'info' : ($k === 'type_2000' ? 'warning' : 'danger'));
        ?>
        <div class="col-md-6 col-lg-3">
          <div class="card border border-<?php echo $cardColor; ?> h-100">
            <div class="card-header bg-<?php echo $cardColor; ?> <?php echo in_array($cardColor, ['warning', 'info']) ? 'text-dark' : 'text-white'; ?> py-2">
              <strong class="fs-6"><?php echo htmlspecialchars($typeData['name'] ?? $k); ?></strong>
              <span class="badge bg-light text-dark float-end"><?php echo htmlspecialchars($typeData['banner'] ?? ''); ?></span>
            </div>
            <div class="card-body py-2">
              <div class="mb-2">
                <small class="text-muted d-block">Coin Range</small>
                <strong><?php echo number_format($typeData['min_win_coins']); ?> – <?php echo number_format($typeData['max_win_coins']); ?> coins</strong>
              </div>
              <div class="mb-2">
                <label class="form-label small fw-bold mb-0">Default Win Coins</label>
                <input type="number" class="form-control form-control-sm"
                       name="type_<?php echo $k; ?>_default_win_coins"
                       min="<?php echo (int) $typeData['min_win_coins']; ?>"
                       max="<?php echo (int) $typeData['max_win_coins']; ?>"
                       value="<?php echo (int) ($typeData['default_win_coins'] ?? 100); ?>">
              </div>
              <div class="mb-2">
                <label class="form-label small fw-bold mb-0">Default Multiplier</label>
                <input type="number" class="form-control form-control-sm"
                       name="type_<?php echo $k; ?>_default_multiplier"
                       min="1" max="5000"
                       value="<?php echo (int) ($typeData['default_multiplier'] ?? 10); ?>">
              </div>
              <div class="mb-1">
                <small class="text-muted d-block">Eligible Multipliers</small>
                <code><?php echo implode('x, ', $typeData['eligible_multipliers'] ?? []); ?>x</code>
              </div>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="d-flex justify-content-end mb-4">
    <button type="submit" class="btn btn-primary px-5 py-2 fs-5">
      <i class="mdi mdi-content-save me-2"></i>Save All Settings
    </button>
  </div>
</form>

<!-- 4. RECENT ACTIVITY INSPECTOR -->
<div class="card shadow-sm border-0 mb-4">
  <div class="card-header bg-secondary text-white">
    <h5 class="mb-0"><i class="mdi mdi-view-list me-2"></i>Recent Multi-Recipient Send Batches (Live Activity)</h5>
  </div>
  <div class="card-body">
    <?php if (empty($recentBatches)): ?>
      <p class="text-muted mb-0">No lucky gift send batches recorded yet.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm table-striped align-middle">
          <thead>
            <tr>
              <th>ID</th>
              <th>Sender</th>
              <th>Room</th>
              <th>Gift ID</th>
              <th>Recipients</th>
              <th>Outcome</th>
              <th>Multiplier</th>
              <th>Win Coins</th>
              <th>Type</th>
              <th>Time</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentBatches as $b): ?>
            <tr>
              <td>#<?php echo (int) $b['id']; ?></td>
              <td>User <?php echo (int) $b['sender_id']; ?></td>
              <td><code><?php echo htmlspecialchars($b['room_id'] ?: 'None'); ?></code></td>
              <td><?php echo (int) $b['gift_id']; ?></td>
              <td><span class="badge bg-info text-dark"><?php echo (int) $b['recipient_count']; ?> recipient(s)</span></td>
              <td>
                <?php if ((int) $b['is_win'] === 1): ?>
                  <span class="badge bg-success">WIN</span>
                <?php else: ?>
                  <span class="badge bg-secondary">LOSS</span>
                <?php endif; ?>
              </td>
              <td><?php echo (int) $b['multiplier']; ?>x</td>
              <td><strong><?php echo number_format((float) $b['win_coins']); ?></strong></td>
              <td><code><?php echo htmlspecialchars($b['type_key'] ?: '—'); ?></code></td>
              <td class="small text-muted"><?php echo date('Y-m-d H:i:s', (int) $b['created_at_ts']); ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
function removeRow(btn) {
    const row = btn.closest('tr');
    const tbody = document.getElementById('thresholdsTable').querySelector('tbody');
    if (tbody.querySelectorAll('tr').length > 1) {
        row.remove();
    } else {
        alert('You must keep at least one threshold tier.');
    }
}

function addThresholdRow() {
    const tbody = document.getElementById('thresholdsTable').querySelector('tbody');
    const newRow = document.createElement('tr');
    newRow.innerHTML = `
        <td><input type="number" class="form-control form-control-sm" name="thresh_min[]" min="1" max="999" value="1" required></td>
        <td><input type="number" class="form-control form-control-sm" name="thresh_max[]" min="1" max="999" value="1" required></td>
        <td>
            <div class="input-group input-group-sm">
                <input type="number" class="form-control" name="thresh_prob[]" min="0" max="100" step="0.5" value="50" required>
                <span class="input-group-text">%</span>
            </div>
        </td>
        <td><input type="number" class="form-control form-control-sm" name="thresh_w50[]" min="0" max="1000" value="25" required></td>
        <td><input type="number" class="form-control form-control-sm" name="thresh_w1000[]" min="0" max="1000" value="25" required></td>
        <td><input type="number" class="form-control form-control-sm" name="thresh_w2000[]" min="0" max="1000" value="25" required></td>
        <td><input type="number" class="form-control form-control-sm" name="thresh_w5000[]" min="0" max="1000" value="25" required></td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)">
                <i class="mdi mdi-delete"></i>
            </button>
        </td>
    `;
    tbody.appendChild(newRow);
}
</script>

<?php foot(); ?>
