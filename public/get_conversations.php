<?php
/**
 * GET CONVERSATIONS API
 * Get list of all conversations for a user
 * Returns conversations with last message, unread count, and other user info
 * 
 * Parameters:
 *   - user_id: User ID to get conversations for (required)
 *   - limit: Number of results (default: 50, max: 100)
 *   - offset: Pagination offset (default: 0)
 */

include 'config.php';
require_once __DIR__ . '/chat_realtime_helper.php';
if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}
if (is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
    require_once __DIR__ . '/cp_gift_flow_helper.php';
}
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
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

function getParam($key, $default = null)
{
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

$user_id = getParam('user_id');
$limit = getParam('limit', 50);
$offset = getParam('offset', 0);

// Validate parameters
if (empty($user_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameter: user_id"
    ]);
    exit;
}

$user_id = intval($user_id);
$limit = intval($limit);
$offset = intval($offset);

// Ensure limit has a valid value (default to 50 if 0 or negative)
if ($limit <= 0) {
    $limit = 50;
}
if ($limit > 100) {
    $limit = 100;
}

// Ensure offset is not negative
if ($offset < 0) {
    $offset = 0;
}

try {
    // Check database connection
    if (!$conn || $conn->connect_error) {
        throw new Exception("Database connection failed: " . ($conn->connect_error ?? "Unknown error"));
    }

    if (function_exists('gift_resolve_user_id')) {
        $resolved = gift_resolve_user_id($conn, $user_id);
        if ($resolved > 0) {
            $user_id = $resolved;
        }
    }
    $viewerRefs = function_exists('chat_user_refs') ? chat_user_refs($conn, $user_id) : [$user_id];
    $viewerRefs = array_values(array_unique(array_filter(array_map('intval', $viewerRefs))));
    if ($viewerRefs === []) {
        $viewerRefs = [$user_id];
    }
    $refPlaceholders = implode(',', array_fill(0, count($viewerRefs), '?'));
    $refTypes = str_repeat('i', count($viewerRefs));

    $hasMetadata = function_exists('chat_messages_has_column')
        && chat_messages_has_column($conn, 'metadata');
    $metadataSelect = $hasMetadata ? 'm.metadata as last_message_metadata' : 'NULL as last_message_metadata';

    // Admin / Assistant are pinned system rows (get_user_messages) — never list as DM conversations.
    $protectedIds = chat_system_protected_user_ids($conn);
    $protectedSql = '';
    if ($protectedIds !== []) {
        $inList = implode(',', array_map('intval', $protectedIds));
        $protectedSql = " AND NOT (
            (c.user1_id IN ($refPlaceholders) AND c.user2_id IN ($inList))
            OR (c.user2_id IN ($refPlaceholders) AND c.user1_id IN ($inList))
        )";
    }

    if (function_exists('chat_ensure_conversations_last_read_columns')) {
        chat_ensure_conversations_last_read_columns($conn);
    }
    $hasLastReadCol = function_exists('chat_conversations_has_column')
        && chat_conversations_has_column($conn, 'user1_last_read_at')
        && chat_conversations_has_column($conn, 'user2_last_read_at');

    $lastReadSelect = $hasLastReadCol
        ? "CASE 
                WHEN c.user1_id IN ($refPlaceholders) THEN c.user1_last_read_at 
                ELSE c.user2_last_read_at 
            END as my_last_read_at,"
        : "NULL as my_last_read_at,";

    // Get all conversations for this user with proper user joins
    $query = "
        SELECT 
            c.id as conversation_id,
            c.user1_id,
            c.user2_id,
            c.last_message_id,
            c.last_message_at,
            c.user1_unread_count,
            c.user2_unread_count,
            c.created_at as conversation_created_at,
            CASE 
                WHEN c.user1_id IN ($refPlaceholders) THEN c.user2_id 
                ELSE c.user1_id 
            END as other_user_id,
            CASE 
                WHEN c.user1_id IN ($refPlaceholders) THEN c.user1_unread_count 
                ELSE c.user2_unread_count 
            END as unread_count,
            {$lastReadSelect}
            CASE 
                WHEN c.user1_id IN ($refPlaceholders) THEN u2.id
                ELSE u1.id
            END as other_user_user_id,
            CASE 
                WHEN c.user1_id IN ($refPlaceholders) THEN u2.username
                ELSE u1.username
            END as other_user_username,
            CASE 
                WHEN c.user1_id IN ($refPlaceholders) THEN u2.name
                ELSE u1.name
            END as other_user_name,
            CASE 
                WHEN c.user1_id IN ($refPlaceholders) THEN u2.profile_url
                ELSE u1.profile_url
            END as other_user_profile_url,
            CASE 
                WHEN c.user1_id IN ($refPlaceholders) THEN u2.unique_user_id
                ELSE u1.unique_user_id
            END as other_user_unique_user_id,
            m.id as message_id,
            m.sender_id as last_message_sender_id,
            m.receiver_id as last_message_receiver_id,
            m.is_read as last_message_is_read,
            m.message_type,
            m.message,
            m.media_url,
            m.media_duration,
            m.file_size,
            m.created_at as last_message_created_at,
            {$metadataSelect},
            (SELECT cr.id FROM chatrooms cr
             WHERE (cr.user1_id = c.user1_id AND cr.user2_id = c.user2_id)
                OR (cr.user1_id = c.user2_id AND cr.user2_id = c.user1_id)
             LIMIT 1) as chatroom_id
        FROM chat_conversations c
        LEFT JOIN users u1 ON c.user1_id = u1.id
        LEFT JOIN users u2 ON c.user2_id = u2.id
        INNER JOIN chat_messages m ON c.last_message_id = m.id
        WHERE (c.user1_id IN ($refPlaceholders) OR c.user2_id IN ($refPlaceholders))
          AND c.last_message_id IS NOT NULL
        {$protectedSql}
        ORDER BY COALESCE(c.last_message_at, c.created_at) DESC, c.created_at DESC
        LIMIT ? OFFSET ?
    ";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception("Query preparation failed: " . $conn->error);
    }

    // CASE blocks use refs (other_id, unread, [my_last_read_at], user_id, username, name, profile, unique_user_id),
    // WHERE uses refs twice, protected block (optional) uses refs twice more, then limit/offset.
    $bindVals = [];
    $bindTypes = '';
    $times = ($hasLastReadCol ? 8 : 7) + 2; // SELECT CASE x7/x8 + WHERE x2
    if ($protectedSql !== '') {
        $times += 2;
    }
    for ($i = 0; $i < $times; $i++) {
        foreach ($viewerRefs as $ref) {
            $bindVals[] = $ref;
            $bindTypes .= 'i';
        }
    }
    $bindVals[] = $limit;
    $bindVals[] = $offset;
    $bindTypes .= 'ii';
    $stmt->bind_param($bindTypes, ...$bindVals);

    if (!$stmt->execute()) {
        throw new Exception("Query execution failed: " . $stmt->error);
    }

    $result = $stmt->get_result();
    if (!$result) {
        throw new Exception("Failed to get result set: " . $stmt->error);
    }

    $conversations = [];
    $pendingRows = [];
    $otherIds = [];
    while ($row = $result->fetch_assoc()) {
        $otherIds[] = (int) $row['other_user_id'];
        $pendingRows[] = $row;
    }
    $stmt->close();
    $presence = chat_presence_map($conn, $otherIds);
    chat_ensure_hides_table($conn);

    foreach ($pendingRows as $row) {
        $chatroomId = (int) ($row['chatroom_id'] ?? 0);
        $otherId = (int) ($row['other_user_id'] ?? 0);
        if (function_exists('chat_inbox_canonical_peer_id')) {
            $canon = chat_inbox_canonical_peer_id($conn, $otherId);
            if ($canon > 0) {
                $otherId = $canon;
            }
        }
        $otherResolved = chat_resolve_user_row($conn, $otherId);
        if (is_array($otherResolved) && (int) ($otherResolved['id'] ?? 0) > 0) {
            $otherId = (int) $otherResolved['id'];
            if (($row['other_user_name'] ?? '') === '' && ($row['other_user_username'] ?? '') === '') {
                $row['other_user_name'] = (string) ($otherResolved['name'] ?? '');
                $row['other_user_username'] = (string) ($otherResolved['username'] ?? '');
                $row['other_user_profile_url'] = (string) ($otherResolved['profile_url'] ?? '');
            }
            if (($row['other_user_unique_user_id'] ?? '') === '') {
                $row['other_user_unique_user_id'] = (string) ($otherResolved['unique_user_id'] ?? '');
            }
        }
        if ($chatroomId <= 0 && $otherId > 0) {
            $chatroomId = chat_find_chatroom_id_between($conn, $user_id, $otherId);
        }
        // Heal: conversation has messages but no chatrooms row — create so WS ids match HTTP.
        if ($chatroomId <= 0 && $otherId > 0
            && function_exists('chat_inbox_has_real_message')
            && chat_inbox_has_real_message($conn, 0, $user_id, $otherId)
            && function_exists('chat_get_or_create_chatroom')
        ) {
            $chatroomId = (int) chat_get_or_create_chatroom($conn, $user_id, $otherId);
        }
        if ($chatroomId > 0 && chat_user_has_hidden_chatroom($conn, $user_id, $chatroomId)) {
            continue;
        }
        // Defense-in-depth: never return Admin/Assistant as normal DM rows
        if ($otherId > 0 && chat_is_protected_system_peer($conn, $otherId)) {
            continue;
        }

        // Format media URL if exists
        $media_url = null;
        if (!empty($row['media_url'])) {
            $media_url = strpos($row['media_url'], 'http') === 0 ? $row['media_url'] : 'https://swanstarvoice.online/' . $row['media_url'];
        }

        // Format profile URL
        $profile_url = $row['other_user_profile_url'];
        if (!empty($profile_url) && strpos($profile_url, 'http') !== 0) {
            $profile_url = 'https://swanstarvoice.online/' . $profile_url;
        }

        $otherName = $row['other_user_name'] ?? '';
        if ($otherName === '') {
            $otherName = $row['other_user_username'] ?? '';
        }
        $p = $presence[$otherId] ?? ['is_online' => false, 'status' => 'offline'];
        // Last resort only: keep a stable client id, but WS will resolve conversation_id → room.
        if ($chatroomId <= 0) {
            $chatroomId = (int) $row['conversation_id'];
        }

        $rawUnique = trim((string) ($otherResolved['unique_user_id'] ?? $row['other_user_unique_user_id'] ?? ''));
        $uniqueUserId = (string) $otherId;
        if (function_exists('unique_id_display_fields')) {
            $df = unique_id_display_fields($otherId, $rawUnique, $conn);
            $uniqueUserId = (string) ($df['unique_user_id'] ?? $otherId);
        } elseif ($rawUnique !== '') {
            $uniqueUserId = $rawUnique;
        }

        $myLastReadAt = $row['my_last_read_at'] ?? null;
        $calculatedUnread = 0;

        if ($user_id > 0 && ($otherId > 0 || $chatroomId > 0)) {
            $otherRefs = function_exists('chat_user_refs') && $otherId > 0
                ? chat_user_refs($conn, $otherId)
                : ($otherId > 0 ? [$otherId] : []);
            $otherRefs = array_values(array_unique(array_filter(array_map('intval', $otherRefs))));
            $vIn = implode(',', array_map('intval', $viewerRefs));
            if ($otherRefs !== []) {
                $oIn = implode(',', $otherRefs);
                $pairCond = "(receiver_id IN ($vIn) AND sender_id IN ($oIn))";
            } else {
                $pairCond = "receiver_id IN ($vIn)";
            }
            if ($chatroomId > 0) {
                $roomCond = "({$pairCond} OR (chatroom_id = " . (int) $chatroomId . " AND receiver_id IN ($vIn)))";
            } else {
                $roomCond = $pairCond;
            }
            $uRes = @$conn->query("
                SELECT COUNT(*) as unread_cnt
                FROM chat_messages
                WHERE {$roomCond}
                  AND (is_read = 0 OR is_read IS NULL)
                  AND (is_deleted = 0 OR is_deleted IS NULL)
            ");
            if ($uRes && ($uRow = $uRes->fetch_assoc())) {
                $calculatedUnread = (int) ($uRow['unread_cnt'] ?? 0);
            }
        }

        $conversation = [
            "id" => $chatroomId,
            "chatroom_id" => $chatroomId,
            "conversation_id" => (int) $row['conversation_id'],
            "user1_id" => (int) ($row['user1_id'] ?? 0),
            "user2_id" => (int) ($row['user2_id'] ?? 0),
            "other_user_id" => $otherId,
            "unique_user_id" => $uniqueUserId,
            "new_id" => $uniqueUserId,
            "other_user_unique_user_id" => $uniqueUserId,
            "other_user_name" => $otherName,
            "other_user_username" => $row['other_user_username'] ?? '',
            "other_user_profile" => $profile_url ?? '',
            "other_user_profile_url" => $profile_url ?? '',
            "other_user" => [
                "user_id" => $otherId,
                "unique_user_id" => $uniqueUserId,
                "new_id" => $uniqueUserId,
                "username" => $row['other_user_username'] ?? '',
                "name" => $otherName,
                "profile_url" => $profile_url ?? ''
            ],
            "unread_count" => $calculatedUnread,
            "last_read_at" => !empty($myLastReadAt) ? chat_iso8601((string) $myLastReadAt) : null,
            "is_online" => !empty($p['is_online']),
            "status" => $p['status'] ?? 'offline',
            "last_message" => null,
            "last_message_time" => !empty($row['last_message_created_at'])
                ? chat_iso8601((string) $row['last_message_created_at'])
                : (!empty($row['last_message_at']) ? chat_iso8601((string) $row['last_message_at']) : null),
            "last_message_at" => $row['last_message_at'] ?? null,
            "conversation_created_at" => $row['conversation_created_at'] ?? null,
            "can_delete" => $otherId > 0 ? !chat_is_protected_system_peer($conn, $otherId) : true,
        ];

        // Real message required for inbox (INNER JOIN already enforces this).
        $preview = $row['message'] ?? null;
        $msgType = $row['message_type'];
        $meta = [];
        if (!empty($row['last_message_metadata'])) {
            $decodedMeta = json_decode((string) $row['last_message_metadata'], true);
            if (is_array($decodedMeta)) {
                $meta = $decodedMeta;
            }
        }

        // Hide legacy CP cards from Swan Star Assistant inbox preview.
        $assistantId = (function_exists('cp_gift_assistant_user_id')) ? (int) cp_gift_assistant_user_id($conn) : 0;
        if ($assistantId > 0 && $otherId === $assistantId && function_exists('cp_gift_is_assistant_cp_chat_noise')) {
            $noiseRow = [
                'message_type' => $msgType,
                'message' => $preview,
                'media_url' => $row['media_url'] ?? '',
                'metadata' => $meta,
            ];
            if (cp_gift_is_assistant_cp_chat_noise($noiseRow)) {
                continue;
            }
        }

        if ($msgType === 'agency_invite' || (($meta['type'] ?? '') === 'agency_join_invite')) {
            $preview = 'Agency invitation';
            $msgType = 'agency_invite';
        }
        if ($msgType === 'cp_invite' || (($meta['type'] ?? '') === 'cp_gift_request')) {
            $preview = 'CP invitation';
            $msgType = 'cp_invite';
            if (is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
                require_once __DIR__ . '/cp_gift_flow_helper.php';
                $giftIdMeta = (int) ($meta['gift_id'] ?? 0);
                if ($giftIdMeta > 0 && (empty($meta['gift_image']) || empty($meta['gift_name'])) && function_exists('cp_gift_gift_details')) {
                    $gd = cp_gift_gift_details($conn, $giftIdMeta, 0);
                    if (empty($meta['gift_name']) && $gd['gift_name'] !== '') {
                        $meta['gift_name'] = $gd['gift_name'];
                    }
                    if (empty($meta['gift_image']) && $gd['gift_image'] !== '') {
                        $meta['gift_image'] = $gd['gift_image'];
                    }
                    if (!isset($meta['qty']) || (int) $meta['qty'] < 1) {
                        $meta['qty'] = max(1, (int) $gd['qty']);
                    }
                } elseif (!empty($meta['gift_image']) && function_exists('cp_gift_public_gift_image_url')) {
                    $meta['gift_image'] = cp_gift_public_gift_image_url((string) $meta['gift_image']);
                }
            }
        }
        if ($preview === null || $preview === '') {
            $preview = chat_preview_text((string) $msgType, $preview);
        }
        // Never list empty sessions (no preview text and no media).
        if (($preview === null || $preview === '') && empty($media_url)) {
            continue;
        }
        $createdIso = !empty($row['last_message_created_at'])
            ? chat_iso8601((string) $row['last_message_created_at'])
            : (!empty($row['last_message_at']) ? chat_iso8601((string) $row['last_message_at']) : null);
        if ($createdIso === null) {
            continue;
        }
        $lastMsgSenderId = (int) ($row['last_message_sender_id'] ?? 0);
        $lastMsgReceiverId = (int) ($row['last_message_receiver_id'] ?? 0);
        $lastMsgIsRead = !empty($row['last_message_is_read']) ? 1 : 0;
        $lastMsgDetail = [
            "message_id" => (int) $row['message_id'],
            "sender_id" => $lastMsgSenderId,
            "receiver_id" => $lastMsgReceiverId,
            "is_read" => $lastMsgIsRead,
            "message_type" => $msgType,
            "message" => $preview,
            "text" => $preview,
            "media_url" => $media_url,
            "media_duration" => $row['media_duration'] ? (int) $row['media_duration'] : null,
            "file_size" => $row['file_size'] ? (int) $row['file_size'] : null,
            "created_at" => $createdIso,
        ];
        if (!empty($meta)) {
            $lastMsgDetail['metadata'] = $meta;
        }
        $conversation['last_message'] = $lastMsgDetail;
        $conversation['last_message_text'] = $preview;
        $conversation['last_message_time'] = $createdIso;
        $conversation['last_message_detail'] = $lastMsgDetail;

        $conversations[] = $conversation;
    }

    // Same person twice (id + unique / swapped pair) → one inbox row
    $conversations = chat_dedupe_chatroom_rows($conversations, $conn);
    $conversations = array_values(array_filter($conversations, static function ($c) {
        $lm = $c['last_message'] ?? '';
        $preview = is_array($lm) ? trim((string) ($lm['message'] ?? $lm['text'] ?? '')) : trim((string) $lm);
        $oid = (int) ($c['other_user']['user_id'] ?? $c['other_user_id'] ?? 0);
        return $preview !== '' && $oid > 0;
    }));
    $total_count = count($conversations);

    echo json_encode([
        "status" => "success",
        "message" => "Conversations retrieved successfully",
        "data" => [
            "conversations" => $conversations,
            "pagination" => [
                "total" => $total_count,
                "limit" => $limit,
                "offset" => $offset,
                "returned" => count($conversations),
                "has_more" => false
            ]
        ]
    ], JSON_PRETTY_PRINT);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "An error occurred while retrieving conversations",
        "error_details" => $e->getMessage(),
        "error_code" => $e->getCode()
    ], JSON_PRETTY_PRINT);

    // Log error for debugging (optional - you can remove this if you don't want logging)
    error_log("get_conversations.php error: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
} finally {
    // Ensure connection is closed
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>
