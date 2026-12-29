<?php
include 'config.php';
require_once __DIR__ . '/svip_perks_helpers.php';
require_once __DIR__ . '/vip_purchase_wallet_helper.php';
require_once __DIR__ . '/svip_equipment_helper.php';
require_once __DIR__ . '/cosmetic_expiry_helper.php';
require_once __DIR__ . '/svip_score_helper.php';
require_once __DIR__ . '/vip_svip_membership_helper.php';
if (is_file(__DIR__ . '/user_wallet_helper.php')) {
    require_once __DIR__ . '/user_wallet_helper.php';
}
header('Content-Type: application/json');

function json_response($status, $message, $data = null, $code = 200)
{
    http_response_code($code);
    $ok = ($status === 'success' || $status === true || $status === 1 || $status === '1');
    $out = [
        "status" => $ok ? "success" : $status,
        "success" => $ok,
        "message" => $message
    ];
    if ($data !== null) {
        $out["data"] = $data;
    }
    echo json_encode($out);
    exit;
}

function get_auth_header_value()
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    return trim((string)($headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
}

function require_bearer_token($expectedToken)
{
    $token = get_auth_header_value();
    if ($token !== "Bearer $expectedToken") {
        json_response("error", "Unauthorized access", null, 401);
    }
}

function get_request_data()
{
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    return array_merge($_GET, $_POST, $json);
}

function ensure_svip_tables($conn)
{
    return;
    $conn->query("
        CREATE TABLE IF NOT EXISTS svip_levels_config (
            svip_level TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            daily_coins INT UNSIGNED NOT NULL DEFAULT 0,
            duration_days INT UNSIGNED NOT NULL DEFAULT 30,
            profile_frame VARCHAR(255) DEFAULT NULL,
            profile_card_style VARCHAR(255) DEFAULT NULL,
            vehicle_effect VARCHAR(255) DEFAULT NULL,
            chat_bubble VARCHAR(255) DEFAULT NULL,
            svip_badge VARCHAR(255) DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS user_svips (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            svip_level TINYINT UNSIGNED NOT NULL,
            starts_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            granted_by_admin BIGINT UNSIGNED DEFAULT NULL,
            grant_note VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_user_active (user_id, is_active),
            INDEX idx_user_expires (user_id, expires_at),
            INDEX idx_svip_level (svip_level)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS svip_daily_rewards (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            svip_level TINYINT UNSIGNED NOT NULL,
            reward_date DATE NOT NULL,
            coins_granted INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_user_reward_date (user_id, reward_date),
            INDEX idx_reward_date (reward_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS svip_media_assets (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            svip_level TINYINT UNSIGNED NOT NULL,
            media_type ENUM('svga', 'mp4') NOT NULL,
            media_url VARCHAR(512) NOT NULL,
            title VARCHAR(100) DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by_admin BIGINT UNSIGNED DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_svip_media (svip_level, media_type, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
}

function seed_default_svip_levels($conn)
{
    $defaults = [
        1 => ["price" => 600.00, "daily_coins" => 6000],
        2 => ["price" => 1200.00, "daily_coins" => 10000],
        3 => ["price" => 2400.00, "daily_coins" => 16000],
        4 => ["price" => 4800.00, "daily_coins" => 24000],
        5 => ["price" => 9600.00, "daily_coins" => 34000],
        6 => ["price" => 19200.00, "daily_coins" => 46000],
        7 => ["price" => 38400.00, "daily_coins" => 60000],
        8 => ["price" => 76800.00, "daily_coins" => 80000]
    ];

    $stmt = $conn->prepare("
        INSERT INTO svip_levels_config
            (svip_level, price, daily_coins, duration_days, profile_frame, profile_card_style, vehicle_effect, chat_bubble, svip_badge)
        VALUES
            (?, ?, ?, 30, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            svip_level = svip_level
    ");

    foreach ($defaults as $level => $cfg) {
        $frame = "svip{$level}_frame";
        $card = "svip{$level}_card";
        $vehicle = "svip{$level}_entry";
        $bubble = "svip{$level}_bubble";
        $badge = "svip{$level}_badge";
        $stmt->bind_param(
            "idisssss",
            $level,
            $cfg["price"],
            $cfg["daily_coins"],
            $frame,
            $card,
            $vehicle,
            $bubble,
            $badge
        );
        $stmt->execute();
    }
}

function get_svip_config($conn, $vipLevel)
{
    $stmt = $conn->prepare("SELECT * FROM svip_levels_config WHERE svip_level = ?");
    $stmt->bind_param("i", $vipLevel);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $res ?: null;
}

function get_svip_level_points_required(array $row): int
{
    if (isset($row['points_required']) && is_numeric($row['points_required']) && (int)$row['points_required'] > 0) {
        return (int)$row['points_required'];
    }
    if (isset($row['price']) && is_numeric($row['price']) && (float)$row['price'] > 0) {
        return (int) round((float)$row['price']);
    }
    return 0;
}

if (!function_exists('get_active_vip')) {
    function get_active_vip($conn, $userId)
    {
        $stmt = $conn->prepare("
            SELECT uv.*
            FROM user_vips uv
            WHERE uv.user_id = ? AND uv.is_active = 1 AND " . cosmetic_expiry_still_valid_sql('uv.expires_at') . "
            ORDER BY uv.expires_at DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('get_user_spendable_score')) {
    function get_user_spendable_score(mysqli $conn, int $userId): int
    {
        if (function_exists('user_wallet_live_balances')) {
            $balances = user_wallet_live_balances($conn, $userId);
            return (int) floor(max(0.0, (float)($balances['gold_coins'] ?? 0)));
        }
        $stmt = $conn->prepare('SELECT COALESCE(gold_coins, 0) AS gold_coins FROM user_coins WHERE user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) floor(max(0.0, (float)$row['gold_coins']));
            }
        }
        $uStmt = $conn->prepare('SELECT COALESCE(gold_coins, 0) AS gold_coins FROM users WHERE id = ? LIMIT 1');
        if ($uStmt) {
            $uStmt->bind_param('i', $userId);
            $uStmt->execute();
            $uRow = $uStmt->get_result()->fetch_assoc();
            $uStmt->close();
            if ($uRow) {
                return (int) floor(max(0.0, (float)$uRow['gold_coins']));
            }
        }
        return 0;
    }
}

if (!function_exists('upsert_user_svip')) {
    function upsert_user_svip($conn, int $userId, int $svipLevel, string $expiresAt = '2099-12-31 23:59:59', int $adminId = 0, string $note = 'exchange_svip'): void
    {
        // A user can hold VIP or SVIP, never both. Clear any VIP.
        $conn->query('UPDATE user_vips SET is_active = 0 WHERE user_id = ' . (int) $userId);
        $conn->query('UPDATE users SET vip_level = 0 WHERE id = ' . (int) $userId);

        $conn->query('UPDATE user_svips SET is_active = 0 WHERE user_id = ' . (int) $userId . ' AND is_active = 1');

        $find = $conn->prepare('SELECT id FROM user_svips WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        if (!$find) {
            throw new RuntimeException($conn->error ?: 'SVIP lookup failed');
        }
        $find->bind_param('i', $userId);
        $find->execute();
        $row = $find->get_result()->fetch_assoc();
        $find->close();
        $existingId = $row ? (int) $row['id'] : 0;

        if ($existingId > 0) {
            $st = $conn->prepare('UPDATE user_svips SET svip_level = ?, starts_at = NOW(), expires_at = ?, is_active = 1, granted_by_admin = ?, grant_note = ? WHERE id = ?');
            if (!$st) {
                throw new RuntimeException($conn->error ?: 'SVIP update prepare failed');
            }
            $st->bind_param('isisi', $svipLevel, $expiresAt, $adminId, $note, $existingId);
            if (!$st->execute()) {
                $err = $st->error;
                $st->close();
                throw new RuntimeException($err ?: 'SVIP update failed');
            }
            $st->close();
        } else {
            $ins = $conn->prepare('INSERT INTO user_svips (user_id, svip_level, starts_at, expires_at, is_active, granted_by_admin, grant_note) VALUES (?, ?, NOW(), ?, 1, ?, ?)');
            if (!$ins) {
                throw new RuntimeException($conn->error ?: 'SVIP insert prepare failed');
            }
            $ins->bind_param('iisis', $userId, $svipLevel, $expiresAt, $adminId, $note);
            if (!$ins->execute()) {
                $err = $ins->error;
                $ins->close();
                throw new RuntimeException($err ?: 'SVIP insert failed');
            }
            $ins->close();
        }

        sync_users_svip_level($conn, $userId);
        svip_equipment_initialize_defaults($conn, $userId, $svipLevel);
    }
}

function get_active_svip($conn, $userId)
{
    $stmt = $conn->prepare("
        SELECT uv.*, vc.points_required, vc.price, vc.daily_coins, vc.profile_frame, vc.profile_card_style, vc.vehicle_effect, vc.chat_bubble, vc.svip_badge
        FROM user_svips uv
        LEFT JOIN svip_levels_config vc ON vc.svip_level = uv.svip_level
        WHERE uv.user_id = ? AND uv.is_active = 1 AND " . cosmetic_expiry_still_valid_sql('uv.expires_at') . "
        ORDER BY uv.expires_at DESC, uv.id DESC
        LIMIT 1
    ");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function sync_users_svip_level($conn, $userId)
{
    $activeVip = get_active_svip($conn, $userId);
    $level = $activeVip ? (int)$activeVip['svip_level'] : 0;
    $stmt = $conn->prepare("UPDATE users SET svip_level = ? WHERE id = ?");
    $stmt->bind_param("ii", $level, $userId);
    $stmt->execute();
    $stmt->close();
    return $level;
}

function expire_stale_svips($conn)
{
    $conn->query("UPDATE user_svips SET is_active = 0 WHERE is_active = 1 AND " . cosmetic_expiry_past_sql('expires_at'));
}

function verify_admin($conn, $adminId)
{
    $stmt = $conn->prepare("SELECT id FROM admins WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $adminId);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

function assert_svip_tables_exist($conn)
{
    return;
    $required = ['svip_levels_config', 'user_svips', 'svip_daily_rewards', 'svip_media_assets'];
    $missing = [];
    foreach ($required as $tbl) {
        $q = $conn->query("SHOW TABLES LIKE '{$tbl}'");
        if (!$q || $q->num_rows === 0) {
            $missing[] = $tbl;
        }
    }
    if (!empty($missing)) {
        json_response(
            "error",
            "SVIP schema is missing. Run svip_system_schema.sql first.",
            ["missing_tables" => $missing],
            500
        );
    }
}

function ensure_svip_levels_is_active_column($conn)
{
    return;
    $res = $conn->query("SHOW COLUMNS FROM svip_levels_config LIKE 'is_active'");
    if ($res && $res->num_rows > 0) {
        return;
    }
    $conn->query(
        "ALTER TABLE svip_levels_config ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER svip_badge"
    );
}

function ensure_svip_exp_range_columns($conn)
{
    return;
    $res = $conn->query("SHOW COLUMNS FROM svip_levels_config LIKE 'min_exp'");
    if (!$res || $res->num_rows === 0) {
        $conn->query(
            "ALTER TABLE svip_levels_config ADD COLUMN min_exp BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER duration_days"
        );
    }
    $res = $conn->query("SHOW COLUMNS FROM svip_levels_config LIKE 'max_exp'");
    if (!$res || $res->num_rows === 0) {
        $conn->query(
            "ALTER TABLE svip_levels_config ADD COLUMN max_exp BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER min_exp"
        );
    }

    $defaults = [
        1 => ['min' => 0, 'max' => 599999],
        2 => ['min' => 600000, 'max' => 1199999],
        3 => ['min' => 1200000, 'max' => 2399999],
        4 => ['min' => 2400000, 'max' => 4799999],
        5 => ['min' => 4800000, 'max' => 9599999],
        6 => ['min' => 9600000, 'max' => 19199999],
        7 => ['min' => 19200000, 'max' => 38399999],
        8 => ['min' => 38400000, 'max' => 999999999999],
    ];
    foreach ($defaults as $level => $range) {
        $conn->query(
            "UPDATE svip_levels_config
             SET min_exp = {$range['min']}, max_exp = {$range['max']}
             WHERE svip_level = {$level} AND (min_exp = 0 AND max_exp = 0)"
        );
    }
}

function upload_svip_feature_file($inputName, $vipLevel, $featureKey)
{
    if (!isset($_FILES[$inputName]) || $_FILES[$inputName]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    $original = $_FILES[$inputName]['name'];
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'svga', 'mp4'];
    if (!in_array($ext, $allowed, true)) {
        return null;
    }

    $dir = "uploads/svip_features/svip{$vipLevel}/";
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $safe = $featureKey . '_' . time() . '_' . uniqid() . '.' . $ext;
    $target = $dir . $safe;
    if (!move_uploaded_file($_FILES[$inputName]['tmp_name'], $target)) {
        return null;
    }

    return $target;
}

$req = get_request_data();
$action = trim((string)($req['action'] ?? ''));

$actionAliases = [
    'get_svip_info' => 'svip_status',
    'get_svip_status' => 'svip_status',
];
if (isset($actionAliases[$action])) {
    $action = $actionAliases[$action];
}

$mobileActions = [
    'svip_catalog',
    'svip_status',
    'get_svip_info',
    'get_svip_status',
    'exchange_svip',
    'buy_svip',
    'daily_reward',
    'svip_media',
    'svip_page',
    'svip_perks_list',
];
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$adminSessionId = (int)($_SESSION['user_id'] ?? 0);
$isAdmin = ($adminSessionId > 0 && verify_admin($conn, $adminSessionId));

if (!in_array($action, $mobileActions, true) && !$isAdmin) {
    require_bearer_token($API_TOKEN);
}

if ((!isset($req['admin_id']) || (int)$req['admin_id'] <= 0) && isset($_SESSION['user_id'])) {
    $req['admin_id'] = (int)$_SESSION['user_id'];
}

if ($action === '') {
    json_response("error", "Action is required");
}

assert_svip_tables_exist($conn);
svip_perks_ensure_schema($conn);
ensure_svip_levels_is_active_column($conn);
ensure_svip_exp_range_columns($conn);
expire_stale_svips($conn);
if (in_array($action, ['svip_status', 'exchange_svip', 'buy_svip', 'assign_svip', 'admin_send_free_svip'], true)) {
    // Keep schema DDL outside exchange/grant transactions; helper calls are no-ops afterward.
    svip_equipment_ensure_schema($conn);
}

/**
 * Public VIP endpoint (Bearer only — no admin_id).
 * GET or POST: action=svip_catalog
 * - Without userId/user_id: returns active svip_levels only (storefront catalog).
 * - With userId or user_id: returns subscription only (same shape as svip_status); does not include svip_levels.
 */
if ($action === 'svip_catalog') {
    $levelsMap = [];
    $q = $conn->query("SELECT * FROM svip_levels_config ORDER BY svip_level ASC");
    if ($q) {
        while ($r = $q->fetch_assoc()) {
            $lvl = (int)($r['svip_level'] ?? 0);
            if ($lvl >= 1 && $lvl <= 8) {
                $levelsMap[$lvl] = $r;
            }
        }
    }

    $levels = [];
    for ($i = 1; $i <= 8; $i++) {
        $row = $levelsMap[$i] ?? null;
        $pointsRequired = 0;
        if ($row) {
            $pointsRequired = get_svip_level_points_required($row);
        }
        $levels[] = [
            'svip_level' => $i,
            'points_required' => $pointsRequired,
        ];
    }

    json_response('success', 'SVIP catalog', [
        'levels' => $levels,
    ]);
}

if ($action === 'svip_status') {
    $rawUserId = (int)($req['user_id'] ?? $req['userId'] ?? $req['unique_user_id'] ?? $req['uid'] ?? 0);
    $userId = function_exists('vip_api_resolve_user_id') ? vip_api_resolve_user_id($conn, $rawUserId) : $rawUserId;
    if ($userId <= 0) {
        json_response("error", "Valid user_id is required");
    }
    cosmetic_expiry_apply_user($conn, $userId);

    $activeVip = get_active_vip($conn, $userId);
    $hasActiveVip = ($activeVip !== null && (int)($activeVip['vip_level'] ?? 0) > 0);

    $activeSvip = get_active_svip($conn, $userId);
    $hasActiveSvip = ($activeSvip !== null && (int)($activeSvip['svip_level'] ?? 0) > 0);
    $svipLevel = $hasActiveSvip ? (int)$activeSvip['svip_level'] : 0;

    // A user can hold VIP or SVIP, never both.
    if ($hasActiveVip && $hasActiveSvip) {
        $vipStart = !empty($activeVip['starts_at']) ? strtotime($activeVip['starts_at']) : 0;
        $svipStart = !empty($activeSvip['starts_at']) ? strtotime($activeSvip['starts_at']) : 0;
        if ($svipStart >= $vipStart) {
            $hasActiveVip = false;
            $conn->query('UPDATE user_vips SET is_active = 0 WHERE user_id = ' . (int)$userId);
            $conn->query('UPDATE users SET vip_level = 0 WHERE id = ' . (int)$userId);
        } else {
            $hasActiveSvip = false;
            $svipLevel = 0;
            $activeSvip = null;
            $conn->query('UPDATE user_svips SET is_active = 0 WHERE user_id = ' . (int)$userId);
            $conn->query('UPDATE users SET svip_level = 0 WHERE id = ' . (int)$userId);
        }
    } elseif ($hasActiveVip) {
        $hasActiveSvip = false;
        $svipLevel = 0;
        $activeSvip = null;
        $conn->query('UPDATE user_svips SET is_active = 0 WHERE user_id = ' . (int)$userId);
        $conn->query('UPDATE users SET svip_level = 0 WHERE id = ' . (int)$userId);
    } elseif ($hasActiveSvip) {
        $conn->query('UPDATE user_vips SET is_active = 0 WHERE user_id = ' . (int)$userId);
        $conn->query('UPDATE users SET vip_level = 0 WHERE id = ' . (int)$userId);
    }

    sync_users_svip_level($conn, $userId);

    $score = get_user_svip_score($conn, $userId);

    $expiresAt = null;
    if ($hasActiveSvip && $activeSvip) {
        $rawExp = (string)($activeSvip['expires_at'] ?? '');
        $year = (int)substr($rawExp, 0, 4);
        if ($year > 0 && $year < 2090 && $rawExp !== '0000-00-00 00:00:00') {
            $expiresAt = date('Y-m-d H:i:s', strtotime($rawExp));
        } else {
            $startBase = !empty($activeSvip['starts_at']) ? $activeSvip['starts_at'] : date('Y-m-d H:i:s');
            $durationDays = 30;
            if (!empty($activeSvip['svip_level'])) {
                $lvlCfg = get_svip_config($conn, (int)$activeSvip['svip_level']);
                if ($lvlCfg && isset($lvlCfg['duration_days']) && (int)$lvlCfg['duration_days'] > 0) {
                    $durationDays = (int)$lvlCfg['duration_days'];
                }
            }
            $calculated = date('Y-m-d H:i:s', strtotime($startBase . " +{$durationDays} days"));
            $expiresAt = $calculated;
            if (!empty($activeSvip['id'])) {
                $conn->query("UPDATE user_svips SET expires_at = '{$calculated}' WHERE id = " . (int)$activeSvip['id']);
            }
        }
    }

    $data = [
        'user_id' => $rawUserId > 0 ? $rawUserId : $userId,
        'has_active_svip' => (bool)$hasActiveSvip,
        'svip_level' => (int)$svipLevel,
        'score' => (int)$score,
        'has_active_vip' => (bool)$hasActiveVip,
        'expires_at' => $expiresAt,
        'equipped' => svip_equipment_for_level($conn, $userId, $svipLevel),
    ];

    json_response('success', 'SVIP status fetched', $data);
}

if ($action === 'exchange_svip') {
    $rawUserId = (int)($req['user_id'] ?? $req['userId'] ?? $req['unique_user_id'] ?? $req['uid'] ?? 0);
    $userId = function_exists('vip_api_resolve_user_id') ? vip_api_resolve_user_id($conn, $rawUserId) : $rawUserId;
    $svipLevel = (int)($req['svip_level'] ?? $req['svipLevel'] ?? $req['level'] ?? 0);

    if ($userId <= 0 || $svipLevel < 1 || $svipLevel > 8) {
        json_response("error", "Valid user_id and svip_level (1-8) are required");
    }

    $userStmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
    if ($userStmt) {
        $userStmt->bind_param("i", $userId);
        $userStmt->execute();
        if ($userStmt->get_result()->num_rows === 0) {
            $userStmt->close();
            json_response("error", "User not found");
        }
        $userStmt->close();
    }

    // Reject when has_active_vip is true (VIP and SVIP cannot both be active)
    $activeVip = get_active_vip($conn, $userId);
    if ($activeVip && (int)($activeVip['vip_level'] ?? 0) > 0) {
        json_response("error", "Cannot exchange SVIP while VIP is active");
    }

    // Reject exchanging the SVIP level that is already active (cannot charge score twice for same level)
    $activeSvip = get_active_svip($conn, $userId);
    if ($activeSvip && (int)($activeSvip['svip_level'] ?? 0) === $svipLevel) {
        json_response("error", "SVIP level " . $svipLevel . " is already active", [
            'svip_level' => $svipLevel,
            'score' => get_user_svip_score($conn, $userId),
            'expires_at' => $activeSvip['expires_at'] ?? null,
        ]);
    }

    // Reject when svip_level is missing from the catalog
    $cfg = get_svip_config($conn, $svipLevel);
    if (!$cfg || (isset($cfg['is_active']) && (int)$cfg['is_active'] === 0)) {
        json_response("error", "SVIP level " . $svipLevel . " is not available in the catalog");
    }

    $pointsRequired = get_svip_level_points_required($cfg);
    if ($pointsRequired <= 0) {
        json_response("error", "SVIP level " . $svipLevel . " is not available in the catalog");
    }

    // Reject when score is below that level's points_required
    $userScore = get_user_svip_score($conn, $userId);
    if ($userScore < $pointsRequired) {
        json_response("error", "Insufficient score to exchange SVIP" . $svipLevel . ". Required: " . $pointsRequired . ", available: " . $userScore, [
            'required' => $pointsRequired,
            'available' => $userScore,
        ]);
    }

    $conn->begin_transaction();
    try {
        $durationDays = (isset($cfg['duration_days']) && (int)$cfg['duration_days'] > 0) ? (int)$cfg['duration_days'] : 30;
        $newExpiresAt = date('Y-m-d H:i:s', strtotime("+{$durationDays} days"));
        upsert_user_svip($conn, $userId, $svipLevel, $newExpiresAt, 0, 'exchange_svip');

        // Deduct only that level's points_required from score ledger; leave remainder; do NOT deduct gold_coins
        $newScore = svip_score_deduct($conn, $userId, $pointsRequired, 'svip_exchange', (string)$svipLevel, "SVIP{$svipLevel} exchange");

        $tx = $conn->prepare(
            'INSERT INTO coin_transactions
             (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
             VALUES (?, 0, ?, 0, ?, ?)'
        );
        if ($tx) {
            $txType = 'svip_exchange';
            $txDesc = 'SVIP' . $svipLevel . ' exchange (' . $pointsRequired . ' score points)';
            $priceF = (float)$pointsRequired;
            $tx->bind_param('idss', $userId, $priceF, $txType, $txDesc);
            $tx->execute();
            $tx->close();
        }

        $conn->commit();
    } catch (VipWalletException $e) {
        $conn->rollback();
        json_response('error', $e->getMessage(), $e->payload ?: null, 200);
    } catch (Throwable $e) {
        $conn->rollback();
        json_response('error', 'SVIP exchange failed: ' . $e->getMessage(), null, 200);
    }

    vip_purchase_bust_gold_cache($userId);

    json_response('success', "SVIP{$svipLevel} exchanged", [
        'svip_level' => $svipLevel,
        'score' => $newScore,
        'points_spent' => $pointsRequired,
    ]);
}

if ($action === 'daily_reward') {
    $userId = (int)($req['user_id'] ?? 0);
    if ($userId <= 0) {
        json_response("error", "Valid user_id is required");
    }
    require_once __DIR__ . '/wallet_auth_helper.php';
    wallet_require_user_owner($conn, $userId, $req);

    $vip = get_active_svip($conn, $userId);
    if (!$vip) {
        sync_users_svip_level($conn, $userId);
        json_response("error", "No active SVIP found for daily reward", null, 400);
    }

    $today = date('Y-m-d');
    $check = $conn->prepare("SELECT id, coins_granted FROM svip_daily_rewards WHERE user_id = ? AND reward_date = ?");
    $check->bind_param("is", $userId, $today);
    $check->execute();
    $already = $check->get_result()->fetch_assoc();
    $check->close();

    if ($already) {
        json_response("error", "Daily reward already claimed", [
            "reward_date" => $today,
            "coins_granted" => (int)$already['coins_granted']
        ], 409);
    }

    $coins = (int)$vip['daily_coins'];

    $insReward = $conn->prepare("INSERT INTO svip_daily_rewards (user_id, svip_level, reward_date, coins_granted) VALUES (?, ?, ?, ?)");
    $vipLevel = (int)$vip['svip_level'];
    $insReward->bind_param("iisi", $userId, $vipLevel, $today, $coins);
    $insReward->execute();
    $insReward->close();

    $addCoins = $conn->prepare("UPDATE users SET gold_coins = COALESCE(gold_coins,0) + ? WHERE id = ?");
    $addCoins->bind_param("ii", $coins, $userId);
    $addCoins->execute();
    $addCoins->close();

    json_response("success", "Daily reward granted", [
        "user_id" => $userId,
        "svip_level" => $vipLevel,
        "reward_date" => $today,
        "coins_granted" => $coins
    ]);
}

/*
 * Backward-compatible actions for current admin VIP UI
 * (admin/src/pages/profile/vip.php) while still using new VIP tables.
 */
if ($action === 'get_all_svip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $rows = [];
    $q = $conn->query("SELECT * FROM svip_levels_config ORDER BY svip_level ASC");
    while ($r = $q->fetch_assoc()) {
        $level = (int)$r['svip_level'];
        $rows[] = [
            "id" => $level,
            "item_name" => "SVIP " . $level,
            "category" => "svip_level",
            "price" => (float)$r['price'],
            "duration_days" => (int)$r['duration_days'],
            "status" => "active",
            "created_at" => $r['updated_at'],
            "description" => "SVIP Level {$level}",
            "vip_identity" => $r['svip_badge'],
            "exclusive_headwear" => $r['profile_frame'],
            "exclusive_ride" => $r['vehicle_effect'],
            "mic_sound" => "",
            "bubble_effect" => $r['chat_bubble'],
            "image_url" => "",
            "svga_url" => ""
        ];
    }

    json_response("success", "SSVIP items retrieved successfully", [
        "total_items" => count($rows),
        "vip_items" => $rows
    ]);
}

if ($action === 'get_svip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    $vipItemId = (int)($req['svip_item_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    if ($vipItemId < 1 || $vipItemId > 8) {
        json_response("error", "SVIP item not found");
    }

    $cfg = get_svip_config($conn, $vipItemId);
    if (!$cfg) {
        json_response("error", "SVIP item not found");
    }

    json_response("success", "SVIP item retrieved successfully", [
        "id" => (int)$cfg['svip_level'],
        "item_name" => "SVIP " . (int)$cfg['svip_level'],
        "category" => "svip_level",
        "price" => (float)$cfg['price'],
        "duration_days" => (int)$cfg['duration_days'],
        "status" => "active",
        "created_at" => $cfg['updated_at'],
        "description" => "SVIP Level " . (int)$cfg['svip_level'],
        "vip_identity" => $cfg['svip_badge'],
        "exclusive_headwear" => $cfg['profile_frame'],
        "exclusive_ride" => $cfg['vehicle_effect'],
        "mic_sound" => "",
        "bubble_effect" => $cfg['chat_bubble'],
        "image_url" => "",
        "svga_url" => ""
    ]);
}

if ($action === 'update_svip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    $vipItemId = (int)($req['svip_item_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    if ($vipItemId < 1 || $vipItemId > 8) {
        json_response("error", "Valid svip_item_id (1-8) is required");
    }

    $price = isset($req['price']) ? (float)$req['price'] : 0.00;
    $pointsRequired = isset($req['points_required']) && is_numeric($req['points_required'])
        ? (int)$req['points_required']
        : (int)round($price);
    if (isset($req['points_required']) && !isset($req['price'])) {
        $price = (float)$pointsRequired;
    } elseif (isset($req['price']) && !isset($req['points_required'])) {
        $pointsRequired = (int)round($price);
    }
    $durationDays = isset($req['duration_days']) ? (int)$req['duration_days'] : 30;
    if ($durationDays <= 0) {
        $durationDays = 30;
    }

    $profileFrame = trim((string)($req['exclusive_headwear'] ?? "svip{$vipItemId}_frame"));
    $profileCardStyle = trim((string)($req['profile_card_style'] ?? "svip{$vipItemId}_card"));
    $vehicleEffect = trim((string)($req['exclusive_ride'] ?? "svip{$vipItemId}_entry"));
    $chatBubble = trim((string)($req['bubble_effect'] ?? "svip{$vipItemId}_bubble"));
    $vipBadge = trim((string)($req['vip_identity'] ?? "svip{$vipItemId}_badge"));
    $dailyCoins = isset($req['daily_coins']) ? (int)$req['daily_coins'] : null;

    $current = get_svip_config($conn, $vipItemId);
    if (!$current) {
        json_response("error", "SVIP level config not found");
    }
    if ($dailyCoins === null) {
        $dailyCoins = (int)$current['daily_coins'];
    }

    $minExp = isset($req['min_exp']) ? (int)$req['min_exp'] : (int)($current['min_exp'] ?? 0);
    $maxExp = isset($req['max_exp']) ? (int)$req['max_exp'] : (int)($current['max_exp'] ?? 0);
    if ($minExp < 0) {
        $minExp = 0;
    }
    if ($maxExp > 0 && $maxExp < $minExp) {
        json_response("error", "max_exp must be greater than or equal to min_exp");
    }

    $chkPoints = $conn->query("SHOW COLUMNS FROM svip_levels_config LIKE 'points_required'");
    if (!$chkPoints || $chkPoints->num_rows === 0) {
        @$conn->query("ALTER TABLE svip_levels_config ADD COLUMN points_required BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER svip_level");
    }

    $stmt = $conn->prepare("
        UPDATE svip_levels_config
        SET price = ?, points_required = ?, daily_coins = ?, duration_days = ?, min_exp = ?, max_exp = ?, profile_frame = ?, profile_card_style = ?, vehicle_effect = ?, chat_bubble = ?, svip_badge = ?
        WHERE svip_level = ?
    ");
    $stmt->bind_param(
        "diiiiisssssi",
        $price,
        $pointsRequired,
        $dailyCoins,
        $durationDays,
        $minExp,
        $maxExp,
        $profileFrame,
        $profileCardStyle,
        $vehicleEffect,
        $chatBubble,
        $vipBadge,
        $vipItemId
    );
    $stmt->execute();
    $stmt->close();

    $cfg = get_svip_config($conn, $vipItemId);
    json_response("success", "SVIP item updated successfully", [
        "id" => (int)$cfg['svip_level'],
        "item_name" => "SVIP " . (int)$cfg['svip_level'],
        "category" => "svip_level",
        "price" => (float)$cfg['price'],
        "duration_days" => (int)$cfg['duration_days'],
        "status" => "active",
        "created_at" => $cfg['updated_at'],
        "description" => "SVIP Level " . (int)$cfg['svip_level'],
        "vip_identity" => $cfg['svip_badge'],
        "exclusive_headwear" => $cfg['profile_frame'],
        "exclusive_ride" => $cfg['vehicle_effect'],
        "mic_sound" => "",
        "bubble_effect" => $cfg['chat_bubble'],
        "image_url" => "",
        "svga_url" => ""
    ]);
}

if ($action === 'create_svip') {
    json_response("error", "SVIP1-SVIP8 are fixed levels. Use update_svip to configure them.", null, 400);
}

if ($action === 'delete_svip') {
    json_response("error", "SVIP levels cannot be deleted. Use update_svip to change values.", null, 400);
}

if ($action === 'assign_svip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    $userId = (int)($req['user_id'] ?? 0);
    $vipItemId = (int)($req['svip_item_id'] ?? 0);
    $notes = trim((string)($req['notes'] ?? 'Assigned from VIP admin UI'));
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    if ($userId <= 0 || $vipItemId < 1 || $vipItemId > 8) {
        json_response("error", "Valid user_id and svip_item_id(1-8) are required");
    }

    $cfg = get_svip_config($conn, $vipItemId);
    if (!$cfg) {
        json_response("error", "SVIP level config not found");
    }
    if (isset($cfg['is_active']) && (int)$cfg['is_active'] === 0) {
        json_response("error", "This SVIP level is inactive and cannot be assigned", null, 400);
    }

    $durationDays = (int)$cfg['duration_days'];
    $newExpiresAt = date('Y-m-d H:i:s', strtotime("+{$durationDays} days"));

    $conn->begin_transaction();
    try {
        vip_svip_lock_user($conn, $userId);
        $conn->query("UPDATE user_svips SET is_active = 0 WHERE user_id = " . $userId . " AND is_active = 1");

        $ins = $conn->prepare("
            INSERT INTO user_svips (user_id, svip_level, starts_at, expires_at, is_active, granted_by_admin, grant_note)
            VALUES (?, ?, NOW(), ?, 1, ?, ?)
        ");
        $ins->bind_param("iisis", $userId, $vipItemId, $newExpiresAt, $adminId, $notes);
        $ins->execute();
        $assignmentId = $ins->insert_id;
        $ins->close();

        vip_svip_deactivate_other_locked($conn, $userId, 'svip');
        sync_users_svip_level($conn, $userId);
        svip_equipment_initialize_defaults($conn, $userId, $vipItemId);
        $conn->commit();
    } catch (Throwable $t) {
        $conn->rollback();
        error_log('assign_svip error: ' . $t->getMessage());
        json_response("error", "Failed to assign SVIP: " . $t->getMessage(), null, 500);
    }

    vip_svip_bust_cache($userId);
    svip_realtime_broadcast($conn, $userId, $vipItemId, $newExpiresAt);

    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        if (function_exists('admin_notify_svip_granted')) {
            admin_notify_svip_granted($conn, $userId, $vipItemId, $durationDays, $newExpiresAt, $adminId, $notes);
        }
    } catch (Throwable $notifErr) {
        error_log('assign_svip notification error: ' . $notifErr->getMessage());
    }

    json_response("success", "SVIP assigned to user successfully", [
        "assignment_id" => $assignmentId,
        "user_id" => $userId,
        "svip_item_id" => $vipItemId,
        "vip_name" => "SVIP " . $vipItemId,
        "assigned_by" => $adminId,
        "assigned_at" => date('Y-m-d H:i:s'),
        "expires_at" => $newExpiresAt,
        "duration_days" => $durationDays
    ]);
}

if ($action === 'get_user_svips') {
    $adminId = (int)($req['admin_id'] ?? 0);
    $userId = (int)($req['user_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    if ($userId <= 0) {
        json_response("error", "Valid user_id is required");
    }

    $stmt = $conn->prepare("
        SELECT uv.*, vc.profile_frame, vc.vehicle_effect, vc.chat_bubble, vc.svip_badge
        FROM user_svips uv
        LEFT JOIN svip_levels_config vc ON vc.svip_level = uv.svip_level
        WHERE uv.user_id = ?
        ORDER BY uv.created_at DESC
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $items = [];
    while ($r = $res->fetch_assoc()) {
        $status = 'inactive';
        if (strtotime($r['expires_at']) < time()) {
            $status = 'expired';
        } elseif ((int)$r['is_active'] === 1) {
            $status = 'active';
        }
        $items[] = [
            "id" => (int)$r['id'],
            "user_id" => (int)$r['user_id'],
            "svip_item_id" => (int)$r['svip_level'],
            "item_name" => "SVIP " . (int)$r['svip_level'],
            "category" => "svip_level",
            "image_url" => "",
            "duration_days" => 30,
            "assigned_at" => $r['created_at'],
            "expires_at" => $r['expires_at'],
            "assignment_status" => $status
        ];
    }
    $stmt->close();

    json_response("success", "User SVIPs retrieved successfully", [
        "user_id" => $userId,
        "total_svips" => count($items),
        "svip_assignments" => $items
    ]);
}

if ($action === 'admin_get_svip_levels') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $rows = [];
    $q = $conn->query("SELECT * FROM svip_levels_config ORDER BY svip_level ASC");
    while ($r = $q->fetch_assoc()) {
        $rows[] = $r;
    }
    json_response("success", "SVIP levels fetched", ["svip_levels" => $rows]);
}

if ($action === 'admin_set_svip_level') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $vipLevel = (int)($req['svip_level'] ?? 0);
    if ($vipLevel < 1 || $vipLevel > 8) {
        json_response("error", "Invalid svip level config input");
    }

    $currentCfg = get_svip_config($conn, $vipLevel);
    if (!$currentCfg) {
        json_response("error", "SVIP level config not found");
    }

    $chkPoints = $conn->query("SHOW COLUMNS FROM svip_levels_config LIKE 'points_required'");
    if (!$chkPoints || $chkPoints->num_rows === 0) {
        @$conn->query("ALTER TABLE svip_levels_config ADD COLUMN points_required BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER svip_level");
    }

    $price = isset($req['price']) ? (float)$req['price'] : (float)$currentCfg['price'];
    $pointsRequired = isset($req['points_required']) && is_numeric($req['points_required'])
        ? (int)$req['points_required']
        : (int)round($price);
    if (isset($req['points_required']) && !isset($req['price'])) {
        $price = (float)$pointsRequired;
    } elseif (isset($req['price']) && !isset($req['points_required'])) {
        $pointsRequired = (int)round($price);
    }
    $dailyCoins = isset($req['daily_coins']) ? (int)$req['daily_coins'] : (int)$currentCfg['daily_coins'];
    $durationDays = isset($req['duration_days']) ? (int)$req['duration_days'] : (int)$currentCfg['duration_days'];
    if ($durationDays <= 0) {
        $durationDays = 30;
    }

    $profileFrame = trim((string)($req['profile_frame'] ?? ($currentCfg['profile_frame'] ?? "svip{$vipLevel}_frame")));
    $profileCardStyle = trim((string)($req['profile_card_style'] ?? ($currentCfg['profile_card_style'] ?? "svip{$vipLevel}_card")));
    $vehicleEffect = trim((string)($req['vehicle_effect'] ?? ($currentCfg['vehicle_effect'] ?? "svip{$vipLevel}_entry")));
    $chatBubble = trim((string)($req['chat_bubble'] ?? ($currentCfg['chat_bubble'] ?? "svip{$vipLevel}_bubble")));
    $vipBadge = trim((string)($req['svip_badge'] ?? ($currentCfg['svip_badge'] ?? "svip{$vipLevel}_badge")));

    $uploadedProfileFrame = upload_svip_feature_file('profile_frame_file', $vipLevel, 'profile_frame');
    $uploadedProfileCard = upload_svip_feature_file('profile_card_style_file', $vipLevel, 'profile_card_style');
    $uploadedVehicle = upload_svip_feature_file('vehicle_effect_file', $vipLevel, 'vehicle_effect');
    $uploadedBubble = upload_svip_feature_file('chat_bubble_file', $vipLevel, 'chat_bubble');
    $uploadedBadge = upload_svip_feature_file('svip_badge_file', $vipLevel, 'svip_badge');

    if ($uploadedProfileFrame) $profileFrame = $uploadedProfileFrame;
    if ($uploadedProfileCard) $profileCardStyle = $uploadedProfileCard;
    if ($uploadedVehicle) $vehicleEffect = $uploadedVehicle;
    if ($uploadedBubble) $chatBubble = $uploadedBubble;
    if ($uploadedBadge) $vipBadge = $uploadedBadge;

    $isActive = 1;
    if (array_key_exists('is_active', $req)) {
        $raw = $req['is_active'];
        $isActive = ($raw === 1 || $raw === '1' || $raw === true || $raw === 'true') ? 1 : 0;
    } elseif ($currentCfg !== null && isset($currentCfg['is_active'])) {
        $isActive = (int)$currentCfg['is_active'] ? 1 : 0;
    }

    $minExp = isset($req['min_exp']) ? (int)$req['min_exp'] : (int)($currentCfg['min_exp'] ?? 0);
    $maxExp = isset($req['max_exp']) ? (int)$req['max_exp'] : (int)($currentCfg['max_exp'] ?? 0);
    if ($minExp < 0) {
        $minExp = 0;
    }
    if ($maxExp > 0 && $maxExp < $minExp) {
        json_response("error", "max_exp must be greater than or equal to min_exp");
    }

    $stmt = $conn->prepare("
        INSERT INTO svip_levels_config
            (svip_level, points_required, price, daily_coins, duration_days, min_exp, max_exp, profile_frame, profile_card_style, vehicle_effect, chat_bubble, svip_badge, is_active)
        VALUES
            (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            points_required = VALUES(points_required),
            price = VALUES(price),
            daily_coins = VALUES(daily_coins),
            duration_days = VALUES(duration_days),
            min_exp = VALUES(min_exp),
            max_exp = VALUES(max_exp),
            profile_frame = VALUES(profile_frame),
            profile_card_style = VALUES(profile_card_style),
            vehicle_effect = VALUES(vehicle_effect),
            chat_bubble = VALUES(chat_bubble),
            svip_badge = VALUES(svip_badge),
            is_active = VALUES(is_active)
    ");
    $stmt->bind_param(
        "iidiiiisssssi",
        $vipLevel,
        $pointsRequired,
        $price,
        $dailyCoins,
        $durationDays,
        $minExp,
        $maxExp,
        $profileFrame,
        $profileCardStyle,
        $vehicleEffect,
        $chatBubble,
        $vipBadge,
        $isActive
    );
    $stmt->execute();
    $stmt->close();

    $cfg = get_svip_config($conn, $vipLevel);
    json_response("success", "SVIP level updated", $cfg);
}

if ($action === 'admin_send_free_svip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $userId = (int)($req['user_id'] ?? 0);
    $vipLevel = (int)($req['svip_level'] ?? 0);
    $durationDays = (int)($req['duration_days'] ?? 30);
    $note = trim((string)($req['note'] ?? 'Free SVIP by admin'));

    if ($userId <= 0 || $vipLevel < 1 || $vipLevel > 8 || $durationDays <= 0) {
        json_response("error", "Invalid user_id/svip_level/duration_days");
    }

    $cfg = get_svip_config($conn, $vipLevel);
    if (!$cfg) {
        json_response("error", "SVIP level config not found");
    }
    if (isset($cfg['is_active']) && (int)$cfg['is_active'] === 0) {
        json_response("error", "This SVIP level is inactive and cannot be granted", null, 400);
    }

    $newExpiresAt = date('Y-m-d H:i:s', strtotime("+" . $durationDays . " days"));

    $conn->begin_transaction();
    try {
        vip_svip_lock_user($conn, $userId);
        $conn->query("UPDATE user_svips SET is_active = 0 WHERE user_id = " . $userId . " AND is_active = 1");

        $ins = $conn->prepare("
            INSERT INTO user_svips (user_id, svip_level, starts_at, expires_at, is_active, granted_by_admin, grant_note)
            VALUES (?, ?, NOW(), ?, 1, ?, ?)
        ");
        $ins->bind_param("iisis", $userId, $vipLevel, $newExpiresAt, $adminId, $note);
        $ins->execute();
        $ins->close();

        vip_svip_deactivate_other_locked($conn, $userId, 'svip');
        sync_users_svip_level($conn, $userId);
        svip_equipment_initialize_defaults($conn, $userId, $vipLevel);
        $conn->commit();
    } catch (Throwable $t) {
        $conn->rollback();
        error_log('admin_send_free_svip error: ' . $t->getMessage());
        json_response("error", "Failed to grant free SVIP: " . $t->getMessage(), null, 500);
    }

    vip_svip_bust_cache($userId);
    svip_realtime_broadcast($conn, $userId, $vipLevel, $newExpiresAt);

    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        if (function_exists('admin_notify_svip_granted')) {
            admin_notify_svip_granted($conn, $userId, $vipLevel, $durationDays, $newExpiresAt, $adminId, $note);
        }
    } catch (Throwable $notifErr) {
        error_log('admin_send_free_svip notification error: ' . $notifErr->getMessage());
    }

    json_response("success", "Free SVIP granted", [
        "user_id" => $userId,
        "svip_level" => $vipLevel,
        "expires_at" => $newExpiresAt,
        "granted_by_admin" => $adminId
    ]);
}

if ($action === 'admin_extend_remove_svip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $userId = (int)($req['user_id'] ?? 0);
    $op = trim((string)($req['operation'] ?? ''));
    if ($userId <= 0 || !in_array($op, ['extend', 'remove'], true)) {
        json_response("error", "Valid user_id and operation(extend/remove) required");
    }

    $active = get_active_svip($conn, $userId);
    if (!$active) {
        sync_users_svip_level($conn, $userId);
        json_response("error", "No active SVIP found");
    }

    if ($op === 'remove') {
        $st = $conn->prepare("UPDATE user_svips SET is_active = 0, expires_at = NOW() WHERE id = ?");
        $st->bind_param("i", $active['id']);
        $st->execute();
        $st->close();
        sync_users_svip_level($conn, $userId);

        vip_svip_bust_cache($userId);
        svip_realtime_broadcast($conn, $userId, 0);

        try {
            require_once __DIR__ . '/admin_notification_helper.php';
            if (function_exists('admin_notify_svip_removed')) {
                admin_notify_svip_removed($conn, $userId, $adminId);
            }
        } catch (Throwable $notifErr) {
            error_log('admin_extend_remove_svip remove notification error: ' . $notifErr->getMessage());
        }

        json_response("success", "SVIP removed", ["user_id" => $userId]);
    }

    $extraDays = (int)($req['extra_days'] ?? 0);
    if ($extraDays <= 0) {
        json_response("error", "extra_days must be > 0 for extend");
    }
    $newExpiresAt = date('Y-m-d H:i:s', strtotime($active['expires_at'] . " +{$extraDays} days"));
    $st = $conn->prepare("UPDATE user_svips SET expires_at = ? WHERE id = ?");
    $st->bind_param("si", $newExpiresAt, $active['id']);
    $st->execute();
    $st->close();
    sync_users_svip_level($conn, $userId);

    vip_svip_bust_cache($userId);
    svip_realtime_broadcast($conn, $userId, (int)$active['svip_level'], $newExpiresAt);

    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        if (function_exists('admin_notify_svip_granted')) {
            admin_notify_svip_granted($conn, $userId, (int)$active['svip_level'], $extraDays, $newExpiresAt, $adminId, 'SVIP extended');
        }
    } catch (Throwable $notifErr) {
        error_log('admin_extend_remove_svip extend notification error: ' . $notifErr->getMessage());
    }

    json_response("success", "SVIP extended", [
        "user_id" => $userId,
        "svip_level" => (int)$active['svip_level'],
        "extra_days" => $extraDays,
        "expires_at" => $newExpiresAt
    ]);
}

if ($action === 'admin_upload_svip_media') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $vipLevel = (int)($req['svip_level'] ?? 0);
    $mediaType = trim((string)($req['media_type'] ?? ''));
    $title = trim((string)($req['title'] ?? ''));
    if ($vipLevel < 1 || $vipLevel > 8 || !in_array($mediaType, ['svga', 'mp4'], true)) {
        json_response("error", "Invalid svip_level or media_type");
    }

    if (!isset($_FILES['media_file']) || $_FILES['media_file']['error'] !== UPLOAD_ERR_OK) {
        json_response("error", "Choose a file to upload, or cancel");
    }

    $ext = strtolower(pathinfo($_FILES['media_file']['name'], PATHINFO_EXTENSION));
    if (($mediaType === 'svga' && $ext !== 'svga') || ($mediaType === 'mp4' && $ext !== 'mp4')) {
        json_response("error", "Uploaded file extension does not match media_type");
    }

    $dir = "uploads/svip_media/{$mediaType}/";
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $safeName = 'svip' . $vipLevel . '_' . time() . '_' . uniqid() . '.' . $ext;
    $path = $dir . $safeName;
    if (!move_uploaded_file($_FILES['media_file']['tmp_name'], $path)) {
        json_response("error", "Failed to store media file", null, 500);
    }

    $ins = $conn->prepare("
        INSERT INTO svip_media_assets (svip_level, media_type, media_url, title, created_by_admin)
        VALUES (?, ?, ?, ?, ?)
    ");
    $ins->bind_param("isssi", $vipLevel, $mediaType, $path, $title, $adminId);
    $ins->execute();
    $assetId = $ins->insert_id;
    $ins->close();

    json_response("success", "SVIP media uploaded", [
        "id" => $assetId,
        "svip_level" => $vipLevel,
        "media_type" => $mediaType,
        "media_url" => $path,
        "title" => $title
    ]);
}

if ($action === 'svip_media') {
    $vipLevel = (int)($req['svip_level'] ?? 0);
    if ($vipLevel < 1 || $vipLevel > 8) {
        json_response("error", "Valid svip_level(1-8) is required");
    }
    $mediaType = trim((string)($req['media_type'] ?? ''));

    if ($mediaType !== '' && !in_array($mediaType, ['svga', 'mp4'], true)) {
        json_response("error", "media_type must be svga or mp4");
    }

    if ($mediaType === '') {
        $st = $conn->prepare("SELECT id, svip_level, media_type, media_url, title FROM svip_media_assets WHERE svip_level = ? AND is_active = 1 ORDER BY id DESC");
        $st->bind_param("i", $vipLevel);
    } else {
        $st = $conn->prepare("SELECT id, svip_level, media_type, media_url, title FROM svip_media_assets WHERE svip_level = ? AND media_type = ? AND is_active = 1 ORDER BY id DESC");
        $st->bind_param("is", $vipLevel, $mediaType);
    }
    $st->execute();
    $res = $st->get_result();
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }
    $st->close();

    json_response("success", "SVIP media fetched", ["assets" => $rows]);
}

if ($action === 'admin_svip_user_report') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $limit = (int)($req['limit'] ?? 100);
    $offset = (int)($req['offset'] ?? 0);
    if ($limit < 1) $limit = 100;
    if ($limit > 500) $limit = 500;
    if ($offset < 0) $offset = 0;

    $q = $conn->prepare("
        SELECT uv.user_id, u.name, u.email, uv.svip_level, uv.starts_at, uv.expires_at, uv.granted_by_admin, uv.grant_note
        FROM user_svips uv
        LEFT JOIN users u ON u.id = uv.user_id
        WHERE uv.is_active = 1 AND uv.expires_at > NOW()
        ORDER BY uv.expires_at DESC
        LIMIT ? OFFSET ?
    ");
    $q->bind_param("ii", $limit, $offset);
    $q->execute();
    $r = $q->get_result();
    $rows = [];
    while ($row = $r->fetch_assoc()) {
        $rows[] = $row;
    }
    $q->close();

    json_response("success", "SVIP user report fetched", [
        "count" => count($rows),
        "items" => $rows
    ]);
}

if ($action === 'admin_svip_user_coins_exp') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $limit = (int)($req['limit'] ?? 100);
    $offset = (int)($req['offset'] ?? 0);
    $search = trim((string)($req['search'] ?? ''));
    if ($limit < 1) $limit = 100;
    if ($limit > 500) $limit = 500;
    if ($offset < 0) $offset = 0;

    if ($search !== '') {
        $searchPattern = '%' . $search . '%';
        $searchId = ctype_digit($search) ? (int)$search : 0;

        $q = $conn->prepare("
            SELECT
                u.id AS user_id,
                COALESCE(NULLIF(u.name, ''), u.username, '') AS user_name,
                COALESCE(u.country, '') AS country,
                COALESCE(uc.gold_coins, u.gold_coins, 0) AS coins,
                FLOOR(COALESCE(uc.gold_coins, u.gold_coins, 0)) AS exp,
                COALESCE(u.svip_score, 0) AS score
            FROM users u
            LEFT JOIN user_coins uc ON uc.user_id = u.id
            WHERE u.id = ? OR u.username LIKE ? OR u.name LIKE ?
            ORDER BY COALESCE(uc.gold_coins, u.gold_coins, 0) DESC, u.id ASC
            LIMIT ? OFFSET ?
        ");
        $q->bind_param("issii", $searchId, $searchPattern, $searchPattern, $limit, $offset);
        $q->execute();
        $r = $q->get_result();

        $countStmt = $conn->prepare("
            SELECT COUNT(*) AS total 
            FROM users u 
            WHERE u.id = ? OR u.username LIKE ? OR u.name LIKE ?
        ");
        $countStmt->bind_param("iss", $searchId, $searchPattern, $searchPattern);
        $countStmt->execute();
        $totalRow = $countStmt->get_result()->fetch_assoc();
        $countStmt->close();
    } else {
        $q = $conn->prepare("
            SELECT
                u.id AS user_id,
                COALESCE(NULLIF(u.name, ''), u.username, '') AS user_name,
                COALESCE(u.country, '') AS country,
                COALESCE(uc.gold_coins, u.gold_coins, 0) AS coins,
                FLOOR(COALESCE(uc.gold_coins, u.gold_coins, 0)) AS exp,
                COALESCE(u.svip_score, 0) AS score
            FROM users u
            LEFT JOIN user_coins uc ON uc.user_id = u.id
            ORDER BY COALESCE(uc.gold_coins, u.gold_coins, 0) DESC, u.id ASC
            LIMIT ? OFFSET ?
        ");
        $q->bind_param("ii", $limit, $offset);
        $q->execute();
        $r = $q->get_result();
        $totalRow = $conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc();
    }

    $rows = [];
    while ($row = $r->fetch_assoc()) {
        $rows[] = [
            'user_id' => (int)$row['user_id'],
            'user_name' => $row['user_name'],
            'country' => $row['country'],
            'coins' => (float)$row['coins'],
            'exp' => (int)$row['exp'],
            'score' => (int)$row['score'],
        ];
    }
    $q->close();

    $total = (int)($totalRow['total'] ?? 0);
    $totalPages = $limit > 0 ? (int)ceil($total / $limit) : 1;
    $page = (int)floor($offset / $limit) + 1;

    json_response("success", "User coins and exp fetched", [
        "count" => count($rows),
        "total" => $total,
        "page" => $page,
        "limit" => $limit,
        "total_pages" => max(1, $totalPages),
        "items" => $rows
    ]);
}

if ($action === 'admin_get_user_svip_score') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    $userId = (int)($req['user_id'] ?? 0);
    if ($userId <= 0) {
        json_response("error", "Valid user_id required");
    }
    $uStmt = $conn->prepare("
        SELECT id, COALESCE(NULLIF(name, ''), username, '') AS user_name, country, COALESCE(svip_score, 0) AS score 
        FROM users 
        WHERE id = ? 
        LIMIT 1
    ");
    $uStmt->bind_param("i", $userId);
    $uStmt->execute();
    $userRow = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();
    if (!$userRow) {
        json_response("error", "User not found");
    }
    $currentScore = get_user_svip_score($conn, $userId);
    json_response("success", "User SVIP score fetched", [
        'user_id' => (int)$userRow['id'],
        'user_name' => $userRow['user_name'],
        'country' => $userRow['country'] ?? '',
        'score' => $currentScore,
    ]);
}

if ($action === 'admin_edit_svip_score') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    $userId = (int)($req['user_id'] ?? 0);
    if ($userId <= 0) {
        json_response("error", "Valid user_id required");
    }
    $mode = strtolower(trim((string)($req['mode'] ?? 'set')));
    $amount = (int)($req['amount'] ?? $req['score'] ?? 0);
    $note = trim((string)($req['note'] ?? 'Admin manual adjustment'));

    $uStmt = $conn->prepare("SELECT id, COALESCE(NULLIF(name, ''), username, '') AS user_name FROM users WHERE id = ? LIMIT 1");
    $uStmt->bind_param("i", $userId);
    $uStmt->execute();
    $userRow = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();
    if (!$userRow) {
        json_response("error", "User not found");
    }

    $currentScore = get_user_svip_score($conn, $userId);
    $newScore = $currentScore;

    if ($mode === 'set') {
        if ($amount < 0) {
            json_response("error", "Score cannot be negative");
        }
        $targetScore = $amount;
        $delta = $targetScore - $currentScore;
        if ($delta > 0) {
            $newScore = svip_score_add($conn, $userId, $delta, 'admin_adjustment', (string)$adminId, $note ?: 'Admin set score to ' . $targetScore);
        } elseif ($delta < 0) {
            $deductAmount = abs($delta);
            $newScore = svip_score_deduct($conn, $userId, $deductAmount, 'admin_adjustment', (string)$adminId, $note ?: 'Admin set score to ' . $targetScore);
        } else {
            $newScore = $currentScore;
        }
    } elseif ($mode === 'add') {
        if ($amount <= 0) {
            json_response("error", "Amount to add must be greater than 0");
        }
        $newScore = svip_score_add($conn, $userId, $amount, 'admin_adjustment', (string)$adminId, $note ?: "Admin added {$amount} points");
    } elseif ($mode === 'deduct') {
        if ($amount <= 0) {
            json_response("error", "Amount to deduct must be greater than 0");
        }
        if ($amount > $currentScore) {
            json_response("error", "Cannot deduct {$amount} points; user only has {$currentScore} points");
        }
        $newScore = svip_score_deduct($conn, $userId, $amount, 'admin_adjustment', (string)$adminId, $note ?: "Admin deducted {$amount} points");
    } else {
        json_response("error", "Invalid mode. Must be 'set', 'add', or 'deduct'");
    }

    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        if (function_exists('admin_notify_svip_score_adjusted')) {
            admin_notify_svip_score_adjusted($conn, $userId, (int)$currentScore, (int)$newScore, $mode, (int)$amount, $adminId);
        }
    } catch (Throwable $notifErr) {
        error_log('admin_edit_svip_score notification error: ' . $notifErr->getMessage());
    }

    json_response("success", "SVIP score updated successfully", [
        'user_id' => $userId,
        'user_name' => $userRow['user_name'],
        'previous_score' => $currentScore,
        'new_score' => $newScore,
        'mode' => $mode,
        'amount' => $amount,
    ]);
}

/**
 * App: full SVIP screen — top ads + level info + perks grid.
 * POST action=svip_page, svip_level (1-8), optional user_id
 */
if ($action === 'svip_page') {
    $vipLevel = (int)($req['svip_level'] ?? 0);
    $userId = (int)($req['user_id'] ?? $req['userId'] ?? 0);
    if ($vipLevel < 1 || $vipLevel > 8) {
        json_response("error", "Valid svip_level (1-8) is required");
    }

    $page = svip_perks_build_page($conn, $vipLevel, $userId);
    if (isset($page['error'])) {
        json_response("error", $page['error']);
    }
    json_response("success", "SVIP page loaded", $page);
}

/**
 * App: perks grid only for a level.
 * POST action=svip_perks_list, svip_level (1-8)
 */
if ($action === 'svip_perks_list') {
    $vipLevel = (int)($req['svip_level'] ?? 0);
    if ($vipLevel < 1 || $vipLevel > 8) {
        json_response("error", "Valid svip_level (1-8) is required");
    }
    svip_perks_ensure_schema($conn);
    json_response("success", "SVIP perks loaded", [
        'svip_level' => $vipLevel,
        'perks' => svip_perks_fetch_level($conn, $vipLevel, true),
    ]);
}

if ($action === 'admin_list_svip_perks') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    $vipLevel = (int)($req['svip_level'] ?? 0);
    if ($vipLevel < 1 || $vipLevel > 8) {
        json_response("error", "Valid svip_level (1-8) is required");
    }
    svip_perks_ensure_schema($conn);
    json_response("success", "SVIP perks listed", [
        'svip_level' => $vipLevel,
        'perks' => svip_perks_fetch_level($conn, $vipLevel, false),
    ]);
}

if ($action === 'admin_upload_svip_perk') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    svip_perks_ensure_schema($conn);
    $perkId = (int)($req['perk_id'] ?? 0);
    $vipLevel = (int)($req['svip_level'] ?? 0);
    $perkKey = trim((string)($req['perk_key'] ?? ''));
    $title = trim((string)($req['title'] ?? ''));
    $sortOrder = (int)($req['sort_order'] ?? 0);
    $isActive = (int)($req['is_active'] ?? 1) === 1 ? 1 : 0;

    if ($perkId > 0) {
        $cur = $conn->prepare('SELECT * FROM svip_perks WHERE id = ? LIMIT 1');
        $cur->bind_param('i', $perkId);
        $cur->execute();
        $existing = $cur->get_result()->fetch_assoc();
        $cur->close();
        if (!$existing) {
            json_response("error", "Perk not found");
        }
        $vipLevel = (int)$existing['svip_level'];
        $perkKey = (string)$existing['perk_key'];
        if ($title === '') {
            $title = (string)$existing['title'];
        }
        if ($sortOrder <= 0) {
            $sortOrder = (int)$existing['sort_order'];
        }
    } else {
        if ($vipLevel < 1 || $vipLevel > 8) {
            json_response("error", "Valid svip_level (1-8) is required");
        }
        if ($perkKey === '' && $title !== '') {
            $perkKey = strtolower(preg_replace('/[^a-z0-9]+/', '_', $title));
            $perkKey = trim($perkKey, '_');
        }
        if ($perkKey === '') {
            json_response("error", "perk_key or perk name is required for new perk");
        }
        if ($title === '') {
            $title = $perkKey;
        }
    }

    $upload = svip_perks_upload_file($vipLevel, $perkKey);
    $filePath = $upload['file_path'] ?? null;
    $fileType = $upload['file_type'] ?? null;

    if ($perkId > 0) {
        if ($filePath) {
            $oldPath = (string)($existing['file_path'] ?? '');
            $up = $conn->prepare('
                UPDATE svip_perks
                SET title = ?, file_path = ?, file_type = ?, sort_order = ?, is_active = ?
                WHERE id = ?
            ');
            $up->bind_param('sssiii', $title, $filePath, $fileType, $sortOrder, $isActive, $perkId);
        } else {
            $up = $conn->prepare('
                UPDATE svip_perks
                SET title = ?, sort_order = ?, is_active = ?
                WHERE id = ?
            ');
            $up->bind_param('siii', $title, $sortOrder, $isActive, $perkId);
        }
        $up->execute();
        $up->close();
        if ($filePath && $oldPath && is_file($oldPath)) {
            @unlink($oldPath);
        }
        $fetch = $conn->prepare('SELECT * FROM svip_perks WHERE id = ? LIMIT 1');
        $fetch->bind_param('i', $perkId);
        $fetch->execute();
        $row = $fetch->get_result()->fetch_assoc();
        $fetch->close();
        json_response("success", "SVIP perk updated", svip_perks_format_row($row ?: []));
    }

    $filePath = $filePath ?? '';
    $fileType = $fileType ?? '';

    $ins = $conn->prepare("
        INSERT INTO svip_perks (svip_level, perk_key, title, file_path, file_type, sort_order, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            file_path = IF(VALUES(file_path) <> '', VALUES(file_path), file_path),
            file_type = IF(VALUES(file_type) <> '', VALUES(file_type), file_type),
            sort_order = VALUES(sort_order),
            is_active = VALUES(is_active)
    ");
    $ins->bind_param('issssii', $vipLevel, $perkKey, $title, $filePath, $fileType, $sortOrder, $isActive);
    $ins->execute();
    $newId = (int)$conn->insert_id;
    $ins->close();

    if ($newId <= 0) {
        $find = $conn->prepare('SELECT id FROM svip_perks WHERE svip_level = ? AND perk_key = ? LIMIT 1');
        $find->bind_param('is', $vipLevel, $perkKey);
        $find->execute();
        $frow = $find->get_result()->fetch_assoc();
        $find->close();
        $newId = (int)($frow['id'] ?? 0);
    }

    $fetch = $conn->prepare('SELECT * FROM svip_perks WHERE id = ? LIMIT 1');
    $fetch->bind_param('i', $newId);
    $fetch->execute();
    $row = $fetch->get_result()->fetch_assoc();
    $fetch->close();
    json_response("success", "SVIP perk saved", svip_perks_format_row($row ?: []));
}

if ($action === 'admin_delete_svip_perk') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    $perkId = (int)($req['perk_id'] ?? 0);
    if ($perkId <= 0) {
        json_response("error", "perk_id is required");
    }
    $cur = $conn->prepare('SELECT file_path FROM svip_perks WHERE id = ? LIMIT 1');
    $cur->bind_param('i', $perkId);
    $cur->execute();
    $row = $cur->get_result()->fetch_assoc();
    $cur->close();
    if (!$row) {
        json_response("error", "Perk not found");
    }
    $del = $conn->prepare('DELETE FROM svip_perks WHERE id = ?');
    $del->bind_param('i', $perkId);
    $del->execute();
    $del->close();
    $path = (string)($row['file_path'] ?? '');
    if ($path && is_file($path)) {
        @unlink($path);
    }
    json_response("success", "SVIP perk deleted", ['perk_id' => $perkId]);
}

json_response("error", "Invalid action");

