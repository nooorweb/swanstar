<?php
/**
 * GET USER MESSAGES API
 * Retrieves messages for a specific user
 * Endpoint: get_user_messages.php
 * Method: GET/POST
 * 
 * Parameters:
 *   - user_id (required): The user ID to get messages for
 *   - limit (optional): Number of messages to return (default: 50)
 *   - offset (optional): Number of messages to skip (default: 0)
 *   - is_read (optional): Filter by read status (0 = unread, 1 = read, null = all)
 *   - mark_as_read (optional): If true, marks messages as read when retrieved (default: false)
 * 
 * Response Format:
 * {
 *   "status": "success",
 *   "message": "Messages retrieved successfully",
 *   "data": {
 *     "total_messages": 10,
 *     "unread_count": 5,
 *     "messages": [
 *       {
 *         "id": 1,
 *         "user_id": 123,
 *         "message_id": 456,
 *         "is_read": 0,
 *         "created_at": "2026-01-27 12:00:00",
 *         "message": {
 *           "id": 456,
 *           "message_type": "system",
 *           "title": "Welcome!",
 *           "content": "Welcome to our platform!",
 *           "image_path": "",
 *           "created_at": "2026-01-27 12:00:00"
 *         }
 *       }
 *     ]
 *   }
 * }
 */

include 'config.php';
require_once __DIR__ . '/chat_realtime_helper.php';
require_once __DIR__ . '/agency_approval_helper.php';
if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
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

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

$user_id = getParam('user_id');
$limit = isset($_REQUEST['limit']) ? intval($_REQUEST['limit']) : 50;
$offset = isset($_REQUEST['offset']) ? intval($_REQUEST['offset']) : 0;
$is_read = getParam('is_read');
$mark_as_read = getParam('mark_as_read', false);

// Validate required parameters
if (empty($user_id)) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameter: user_id"
    ]);
    exit;
}

$user_id = intval($user_id);
// Inbox requests carry the real users.id. Do not redirect a recipient to a
// different account whose vanity ID happens to match that numeric ID.
$numericUser = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
$numericUser->bind_param('i', $user_id);
$numericUser->execute();
$hasNumericUser = $numericUser->get_result()->num_rows > 0;
$numericUser->close();
if (!$hasNumericUser && function_exists('unique_id_resolve_user_id')) {
    $resolved = unique_id_resolve_user_id($conn, $user_id);
    if ($resolved > 0) {
        $user_id = $resolved;
    }
}

// Validate user_id
if ($user_id <= 0) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Invalid user_id"
    ]);
    exit;
}

// Validate limit and offset
if ($limit < 1 || $limit > 100) {
    $limit = 50;
}
if ($offset < 0) {
    $offset = 0;
}

// Validate is_read filter
if ($is_read !== null) {
    $is_read = intval($is_read);
    if (!in_array($is_read, [0, 1])) {
        $is_read = null;
    }
}

try {
    agency_approval_ensure_schema($conn);
    // Check if user exists
    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    
    if ($user_check->get_result()->num_rows === 0) {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);
        exit;
    }

    $hasMetadata = false;
    $metaCol = @$conn->query("SHOW COLUMNS FROM admin_messages LIKE 'metadata'");
    if ($metaCol && $metaCol->num_rows > 0) {
        $hasMetadata = true;
    }
    $metadataSelect = $hasMetadata ? ', am.metadata' : ', NULL as metadata';
    
    // Build query with optional filters
    $query = "
        SELECT 
            um.id,
            um.user_id,
            um.message_id,
            um.is_read,
            um.created_at,
            am.id as message_message_id,
            am.message_type,
            am.title,
            am.content,
            am.image_path,
            am.country,
            am.is_global,
            am.created_at as message_created_at
            {$metadataSelect}
        FROM user_messages um
        LEFT JOIN admin_messages am ON um.message_id = am.id
        WHERE um.user_id = ?
    ";
    
    $params = [$user_id];
    $types = "i";
    
    // Add is_read filter if specified
    if ($is_read !== null) {
        $query .= " AND um.is_read = ?";
        $params[] = $is_read;
        $types .= "i";
    }
    
    // Add ordering and pagination
    $query .= " ORDER BY um.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    // Execute query
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception("Query preparation failed: " . $conn->error);
    }
    
    $stmt->bind_param($types, ...$params);
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $messages = [];
    $message_ids_to_mark = [];
    
    while ($row = $result->fetch_assoc()) {
        $msgCreatedIso = !empty($row['created_at']) ? chat_iso8601((string) $row['created_at']) : null;
        $adminMsgCreatedIso = !empty($row['message_created_at']) ? chat_iso8601((string) $row['message_created_at']) : $msgCreatedIso;
        $message = [
            "id" => intval($row['id']),
            "user_id" => intval($row['user_id']),
            "message_id" => $row['message_id'] ? intval($row['message_id']) : null,
            "is_read" => !empty($row['is_read']) ? 1 : 0,
            "created_at" => $msgCreatedIso,
            "message" => null
        ];
        
        // Add message details if available
        if ($row['message_message_id']) {
            $meta = [];
            $rawMeta = $row['metadata'] ?? null;
            if (is_string($rawMeta) && trim($rawMeta) !== '') {
                $decoded = json_decode($rawMeta, true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            } elseif (is_array($rawMeta)) {
                $meta = $rawMeta;
            }

            $message['message'] = [
                "id" => intval($row['message_message_id']),
                "message_type" => $row['message_type'],
                "title" => $row['title'],
                "content" => $row['content'],
                "image_path" => $row['image_path'],
                "country" => $row['country'],
                "is_global" => intval($row['is_global']),
                "created_at" => $adminMsgCreatedIso,
                "metadata" => $meta,
                "metadata_json" => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ];
            foreach ($meta as $k => $v) {
                if (!array_key_exists($k, $message['message'])) {
                    $message['message'][$k] = $v;
                }
            }
            $message['metadata'] = $meta;
            $message['type'] = $row['message_type'];
            foreach ($meta as $k => $v) {
                if (!array_key_exists($k, $message)) {
                    $message[$k] = $v;
                }
            }
        }

        $messages[] = $message;

        if ($mark_as_read && $row['is_read'] == 0) {
            $message_ids_to_mark[] = intval($row['id']);
        }
    }

    $requestIds = [];
    foreach ($messages as $msg) {
        $rid = (int) ($msg['metadata']['request_id'] ?? $msg['message']['metadata']['request_id'] ?? 0);
        $type = (string) ($msg['type'] ?? $msg['message']['message_type'] ?? '');
        if ($rid > 0 && strpos($type, 'withdrawal_') === 0) {
            $requestIds[$rid] = true;
        }
    }

    // Legacy seller cards without metadata: map by merchant + created_at window.
    foreach ($messages as $idx => $msg) {
        $type = (string) ($msg['type'] ?? $msg['message']['message_type'] ?? '');
        $rid = (int) ($msg['metadata']['request_id'] ?? $msg['message']['metadata']['request_id'] ?? 0);
        if ($rid > 0 || $type !== 'withdrawal_seller_request') {
            continue;
        }
        $sellerId = (int) ($msg['user_id'] ?? $user_id);
        $msgCreated = (string) ($msg['created_at'] ?? $msg['message']['created_at'] ?? '');
        if ($sellerId <= 0 || $msgCreated === '') {
            continue;
        }
        $esc = $conn->real_escape_string($msgCreated);
        $q = @$conn->query(
            "SELECT id FROM withdrawal_requests
             WHERE merchant_id = " . (int) $sellerId . "
               AND created_at BETWEEN DATE_SUB('{$esc}', INTERVAL 5 MINUTE)
                                  AND DATE_ADD('{$esc}', INTERVAL 5 MINUTE)
             ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, '{$esc}')) ASC
             LIMIT 1"
        );
        if ($q && ($hit = $q->fetch_assoc())) {
            $foundId = (int) $hit['id'];
            $requestIds[$foundId] = true;
            $messages[$idx]['metadata'] = array_merge($messages[$idx]['metadata'] ?? [], ['request_id' => $foundId]);
            if (isset($messages[$idx]['message']) && is_array($messages[$idx]['message'])) {
                $messages[$idx]['message']['metadata'] = array_merge(
                    $messages[$idx]['message']['metadata'] ?? [],
                    ['request_id' => $foundId]
                );
                $messages[$idx]['message']['request_id'] = $foundId;
            }
            $messages[$idx]['request_id'] = $foundId;
        }
    }

    if (!empty($requestIds)) {
        $ids = implode(',', array_map('intval', array_keys($requestIds)));
        $live = @$conn->query(
            "SELECT id, status, amount, created_at, expires_at,
                    proof_status, proof_required, payment_proof_url, payment_proof_path, proof_expires_at,
                    GREATEST(0, TIMESTAMPDIFF(
                        SECOND, NOW(),
                        COALESCE(expires_at, DATE_ADD(created_at, INTERVAL 24 HOUR))
                    )) AS remaining_seconds,
                    GREATEST(0, TIMESTAMPDIFF(
                        SECOND, NOW(),
                        proof_expires_at
                    )) AS proof_remaining_seconds
             FROM withdrawal_requests
             WHERE id IN ({$ids})"
        );
        $byId = [];
        if ($live) {
            while ($wr = $live->fetch_assoc()) {
                $byId[(int) $wr['id']] = $wr;
            }
        }
        foreach ($messages as &$msg) {
            $rid = (int) ($msg['metadata']['request_id'] ?? $msg['message']['metadata']['request_id'] ?? 0);
            if ($rid <= 0 || empty($byId[$rid])) {
                continue;
            }
            $wr = $byId[$rid];
            $st = strtolower((string) ($wr['status'] ?? ''));
            if ($st === 'completed') {
                $st = 'approved';
            }
            $remain = $st === 'pending' ? (int) ($wr['remaining_seconds'] ?? 0) : 0;
            $statusLabels = [
                'pending' => 'Pending',
                'approved' => 'Completed',
                'rejected' => 'Rejected',
                'expired' => 'Expired',
            ];
            $patch = [
                'status' => $st,
                'amount' => is_numeric($wr['amount'] ?? null) ? (0 + $wr['amount']) : ($msg['metadata']['amount'] ?? 0),
                'request_created_at' => !empty($wr['created_at']) ? chat_iso8601((string) $wr['created_at']) : '',
                'expires_at' => (string) ($wr['expires_at'] ?? ''),
                'remaining_seconds' => $remain,
            ];
            if (isset($statusLabels[$st])) {
                $patch['status_label'] = $statusLabels[$st];
            }
            $origType = (string) ($msg['type'] ?? $msg['message']['message_type'] ?? '');
            // Keep each step as its own message (do not overwrite message_type/title/content).
            // Only hydrate live status/proof metadata so Confirm/Reject and Upload controls stay accurate.
            if ($origType === 'withdrawal_proof_required') {
                $pStatus = strtolower(trim((string) ($wr['proof_status'] ?? 'none')));
                $patch['proof_status'] = $pStatus;
                $patch['proof_required'] = ($pStatus === 'required') ? 1 : 0;
                $patch['proof_remaining_seconds'] = ($pStatus === 'required') ? (int) ($wr['proof_remaining_seconds'] ?? 0) : 0;
                if (!empty($wr['payment_proof_url'])) {
                    $patch['payment_proof_url'] = (string) $wr['payment_proof_url'];
                }
            }
            $msg['metadata'] = array_merge($msg['metadata'] ?? [], $patch);
            if (isset($msg['message']) && is_array($msg['message'])) {
                $msg['message']['metadata'] = array_merge($msg['message']['metadata'] ?? [], $patch);
                foreach ($patch as $k => $v) {
                    $msg['message'][$k] = $v;
                    $msg[$k] = $v;
                }
                $msg['message']['metadata_json'] = json_encode($msg['message']['metadata'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        unset($msg);
    }

    if (function_exists('agency_approval_hydrate_user_messages')) {
        agency_approval_hydrate_user_messages($conn, $messages);
    }
    if (is_file(__DIR__ . '/agency_follow_helpers.php')) {
        require_once __DIR__ . '/agency_follow_helpers.php';
        if (function_exists('agency_follow_hydrate_user_messages')) {
            agency_follow_hydrate_user_messages($conn, $messages);
        }
    }
    
    // Mark messages as read if requested
    if ($mark_as_read && !empty($message_ids_to_mark)) {
        $placeholders = implode(',', array_fill(0, count($message_ids_to_mark), '?'));
        $mark_read_query = "UPDATE user_messages SET is_read = 1 WHERE id IN ($placeholders)";
        $mark_stmt = $conn->prepare($mark_read_query);
        
        if ($mark_stmt) {
            $mark_types = str_repeat('i', count($message_ids_to_mark));
            $mark_stmt->bind_param($mark_types, ...$message_ids_to_mark);
            $mark_stmt->execute();
            $mark_stmt->close();
        }
    }
    
    // Get total count (respecting optional is_read filter) and ALWAYS unfiltered unread_count
    $count_query = "
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN is_read = 0 OR is_read IS NULL THEN 1 ELSE 0 END) as unread
        FROM user_messages
        WHERE user_id = ?
    ";
    $count_stmt = $conn->prepare($count_query);
    $all_total = count($messages);
    $unread_count = 0;
    if ($count_stmt) {
        $count_stmt->bind_param("i", $user_id);
        $count_stmt->execute();
        $count_data = $count_stmt->get_result()->fetch_assoc();
        $all_total = intval($count_data['total'] ?? 0);
        $unread_count = intval($count_data['unread'] ?? 0);
        $count_stmt->close();
    }

    if ($is_read !== null) {
        $total_messages = ($is_read === 0) ? $unread_count : max(0, $all_total - $unread_count);
    } else {
        $total_messages = $all_total;
    }
    
    // Return success response
    echo json_encode([
        "status" => "success",
        "message" => "Messages retrieved successfully",
        "unread_count" => $unread_count,
        "data" => [
            "total_messages" => $total_messages,
            "unread_count" => $unread_count,
            "read_count" => max(0, $all_total - $unread_count),
            "limit" => $limit,
            "offset" => $offset,
            "has_more" => ($offset + $limit) < $total_messages,
            "messages" => $messages
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "An error occurred while retrieving messages",
        "error_details" => $e->getMessage()
    ], JSON_PRETTY_PRINT);
    
    error_log("get_user_messages.php error: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>
