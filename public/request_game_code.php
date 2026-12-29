<?php


include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Read and parse input
$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

function getAppKey() {
    if (defined('BAISHUN_APP_KEY') && BAISHUN_APP_KEY) {
        return BAISHUN_APP_KEY;
    }
    $envKey = getenv('BAISHUN_APP_KEY');
    return $envKey ? $envKey : '';
}

function generateSignature($signature_nonce, $appKey, $timestamp) {
    return strtolower(md5($signature_nonce . $appKey . $timestamp));
}

function verifySignature($signature, $signature_nonce, $appKey, $timestamp) {
    if ($appKey === '') {
        return true;
    }
    $expected = generateSignature($signature_nonce, $appKey, $timestamp);
    return hash_equals($expected, strtolower($signature));
}

function checkTimestamp($timestamp) {
    $current = time();
    $request_time = intval($timestamp);
    if ($request_time > 10000000000) {
        $request_time = intval($request_time / 1000);
    }
    // 5 minutes — 20s was too tight under mobile/network jitter and caused enter failures.
    return abs($current - $request_time) <= 300;
}

$user_id = getParam('user_id');
$room_id = getParam('room_id');
$signature_nonce = getParam('signature_nonce');
$timestamp = getParam('timestamp');
$signature = getParam('signature');

if ($user_id === null || $user_id === '') {
    http_response_code(400);
    echo json_encode([
        'code' => 400,
        'message' => 'Missing user_id parameter',
        'unique_id' => (string)((time() * 1000) . rand(1000, 9999)),
        'data' => null
    ]);
    exit;
}


if ($signature && $signature_nonce && $timestamp) {
    if (!checkTimestamp($timestamp)) {
        http_response_code(400);
        echo json_encode([
            'code' => 400,
            'message' => 'Request timestamp exceeds 15 seconds',
            'unique_id' => (string)((time() * 1000) . rand(1000, 9999)),
            'data' => null
        ]);
        exit;
    }
    $appKey = getAppKey();
    if (!verifySignature($signature, $signature_nonce, $appKey, $timestamp)) {
        http_response_code(401);
        echo json_encode([
            'code' => 401,
            'message' => 'Invalid signature',
            'unique_id' => (string)((time() * 1000) . rand(1000, 9999)),
            'data' => null
        ]);
        exit;
    }
}


// Ensure valid user_id
if ($user_id <= 0 && !empty($_GET['uid'])) {
    $user_id = $_GET['uid'];
}

// Must match games.php getSudAppId/getSudSecretKey (wrong secret breaks get_sstoken enter).
$sudAppId = defined('SUD_APP_ID') ? SUD_APP_ID : '2108123775193014272';
$sudSecretKey = defined('SUD_SECRET_KEY') ? SUD_SECRET_KEY : '7y599jet2kcomr6sch8483re6isfxp9z';

if (!function_exists('sud_get_setting')) {
    $vis = __DIR__ . '/sud_game_visibility_helper.php';
    if (is_readable($vis)) {
        require_once $vis;
    }
}
if (function_exists('sud_get_setting')) {
    $dbAppId = sud_get_setting($conn, 'app_id');
    if ($dbAppId && $dbAppId !== '2060271097863938048') {
        $sudAppId = $dbAppId;
    }
    $dbSecret = sud_get_setting($conn, 'app_secret');
    if ($dbSecret) {
        $sudSecretKey = $dbSecret;
    }
}

$ttl = 315360000; // ~10 years
$header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
$payload = json_encode([
    'uid' => (string)$user_id,
    'exp' => time() + $ttl,
    'app_id' => $sudAppId
]);

$headerEncoded = rtrim(strtr(base64_encode($header), '+/', '-_'), '=');
$payloadEncoded = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
$signature = hash_hmac('sha256', $headerEncoded . '.' . $payloadEncoded, $sudSecretKey, true);
$signatureEncoded = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

$code = $headerEncoded . '.' . $payloadEncoded . '.' . $signatureEncoded;

echo json_encode([
    'ret_code' => 0,
    'ret_msg' => 'success',
    'data' => [
        'code' => $code
    ]
]);

$conn->close();
?>
