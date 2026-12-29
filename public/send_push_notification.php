<?php
/**
 * Send push notification to a user by user_id (reads users.fcm_token).
 * POST JSON:
 *   user_id / receiver_id (int) required
 *   title (string) required
 *   body / message (string) required
 *   data (object) optional
 *
 * Auth:
 *   Authorization: Bearer <API_TOKEN>
 *   OR body api_token / token matching API_TOKEN
 */
define('SKIP_SESSION', true);
include __DIR__ . '/config.php';

$fcmConfig = __DIR__ . '/fcm_config.php';
if (is_file($fcmConfig)) {
    include_once $fcmConfig;
}
include_once __DIR__ . '/fcm_send_helper.php';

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
$bodyToken = trim((string) ($input['api_token'] ?? $input['token'] ?? ''));

global $API_TOKEN;
$expected = (string) ($API_TOKEN ?? '');
$authOk = false;
if ($expected !== '') {
    if ($bearer !== '' && hash_equals($expected, $bearer)) {
        $authOk = true;
    } elseif ($bodyToken !== '' && hash_equals($expected, $bodyToken)) {
        $authOk = true;
    }
} else {
    $authOk = true;
}

if (!$authOk) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$userId = (int) ($input['user_id'] ?? $input['receiver_id'] ?? $input['to_user_id'] ?? 0);
$title = trim((string) ($input['title'] ?? ''));
$body = trim((string) ($input['body'] ?? $input['message'] ?? ''));
$data = $input['data'] ?? [];
if (!is_array($data)) {
    $data = [];
}

if ($userId <= 0 || $title === '' || $body === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'user_id, title and body are required']);
    exit;
}

if (!function_exists('send_fcm_to_user')) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'FCM helper missing']);
    exit;
}

$result = send_fcm_to_user($conn, $userId, $title, $body, $data);
$sent = !empty($result['sent']);
$ok = !empty($result['success']);

// Endpoint is healthy even when device token is missing/invalid — report that clearly.
echo json_encode([
    'status' => $ok ? 'success' : 'error',
    'message' => $result['message'] ?? '',
    'sent' => $sent,
    'data' => [
        'user_id' => $userId,
        'fcm' => $result['response'] ?? null,
    ],
]);
