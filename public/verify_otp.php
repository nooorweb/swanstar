<?php
/**
 * Verify OTP by validating the Firebase ID token.
 *
 * After the client completes Firebase Phone Auth (user receives OTP, enters code,
 * Firebase client SDK returns an ID token), send that ID token here. This API
 * verifies it using your Firebase service account and returns the user's uid and
 * phone number if present.
 *
 * POST (JSON): id_token or idToken  (Firebase ID token from the client)
 * Response: { "status": "success", "uid": "...", "phone_number": "+..." } or error
 */

require_once __DIR__ . '/vendor/autoload.php';

$auth_config = __DIR__ . '/firebase_auth_config.php';
if (!is_file($auth_config)) {
    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Firebase Auth not configured. Copy firebase_auth_config.sample.php to firebase_auth_config.php and set FIREBASE_SERVICE_ACCOUNT_PATH.',
    ]);
    exit;
}

include_once $auth_config;

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Only POST allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$idToken = isset($input['id_token']) ? trim((string)$input['id_token']) : (isset($input['idToken']) ? trim((string)$input['idToken']) : '');
if ($idToken === '') {
    // Allow Bearer token in header
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $idToken = trim(str_ireplace('Bearer ', '', $auth));
}
if ($idToken === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'id_token or idToken is required (body or Authorization: Bearer <token>)']);
    exit;
}

$path = defined('FIREBASE_SERVICE_ACCOUNT_PATH') ? FIREBASE_SERVICE_ACCOUNT_PATH : '';
if ($path === '' || !is_file($path)) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'FIREBASE_SERVICE_ACCOUNT_PATH is not set or file not found. Set it in firebase_auth_config.php to your service account JSON path.',
    ]);
    exit;
}

try {
    $factory = (new \Kreait\Firebase\Factory())->withServiceAccount($path);
    $auth = $factory->createAuth();
    $verifiedToken = $auth->verifyIdToken($idToken);

    $uid = $verifiedToken->claims()->get('sub');
    $phone = $verifiedToken->claims()->get('phone_number');

    $payload = [
        'status' => 'success',
        'message' => 'OTP verified',
        'uid' => $uid,
    ];
    if ($phone !== null && $phone !== '') {
        $payload['phone_number'] = $phone;
    }

    echo json_encode($payload);
} catch (\Kreait\Firebase\Exception\Auth\FailedToVerifyToken $e) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Invalid or expired token', 'detail' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Verification failed', 'detail' => $e->getMessage()]);
}
