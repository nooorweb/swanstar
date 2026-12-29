<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../room_weekly_level_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('room_weekly_level_management')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

rwl_ensure_schema($conn);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    try {
        if ($action === 'save_level') {
            $lvl = (int) ($_POST['level_number'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $minGifts = (float) ($_POST['min_gift_coins'] ?? 0);
            $minWins = (int) ($_POST['min_game_wins'] ?? 0);
            $rewardType = trim((string) ($_POST['reward_type'] ?? 'gold'));
            $rewardAmt = (float) ($_POST['reward_amount'] ?? 0);
            $desc = trim((string) ($_POST['reward_description'] ?? ''));
            $active = (int) ($_POST['is_active'] ?? 1);
            if ($lvl < 1 || $lvl > 16 || $name === '') {
                throw new Exception('Level 1-16 and name required');
            }
            $stmt = $conn->prepare('
                INSERT INTO room_weekly_level_config (level_number, name, min_gift_coins, min_game_wins, reward_type, reward_amount, reward_description, is_active)
                VALUES (?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE name=VALUES(name), min_gift_coins=VALUES(min_gift_coins), min_game_wins=VALUES(min_game_wins),
                reward_type=VALUES(reward_type), reward_amount=VALUES(reward_amount), reward_description=VALUES(reward_description), is_active=VALUES(is_active)
            ');
            $stmt->bind_param('isdisdsi', $lvl, $name, $minGifts, $minWins, $rewardType, $rewardAmt, $desc, $active);
            $stmt->execute();
            $stmt->close();
            $message = 'Room level '.$lvl.' saved.';
        } elseif ($action === 'run_rewards') {
            if (!rwl_weekly_reward_enabled($conn)) {
                throw new Exception('Weekly reward is turned off on the dashboard. Turn it on before paying.');
            }
            $summary = rwl_distribute_weekly_rewards($conn, null, true);
            $message = 'Force payout (all countries): paid=' . (int) ($summary['paid'] ?? 0)
                . ' skipped=' . (int) ($summary['skipped'] ?? 0)
                . ' already=' . (int) ($summary['already_processed'] ?? 0)
                . ' errors=' . count($summary['errors'] ?? []);
        } elseif ($action === 'save_timezone') {
            $tz = trim((string) ($_POST['timezone'] ?? 'Asia/Karachi'));
            $conn->query("INSERT INTO app_settings (setting_key, setting_value) VALUES ('weekly_reset_timezone', '".$conn->real_escape_string($tz)."') ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
            $message = 'Timezone set to '.$tz;
        }
    } catch (Exception $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$levels = $conn->query('SELECT * FROM room_weekly_level_config ORDER BY level_number')->fetch_all(MYSQLI_ASSOC);
$bounds = rwl_week_bounds();
$progress = $conn->query("
    SELECT p.*, r.name AS room_name FROM room_weekly_progress p
    LEFT JOIN rooms r ON r.id=p.room_id
    WHERE p.week_start = '".$conn->real_escape_string($bounds['week_start'])."'
    ORDER BY p.current_level DESC, p.gift_coins DESC LIMIT 50
")->fetch_all(MYSQLI_ASSOC);
$tzRow = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key='weekly_reset_timezone' LIMIT 1");
$currentTz = ($tzRow && ($r=$tzRow->fetch_assoc())) ? $r['setting_value'] : 'Asia/Karachi';
$weeklyRewardOn = rwl_weekly_reward_enabled($conn);

head();
?>
<div class="content-wrapper">
  <div class="page-header"><h3 class="page-title">Weekly Room Level System (1–16)</h3></div>
  <?php if ($message): ?><div class="alert alert-<?php echo $messageType; ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

  <div class="card grid-margin"><div class="card-body">
    <p>Week: <strong><?php echo htmlspecialchars($bounds['week_start'].' → '.$bounds['week_end']); ?></strong> |
       Reset: <strong>Monday 12:00 AM</strong> (<?php echo htmlspecialchars($currentTz); ?>) |
       Reward switch: <strong><?php echo $weeklyRewardOn ? 'On' : 'Off'; ?></strong>
       (change it on the dashboard)</p>
    <form method="post" class="form-inline mb-3">
      <input type="hidden" name="action" value="save_timezone">
      <input name="timezone" class="form-control mr-2" value="<?php echo htmlspecialchars($currentTz); ?>" placeholder="Asia/Karachi">
      <button class="btn btn-secondary btn-sm">Save Timezone</button>
    </form>
    <form method="post" class="form-inline" onsubmit="return confirm('FORCE pay 10% to ALL room owners (every country timezone) and reset weekly contribution now?');">
      <input type="hidden" name="action" value="run_rewards">
      <button class="btn btn-warning" <?php echo $weeklyRewardOn ? '' : 'disabled'; ?>>Force Pay 10% + Reset (All Countries Now)</button>
    </form>
  </div></div>

  <div class="row">
    <div class="col-md-5 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Edit Level Config</h4>
        <form method="post">
          <input type="hidden" name="action" value="save_level">
          <div class="form-group"><label>Level (1-16)</label><input type="number" min="1" max="16" name="level_number" class="form-control" required></div>
          <div class="form-group"><label>Name</label><input name="name" class="form-control" required></div>
          <div class="form-group"><label>Min Gift Coins (week)</label><input type="number" step="0.01" name="min_gift_coins" class="form-control"></div>
          <div class="form-group"><label>Min Game Wins (week)</label><input type="number" name="min_game_wins" class="form-control"></div>
          <div class="form-group"><label>Reward Type</label><select name="reward_type" class="form-control"><option value="gold">Gold</option><option value="diamond">Diamond</option><option value="none">None</option></select></div>
          <div class="form-group"><label>Reward Amount</label><input type="number" step="0.01" name="reward_amount" class="form-control"></div>
          <div class="form-group"><label>Description</label><input name="reward_description" class="form-control"></div>
          <div class="form-group"><label>Active</label><select name="is_active" class="form-control"><option value="1">Yes</option><option value="0">No</option></select></div>
          <button class="btn btn-primary">Save Level</button>
        </form>
      </div></div>
    </div>
    <div class="col-md-7 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Level Table</h4>
        <table class="table table-sm table-striped"><thead><tr><th>Lvl</th><th>Name</th><th>Gifts</th><th>Wins</th><th>Reward</th><th>On</th></tr></thead><tbody>
        <?php foreach ($levels as $l): ?>
        <tr><td><?php echo (int)$l['level_number']; ?></td><td><?php echo htmlspecialchars($l['name']); ?></td><td><?php echo $l['min_gift_coins']; ?></td><td><?php echo (int)$l['min_game_wins']; ?></td><td><?php echo $l['reward_type'].' '.$l['reward_amount']; ?></td><td><?php echo $l['is_active']?'✓':'—'; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <h4 class="mt-4">This Week's Room Progress (top 50)</h4>
        <table class="table table-sm"><thead><tr><th>Room</th><th>Level</th><th>Gifts</th><th>Wins</th></tr></thead><tbody>
        <?php foreach ($progress as $p): ?>
        <tr><td><?php echo htmlspecialchars($p['room_name'] ?? 'Room '.$p['room_id']); ?></td><td><?php echo (int)$p['current_level']; ?></td><td><?php echo $p['gift_coins']; ?></td><td><?php echo (int)$p['game_wins']; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
      </div></div>
    </div>
  </div>
</div>
<?php foot(); ?>
