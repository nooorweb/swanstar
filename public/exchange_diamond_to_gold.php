<?php
/**
 * EXCHANGE DIAMOND TO GOLD COINS API
 * Exchange diamond coins to gold coins at a rate of 2:1
 * (2 diamond coins = 1 gold coin)
 *
 * Endpoint: exchange_diamond_to_gold.php
 * Method: POST
 *
 * Request Parameters:
 *   - user_id (required): User ID who wants to exchange
 *   - diamond_coins (required): Number of diamond coins to exchange (minimum 2)
 *
 * If admin blocked the user, exchange is rejected.
 * Prefer user_exchange_api.php?action=exchange for status + history too.
 */

include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/user_exchange_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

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

function exchange_get_param($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

$user_ref = exchange_get_param('user_id');
$diamond_coins = exchange_get_param('diamond_coins');

if ($user_ref === null || $user_ref === '') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameter: user_id',
    ]);
    exit;
}

if ($diamond_coins === null || $diamond_coins === '') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameter: diamond_coins',
    ]);
    exit;
}

try {
    if (!$conn || $conn->connect_error) {
        throw new Exception('Database connection failed: ' . ($conn->connect_error ?? 'Unknown error'));
    }

    $user_id = user_exchange_resolve_user_id($conn, $user_ref);
    if ($user_id <= 0) {
        http_response_code(404);
        echo json_encode([
            'status' => 'error',
            'message' => 'User not found',
        ]);
        exit;
    }

    $result = user_exchange_perform($conn, $user_id, (float) $diamond_coins);
    if (empty($result['ok'])) {
        http_response_code((int) ($result['code'] ?? 400));
        $out = [
            'status' => 'error',
            'message' => $result['message'],
        ];
        if (!empty($result['data'])) {
            $out['data'] = $result['data'];
            if (isset($result['data']['error_details'])) {
                $out['error_details'] = $result['data']['error_details'];
            }
        }
        echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'status' => 'success',
        'message' => $result['message'],
        'data' => $result['data'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'An error occurred during exchange',
        'error_details' => $e->getMessage(),
    ], JSON_PRETTY_PRINT);
    error_log('exchange_diamond_to_gold.php error: ' . $e->getMessage());
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
