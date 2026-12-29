<?php
/**
 * Function to check if user is banned (for login and room entry)
 * @param mysqli $conn Database connection
 * @param int $user_id User ID to check
 * @return array Ban status information
 */
function checkUserBanStatus($conn, $user_id) {
    $current_time = date('Y-m-d H:i:s');
    
    // Check account ban
    $account_stmt = $conn->prepare("
        SELECT 
            id, username, is_banned, ban_reason, banned_at, ban_expires_at,
            CASE 
                WHEN is_banned = 1 AND ban_expires_at IS NOT NULL AND ban_expires_at > ? THEN 'temp_banned'
                WHEN is_banned = 1 AND ban_expires_at IS NULL THEN 'permanent_banned'
                ELSE 'not_banned'
            END as ban_status
        FROM users 
        WHERE id = ?
    ");
    $account_stmt->bind_param("si", $current_time, $user_id);
    $account_stmt->execute();
    $account_result = $account_stmt->get_result();
    
    if ($account_result->num_rows == 0) {
        return ['is_banned' => false, 'message' => 'User not found'];
    }
    
    $user_data = $account_result->fetch_assoc();
    
    // If account is banned
    if ($user_data['is_banned'] == 1) {
        $remaining_time = '';
        if ($user_data['ban_expires_at']) {
            $remaining = strtotime($user_data['ban_expires_at']) - time();
            if ($remaining > 0) {
                $days = floor($remaining / (60 * 60 * 24));
                $hours = floor(($remaining % (60 * 60 * 24)) / (60 * 60));
                $remaining_time = "{$days}d {$hours}h remaining";
            }
        }
        
        return [
            'is_banned' => true,
            'ban_type' => 'account_ban',
            'ban_details' => [
                'user_id' => $user_data['id'],
                'username' => $user_data['username'],
                'ban_reason' => $user_data['ban_reason'] ?? 'Violation of community guidelines',
                'banned_at' => $user_data['banned_at'],
                'ban_expires_at' => $user_data['ban_expires_at'],
                'remaining_time' => $remaining_time,
                'ban_status' => $user_data['ban_status']
            ]
        ];
    }
    
    // Check active room bans
    if (!function_exists('ban_history_ensure_schema')) {
        require_once __DIR__ . '/../../../../user_ban_history_helper.php';
    }
    ban_history_ensure_schema($conn);
    $room_ban_stmt = $conn->prepare("
        SELECT 
            ubh.*,
            r.name as room_name,
            a.username as banned_by_admin
        FROM user_ban_history ubh
        LEFT JOIN rooms r ON ubh.room_id = r.id
        LEFT JOIN admins a ON ubh.banned_by = a.id
        WHERE ubh.user_id = ? 
        AND ubh.is_active = 1
        AND ubh.ban_expires_at > ?
        AND ubh.ban_type = 'room_ban'
    ");
    $room_ban_stmt->bind_param("is", $user_id, $current_time);
    $room_ban_stmt->execute();
    $room_ban_result = $room_ban_stmt->get_result();
    
    $room_bans = [];
    while ($ban = $room_ban_result->fetch_assoc()) {
        $room_bans[] = [
            'room_id' => $ban['room_id'],
            'room_name' => $ban['room_name'],
            'ban_duration' => $ban['ban_duration'],
            'ban_expires_at' => $ban['ban_expires_at'],
            'ban_reason' => $ban['ban_reason'],
            'banned_by' => $ban['banned_by_admin']
        ];
    }
    
    if (!empty($room_bans)) {
        return [
            'is_banned' => true,
            'ban_type' => 'room_ban',
            'room_bans' => $room_bans,
            'message' => 'User is banned from specific rooms'
        ];
    }
    
    return [
        'is_banned' => false,
        'message' => 'User is not banned'
    ];
}
?>


