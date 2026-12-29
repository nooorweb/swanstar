<?php
/**
 * WaveGames H5 integration helpers (HivePlay / SUD / Fahswe untouched).
 */
declare(strict_types=1);

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

$wavegamesRoot = __DIR__;

if (
    (!isset($conn) || !($conn instanceof mysqli))
    && empty($GLOBALS['WAVEGAMES_SKIP_DB_BOOTSTRAP'])
    && !defined('WAVEGAMES_SKIP_DB_BOOTSTRAP')
) {
    $configPhp = dirname(__DIR__, 2) . '/public/config.php';
    if (is_readable($configPhp)) {
        require_once $configPhp;
    }
}

function wavegames_file_config(): array
{
    static $fileConfig = null;
    if ($fileConfig !== null) {
        return $fileConfig;
    }

    $defaults = [
        'enabled' => false,
        'is_test' => false,
        'production_app_key' => '<CHANGE_ME>',
        'testing_app_key' => '<CHANGE_ME>',
        'jwt_secret' => '',
        'jwt_ttl_seconds' => 86400,
        'listing_api' => 'https://my.wavegames.online/admin/game/list',
        'frontend_base' => 'https://wavegames.online',
        'allowlist_game_ids' => ['1', '8', '16', '54', '77', '80', '81'],
        'disabled_game_ids' => [],
        'sheet_height_overrides' => [],
    ];

    $exampleFile = __DIR__ . '/wavegames_config.example.php';
    if (is_readable($exampleFile)) {
        $fromExample = require $exampleFile;
        if (is_array($fromExample)) {
            $defaults = array_merge($defaults, $fromExample);
        }
    }

    $localFile = __DIR__ . '/wavegames_config.local.php';
    if (is_readable($localFile)) {
        $fromLocal = require $localFile;
        if (is_array($fromLocal)) {
            $defaults = array_merge($defaults, $fromLocal);
        }
    }

    $envMap = [
        'WAVEGAMES_ENABLED' => 'enabled',
        'WAVEGAMES_IS_TEST' => 'is_test',
        'WAVEGAMES_APP_KEY' => 'production_app_key',
        'WAVEGAMES_JWT_SECRET' => 'jwt_secret',
        'WAVEGAMES_LISTING_API' => 'listing_api',
        'WAVEGAMES_FRONTEND_BASE' => 'frontend_base',
    ];
    foreach ($envMap as $envName => $key) {
        $value = getenv($envName);
        if ($value === false || trim((string) $value) === '') {
            continue;
        }
        if (in_array($key, ['enabled', 'is_test'], true)) {
            $defaults[$key] = !in_array(strtolower(trim((string) $value)), ['0', 'false', 'no', 'off'], true);
        } else {
            $defaults[$key] = trim((string) $value);
        }
    }

    $defaults['frontend_base'] = rtrim((string) $defaults['frontend_base'], '/');
    $defaults['listing_api'] = rtrim((string) $defaults['listing_api'], '/');
    $fileConfig = $defaults;
    return $fileConfig;
}

function wavegames_config(): array
{
    return wavegames_file_config();
}

function wavegames_app_key(): string
{
    $cfg = wavegames_config();
    if (!empty($cfg['is_test'])) {
        $key = trim((string) ($cfg['testing_app_key'] ?? ''));
        if ($key !== '') {
            return $key;
        }
    }
    $key = trim((string) ($cfg['production_app_key'] ?? ''));
    if ($key === '') {
        wavegames_error('WaveGames app key not configured', 500);
    }
    return $key;
}

function wavegames_provider_enabled(?mysqli $conn = null): bool
{
    $env = getenv('WAVEGAMES_ENABLED');
    if ($env !== false && trim((string) $env) !== '') {
        return !in_array(strtolower(trim((string) $env)), ['0', 'false', 'no', 'off'], true);
    }

    if ($conn instanceof mysqli && function_exists('wavegames_get_setting')) {
        try {
            $dbValue = wavegames_get_setting($conn, 'provider_enabled');
            if ($dbValue !== null && $dbValue !== '') {
                return !in_array(strtolower(trim($dbValue)), ['0', 'false', 'no', 'off'], true);
            }
        } catch (Throwable $e) {
            // Fall through to file config.
        }
    } elseif (!($conn instanceof mysqli)) {
        global $conn;
        if ($conn instanceof mysqli && function_exists('wavegames_get_setting')) {
            try {
                $dbValue = wavegames_get_setting($conn, 'provider_enabled');
                if ($dbValue !== null && $dbValue !== '') {
                    return !in_array(strtolower(trim($dbValue)), ['0', 'false', 'no', 'off'], true);
                }
            } catch (Throwable $e) {
            }
        }
    }

    return (bool) (wavegames_config()['enabled'] ?? false);
}

function wavegames_json_response(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($status);
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function wavegames_error(string $message, int $status = 400, array $extra = []): void
{
    wavegames_json_response(array_merge([
        'status' => 'error',
        'message' => $message,
        'provider' => 'wavegames',
    ], $extra), $status);
}

function wavegames_wallet_error(string $message, int $status, array $extra = []): void
{
    wavegames_json_response(array_merge([
        'success' => false,
        'message' => $message,
    ], $extra), $status);
}

function wavegames_apply_cors(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

    if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'OPTIONS') === 0) {
        http_response_code(204);
        exit;
    }
}

function wavegames_require_post(): void
{
    if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'POST') !== 0) {
        wavegames_error('POST required', 405);
    }
}

function wavegames_require_get(): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') {
        wavegames_wallet_error('GET required', 405);
    }
}

function wavegames_raw_body(): string
{
    static $raw = null;
    if ($raw === null) {
        $raw = (string) file_get_contents('php://input');
    }
    return $raw;
}

function wavegames_read_json_body(): array
{
    $raw = wavegames_raw_body();
    if (trim($raw) === '') {
        return is_array($_POST) ? $_POST : [];
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    $parsed = [];
    parse_str($raw, $parsed);
    return is_array($parsed) ? $parsed : [];
}

function wavegames_log(string $event, array $context = []): void
{
    $logDir = dirname(__DIR__, 2) . '/public/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    if (isset($context['jwt_secret'])) {
        unset($context['jwt_secret']);
    }
    if (isset($context['token'])) {
        $context['token'] = substr((string) $context['token'], 0, 16) . '…';
    }
    $entry = [
        'time' => date('Y-m-d H:i:s'),
        'event' => $event,
        'context' => $context,
    ];
    @file_put_contents(
        $logDir . '/wavegames.log',
        json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}

function wavegames_db(): mysqli
{
    global $conn;
    if (!isset($conn) || !($conn instanceof mysqli)) {
        wavegames_error('Database unavailable', 500);
    }
    return $conn;
}

function wavegames_pick(array $source, array $keys, $default = null)
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $source) && $source[$key] !== null && $source[$key] !== '') {
            return $source[$key];
        }
    }
    return $default;
}

function wavegames_b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function wavegames_b64url_decode(string $data): string
{
    $remainder = strlen($data) % 4;
    if ($remainder > 0) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    $decoded = base64_decode(strtr($data, '-_', '+/'), true);
    return $decoded === false ? '' : $decoded;
}

function wavegames_require_jwt_secret(): string
{
    $secret = trim((string) (wavegames_config()['jwt_secret'] ?? ''));
    if ($secret === '') {
        wavegames_error('WaveGames jwt_secret not configured on server', 500);
    }
    return $secret;
}

/**
 * Mint HS256 JWT with claim sub = user id (server-side only).
 */
function wavegames_mint_jwt(string $userId, ?int $ttlSeconds = null): array
{
    $secret = wavegames_require_jwt_secret();
    $ttl = $ttlSeconds ?? (int) (wavegames_config()['jwt_ttl_seconds'] ?? 86400);
    if ($ttl <= 0) {
        $ttl = 86400;
    }
    $now = time();
    $header = wavegames_b64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES));
    $payload = wavegames_b64url_encode(json_encode([
        'sub' => (string) $userId,
        'iat' => $now,
        'exp' => $now + $ttl,
    ], JSON_UNESCAPED_SLASHES));
    $sig = wavegames_b64url_encode(hash_hmac('sha256', $header . '.' . $payload, $secret, true));
    return [
        'token' => $header . '.' . $payload . '.' . $sig,
        'expires_in' => $ttl,
        'expires_at' => $now + $ttl,
    ];
}

/**
 * Verify Bearer tenant JWT. Returns ['ok'=>true,'sub'=>...] or ['ok'=>false,'code'=>...].
 */
function wavegames_verify_jwt(string $token): array
{
    $token = trim($token);
    if ($token === '') {
        return ['ok' => false, 'code' => 401, 'message' => 'Authorization token missing'];
    }

    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return ['ok' => false, 'code' => 233, 'message' => 'Invalid token'];
    }

    [$headerB64, $payloadB64, $sigB64] = $parts;
    $secret = wavegames_require_jwt_secret();
    $expected = wavegames_b64url_encode(hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $secret, true));
    if (!hash_equals($expected, $sigB64)) {
        return ['ok' => false, 'code' => 233, 'message' => 'Invalid token'];
    }

    $payloadJson = wavegames_b64url_decode($payloadB64);
    $payload = json_decode($payloadJson, true);
    if (!is_array($payload)) {
        return ['ok' => false, 'code' => 233, 'message' => 'Invalid token'];
    }

    $exp = isset($payload['exp']) ? (int) $payload['exp'] : 0;
    if ($exp > 0 && time() > $exp) {
        return ['ok' => false, 'code' => 233, 'message' => 'Token expired'];
    }

    $sub = trim((string) ($payload['sub'] ?? ''));
    if ($sub === '') {
        return ['ok' => false, 'code' => 233, 'message' => 'Invalid / missing user in token'];
    }

    return ['ok' => true, 'sub' => $sub, 'payload' => $payload];
}

function wavegames_bearer_token(): string
{
    $header = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $header = (string) $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $header = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } elseif (function_exists('getallheaders')) {
        foreach (getallheaders() as $key => $value) {
            if (strcasecmp((string) $key, 'Authorization') === 0) {
                $header = (string) $value;
                break;
            }
        }
    }

    $header = trim($header);
    if ($header === '') {
        return '';
    }
    if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
        return trim($m[1]);
    }
    return $header;
}

function wavegames_require_auth_user_id(): int
{
    $token = wavegames_bearer_token();
    if ($token === '') {
        wavegames_wallet_error('Authorization token missing', 401);
    }

    $verified = wavegames_verify_jwt($token);
    if (empty($verified['ok'])) {
        $code = (int) ($verified['code'] ?? 233);
        wavegames_wallet_error((string) ($verified['message'] ?? 'Invalid token'), $code);
    }

    $sub = (string) ($verified['sub'] ?? '');
    $userId = wavegames_find_user_id(wavegames_db(), $sub);
    if (!$userId) {
        wavegames_wallet_error('User not found', 404);
    }
    return $userId;
}

function wavegames_find_user_id(mysqli $conn, string $externalUserId): ?int
{
    $externalUserId = trim($externalUserId);
    if ($externalUserId === '') {
        return null;
    }

    if (preg_match('/^[1-9][0-9]*$/', $externalUserId)) {
        $asInt = (int) $externalUserId;
        if ((string) $asInt === $externalUserId) {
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

    if (!function_exists('unique_id_resolve_user_id')) {
        $helper = dirname(__DIR__, 2) . '/public/unique_id_history_helpers.php';
        if (is_readable($helper)) {
            require_once $helper;
        }
    }
    if (function_exists('unique_id_resolve_user_id')) {
        $id = unique_id_resolve_user_id($conn, $externalUserId);
        return $id > 0 ? $id : null;
    }

    $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $externalUserId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['id'] : null;
}

function wavegames_public_host_base(): string
{
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    if ($host === '' || $host === 'localhost' || strpos($host, '127.0.0.1') === 0) {
        // WaveGames dashboard org base URL (prod wallet callbacks).
        return 'https://swanstarvoice.online';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
    return ($https ? 'https' : 'http') . '://' . $host;
}

function wavegames_absolutize_url(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return wavegames_public_host_base() . '/uploads/default_avatar.png';
    }
    if (preg_match('/^https?:\/\//i', $path)) {
        return $path;
    }
    return wavegames_public_host_base() . '/' . ltrim($path, '/');
}

function wavegames_format_gold_decimal($value): ?string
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

function wavegames_gold_to_balance_int(string $gold): int
{
    return (int) floor((float) $gold);
}

function wavegames_ensure_user_coins_row(mysqli $conn, int $userId): bool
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

function wavegames_get_canonical_gold_coins(mysqli $conn, int $userId, bool $forUpdate = false): ?string
{
    if (!wavegames_ensure_user_coins_row($conn, $userId)) {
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

    $walletGold = wavegames_format_gold_decimal($row['gold_coins'] ?? null);

    $sql2 = 'SELECT gold_coins FROM users WHERE id = ? LIMIT 1';
    $stmt2 = $conn->prepare($sql2);
    $usersGold = null;
    if ($stmt2) {
        $stmt2->bind_param('i', $userId);
        if ($stmt2->execute()) {
            $row2 = $stmt2->get_result()->fetch_assoc();
            $usersGold = wavegames_format_gold_decimal($row2['gold_coins'] ?? null);
        }
        $stmt2->close();
    }

    $walletVal = $walletGold !== null ? (float) $walletGold : 0.0;
    $usersVal = $usersGold !== null ? (float) $usersGold : 0.0;

    // user_coins stays as it is after a bet, including zero.
    // Never copy a stale users.gold_coins back into the wallet.

    if ($walletGold === null) {
        return $usersGold;
    }

    if ($usersGold !== null && abs($usersVal - $walletVal) > 0.009) {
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

function wavegames_bust_wallet_caches(int $userId): void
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

function wavegames_get_user_profile(mysqli $conn, int $userId): ?array
{
    $stmt = $conn->prepare('SELECT
            u.id,
            COALESCE(NULLIF(TRIM(u.username), ""), NULLIF(TRIM(u.name), ""), CONCAT("User", u.id)) AS display_name,
            u.profile_url AS avatar_url
        FROM users u
        WHERE u.id = ?
        LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }

    $gold = wavegames_get_canonical_gold_coins($conn, $userId);
    if ($gold === null) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'balance' => wavegames_gold_to_balance_int($gold),
        'name' => (string) $row['display_name'],
        'profilePicture' => wavegames_absolutize_url($row['avatar_url'] ?? ''),
        'gold_coins' => $gold,
    ];
}

function wavegames_format_wallet_data(array $profile): array
{
    return [
        'id' => (int) $profile['id'],
        'balance' => (int) $profile['balance'],
        'name' => (string) $profile['name'],
        'profilePicture' => (string) $profile['profilePicture'],
    ];
}

/**
 * type 1 = place bet (subtract), type 2 = add winnings.
 * balance = gold_coins (same Coin wallet as Fah Swe / HivePlay).
 *
 * @param string $transactionId WaveGames unique id — same tx twice returns success + current balance
 * @param string $gameName      Optional; accepted and stored, never rejected
 */
function wavegames_apply_submit_flow(
    mysqli $conn,
    int $userId,
    float $betAmount,
    int $type,
    string $transactionId = '',
    string $gameName = ''
): array {
    if ($betAmount <= 0 || !is_finite($betAmount)) {
        return ['ok' => false, 'code' => 422, 'message' => 'Invalid betAmount'];
    }
    if ($type !== 1 && $type !== 2) {
        return ['ok' => false, 'code' => 422, 'message' => 'Invalid type'];
    }

    $transactionId = trim($transactionId);
    if (strlen($transactionId) > 191) {
        $transactionId = substr($transactionId, 0, 191);
    }
    $gameName = trim($gameName);
    if (strlen($gameName) > 255) {
        $gameName = substr($gameName, 0, 255);
    }

    $amountStr = number_format($betAmount, 2, '.', '');
    @$conn->query('SET SESSION innodb_lock_wait_timeout = 3');
    wavegames_visibility_ensure_schema($conn);
    wavegames_ensure_user_coins_row($conn, $userId);

    try {
        $conn->begin_transaction();

        // Idempotency: replay same transactionId → success + current balance (no double credit/debit).
        if ($transactionId !== '') {
            $existing = $conn->prepare(
                'SELECT balance_after FROM wavegames_transactions WHERE transaction_id = ? LIMIT 1 FOR UPDATE'
            );
            if ($existing) {
                $existing->bind_param('s', $transactionId);
                $existing->execute();
                $exRow = $existing->get_result()->fetch_assoc();
                $existing->close();
                if ($exRow) {
                    $conn->commit();
                    $profile = wavegames_get_user_profile($conn, $userId);
                    if (!$profile) {
                        return ['ok' => false, 'code' => 404, 'message' => 'User not found'];
                    }
                    $data = wavegames_format_wallet_data($profile);
                    // Prefer ledger snapshot if profile temporarily lags.
                    if (isset($exRow['balance_after'])) {
                        $data['balance'] = (int) $exRow['balance_after'];
                    }
                    wavegames_log('submit_flow_idempotent', [
                        'user_id' => $userId,
                        'type' => $type,
                        'betAmount' => $amountStr,
                        'transactionId' => $transactionId,
                        'balance' => $data['balance'],
                    ]);
                    return ['ok' => true, 'data' => $data, 'idempotent' => true];
                }
            }
        }

        $gold = wavegames_get_canonical_gold_coins($conn, $userId, true);
        if ($gold === null) {
            $conn->rollback();
            return ['ok' => false, 'code' => 404, 'message' => 'User wallet unavailable'];
        }

        if ($type === 1) {
            $upd = $conn->prepare('UPDATE user_coins
                SET gold_coins = COALESCE(gold_coins, 0) - ?, updated_at = NOW()
                WHERE user_id = ? AND COALESCE(gold_coins, 0) >= ?');
            if (!$upd) {
                throw new RuntimeException('Failed to prepare debit');
            }
            $upd->bind_param('sis', $amountStr, $userId, $amountStr);
            $upd->execute();
            if ($upd->affected_rows <= 0) {
                $upd->close();
                $conn->rollback();
                $profile = wavegames_get_user_profile($conn, $userId);
                return [
                    'ok' => false,
                    'code' => 422,
                    'message' => 'Insufficient balance',
                    'data' => $profile ? wavegames_format_wallet_data($profile) : null,
                ];
            }
            $upd->close();
        } else {
            require_once dirname(__DIR__, 2) . '/public/game_payout_guard.php';
            $seconds = (int) game_payout_recent_stake_seconds();
            $stake = 0.0;
            $paid = 0.0;
            if ($gameName !== '') {
                $stakeStmt = $conn->prepare(
                    'SELECT
                        COALESCE(SUM(CASE WHEN type = 1 THEN amount ELSE 0 END), 0) AS stake,
                        COALESCE(SUM(CASE WHEN type = 2 THEN amount ELSE 0 END), 0) AS paid
                     FROM wavegames_transactions
                     WHERE user_id = ? AND game_name = ? AND transaction_id <> ?
                       AND created_at >= (NOW() - INTERVAL ' . $seconds . ' SECOND)'
                );
                if ($stakeStmt) {
                    $stakeStmt->bind_param('iss', $userId, $gameName, $transactionId);
                    $stakeStmt->execute();
                    $stakeRow = $stakeStmt->get_result()->fetch_assoc();
                    $stakeStmt->close();
                    $stake = (float) ($stakeRow['stake'] ?? 0);
                    $paid = (float) ($stakeRow['paid'] ?? 0);
                }
            } else {
                $stakeStmt = $conn->prepare(
                    'SELECT
                        COALESCE(SUM(CASE WHEN type = 1 THEN amount ELSE 0 END), 0) AS stake,
                        COALESCE(SUM(CASE WHEN type = 2 THEN amount ELSE 0 END), 0) AS paid
                     FROM wavegames_transactions
                     WHERE user_id = ? AND transaction_id <> ?
                       AND created_at >= (NOW() - INTERVAL ' . $seconds . ' SECOND)'
                );
                if ($stakeStmt) {
                    $stakeStmt->bind_param('is', $userId, $transactionId);
                    $stakeStmt->execute();
                    $stakeRow = $stakeStmt->get_result()->fetch_assoc();
                    $stakeStmt->close();
                    $stake = (float) ($stakeRow['stake'] ?? 0);
                    $paid = (float) ($stakeRow['paid'] ?? 0);
                }
            }
            $payoutCheck = game_payout_check((int) round($stake), (int) round($paid), (int) round($betAmount), false);
            $allowed = (int) ($payoutCheck['pay'] ?? round($betAmount));
            if (!empty($payoutCheck['clamped']) && $allowed > 0 && $allowed < (int) round($betAmount)) {
                wavegames_log('payout_capped', [
                    'user_id' => $userId,
                    'game_name' => $gameName,
                    'transaction_id' => $transactionId,
                    'stake' => $stake,
                    'paid' => $paid,
                    'credit' => $betAmount,
                    'paid_now' => $allowed,
                ]);
                $betAmount = (float) $allowed;
                $amountStr = number_format($betAmount, 2, '.', '');
            }
            if (empty($payoutCheck['ok'])) {
                $conn->rollback();
                wavegames_log('payout_exceeds_stake', [
                    'user_id' => $userId,
                    'game_name' => $gameName,
                    'transaction_id' => $transactionId,
                    'stake' => $stake,
                    'paid' => $paid,
                    'credit' => $betAmount,
                ]);
                return ['ok' => false, 'code' => 422, 'message' => 'payout exceeds stake'];
            }
            // type=2 credit win — COALESCE so NULL wallets still credit.
            $upd = $conn->prepare('UPDATE user_coins
                SET gold_coins = COALESCE(gold_coins, 0) + ?, updated_at = NOW()
                WHERE user_id = ?');
            if (!$upd) {
                throw new RuntimeException('Failed to prepare credit');
            }
            $upd->bind_param('si', $amountStr, $userId);
            if (!$upd->execute()) {
                $upd->close();
                throw new RuntimeException('Failed to credit wallet');
            }
            if ($upd->affected_rows <= 0) {
                $upd->close();
                throw new RuntimeException('Credit affected 0 rows');
            }
            $upd->close();
        }

        $newGold = wavegames_get_canonical_gold_coins($conn, $userId, true);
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

        $balanceAfter = wavegames_gold_to_balance_int($newGold);

        if ($transactionId !== '') {
            $ins = $conn->prepare(
                'INSERT INTO wavegames_transactions
                    (transaction_id, user_id, type, amount, balance_after, game_name)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            if ($ins) {
                $gameNameParam = $gameName; // may be ''
                $ins->bind_param(
                    'siisis',
                    $transactionId,
                    $userId,
                    $type,
                    $amountStr,
                    $balanceAfter,
                    $gameNameParam
                );
                if (!$ins->execute()) {
                    // Concurrent retry won the unique key — undo our wallet change and replay.
                    if ((int) $conn->errno === 1062) {
                        $ins->close();
                        $conn->rollback();
                        $profile = wavegames_get_user_profile($conn, $userId);
                        if (!$profile) {
                            return ['ok' => false, 'code' => 404, 'message' => 'User not found'];
                        }
                        wavegames_log('submit_flow_idempotent', [
                            'user_id' => $userId,
                            'type' => $type,
                            'betAmount' => $amountStr,
                            'transactionId' => $transactionId,
                            'balance' => (int) $profile['balance'],
                            'race' => true,
                        ]);
                        return [
                            'ok' => true,
                            'data' => wavegames_format_wallet_data($profile),
                            'idempotent' => true,
                        ];
                    }
                    $ins->close();
                    throw new RuntimeException('Failed to record transactionId');
                }
                $ins->close();
            }
        }

        $conn->commit();
        wavegames_bust_wallet_caches($userId);

        $profile = wavegames_get_user_profile($conn, $userId);
        if (!$profile) {
            return ['ok' => false, 'code' => 404, 'message' => 'User not found'];
        }
        $data = wavegames_format_wallet_data($profile);
        wavegames_log('submit_flow_ok', [
            'user_id' => $userId,
            'type' => $type,
            'betAmount' => $amountStr,
            'transactionId' => $transactionId !== '' ? $transactionId : null,
            'gameName' => $gameName !== '' ? $gameName : null,
            'balance' => $data['balance'],
            'gold_coins' => $newGold,
        ]);
        return ['ok' => true, 'data' => $data];
    } catch (Throwable $e) {
        $conn->rollback();
        wavegames_log('submit_flow_failed', [
            'user_id' => $userId,
            'betAmount' => $betAmount,
            'type' => $type,
            'transactionId' => $transactionId !== '' ? $transactionId : null,
            'gameName' => $gameName !== '' ? $gameName : null,
            'error' => $e->getMessage(),
        ]);
        return ['ok' => false, 'code' => 500, 'message' => 'Please try again later'];
    }
}

function wavegames_catalog_cache_path(): string
{
    $dir = dirname(__DIR__, 2) . '/public/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir . '/wavegames_catalog_cache.json';
}

function wavegames_fetch_upstream_listing(): array
{
    $cfg = wavegames_config();
    $appKey = wavegames_app_key();
    $url = (string) $cfg['listing_api'] . '?appKey=' . rawurlencode($appKey);

    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Unable to init WaveGames listing request');
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        // The app can launch from the local catalog cache. Do not tie up a PHP
        // worker for a long time when the provider listing API is unhealthy.
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    // PHP 8.5+: curl_close() is a no-op; handle unset for older runtimes.
    if (PHP_VERSION_ID < 80500) {
        curl_close($ch);
    }

    if ($errno !== 0 || $body === false || $status < 200 || $status >= 300) {
        $cached = wavegames_read_catalog_cache(3600);
        if ($cached !== null) {
            wavegames_log('listing_upstream_failed_using_cache', [
                'http' => $status,
                'errno' => $errno,
            ]);
            return $cached;
        }
        throw new RuntimeException('WaveGames listing unavailable');
    }

    $decoded = json_decode((string) $body, true);
    if (!is_array($decoded) || empty($decoded['success'])) {
        throw new RuntimeException('WaveGames listing response invalid');
    }

    $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
    @file_put_contents(wavegames_catalog_cache_path(), json_encode([
        'saved_at' => time(),
        'data' => $data,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    return $data;
}

function wavegames_read_catalog_cache(int $maxAge = 300): ?array
{
    $path = wavegames_catalog_cache_path();
    if (!is_readable($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded['data']) || !is_array($decoded['data'])) {
        return null;
    }
    $age = time() - (int) ($decoded['saved_at'] ?? 0);
    if ($age < 0 || $age > $maxAge) {
        return null;
    }
    return $decoded['data'];
}

function wavegames_half_mode_ids(array $upstream): array
{
    $ids = [];
    foreach (($upstream['halfModeGames'] ?? []) as $game) {
        if (!is_array($game)) {
            continue;
        }
        $id = trim((string) ($game['gameId'] ?? $game['id'] ?? ''));
        if ($id !== '') {
            $ids[$id] = true;
        }
    }
    return $ids;
}

function wavegames_build_url_template(string $slug, string $gameId, string $embed, string $appKey): string
{
    $base = rtrim((string) (wavegames_config()['frontend_base'] ?? 'https://wavegames.online'), '/');
    return $base . '/games/' . rawurlencode($slug)
        . '?appKey=' . rawurlencode($appKey)
        . '&gameId=' . rawurlencode($gameId)
        . '&embed=' . rawurlencode($embed)
        . '&token={token}';
}

function wavegames_normalize_catalog_games(array $upstream): array
{
    $cfg = wavegames_config();
    $appKey = wavegames_app_key();
    $allowlist = array_map('strval', (array) ($cfg['allowlist_game_ids'] ?? []));
    $disabled = array_map('strval', (array) ($cfg['disabled_game_ids'] ?? []));
    $heightOverrides = (array) ($cfg['sheet_height_overrides'] ?? []);
    $halfIds = wavegames_half_mode_ids($upstream);
    $games = is_array($upstream['games'] ?? null) ? $upstream['games'] : [];
    $out = [];

    foreach ($games as $game) {
        if (!is_array($game)) {
            continue;
        }
        $gameId = trim((string) ($game['gameId'] ?? $game['id'] ?? ''));
        if ($gameId === '') {
            continue;
        }
        if ($allowlist !== [] && !in_array($gameId, $allowlist, true)) {
            continue;
        }

        $slug = trim((string) ($game['routeSlug'] ?? $game['slug'] ?? ''));
        if ($slug === '') {
            $path = (string) ($game['urls']['path'] ?? '');
            $slug = trim(basename($path), '/');
        }
        if ($slug === '') {
            continue;
        }

        $name = trim((string) ($game['name'] ?? ''));
        if ($name === '') {
            $name = 'Game ' . $gameId;
        }

        $enabled = !in_array($gameId, $disabled, true)
            && (($game['status'] ?? 'active') === 'active')
            && !empty($game['playable']);

        $supportsHalf = isset($halfIds[$gameId]);
        // Greedy (and any full-only titles): WaveGames halfUrl may still say embed=full.
        $halfUrl = (string) ($game['urls']['halfUrl'] ?? '');
        if ($supportsHalf && $halfUrl !== '' && strpos($halfUrl, 'embed=full') !== false && strpos($halfUrl, 'embed=half') === false) {
            $supportsHalf = false;
        }

        $height = (int) ($game['suggestedSheetHeightPercent']
            ?? $game['halfModeSheetHeightPercent']
            ?? $game['fullModeSheetHeightPercent']
            ?? 60);
        if (isset($heightOverrides[$gameId])) {
            $height = (int) $heightOverrides[$gameId];
        }
        if ($height <= 0) {
            $height = 60;
        }

        $iconUrl = (string) ($game['images']['listing'] ?? $game['iconUrl'] ?? '');
        $urlTemplateFull = wavegames_build_url_template($slug, $gameId, 'full', $appKey);
        $urlTemplateHalf = $supportsHalf
            ? wavegames_build_url_template($slug, $gameId, 'half', $appKey)
            : $urlTemplateFull;

        if (!$enabled) {
            continue;
        }

        $out[] = [
            'gameId' => $gameId,
            'name' => $name,
            'slug' => $slug,
            'enabled' => true,
            'supportsHalf' => $supportsHalf,
            'suggestedSheetHeightPercent' => $height,
            'iconUrl' => $iconUrl,
            'urlTemplateHalf' => $urlTemplateHalf,
            'urlTemplateFull' => $urlTemplateFull,
        ];
    }

    return $out;
}

function wavegames_fetch_catalog(
    ?mysqli $conn = null,
    bool $includeDisabled = false,
    bool $syncCatalog = true
): array
{
    // Cache-first is important here: this function is also used by the game
    // session endpoint. Previously every game launch waited for the external
    // listing API, adding as much as 12 seconds when that service was slow.
    // Session launches may safely use the last daily catalog snapshot; the
    // catalog endpoint still refreshes after five minutes.
    $cacheMaxAge = $syncCatalog ? 300 : 86400;
    $upstream = wavegames_read_catalog_cache($cacheMaxAge);
    if ($upstream === null) {
        try {
            $upstream = wavegames_fetch_upstream_listing();
        } catch (Throwable $e) {
            $cached = wavegames_read_catalog_cache(86400);
            if ($cached === null) {
                throw $e;
            }
            wavegames_log('catalog_using_stale_cache', ['error' => $e->getMessage()]);
            $upstream = $cached;
        }
    }
    $games = wavegames_normalize_catalog_games($upstream);

    if (!($conn instanceof mysqli)) {
        global $conn;
    }
    if ($conn instanceof mysqli && function_exists('wavegames_apply_db_visibility')) {
        return wavegames_apply_db_visibility($conn, $games, $includeDisabled, $syncCatalog);
    }
    return $games;
}

function wavegames_find_catalog_game(string $gameId, string $slug = ''): ?array
{
    $games = wavegames_fetch_catalog();
    foreach ($games as $game) {
        $gid = (string) ($game['gameId'] ?? '');
        $gslug = (string) ($game['slug'] ?? '');
        if ($gameId !== '' && $gid === $gameId) {
            return $game;
        }
        if ($slug !== '' && $gslug === $slug) {
            return $game;
        }
    }
    return null;
}

function wavegames_fill_launch_url(string $template, string $token, string $embed = ''): string
{
    $url = str_replace('{token}', rawurlencode($token), $template);
    if ($embed !== '' && strpos($url, '{embed}') !== false) {
        $url = str_replace('{embed}', rawurlencode($embed), $url);
    }
    return $url;
}

require_once __DIR__ . '/game_visibility_helper.php';
