<?php
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/vip_purchase_wallet_helper.php';
require_once __DIR__ . '/admin_staff_access_helper.php';
require_once __DIR__ . '/svip_equipment_helper.php';
require_once __DIR__ . '/vip_equipment_helper.php';
require_once __DIR__ . '/cosmetic_expiry_helper.php';
require_once __DIR__ . '/backpack_equip_broadcast_helper.php';
require_once __DIR__ . '/svip_score_helper.php';
if (is_file(__DIR__ . '/diamond_return_helper.php')) {
    require_once __DIR__ . '/diamond_return_helper.php';
}
if (is_file(__DIR__ . '/user_wallet_helper.php')) {
    require_once __DIR__ . '/user_wallet_helper.php';
}
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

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

// Kill switch — set false to disable all VIP APIs
if (!defined('VIP_SYSTEM_ENABLED')) {
    define('VIP_SYSTEM_ENABLED', true);
}
if (!VIP_SYSTEM_ENABLED) {
    json_response('error', 'VIP temporarily unavailable', null, 503);
}

function get_auth_header_value()
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    return $headers['Authorization'] ?? $headers['authorization'] ?? '';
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

function ensure_vip_tables($conn)
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS vip_levels_config (
            vip_level TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            price DECIMAL(16,2) NOT NULL DEFAULT 0.00,
            daily_coins INT UNSIGNED NOT NULL DEFAULT 0,
            duration_days INT UNSIGNED NOT NULL DEFAULT 30,
            profile_frame VARCHAR(255) DEFAULT NULL,
            profile_card_style VARCHAR(255) DEFAULT NULL,
            vehicle_effect VARCHAR(255) DEFAULT NULL,
            chat_bubble VARCHAR(255) DEFAULT NULL,
            vip_badge VARCHAR(255) DEFAULT NULL,
            background VARCHAR(255) DEFAULT NULL,
            entry_effect VARCHAR(255) DEFAULT NULL,
            frames VARCHAR(255) DEFAULT NULL,
            medals VARCHAR(255) DEFAULT NULL,
            mic_outer_frame VARCHAR(255) DEFAULT NULL,
            profile_header VARCHAR(255) DEFAULT NULL,
            tags VARCHAR(255) DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS user_vips (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            vip_level TINYINT UNSIGNED NOT NULL,
            starts_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            granted_by_admin BIGINT UNSIGNED DEFAULT NULL,
            grant_note VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_user_active (user_id, is_active),
            INDEX idx_user_expires (user_id, expires_at),
            INDEX idx_vip_level (vip_level)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS vip_daily_rewards (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            vip_level TINYINT UNSIGNED NOT NULL,
            reward_date DATE NOT NULL,
            coins_granted INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_user_reward_date (user_id, reward_date),
            INDEX idx_reward_date (reward_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS vip_media_assets (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            vip_level TINYINT UNSIGNED NOT NULL,
            media_type ENUM('svga', 'mp4') NOT NULL,
            media_url VARCHAR(512) NOT NULL,
            title VARCHAR(100) DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by_admin BIGINT UNSIGNED DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_vip_media (vip_level, media_type, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
}

function ensure_vip_columns($conn)
{
    $new_cols = [
        'background' => "ALTER TABLE vip_levels_config ADD COLUMN background VARCHAR(255) DEFAULT NULL AFTER vip_badge",
        'entry_effect' => "ALTER TABLE vip_levels_config ADD COLUMN entry_effect VARCHAR(255) DEFAULT NULL AFTER background",
        'frames' => "ALTER TABLE vip_levels_config ADD COLUMN frames VARCHAR(255) DEFAULT NULL AFTER entry_effect",
        'medals' => "ALTER TABLE vip_levels_config ADD COLUMN medals VARCHAR(255) DEFAULT NULL AFTER frames",
        'mic_outer_frame' => "ALTER TABLE vip_levels_config ADD COLUMN mic_outer_frame VARCHAR(255) DEFAULT NULL AFTER medals",
        'profile_header' => "ALTER TABLE vip_levels_config ADD COLUMN profile_header VARCHAR(255) DEFAULT NULL AFTER mic_outer_frame",
        'tags' => "ALTER TABLE vip_levels_config ADD COLUMN tags VARCHAR(255) DEFAULT NULL AFTER profile_header"
    ];
    foreach ($new_cols as $col => $sql) {
        $res = $conn->query("SHOW COLUMNS FROM vip_levels_config LIKE '$col'");
        if (!$res || $res->num_rows === 0) {
            $conn->query($sql);
        }
    }
    vip_ensure_wide_price_column($conn);
}

function vip_ensure_wide_price_column(mysqli $conn): void
{
    $res = $conn->query("SHOW COLUMNS FROM vip_levels_config LIKE 'price'");
    $row = $res ? $res->fetch_assoc() : null;
    $type = strtolower((string) ($row['Type'] ?? ''));
    if ($type === '' || !preg_match('/decimal\s*\(\s*(\d+)\s*,/', $type, $m) || (int) $m[1] < 16) {
        $conn->query("ALTER TABLE vip_levels_config MODIFY COLUMN price DECIMAL(16,2) NOT NULL DEFAULT 0.00");
    }
}

function vip_parse_amount($raw): float
{
    $s = trim(str_replace(["\xc2\xa0", ' '], '', (string) $raw));
    if ($s === '') {
        return -1.0;
    }
    $s = str_replace("'", '', $s);
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
        $s = str_replace(',', '', $s);
    } else {
        $s = str_replace(',', '', $s);
        if (substr_count($s, '.') > 1) {
            $s = str_replace('.', '', $s);
        }
    }
    if (!is_numeric($s)) {
        return -1.0;
    }
    return (float) $s;
}

function seed_default_vip_levels($conn)
{
    // Already seeded / admin-managed — never overwrite existing levels.
    $countRes = $conn->query('SELECT COUNT(*) AS c FROM vip_levels_config');
    $existing = $countRes ? (int) ($countRes->fetch_assoc()['c'] ?? 0) : 0;
    if ($existing > 0) {
        return;
    }

    $defaults = [
        1 => ["price" => 300.00, "daily_coins" => 3000],
        2 => ["price" => 600.00, "daily_coins" => 5000],
        3 => ["price" => 1200.00, "daily_coins" => 8000],
        4 => ["price" => 2400.00, "daily_coins" => 12000],
        5 => ["price" => 4800.00, "daily_coins" => 17000],
        6 => ["price" => 9600.00, "daily_coins" => 23000],
        7 => ["price" => 19200.00, "daily_coins" => 30000],
        8 => ["price" => 38400.00, "daily_coins" => 40000]
    ];

    $stmt = $conn->prepare("
        INSERT INTO vip_levels_config
            (vip_level, price, daily_coins, duration_days, profile_frame, profile_card_style, vehicle_effect, chat_bubble, vip_badge, background, entry_effect, frames, medals, mic_outer_frame, profile_header, tags)
        VALUES
            (?, ?, ?, 30, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            vip_level = vip_level
    ");
    if (!$stmt) {
        return;
    }

    foreach ($defaults as $level => $cfg) {
        $frame = vip_api_find_uploaded_feature($level, 'profile_frame') ?? '';
        $card = vip_api_find_uploaded_feature($level, 'profile_card_style') ?? '';
        $vehicle = vip_api_find_uploaded_feature($level, 'vehicle_effect') ?? '';
        $bubble = vip_api_find_uploaded_feature($level, 'chat_bubble') ?? '';
        $badge = vip_api_find_uploaded_feature($level, 'vip_badge') ?? '';

        $background = vip_api_find_uploaded_feature($level, 'background') ?? '';
        $entry_effect = vip_api_find_uploaded_feature($level, 'entry_effect') ?? '';
        $frames = vip_api_find_uploaded_feature($level, 'frames') ?? '';
        $medals = vip_api_find_uploaded_feature($level, 'medals') ?? '';
        $mic_outer_frame = vip_api_find_uploaded_feature($level, 'mic_outer_frame') ?? '';
        $profile_header = vip_api_find_uploaded_feature($level, 'profile_header') ?? '';
        $tags = vip_api_find_uploaded_feature($level, 'tags') ?? '';

        // 15 placeholders: i + d + i + 12 strings
        $stmt->bind_param(
            "idissssssssssss",
            $level,
            $cfg["price"],
            $cfg["daily_coins"],
            $frame,
            $card,
            $vehicle,
            $bubble,
            $badge,
            $background,
            $entry_effect,
            $frames,
            $medals,
            $mic_outer_frame,
            $profile_header,
            $tags
        );
        $stmt->execute();
    }
    $stmt->close();
}

function get_vip_config($conn, $vipLevel)
{
    $stmt = $conn->prepare("SELECT * FROM vip_levels_config WHERE vip_level = ?");
    $stmt->bind_param("i", $vipLevel);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $res ?: null;
}

function get_active_vip($conn, $userId)
{
    $stmt = $conn->prepare("
        SELECT uv.*, vc.daily_coins, vc.profile_frame, vc.profile_card_style, vc.vehicle_effect, vc.chat_bubble, vc.vip_badge,
               vc.background, vc.entry_effect, vc.frames, vc.medals, vc.mic_outer_frame, vc.profile_header, vc.tags
        FROM user_vips uv
        LEFT JOIN vip_levels_config vc ON vc.vip_level = uv.vip_level
        WHERE uv.user_id = ? AND uv.is_active = 1 AND " . cosmetic_expiry_still_valid_sql('uv.expires_at') . "
        ORDER BY uv.expires_at DESC
        LIMIT 1
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function sync_users_vip_level($conn, $userId)
{
    $activeVip = get_active_vip($conn, $userId);
    $level = $activeVip ? (int)$activeVip['vip_level'] : 0;
    $stmt = $conn->prepare("UPDATE users SET vip_level = ? WHERE id = ?");
    $stmt->bind_param("ii", $level, $userId);
    $stmt->execute();
    $stmt->close();
    return $level;
}

function vip_api_bust_user_cache(int $userId): void
{
    if (!function_exists('api_cache_delete')) {
        return;
    }
    $host = $_SERVER['HTTP_HOST'] ?? '';
    api_cache_delete(api_cache_key('vip_status', [
        'host' => $host,
        'user_id' => $userId,
        'v' => 'media_paths2',
    ]));
    api_cache_delete(api_cache_key('svip_status', [
        'host' => $host,
        'user_id' => $userId,
    ]));
}

function ensure_svip_tables($conn)
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS svip_levels_config (
            svip_level TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            points_required BIGINT UNSIGNED NOT NULL DEFAULT 0,
            price DECIMAL(16,2) NOT NULL DEFAULT 0.00,
            daily_coins INT UNSIGNED NOT NULL DEFAULT 0,
            duration_days INT UNSIGNED NOT NULL DEFAULT 30,
            min_exp BIGINT UNSIGNED NOT NULL DEFAULT 0,
            max_exp BIGINT UNSIGNED NOT NULL DEFAULT 0,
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
}

function ensure_svip_columns($conn)
{
    $res = $conn->query("SHOW COLUMNS FROM svip_levels_config LIKE 'points_required'");
    if (!$res || $res->num_rows === 0) {
        $conn->query("ALTER TABLE svip_levels_config ADD COLUMN points_required BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER svip_level");
    }

    $res2 = $conn->query("SHOW COLUMNS FROM users LIKE 'svip_level'");
    if (!$res2 || $res2->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN svip_level TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER vip_level");
    }
}

function seed_default_svip_levels($conn)
{
    for ($i = 1; $i <= 8; $i++) {
        $chk = $conn->query("SELECT svip_level FROM svip_levels_config WHERE svip_level = {$i} LIMIT 1");
        if (!$chk || $chk->num_rows === 0) {
            $conn->query("INSERT INTO svip_levels_config (svip_level, points_required, price, is_active) VALUES ({$i}, 0, 0.00, 1)");
        }
    }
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

if (!function_exists('get_svip_config')) {
    function get_svip_config($conn, $svipLevel)
    {
        $stmt = $conn->prepare("SELECT * FROM svip_levels_config WHERE svip_level = ? LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("i", $svipLevel);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ?: null;
    }
}

if (!function_exists('get_active_svip')) {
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
}

if (!function_exists('sync_users_svip_level')) {
    function sync_users_svip_level($conn, $userId)
    {
        $activeSvip = get_active_svip($conn, $userId);
        $level = $activeSvip ? (int)$activeSvip['svip_level'] : 0;
        $stmt = $conn->prepare("UPDATE users SET svip_level = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("ii", $level, $userId);
            $stmt->execute();
            $stmt->close();
        }
        return $level;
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
        vip_api_bust_user_cache($userId);
    }
}

function upsert_user_vip($conn, int $userId, int $vipLevel, string $expiresAt, int $adminId = 0, string $note = ''): void
{
    // A user can hold VIP or SVIP, never both. Clear any SVIP.
    $conn->query('UPDATE user_svips SET is_active = 0 WHERE user_id = ' . (int) $userId);
    $conn->query('UPDATE users SET svip_level = 0 WHERE id = ' . (int) $userId);

    $conn->query('UPDATE user_vips SET is_active = 0 WHERE user_id = ' . (int) $userId . ' AND is_active = 1');

    $find = $conn->prepare('SELECT id FROM user_vips WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    if (!$find) {
        throw new RuntimeException($conn->error ?: 'VIP lookup failed');
    }
    $find->bind_param('i', $userId);
    $find->execute();
    $row = $find->get_result()->fetch_assoc();
    $find->close();
    $existingId = $row ? (int) $row['id'] : 0;

    if ($existingId > 0) {
        $st = $conn->prepare('UPDATE user_vips SET vip_level = ?, starts_at = NOW(), expires_at = ?, is_active = 1, granted_by_admin = ?, grant_note = ? WHERE id = ?');
        if (!$st) {
            throw new RuntimeException($conn->error ?: 'VIP update prepare failed');
        }
        $st->bind_param('isisi', $vipLevel, $expiresAt, $adminId, $note, $existingId);
        if (!$st->execute()) {
            $err = $st->error;
            $st->close();
            throw new RuntimeException($err ?: 'VIP update failed');
        }
        $st->close();
    } else {
        $ins = $conn->prepare('INSERT INTO user_vips (user_id, vip_level, starts_at, expires_at, is_active, granted_by_admin, grant_note) VALUES (?, ?, NOW(), ?, 1, ?, ?)');
        if (!$ins) {
            throw new RuntimeException($conn->error ?: 'VIP insert prepare failed');
        }
        $ins->bind_param('iisis', $userId, $vipLevel, $expiresAt, $adminId, $note);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            throw new RuntimeException($err ?: 'VIP insert failed');
        }
        $ins->close();
    }

    sync_users_vip_level($conn, $userId);
    vip_api_bust_user_cache($userId);
}

function expire_stale_vips($conn)
{
    $conn->query("UPDATE user_vips SET is_active = 0 WHERE is_active = 1 AND " . cosmetic_expiry_past_sql('expires_at'));
}

function vip_api_origin_base(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    return ($host !== '') ? ($scheme . '://' . $host . '/') : '';
}

function vip_api_is_media_path(?string $path): bool
{
    $path = trim((string) $path);
    if ($path === '') {
        return false;
    }
    if (preg_match('#^https?://#i', $path)) {
        return true;
    }
    if (strpos($path, '/') !== false || strpos($path, '\\') !== false) {
        return true;
    }
    return (bool) preg_match('/\.(png|jpe?g|gif|webp|svg|svga|mp4)$/i', $path);
}

function vip_api_find_uploaded_feature(int $vipLevel, string $featureKey): ?string
{
    if ($vipLevel < 1 || $vipLevel > 8 || $featureKey === '') {
        return null;
    }
    $dir = __DIR__ . '/uploads/vip_features/vip' . $vipLevel . '/';
    if (!is_dir($dir)) {
        return null;
    }
    $matches = glob($dir . $featureKey . '_*.*') ?: [];
    if ($matches === []) {
        $matches = glob($dir . $featureKey . '.*') ?: [];
    }
    if ($matches === []) {
        return null;
    }
    usort($matches, static function ($a, $b) {
        return filemtime($b) <=> filemtime($a);
    });
    return 'uploads/vip_features/vip' . $vipLevel . '/' . basename($matches[0]);
}

function vip_api_resolve_media(?string $stored, int $vipLevel, string $featureKey): ?string
{
    $stored = trim((string) $stored);
    if (vip_api_is_media_path($stored)) {
        return str_replace('\\', '/', $stored);
    }
    return vip_api_find_uploaded_feature($vipLevel, $featureKey);
}

function vip_api_sanitize_stored_media(?string $value, int $vipLevel, string $featureKey): string
{
    $resolved = vip_api_resolve_media($value, $vipLevel, $featureKey);
    return $resolved !== null ? $resolved : '';
}

function vip_api_make_url(?string $path): ?string
{
    $path = trim((string) $path);
    if ($path === '' || !vip_api_is_media_path($path)) {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $base = vip_api_origin_base();
    if ($base === '') {
        return $path;
    }
    return $base . ltrim(str_replace('\\', '/', $path), '/');
}

function vip_api_media_columns(): array
{
    return [
        'profile_frame' => 'profile_frame',
        'profile_card_style' => 'profile_card_style',
        'vehicle_effect' => 'vehicle_effect',
        'chat_bubble' => 'chat_bubble',
        'vip_badge' => 'vip_badge',
        'background' => 'background',
        'entry_effect' => 'entry_effect',
        'frames' => 'frames',
        'medals' => 'medals',
        'mic_outer_frame' => 'mic_outer_frame',
        'profile_header' => 'profile_header',
        'tags' => 'tags',
    ];
}

function vip_api_normalize_config_row(array $row): array
{
    $level = (int) ($row['vip_level'] ?? 0);
    foreach (vip_api_media_columns() as $column => $featureKey) {
        $resolved = vip_api_resolve_media($row[$column] ?? null, $level, $featureKey);
        $row[$column] = $resolved;
        $row[$column . '_url'] = vip_api_make_url($resolved);
    }
    return $row;
}

function vip_api_backfill_feature_paths(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $res = $conn->query('SELECT * FROM vip_levels_config');
    if (!$res) {
        return;
    }
    while ($row = $res->fetch_assoc()) {
        $level = (int) ($row['vip_level'] ?? 0);
        if ($level < 1) {
            continue;
        }
        $sets = [];
        $types = '';
        $params = [];
        foreach (vip_api_media_columns() as $column => $featureKey) {
            $current = trim((string) ($row[$column] ?? ''));
            if (vip_api_is_media_path($current)) {
                continue;
            }
            $found = vip_api_find_uploaded_feature($level, $featureKey);
            if ($found === null) {
                if ($current !== '') {
                    $sets[] = "{$column} = ?";
                    $types .= 's';
                    $params[] = '';
                }
                continue;
            }
            $sets[] = "{$column} = ?";
            $types .= 's';
            $params[] = $found;
        }
        if ($sets === []) {
            continue;
        }
        $types .= 'i';
        $params[] = $level;
        $sql = 'UPDATE vip_levels_config SET ' . implode(', ', $sets) . ' WHERE vip_level = ?';
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $stmt->close();
        }
    }
}

function vip_api_feature_urls(array $row): array
{
    $row = vip_api_normalize_config_row($row);
    $urls = [];
    foreach (array_keys(vip_api_media_columns()) as $column) {
        $urls[$column . '_url'] = $row[$column . '_url'] ?? null;
    }
    return $urls;
}

function vip_api_maybe_bootstrap($conn): void
{
    require_once __DIR__ . '/schema_runtime_gate.php';
    if (schema_runtime_claim('vip_expire_stale', 300)) {
        expire_stale_vips($conn);
    }
}

function vip_api_resolve_user_id($conn, int $userRef): int
{
    if ($userRef <= 0) {
        return 0;
    }
    $asString = (string) $userRef;
    $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('is', $userRef, $asString);
        if ($stmt->execute()) {
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        } else {
            $stmt->close();
        }
    }
    if (function_exists('gift_resolve_user_id')) {
        $resolved = gift_resolve_user_id($conn, $userRef);
        if ($resolved > 0) {
            return $resolved;
        }
    }
    return $userRef;
}

function verify_admin($conn, $adminId)
{
    $adminId = (int) $adminId;
    if ($adminId <= 0) {
        return false;
    }
    if (function_exists('admin_staff_fetch')) {
        $admin = admin_staff_fetch($conn, $adminId);
        if (!$admin || (isset($admin['is_active']) && (int) $admin['is_active'] === 0)) {
            return false;
        }
        if (function_exists('admin_staff_has_key') && admin_staff_has_key($conn, $admin, 'vip')) {
            return true;
        }
        $role = function_exists('admin_staff_role') ? admin_staff_role($admin) : strtolower((string) ($admin['role'] ?? ''));
        return in_array($role, ['admin', 'super_admin', 'sub_admin', 'assistant_manager', 'manager'], true);
    }
    $stmt = $conn->prepare("SELECT id FROM admins WHERE id = ? AND COALESCE(is_active, 1) = 1 LIMIT 1");
    $stmt->bind_param("i", $adminId);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

function assert_vip_tables_exist($conn)
{
    $required = ['vip_levels_config', 'user_vips', 'vip_daily_rewards', 'vip_media_assets'];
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
            "VIP schema is missing. Run vip_system_schema.sql first.",
            ["missing_tables" => $missing],
            500
        );
    }
}

function ensure_vip_levels_is_active_column($conn)
{
    $res = $conn->query("SHOW COLUMNS FROM vip_levels_config LIKE 'is_active'");
    if ($res && $res->num_rows > 0) {
        return;
    }
    $conn->query(
        "ALTER TABLE vip_levels_config ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER vip_badge"
    );
}

function upload_vip_feature_file($inputName, $vipLevel, $featureKey)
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

    $dir = "uploads/vip_features/vip{$vipLevel}/";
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
    'get_vip_info' => 'vip_status',
    'get_vip_status' => 'vip_status',
    'get_svip_info' => 'svip_status',
    'get_svip_status' => 'svip_status',
];
if (isset($actionAliases[$action])) {
    $action = $actionAliases[$action];
}

$mobileActions = [
    'vip_catalog',
    'vip_status',
    'get_vip_info',
    'get_vip_status',
    'buy_vip',
    'daily_reward',
    'vip_media',
    'svip_catalog',
    'svip_status',
    'get_svip_info',
    'get_svip_status',
    'exchange_svip',
    'set_svip_equip',
    'set_vip_equip',
];
if (!in_array($action, $mobileActions, true)) {
    require_bearer_token($API_TOKEN);
}

if ((!isset($req['admin_id']) || (int)$req['admin_id'] <= 0) && isset($_SESSION['user_id'])) {
    $req['admin_id'] = (int)$_SESSION['user_id'];
}

if ($action === '') {
    json_response("error", "Action is required");
}

vip_api_maybe_bootstrap($conn);
if (in_array($action, ['svip_status', 'exchange_svip', 'set_svip_equip'], true)) {
    // Keep schema DDL outside the exchange transaction; helper calls are no-ops afterward.
    svip_equipment_ensure_schema($conn);
}
if (in_array($action, ['vip_status', 'vip_catalog', 'set_vip_equip'], true)) {
    vip_equipment_ensure_schema($conn);
}

if ($action === 'set_svip_equip') {
    $rawUserId = (int) ($req['user_id'] ?? $req['userId'] ?? 0);
    $userId = vip_api_resolve_user_id($conn, $rawUserId);
    $slot = trim((string) ($req['slot'] ?? ''));
    if ($userId <= 0) {
        json_response('error', 'Valid user_id is required', null, 200);
    }
    if (!in_array($slot, svip_equipment_slots(), true)) {
        json_response('error', 'Unknown SVIP equipment slot', [
            'allowed_slots' => svip_equipment_slots(),
        ], 200);
    }
    if (!array_key_exists('equipped', $req)) {
        json_response('error', 'equipped is required and must be boolean', null, 200);
    }

    $validFlag = false;
    $equipped = svip_equipment_parse_flag($req['equipped'], $validFlag);
    if (!$validFlag) {
        json_response('error', 'equipped must be true or false', null, 200);
    }

    try {
        $activeSvip = svip_equipment_active_svip($conn, $userId);
        if (!$activeSvip) {
            json_response('error', 'User has no active SVIP', null, 200);
        }
        if ($slot === 'svip_mic' && (int) $activeSvip['svip_level'] < 4) {
            json_response('error', 'svip_mic is available only for SVIP levels 4-8', null, 200);
        }

        svip_equipment_initialize_defaults($conn, $userId, (int) $activeSvip['svip_level']);
        svip_equipment_set($conn, $userId, $slot, $equipped);
        vip_api_bust_user_cache($userId);
        svip_equipment_broadcast($conn, $userId, $slot, $equipped, $rawUserId);
        if (function_exists('backpack_equip_broadcast_after_save')) {
            $broadcastData = $req;
            $broadcastData['slot'] = $slot;
            $broadcastData['equipped'] = $equipped;
            backpack_equip_broadcast_after_save($conn, $userId, $broadcastData);
        }
    } catch (Throwable $e) {
        json_response('error', 'Unable to update SVIP equipment: ' . $e->getMessage(), null, 500);
    }

    json_response('success', 'SVIP equipment updated', [
        'user_id' => $rawUserId,
        'slot' => $slot,
        'equipped' => $equipped,
    ]);
}

if ($action === 'set_vip_equip') {
    $rawUserId = (int) ($req['user_id'] ?? $req['userId'] ?? 0);
    $userId = vip_api_resolve_user_id($conn, $rawUserId);
    $slot = trim((string) ($req['slot'] ?? ''));
    if ($userId <= 0) {
        json_response('error', 'Valid user_id is required', null, 200);
    }
    $canonicalSlot = vip_equipment_normalize_slot($slot);
    if (!in_array($canonicalSlot, vip_equipment_slots(), true)) {
        json_response('error', 'Unknown VIP equipment slot', [
            'allowed_slots' => vip_equipment_slots(),
        ], 200);
    }
    if (!array_key_exists('equipped', $req)) {
        json_response('error', 'equipped is required and must be boolean', null, 200);
    }

    $validFlag = false;
    $equipped = vip_equipment_parse_flag($req['equipped'], $validFlag);
    if (!$validFlag) {
        json_response('error', 'equipped must be true or false', null, 200);
    }

    try {
        vip_equipment_set($conn, $userId, $canonicalSlot, $equipped);
        vip_api_bust_user_cache($userId);
        if (function_exists('backpack_equip_broadcast_after_save')) {
            $broadcastData = $req;
            $broadcastData['slot'] = $canonicalSlot;
            $broadcastData['equipped'] = $equipped;
            backpack_equip_broadcast_after_save($conn, $userId, $broadcastData);
        }
    } catch (Throwable $e) {
        json_response('error', 'Unable to update VIP equipment: ' . $e->getMessage(), null, 500);
    }

    json_response('success', 'VIP equipment updated', [
        'user_id' => $rawUserId > 0 ? $rawUserId : $userId,
        'slot' => $canonicalSlot,
        'equipped' => $equipped,
    ]);
}

/**
 * Public VIP endpoint (Bearer only — no admin_id).
 * GET or POST: action=vip_catalog
 * - Without userId/user_id: returns active vip_levels only (storefront catalog).
 * - With userId or user_id: returns subscription only (same shape as vip_status); does not include vip_levels.
 */
if ($action === 'vip_catalog') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $originBase = ($host !== '') ? ($scheme . '://' . $host . '/') : '';

    $makeUrl = static function ($path) {
        return vip_api_make_url($path);
    };

    $catalogUserId = (int)($req['userId'] ?? $req['user_id'] ?? 0);

    if ($catalogUserId > 0) {
        $activeSvip = get_active_svip($conn, $catalogUserId);
        if ($activeSvip && (int)($activeSvip['svip_level'] ?? 0) > 0) {
            $conn->query('UPDATE user_vips SET is_active = 0 WHERE user_id = ' . (int)$catalogUserId);
            $conn->query('UPDATE users SET vip_level = 0 WHERE id = ' . (int)$catalogUserId);
        }
        $sub = get_active_vip($conn, $catalogUserId);
        if (!$sub) {
            sync_users_vip_level($conn, $catalogUserId);
            json_response('success', 'VIP subscription', [
                'subscription' => [
                    'user_id' => $catalogUserId,
                    'has_active_vip' => false,
                    'vip_level' => 0,
                ],
            ]);
        }
        $sub = vip_api_normalize_config_row($sub);
        $subEquipped = vip_equipment_get($conn, $catalogUserId);
        $subFeatures = [
            'profile_frame' => !empty($subEquipped['vip_frame']) ? $sub['profile_frame'] : null,
            'profile_card_style' => (!empty($subEquipped['vip_card']) && !empty($subEquipped['vip_profile_header'])) ? $sub['profile_card_style'] : null,
            'vehicle_effect' => (!empty($subEquipped['vip_entry']) && !empty($subEquipped['vip_ride'])) ? $sub['vehicle_effect'] : null,
            'chat_bubble' => !empty($subEquipped['vip_bubble']) ? $sub['chat_bubble'] : null,
            'vip_badge' => !empty($subEquipped['vip_badge']) ? $sub['vip_badge'] : null,
            'background' => $sub['background'] ?? null,
            'entry_effect' => (!empty($subEquipped['vip_entry']) && !empty($subEquipped['vip_ride'])) ? ($sub['entry_effect'] ?? null) : null,
            'frames' => !empty($subEquipped['vip_frame']) ? ($sub['frames'] ?? null) : null,
            'medals' => $sub['medals'] ?? null,
            'mic_outer_frame' => !empty($subEquipped['vip_mic']) ? ($sub['mic_outer_frame'] ?? null) : null,
            'profile_header' => (!empty($subEquipped['vip_card']) && !empty($subEquipped['vip_profile_header'])) ? ($sub['profile_header'] ?? null) : null,
            'tags' => $sub['tags'] ?? null,
        ];
        $subUrls = vip_api_feature_urls($sub);
        if (empty($subEquipped['vip_frame'])) {
            $subUrls['profile_frame_url'] = null;
            $subUrls['frames_url'] = null;
        }
        if (empty($subEquipped['vip_entry']) || empty($subEquipped['vip_ride'])) {
            $subUrls['vehicle_effect_url'] = null;
            $subUrls['entry_effect_url'] = null;
        }
        if (empty($subEquipped['vip_bubble'])) {
            $subUrls['chat_bubble_url'] = null;
        }
        if (empty($subEquipped['vip_badge'])) {
            $subUrls['vip_badge_url'] = null;
        }
        if (empty($subEquipped['vip_mic'])) {
            $subUrls['mic_outer_frame_url'] = null;
        }
        if (empty($subEquipped['vip_card']) || empty($subEquipped['vip_profile_header'])) {
            $subUrls['profile_card_style_url'] = null;
            $subUrls['profile_header_url'] = null;
        }

        json_response('success', 'VIP subscription', [
            'subscription' => [
                'user_id' => $catalogUserId,
                'has_active_vip' => true,
                'vip_level' => (int)$sub['vip_level'],
                'starts_at' => $sub['starts_at'],
                'expires_at' => $sub['expires_at'],
                'daily_coins' => (int)$sub['daily_coins'],
                'equipped' => $subEquipped,
                'vip_equipped' => $subEquipped,
                'features' => $subFeatures,
                'feature_urls' => $subUrls,
            ],
            'equipped' => $subEquipped,
            'vip_equipped' => $subEquipped,
        ]);
    }

    $rows = [];
    $q = $conn->query("SELECT * FROM vip_levels_config WHERE is_active = 1 ORDER BY vip_level ASC");
    while ($r = $q->fetch_assoc()) {
        $r = vip_api_normalize_config_row($r);
        $rows[] = [
            'vip_level' => (int)$r['vip_level'],
            'price' => (float)$r['price'],
            'daily_coins' => (int)$r['daily_coins'],
            'duration_days' => (int)$r['duration_days'],
            'profile_frame' => $r['profile_frame'],
            'profile_card_style' => $r['profile_card_style'],
            'vehicle_effect' => $r['vehicle_effect'],
            'chat_bubble' => $r['chat_bubble'],
            'vip_badge' => $r['vip_badge'],
            'background' => $r['background'] ?? null,
            'entry_effect' => $r['entry_effect'] ?? null,
            'frames' => $r['frames'] ?? null,
            'medals' => $r['medals'] ?? null,
            'mic_outer_frame' => $r['mic_outer_frame'] ?? null,
            'profile_header' => $r['profile_header'] ?? null,
            'tags' => $r['tags'] ?? null,
            'profile_frame_url' => $r['profile_frame_url'],
            'profile_card_style_url' => $r['profile_card_style_url'],
            'vehicle_effect_url' => $r['vehicle_effect_url'],
            'chat_bubble_url' => $r['chat_bubble_url'],
            'vip_badge_url' => $r['vip_badge_url'],
            'background_url' => $r['background_url'] ?? null,
            'entry_effect_url' => $r['entry_effect_url'] ?? null,
            'frames_url' => $r['frames_url'] ?? null,
            'medals_url' => $r['medals_url'] ?? null,
            'mic_outer_frame_url' => $r['mic_outer_frame_url'] ?? null,
            'profile_header_url' => $r['profile_header_url'] ?? null,
            'tags_url' => $r['tags_url'] ?? null,
        ];
    }

    json_response('success', 'VIP catalog', ['vip_levels' => $rows]);
}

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
    $userId = vip_api_resolve_user_id($conn, $rawUserId);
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
    $userId = vip_api_resolve_user_id($conn, $rawUserId);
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

        // Deduct only that level's points_required from the score ledger; leave remainder; do NOT deduct gold_coins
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
    vip_api_bust_user_cache($userId);

    json_response('success', "SVIP{$svipLevel} exchanged", [
        'svip_level' => $svipLevel,
        'score' => $newScore,
        'points_spent' => $pointsRequired,
    ]);
}

if ($action === 'buy_vip') {
    $userId = vip_api_resolve_user_id($conn, (int)($req['user_id'] ?? $req['userId'] ?? $req['unique_user_id'] ?? $req['uid'] ?? 0));
    $vipLevel = (int)($req['vip_level'] ?? $req['vipLevel'] ?? $req['level'] ?? 0);
    if ($userId <= 0 || $vipLevel < 1 || $vipLevel > 8) {
        json_response("error", "Valid user_id and vip_level(1-8) are required", null, 200);
    }

    // A user can hold VIP or SVIP, never both. Do not start VIP while SVIP is active.
    $activeSvip = get_active_svip($conn, $userId);
    if ($activeSvip && (int)($activeSvip['svip_level'] ?? 0) > 0) {
        json_response("error", "Cannot purchase VIP while SVIP is active", null, 200);
    }

    $cfg = get_vip_config($conn, $vipLevel);
    if (!$cfg) {
        json_response("error", "VIP level configuration not found");
    }
    if (isset($cfg['is_active']) && (int)$cfg['is_active'] === 0) {
        json_response("error", "This VIP level is not available for purchase", null, 200);
    }

    $userStmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
    $userStmt->bind_param("i", $userId);
    $userStmt->execute();
    if ($userStmt->get_result()->num_rows === 0) {
        $userStmt->close();
        json_response("error", "User not found");
    }
    $userStmt->close();

    $active = get_active_vip($conn, $userId);
    $startBase = ($active && (int)$active['vip_level'] === $vipLevel) ? $active['expires_at'] : date('Y-m-d H:i:s');
    $durationDays = (int)$cfg['duration_days'];
    $newExpiresAt = date('Y-m-d H:i:s', strtotime($startBase . " +{$durationDays} days"));
    $price = (float) ($cfg['price'] ?? 0);

    $conn->begin_transaction();
    try {
        vip_purchase_debit_gold($conn, $userId, $price, 'VIP');
        upsert_user_vip($conn, $userId, $vipLevel, $newExpiresAt, 0, 'buy_vip');
        $conn->commit();
    } catch (VipWalletException $e) {
        $conn->rollback();
        json_response('error', $e->getMessage(), $e->payload ?: null, 200);
    } catch (Throwable $e) {
        $conn->rollback();
        json_response('error', 'VIP update failed: ' . $e->getMessage(), null, 200);
    }
    vip_purchase_bust_gold_cache($userId);
    vip_api_bust_user_cache($userId);
    $status = vip_api_normalize_config_row(get_active_vip($conn, $userId) ?: ['vip_level' => $vipLevel]);
    json_response("success", "VIP purchased successfully", [
        "user_id" => $userId,
        "vip_level" => $vipLevel,
        "gold_coins" => (float) vip_purchase_gold_string($conn, $userId),
        "price" => (float)$cfg['price'],
        "daily_coins" => (int)$cfg['daily_coins'],
        "expires_at" => $status['expires_at'] ?? $newExpiresAt,
        "features" => [
            "profile_frame" => $status['profile_frame'] ?? null,
            "profile_card_style" => $status['profile_card_style'] ?? null,
            "vehicle_effect" => $status['vehicle_effect'] ?? null,
            "chat_bubble" => $status['chat_bubble'] ?? null,
            "vip_badge" => $status['vip_badge'] ?? null,
            "background" => $status['background'] ?? null,
            "entry_effect" => $status['entry_effect'] ?? null,
            "frames" => $status['frames'] ?? null,
            "medals" => !empty($vipEquipped['vip_badge']) ? ($status['medals'] ?? null) : null,
            "mic_outer_frame" => $status['mic_outer_frame'] ?? null,
            "profile_header" => $status['profile_header'] ?? null,
            "tags" => $status['tags'] ?? null
        ],
        "feature_urls" => vip_api_feature_urls($status),
    ]);
}

if ($action === 'vip_status') {
    $userId = vip_api_resolve_user_id($conn, (int)($req['user_id'] ?? $req['userId'] ?? 0));
    if ($userId <= 0) {
        json_response("error", "Valid user_id is required");
    }

    // Equipment and expiry are live state; do not serve a cached subscription.
    cosmetic_expiry_apply_user($conn, $userId);
    $activeSvip = get_active_svip($conn, $userId);
    if ($activeSvip && (int)($activeSvip['svip_level'] ?? 0) > 0) {
        $conn->query('UPDATE user_vips SET is_active = 0 WHERE user_id = ' . (int)$userId);
        $conn->query('UPDATE users SET vip_level = 0 WHERE id = ' . (int)$userId);
    }

    $status = get_active_vip($conn, $userId);
    $vipEquipped = vip_equipment_get($conn, $userId);
    if (!$status) {
        sync_users_vip_level($conn, $userId);
        $payload = [
            "status" => "success",
            "message" => "No active VIP",
            "data" => [
                "user_id" => $userId,
                "has_active_vip" => false,
                "vip_level" => 0,
                "equipped" => $vipEquipped,
                "vip_equipped" => $vipEquipped,
                "subscription" => [
                    "user_id" => $userId,
                    "has_active_vip" => false,
                    "vip_level" => 0,
                    "equipped" => $vipEquipped,
                    "vip_equipped" => $vipEquipped,
                ],
            ],
        ];
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $status = vip_api_normalize_config_row($status);
    // Keep users.vip_level denormalized column aligned with user_vips.
    sync_users_vip_level($conn, $userId);
    $features = [
        "profile_frame" => !empty($vipEquipped['vip_frame']) ? $status['profile_frame'] : null,
        "profile_card_style" => (!empty($vipEquipped['vip_card']) && !empty($vipEquipped['vip_profile_header'])) ? $status['profile_card_style'] : null,
        "vehicle_effect" => (!empty($vipEquipped['vip_entry']) && !empty($vipEquipped['vip_ride'])) ? $status['vehicle_effect'] : null,
        "chat_bubble" => !empty($vipEquipped['vip_bubble']) ? $status['chat_bubble'] : null,
        "vip_badge" => !empty($vipEquipped['vip_badge']) ? $status['vip_badge'] : null,
        "background" => $status['background'] ?? null,
        "entry_effect" => (!empty($vipEquipped['vip_entry']) && !empty($vipEquipped['vip_ride'])) ? ($status['entry_effect'] ?? null) : null,
        "frames" => !empty($vipEquipped['vip_frame']) ? ($status['frames'] ?? null) : null,
        "medals" => !empty($vipEquipped['vip_badge']) ? ($status['medals'] ?? null) : null,
        "mic_outer_frame" => !empty($vipEquipped['vip_mic']) ? ($status['mic_outer_frame'] ?? null) : null,
        "profile_header" => (!empty($vipEquipped['vip_card']) && !empty($vipEquipped['vip_profile_header'])) ? ($status['profile_header'] ?? null) : null,
        "tags" => $status['tags'] ?? null,
    ];
    $featureUrls = vip_api_feature_urls($status);
    if (empty($vipEquipped['vip_frame'])) {
        $featureUrls['profile_frame_url'] = null;
        $featureUrls['frames_url'] = null;
    }
    if (empty($vipEquipped['vip_entry']) || empty($vipEquipped['vip_ride'])) {
        $featureUrls['vehicle_effect_url'] = null;
        $featureUrls['entry_effect_url'] = null;
    }
    if (empty($vipEquipped['vip_bubble'])) {
        $featureUrls['chat_bubble_url'] = null;
    }
    if (empty($vipEquipped['vip_badge'])) {
        $featureUrls['vip_badge_url'] = null;
        $featureUrls['medals_url'] = null;
    }
    if (empty($vipEquipped['vip_mic'])) {
        $featureUrls['mic_outer_frame_url'] = null;
    }
    if (empty($vipEquipped['vip_card']) || empty($vipEquipped['vip_profile_header'])) {
        $featureUrls['profile_card_style_url'] = null;
        $featureUrls['profile_header_url'] = null;
    }
    $subscription = [
        "user_id" => $userId,
        "has_active_vip" => true,
        "vip_level" => (int)$status['vip_level'],
        "starts_at" => $status['starts_at'],
        "expires_at" => $status['expires_at'],
        "daily_coins" => (int)$status['daily_coins'],
        "equipped" => $vipEquipped,
        "vip_equipped" => $vipEquipped,
        "features" => $features,
        "feature_urls" => $featureUrls,
    ];
    $payload = [
        "status" => "success",
        "message" => "VIP status fetched",
        "data" => array_merge($subscription, [
            "equipped" => $vipEquipped,
            "vip_equipped" => $vipEquipped,
            "subscription" => $subscription,
        ]),
    ];
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'daily_reward') {
    $userId = vip_api_resolve_user_id($conn, (int)($req['user_id'] ?? $req['userId'] ?? 0));
    if ($userId <= 0) {
        json_response("error", "Valid user_id is required");
    }

    // Owner-only: cannot claim another user's VIP daily coins via body user_id.
    require_once __DIR__ . '/wallet_auth_helper.php';
    wallet_require_user_owner($conn, $userId, $req);

    $vip = get_active_vip($conn, $userId);
    if (!$vip) {
        sync_users_vip_level($conn, $userId);
        json_response("error", "No active VIP found for daily reward", null, 400);
    }

    $today = date('Y-m-d');
    $check = $conn->prepare("SELECT id, coins_granted FROM vip_daily_rewards WHERE user_id = ? AND reward_date = ?");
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
    if ($coins <= 0) {
        json_response("error", "No daily coins configured for this VIP level", null, 400);
    }

    $vipLevel = (int)$vip['vip_level'];
    $coinsF = (float)$coins;
    $senderId = 0; // system / VIP daily (not anonymous blank — type identifies source)
    $txType = 'vip_daily_coins';
    $txDesc = 'VIP daily coins (level ' . $vipLevel . ')';

    $conn->begin_transaction();
    try {
        $insReward = $conn->prepare("INSERT INTO vip_daily_rewards (user_id, vip_level, reward_date, coins_granted) VALUES (?, ?, ?, ?)");
        if (!$insReward) {
            throw new Exception('Failed to prepare reward insert');
        }
        $insReward->bind_param("iisi", $userId, $vipLevel, $today, $coins);
        if (!$insReward->execute()) {
            throw new Exception('Failed to record daily reward');
        }
        $insReward->close();

        // Mine wallet (canonical) + users.gold_coins sync — same pattern as rest of app.
        $ens = $conn->prepare(
            'INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
             VALUES (?, ?, 0, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
               gold_coins = gold_coins + VALUES(gold_coins),
               updated_at = NOW()'
        );
        if (!$ens) {
            throw new Exception('Failed to prepare wallet credit');
        }
        $ens->bind_param('id', $userId, $coinsF);
        if (!$ens->execute()) {
            throw new Exception('Failed to credit gold wallet');
        }
        $ens->close();

        $syncUsers = $conn->prepare('UPDATE users SET gold_coins = COALESCE(gold_coins,0) + ?, available_coins = COALESCE(available_coins,0) + ? WHERE id = ?');
        if (!$syncUsers) {
            throw new Exception('Failed to prepare users sync');
        }
        $syncUsers->bind_param('ddi', $coinsF, $coinsF, $userId);
        if (!$syncUsers->execute()) {
            throw new Exception('Failed to sync users gold');
        }
        $syncUsers->close();

        $tx = $conn->prepare(
            'INSERT INTO coin_transactions
             (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
             VALUES (?, ?, ?, 0, ?, ?)'
        );
        if (!$tx) {
            throw new Exception('Failed to prepare transaction log');
        }
        $tx->bind_param('iidss', $senderId, $userId, $coinsF, $txType, $txDesc);
        if (!$tx->execute()) {
            throw new Exception('Failed to log wallet transaction');
        }
        $tx->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        json_response('error', 'Daily reward failed: ' . $e->getMessage(), null, 500);
    }

    // Same response shape as before (structure unchanged).
    json_response("success", "Daily reward granted", [
        "user_id" => $userId,
        "vip_level" => $vipLevel,
        "reward_date" => $today,
        "coins_granted" => $coins
    ]);
}

/*
 * Backward-compatible actions for current admin VIP UI
 * (admin/src/pages/profile/vip.php) while still using new VIP tables.
 */
if ($action === 'get_all_vip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $rows = [];
    $q = $conn->query("SELECT * FROM vip_levels_config ORDER BY vip_level ASC");
    while ($r = $q->fetch_assoc()) {
        $r = vip_api_normalize_config_row($r);
        $level = (int)$r['vip_level'];
        $rows[] = [
            "id" => $level,
            "item_name" => "VIP " . $level,
            "category" => "vip_level",
            "price" => (float)$r['price'],
            "duration_days" => (int)$r['duration_days'],
            "status" => "active",
            "created_at" => $r['updated_at'],
            "description" => "VIP Level {$level}",
            "vip_identity" => $r['vip_badge'],
            "exclusive_headwear" => $r['profile_frame'],
            "exclusive_ride" => $r['vehicle_effect'],
            "mic_sound" => "",
            "bubble_effect" => $r['chat_bubble'],
            "image_url" => "",
            "svga_url" => ""
        ];
    }

    json_response("success", "VIP items retrieved successfully", [
        "total_items" => count($rows),
        "vip_items" => $rows
    ]);
}

if ($action === 'get_vip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    $vipItemId = (int)($req['vip_item_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    if ($vipItemId < 1 || $vipItemId > 8) {
        json_response("error", "VIP item not found");
    }

    $cfg = get_vip_config($conn, $vipItemId);
    if (!$cfg) {
        json_response("error", "VIP item not found");
    }
    $cfg = vip_api_normalize_config_row($cfg);

    json_response("success", "VIP item retrieved successfully", [
        "id" => (int)$cfg['vip_level'],
        "item_name" => "VIP " . (int)$cfg['vip_level'],
        "category" => "vip_level",
        "price" => (float)$cfg['price'],
        "duration_days" => (int)$cfg['duration_days'],
        "status" => "active",
        "created_at" => $cfg['updated_at'],
        "description" => "VIP Level " . (int)$cfg['vip_level'],
        "vip_identity" => $cfg['vip_badge'],
        "exclusive_headwear" => $cfg['profile_frame'],
        "exclusive_ride" => $cfg['vehicle_effect'],
        "mic_sound" => "",
        "bubble_effect" => $cfg['chat_bubble'],
        "image_url" => "",
        "svga_url" => ""
    ]);
}

if ($action === 'update_vip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    $vipItemId = (int)($req['vip_item_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    if ($vipItemId < 1 || $vipItemId > 8) {
        json_response("error", "Valid vip_item_id (1-8) is required");
    }

    $price = vip_parse_amount($req['price'] ?? 0);
    if ($price < 0) {
        $price = 0.00;
    }
    $priceStr = number_format($price, 2, '.', '');
    $durationDays = isset($req['duration_days']) ? (int)$req['duration_days'] : 30;
    if ($durationDays <= 0) {
        $durationDays = 30;
    }

    $current = get_vip_config($conn, $vipItemId);
    if (!$current) {
        json_response("error", "VIP level config not found");
    }

    $profileFrame = trim((string)($req['exclusive_headwear'] ?? ($current['profile_frame'] ?? '')));
    $profileCardStyle = trim((string)($req['profile_card_style'] ?? ($current['profile_card_style'] ?? '')));
    $vehicleEffect = trim((string)($req['exclusive_ride'] ?? ($current['vehicle_effect'] ?? '')));
    $chatBubble = trim((string)($req['bubble_effect'] ?? ($current['chat_bubble'] ?? '')));
    $vipBadge = trim((string)($req['vip_identity'] ?? ($current['vip_badge'] ?? '')));
    $dailyCoins = isset($req['daily_coins']) ? (int)$req['daily_coins'] : null;

    $profileFrame = vip_api_sanitize_stored_media($profileFrame, $vipItemId, 'profile_frame');
    $profileCardStyle = vip_api_sanitize_stored_media($profileCardStyle, $vipItemId, 'profile_card_style');
    $vehicleEffect = vip_api_sanitize_stored_media($vehicleEffect, $vipItemId, 'vehicle_effect');
    $chatBubble = vip_api_sanitize_stored_media($chatBubble, $vipItemId, 'chat_bubble');
    $vipBadge = vip_api_sanitize_stored_media($vipBadge, $vipItemId, 'vip_badge');

    if ($dailyCoins === null) {
        $dailyCoins = (int)$current['daily_coins'];
    }

    $stmt = $conn->prepare("
        UPDATE vip_levels_config
        SET price = ?, daily_coins = ?, duration_days = ?, profile_frame = ?, profile_card_style = ?, vehicle_effect = ?, chat_bubble = ?, vip_badge = ?
        WHERE vip_level = ?
    ");
    $stmt->bind_param(
        "siisssssi",
        $priceStr,
        $dailyCoins,
        $durationDays,
        $profileFrame,
        $profileCardStyle,
        $vehicleEffect,
        $chatBubble,
        $vipBadge,
        $vipItemId
    );
    if (!$stmt->execute()) {
        json_response('error', 'VIP item update failed: ' . $stmt->error, null, 500);
    }
    $stmt->close();
    $cfg = vip_api_normalize_config_row(get_vip_config($conn, $vipItemId) ?: ['vip_level' => $vipItemId]);
    json_response("success", "VIP item updated successfully", [
        "id" => (int)$cfg['vip_level'],
        "item_name" => "VIP " . (int)$cfg['vip_level'],
        "category" => "vip_level",
        "price" => (float)$cfg['price'],
        "duration_days" => (int)$cfg['duration_days'],
        "status" => "active",
        "created_at" => $cfg['updated_at'],
        "description" => "VIP Level " . (int)$cfg['vip_level'],
        "vip_identity" => $cfg['vip_badge'],
        "exclusive_headwear" => $cfg['profile_frame'],
        "exclusive_ride" => $cfg['vehicle_effect'],
        "mic_sound" => "",
        "bubble_effect" => $cfg['chat_bubble'],
        "image_url" => "",
        "svga_url" => ""
    ]);
}

if ($action === 'create_vip') {
    json_response("error", "VIP1-VIP8 are fixed levels. Use update_vip to configure them.", null, 400);
}

if ($action === 'delete_vip') {
    json_response("error", "VIP levels cannot be deleted. Use update_vip to change values.", null, 400);
}

if ($action === 'assign_vip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    $userId = (int)($req['user_id'] ?? 0);
    $vipItemId = (int)($req['vip_item_id'] ?? 0);
    $notes = trim((string)($req['notes'] ?? 'Assigned from VIP admin UI'));
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    if ($userId <= 0 || $vipItemId < 1 || $vipItemId > 8) {
        json_response("error", "Valid user_id and vip_item_id(1-8) are required");
    }

    $cfg = get_vip_config($conn, $vipItemId);
    if (!$cfg) {
        json_response("error", "VIP level config not found");
    }
    if (isset($cfg['is_active']) && (int)$cfg['is_active'] === 0) {
        json_response("error", "This VIP level is inactive and cannot be assigned", null, 400);
    }

    $durationDays = (int)$cfg['duration_days'];
    $newExpiresAt = date('Y-m-d H:i:s', strtotime("+{$durationDays} days"));
    try {
        upsert_user_vip($conn, $userId, $vipItemId, $newExpiresAt, $adminId, $notes);
    } catch (Throwable $e) {
        json_response('error', 'VIP assign failed: ' . $e->getMessage(), null, 500);
    }

    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        if (function_exists('admin_notify_vip_granted')) {
            admin_notify_vip_granted($conn, $userId, $vipItemId, $durationDays, $newExpiresAt, $adminId, $notes);
        }
    } catch (Throwable $notifErr) {
        error_log('assign_vip notification error: ' . $notifErr->getMessage());
    }

    json_response("success", "VIP assigned to user successfully", [
        "assignment_id" => $userId,
        "user_id" => $userId,
        "vip_item_id" => $vipItemId,
        "vip_name" => "VIP " . $vipItemId,
        "assigned_by" => $adminId,
        "assigned_at" => date('Y-m-d H:i:s'),
        "expires_at" => $newExpiresAt,
        "duration_days" => $durationDays
    ]);
}

if ($action === 'get_user_vips') {
    $adminId = (int)($req['admin_id'] ?? 0);
    $userId = (int)($req['user_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }
    if ($userId <= 0) {
        json_response("error", "Valid user_id is required");
    }

    $stmt = $conn->prepare("
        SELECT uv.*, vc.profile_frame, vc.vehicle_effect, vc.chat_bubble, vc.vip_badge
        FROM user_vips uv
        LEFT JOIN vip_levels_config vc ON vc.vip_level = uv.vip_level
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
            "vip_item_id" => (int)$r['vip_level'],
            "item_name" => "VIP " . (int)$r['vip_level'],
            "category" => "vip_level",
            "image_url" => "",
            "duration_days" => 30,
            "assigned_at" => $r['created_at'],
            "expires_at" => $r['expires_at'],
            "assignment_status" => $status
        ];
    }
    $stmt->close();

    json_response("success", "User VIPs retrieved successfully", [
        "user_id" => $userId,
        "total_vips" => count($items),
        "vip_assignments" => $items
    ]);
}

if ($action === 'admin_get_vip_levels') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $rows = [];
    $q = $conn->query("SELECT * FROM vip_levels_config ORDER BY vip_level ASC");
    while ($r = $q->fetch_assoc()) {
        $rows[] = vip_api_normalize_config_row($r);
    }
    json_response("success", "VIP levels fetched", ["vip_levels" => $rows]);
}

if ($action === 'admin_set_vip_level') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $vipLevel = (int)($req['vip_level'] ?? 0);
    $price = vip_parse_amount($req['price'] ?? '');
    $dailyRaw = vip_parse_amount($req['daily_coins'] ?? '');
    $dailyCoins = ($dailyRaw < 0) ? -1 : (int) round($dailyRaw);
    $durationDays = isset($req['duration_days']) ? (int)$req['duration_days'] : 30;

    if ($vipLevel < 1 || $vipLevel > 8 || $price < 0 || $dailyCoins < 0 || $durationDays <= 0) {
        json_response("error", "Invalid vip level config input");
    }
    vip_ensure_wide_price_column($conn);
    $priceStr = number_format($price, 2, '.', '');

    $currentCfg = get_vip_config($conn, $vipLevel) ?: [];
    $profileFrame = trim((string)($req['profile_frame'] ?? ($currentCfg['profile_frame'] ?? '')));
    $profileCardStyle = trim((string)($req['profile_card_style'] ?? ($currentCfg['profile_card_style'] ?? '')));
    $vehicleEffect = trim((string)($req['vehicle_effect'] ?? ($currentCfg['vehicle_effect'] ?? '')));
    $chatBubble = trim((string)($req['chat_bubble'] ?? ($currentCfg['chat_bubble'] ?? '')));
    $vipBadge = trim((string)($req['vip_badge'] ?? ($currentCfg['vip_badge'] ?? '')));

    $background = trim((string)($req['background'] ?? ($currentCfg['background'] ?? "")));
    $entryEffect = trim((string)($req['entry_effect'] ?? ($currentCfg['entry_effect'] ?? "")));
    $frames = trim((string)($req['frames'] ?? ($currentCfg['frames'] ?? "")));
    $medals = trim((string)($req['medals'] ?? ($currentCfg['medals'] ?? "")));
    $micOuterFrame = trim((string)($req['mic_outer_frame'] ?? ($currentCfg['mic_outer_frame'] ?? "")));
    $profileHeader = trim((string)($req['profile_header'] ?? ($currentCfg['profile_header'] ?? "")));
    $tags = trim((string)($req['tags'] ?? ($currentCfg['tags'] ?? "")));

    $uploadedProfileFrame = upload_vip_feature_file('profile_frame_file', $vipLevel, 'profile_frame');
    $uploadedProfileCard = upload_vip_feature_file('profile_card_style_file', $vipLevel, 'profile_card_style');
    $uploadedVehicle = upload_vip_feature_file('vehicle_effect_file', $vipLevel, 'vehicle_effect');
    $uploadedBubble = upload_vip_feature_file('chat_bubble_file', $vipLevel, 'chat_bubble');
    $uploadedBadge = upload_vip_feature_file('vip_badge_file', $vipLevel, 'vip_badge');

    $uploadedBackground = upload_vip_feature_file('background_file', $vipLevel, 'background');
    $uploadedEntryEffect = upload_vip_feature_file('entry_effect_file', $vipLevel, 'entry_effect');
    $uploadedFrames = upload_vip_feature_file('frames_file', $vipLevel, 'frames');
    $uploadedMedals = upload_vip_feature_file('medals_file', $vipLevel, 'medals');
    $uploadedMicOuterFrame = upload_vip_feature_file('mic_outer_frame_file', $vipLevel, 'mic_outer_frame');
    $uploadedProfileHeader = upload_vip_feature_file('profile_header_file', $vipLevel, 'profile_header');
    $uploadedTags = upload_vip_feature_file('tags_file', $vipLevel, 'tags');

    if ($uploadedProfileFrame) $profileFrame = $uploadedProfileFrame;
    if ($uploadedProfileCard) $profileCardStyle = $uploadedProfileCard;
    if ($uploadedVehicle) $vehicleEffect = $uploadedVehicle;
    if ($uploadedBubble) $chatBubble = $uploadedBubble;
    if ($uploadedBadge) $vipBadge = $uploadedBadge;

    if ($uploadedBackground) {
        $background = $uploadedBackground;
        $profileCardStyle = $uploadedBackground;
    }
    if ($uploadedEntryEffect) {
        $entryEffect = $uploadedEntryEffect;
        $vehicleEffect = $uploadedEntryEffect;
    }
    if ($uploadedFrames) {
        $frames = $uploadedFrames;
        $profileFrame = $uploadedFrames;
    }
    if ($uploadedMedals) {
        $medals = $uploadedMedals;
        $vipBadge = $uploadedMedals;
    }
    if ($uploadedMicOuterFrame) $micOuterFrame = $uploadedMicOuterFrame;
    if ($uploadedProfileHeader) $profileHeader = $uploadedProfileHeader;
    if ($uploadedTags) $tags = $uploadedTags;

    $profileFrame = vip_api_sanitize_stored_media($profileFrame, $vipLevel, 'profile_frame');
    $profileCardStyle = vip_api_sanitize_stored_media($profileCardStyle, $vipLevel, 'profile_card_style');
    $vehicleEffect = vip_api_sanitize_stored_media($vehicleEffect, $vipLevel, 'vehicle_effect');
    $chatBubble = vip_api_sanitize_stored_media($chatBubble, $vipLevel, 'chat_bubble');
    $vipBadge = vip_api_sanitize_stored_media($vipBadge, $vipLevel, 'vip_badge');
    $background = vip_api_sanitize_stored_media($background, $vipLevel, 'background');
    $entryEffect = vip_api_sanitize_stored_media($entryEffect, $vipLevel, 'entry_effect');
    $frames = vip_api_sanitize_stored_media($frames, $vipLevel, 'frames');
    $medals = vip_api_sanitize_stored_media($medals, $vipLevel, 'medals');
    $micOuterFrame = vip_api_sanitize_stored_media($micOuterFrame, $vipLevel, 'mic_outer_frame');
    $profileHeader = vip_api_sanitize_stored_media($profileHeader, $vipLevel, 'profile_header');
    $tags = vip_api_sanitize_stored_media($tags, $vipLevel, 'tags');

    $isActive = 1;
    if (array_key_exists('is_active', $req)) {
        $raw = $req['is_active'];
        $isActive = ($raw === 1 || $raw === '1' || $raw === true || $raw === 'true') ? 1 : 0;
    } elseif ($currentCfg !== null && isset($currentCfg['is_active'])) {
        $isActive = (int)$currentCfg['is_active'] ? 1 : 0;
    }

    $stmt = $conn->prepare("
        INSERT INTO vip_levels_config
            (vip_level, price, daily_coins, duration_days, profile_frame, profile_card_style, vehicle_effect, chat_bubble, vip_badge, background, entry_effect, frames, medals, mic_outer_frame, profile_header, tags, is_active)
        VALUES
            (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            price = VALUES(price),
            daily_coins = VALUES(daily_coins),
            duration_days = VALUES(duration_days),
            profile_frame = VALUES(profile_frame),
            profile_card_style = VALUES(profile_card_style),
            vehicle_effect = VALUES(vehicle_effect),
            chat_bubble = VALUES(chat_bubble),
            vip_badge = VALUES(vip_badge),
            background = VALUES(background),
            entry_effect = VALUES(entry_effect),
            frames = VALUES(frames),
            medals = VALUES(medals),
            mic_outer_frame = VALUES(mic_outer_frame),
            profile_header = VALUES(profile_header),
            tags = VALUES(tags),
            is_active = VALUES(is_active)
    ");
    $stmt->bind_param(
        "isiissssssssssssi",
        $vipLevel,
        $priceStr,
        $dailyCoins,
        $durationDays,
        $profileFrame,
        $profileCardStyle,
        $vehicleEffect,
        $chatBubble,
        $vipBadge,
        $background,
        $entryEffect,
        $frames,
        $medals,
        $micOuterFrame,
        $profileHeader,
        $tags,
        $isActive
    );
    if (!$stmt->execute()) {
        json_response('error', 'VIP price save failed: ' . $stmt->error, null, 500);
    }
    $stmt->close();

    $cfg = vip_api_normalize_config_row(get_vip_config($conn, $vipLevel) ?: ['vip_level' => $vipLevel]);
    json_response("success", "VIP level updated. Price: " . $priceStr, $cfg);
}

if ($action === 'send_vip' || $action === 'admin_send_free_vip') {
    require_once __DIR__ . '/flutter_staff_helper.php';
    if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
        require_once __DIR__ . '/unique_id_history_helpers.php';
    }
    $adminId = (int)($req['admin_id'] ?? $req['actor_user_id'] ?? $req['sent_by_admin_id'] ?? 0);
    $flutterOk = false;
    $userId = 0;
    $isPanelGrant = ($action === 'admin_send_free_vip');

    if ($isPanelGrant) {
        // Admin panel Send Free VIP: admin_id is admins.id, not Flutter staff users.id.
        if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
            json_response("error", "Admin access required", null, 403);
        }
    } elseif (flutter_staff_bearer_ok() && $adminId > 0) {
        $allowed = ['manager', 'assistant_manager'];
        $actor = flutter_staff_require_actor(
            $conn,
            ['actor_user_id' => $adminId, 'admin_id' => $adminId],
            $allowed,
            ''
        );
        if (!in_array($actor['staff_key'], ['manager', 'assistant_manager'], true)) {
            json_response("error", "Manager or Assistant Manager role required for send_vip", null, 403);
        }
        $adminId = (int) $actor['user']['id'];
        $flutterOk = true;
        $targetCheck = $req['target_user_id'] ?? $req['user_id'] ?? 0;
        // Same resolved id for country check + VIP grant (prefer display unique).
        $userId = flutter_staff_require_target_country($conn, $actor['country'], $targetCheck, true);
    } elseif ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    if (!$flutterOk) {
        $userIdRaw = $req['target_user_id'] ?? $req['user_id'] ?? 0;
        $userId = function_exists('unique_id_resolve_user_id')
            ? unique_id_resolve_user_id($conn, $userIdRaw)
            : (int) $userIdRaw;
    }
    $vipLevel = (int)($req['vip_level'] ?? 0);
    $durationDays = (int)($req['duration_days'] ?? $req['days'] ?? 30);
    $note = trim((string)($req['note'] ?? 'Free VIP by admin'));

    if ($userId <= 0 || $vipLevel < 1 || $vipLevel > 8 || $durationDays <= 0) {
        json_response("error", "Invalid user_id/vip_level/duration_days");
    }

    $cfg = get_vip_config($conn, $vipLevel);
    if (!$cfg) {
        json_response("error", "VIP level config not found");
    }
    if (isset($cfg['is_active']) && (int)$cfg['is_active'] === 0) {
        json_response("error", "This VIP level is inactive and cannot be granted", null, 400);
    }

    $newExpiresAt = date('Y-m-d H:i:s', strtotime("+" . $durationDays . " days"));
    try {
        upsert_user_vip($conn, $userId, $vipLevel, $newExpiresAt, $adminId, $note);
    } catch (Throwable $e) {
        json_response('error', 'VIP grant failed: ' . $e->getMessage(), null, 500);
    }

    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        if (function_exists('admin_notify_vip_granted')) {
            admin_notify_vip_granted($conn, $userId, $vipLevel, $durationDays, $newExpiresAt, $adminId, $note);
        }
    } catch (Throwable $notifErr) {
        error_log('send_vip notification error: ' . $notifErr->getMessage());
    }

    json_response("success", "Free VIP granted", [
        "user_id" => $userId,
        "vip_level" => $vipLevel,
        "expires_at" => $newExpiresAt,
        "granted_by_admin" => $adminId,
        "flutter_actor" => $flutterOk,
    ]);
}

if ($action === 'admin_extend_remove_vip') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $userId = (int)($req['user_id'] ?? 0);
    $op = trim((string)($req['operation'] ?? ''));
    if ($userId <= 0 || !in_array($op, ['extend', 'remove'], true)) {
        json_response("error", "Valid user_id and operation(extend/remove) required");
    }

    $active = get_active_vip($conn, $userId);
    if (!$active) {
        sync_users_vip_level($conn, $userId);
        json_response("error", "No active VIP found");
    }

    if ($op === 'remove') {
        $st = $conn->prepare("UPDATE user_vips SET is_active = 0, expires_at = NOW() WHERE id = ?");
        $st->bind_param("i", $active['id']);
        $st->execute();
        $st->close();
        sync_users_vip_level($conn, $userId);
        vip_api_bust_user_cache($userId);

        try {
            require_once __DIR__ . '/admin_notification_helper.php';
            if (function_exists('admin_notify_vip_removed')) {
                admin_notify_vip_removed($conn, $userId, $adminId);
            }
        } catch (Throwable $notifErr) {
            error_log('admin_extend_remove_vip remove notification error: ' . $notifErr->getMessage());
        }

        json_response("success", "VIP removed", ["user_id" => $userId]);
    }

    $extraDays = (int)($req['extra_days'] ?? 0);
    if ($extraDays <= 0) {
        json_response("error", "extra_days must be > 0 for extend");
    }
    $newExpiresAt = date('Y-m-d H:i:s', strtotime($active['expires_at'] . " +{$extraDays} days"));
    $st = $conn->prepare("UPDATE user_vips SET expires_at = ? WHERE id = ?");
    $st->bind_param("si", $newExpiresAt, $active['id']);
    $st->execute();
    $st->close();
    sync_users_vip_level($conn, $userId);
    vip_api_bust_user_cache($userId);

    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        if (function_exists('admin_notify_vip_granted')) {
            admin_notify_vip_granted($conn, $userId, (int)$active['vip_level'], $extraDays, $newExpiresAt, $adminId, 'VIP extended');
        }
    } catch (Throwable $notifErr) {
        error_log('admin_extend_remove_vip extend notification error: ' . $notifErr->getMessage());
    }

    json_response("success", "VIP extended", [
        "user_id" => $userId,
        "vip_level" => (int)$active['vip_level'],
        "extra_days" => $extraDays,
        "expires_at" => $newExpiresAt
    ]);
}

if ($action === 'admin_upload_vip_media') {
    $adminId = (int)($req['admin_id'] ?? 0);
    if ($adminId <= 0 || !verify_admin($conn, $adminId)) {
        json_response("error", "Admin access required", null, 403);
    }

    $vipLevel = (int)($req['vip_level'] ?? 0);
    $mediaType = trim((string)($req['media_type'] ?? ''));
    $title = trim((string)($req['title'] ?? ''));
    if ($vipLevel < 1 || $vipLevel > 8 || !in_array($mediaType, ['svga', 'mp4'], true)) {
        json_response("error", "Invalid vip_level or media_type");
    }

    if (!isset($_FILES['media_file']) || $_FILES['media_file']['error'] !== UPLOAD_ERR_OK) {
        json_response("error", "media_file upload is required");
    }

    $ext = strtolower(pathinfo($_FILES['media_file']['name'], PATHINFO_EXTENSION));
    if (($mediaType === 'svga' && $ext !== 'svga') || ($mediaType === 'mp4' && $ext !== 'mp4')) {
        json_response("error", "Uploaded file extension does not match media_type");
    }

    $dir = "uploads/vip_media/{$mediaType}/";
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $safeName = 'vip' . $vipLevel . '_' . time() . '_' . uniqid() . '.' . $ext;
    $path = $dir . $safeName;
    if (!move_uploaded_file($_FILES['media_file']['tmp_name'], $path)) {
        json_response("error", "Failed to store media file", null, 500);
    }

    $ins = $conn->prepare("
        INSERT INTO vip_media_assets (vip_level, media_type, media_url, title, created_by_admin)
        VALUES (?, ?, ?, ?, ?)
    ");
    $ins->bind_param("isssi", $vipLevel, $mediaType, $path, $title, $adminId);
    $ins->execute();
    $assetId = $ins->insert_id;
    $ins->close();

    json_response("success", "VIP media uploaded", [
        "id" => $assetId,
        "vip_level" => $vipLevel,
        "media_type" => $mediaType,
        "media_url" => $path,
        "title" => $title
    ]);
}

if ($action === 'vip_media') {
    $vipLevel = (int)($req['vip_level'] ?? 0);
    if ($vipLevel < 1 || $vipLevel > 8) {
        json_response("error", "Valid vip_level(1-8) is required");
    }
    $mediaType = trim((string)($req['media_type'] ?? ''));

    if ($mediaType !== '' && !in_array($mediaType, ['svga', 'mp4'], true)) {
        json_response("error", "media_type must be svga or mp4");
    }

    if ($mediaType === '') {
        $st = $conn->prepare("SELECT id, vip_level, media_type, media_url, title FROM vip_media_assets WHERE vip_level = ? AND is_active = 1 ORDER BY id DESC");
        $st->bind_param("i", $vipLevel);
    } else {
        $st = $conn->prepare("SELECT id, vip_level, media_type, media_url, title FROM vip_media_assets WHERE vip_level = ? AND media_type = ? AND is_active = 1 ORDER BY id DESC");
        $st->bind_param("is", $vipLevel, $mediaType);
    }
    $st->execute();
    $res = $st->get_result();
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }
    $st->close();

    json_response("success", "VIP media fetched", ["assets" => $rows]);
}

if ($action === 'admin_vip_user_report') {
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
        SELECT uv.user_id, u.name, u.email, uv.vip_level, uv.starts_at, uv.expires_at, uv.granted_by_admin, uv.grant_note
        FROM user_vips uv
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

    json_response("success", "VIP user report fetched", [
        "count" => count($rows),
        "items" => $rows
    ]);
}

json_response("error", "Invalid action");

