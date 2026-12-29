<?php

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/chat_realtime_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed. Use POST.']);
    exit;
}

$json = json_decode((string) file_get_contents('php://input'), true);
$req = array_merge($_GET, $_POST, is_array($json) ? $json : []);
$receiverRef = $req['receiver_id'] ?? $req['user_id'] ?? $req['delivered_by'] ?? 0;
$senderRef = $req['sender_id'] ?? $req['other_user_id'] ?? 0;
$receiverId = unique_id_resolve_user_id($conn, $receiverRef);
$senderId = unique_id_resolve_user_id($conn, $senderRef);
$chatroomId = (int) ($req['chatroom_id'] ?? $req['conversation_id'] ?? 0);

$rawIds = $req['message_ids'] ?? $req['message_id'] ?? [];
if (!is_array($rawIds)) {
    $rawIds = preg_split('/\s*,\s*/', trim((string) $rawIds), -1, PREG_SPLIT_NO_EMPTY) ?: [];
}
$messageIds = array_values(array_unique(array_filter(array_map('intval', $rawIds))));

if ($receiverId <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'receiver_id or user_id is required']);
    exit;
}

if ($senderId <= 0 && $messageIds !== []) {
    $messageId = $messageIds[0];
    $table = chat_messages_table_name($conn);
    $stmt = $conn->prepare('SELECT sender_id, receiver_id, chatroom_id FROM `' . $table . '` WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $messageId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row && (int) $row['receiver_id'] === $receiverId) {
            $senderId = (int) $row['sender_id'];
            if ($chatroomId <= 0) {
                $chatroomId = (int) ($row['chatroom_id'] ?? 0);
            }
        }
    }
}

if ($senderId <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'sender_id is required']);
    exit;
}

try {
    $receipt = chat_mark_messages_delivered($conn, $receiverId, $senderId, $chatroomId, $messageIds);
    echo json_encode([
        'status' => 'success',
        'message' => 'Messages marked as delivered',
        'data' => $receipt,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Unable to mark messages as delivered']);
}
