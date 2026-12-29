<?php
include __DIR__ . '/config.php';
require_once __DIR__ . '/mastermind_helpers.php';
require_once __DIR__ . '/room_moderation_helpers.php';
require_once __DIR__ . '/room_chat_image_helper.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

/**
 * GET ROOM MESSAGES API
 * Fetches chat history for a specific room (includes image rows).
 */

$room_id = isset($_REQUEST['room_id']) ? (int) $_REQUEST['room_id'] : 0;
$limit = isset($_REQUEST['limit']) ? (int) $_REQUEST['limit'] : 50;
$offset = isset($_REQUEST['offset']) ? (int) $_REQUEST['offset'] : 0;

if ($room_id <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Valid room_id is required',
    ]);
    exit;
}

if ($limit <= 0 || $limit > 100) {
    $limit = 50;
}

try {
    ensureRoomModerationColumns($conn);
    room_chat_ensure_message_columns($conn);
    $visibleSql = roomChatVisibleWhereSql('rm', 'r');

    $stmt = $conn->prepare("
        SELECT
            rm.id as message_id,
            rm.room_id,
            rm.message,
            rm.message_type,
            rm.media_url,
            rm.created_at,
            rm.user_id,
            u.username,
            u.name as user_name,
            u.profile_url,
            u.country
        FROM room_messages rm
        JOIN users u ON rm.user_id = u.id
        JOIN rooms r ON r.id = rm.room_id
        WHERE rm.room_id = ? AND $visibleSql
        ORDER BY rm.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param('iii', $room_id, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();

    $messages = [];
    $total_messages = 0;

    while ($row = $result->fetch_assoc()) {
        $messages[] = room_chat_format_message_row($row, $conn);
        $total_messages++;
    }

    $messages = array_reverse($messages);

    $count_stmt = $conn->prepare("
        SELECT COUNT(*) as total
        FROM room_messages rm
        JOIN rooms r ON r.id = rm.room_id
        WHERE rm.room_id = ? AND $visibleSql
    ");
    $count_stmt->bind_param('i', $room_id);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_count = (int) ($count_result->fetch_assoc()['total'] ?? 0);

    echo json_encode([
        'status' => 'success',
        'message' => 'Room messages fetched successfully',
        'data' => [
            'room_id' => $room_id,
            'total_messages' => $total_count,
            'returned_messages' => $total_messages,
            'limit' => $limit,
            'offset' => $offset,
            'messages' => $messages,
        ],
    ]);
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database error: ' . $e->getMessage(),
    ]);
}
