<?php
/**
 * PRIVATE RED ENVELOPE EXPIRY CRON
 * 
 * Periodically expires pending private red envelopes that have reached their 24-hour expiration window.
 * Refunds 100% of escrowed coins to sender, marks status as 'expired', inserts notice chat rows, and pushes notifications.
 * 
 * Can be run via CLI or HTTP:
 *   CLI: php public/private_red_envelope_cron.php
 *   HTTP: GET/POST /private_red_envelope_cron.php?token=<API_TOKEN>
 */

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/private_red_envelope_helper.php';

$isCli = (php_sapi_name() === 'cli' || empty($_SERVER['REMOTE_ADDR']));

if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');

    // Check auth for HTTP requests
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $bearer = '';
    if (stripos($authHeader, 'Bearer ') === 0) {
        $bearer = trim(substr($authHeader, 7));
    }
    $queryToken = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
    $token = $bearer !== '' ? $bearer : $queryToken;

    global $API_TOKEN;
    $expected = (string)($API_TOKEN ?? '');
    if ($expected !== '' && ($token === '' || !hash_equals($expected, $token))) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized cron access'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$result = private_red_envelope_expire_pending($conn, $limit);

$response = [
    'status' => 'success',
    'timestamp' => date('Y-m-d H:i:s'),
    'data' => $result,
];

if ($isCli) {
    echo "Processed: {$result['processed']}, Total Refunded: {$result['total_refunded']} coins\n";
} else {
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
}

