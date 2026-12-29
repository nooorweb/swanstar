<?php
/**
 * DELETE CONVERSATION (hide for this user only)
 * POST /delete_conversation.php
 * Fields: user_id, other_user_id, conversation_id (optional chatroom/conversation id)
 */

include __DIR__ . '/config.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/chat_realtime_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    exit(0);
}

$raw = file_get_contents('php://input');
$json = json_decode($raw ?: '', true);
if (is_array($json)) {
    $_POST = array_merge($_POST, $json);
}
$_POST = array_merge($_GET, $_POST);

$userId = (int) ($_POST['user_id'] ?? 0);
$otherUserId = (int) ($_POST['other_user_id'] ?? $_POST['receiver_id'] ?? $_POST['peer_id'] ?? 0);
$conversationId = (int) ($_POST['conversation_id'] ?? $_POST['chatroom_id'] ?? $_POST['chat_id'] ?? 0);

if ($userId <= 0 || ($otherUserId <= 0 && $conversationId <= 0)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'user_id and other_user_id (or conversation_id) are required',
    ]);
    exit;
}

try {
    if (!$conn || $conn->connect_error) {
        throw new Exception('Database connection failed');
    }
    $result = chat_hide_conversation_for_user($conn, $userId, $otherUserId, $conversationId);
    if (empty($result['ok'])) {
        echo json_encode([
            'status' => 'error',
            'message' => (string) ($result['message'] ?? 'Unable to delete conversation'),
        ]);
        exit;
    }
    echo json_encode(['status' => 'success']);
} catch (Throwable $e) {
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}
