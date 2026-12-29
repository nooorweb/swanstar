<?php
/** Isolated local regression for canonical Anti-Ban status when legacy flags disagree. */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/../public/room_moderation_helpers.php';
$conn = new mysqli('127.0.0.1', 'root', '', '', 33316);
$db = 'swanstar_antiban_status_test_' . date('YmdHis') . '_' . getmypid();
$conn->query("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($db);
$conn->query('CREATE TABLE users (id INT PRIMARY KEY, username VARCHAR(60), name VARCHAR(60), profile_url TEXT, email VARCHAR(100), anti_ban TINYINT, anti_ban_set_by INT NULL, anti_ban_set_at DATETIME NULL, room_kick_ban_protected TINYINT)');
$conn->query("INSERT INTO users VALUES (101,'protected','Protected',NULL,NULL,1,NULL,NULL,0),(102,'legacy','Legacy',NULL,NULL,0,NULL,NULL,1),(103,'normal','Normal',NULL,NULL,0,NULL,NULL,0),(104,'new','New',NULL,NULL,1,7,'2026-12-04 08:00:00',1)");
$checks = 0;
function statusCheck(bool $ok, string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
$before = $conn->query('SELECT * FROM users ORDER BY id')->fetch_all(MYSQLI_ASSOC);
$all = fetchAllUsersForAntibanAdmin($conn);
statusCheck($all['total'] === 4 && array_column($all['users'], 'user_id') === [104,101,103,102], 'Active users appear first');
$active = fetchAllUsersForAntibanAdmin($conn, '', 50, 0, 'protected');
statusCheck($active['total'] === 2 && array_column($active['users'], 'user_id') === [104,101], 'Active filter uses canonical anti_ban');
$inactive = fetchAllUsersForAntibanAdmin($conn, '', 50, 0, 'unprotected');
statusCheck($inactive['total'] === 2 && array_column($inactive['users'], 'user_id') === [103,102], 'Inactive filter excludes active users');
$target = fetchAllUsersForAntibanAdmin($conn, '101')['users'][0];
statusCheck($target['anti_ban'] === 1 && $target['room_kick_ban_protected'] === 1, 'Protected account with legacy zero is active in both response fields');
statusCheck($target['can_kick_or_ban'] === 0 && $target['kick_ban_block_message'] === antiBanMessage(), 'List agrees with ban policy');
statusCheck($target['anti_ban_set_by'] === null && $target['anti_ban_set_at'] === null, 'Missing setter metadata remains unknown');
statusCheck($active['users'][0]['anti_ban_set_by'] === 7 && $active['users'][0]['room_kick_ban_protected_at'] === '2026-12-04 08:00:00', 'Canonical setter metadata and aliases agree');
$legacy = fetchAllUsersForAntibanAdmin($conn, '102')['users'][0];
statusCheck($legacy['anti_ban'] === 0 && $legacy['room_kick_ban_protected'] === 0 && $legacy['can_kick_or_ban'] === 1, 'Stale legacy flag cannot falsely label Anti-Ban active');
statusCheck(fetchAllUsersForAntibanAdmin($conn, '101', 50, 0, 'unprotected')['total'] === 0, 'Search and filter compose');
statusCheck(fetchAllUsersForAntibanAdmin($conn, 'Protected', 50, 0, 'protected')['total'] === 1, 'Name search retains status filtering');
$page = fetchAllUsersForAntibanAdmin($conn, '', 1, 1);
statusCheck($page['total'] === 4 && array_column($page['users'], 'user_id') === [101], 'Pagination uses the same active ordering and count');
statusCheck(fetchAllUsersForAntibanAdmin($conn, "' OR 1=1 --")['total'] === 0, 'Search remains parameterized');
statusCheck($conn->query('SELECT * FROM users ORDER BY id')->fetch_all(MYSQLI_ASSOC) === $before, 'Status reads never change protection');
echo "PASS: $checks Anti-Ban list database checks ($db)\n";
