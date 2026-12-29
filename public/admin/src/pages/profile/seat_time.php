<?php
/**
 * Daily seat time — who sat how long, and who received the 1-hour / 2,000 coin reward.
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../daily_seat_activity_helper.php';

head();

if (!check_access('seat_time')) {
    echo '<div class="alert alert-danger"><i class="mdi mdi-lock"></i> Permission denied.</div>';
    foot();
    exit;
}

daily_seat_ensure_schema($conn);

$toggleMessage = '';
$toggleMessageType = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_seat_time') {
    $enabledVal = isset($_POST['seat_time_enabled']) && $_POST['seat_time_enabled'] === '1' ? '1' : '0';
    $disabledMsg = trim((string) ($_POST['seat_time_disabled_message'] ?? ''));
    if ($disabledMsg === '') {
        $disabledMsg = 'Seat time rewards are temporarily unavailable.';
    }
    $rewardRaw = trim((string) ($_POST['seat_time_reward_coins'] ?? ''));
    $rewardCoinsSave = (int) $rewardRaw;
    if ($rewardRaw === '' || !ctype_digit($rewardRaw) || $rewardCoinsSave < 0 || $rewardCoinsSave > 100000000) {
        $toggleMessage = 'Reward coins must be a whole number from 0 to 100,000,000.';
        $toggleMessageType = 'danger';
    } else {
        $ok1 = daily_seat_set_setting($conn, 'seat_time_enabled', $enabledVal);
        $ok2 = daily_seat_set_setting($conn, 'seat_time_disabled_message', $disabledMsg);
        $ok3 = daily_seat_set_setting($conn, 'seat_time_reward_coins', (string) $rewardCoinsSave);
        if ($ok1 && $ok2 && $ok3) {
            $toggleMessage = $enabledVal === '1'
                ? 'Seat Time ENABLED — 1 hour pays ' . number_format($rewardCoinsSave) . ' coins.'
                : 'Seat Time DISABLED — no seat-time tracking or rewards for the app. Reward saved as ' . number_format($rewardCoinsSave) . ' coins.';
            $toggleMessageType = 'success';
        } else {
            $toggleMessage = 'Failed to save Seat Time setting.';
            $toggleMessageType = 'danger';
        }
    }
}

$seatTimeEnabled = daily_seat_enabled($conn);
$seatTimeDisabledMessage = daily_seat_disabled_message($conn);

if ($seatTimeEnabled) {
    daily_seat_flush_occupied($conn);
}

$today = daily_seat_today($conn);
$date = trim((string) ($_GET['date'] ?? $today));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = $today;
}
$userFilter = trim((string) ($_GET['user_id'] ?? ''));

$where = ['t.activity_date = ?'];
$types = 's';
$params = [$date];
if ($userFilter !== '' && ctype_digit($userFilter)) {
    $where[] = '(t.user_id = ? OR u.unique_user_id = ?)';
    $types .= 'is';
    $uid = (int) $userFilter;
    $params[] = $uid;
    $params[] = $userFilter;
}
$whereSql = implode(' AND ', $where);

function seat_time_bind(mysqli_stmt $stmt, string $types, array &$params): void
{
    if ($types === '') {
        return;
    }
    $refs = [$types];
    foreach ($params as $key => &$value) {
        $refs[] = &$value;
    }
    call_user_func_array([$stmt, 'bind_param'], $refs);
}

$summary = [
    'users' => 0,
    'rewarded' => 0,
    'coins' => 0,
    'on_seat' => 0,
];

$sumSql = "
    SELECT
        COUNT(*) AS users,
        SUM(CASE WHEN t.reward_claimed = 1 THEN 1 ELSE 0 END) AS rewarded,
        COALESCE(SUM(t.coins_awarded), 0) AS coins
    FROM daily_seat_time t
    LEFT JOIN users u ON u.id = t.user_id
    WHERE $whereSql
";
$sumStmt = $conn->prepare($sumSql);
if ($sumStmt) {
    seat_time_bind($sumStmt, $types, $params);
    $sumStmt->execute();
    $summary = array_merge($summary, $sumStmt->get_result()->fetch_assoc() ?: []);
    $sumStmt->close();
}

$liveRes = $conn->query("
    SELECT COUNT(*) AS c
    FROM room_seats
    WHERE COALESCE(is_occupied, 0) <> 0 AND user_id IS NOT NULL
");
$summary['on_seat'] = (int) (($liveRes ? $liveRes->fetch_assoc()['c'] : 0) ?? 0);

$liveRows = [];
$liveQ = $conn->query("
    SELECT
        rs.room_id,
        rs.seat_number,
        rs.user_id,
        rs.occupied_at,
        TIMESTAMPDIFF(SECOND, rs.occupied_at, NOW()) AS session_seconds,
        COALESCE(u.unique_user_id, '') AS unique_user_id,
        COALESCE(u.username, u.name, '') AS username,
        COALESCE(NULLIF(r.name, ''), r.room_name, CONCAT('Room #', rs.room_id)) AS room_name
    FROM room_seats rs
    LEFT JOIN users u ON u.id = rs.user_id
    LEFT JOIN rooms r ON r.id = rs.room_id
    WHERE COALESCE(rs.is_occupied, 0) <> 0 AND rs.user_id IS NOT NULL
    ORDER BY session_seconds DESC
    LIMIT 200
");
if ($liveQ) {
    while ($row = $liveQ->fetch_assoc()) {
        $liveRows[] = $row;
    }
}

$rows = [];
$listSql = "
    SELECT
        t.user_id,
        t.total_seconds,
        t.reward_claimed,
        t.coins_awarded,
        t.rewarded_at,
        COALESCE(u.unique_user_id, '') AS unique_user_id,
        COALESCE(u.username, '') AS username,
        COALESCE(u.name, '') AS name
    FROM daily_seat_time t
    LEFT JOIN users u ON u.id = t.user_id
    WHERE $whereSql
    ORDER BY t.reward_claimed DESC, t.total_seconds DESC
    LIMIT 500
";
$listStmt = $conn->prepare($listSql);
if ($listStmt) {
    seat_time_bind($listStmt, $types, $params);
    $listStmt->execute();
    $res = $listStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $listStmt->close();
}

$need = (int) DAILY_SEAT_SECONDS_REQUIRED;
$rewardCoins = daily_seat_reward_coins($conn);
?>

<div class="d-flex justify-content-between align-items-start flex-wrap mb-3">
  <div>
    <h2 class="mb-1"><i class="mdi mdi-timer-sand"></i> Seat Time</h2>
    <p class="text-muted mb-0">
      Daily seat time activity and history. Hourly coin reward is disabled (<?php echo number_format($rewardCoins); ?> coins).
    </p>
  </div>
  <span class="badge <?php echo $seatTimeEnabled ? 'badge-success' : 'badge-danger'; ?> p-2">
    <?php echo $seatTimeEnabled ? 'ENABLED' : 'DISABLED'; ?>
  </span>
</div>

<?php if ($toggleMessage): ?>
<div class="alert alert-<?php echo htmlspecialchars($toggleMessageType); ?>"><?php echo htmlspecialchars($toggleMessage); ?></div>
<?php endif; ?>

<div class="card shadow-sm mb-4 border-<?php echo $seatTimeEnabled ? 'success' : 'danger'; ?>">
  <div class="card-header <?php echo $seatTimeEnabled ? 'bg-success' : 'bg-danger'; ?> text-white">
    <h5 class="mb-0"><i class="mdi mdi-toggle-switch"></i> Seat Time kill switch</h5>
  </div>
  <div class="card-body">
    <p class="text-muted mb-3">
      OFF = no seat-time tracking or coin rewards for the mobile app
      (<code>daily_seat_activity_helper</code> / seat websocket). App can poll
      <code>seat_time_status.php</code> for <code>enabled: false</code>.
    </p>
    <form method="post" class="mb-0">
      <input type="hidden" name="action" value="toggle_seat_time">
      <div class="form-check form-switch mb-3">
        <input class="form-check-input" type="checkbox" role="switch" id="seatTimeSwitch"
            name="seat_time_enabled" value="1"
            <?php echo $seatTimeEnabled ? 'checked' : ''; ?>
            style="width: 3em; height: 1.5em;"
            onchange="document.getElementById('seatTimeLabel').textContent = this.checked ? 'ENABLED — rewards allowed' : 'DISABLED — blocked for app';">
        <label class="form-check-label ml-2 font-weight-bold" for="seatTimeSwitch" id="seatTimeLabel">
          <?php echo $seatTimeEnabled ? 'ENABLED — rewards allowed' : 'DISABLED — blocked for app'; ?>
        </label>
      </div>
      <label class="font-weight-bold" for="seatTimeRewardCoins">1-hour reward (gold coins)</label>
      <input type="number" class="form-control mb-3" id="seatTimeRewardCoins"
          name="seat_time_reward_coins" min="0" max="100000000" step="1" required
          value="<?php echo (int) $rewardCoins; ?>">
      <label class="font-weight-bold">Disabled message (returned to app)</label>
      <input type="text" class="form-control mb-3" name="seat_time_disabled_message"
          value="<?php echo htmlspecialchars($seatTimeDisabledMessage); ?>"
          placeholder="Seat time rewards are temporarily unavailable.">
      <button type="submit" class="btn btn-primary">Save</button>
    </form>
  </div>
</div>

<div class="row mb-4">
  <div class="col-md-3 mb-2">
    <div class="card shadow-sm"><div class="card-body">
      <div class="text-muted small">On seat now</div>
      <div class="h3 mb-0"><?php echo (int) $summary['on_seat']; ?></div>
    </div></div>
  </div>
  <div class="col-md-3 mb-2">
    <div class="card shadow-sm"><div class="card-body">
      <div class="text-muted small">Users this day</div>
      <div class="h3 mb-0"><?php echo (int) $summary['users']; ?></div>
    </div></div>
  </div>
  <div class="col-md-3 mb-2">
    <div class="card shadow-sm"><div class="card-body">
      <div class="text-muted small">Rewards paid</div>
      <div class="h3 mb-0 text-success"><?php echo (int) $summary['rewarded']; ?></div>
    </div></div>
  </div>
  <div class="col-md-3 mb-2">
    <div class="card shadow-sm"><div class="card-body">
      <div class="text-muted small">Coins paid</div>
      <div class="h3 mb-0"><?php echo number_format((float) $summary['coins']); ?></div>
    </div></div>
  </div>
</div>

<div class="card shadow-sm mb-4">
  <div class="card-body">
    <form class="form-inline flex-wrap" method="get">
      <label class="mr-2 font-weight-bold">Date</label>
      <input type="date" name="date" class="form-control mr-3 mb-2" value="<?php echo htmlspecialchars($date); ?>">
      <label class="mr-2">User ID</label>
      <input type="text" name="user_id" class="form-control mr-3 mb-2" placeholder="id or unique ID" value="<?php echo htmlspecialchars($userFilter); ?>">
      <button type="submit" class="btn btn-primary mb-2">Load</button>
      <a href="seat_time.php" class="btn btn-outline-secondary mb-2 ml-2">Today</a>
    </form>
  </div>
</div>

<div class="card shadow-sm mb-4">
  <div class="card-header bg-primary text-white">
    <h5 class="mb-0">Currently on a seat</h5>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="thead-light">
          <tr>
            <th>User ID</th>
            <th>Unique ID</th>
            <th>Name</th>
            <th>Room</th>
            <th>Seat</th>
            <th>This session</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$liveRows): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">Nobody is on a seat right now.</td></tr>
        <?php else: foreach ($liveRows as $r): ?>
          <tr>
            <td><?php echo (int) $r['user_id']; ?></td>
            <td><?php echo htmlspecialchars((string) $r['unique_user_id']); ?></td>
            <td><?php echo htmlspecialchars((string) $r['username']); ?></td>
            <td><?php echo htmlspecialchars((string) $r['room_name']); ?></td>
            <td><?php echo (int) $r['seat_number']; ?></td>
            <td><?php echo htmlspecialchars(daily_seat_format_duration((int) $r['session_seconds'])); ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card shadow-sm mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h5 class="mb-0">Daily record — <?php echo htmlspecialchars($date); ?></h5>
    <small class="text-muted">Need <?php echo daily_seat_format_duration($need); ?> for <?php echo number_format($rewardCoins); ?> coins</small>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-striped table-hover mb-0">
        <thead class="thead-light">
          <tr>
            <th>User ID</th>
            <th>Unique ID</th>
            <th>Name</th>
            <th>Time today</th>
            <th>Progress</th>
            <th>Coins</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No seat time recorded for this date.</td></tr>
        <?php else: foreach ($rows as $r):
            $secs = (int) $r['total_seconds'];
            $pct = $need > 0 ? min(100, (int) round($secs * 100 / $need)) : 0;
            $claimed = (int) $r['reward_claimed'] === 1;
        ?>
          <tr>
            <td><?php echo (int) $r['user_id']; ?></td>
            <td><?php echo htmlspecialchars((string) $r['unique_user_id']); ?></td>
            <td><?php echo htmlspecialchars(trim((string) ($r['name'] ?: $r['username']))); ?></td>
            <td><?php echo htmlspecialchars(daily_seat_format_duration($secs)); ?></td>
            <td style="min-width:140px;">
              <div class="progress" style="height:8px;">
                <div class="progress-bar <?php echo $claimed ? 'bg-success' : 'bg-info'; ?>" style="width:<?php echo $pct; ?>%"></div>
              </div>
              <small><?php echo $pct; ?>%</small>
            </td>
            <td><?php echo $claimed ? number_format((int) $r['coins_awarded']) : '0'; ?></td>
            <td>
              <?php if ($claimed): ?>
                <span class="badge badge-success">Paid</span>
                <?php if (!empty($r['rewarded_at'])): ?>
                  <small class="text-muted d-block"><?php echo htmlspecialchars((string) $r['rewarded_at']); ?></small>
                <?php endif; ?>
              <?php elseif ($secs >= $need): ?>
                <span class="badge badge-warning">Ready</span>
              <?php else: ?>
                <span class="badge badge-secondary">In progress</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php foot(); ?>
