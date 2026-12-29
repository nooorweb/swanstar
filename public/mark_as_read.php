<?php
/**
 * Mark a 1:1 conversation as read for the current user.
 * POST JSON / form:
 *   user_id (required)
 *   other_user_id (required)
 *   chatroom_id (optional)
 */
include __DIR__ . '/config.php';
require_once __DIR__ . '/chat_realtime_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$raw = file_get_contents('php://input');
$json = json_decode($raw ?: '', true);
if (!is_array($json)) {
    $json = [];
}
$input = array_merge($_GET, $_POST, $json);

$userId = (int) ($input['user_id'] ?? $input['viewer_id'] ?? 0);
$otherUserId = (int) ($input['other_user_id'] ?? $input['receiver_id'] ?? $input['to_user_id'] ?? $input['sender_id'] ?? 0);
$chatroomId = (int) ($input['chatroom_id'] ?? $input['room_id'] ?? 0);

$rawMsgId = $input['message_ids'] ?? $input['message_id'] ?? $input['id'] ?? $input['notice_id'] ?? null;
$type = strtolower(trim((string) ($input['type'] ?? '')));
$scope = strtolower(trim((string) ($input['scope'] ?? '')));
$markAllRaw = $input['mark_all'] ?? $input['all'] ?? false;
$markAll = in_array($markAllRaw, [true, 1, '1', 'true', 'yes'], true);
$isNoticeType = in_array($type, ['notice', 'system', 'assistant', 'admin', 'user_message'], true)
    || in_array($scope, ['system', 'assistant', 'notice', 'notices'], true);
$isNotice = ($otherUserId <= 0 && $chatroomId <= 0 && ($rawMsgId !== null || $isNoticeType || $markAll));

if ($isNotice && $userId > 0) {
    $numChk = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
    $hasExactUser = false;
    if ($numChk) {
        $numChk->bind_param('i', $userId);
        $numChk->execute();
        $hasExactUser = $numChk->get_result()->num_rows > 0;
        $numChk->close();
    }
    if (!$hasExactUser && function_exists('gift_resolve_user_id')) {
        $userId = gift_resolve_user_id($conn, $userId);
    }
    $targetIds = [];
    if (!$markAll) {
        if (is_array($rawMsgId)) {
            foreach ($rawMsgId as $m) {
                $val = (int) $m;
                if ($val > 0) {
                    $targetIds[] = $val;
                }
            }
        } elseif ($rawMsgId !== null && (int) $rawMsgId > 0) {
            $targetIds[] = (int) $rawMsgId;
        }
    }

    if (!$markAll && !empty($targetIds)) {
        $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
        $types = str_repeat('i', count($targetIds));
        $stmt = $conn->prepare("UPDATE user_messages SET is_read = 1 WHERE user_id = ? AND (id IN ($placeholders) OR message_id IN ($placeholders))");
        if ($stmt) {
            $allTypes = 'i' . $types . $types;
            $allParams = array_merge([$userId], $targetIds, $targetIds);
            $stmt->bind_param($allTypes, ...$allParams);
            $stmt->execute();
            $stmt->close();
        }
    } else {
        $stmt = $conn->prepare("UPDATE user_messages SET is_read = 1 WHERE user_id = ? AND (is_read = 0 OR is_read IS NULL)");
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->close();
        }
    }

    $countStmt = $conn->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN is_read = 0 OR is_read IS NULL THEN 1 ELSE 0 END) as unread FROM user_messages WHERE user_id = ?");
    $unreadCount = 0;
    $totalCount = 0;
    if ($countStmt) {
        $countStmt->bind_param('i', $userId);
        $countStmt->execute();
        $cRow = $countStmt->get_result()->fetch_assoc();
        $unreadCount = (int) ($cRow['unread'] ?? 0);
        $totalCount = (int) ($cRow['total'] ?? 0);
        $countStmt->close();
    }

    echo json_encode([
        'status' => 'success',
        'message' => $markAll ? 'All notices marked as read' : 'Notice marked as read',
        'event' => 'messages:read',
        'unread_count' => $unreadCount,
        'data' => [
            'type' => 'notice',
            'user_id' => $userId,
            'mark_all' => $markAll ? 1 : 0,
            'message_ids' => $targetIds,
            'unread_count' => $unreadCount,
            'total_messages' => $totalCount,
            'read_at' => chat_iso8601(date('Y-m-d H:i:s')),
        ]
    ]);
    exit;
}

if ($userId <= 0 || ($otherUserId <= 0 && $chatroomId <= 0)) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'user_id and other_user_id (or chatroom_id) are required',
    ]);
    exit;
}

if ($otherUserId <= 0 && $chatroomId > 0) {
    $st = $conn->prepare('SELECT user1_id, user2_id FROM chatrooms WHERE id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $chatroomId);
        $st->execute();
        $room = $st->get_result()->fetch_assoc();
        $st->close();
        if ($room) {
            $u1 = (int) $room['user1_id'];
            $u2 = (int) $room['user2_id'];
            $otherUserId = ($u1 === $userId) ? $u2 : $u1;
        }
    }
}

if ($userId === $otherUserId) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Cannot mark chat with yourself']);
    exit;
}

$resolved = chat_resolve_chatroom_for_user($conn, $userId, $chatroomId, $otherUserId, true);
if (!empty($resolved['ok'])) {
    $chatroomId = (int) ($resolved['chatroom_id'] ?? $chatroomId);
    $otherUserId = (int) ($resolved['other_user_id'] ?? $otherUserId);
    $userId = gift_resolve_user_id($conn, $userId);
} elseif ($chatroomId <= 0 && $otherUserId > 0) {
    $chatroomId = chat_find_existing_chatroom($conn, $userId, $otherUserId);
}
if ($otherUserId <= 0 || ($chatroomId <= 0 && empty($resolved['ok']))) {
    // No room yet — nothing to mark; do not create empty inbox shells.
    echo json_encode([
        'status' => 'success',
        'message' => 'No conversation to mark as read',
        'data' => [
            'user_id' => $userId,
            'other_user_id' => $otherUserId,
            'chatroom_id' => 0,
            'unread_count' => 0,
            'deferred' => true,
        ],
    ]);
    exit;
}

$receipt = chat_reset_unread($conn, $userId, $otherUserId, $chatroomId);
$chatroomId = (int) ($receipt['chatroom_id'] ?? $chatroomId);
$messageIds = $receipt['message_ids'] ?? [];
$readAt = $receipt['read_at'] ?? chat_iso8601(date('Y-m-d H:i:s'));

if ($otherUserId > 0) {
    chat_push_receipt_to_sender('message:read', $otherUserId, [
        'chatroom_id' => $chatroomId,
        'message_ids' => $messageIds,
        'read_at' => $readAt,
        'read_by' => $userId,
        'reader_id' => $userId,
    ]);
}

echo json_encode([
    'status' => 'success',
    'message' => 'Conversation marked as read',
    'event' => 'message:read',
    'data' => [
        'user_id' => $userId,
        'other_user_id' => $otherUserId,
        'chatroom_id' => $chatroomId,
        'unread_count' => 0,
        'message_ids' => $messageIds,
        'read_at' => $readAt,
    ],
]);
