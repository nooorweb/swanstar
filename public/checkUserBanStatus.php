<?php
include 'config.php';
header('Content-Type: application/json');

// Read input
$input = json_decode(file_get_contents('php://input'), true);
$user_id = isset($input['user_id']) ? intval($input['user_id']) : 0;
$admin_id = isset($input['admin_id']) ? intval($input['admin_id']) : 0; // optional

if ($user_id <= 0) {
    echo json_encode(["status" => "error", "message" => "User ID required"]);
    exit;
}

try {
    // ✅ Get current ban status
    $stmt = $conn->prepare("
        SELECT id, username, is_banned, ban_reason, banned_by, banned_at, ban_expires_at, last_unban_at, unbanned_by
        FROM users
        WHERE id = ?
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    if (!$user) {
        echo json_encode(["status" => "error", "message" => "User not found"]);
        exit;
    }

    $current_ban_status = null;
    if ($user['is_banned']) {
        $current_ban_status = [
            'ban_reason' => $user['ban_reason'],
            'banned_by' => $user['banned_by'],
            'banned_at' => $user['banned_at'],
            'expires_at' => $user['ban_expires_at'],
            'is_active' => $user['is_banned']
        ];
    }

    // ✅ Get ban history (optional admin filter)
    $sql = "
        SELECT id, username, is_banned, ban_reason, banned_by, banned_at, ban_expires_at, last_unban_at, unbanned_by
        FROM users
        WHERE id = ? 
    ";
    if ($admin_id > 0) {
        $sql .= " AND banned_by = ?";
    }

    $history_stmt = $conn->prepare($sql);

    if ($admin_id > 0) {
        $history_stmt->bind_param("ii", $user_id, $admin_id);
    } else {
        $history_stmt->bind_param("i", $user_id);
    }

    $history_stmt->execute();
    $history_result = $history_stmt->get_result();

    $ban_history = [];
    while ($row = $history_result->fetch_assoc()) {
        if ($row['is_banned'] || $row['last_unban_at']) { // only include bans/unbans
            $ban_history[] = [
                'user_id' => $row['id'],
                'username' => $row['username'],
                'ban_reason' => $row['ban_reason'],
                'banned_by' => $row['banned_by'],
                'banned_at' => $row['banned_at'],
                'expires_at' => $row['ban_expires_at'],
                'unbanned_by' => $row['unbanned_by'],
                'unbanned_at' => $row['last_unban_at'],
                'is_active' => $row['is_banned']
            ];
        }
    }

    echo json_encode([
        "status" => "success",
        "data" => [
            "current_ban_status" => $current_ban_status,
            "ban_history" => $ban_history,
            "timestamp" => date("Y-m-d H:i:s")
        ]
    ]);

} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Failed to get ban status: " . $e->getMessage()
    ]);
}
?>
