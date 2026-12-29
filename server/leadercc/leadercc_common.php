<?php
/**
 * LeaderCC (Quantum) real-time coin callbacks.
 * Isolated from Fah Swe / WaveGames / HivePlay — only shares gold_coins wallet.
 */
declare(strict_types=1);

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

if (
    (!isset($conn) || !($conn instanceof mysqli))
    && empty($GLOBALS['LEADERCC_SKIP_DB_BOOTSTRAP'])
    && !defined('LEADERCC_SKIP_DB_BOOTSTRAP')
) {
    $configPhp = dirname(__DIR__, 2) . '/public/config.php';
    if (is_readable($configPhp)) {
        require_once $configPhp;
    }
}

const LEADERCC_OK = 0;
const LEADERCC_INSUFFICIENT = 4004;
const LEADERCC_PARAM = 4005;
const LEADERCC_TOKEN = 10001;
const LEADERCC_REPEAT = 10003;
const LEADERCC_SIGN = 10004;

function leadercc_file_config(): array
{
    static $fileConfig = null;
    if ($fileConfig !== null) {
        return $fileConfig;
    }

    $defaults = [
        'enabled' => false,
        'key' => '',
        'test_uid' => '',
        'test_token' => '',
        'session_secret' => '',
        'session_ttl_seconds' => 86400,
        'supply_order_credit' => false,
        'allowlist_game_ids' => [],
        'game_list_url' => '',
        'games' => [],
        'icon_urls' => [],
        'icon_base_url' => '',
    ];

    $exampleFile = __DIR__ . '/leadercc_config.example.php';
    if (is_readable($exampleFile)) {
        $fromExample = require $exampleFile;
        if (is_array($fromExample)) {
            $defaults = array_merge($defaults, $fromExample);
        }
    }

    $localFile = __DIR__ . '/leadercc_config.local.php';
    if (is_readable($localFile)) {
        $fromLocal = require $localFile;
        if (is_array($fromLocal)) {
            $defaults = array_merge($defaults, $fromLocal);
        }
    }

    $fileConfig = $defaults;
    return $fileConfig;
}

function leadercc_config(): array
{
    return leadercc_file_config();
}

function leadercc_signing_key(): string
{
    $key = trim((string) (leadercc_config()['key'] ?? ''));
    if ($key === '') {
        leadercc_respond(LEADERCC_PARAM, 'LeaderCC key not configured');
    }
    return $key;
}

function leadercc_db(): mysqli
{
    global $conn;
    if ($conn instanceof mysqli) {
        return $conn;
    }
    leadercc_respond(LEADERCC_PARAM, 'Database unavailable');
}

function leadercc_apply_cors(): void
{
    if (!headers_sent()) {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }
    if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'OPTIONS') === 0) {
        http_response_code(204);
        exit;
    }
}

function leadercc_require_post(): void
{
    if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'POST') !== 0) {
        leadercc_respond(LEADERCC_PARAM, 'POST required');
    }
}

function leadercc_raw_body(): string
{
    static $raw = null;
    if ($raw === null) {
        $raw = (string) file_get_contents('php://input');
    }
    return $raw;
}

function leadercc_read_json_body(): array
{
    $raw = leadercc_raw_body();
    if (trim($raw) === '') {
        return is_array($_POST) ? $_POST : [];
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    if (is_array($_POST) && $_POST !== []) {
        return $_POST;
    }
    return [];
}

function leadercc_pick(array $body, array $keys, $default = null)
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $body) && $body[$key] !== null && $body[$key] !== '') {
            return $body[$key];
        }
    }
    return $default;
}

/**
 * Like leadercc_pick but keeps empty strings (needed for winId / roomId in MD5).
 */
function leadercc_pick_allow_empty(array $body, array $keys, $default = '')
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $body) && $body[$key] !== null) {
            return $body[$key];
        }
    }
    return $default;
}

function leadercc_str($value): string
{
    if ($value === null) {
        return '';
    }
    if (is_bool($value)) {
        return $value ? '1' : '0';
    }
    if (is_int($value)) {
        return (string) $value;
    }
    if (is_float($value)) {
        if (is_finite($value) && floor($value) == $value) {
            return (string) (int) $value;
        }
        // LeaderCC signs use the transmitted numeric text; keep integers clean.
        return rtrim(rtrim(sprintf('%.8F', $value), '0'), '.');
    }
    return trim((string) $value);
}

function leadercc_md5_sign(string ...$parts): string
{
    return md5(implode('', $parts) . leadercc_signing_key());
}

function leadercc_verify_sign(string $provided, string ...$parts): bool
{
    $provided = strtolower(trim($provided));
    if ($provided === '') {
        return false;
    }
    $expected = strtolower(leadercc_md5_sign(...$parts));
    return hash_equals($expected, $provided);
}

function leadercc_respond(int $errorCode, string $message = '', array $extra = []): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(200);
    }
    $payload = array_merge([
        'errorCode' => $errorCode,
        'message' => $message !== '' ? $message : leadercc_default_message($errorCode),
    ], $extra);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function leadercc_default_message(int $errorCode): string
{
    switch ($errorCode) {
        case LEADERCC_OK:
            return 'success';
        case LEADERCC_INSUFFICIENT:
            return 'insufficient gold coins';
        case LEADERCC_PARAM:
            return 'parameter error';
        case LEADERCC_TOKEN:
            return 'token expired or invalid';
        case LEADERCC_REPEAT:
            return 'repeat order';
        case LEADERCC_SIGN:
            return 'signature error';
        default:
            return 'error';
    }
}

function leadercc_log(string $event, array $context = []): void
{
    $dir = dirname(__DIR__, 2) . '/public/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = json_encode([
        'ts' => date('c'),
        'event' => $event,
        'context' => $context,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    @file_put_contents($dir . '/leadercc.log', $line . "\n", FILE_APPEND | LOCK_EX);
}

function leadercc_public_host_base(): string
{
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online')));
    if ($host === '') {
        $host = 'swanstarvoice.online';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
    return ($https ? 'https://' : 'http://') . $host;
}

function leadercc_absolutize_url(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return leadercc_public_host_base() . '/uploads/default_avatar.png';
    }
    if (preg_match('/^https?:\/\//i', $path)) {
        return $path;
    }
    return leadercc_public_host_base() . '/' . ltrim($path, '/');
}

function leadercc_format_gold_decimal($value): ?string
{
    if ($value === null || $value === '' || !is_numeric($value)) {
        return null;
    }
    $asFloat = (float) $value;
    if (!is_finite($asFloat) || $asFloat < 0) {
        return null;
    }
    return number_format($asFloat, 2, '.', '');
}

function leadercc_gold_to_coin_int(string $gold): int
{
    return (int) floor((float) $gold);
}

function leadercc_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    @$conn->query(
        "CREATE TABLE IF NOT EXISTS leadercc_orders (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id VARCHAR(128) NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            game_id VARCHAR(64) NOT NULL DEFAULT '',
            room_id VARCHAR(64) NOT NULL DEFAULT '',
            coin_delta DECIMAL(18,2) NOT NULL,
            balance_after DECIMAL(18,2) NOT NULL DEFAULT 0,
            order_type VARCHAR(32) NOT NULL DEFAULT '',
            endpoint VARCHAR(32) NOT NULL DEFAULT 'update_coin',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_leadercc_order_id (order_id),
            KEY idx_leadercc_user (user_id),
            KEY idx_leadercc_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    @$conn->query(
        "CREATE TABLE IF NOT EXISTS leadercc_supply_log (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id VARCHAR(128) NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            game_id VARCHAR(64) NOT NULL DEFAULT '',
            coin DECIMAL(18,2) NOT NULL DEFAULT 0,
            order_type VARCHAR(32) NOT NULL DEFAULT '',
            credited TINYINT(1) NOT NULL DEFAULT 0,
            payload_json MEDIUMTEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_leadercc_supply_order (order_id),
            KEY idx_leadercc_supply_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $roundCol = $conn->query("SHOW COLUMNS FROM leadercc_orders LIKE 'round_id'");
    if ($roundCol && $roundCol->num_rows === 0) {
        @$conn->query("ALTER TABLE leadercc_orders ADD COLUMN round_id VARCHAR(128) NOT NULL DEFAULT '' AFTER room_id");
        @$conn->query("ALTER TABLE leadercc_orders ADD KEY idx_leadercc_user_round (user_id, game_id, round_id)");
    }
    $done = true;
}

function leadercc_ensure_user_coins_row(mysqli $conn, int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    $chk = $conn->prepare('SELECT user_id FROM user_coins WHERE user_id = ? LIMIT 1');
    if ($chk) {
        $chk->bind_param('i', $userId);
        if ($chk->execute()) {
            $exists = (bool) $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($exists) {
                return true;
            }
        } else {
            $chk->close();
        }
    }

    $ins = $conn->prepare(
        'INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
         VALUES (?, 0, 0, NOW(), NOW())'
    );
    if (!$ins) {
        return false;
    }
    $ins->bind_param('i', $userId);
    $ok = $ins->execute();
    $ins->close();
    return (bool) $ok;
}

function leadercc_get_canonical_gold(mysqli $conn, int $userId, bool $forUpdate = false): ?string
{
    if (!leadercc_ensure_user_coins_row($conn, $userId)) {
        return null;
    }

    $sql = 'SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $walletGold = leadercc_format_gold_decimal($row['gold_coins'] ?? null);
    if ($walletGold === null) {
        $walletGold = '0.00';
    }

    $stmt2 = $conn->prepare('SELECT gold_coins FROM users WHERE id = ? LIMIT 1');
    $usersGold = null;
    if ($stmt2) {
        $stmt2->bind_param('i', $userId);
        if ($stmt2->execute()) {
            $row2 = $stmt2->get_result()->fetch_assoc();
            $usersGold = leadercc_format_gold_decimal($row2['gold_coins'] ?? null);
        }
        $stmt2->close();
    }

    $walletVal = (float) $walletGold;
    $usersVal = $usersGold !== null ? (float) $usersGold : 0.0;

    // user_coins is the real balance, including zero after a bet.
    // A higher users.gold_coins is a stale copy. Never refill the wallet from it.
    if ($usersGold !== null && $usersVal > $walletVal + 0.009) {
        $upd = $conn->prepare('UPDATE users SET gold_coins = ?, updated_at = NOW() WHERE id = ?');
        if (!$upd) {
            $upd = $conn->prepare('UPDATE users SET gold_coins = ? WHERE id = ?');
        }
        if ($upd) {
            $upd->bind_param('si', $walletGold, $userId);
            $upd->execute();
            $upd->close();
        }
    }

    return $walletGold;
}

function leadercc_bust_wallet_caches(int $userId): void
{
    $helper = dirname(__DIR__, 2) . '/public/api_cache_helper.php';
    if (!is_readable($helper)) {
        return;
    }
    require_once $helper;
    if (!function_exists('api_cache_delete') || !function_exists('api_cache_key')) {
        return;
    }

    $hosts = [
        'swanstarvoice.online',
        'www.swanstarvoice.online',
        'swanstarvoice.online',
        'www.swanstarvoice.online',
        strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')),
    ];
    $orig = $_SERVER['HTTP_HOST'] ?? null;
    $coinKey = api_cache_key('user_coins', ['u' => $userId]);
    $infoNs = 'user_info:' . $userId . ':';

    foreach (array_unique(array_filter($hosts)) as $host) {
        $_SERVER['HTTP_HOST'] = $host;
        api_cache_delete($coinKey);
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix($infoNs);
        }
    }

    if ($orig !== null && $orig !== '') {
        $_SERVER['HTTP_HOST'] = $orig;
    } else {
        unset($_SERVER['HTTP_HOST']);
    }
}

/**
 * Resolve app/display/unique id → users.id (wallet_user_id).
 * Same rules as get_user_coins.php / unique_id_resolve_user_id — never prefer bare
 * users.id over unique_user_id (fixes coin=0 when display id != wallet id).
 */
/**
 * Ensure joint-test user exists in DB with test coins so LeaderCC validation passes.
 */
function leadercc_ensure_test_user(mysqli $conn, string $testUid): int
{
    $testUid = trim($testUid);
    if ($testUid === '') {
        return 0;
    }

    if (!function_exists('unique_id_resolve_user_id')) {
        $helper = dirname(__DIR__, 2) . '/public/unique_id_history_helpers.php';
        if (is_readable($helper)) {
            require_once $helper;
        }
    }

    $resolvedId = function_exists('unique_id_resolve_user_id')
        ? (int) unique_id_resolve_user_id($conn, $testUid)
        : 0;

    if ($resolvedId <= 0 && ctype_digit($testUid)) {
        $chk = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
        if ($chk) {
            $nid = (int) $testUid;
            $chk->bind_param('i', $nid);
            if ($chk->execute()) {
                $r = $chk->get_result()->fetch_assoc();
                if ($r) {
                    $resolvedId = (int) $r['id'];
                }
            }
            $chk->close();
        }
    }

    if ($resolvedId > 0) {
        leadercc_ensure_user_coins_row($conn, $resolvedId);
        $gold = leadercc_get_canonical_gold($conn, $resolvedId);
        if ($gold === null || (float) $gold < 1000000) {
            @$conn->query("UPDATE user_coins SET gold_coins = 10000000.00, updated_at = NOW() WHERE user_id = {$resolvedId}");
            @$conn->query("UPDATE users SET gold_coins = 10000000.00 WHERE id = {$resolvedId}");
        }
        return $resolvedId;
    }

    if (ctype_digit($testUid)) {
        $uidInt = (int) $testUid;
        $ins = $conn->prepare(
            "INSERT INTO users (id, unique_user_id, username, name, email, profile_url, gold_coins, created_at, updated_at)
             VALUES (?, ?, 'LeaderCC Test', 'LeaderCC Tester', ?, 'uploads/default_avatar.png', 10000000.00, NOW(), NOW())
             ON DUPLICATE KEY UPDATE updated_at = NOW()"
        );
        if ($ins) {
            $email = 'leadercc_test_' . $uidInt . '@swanstarvoice.online';
            $ins->bind_param('iss', $uidInt, $testUid, $email);
            $ins->execute();
            $ins->close();
        }
        leadercc_ensure_user_coins_row($conn, $uidInt);
        @$conn->query("UPDATE user_coins SET gold_coins = 10000000.00, updated_at = NOW() WHERE user_id = {$uidInt}");
        return $uidInt;
    }

    return 0;
}

/**
 * Resolve app/display/unique id → users.id (wallet_user_id).
 * Same rules as get_user_coins.php / unique_id_resolve_user_id — never prefer bare
 * users.id over unique_user_id (fixes coin=0 when display id != wallet id).
 */
function leadercc_find_user_id(mysqli $conn, string $uidRaw): ?int
{
    $uidRaw = trim($uidRaw);
    if ($uidRaw === '') {
        return null;
    }

    $cfg = leadercc_config();
    $testUid = trim((string) ($cfg['test_uid'] ?? ''));
    if ($testUid !== '' && hash_equals($testUid, $uidRaw)) {
        $testUserId = leadercc_ensure_test_user($conn, $testUid);
        if ($testUserId > 0) {
            return $testUserId;
        }
        if (ctype_digit($testUid)) {
            return (int) $testUid;
        }
    }

    if (!function_exists('unique_id_resolve_user_id')) {
        $helper = dirname(__DIR__, 2) . '/public/unique_id_history_helpers.php';
        if (is_readable($helper)) {
            require_once $helper;
        }
    }
    if (function_exists('unique_id_resolve_user_id')) {
        $id = unique_id_resolve_user_id($conn, $uidRaw);
        return $id > 0 ? $id : null;
    }

    // Fallback if helper missing: unique_user_id first, then users.id.
    $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('s', $uidRaw);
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

    if (preg_match('/^[1-9][0-9]*$/', $uidRaw)) {
        $asInt = (int) $uidRaw;
        if ((string) $asInt === $uidRaw) {
            $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $asInt);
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
        }
    }

    return null;
}

function leadercc_get_user_profile(mysqli $conn, int $userId): ?array
{
    $cfg = leadercc_config();
    $testUid = trim((string) ($cfg['test_uid'] ?? ''));
    $isTestUser = ($testUid !== '' && (string) $userId === $testUid);

    $stmt = $conn->prepare(
        'SELECT
            u.id,
            COALESCE(NULLIF(TRIM(u.username), ""), NULLIF(TRIM(u.name), ""), CONCAT("User", u.id)) AS display_name,
            u.profile_url AS avatar_url
         FROM users u
         WHERE u.id = ?
         LIMIT 1'
    );
    if (!$stmt) {
        if ($isTestUser) {
            return [
                'uid' => $testUid,
                'nickname' => 'LeaderCC Test',
                'avatar' => leadercc_absolutize_url('uploads/default_avatar.png'),
                'coin' => 10000000,
                'gold_coins' => '10000000.00',
            ];
        }
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        if ($isTestUser) {
            return [
                'uid' => $testUid,
                'nickname' => 'LeaderCC Test',
                'avatar' => leadercc_absolutize_url('uploads/default_avatar.png'),
                'coin' => 10000000,
                'gold_coins' => '10000000.00',
            ];
        }
        return null;
    }

    $gold = leadercc_get_canonical_gold($conn, $userId);
    if ($gold === null) {
        if ($isTestUser) {
            $gold = '10000000.00';
        } else {
            return null;
        }
    }

    return [
        'uid' => (string) $row['id'],
        'nickname' => (string) $row['display_name'],
        'avatar' => leadercc_absolutize_url($row['avatar_url'] ?? ''),
        'coin' => leadercc_gold_to_coin_int($gold),
        'gold_coins' => $gold,
    ];
}

function leadercc_session_secret(): string
{
    $cfg = leadercc_config();
    $secret = trim((string) ($cfg['session_secret'] ?? ''));
    if ($secret !== '') {
        return $secret;
    }
    // Fallback: derive from signing key so minting works without a second secret.
    return 'lcc_sess_' . leadercc_signing_key();
}

/**
 * Mint a session token for non-test users (app launch path).
 * Format: base64url(uid).expiry.hmac
 */
function leadercc_mint_session_token(int $userId, ?int $ttl = null): array
{
    $ttl = $ttl ?? (int) (leadercc_config()['session_ttl_seconds'] ?? 86400);
    if ($ttl <= 0) {
        $ttl = 86400;
    }
    $expiry = time() + $ttl;
    $sig = md5($userId . $expiry . leadercc_signing_key());
    $token = $userId . '.' . $expiry . '.' . $sig;
    return [
        'token' => $token,
        'expires_at' => $expiry,
        'expires_in' => $ttl,
    ];
}

function leadercc_verify_session_token(string $token, int $expectedUserId): bool
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return false;
    }
    [$uidRaw, $expiryRaw, $sig] = $parts;
    if (!ctype_digit($expiryRaw)) {
        return false;
    }
    $expiry = (int) $expiryRaw;
    if ($expiry < time()) {
        return false;
    }
    if ((string) $expectedUserId !== $uidRaw) {
        return false;
    }
    $expectedSig = md5($expectedUserId . $expiry . leadercc_signing_key());
    return hash_equals(strtolower($expectedSig), strtolower($sig));
}

function leadercc_validate_token(string $uid, string $token): bool
{
    $token = trim($token);
    $uid = trim($uid);
    if ($uid === '' || $token === '') {
        return false;
    }

    $cfg = leadercc_config();
    $testUid = trim((string) ($cfg['test_uid'] ?? ''));
    $testToken = trim((string) ($cfg['test_token'] ?? ''));
    if ($testUid !== '' && $testToken !== '' && hash_equals($testUid, $uid) && hash_equals($testToken, $token)) {
        return true;
    }

    if (!preg_match('/^[1-9][0-9]*$/', $uid)) {
        return false;
    }
    return leadercc_verify_session_token($token, (int) $uid);
}

function leadercc_assert_game_allowed(string $gameId): void
{
    $allow = leadercc_config()['allowlist_game_ids'] ?? [];
    if (!is_array($allow) || $allow === []) {
        return;
    }
    $normalized = array_map('strval', $allow);
    if (!in_array($gameId, $normalized, true)) {
        leadercc_respond(LEADERCC_PARAM, 'gameId not allowed');
    }
}

/** App-facing JSON (status/catalog/session) — WaveGames-style envelope. */
function leadercc_app_json(array $payload, int $httpStatus = 200): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($httpStatus);
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function leadercc_app_error(string $message, int $httpStatus = 400, array $extra = []): void
{
    leadercc_app_json(array_merge([
        'status' => 'error',
        'provider' => 'leadercc',
        'message' => $message,
    ], $extra), $httpStatus);
}

function leadercc_provider_enabled(?mysqli $conn = null): bool
{
    $env = getenv('LEADERCC_ENABLED');
    if ($env !== false && trim((string) $env) !== '') {
        return !in_array(strtolower(trim((string) $env)), ['0', 'false', 'no', 'off'], true);
    }

    if (!($conn instanceof mysqli)) {
        global $conn;
    }
    if ($conn instanceof mysqli && function_exists('leadercc_get_setting')) {
        try {
            leadercc_visibility_ensure_schema($conn);
            $dbValue = leadercc_get_setting($conn, 'provider_enabled');
            if ($dbValue !== null && $dbValue !== '') {
                return !in_array(strtolower(trim($dbValue)), ['0', 'false', 'no', 'off'], true);
            }
        } catch (Throwable $e) {
            // Fall through to file config.
        }
    }

    return !empty(leadercc_config()['enabled']);
}

function leadercc_apply_icon(array $game, string $iconUrl): array
{
    $game['iconUrl'] = $iconUrl;
    $game['imageUrl'] = $iconUrl;
    $game['icon'] = $iconUrl;
    return $game;
}

function leadercc_icon_cache_path(): string
{
    return __DIR__ . '/cache/icon_cache.json';
}

function leadercc_icon_cache_read(): array
{
    $path = leadercc_icon_cache_path();
    if (!is_readable($path)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
}

function leadercc_icon_cache_write(array $cache): void
{
    $path = leadercc_icon_cache_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($path, json_encode($cache, JSON_UNESCAPED_SLASHES));
}

function leadercc_game_page_base(array $game): string
{
    foreach (['hd_url', 'full_url', 'half_url'] as $key) {
        $url = trim((string) ($game[$key] ?? ''));
        if ($url === '') {
            continue;
        }
        $url = (string) preg_replace('/\?.*$/', '', $url);
        $slash = strrpos($url, '/');
        if ($slash === false) {
            continue;
        }
        return substr($url, 0, $slash + 1);
    }
    return '';
}

function leadercc_icon_cache_key(array $game): string
{
    $gameId = trim((string) ($game['gameId'] ?? ''));
    $base = leadercc_game_page_base($game);
    if ($gameId === '' || $base === '') {
        return '';
    }
    return $gameId . '|' . (string) ($game['ver'] ?? '') . '|' . $base;
}

function leadercc_icon_is_local_placeholder(string $iconUrl): bool
{
    return str_contains($iconUrl, '/uploads/leadercc/icons/');
}

/**
 * @param array<int|string, string> $urls
 * @return array<string, string>
 */
function leadercc_http_get_many(array $urls, int $timeout = 8): array
{
    $unique = [];
    foreach ($urls as $url) {
        $url = trim((string) $url);
        if ($url !== '') {
            $unique[$url] = '';
        }
    }
    if ($unique === [] || !function_exists('curl_multi_init')) {
        return $unique;
    }

    $mh = curl_multi_init();
    $handles = [];
    foreach (array_keys($unique) as $url) {
        $ch = curl_init($url);
        if ($ch === false) {
            continue;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Accept: */*'],
            CURLOPT_USERAGENT => 'NewApp-LeaderCC',
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$url] = $ch;
    }

    $running = null;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 1.0);
        }
    } while ($running && $status === CURLM_OK);

    foreach ($handles as $url => $ch) {
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $body = curl_multi_getcontent($ch);
        if ($code >= 200 && $code < 300 && is_string($body) && $body !== '') {
            $unique[$url] = $body;
        }
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $unique;
}

function leadercc_icon_from_html(string $base, string $html): string
{
    if (!preg_match('/\.logo=\s*\[\s*"([^"]+\.(?:png|jpe?g|webp))"/i', $html, $m)) {
        return '';
    }
    $file = trim($m[1]);
    if ($file === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $file)) {
        return $file;
    }
    return $base . ltrim($file, '/');
}

function leadercc_decode_cocos_uuid(string $compressed): string
{
    if (strlen($compressed) !== 22) {
        return $compressed;
    }
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
    $map = array_fill(0, 128, 0);
    $charLen = strlen($chars);
    for ($i = 0; $i < $charLen; $i++) {
        $map[ord($chars[$i])] = $i;
    }
    $hex = $compressed[0] . $compressed[1];
    $hexChars = '0123456789abcdef';
    for ($i = 2; $i < 22; $i += 2) {
        $lhs = $map[ord($compressed[$i])] ?? 0;
        $rhs = $map[ord($compressed[$i + 1])] ?? 0;
        $hex .= $hexChars[$lhs >> 2];
        $hex .= $hexChars[(($lhs & 3) << 2) | ($rhs >> 4)];
        $hex .= $hexChars[$rhs & 0xF];
    }
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
}

function leadercc_icon_from_cocos2_settings(string $base, string $js): string
{
    if ($js === '' || !preg_match('/uuids:\s*\[(.*?)\]/s', $js, $uuidMatch)) {
        return '';
    }
    $uuids = json_decode('[' . $uuidMatch[1] . ']', true);
    if (!is_array($uuids)) {
        return '';
    }
    if (!preg_match_all('/"(\d+)"\s*:\s*\["([^"]*logo\.png)"/i', $js, $hits, PREG_SET_ORDER)) {
        return '';
    }

    $chosen = null;
    foreach ($hits as $hit) {
        $path = (string) $hit[2];
        if (stripos($path, 'lcactivity') !== false) {
            continue;
        }
        $chosen = $hit;
        if (stripos($path, 'bg/') !== false) {
            break;
        }
    }
    if ($chosen === null) {
        return '';
    }

    $index = (int) $chosen[1];
    $compressed = (string) ($uuids[$index] ?? '');
    if ($compressed === '') {
        return '';
    }
    $uuid = leadercc_decode_cocos_uuid($compressed);
    $folder = substr($uuid, 0, 2);
    $hash = '';
    $needle = 'assets/' . $folder . '/' . $uuid . '.png":"';
    $pos = strpos($js, $needle);
    if ($pos !== false) {
        $start = $pos + strlen($needle);
        $end = strpos($js, '"', $start);
        if ($end !== false) {
            $hash = substr($js, $start, $end - $start);
        }
    }
    if ($hash === '') {
        return '';
    }
    return $base . 'res/raw-assets/' . $folder . '/' . $uuid . '.' . $hash . '.png';
}

/**
 * @return array<string, mixed>
 */
function leadercc_parse_lxall_json(string $js): array
{
    $start = strpos($js, '{');
    $end = strrpos($js, '}');
    if ($start === false || $end === false || $end <= $start) {
        return [];
    }
    $decoded = json_decode(substr($js, $start, $end - $start + 1), true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Games with logo=[] keep the lobby art as a Cocos native JPEG. Prefer the
 * smaller download poster, then the full-screen backgrounds.
 */
function leadercc_poster_native_url(string $base, string $js): string
{
    $root = leadercc_parse_lxall_json($js);
    if ($root === []) {
        return '';
    }
    $cfg = [];
    foreach ($root as $key => $value) {
        if (is_string($key) && str_contains($key, 'assets/resources/config.') && is_array($value)) {
            $cfg = $value;
            break;
        }
    }
    if ($cfg === []) {
        return '';
    }
    $paths = $cfg['paths'] ?? null;
    $uuids = $cfg['uuids'] ?? null;
    $native = $cfg['versions']['native'] ?? null;
    if (!is_array($paths) || !is_array($uuids) || !is_array($native)) {
        return '';
    }

    $indexByPath = [];
    foreach ($paths as $idx => $entry) {
        if (!is_array($entry) || !isset($entry[0]) || !is_string($entry[0]) || isset($indexByPath[$entry[0]])) {
            continue;
        }
        $indexByPath[$entry[0]] = (int) $idx;
    }
    $hashByIndex = [];
    $nativeCount = count($native);
    for ($i = 0; $i + 1 < $nativeCount; $i += 2) {
        $hashByIndex[(int) $native[$i]] = (string) $native[$i + 1];
    }

    foreach (['bg/bg_DL_low', 'bg/bg_DL', 'bg/bg_01_low', 'bg/bg_01'] as $assetPath) {
        $index = $indexByPath[$assetPath] ?? null;
        if ($index === null) {
            continue;
        }
        $compressed = (string) ($uuids[$index] ?? '');
        $hash = $hashByIndex[$index] ?? '';
        if ($compressed === '' || $hash === '' || strlen($compressed) !== 22) {
            continue;
        }
        $uuid = leadercc_decode_cocos_uuid($compressed);
        if (strlen($uuid) < 2) {
            continue;
        }
        return $base . 'assets/resources/native/' . substr($uuid, 0, 2) . '/' . $uuid . '.' . $hash . '.jpg';
    }
    return '';
}

/**
 * LeaderCC's engine undoes this before display. Byte 0 is cleared, and from
 * offset 32 every 100th byte is nudged by ±1. A normal image view cannot read
 * the file until that is reversed.
 */
function leadercc_unscramble_image(string $bytes): string
{
    $len = strlen($bytes);
    if ($len < 1) {
        return $bytes;
    }
    $b0 = ord($bytes[0]);
    $b1 = $len > 1 ? ord($bytes[1]) : 0;
    $b2 = $len > 2 ? ord($bytes[2]) : 0;
    if ($len >= 3 && $b0 === 0 && $b1 === 0 && ($b2 === 1 || $b2 === 2)) {
        for ($n = $len - 1; $n >= 3; $n--) {
            $bytes[$n] = chr((ord($bytes[$n]) + ($n % 10)) % 256);
        }
        if ($b2 === 1) {
            $bytes[0] = "\xFF";
            $bytes[1] = "\xD8";
            $bytes[2] = "\xFF";
        } else {
            $bytes[0] = "\x89";
            $bytes[1] = 'P';
            $bytes[2] = 'N';
        }
        return $bytes;
    }
    if ($b0 !== 0) {
        return $bytes;
    }
    $bytes[0] = "\xFF";
    $n = 0;
    for ($r = 32; $r < $len; $n++, $r += 100) {
        $delta = (($n % 2) === 0 ? 1 : -1) * -1;
        $bytes[$r] = chr((ord($bytes[$r]) + $delta) & 255);
    }
    return $bytes;
}

function leadercc_image_is_decoded(string $bytes): bool
{
    return str_starts_with($bytes, "\xFF\xD8\xFF") || str_starts_with($bytes, "\x89PNG");
}

function leadercc_store_game_poster(string $gameId, string $bytes): string
{
    $gameId = preg_replace('/[^A-Za-z0-9_-]/', '', $gameId) ?? '';
    if ($gameId === '' || !leadercc_image_is_decoded($bytes)) {
        return '';
    }
    $ext = str_starts_with($bytes, "\x89PNG") ? 'png' : 'jpg';
    $dir = dirname(__DIR__, 2) . '/public/uploads/leadercc/posters';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return '';
    }
    $path = $dir . '/' . $gameId . '.' . $ext;
    if (@file_put_contents($path, $bytes) === false) {
        return '';
    }
    return leadercc_public_host_base() . '/uploads/leadercc/posters/' . rawurlencode($gameId) . '.' . $ext;
}

/**
 * LeaderCC's list has no icon field. The game page carries the poster in logo=[...],
 * and older Cocos games keep it as a raw *logo.png asset. Titles with an empty logo
 * list store a scrambled native poster; that file is decoded and hosted locally.
 * Cache by game version so a new title is fetched once, then reused.
 *
 * @param array<int, array<string, mixed>> $games
 * @return array<int, array<string, mixed>>
 */
function leadercc_fill_game_icons(array $games): array
{
    $cache = leadercc_icon_cache_read();
    $now = time();
    $pending = [];

    foreach ($games as $i => $game) {
        if (!is_array($game)) {
            continue;
        }
        $gameId = trim((string) ($game['gameId'] ?? ''));
        $configuredIcon = $gameId !== '' ? leadercc_configured_icon_url($gameId) : null;
        if ($configuredIcon !== null) {
            $games[$i] = leadercc_apply_icon($game, $configuredIcon);
            continue;
        }
        $icon = trim((string) ($game['iconUrl'] ?? ''));
        if ($icon !== '' && !leadercc_icon_is_local_placeholder($icon)) {
            $games[$i] = leadercc_apply_icon($game, $icon);
            continue;
        }
        $key = leadercc_icon_cache_key($game);
        if ($key !== '' && isset($cache[$key]) && is_array($cache[$key])) {
            $cachedIcon = trim((string) ($cache[$key]['icon'] ?? ''));
            $cachedAt = (int) ($cache[$key]['at'] ?? 0);
            if ($cachedIcon !== '') {
                $games[$i] = leadercc_apply_icon($game, $cachedIcon);
                continue;
            }
            // Empty results are cached so a title with no poster is not fetched
            // on every catalog call. Entries from before poster decoding have no
            // posterTried flag and are retried once.
            if (!empty($cache[$key]['posterTried']) && $now - $cachedAt < 21600) {
                continue;
            }
        }
        $base = leadercc_game_page_base($game);
        if ($base !== '') {
            $pending[$i] = $base . 'index.html';
        }
    }

    $dirty = false;
    $settingsPending = [];
    $lxallPending = [];
    if ($pending !== []) {
        $pages = leadercc_http_get_many($pending);
        foreach ($pending as $i => $pageUrl) {
            $game = $games[$i];
            $base = leadercc_game_page_base($game);
            $html = $pages[$pageUrl] ?? '';
            $found = $html !== '' ? leadercc_icon_from_html($base, $html) : '';
            $key = leadercc_icon_cache_key($game);
            if ($found !== '') {
                $games[$i] = leadercc_apply_icon($game, $found);
                if ($key !== '') {
                    $cache[$key] = ['icon' => $found, 'at' => $now];
                    $dirty = true;
                }
                continue;
            }
            if ($html !== '' && preg_match('/src="(src\/settings\.[A-Za-z0-9]+\.js)"/', $html, $m)) {
                $settingsPending[$i] = $base . $m[1];
                continue;
            }
            if ($html !== '' && str_contains($html, 'lxall-json.js')) {
                $lxallPending[$i] = $base . 'lxall-json.js';
                continue;
            }
            if ($key !== '') {
                $cache[$key] = ['icon' => '', 'at' => $now, 'posterTried' => true];
                $dirty = true;
            }
        }
    }

    if ($settingsPending !== []) {
        $settings = leadercc_http_get_many($settingsPending, 12);
        foreach ($settingsPending as $i => $settingsUrl) {
            $game = $games[$i];
            $base = leadercc_game_page_base($game);
            $found = leadercc_icon_from_cocos2_settings($base, $settings[$settingsUrl] ?? '');
            $key = leadercc_icon_cache_key($game);
            if ($found !== '') {
                $games[$i] = leadercc_apply_icon($game, $found);
            }
            if ($key !== '') {
                $entry = ['icon' => $found, 'at' => $now];
                if ($found === '') {
                    $entry['posterTried'] = true;
                }
                $cache[$key] = $entry;
                $dirty = true;
            }
        }
    }

    if ($lxallPending !== []) {
        $packs = leadercc_http_get_many($lxallPending, 20);
        $imagePending = [];
        foreach ($lxallPending as $i => $packUrl) {
            $game = $games[$i];
            $base = leadercc_game_page_base($game);
            $nativeUrl = leadercc_poster_native_url($base, $packs[$packUrl] ?? '');
            if ($nativeUrl === '') {
                $key = leadercc_icon_cache_key($game);
                if ($key !== '') {
                    $cache[$key] = ['icon' => '', 'at' => $now, 'posterTried' => true];
                    $dirty = true;
                }
                continue;
            }
            $imagePending[$i] = $nativeUrl;
        }
        if ($imagePending !== []) {
            $images = leadercc_http_get_many($imagePending, 20);
            foreach ($imagePending as $i => $nativeUrl) {
                $game = $games[$i];
                $key = leadercc_icon_cache_key($game);
                $clean = leadercc_unscramble_image($images[$nativeUrl] ?? '');
                $publicUrl = leadercc_store_game_poster((string) ($game['gameId'] ?? ''), $clean);
                if ($publicUrl !== '') {
                    $games[$i] = leadercc_apply_icon($game, $publicUrl);
                    if ($key !== '') {
                        $cache[$key] = ['icon' => $publicUrl, 'at' => $now];
                        $dirty = true;
                    }
                    continue;
                }
                if ($key !== '') {
                    $cache[$key] = ['icon' => '', 'at' => $now, 'posterTried' => true];
                    $dirty = true;
                }
            }
        }
    }

    if ($dirty) {
        leadercc_icon_cache_write($cache);
    }

    foreach ($games as $i => $game) {
        if (!is_array($game)) {
            continue;
        }
        $icon = trim((string) ($game['iconUrl'] ?? ''));
        if ($icon === '' || leadercc_icon_is_local_placeholder($icon)) {
            $fallback = leadercc_icon_url_for_game((string) ($game['gameId'] ?? ''));
            if ($fallback !== '') {
                $games[$i] = leadercc_apply_icon($game, $fallback);
            }
        }
    }

    return $games;
}

function leadercc_configured_icon_url(string $gameId): ?string
{
    $gameId = trim($gameId);
    if ($gameId === '') {
        return null;
    }
    $cfg = leadercc_config();
    $map = $cfg['icon_urls'] ?? [];
    if (!is_array($map) || !isset($map[$gameId])) {
        return null;
    }
    $url = trim((string) $map[$gameId]);
    if ($url === '') {
        return null;
    }

    $webRoot = dirname(__DIR__, 2) . '/public';

    if (preg_match('/^https?:\/\//i', $url)) {
        $parsed = parse_url($url);
        $path = $parsed['path'] ?? '';
        $host = $parsed['host'] ?? '';
        if ($path !== '' && ($host === '' || str_contains($host, 'swanstarvoice.online'))) {
            $localFile = $webRoot . '/' . ltrim($path, '/');
            if (!is_file($localFile)) {
                return null;
            }
        }
        return $url;
    }

    $rel = ltrim($url, '/');
    if (is_file($webRoot . '/assets/games/leadercc/' . $rel)) {
        return leadercc_public_host_base() . '/assets/games/leadercc/' . $rel;
    }
    if (is_file($webRoot . '/uploads/leadercc/icons/' . $rel)) {
        return leadercc_public_host_base() . '/uploads/leadercc/icons/' . $rel;
    }
    if (is_file($webRoot . '/' . $rel)) {
        return leadercc_public_host_base() . '/' . $rel;
    }

    return null;
}

function leadercc_icon_url_for_game(string $gameId): string
{
    $configured = leadercc_configured_icon_url($gameId);
    if ($configured !== null) {
        return $configured;
    }

    $cache = leadercc_icon_cache_read();
    foreach ($cache as $k => $v) {
        if (str_starts_with((string) $k, $gameId . '|') && is_array($v) && !empty($v['icon'])) {
            return (string) $v['icon'];
        }
    }

    $webRoot = dirname(__DIR__, 2) . '/public';
    if (is_file($webRoot . '/uploads/leadercc/posters/' . $gameId . '.jpg')) {
        return leadercc_public_host_base() . '/uploads/leadercc/posters/' . $gameId . '.jpg';
    }
    if (is_file($webRoot . '/uploads/leadercc/posters/' . $gameId . '.png')) {
        return leadercc_public_host_base() . '/uploads/leadercc/posters/' . $gameId . '.png';
    }

    if (is_file($webRoot . '/assets/games/leadercc/' . $gameId . '.png')) {
        return leadercc_public_host_base() . '/assets/games/leadercc/' . $gameId . '.png';
    }

    return '';
}

function leadercc_normalize_game_row(array $game): ?array
{
    $gameId = trim((string) ($game['gameId'] ?? $game['game_id'] ?? $game['id'] ?? ''));
    if ($gameId === '') {
        return null;
    }

    $half = trim((string) ($game['half_url'] ?? $game['halfUrl'] ?? ''));
    $hd = trim((string) ($game['hd_url'] ?? $game['hdUrl'] ?? ''));
    $full = trim((string) ($game['full_url'] ?? $game['fullUrl'] ?? ''));
    if ($half === '' && $hd === '' && $full === '') {
        return null;
    }

    $name = trim((string) ($game['name'] ?? ''));
    if ($name === '') {
        $name = 'Game ' . $gameId;
    }
    $title = trim((string) ($game['title'] ?? $name));

    $cfg = leadercc_config();
    $nameMap = $cfg['game_names'] ?? [];
    if (is_array($nameMap) && isset($nameMap[$gameId]) && trim((string) $nameMap[$gameId]) !== '') {
        $name = trim((string) $nameMap[$gameId]);
    }
    $titleMap = $cfg['game_titles'] ?? [];
    if (is_array($titleMap) && isset($titleMap[$gameId]) && trim((string) $titleMap[$gameId]) !== '') {
        $title = trim((string) $titleMap[$gameId]);
    }
    $ver = (int) ($game['ver'] ?? $game['version'] ?? 1);
    if ($ver <= 0) {
        $ver = 1;
    }

    $allow = leadercc_config()['allowlist_game_ids'] ?? [];
    if (is_array($allow) && $allow !== []) {
        $normalized = array_map('strval', $allow);
        if (!in_array($gameId, $normalized, true)) {
            return null;
        }
    }

    $iconUrl = trim((string) ($game['iconUrl'] ?? $game['icon_url'] ?? $game['imageUrl'] ?? $game['image_url'] ?? $game['icon'] ?? ''));
    if ($iconUrl !== '' && !preg_match('/^https?:\/\//i', $iconUrl)) {
        $iconUrl = leadercc_absolutize_url($iconUrl);
    }

    return [
        'gameId' => $gameId,
        'name' => $name,
        'title' => $title,
        'ver' => $ver,
        'half_url' => $half,
        'hd_url' => $hd,
        'full_url' => $full,
        'iconUrl' => $iconUrl,
        'imageUrl' => $iconUrl,
        'icon' => $iconUrl,
        'supportsHalf' => $half !== '' || $hd !== '',
        'enabled' => true,
    ];
}

function leadercc_fetch_remote_game_list(string $url): array
{
    $url = trim($url);
    if ($url === '') {
        return [];
    }

    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Unable to init LeaderCC game list request');
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0 || $raw === false || $code < 200 || $code >= 300) {
        throw new RuntimeException('LeaderCC game list fetch failed HTTP ' . $code);
    }

    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('LeaderCC game list JSON invalid');
    }

    // Accept bare array or { games: [...] } / { data: [...] }.
    if (isset($decoded[0]) && is_array($decoded[0])) {
        return $decoded;
    }
    if (isset($decoded['games']) && is_array($decoded['games'])) {
        return $decoded['games'];
    }
    if (isset($decoded['data']) && is_array($decoded['data'])) {
        $data = $decoded['data'];
        if (isset($data[0]) && is_array($data[0])) {
            return $data;
        }
        if (isset($data['games']) && is_array($data['games'])) {
            return $data['games'];
        }
    }
    return [];
}

function leadercc_fetch_catalog(?mysqli $conn = null, bool $includeDisabled = false): array
{
    $cfg = leadercc_config();
    $rows = [];
    $url = trim((string) ($cfg['game_list_url'] ?? ''));
    if ($url !== '') {
        try {
            $rows = leadercc_fetch_remote_game_list($url);
        } catch (Throwable $e) {
            leadercc_log('game_list_fetch_failed', ['error' => $e->getMessage(), 'url' => $url]);
            $rows = [];
        }
    }
    if ($rows === []) {
        $rows = is_array($cfg['games'] ?? null) ? $cfg['games'] : [];
    }

    $out = [];
    foreach ($rows as $game) {
        if (!is_array($game)) {
            continue;
        }
        $normalized = leadercc_normalize_game_row($game);
        if ($normalized !== null) {
            $out[] = $normalized;
        }
    }

    $out = leadercc_fill_game_icons($out);

    if (!($conn instanceof mysqli)) {
        global $conn;
    }
    if ($conn instanceof mysqli && function_exists('leadercc_sync_catalog_games')) {
        try {
            leadercc_sync_catalog_games($conn, $out);
            if (!$includeDisabled && function_exists('leadercc_game_is_enabled')) {
                $filtered = [];
                foreach ($out as $game) {
                    $gid = (string) ($game['gameId'] ?? '');
                    if ($gid !== '' && leadercc_game_is_enabled($conn, $gid)) {
                        $filtered[] = $game;
                    }
                }
                $out = $filtered;
            }
        } catch (Throwable $e) {
            leadercc_log('catalog_visibility_filter_failed', ['error' => $e->getMessage()]);
        }
    }

    usort($out, static function (array $a, array $b): int {
        $ai = (int) ($a['gameId'] ?? 0);
        $bi = (int) ($b['gameId'] ?? 0);
        if ($ai === $bi) {
            return strcmp((string) ($a['gameId'] ?? ''), (string) ($b['gameId'] ?? ''));
        }
        return $ai <=> $bi;
    });

    return $out;
}

function leadercc_find_catalog_game(string $gameId, ?mysqli $conn = null): ?array
{
    $gameId = trim($gameId);
    if ($gameId === '') {
        return null;
    }
    foreach (leadercc_fetch_catalog($conn, true) as $game) {
        if ((string) ($game['gameId'] ?? '') === $gameId) {
            return $game;
        }
    }
    return null;
}

/**
 * Pick base game URL for mode: full-screen|full, hd|hd-half, half|half-screen.
 */
function leadercc_pick_game_base_url(array $game, string $mode): string
{
    $mode = strtolower(trim($mode));
    $mode = str_replace(['_', ' '], '-', $mode);

    $full = trim((string) ($game['full_url'] ?? ''));
    $hd = trim((string) ($game['hd_url'] ?? ''));
    $half = trim((string) ($game['half_url'] ?? ''));

    if (in_array($mode, ['half', 'half-screen', 'halfscreen'], true)) {
        return $half !== '' ? $half : ($hd !== '' ? $hd : $full);
    }
    if (in_array($mode, ['hd', 'hd-half', 'hdhalf', 'medium'], true)) {
        return $hd !== '' ? $hd : ($half !== '' ? $half : $full);
    }
    // full-screen / full / fullscreen / default
    return $full !== '' ? $full : ($hd !== '' ? $hd : $half);
}

/**
 * Docs: https://games.../index.html?uid=&token=&lang=&roomid=
 * Language codes: en-US, ar-EG, zh-CN, … (see LeaderCC Appendix 5)
 */
function leadercc_normalize_lang(string $lang): string
{
    $lang = trim(str_replace('_', '-', $lang));
    if ($lang === '') {
        return 'en-US';
    }

    // Already a full locale?
    $known = [
        'zh-CN', 'zh-TW', 'en-US', 'ja-JP', 'vi-VN', 'th-TH', 'ms-MY', 'hi-IN',
        'id-ID', 'ar-EG', 'pt-PT', 'es-ES', 'tr-TR', 'ru-RU', 'ko-KR', 'ur-PK',
        'fa-IR', 'de-DE', 'it-IT', 'cs-CZ', 'fr-FR', 'ne-NP', 'bn-BD', 'tl-PH', 'uz-UZ',
    ];
    foreach ($known as $code) {
        if (strcasecmp($lang, $code) === 0) {
            return $code;
        }
    }

    $primary = strtolower(explode('-', $lang)[0]);
    $map = [
        'en' => 'en-US',
        'ar' => 'ar-EG',
        'zh' => 'zh-CN',
        'cn' => 'zh-CN',
        'tw' => 'zh-TW',
        'ja' => 'ja-JP',
        'jp' => 'ja-JP',
        'vi' => 'vi-VN',
        'th' => 'th-TH',
        'ms' => 'ms-MY',
        'hi' => 'hi-IN',
        'id' => 'id-ID',
        'pt' => 'pt-PT',
        'es' => 'es-ES',
        'tr' => 'tr-TR',
        'ru' => 'ru-RU',
        'ko' => 'ko-KR',
        'ur' => 'ur-PK',
        'fa' => 'fa-IR',
        'de' => 'de-DE',
        'it' => 'it-IT',
        'cs' => 'cs-CZ',
        'fr' => 'fr-FR',
        'ne' => 'ne-NP',
        'bn' => 'bn-BD',
        'tl' => 'tl-PH',
        'fil' => 'tl-PH',
        'uz' => 'uz-UZ',
    ];

    return $map[$primary] ?? 'en-US';
}

function leadercc_build_launch_url(string $baseUrl, string $uid, string $token, string $lang, string $roomId): string
{
    $baseUrl = trim($baseUrl);
    if ($baseUrl === '') {
        throw new RuntimeException('Game URL unavailable');
    }

    $parts = parse_url($baseUrl);
    if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
        throw new RuntimeException('Invalid game URL');
    }

    $query = [];
    if (!empty($parts['query'])) {
        parse_str((string) $parts['query'], $query);
    }
    $query['uid'] = $uid;
    $query['token'] = $token;
    $query['lang'] = leadercc_normalize_lang($lang);
    $query['roomid'] = $roomId !== '' ? $roomId : '0';

    $path = (string) ($parts['path'] ?? '/');
    $rebuilt = $parts['scheme'] . '://' . $parts['host']
        . (isset($parts['port']) ? ':' . $parts['port'] : '')
        . $path
        . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    if (!empty($parts['fragment'])) {
        $rebuilt .= '#' . $parts['fragment'];
    }
    return $rebuilt;
}

/**
 * Token for launch: fixed test_token for test_uid, otherwise minted session token.
 */
function leadercc_issue_launch_token(string $uid): array
{
    $uid = trim($uid);
    $cfg = leadercc_config();
    $testUid = trim((string) ($cfg['test_uid'] ?? ''));
    $testToken = trim((string) ($cfg['test_token'] ?? ''));

    if ($testUid !== '' && $testToken !== '' && hash_equals($testUid, $uid)) {
        return [
            'token' => $testToken,
            'expires_in' => (int) ($cfg['session_ttl_seconds'] ?? 86400),
            'expires_at' => time() + (int) ($cfg['session_ttl_seconds'] ?? 86400),
            'source' => 'test',
        ];
    }

    if (!preg_match('/^[1-9][0-9]*$/', $uid)) {
        throw new RuntimeException('Invalid user id');
    }
    $minted = leadercc_mint_session_token((int) $uid);
    $minted['source'] = 'session';
    return $minted;
}

/**
 * Apply signed coin delta. coin > 0 credit, coin < 0 debit.
 * Dedupes on orderId via leadercc_orders unique key.
 *
 * @return array{ok:bool,errorCode?:int,coin?:int,message?:string}
 */
function leadercc_apply_coin_delta(
    mysqli $conn,
    int $userId,
    string $orderId,
    float $coinDelta,
    string $gameId = '',
    string $roomId = '',
    string $orderType = '',
    string $endpoint = 'update_coin',
    string $roundId = ''
): array {
    $orderId = trim($orderId);
    if ($orderId === '' || strlen($orderId) > 128) {
        return ['ok' => false, 'errorCode' => LEADERCC_PARAM, 'message' => 'invalid orderId'];
    }
    if (!is_finite($coinDelta) || abs($coinDelta) < 0.0001) {
        return ['ok' => false, 'errorCode' => LEADERCC_PARAM, 'message' => 'invalid coin'];
    }

    $deltaStr = number_format($coinDelta, 2, '.', '');
    @$conn->query('SET SESSION innodb_lock_wait_timeout = 3');
    leadercc_ensure_schema($conn);
    leadercc_ensure_user_coins_row($conn, $userId);

    try {
        $conn->begin_transaction();

        $existing = $conn->prepare(
            'SELECT balance_after FROM leadercc_orders WHERE order_id = ? LIMIT 1 FOR UPDATE'
        );
        if ($existing) {
            $existing->bind_param('s', $orderId);
            $existing->execute();
            $exRow = $existing->get_result()->fetch_assoc();
            $existing->close();
            if ($exRow) {
                $conn->commit();
                $coin = leadercc_gold_to_coin_int(leadercc_format_gold_decimal($exRow['balance_after']) ?? '0');
                return [
                    'ok' => false,
                    'errorCode' => LEADERCC_REPEAT,
                    'coin' => $coin,
                    'message' => 'repeat order',
                ];
            }
        }

        $gold = leadercc_get_canonical_gold($conn, $userId, true);
        if ($gold === null) {
            $conn->rollback();
            return ['ok' => false, 'errorCode' => LEADERCC_PARAM, 'message' => 'wallet unavailable'];
        }

        if ($coinDelta < 0) {
            $absStr = number_format(abs($coinDelta), 2, '.', '');
            $upd = $conn->prepare(
                'UPDATE user_coins
                 SET gold_coins = COALESCE(gold_coins, 0) - ?, updated_at = NOW()
                 WHERE user_id = ? AND COALESCE(gold_coins, 0) >= ?'
            );
            if (!$upd) {
                throw new RuntimeException('Failed to prepare debit');
            }
            $upd->bind_param('sis', $absStr, $userId, $absStr);
            $upd->execute();
            if ($upd->affected_rows <= 0) {
                $upd->close();
                $conn->rollback();
                $current = leadercc_get_canonical_gold($conn, $userId) ?? '0.00';
                return [
                    'ok' => false,
                    'errorCode' => LEADERCC_INSUFFICIENT,
                    'coin' => leadercc_gold_to_coin_int($current),
                    'message' => 'insufficient gold coins',
                ];
            }
            $upd->close();
        } else {
            require_once dirname(__DIR__, 2) . '/public/game_payout_guard.php';
            $roundId = trim($roundId);
            $stake = 0.0;
            $paid = 0.0;
            $seconds = (int) game_payout_recent_stake_seconds();
            if ($roundId !== '') {
                $stakeSql = 'SELECT
                        COALESCE(SUM(CASE WHEN coin_delta < 0 THEN -coin_delta ELSE 0 END), 0) AS stake,
                        COALESCE(SUM(CASE WHEN coin_delta > 0 THEN coin_delta ELSE 0 END), 0) AS paid
                     FROM leadercc_orders
                     WHERE user_id = ? AND game_id = ? AND round_id = ? AND order_id <> ?';
                $stakeStmt = $conn->prepare($stakeSql);
                if ($stakeStmt) {
                    $stakeStmt->bind_param('isss', $userId, $gameId, $roundId, $orderId);
                    $stakeStmt->execute();
                    $stakeRow = $stakeStmt->get_result()->fetch_assoc();
                    $stakeStmt->close();
                    $stake = (float) ($stakeRow['stake'] ?? 0);
                    $paid = (float) ($stakeRow['paid'] ?? 0);
                }
            } else {
                $stakeSql = 'SELECT
                        COALESCE(SUM(CASE WHEN coin_delta < 0 THEN -coin_delta ELSE 0 END), 0) AS stake,
                        COALESCE(SUM(CASE WHEN coin_delta > 0 THEN coin_delta ELSE 0 END), 0) AS paid
                     FROM leadercc_orders
                     WHERE user_id = ? AND game_id = ? AND order_id <> ?
                       AND created_at >= (NOW() - INTERVAL ' . $seconds . ' SECOND)';
                $stakeStmt = $conn->prepare($stakeSql);
                if ($stakeStmt) {
                    $stakeStmt->bind_param('iss', $userId, $gameId, $orderId);
                    $stakeStmt->execute();
                    $stakeRow = $stakeStmt->get_result()->fetch_assoc();
                    $stakeStmt->close();
                    $stake = (float) ($stakeRow['stake'] ?? 0);
                    $paid = (float) ($stakeRow['paid'] ?? 0);
                }
            }
            $payoutCheck = game_payout_check((int) round($stake), (int) round($paid), (int) round($coinDelta), false);
            $allowed = (int) ($payoutCheck['pay'] ?? round($coinDelta));
            if (!empty($payoutCheck['clamped']) && $allowed > 0 && $allowed < (int) round($coinDelta)) {
                leadercc_log('payout_capped', [
                    'user_id' => $userId,
                    'game_id' => $gameId,
                    'round_id' => $roundId,
                    'order_id' => $orderId,
                    'stake' => $stake,
                    'paid' => $paid,
                    'credit' => $coinDelta,
                    'paid_now' => $allowed,
                ]);
                $coinDelta = (float) $allowed;
                $deltaStr = number_format($coinDelta, 2, '.', '');
            }
            if (empty($payoutCheck['ok'])) {
                $conn->rollback();
                leadercc_log('payout_exceeds_stake', [
                    'user_id' => $userId,
                    'game_id' => $gameId,
                    'round_id' => $roundId,
                    'order_id' => $orderId,
                    'stake' => $stake,
                    'paid' => $paid,
                    'credit' => $coinDelta,
                ]);
                return [
                    'ok' => false,
                    'errorCode' => LEADERCC_PARAM,
                    'coin' => leadercc_gold_to_coin_int($gold),
                    'message' => 'payout exceeds stake',
                ];
            }
            $upd = $conn->prepare(
                'UPDATE user_coins
                 SET gold_coins = COALESCE(gold_coins, 0) + ?, updated_at = NOW()
                 WHERE user_id = ?'
            );
            if (!$upd) {
                throw new RuntimeException('Failed to prepare credit');
            }
            $upd->bind_param('si', $deltaStr, $userId);
            if (!$upd->execute() || $upd->affected_rows <= 0) {
                $upd->close();
                throw new RuntimeException('Failed to credit wallet');
            }
            $upd->close();
        }

        $newGold = leadercc_get_canonical_gold($conn, $userId, true);
        if ($newGold === null) {
            throw new RuntimeException('Wallet unreadable after update');
        }

        $sync = $conn->prepare('UPDATE users SET gold_coins = ?, updated_at = NOW() WHERE id = ?');
        if (!$sync) {
            $sync = $conn->prepare('UPDATE users SET gold_coins = ? WHERE id = ?');
        }
        if ($sync) {
            $sync->bind_param('si', $newGold, $userId);
            $sync->execute();
            $sync->close();
        }

        $ins = $conn->prepare(
            'INSERT INTO leadercc_orders
                (order_id, user_id, game_id, room_id, round_id, coin_delta, balance_after, order_type, endpoint)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$ins) {
            throw new RuntimeException('Failed to prepare order insert');
        }
        $roundStored = trim($roundId);
        $ins->bind_param(
            'sisssssss',
            $orderId,
            $userId,
            $gameId,
            $roomId,
            $roundStored,
            $deltaStr,
            $newGold,
            $orderType,
            $endpoint
        );
        if (!$ins->execute()) {
            if ((int) $conn->errno === 1062) {
                $ins->close();
                $conn->rollback();
                $profileGold = leadercc_get_canonical_gold($conn, $userId) ?? '0.00';
                return [
                    'ok' => false,
                    'errorCode' => LEADERCC_REPEAT,
                    'coin' => leadercc_gold_to_coin_int($profileGold),
                    'message' => 'repeat order',
                ];
            }
            $ins->close();
            throw new RuntimeException('Failed to record order');
        }
        $ins->close();

        $conn->commit();
        leadercc_bust_wallet_caches($userId);

        return [
            'ok' => true,
            'errorCode' => LEADERCC_OK,
            'coin' => leadercc_gold_to_coin_int($newGold),
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        leadercc_log('apply_coin_failed', [
            'user_id' => $userId,
            'order_id' => $orderId,
            'coin' => $deltaStr,
            'error' => $e->getMessage(),
        ]);
        return ['ok' => false, 'errorCode' => LEADERCC_PARAM, 'message' => 'update failed'];
    }
}

require_once __DIR__ . '/game_visibility_helper.php';
