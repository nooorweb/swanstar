<?php
/**
 * Lightweight ban / session probe — do NOT use full get_user_info for polling.
 *
 * GET/POST: user_id (users.id or unique_user_id)
 * Optional: device_id / deviceId (Android SSAID / iOS identifierForVendor)
 * Optional: session_token / token (if provided, session_valid is checked)
 *
 * When user OR device is banned → shared mid-session ban JSON (status=banned).
 * When clean → status=success with banned=false.
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
if (!defined('SKIP_BAN_ENFORCE')) {
    define('SKIP_BAN_ENFORCE', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/ban_enforcement_helper.php';
if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: private, max-age=5');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$rawBody = file_get_contents('php://input');
$jsonBody = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
if (!is_array($jsonBody)) {
    $jsonBody = [];
}
$req = array_merge($_GET, $_POST, $jsonBody);

$rawUser = $req['user_id'] ?? $req['unique_user_id'] ?? '';
$userId = 0;
if (function_exists('unique_id_resolve_user_id')) {
    $userId = unique_id_resolve_user_id($conn, $rawUser);
} elseif (is_numeric($rawUser)) {
    $userId = (int) $rawUser;
}

$deviceId = ban_enforce_client_device_id($req);

if ($userId <= 0 && $deviceId === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'user_id or device_id required']);
    exit;
}

$sessionToken = trim((string) (
    $req['session_token'] ?? $req['token'] ?? ''
));

$noCache = isset($req['nocache']) && ($req['nocache'] === '1' || $req['nocache'] === 'true' || $req['nocache'] === 1);
$cacheKey = api_cache_key('ban_status_v3', [
    'user' => $userId,
    'dev' => $deviceId,
    'tok' => $sessionToken !== '' ? substr(hash('sha256', $sessionToken), 0, 16) : '',
    'host' => $_SERVER['HTTP_HOST'] ?? '',
]);

if ($noCache && function_exists('ban_enforce_cache_bypass')) {
    ban_enforce_cache_bypass(true);
}

if (!$noCache && $sessionToken === '') {
    $cached = api_cache_get($cacheKey);
    if ($cached !== null) {
        echo json_encode($cached, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Prefer request device_id; else session last_device_id for this user
$checkDevice = $deviceId;
if ($checkDevice === '' && $userId > 0) {
    $checkDevice = ban_enforce_session_device_id($conn, $userId);
}

$bannedPayload = ban_enforce_check($conn, $userId, $checkDevice !== '' ? $checkDevice : null);

$sessionValid = true;
$sessionReplaced = false;

if ($userId > 0) {
    if (is_file(__DIR__ . '/session_auth_helper.php')) {
        require_once __DIR__ . '/session_auth_helper.php';
    }
    $enforceSingle = function_exists('session_is_single_device_enforced') ? session_is_single_device_enforced($conn) : true;
    if ($enforceSingle) {
        $stSess = $conn->prepare('SELECT api_token, last_device_id FROM users WHERE id = ? LIMIT 1');
        if ($stSess) {
            $stSess->bind_param('i', $userId);
            $stSess->execute();
            $sRow = $stSess->get_result()->fetch_assoc();
            $stSess->close();
            if ($sRow) {
                $dbLastDev = trim((string) ($sRow['last_device_id'] ?? ''));
                $dbApiTok = trim((string) ($sRow['api_token'] ?? ''));

                if (function_exists('session_device_conflict') && session_device_conflict($conn, $dbLastDev, $deviceId)) {
                    $sessionValid = false;
                    $sessionReplaced = true;
                } elseif ($sessionToken !== '' && $dbApiTok !== '' && $sessionToken !== $dbApiTok) {
                    if (!function_exists('session_is_token_recently_valid') || !session_is_token_recently_valid($userId, $sessionToken)) {
                        $sessionValid = false;
                        $sessionReplaced = true;
                    }
                }
            }
        }
    }
}

if ($bannedPayload !== null) {
    $bannedPayload['session_valid'] = $sessionValid;
    if ($userId > 0) {
        $bannedPayload['user_id'] = $userId;
        if (isset($bannedPayload['ban_details']) && is_array($bannedPayload['ban_details'])) {
            $bannedPayload['ban_details']['user_id'] = $userId;
        }
    }
    if ($sessionToken === '') {
        api_cache_set($cacheKey, $bannedPayload, 10);
    }
    echo json_encode($bannedPayload, JSON_UNESCAPED_UNICODE);
    exit;
}

// Clean — confirm user exists when user_id was provided
$uniqueUserId = '';
if ($userId > 0) {
    $stmt = $conn->prepare('SELECT id, unique_user_id FROM users WHERE id = ? LIMIT 1');
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'query failed']);
        exit;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        exit;
    }
    $uniqueUserId = (string) ($row['unique_user_id'] ?? '');
}

$payload = [
    'status' => 'success',
    'user_id' => $userId > 0 ? $userId : null,
    'unique_user_id' => $uniqueUserId,
    'banned' => false,
    'is_banned' => false,
    'device_banned' => false,
    'ban_type' => null,
    'message' => $sessionReplaced ? (defined('SESSION_REPLACED_MESSAGE') ? SESSION_REPLACED_MESSAGE : 'Someone has logged in with another device') : null,
    'reason' => $sessionReplaced ? (defined('SESSION_REPLACED_MESSAGE') ? SESSION_REPLACED_MESSAGE : 'Someone has logged in with another device') : null,
    'ban_reason' => null,
    'ban_expires_at' => null,
    'banned_at' => null,
    'session_valid' => $sessionValid,
    'code' => $sessionReplaced ? 'session_replaced' : null,
    'action' => $sessionReplaced ? 'force_logout' : null,
];

if ($sessionToken === '' && !$sessionReplaced) {
    api_cache_set($cacheKey, $payload, 10);
}

echo json_encode($payload, JSON_UNESCAPED_UNICODE);
