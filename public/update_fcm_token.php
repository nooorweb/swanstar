<?php
/**
 * Update / save FCM device token for a user (overwrite latest).
 * POST JSON or form:
 *   user_id (int) optional when Authorization Bearer is the user's api_token
 *   fcm_token (string) required — empty string clears token
 *
 * Auth:
 *   Authorization: Bearer <user api_token>  → saves for that user (preferred)
 *   Authorization: Bearer <API_TOKEN> + body user_id
 *   No Authorization (legacy) + body user_id
 *
 * Aliases: also works as save_fcm_token.php
 */
define('SKIP_SESSION', true);
include __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'POST only']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$fcmHelper = __DIR__ . '/fcm_send_helper.php';
if (is_file($fcmHelper)) {
    include_once $fcmHelper;
}
$sessionHelper = __DIR__ . '/session_auth_helper.php';
if (is_file($sessionHelper)) {
    include_once $sessionHelper;
}

$headers = function_exists('getallheaders') ? getallheaders() : [];
if (!is_array($headers)) {
    $headers = [];
}
$authHeader = '';
foreach ($headers as $k => $v) {
    if (strtolower((string) $k) === 'authorization') {
        $authHeader = trim((string) $v);
        break;
    }
}
if ($authHeader === '' && !empty($_SERVER['HTTP_AUTHORIZATION'])) {
    $authHeader = trim((string) $_SERVER['HTTP_AUTHORIZATION']);
}
$bearer = '';
if (stripos($authHeader, 'Bearer ') === 0) {
    $bearer = trim(substr($authHeader, 7));
}

$bodyUserId = (int) ($input['user_id'] ?? $input['id'] ?? 0);
$fcmToken = trim((string) ($input['fcm_token'] ?? $input['token'] ?? $input['device_token'] ?? ''));

global $API_TOKEN;
$authOk = false;
$resolvedUserId = 0;

// Prefer identity from the user's session api_token (Flutter Bearer).
if ($bearer !== '') {
    $chk = $conn->prepare('SELECT id FROM users WHERE api_token = ? LIMIT 1');
    if ($chk) {
        $chk->bind_param('s', $bearer);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        $chk->close();
        if ($row) {
            $resolvedUserId = (int) $row['id'];
            $authOk = true;
        }
    }
    if (!$authOk && !empty($API_TOKEN) && hash_equals((string) $API_TOKEN, $bearer)) {
        $authOk = true;
    }
    if (!$authOk && $bodyUserId > 0) {
        $resolvedBody = function_exists('fcm_resolve_user_id')
            ? fcm_resolve_user_id($conn, $bodyUserId)
            : $bodyUserId;
        if ($resolvedBody > 0) {
            $chkUser = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            if ($chkUser) {
                $chkUser->bind_param('i', $resolvedBody);
                $chkUser->execute();
                if ($chkUser->get_result()->fetch_assoc()) {
                    $authOk = true;
                    $resolvedUserId = $resolvedBody;
                }
                $chkUser->close();
            }
        }
    }
} else {
    // Older app builds that only send user_id + fcm_token.
    $authOk = true;
}

if (!$authOk) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

// Body user_id may be unique_user_id — resolve to users.id.
$userId = $resolvedUserId;
if ($bodyUserId > 0) {
    $resolvedBody = function_exists('fcm_resolve_user_id')
        ? fcm_resolve_user_id($conn, $bodyUserId)
        : $bodyUserId;
    if ($resolvedUserId > 0 && $resolvedBody > 0 && $resolvedBody !== $resolvedUserId) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'user_id does not match Authorization token']);
        exit;
    }
    if ($userId <= 0) {
        $userId = $resolvedBody > 0 ? $resolvedBody : $bodyUserId;
    }
}

if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'user_id required']);
    exit;
}

// If fcmToken is changing to a new device token and previous device wasn't notified yet:
if ($fcmToken !== '') {
    $prevFcm = '';
    $pStmt = $conn->prepare('SELECT fcm_token FROM users WHERE id = ? LIMIT 1');
    if ($pStmt) {
        $pStmt->bind_param('i', $userId);
        $pStmt->execute();
        $pRow = $pStmt->get_result()->fetch_assoc();
        $pStmt->close();
        $prevFcm = trim((string) ($pRow['fcm_token'] ?? ''));
    }
    $enforceSingle = function_exists('session_is_single_device_enforced') ? session_is_single_device_enforced($conn) : false;
    if ($enforceSingle && $prevFcm !== '' && $fcmToken !== $prevFcm && function_exists('session_notify_previous_device')) {
        if (!function_exists('session_was_recently_notified') || !session_was_recently_notified($userId)) {
            session_notify_previous_device($prevFcm, $userId);
            if (function_exists('session_record_recent_notification')) {
                session_record_recent_notification($userId);
            }
        }
    }
}

if (function_exists('fcm_save_user_token')) {
    $saved = fcm_save_user_token($conn, $userId, $fcmToken);
    if (empty($saved['ok'])) {
        $code = ($saved['message'] ?? '') === 'User not found' ? 404 : 500;
        http_response_code($code);
        echo json_encode(['status' => 'error', 'message' => $saved['message'] ?? 'Failed to update FCM token']);
        exit;
    }
    echo json_encode([
        'status' => 'success',
        'message' => $saved['message'],
        'data' => [
            'user_id' => (int) $saved['user_id'],
            'has_token' => !empty($saved['has_token']),
        ],
    ]);
    exit;
}

// Fallback if helper missing
if (function_exists('fcm_ensure_users_token_column')) {
    if (!fcm_ensure_users_token_column($conn)) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'fcm_token column not available']);
        exit;
    }
}

$exists = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
$exists->bind_param('i', $userId);
$exists->execute();
$user = $exists->get_result()->fetch_assoc();
$exists->close();
if (!$user) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'User not found']);
    exit;
}

$tokenOrNull = ($fcmToken === '') ? null : $fcmToken;
if ($tokenOrNull === null) {
    $upd = $conn->prepare('UPDATE users SET fcm_token = NULL WHERE id = ?');
    $upd->bind_param('i', $userId);
} else {
    $upd = $conn->prepare('UPDATE users SET fcm_token = ? WHERE id = ?');
    $upd->bind_param('si', $tokenOrNull, $userId);
}

if (!$upd || !$upd->execute()) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to update FCM token']);
    exit;
}
$upd->close();

echo json_encode([
    'status' => 'success',
    'message' => $tokenOrNull === null ? 'FCM token cleared' : 'FCM token updated',
    'data' => [
        'user_id' => $userId,
        'has_token' => $tokenOrNull !== null,
    ],
]);
