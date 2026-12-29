<?php
/** Local DB regression: php tests/room_weekly_settlement_test.php (127.0.0.1:33316 only). */
declare(strict_types=1);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('127.0.0.1', 'root', '', '', 33316);
$db = 'swanstar_room_reward_test_' . date('Ymd_His') . '_' . getmypid();
$conn->query("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($db);
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '+00:00'");
// Isolate schema bootstrapping, trophy display, and push delivery; exercise real wallet/settlement code.
function rwl_ensure_schema(mysqli $conn): void {}
function room_trophy_reset_one(mysqli $conn, int $roomId): void {}
function rwl_send_assistant_notice(mysqli $conn, int $receiverId, string $title, string $content): bool {
    if ((int) $conn->query('SELECT @@in_transaction')->fetch_row()[0] !== 0) {
        throw new RuntimeException('Notice sent before commit');
    }
    if (!empty($GLOBALS['fail_notice'])) throw new RuntimeException('Simulated push outage');
    $stmt = $conn->prepare('INSERT INTO test_notices (user_id, content) VALUES (?, ?)');
    $stmt->bind_param('is', $receiverId, $content);
    return $stmt->execute();
}
require_once __DIR__ . '/../public/room_weekly_level_helper.php';
$schema = [
    'users' => 'id INT PRIMARY KEY, unique_user_id VARCHAR(32), name VARCHAR(100), username VARCHAR(100), profile_url TEXT, country VARCHAR(100), timezone VARCHAR(100), is_banned TINYINT DEFAULT 0, gold_coins DECIMAL(20,2) DEFAULT 0',
    'user_coins' => 'user_id INT PRIMARY KEY, gold_coins DECIMAL(20,2) DEFAULT 0, diamond_coins DECIMAL(20,2) DEFAULT 0, created_at DATETIME, updated_at DATETIME',
    'rooms' => 'id INT PRIMARY KEY, creator_id INT, host_user_id INT, room_code VARCHAR(32), name VARCHAR(100), room_name VARCHAR(100)',
    'app_settings' => 'setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT',
    'gift_transactions' => 'id INT AUTO_INCREMENT PRIMARY KEY, room_id INT, sender_id INT, gift_price DECIMAL(20,2), quantity INT DEFAULT 1, coin_type VARCHAR(20), created_at DATETIME',
    'lucky_gift_share_ledger' => 'id INT AUTO_INCREMENT PRIMARY KEY, room_id INT, sender_id INT, receiver_id INT, hit_value DECIMAL(20,2), created_at DATETIME',
    'room_weekly_level_config' => 'level_number INT PRIMARY KEY, min_gift_coins DECIMAL(20,2), min_game_wins INT, is_active TINYINT DEFAULT 1',
    'room_weekly_progress' => 'id INT AUTO_INCREMENT PRIMARY KEY, room_id INT, week_start DATE, week_end DATE, gift_coins DECIMAL(20,2) DEFAULT 0, game_wins INT DEFAULT 0, current_level INT DEFAULT 1, is_finalized TINYINT DEFAULT 0, rewards_distributed TINYINT DEFAULT 0, updated_at DATETIME, UNIQUE KEY (room_id,week_start)',
    'room_weekly_reward_log' => 'id INT AUTO_INCREMENT PRIMARY KEY, room_id INT, user_id INT, week_start DATE, level_reached INT, reward_type VARCHAR(50), reward_amount DECIMAL(20,2), created_at DATETIME, UNIQUE KEY (room_id,week_start,reward_type)',
    'room_reward_ledger' => 'id INT AUTO_INCREMENT PRIMARY KEY, room_id INT, gift_transaction_id INT UNIQUE, receiver_backup DECIMAL(20,2), owner_weekly_pool DECIMAL(20,2), week_start DATE, week_end DATE',
    'coin_transactions' => 'id INT AUTO_INCREMENT PRIMARY KEY, sender_id INT, receiver_id INT, gold_coins_sent DECIMAL(20,2), diamond_coins_received DECIMAL(20,2), transaction_type VARCHAR(50), room_id INT, description TEXT, created_at DATETIME',
    'test_notices' => 'id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, content TEXT',
];
foreach ($schema as $table => $columns) $conn->query("CREATE TABLE `$table` ($columns) ENGINE=InnoDB");
// Exercise the online index migration twice against the real local engine.
$indexSql = file_get_contents(__DIR__ . '/../sql/room_weekly_gift_indexes_2026_12.sql');
foreach ([1,2] as $run) {
    $conn->multi_query($indexSql);
    do { if ($result = $conn->store_result()) $result->free(); } while ($conn->more_results() && $conn->next_result());
}
$conn->query("INSERT INTO users (id,unique_user_id,name,username,country) VALUES (20053828,'20053828','Arsh','Arsh','Pakistan'),(90085831,'K804','Haroon','Haroon','Pakistan')");
$conn->query("INSERT INTO rooms (id,creator_id,name) VALUES (233,90085831,'Welcome'),(579,20053828,'Admin Room')");
$conn->query('INSERT INTO user_coins (user_id) VALUES (20053828),(90085831)');
$conn->query('INSERT INTO room_weekly_level_config VALUES (1,0,0,1),(2,1000,0,1)');
$checks = 0;
function rw_check(bool $ok, string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function rw_scalar(string $sql): string {
    return (string) $GLOBALS['conn']->query($sql)->fetch_row()[0];
}
function rw_gift(int $room, string $amount, string $at, int $quantity = 1, string $type = 'gold'): int {
    global $conn;
    $stmt = $conn->prepare('INSERT INTO gift_transactions (room_id,sender_id,gift_price,quantity,coin_type,created_at) VALUES (?,20053828,?,?,?,?)');
    $stmt->bind_param('isiss', $room, $amount, $quantity, $type, $at);
    $stmt->execute();
    return (int) $conn->insert_id;
}
function rw_lucky(int $room, string $amount, string $at): void {
    global $conn;
    $stmt = $conn->prepare('INSERT INTO lucky_gift_share_ledger (room_id,sender_id,receiver_id,hit_value,created_at) VALUES (?,20053828,20053828,?,?)');
    $stmt->bind_param('iss', $room, $amount, $at);
    $stmt->execute();
}
rw_check(rw_scalar("SELECT COUNT(DISTINCT TABLE_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME='idx_rwl_room_created'") === '2', 'Room/time indexes installed idempotently');

$windows = [
    ['2026-11-30','2026-12-06','Asia/Karachi','2026-11-29 19:00:00','2026-12-06 19:00:00'],
    ['2026-11-30','2026-12-06','Asia/Kolkata','2026-11-29 18:30:00','2026-12-06 18:30:00'],
    ['2026-11-30','2026-12-06','America/New_York','2026-11-30 05:00:00','2026-12-07 05:00:00'],
    ['2026-03-02','2026-03-08','America/New_York','2026-03-02 05:00:00','2026-03-09 04:00:00'],
    ['2026-10-26','2026-11-01','America/New_York','2026-10-26 04:00:00','2026-11-02 05:00:00'],
    ['2026-12-28','2027-01-03','UTC','2026-12-28 00:00:00','2027-01-04 00:00:00'],
];
foreach ($windows as [$start,$end,$tz,$expectedStart,$expectedEnd]) {
    rw_check(rwl_gift_week_utc_bounds($start,$end,$tz) === [$expectedStart,$expectedEnd], "Wrong UTC bounds for $tz $start");
}
rw_gift(233, '999999999', '2026-11-29 18:59:59');
rw_gift(233, '190100000', '2026-11-29 19:00:00');
rw_gift(233, '145607299', '2026-12-02 12:00:00');
rw_gift(233, '1', '2026-12-06 18:59:59');
rw_gift(233, '999999999', '2026-12-06 19:00:00');
rw_gift(579, '12500000', '2026-11-29 22:30:00');
rw_gift(579, '16252932', '2026-12-02 12:00:00', 2);
rw_lucky(579, '1800', '2026-12-02 12:01:00');
rw_lucky(233, '9000000', '2026-11-29 18:59:59');
rw_lucky(233, '8000000', '2026-12-06 19:00:00');
rw_check(rwl_sum_gift_transactions_for_week($conn,233,'2026-11-30','2026-12-06') === 335707300.0, 'Include opening five hours and exclude next Monday');
rw_check(rwl_sum_gift_transactions_for_week($conn,579,'2026-11-30','2026-12-06') === 45007664.0, 'Normal quantity plus lucky ledger uses exact local week');
// A stale, inflated cache must not become a payment.
$conn->query("INSERT INTO room_weekly_progress (room_id,week_start,week_end,gift_coins) VALUES (233,'2026-11-30','2026-12-06',999999999)");
rw_check((float)rwl_reconcile_gift_progress_for_week($conn,233,'2026-11-30','2026-12-06')['gift_coins'] === 335707300.0, 'Replace stale cache with authoritative gifts');
$current = rwl_week_bounds_for_room($conn,579);
$currentStart = $current['week_start'];
rw_gift(579,'1000',$currentStart.' 01:00:00');
rwl_get_progress($conn,579);
$conn->query("UPDATE room_weekly_progress SET game_wins=7,gift_coins=999999999 WHERE room_id=579 AND week_start='$currentStart'");
$liveProgress = rwl_reconcile_gift_progress($conn,579);
rw_check((float)$liveProgress['gift_coins'] === 1000.0, 'Current progress self-heals');
rw_lucky(579,'100',$currentStart.' 01:01:00');
rw_lucky(579,'100',$currentStart.' 01:01:01');
foreach ([1,2] as $replay) {
    rw_check((float)rwl_add_gift_progress($conn,579,200,null)['gift_coins'] === 1200.0, 'Lucky hook/replay does not double count');
}
$contribution = rwl_get_contribution($conn,579,20053828);
rw_check((float)$contribution['total_contribution'] === 1200.0, 'Contribution podium uses same UTC window');
$response = rwl_format_progress_response($conn,579);
rw_check($response['reward_rate_percent'] === 10 && $response['available_reward'] === 120, 'API rate remains 10%');

foreach ([233 => [90085831,33570730],579 => [20053828,4500766]] as $room => [$owner,$reward]) {
    $result = rwl_distribute_room_weekly_10pct_reward($conn,$room,'2026-11-30');
    rw_check($result['status'] === 'success' && $result['reward_gold'] === $reward, 'Correct complete weekly payout');
    rw_check(rw_scalar("SELECT gold_coins FROM user_coins WHERE user_id=$owner") === "$reward.00", 'Canonical wallet credited');
    rw_check(rw_scalar("SELECT gold_coins FROM users WHERE id=$owner") === "$reward.00", 'User mirror matches');
    rw_check(rw_scalar("SELECT gold_coins_sent FROM coin_transactions WHERE receiver_id=$owner") === "$reward.00", 'Wallet audit matches payout');
    rw_check(rw_scalar("SELECT COUNT(*) FROM test_notices WHERE user_id=$owner") === '1', 'One notice after commit');
    rw_check(rwl_distribute_room_weekly_10pct_reward($conn,$room,'2026-11-30')['status'] === 'already_processed', 'Retry prevented');
    rw_check(rw_scalar("SELECT gold_coins FROM user_coins WHERE user_id=$owner") === "$reward.00", 'Retry never credits again');
    rw_check(rw_scalar("SELECT gift_coins FROM room_weekly_progress WHERE room_id=$room AND week_start='2026-11-30'") === '0.00', 'Settled contribution resets');
}
rw_check(rw_scalar("SELECT gift_coins FROM room_weekly_progress WHERE room_id=579 AND week_start='$currentStart'") === '1200.00', 'Settlement preserves new-week gifts');
rw_check(rw_scalar("SELECT game_wins FROM room_weekly_progress WHERE room_id=579 AND week_start='$currentStart'") === '7', 'Settlement preserves new-week game wins');

$conn->query("CREATE TRIGGER test_fail_audit BEFORE INSERT ON coin_transactions FOR EACH ROW BEGIN IF @fail_audit=1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='simulated audit failure'; END IF; END");
$conn->query("CREATE TRIGGER test_fail_settlement BEFORE INSERT ON room_weekly_reward_log FOR EACH ROW BEGIN IF @fail_log=1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='simulated settlement failure'; END IF; END");
rw_gift(579,'1000','2026-11-23 01:00:00');
foreach (['fail_audit','fail_log'] as $failure) {
    $before = rw_scalar('SELECT gold_coins FROM user_coins WHERE user_id=20053828');
    $conn->query("SET @$failure=1");
    $result = rwl_distribute_room_weekly_10pct_reward($conn,579,'2026-11-23');
    rw_check($result['status'] === 'error', 'Audit/log failure rejects settlement');
    rw_check(rw_scalar('SELECT gold_coins FROM user_coins WHERE user_id=20053828') === $before, 'Failure rolls back wallet');
    rw_check(rw_scalar("SELECT COUNT(*) FROM room_weekly_reward_log WHERE room_id=579 AND week_start='2026-11-23'") === '0', 'Failure leaves week retryable');
    rw_check(rw_scalar('SELECT COUNT(*) FROM test_notices WHERE user_id=20053828') === '1', 'Failure sends no notice');
    $conn->query("SET @$failure=0");
}
$GLOBALS['fail_notice'] = true;
$result = rwl_distribute_room_weekly_10pct_reward($conn,579,'2026-11-23');
rw_check($result['status'] === 'success' && $result['reward_gold'] === 100, 'Push outage cannot reverse committed payout');
rw_check(rwl_distribute_room_weekly_10pct_reward($conn,579,'2026-11-23')['status'] === 'already_processed', 'Push outage retry cannot pay twice');
$GLOBALS['fail_notice'] = false;
rw_check(rwl_distribute_room_weekly_10pct_reward($conn,579,'2026-11-16')['reward_gold'] === 0, 'Zero-gift week credits zero');
$conn->query("INSERT INTO app_settings VALUES ('weekly_reward_enabled','0')");
rw_check(rwl_distribute_room_weekly_10pct_reward($conn,579,'2026-11-09')['status'] === 'skipped', 'Admin off switch preserved');
echo "Passed $checks weekly settlement checks; local fixture $db\n";
