<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/broadcast_message_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    broadcast_message_ensure_schema($conn);

    $raw_input = file_get_contents('php://input');
    $json_input = [];
    if ($raw_input !== false && trim($raw_input) !== '') {
        $decoded = json_decode($raw_input, true);
        if (is_array($decoded)) {
            $json_input = $decoded;
        }
    }
    $dataInput = array_merge($_GET, $_POST, $json_input);

    $userId = (int) ($dataInput['user_id'] ?? 0);
    $requiredCoins = broadcast_message_get_coin_deduction($conn);

    $data = [
        'coins_deduction' => $requiredCoins,
        'required_coins' => $requiredCoins,
    ];

    if ($userId > 0) {
        $validation = broadcast_message_validate_can_send($conn, $userId);
        $data['can_send'] = $validation['can_send'];
        $data['available_coins'] = $validation['available_coins'];
        if (!$validation['can_send']) {
            $data['error_code'] = $validation['error_code'];
            $data['error_message'] = $validation['message'];
        }
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Broadcast message settings retrieved successfully',
        'data' => $data,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
        'data' => [
            'coins_deduction' => 0,
            'required_coins' => 0,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}


