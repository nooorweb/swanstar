<?php
/**
 * GET CHAT USER STATUS API
 * Get online/offline status and/or directional block relationship between two users.
 *
 * Parameters:
 *   Online status:
 *     - user_ids: Array of user IDs to check (optional)
 *     - user_id: Single user ID to check (optional, alternative to user_ids)
 *
 *   Block relationship (directional):
 *     - user_id: Current / viewer user (required for block flags)
 *     - blocked_user_id OR target_user_id: Other user in the chat (required for block flags)
 *
 * Response data may include:
 *   - users: online status list
 *   - blocked_by_me: true if current user blocked the other user
 *   - blocked_me: true if the other user blocked the current user
 */

include 'config.php';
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

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

// Function to check online status via WebSocket
function checkWebSocketStatus($userIds, $host = 'localhost', $port = 8088) {
    $statuses = [];
    
    try {
        $socket = @fsockopen($host, $port, $errno, $errstr, 1);
        if ($socket) {
            // Send request to WebSocket
            $request = json_encode([
                'event' => 'chat:get_online_status',
                'data' => [
                    'user_ids' => $userIds
                ]
            ]);
            
            fwrite($socket, $request);
            
            // Read response (non-blocking, quick check)
            stream_set_blocking($socket, false);
            $response = fread($socket, 4096);
            fclose($socket);
            
            if ($response) {
                $data = json_decode($response, true);
                if ($data && isset($data['data']['users'])) {
                    foreach ($data['data']['users'] as $userStatus) {
                        $statuses[$userStatus['user_id']] = $userStatus['status'];
                    }
                }
            }
        }
    } catch (Exception $e) {
        error_log("WebSocket status check failed: " . $e->getMessage());
    }
    
    return $statuses;
}

/**
 * Read directional block flags from chat_blocked_users.
 * blocked_by_me = viewer blocked other
 * blocked_me    = other blocked viewer
 */
function getDirectionalBlockStatus($conn, $viewer_id, $other_id) {
    $blocked_by_me = false;
    $blocked_me = false;

    $table_check = $conn->query("SHOW TABLES LIKE 'chat_blocked_users'");
    if (!$table_check || $table_check->num_rows === 0) {
        return [
            'blocked_by_me' => false,
            'blocked_me' => false
        ];
    }

    $stmt = $conn->prepare(
        "SELECT
            EXISTS(
                SELECT 1 FROM chat_blocked_users
                WHERE user_id = ? AND blocked_user_id = ?
            ) AS blocked_by_me,
            EXISTS(
                SELECT 1 FROM chat_blocked_users
                WHERE user_id = ? AND blocked_user_id = ?
            ) AS blocked_me"
    );
    if (!$stmt) {
        throw new Exception("Failed to prepare block status query: " . $conn->error);
    }

    $stmt->bind_param("iiii", $viewer_id, $other_id, $other_id, $viewer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $blocked_by_me = ((int) $row['blocked_by_me']) === 1;
        $blocked_me = ((int) $row['blocked_me']) === 1;
    }
    $stmt->close();

    return [
        'blocked_by_me' => $blocked_by_me,
        'blocked_me' => $blocked_me
    ];
}

$user_ids = getParam('user_ids');
$user_id = getParam('user_id');
$blocked_user_id = getParam('blocked_user_id');
$target_user_id = getParam('target_user_id');

// Other party for block relationship (prefer blocked_user_id, fall back to target_user_id)
$other_user_id = $blocked_user_id;
if ($other_user_id === null || $other_user_id === '') {
    $other_user_id = $target_user_id;
}

$viewer_id = !empty($user_id) ? intval($user_id) : 0;
$other_id = ($other_user_id !== null && $other_user_id !== '') ? intval($other_user_id) : 0;
$wants_block_status = ($viewer_id > 0 && $other_id > 0 && $viewer_id !== $other_id);

// Handle single user_id or array for online status.
// When block status is requested, treat user_id as the viewer and check the other user's online status.
if ($wants_block_status) {
    if (empty($user_ids)) {
        $user_ids = [$other_id];
    }
} elseif (!empty($user_id) && empty($user_ids)) {
    $user_ids = [$user_id];
}

if (empty($user_ids) && !$wants_block_status) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameter: user_ids or user_id (and blocked_user_id/target_user_id for block status)"
    ]);
    exit;
}

// Ensure user_ids is an array
if (!empty($user_ids) && !is_array($user_ids)) {
    $user_ids = [$user_ids];
}

$users_status = [];
if (!empty($user_ids)) {
    // Validate and convert to integers
    $user_ids = array_map('intval', $user_ids);
    $user_ids = array_filter($user_ids, function($id) {
        return $id > 0;
    });
    $user_ids = array_values($user_ids);

    if (empty($user_ids) && !$wants_block_status) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid user IDs provided"
        ]);
        exit;
    }
}

try {
    $data = [
        "timestamp" => date('Y-m-d H:i:s')
    ];

    // Online status (when any user IDs to check)
    if (!empty($user_ids)) {
        $wsStatuses = checkWebSocketStatus($user_ids);

        foreach ($user_ids as $userId) {
            $status = isset($wsStatuses[$userId]) ? $wsStatuses[$userId] : 'offline';
            $users_status[] = [
                'user_id' => $userId,
                'status' => $status,
                'is_online' => ($status === 'online')
            ];
        }

        $data['users'] = $users_status;
    }

    // Directional block relationship for current user vs other user
    if ($wants_block_status) {
        $blockFlags = getDirectionalBlockStatus($conn, $viewer_id, $other_id);
        $data['user_id'] = $viewer_id;
        $data['blocked_user_id'] = $other_id;
        $data['target_user_id'] = $other_id;
        $data['blocked_by_me'] = $blockFlags['blocked_by_me'];
        $data['blocked_me'] = $blockFlags['blocked_me'];
        $data['is_blocked'] = $blockFlags['blocked_by_me'] || $blockFlags['blocked_me'];
    } elseif ($viewer_id > 0 && $other_id > 0 && $viewer_id === $other_id) {
        // Same user — no block relationship
        $data['user_id'] = $viewer_id;
        $data['blocked_user_id'] = $other_id;
        $data['target_user_id'] = $other_id;
        $data['blocked_by_me'] = false;
        $data['blocked_me'] = false;
        $data['is_blocked'] = false;
    }

    echo json_encode([
        "status" => "success",
        "message" => "User status retrieved successfully",
        "data" => $data
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

$conn->close();
?>
