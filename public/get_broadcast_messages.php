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
    $data = array_merge($_GET, $_POST, $json_input);

    $limit = max(1, min(100, (int) ($data['limit'] ?? 20)));
    $offset = max(0, (int) ($data['offset'] ?? 0));
    $status = trim((string) ($data['status'] ?? 'active'));
    $activeOnly = $status !== 'all';
    $userId = (int) ($data['user_id'] ?? 0);
    $country = trim((string) ($data['country'] ?? $data['sender_country'] ?? ''));
    $countryCode = trim((string) ($data['country_code'] ?? ''));

    // If country is not explicitly provided but user_id is given, resolve country from user
    if ($country === '' && $countryCode === '' && $userId > 0) {
        try {
            $uStmt = $conn->prepare('SELECT country FROM users WHERE id = ? LIMIT 1');
            if ($uStmt) {
                $uStmt->bind_param('i', $userId);
                $uStmt->execute();
                $uRes = $uStmt->get_result();
                if ($uRes && ($uRow = $uRes->fetch_assoc())) {
                    $country = trim((string) ($uRow['country'] ?? ''));
                }
                $uStmt->close();
            }
        } catch (Throwable $e) {
            // non-fatal
        }
    }

    $messages = broadcast_message_fetch_recent($conn, $limit, $offset, $activeOnly, $country, $countryCode);
    $latestMessageId = 0;
    foreach ($messages as $message) {
        $latestMessageId = max($latestMessageId, (int) ($message['id'] ?? 0));
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Broadcast messages retrieved successfully',
        'data' => [
            'messages' => $messages,
            'settings' => [
                'coins_deduction' => broadcast_message_get_coin_deduction($conn),
            ],
            'pagination' => [
                'limit' => $limit,
                'offset' => $offset,
                'returned' => count($messages),
            ],
            'latest_message_id' => $latestMessageId,
        ],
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
            'messages' => [],
            'settings' => ['coins_deduction' => 0],
            'pagination' => ['limit' => 20, 'offset' => 0, 'returned' => 0],
            'latest_message_id' => 0,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}


