<?php
include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
header('Content-Type: application/json');

/**
 * GET ROOM USERS API
 * Returns all users in a specific room
 * Endpoint: get_room_users.php
 * Method: GET
 * Parameters: room_id
 */

$room_id = isset($_GET['room_id']) ? intval($_GET['room_id']) : 0;
$filter = isset($_GET['filter']) ? strtolower(trim($_GET['filter'])) : (isset($_GET['type']) ? strtolower(trim($_GET['type'])) : '');
$audienceOnly = (isset($_GET['audience_only']) && ($_GET['audience_only'] === '1' || $_GET['audience_only'] === 'true'))
             || (isset($_GET['exclude_seated']) && ($_GET['exclude_seated'] === '1' || $_GET['exclude_seated'] === 'true'))
             || $filter === 'audience';
$seatedOnly = (isset($_GET['seated_only']) && ($_GET['seated_only'] === '1' || $_GET['seated_only'] === 'true'))
            || $filter === 'seated';

if ($room_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid room_id is required"
    ]);
    exit;
}

try {
    // country optional — omit from SELECT when column missing on some DBs
    $hasCountry = false;
    $colChk = @$conn->query("SHOW COLUMNS FROM users LIKE 'country'");
    if ($colChk && $colChk->num_rows > 0) {
        $hasCountry = true;
    }
    $countrySelect = $hasCountry ? 'u.country,' : 'NULL as country,';

    $query = "
        SELECT 
            u.id,
            u.unique_user_id,
            u.name,
            u.email,
            u.phone,
            {$countrySelect}
            u.profile_url,
            u.last_activity,
            MAX(rp.is_host) as is_host,
            MAX(rp.joined_at) as joined_at,
            MAX(ub.banned_until) as banned_until,
            CASE 
                WHEN MAX(ub.banned_until) IS NOT NULL AND MAX(ub.banned_until) > NOW() THEN 'banned'
                ELSE 'active'
            END as ban_status,
            MAX(CASE WHEN rs.seat_number IS NOT NULL THEN 1 ELSE 0 END) as is_seated,
            MAX(rs.seat_number) as seat_number
        FROM room_participants rp
        LEFT JOIN users u_by_id ON u_by_id.id = rp.user_id
        LEFT JOIN users u_by_unique ON u_by_id.id IS NULL AND u_by_unique.unique_user_id = rp.user_id
        INNER JOIN users u ON u.id = COALESCE(u_by_id.id, u_by_unique.id)
        LEFT JOIN user_bans ub ON ub.user_id = u.id AND ub.room_id = rp.room_id
        LEFT JOIN room_seats rs ON rs.room_id = rp.room_id
            AND COALESCE(rs.is_occupied, 0) <> 0
            AND (rs.user_id = u.id OR rs.user_id = u.unique_user_id)
        WHERE rp.room_id = ?
          AND (
              rs.seat_number IS NOT NULL 
              OR rp.joined_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
          )
        GROUP BY u.id
        ORDER BY is_host DESC, u.name ASC
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    $audienceUsers = [];
    $seatedUsers = [];
    $seenPerson = [];

    while ($row = $result->fetch_assoc()) {
        $personId = (int) ($row['id'] ?? 0);
        $publicId = (int) ($row['unique_user_id'] ?? 0);
        if ($personId > 0 && isset($seenPerson[$personId])) {
            continue;
        }
        if ($publicId > 0 && isset($seenPerson[$publicId])) {
            continue;
        }
        if ($personId > 0) {
            $seenPerson[$personId] = true;
        }
        if ($publicId > 0) {
            $seenPerson[$publicId] = true;
        }
        $isSeated = (bool) ($row['is_seated'] ?? false);
        $seatNumber = $row['seat_number'] ? (int) $row['seat_number'] : null;

        $userObj = unique_id_with_display_fields([
            'id' => $row['id'],
            'unique_user_id' => $row['unique_user_id'] ?? '',
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'country' => $row['country'],
            'profile_url' => $row['profile_url'] ?? '',
            'last_activity' => $row['last_activity'],
            'is_host' => boolval($row['is_host']),
            'joined_at' => $row['joined_at'],
            'ban_status' => $row['ban_status'],
            'banned_until' => $row['banned_until'],
            'is_seated' => $isSeated,
            'is_on_mic' => $isSeated,
            'on_seat' => $isSeated ? 1 : 0,
            'seat_number' => $seatNumber
        ], $conn);

        if ($isSeated) {
            $seatedUsers[] = $userObj;
        } else {
            $audienceUsers[] = $userObj;
        }

        if ($audienceOnly && $isSeated) {
            continue;
        }
        if ($seatedOnly && !$isSeated) {
            continue;
        }

        $users[] = $userObj;
    }
    
    // Get room info
    $room_query = "SELECT room_code, room_name, host_user_id FROM rooms WHERE id = ?";
    $room_stmt = $conn->prepare($room_query);
    $room_stmt->bind_param("i", $room_id);
    $room_stmt->execute();
    $room_result = $room_stmt->get_result();
    $room_info = $room_result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "message" => "Room users retrieved successfully",
        "data" => [
            "room_info" => $room_info,
            "users" => $users,
            "audience_users" => $audienceUsers,
            "seated_users" => $seatedUsers,
            "total_users" => count($users),
            "audience_count" => count($audienceUsers),
            "seated_count" => count($seatedUsers),
            "hosts_count" => count(array_filter($users, function($user) { return $user['is_host']; })),
            "banned_users_count" => count(array_filter($users, function($user) { return $user['ban_status'] === 'banned'; }))
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Failed to retrieve room users: " . $e->getMessage()
    ]);
}
?>