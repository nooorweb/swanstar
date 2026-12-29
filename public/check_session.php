<?php
/**
 * GET/POST /check_session.php
 * Header: Authorization: Bearer {api_token}
 *
 * Valid  -> status success
 * Invalid/replaced -> 401 code=session_replaced
 */
define('SKIP_SESSION', true);
include __DIR__ . '/config.php';
require_once __DIR__ . '/session_auth_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$user = session_validate_bearer_token($conn, true);

echo json_encode([
    'status' => 'success',
    'message' => 'Session valid',
    'code' => 'session_ok',
    'data' => [
        'user_id' => (int) $user['id'],
        'name' => $user['name'] ?? ($user['username'] ?? ''),
        'country' => $user['country'] ?? '',
    ],
], JSON_UNESCAPED_UNICODE);
