<?php
/**
 * ADMIN ROOM MANAGEMENT API
 * Complete room management system for admin operations
 * Endpoint: admin_room_manager.php
 * Method: POST
 * Parameters: action, [room_id, user_id, admin_id, room_data, target_user_id]
 * 
 */

include 'config.php';
require_once __DIR__ . '/admin_room_manager_features.php';
require_once __DIR__ . '/admin_staff_access_helper.php';
require_once __DIR__ . '/room_profile_moderation_helper.php';
header('Content-Type: application/json');

$rawInput = file_get_contents('php://input');
$jsonBody = [];
if ($rawInput !== false && trim($rawInput) !== '') {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $jsonBody = $decoded;
    }
}
$_POST = array_merge($_GET, $_POST, $jsonBody);

// ✅ Input validation
$action = $_POST['action'] ?? ''; // 'create_room', 'update_room', 'delete_room', 'add_member', 'remove_member', 'get_room_details', 'get_room_users', 'remove_seat_user', 'search_users', 'get_room_transactions'
$admin_id = isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0;
$room_id = isset($_POST['room_id']) ? intval($_POST['room_id']) : 0;
$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
$target_user_id = isset($_POST['target_user_id']) ? intval($_POST['target_user_id']) : 0;

if ($action === 'set_room_kick_ban_protection') {
    antiBanRequireMainWebAdmin($conn, $admin_id);
}

// ✅ Validate required action
if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = [
    'create_room', 'update_room', 'delete_room', 'add_member', 'remove_member',
    'get_room_details', 'get_room_users', 'remove_seat_user', 'search_users',
    'get_room_transactions', 'get_room_messages', 'get_all_rooms', 'get_all_users', 'assign_seat', 'get_available_seats',
    'kick_user', 'ban_user', 'unban_user', 'invite_to_seat', 'get_room_rankings',
    'get_room_block_list', 'get_room_admins', 'add_room_admin', 'remove_room_admin',
    'get_room_emojis', 'save_emoji_tab', 'save_room_emoji', 'delete_room_emoji',
    'get_room_music', 'upload_room_music', 'delete_room_music',
    'get_room_rewards', 'lock_room', 'unlock_room',
    'get_agencies_panel', 'get_agency_admins', 'set_agency_admin',
    'set_room_kick_ban_protection', 'get_room_kick_ban_protection',
    'ban_room_profile', 'list_banned_room_profiles', 'unban_room_profile', 'unban_room_dp',
];

if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: " . implode(', ', $valid_actions)
    ]);
    exit;
}

// ✅ Verify admin privileges (rooms permission / active panel staff — not role=admin only)
function verifyAdmin($conn, $admin_id) {
    $admin_id = admin_staff_resolve_id((int) $admin_id);
    if ($admin_id <= 0) {
        return false;
    }
    $admin = admin_staff_fetch($conn, $admin_id);
    if (!$admin || (isset($admin['is_active']) && (int) $admin['is_active'] === 0)) {
        return false;
    }
    if (admin_staff_has_key($conn, $admin, 'rooms')) {
        return true;
    }
    $role = admin_staff_role($admin);
    return in_array($role, ['admin', 'super_admin', 'sub_admin', 'assistant_manager', 'manager'], true);
}

function verifyRoomProfileModerator($conn, $admin_id) {
    $admin_id = admin_staff_resolve_id((int) $admin_id);
    if ($admin_id <= 0) {
        return false;
    }
    $admin = admin_staff_fetch($conn, $admin_id);
    return $admin
        && (!isset($admin['is_active']) || (int) $admin['is_active'] === 1)
        && admin_staff_has_key($conn, $admin, 'rooms');
}

try {
    $admin_id = admin_staff_resolve_id((int) $admin_id);
    $roomProfileModerationActions = ['update_room', 'ban_room_profile', 'list_banned_room_profiles', 'unban_room_profile', 'unban_room_dp'];
    if (in_array($action, $roomProfileModerationActions, true)
        && ($admin_id <= 0 || !verifyRoomProfileModerator($conn, $admin_id))) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Active admin with rooms permission required',
        ]);
        exit;
    }
    // ✅ Verify admin for all actions except get operations
    if (!in_array($action, $roomProfileModerationActions, true)
        && !in_array($action, ['get_room_details', 'get_room_users', 'search_users', 'get_room_transactions', 'get_room_messages', 'get_all_rooms', 'get_all_users', 'get_room_rankings', 'get_room_block_list', 'get_room_admins', 'get_room_emojis', 'get_room_music', 'get_room_rewards', 'get_agencies_panel', 'get_agency_admins', 'get_available_seats', 'get_room_kick_ban_protection'])) {
        if ($admin_id <= 0 || !verifyAdmin($conn, $admin_id)) {
            echo json_encode([
                "status" => "error", 
                "message" => "Admin authentication required"
            ]);
            exit;
        }
    }

    switch ($action) {
        case 'create_room':
            createRoom($conn, $_POST);
            break;
            
        case 'update_room':
            updateRoom($conn, $_POST);
            break;

        case 'ban_room_profile':
            $result = room_profile_ban_current(
                $conn,
                $room_id,
                $admin_id,
                trim((string) ($_POST['reason'] ?? ''))
            );
            echo json_encode([
                'status' => $result['ok'] ? 'success' : 'error',
                'message' => $result['message'],
                'data' => $result['ok'] ? [
                    'ban_id' => $result['ban_id'],
                    'sha256' => $result['sha256'],
                    'affected_room_ids' => $result['affected_room_ids'],
                ] : null,
            ]);
            break;

        case 'list_banned_room_profiles':
            $bans = room_profile_list_bans(
                $conn,
                (int) ($_POST['limit'] ?? 100),
                (int) ($_POST['offset'] ?? 0)
            );
            foreach ($bans as &$ban) {
                $staff = admin_staff_fetch($conn, (int) ($ban['banned_by_admin_id'] ?? 0));
                $ban['banned_by_admin_name'] = $staff['username'] ?? $staff['name'] ?? null;
            }
            unset($ban);
            echo json_encode([
                'status' => 'success',
                'message' => 'Room picture bans retrieved successfully',
                'data' => [
                    'bans' => $bans,
                ],
            ]);
            break;

        case 'unban_room_profile':
        case 'unban_room_dp':
            $ban_id = (int) ($_POST['ban_id'] ?? 0);
            $target_room_id = (int) ($_POST['room_id'] ?? $room_id ?? 0);
            if ($target_room_id > 0) {
                $result = room_profile_unban_room($conn, $target_room_id, $admin_id);
            } elseif ($ban_id > 0) {
                $result = room_profile_unban($conn, $ban_id, $admin_id);
            } else {
                $result = ['ok' => false, 'message' => 'Either room_id or ban_id is required'];
            }
            echo json_encode([
                'status' => $result['ok'] ? 'success' : 'error',
                'message' => $result['message'],
            ]);
            break;
            
        case 'delete_room':
            deleteRoom($conn, $room_id, $admin_id);
            break;
            
        case 'add_member':
            addMember($conn, $room_id, $target_user_id, $admin_id);
            break;
            
        case 'remove_member':
            removeMember($conn, $room_id, $target_user_id, $admin_id);
            break;
            
        case 'get_room_details':
            getRoomDetails($conn, $room_id);
            break;
            
        case 'get_room_users':
            getRoomUsers($conn, $room_id);
            break;
            
        case 'remove_seat_user':
            removeSeatUser($conn, $room_id, $target_user_id, $admin_id);
            break;
            
        case 'search_users':
            searchUsers($conn, $_POST);
            break;
            
        case 'get_room_transactions':
            getRoomTransactions($conn, $room_id);
            break;
            
        case 'get_room_messages':
            getRoomMessages($conn, $room_id);
            break;
            
        case 'get_all_rooms':
            getAllRooms($conn);
            break;

              case 'get_all_users':
        getAllUsers($conn, $_POST);
        break;
        
    case 'assign_seat':
        $seat_number = isset($_POST['seat_number']) ? intval($_POST['seat_number']) : 0;
        assignUserToSeat($conn, $room_id, $target_user_id, $seat_number, $admin_id);
        break;
        
    case 'get_available_seats':
        getAvailableSeats($conn, $room_id);
        break;

    default:
        if (!handleRoomFeatureAction($conn, $action, $_POST)) {
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action. Use: " . implode(', ', $valid_actions)
            ]);
        }
        break;
        
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}

// ✅ Create Room Function
function createRoom($conn, $data) {
    $creator_id = $data['creator_id'] ?? $data['admin_id'];
    $room_name = trim($data['room_name'] ?? '');
    $topic = trim($data['topic'] ?? '');
    $is_private = isset($data['is_private']) ? intval($data['is_private']) : 0;
    $password = $data['password'] ?? '';
    $max_participants = isset($data['max_participants']) ? intval($data['max_participants']) : 50;
    $is_pin = isset($data['is_pin']) ? (filter_var($data['is_pin'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0) : 0;
    
    // Validate required fields
    if (empty($room_name)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Room name is required"
        ]);
        return;
    }
    
    // Generate unique room code
    $room_code = generateUniqueRoomCode($conn);
    
    // Handle password
    $password_hash = null;
    if (!empty($password)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
    }
    
    // Insert room
    $insert_stmt = $conn->prepare("
        INSERT INTO rooms (room_code, creator_id, name, topic, is_private, password, lock_pin_code, max_participants, status, is_pin)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'open', ?)
    ");
    $lock_pin_code = !empty($password) ? $password : null;
    $insert_stmt->bind_param("sississii", $room_code, $creator_id, $room_name, $topic, $is_private, $password_hash, $lock_pin_code, $max_participants, $is_pin);
    
    if ($insert_stmt->execute()) {
        $room_id = $insert_stmt->insert_id;
        if ($is_pin === 1) {
            require_once __DIR__ . '/room_country_helper.php';
            room_pin_clear_others_same_country($conn, (int) $room_id);
        }
        
        // Add creator as host
        $participant_stmt = $conn->prepare("
            INSERT INTO room_participants (room_id, user_id, is_host, joined_at) 
            VALUES (?, ?, 1, NOW())
        ");
        $participant_stmt->bind_param("ii", $room_id, $creator_id);
        $participant_stmt->execute();
        
        // Initialize seats
        initializeRoomSeats($conn, $room_id);
        
        echo json_encode([
            "status" => "success",
            "message" => "Room created successfully",
            "data" => [
                "room_id" => $room_id,
                "room_code" => $room_code,
                "room_name" => $room_name,
                "topic" => $topic,
                "is_private" => $is_private,
                "max_participants" => $max_participants
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to create room"
        ]);
    }
}

// ✅ Backup + remove old local room profile image
function adminDeleteOldRoomProfile($oldProfilePath) {
    room_profile_backup_and_delete($oldProfilePath);
}

// ✅ Upload room profile from admin multipart request
function adminUploadRoomProfile($conn, $room_id, $file) {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'Failed to upload room picture'];
    }

    $uploadDirRel = 'uploads/room_profiles/';
    $uploadDirAbs = __DIR__ . '/' . $uploadDirRel;
    if (!is_dir($uploadDirAbs)) {
        mkdir($uploadDirAbs, 0755, true);
    }

    $inspection = room_profile_inspect_file((string) $file['tmp_name']);
    if (!$inspection['ok']) {
        return $inspection;
    }
    $allowed = room_profile_upload_allowed($conn, $inspection['sha256']);
    if (!$allowed['ok']) {
        return $allowed;
    }

    $fileExt = $inspection['extension'];
    $uniqueName = 'room_profile_' . intval($room_id) . '_' . time() . '_' . uniqid() . '.' . $fileExt;
    $destinationAbs = $uploadDirAbs . $uniqueName;
    $destinationRel = $uploadDirRel . $uniqueName;

    if (!move_uploaded_file($file['tmp_name'], $destinationAbs)) {
        return ['ok' => false, 'message' => 'Failed to save uploaded room picture'];
    }

    return ['ok' => true, 'path' => $destinationRel, 'sha256' => $inspection['sha256']];
}

// ✅ Update Room Function
function updateRoom($conn, $data) {
    $room_id = intval($data['room_id']);
    $room_name = trim($data['room_name'] ?? '');
    $topic = trim($data['topic'] ?? '');
    $is_private = isset($data['is_private']) ? intval($data['is_private']) : null;
    $password = $data['password'] ?? '';
    $max_participants = isset($data['max_participants']) ? intval($data['max_participants']) : null;
    $status = $data['status'] ?? '';
    $clear_room_profile = !empty($data['clear_room_profile']) && filter_var($data['clear_room_profile'], FILTER_VALIDATE_BOOLEAN);

    if (array_key_exists('room_name', $data)) {
        $roomNameLength = function_exists('mb_strlen') ? mb_strlen($room_name) : strlen($room_name);
        if ($roomNameLength < 3 || $roomNameLength > 100) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Room name must be between 3 and 100 characters',
            ]);
            return;
        }
    }
    
    // Check if room exists
    $room_check = $conn->prepare("SELECT id, creator_id, name, room_profile FROM rooms WHERE id = ?");
    $room_check->bind_param("i", $room_id);
    $room_check->execute();
    $room_result = $room_check->get_result();
    
    if ($room_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Room not found"
        ]);
        return;
    }

    $existingRoom = $room_result->fetch_assoc();
    $oldProfilePath = $existingRoom['room_profile'] ?? null;
    $newProfilePath = null;
    $newProfileHash = null;
    $profileChanged = false;

    $profileChangeRequested =
        (isset($_FILES['room_profile']) && ($_FILES['room_profile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)
        || $clear_room_profile;
    if ($profileChangeRequested) {
        $roomDpBan = room_profile_is_room_dp_banned($conn, $room_id);
        if (empty($roomDpBan['ok'])) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Room picture moderation is temporarily unavailable. Please try again later.',
            ]);
            return;
        }
        if ($roomDpBan['is_banned']) {
            echo json_encode([
                'status' => 'error',
                'message' => "This room's picture privileges are suspended. Lift the active DP ban before changing its picture.",
                'reason' => $roomDpBan['reason'] ?? null,
                'ban_id' => $roomDpBan['ban_id'] ?? null,
            ]);
            return;
        }
    }

    if (isset($_FILES['room_profile']) && ($_FILES['room_profile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadResult = adminUploadRoomProfile($conn, $room_id, $_FILES['room_profile']);
        if (!$uploadResult['ok']) {
            echo json_encode([
                "status" => "error",
                "message" => $uploadResult['message']
            ]);
            return;
        }
        $newProfilePath = $uploadResult['path'];
        $newProfileHash = $uploadResult['sha256'];
        $profileChanged = true;
    } elseif ($clear_room_profile) {
        $newProfilePath = null;
        $profileChanged = true;
    }
    
    // Build update query dynamically
    $update_fields = [];
    $params = [];
    $types = "";
    
    if (!empty($room_name)) {
        $update_fields[] = "name = ?";
        $params[] = $room_name;
        $types .= "s";
    }
    
    if ($topic !== '' || array_key_exists('topic', $data)) {
        $update_fields[] = "topic = ?";
        $params[] = $topic;
        $types .= "s";
    }
    
    if ($is_private !== null) {
        $update_fields[] = "is_private = ?";
        $params[] = $is_private;
        $types .= "i";
    }
    
    if (!empty($password)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $update_fields[] = "password = ?";
        $params[] = $password_hash;
        $types .= "s";
        $update_fields[] = "lock_pin_code = ?";
        $params[] = $password;
        $types .= "s";
    }
    
    if ($max_participants !== null) {
        $update_fields[] = "max_participants = ?";
        $params[] = $max_participants;
        $types .= "i";
    }
    
    if (!empty($status) && in_array($status, ['open', 'closed', 'ended'])) {
        $update_fields[] = "status = ?";
        $params[] = $status;
        $types .= "s";
    }

    // Handle is_pin (true/false) — only one pin per country
    if (isset($data['is_pin'])) {
        $pinVal = filter_var($data['is_pin'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $update_fields[] = "is_pin = ?";
        $params[] = $pinVal;
        $types .= "i";
        if ($pinVal === 1 && function_exists('room_pin_clear_others_same_country')) {
            require_once __DIR__ . '/room_country_helper.php';
            room_pin_clear_others_same_country($conn, (int) $room_id);
        }
    }

    if ($profileChanged) {
        $update_fields[] = "room_profile = ?";
        $params[] = $newProfilePath;
        $types .= "s";
    }

    $update_fields[] = "updated_at = NOW()";
    
    if (count($update_fields) <= 1 && !$profileChanged) {
        echo json_encode([
            "status" => "error", 
            "message" => "No fields to update"
        ]);
        return;
    }
    
    $params[] = $room_id;
    $types .= "i";
    
    $update_sql = "UPDATE rooms SET " . implode(", ", $update_fields) . " WHERE id = ?";
    $update_stmt = $conn->prepare($update_sql);
    if (!$update_stmt) {
        if ($profileChanged && !empty($newProfilePath)) {
            $newAbsolutePath = room_profile_local_path($newProfilePath);
            if ($newAbsolutePath) @unlink($newAbsolutePath);
        }
        echo json_encode(["status" => "error", "message" => "Failed to prepare room update"]);
        return;
    }
    $update_stmt->bind_param($types, ...$params);

    $adminId = admin_staff_resolve_id((int) ($data['admin_id'] ?? 0));
    $creatorId = (int) ($existingRoom['creator_id'] ?? 0);
    try {
        $conn->begin_transaction();
        if (!$update_stmt->execute()) {
            throw new RuntimeException('Failed to update room');
        }
        if ($adminId > 0 && array_key_exists('room_name', $data) && $room_name !== (string) ($existingRoom['name'] ?? '')) {
            if (!room_profile_admin_log(
                $conn,
                $adminId,
                'update_room_name',
                $creatorId,
                ['room_id' => $room_id, 'name' => $existingRoom['name'] ?? ''],
                ['room_id' => $room_id, 'name' => $room_name]
            )) {
                throw new RuntimeException('Failed to record room name audit log');
            }
        }
        if ($adminId > 0 && $profileChanged) {
            if (!room_profile_admin_log(
                $conn,
                $adminId,
                $newProfilePath === null ? 'delete_room_profile' : 'replace_room_profile',
                $creatorId,
                ['room_id' => $room_id, 'path' => $oldProfilePath],
                ['room_id' => $room_id, 'path' => $newProfilePath, 'sha256' => $newProfileHash]
            )) {
                throw new RuntimeException('Failed to record room picture audit log');
            }
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        $update_stmt->close();
        if ($profileChanged && !empty($newProfilePath)) {
            $newAbsolutePath = room_profile_local_path($newProfilePath);
            if ($newAbsolutePath) @unlink($newAbsolutePath);
        }
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        return;
    }
    $update_stmt->close();

    if ($profileChanged && !empty($oldProfilePath) && $oldProfilePath !== $newProfilePath) {
        adminDeleteOldRoomProfile($oldProfilePath);
    }

    $room_profile_url = null;
    if (!empty($newProfilePath)) {
        $room_profile_url = room_profile_absolute_url($newProfilePath);
    } elseif (!$profileChanged && !empty($oldProfilePath)) {
        $room_profile_url = room_profile_absolute_url($oldProfilePath);
    }

    echo json_encode([
        "status" => "success",
        "message" => $profileChanged
            ? ($newProfilePath ? "Room updated and picture changed successfully" : "Room updated and picture removed successfully")
            : "Room updated successfully",
        "data" => [
            "room_id" => $room_id,
            "room_profile" => $room_profile_url,
            "room_profile_url" => $room_profile_url,
            "room_profile_cleared" => $profileChanged && $newProfilePath === null
        ]
    ]);
}

// ✅ Delete Room Function
function deleteRoom($conn, $room_id, $admin_id) {
    // Check if room exists
    $room_check = $conn->prepare("SELECT id FROM rooms WHERE id = ?");
    $room_check->bind_param("i", $room_id);
    $room_check->execute();
    
    if ($room_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Room not found"
        ]);
        return;
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Delete room participants
        $delete_participants = $conn->prepare("DELETE FROM room_participants WHERE room_id = ?");
        $delete_participants->bind_param("i", $room_id);
        $delete_participants->execute();
        
        // Delete room messages
        $delete_messages = $conn->prepare("DELETE FROM room_messages WHERE room_id = ?");
        $delete_messages->bind_param("i", $room_id);
        $delete_messages->execute();
        
        // Delete room seats
        $delete_seats = $conn->prepare("DELETE FROM room_seats WHERE room_id = ?");
        $delete_seats->bind_param("i", $room_id);
        $delete_seats->execute();
        
        // Delete room
        $delete_room = $conn->prepare("DELETE FROM rooms WHERE id = ?");
        $delete_room->bind_param("i", $room_id);
        $delete_room->execute();
        
        // Commit transaction
        $conn->commit();
        
        echo json_encode([
            "status" => "success",
            "message" => "Room deleted successfully"
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to delete room: " . $e->getMessage()
        ]);
    }
}

// ✅ Add Member to Room Function
function addMember($conn, $room_id, $user_id, $admin_id) {
    // Check if room exists
    $room_check = $conn->prepare("SELECT id, status FROM rooms WHERE id = ?");
    $room_check->bind_param("i", $room_id);
    $room_check->execute();
    $room_result = $room_check->get_result();
    
    if ($room_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Room not found"
        ]);
        return;
    }
    
    $room_data = $room_result->fetch_assoc();
    if ($room_data['status'] !== 'open') {
        echo json_encode([
            "status" => "error", 
            "message" => "Room is not open for joining"
        ]);
        return;
    }
    
    // Check if user exists
    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    
    if ($user_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User not found"
        ]);
        return;
    }
    
    // Check if user is already in room
    $participant_check = $conn->prepare("SELECT id FROM room_participants WHERE room_id = ? AND user_id = ?");
    $participant_check->bind_param("ii", $room_id, $user_id);
    $participant_check->execute();
    
    if ($participant_check->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User is already in this room"
        ]);
        return;
    }
    
    // Add user to room
    $insert_stmt = $conn->prepare("
        INSERT INTO room_participants (room_id, user_id, is_host, joined_at) 
        VALUES (?, ?, 0, NOW())
    ");
    $insert_stmt->bind_param("ii", $room_id, $user_id);
    
    if ($insert_stmt->execute()) {
        // Update participant count
        updateParticipantCount($conn, $room_id);
        
        echo json_encode([
            "status" => "success",
            "message" => "User added to room successfully"
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to add user to room"
        ]);
    }
}

// ✅ Remove Member from Room Function


function removeMember($conn, $room_id, $user_id, $admin_id) {
    assertUserNotAntiBanProtected($conn, (int) $user_id);
    error_log("🟡 [START] removeMember() called");
    error_log("📦 Parameters Received: room_id = $room_id, user_id = $user_id, admin_id = $admin_id");

    // Step 1: Check if user is in room
    error_log("🔍 Checking if user $user_id exists in room $room_id...");
    $participant_check = $conn->prepare("SELECT id FROM room_participants WHERE room_id = ? AND user_id = ?");
    if (!$participant_check) {
        error_log("❌ Prepare failed for participant_check: " . $conn->error);
        echo json_encode(["status" => "error", "message" => "Internal error (check prepare failed)"]);
        return;
    }
    $participant_check->bind_param("ii", $room_id, $user_id);
    $participant_check->execute();
    $result = $participant_check->get_result();
    $count = $result->num_rows;
    error_log("📊 User presence check: {$count} record(s) found.");

    if ($count === 0) {
        error_log("⚠️ User $user_id is not a participant in room $room_id.");
        echo json_encode([
            "status" => "error", 
            "message" => "User is not in this room"
        ]);
        return;
    }

    // Step 2: Remove user from room_participants
    error_log("🗑 Removing user $user_id from room_participants table...");
    $delete_stmt = $conn->prepare("DELETE FROM room_participants WHERE room_id = ? AND user_id = ?");
    if (!$delete_stmt) {
        error_log("❌ Prepare failed for delete_stmt: " . $conn->error);
        echo json_encode(["status" => "error", "message" => "Internal error (delete prepare failed)"]);
        return;
    }
    $delete_stmt->bind_param("ii", $room_id, $user_id);

    if ($delete_stmt->execute()) {
        error_log("✅ User $user_id deleted from room_participants.");

        // Step 3: Free the seat if occupied
        error_log("💺 Updating room_seats table for room_id = $room_id, user_id = $user_id...");
        $remove_seat = $conn->prepare("UPDATE room_seats SET user_id = NULL, is_occupied = FALSE WHERE room_id = ? AND user_id = ?");
        if (!$remove_seat) {
            error_log("❌ Prepare failed for remove_seat: " . $conn->error);
        } else {
            $remove_seat->bind_param("ii", $room_id, $user_id);
            $remove_seat->execute();
            error_log("🪑 Seat cleared successfully for user $user_id in room $room_id.");
        }

        // Step 4: Update participant count
        error_log("🔁 Calling updateParticipantCount() for room $room_id...");
        updateParticipantCount($conn, $room_id);
        error_log("📈 Participant count updated successfully.");

        // Step 5: Send success response
        error_log("✅ [SUCCESS] User $user_id removed successfully by admin $admin_id from room $room_id.");
        echo json_encode([
            "status" => "success",
            "message" => "User removed from room successfully"
        ]);
    } else {
        // Error while executing delete
        error_log("❌ Failed to remove user $user_id from room $room_id. Error: " . $delete_stmt->error);
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to remove user from room"
        ]);
    }

    error_log("🏁 [END] removeMember() completed for user_id = $user_id, room_id = $room_id");
}



// ✅ Get Room Details Function
function getRoomDetails($conn, $room_id) {
    $stmt = $conn->prepare("
        SELECT 
            r.*,
            u.name as creator_name,
            u.username as creator_username,
            COUNT(rp.user_id) as participant_count
        FROM rooms r
        JOIN users u ON r.creator_id = u.id
        LEFT JOIN room_participants rp ON r.id = rp.room_id
        WHERE r.id = ?
        GROUP BY r.id, u.id
    ");
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $room_data = $result->fetch_assoc();
        $room_data['room_profile_url'] = room_profile_absolute_url($room_data['room_profile'] ?? '');
        
        // Get seat information
        $seats_stmt = $conn->prepare("
            SELECT COUNT(*) as total_seats, 
                   SUM(is_occupied) as occupied_seats 
            FROM room_seats 
            WHERE room_id = ?
        ");
        $seats_stmt->bind_param("i", $room_id);
        $seats_stmt->execute();
        $seats_data = $seats_stmt->get_result()->fetch_assoc();
        
        $room_data['seats_info'] = $seats_data;
        
        echo json_encode([
            "status" => "success",
            "message" => "Room details retrieved successfully",
            "data" => $room_data
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Room not found"
        ]);
    }
}

// ✅ Get Room Users Function
function getRoomUsers($conn, $room_id) {
    $stmt = $conn->prepare("
        SELECT 
            rp.*,
            u.username,
            u.name,
            u.email,
            u.country,
            rs.seat_number,
            COALESCE(rp.is_admin, 0) AS is_admin,
            COALESCE(u.room_kick_ban_protected, 0) AS room_kick_ban_protected
        FROM room_participants rp
        JOIN users u ON rp.user_id = u.id
        LEFT JOIN room_seats rs ON rp.room_id = rs.room_id AND rp.user_id = rs.user_id AND rs.is_occupied = 1
        WHERE rp.room_id = ?
        ORDER BY rp.is_host DESC, rp.is_admin DESC, rp.joined_at ASC
    ");
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Room users retrieved successfully",
        "data" => [
            "total_users" => count($users),
            "users" => $users
        ]
    ]);
}

// ✅ Remove User from Seat Function
function removeSeatUser($conn, $room_id, $user_id, $admin_id) {
    // Check if user is seated in this room
    $seat_check = $conn->prepare("SELECT id FROM room_seats WHERE room_id = ? AND user_id = ?");
    $seat_check->bind_param("ii", $room_id, $user_id);
    $seat_check->execute();
    
    if ($seat_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User is not seated in this room"
        ]);
        return;
    }
    
    // Remove user from seat
    $update_stmt = $conn->prepare("UPDATE room_seats SET user_id = NULL, is_occupied = FALSE WHERE room_id = ? AND user_id = ?");
    $update_stmt->bind_param("ii", $room_id, $user_id);
    
    if ($update_stmt->execute()) {
        echo json_encode([
            "status" => "success",
            "message" => "User removed from seat successfully"
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to remove user from seat"
        ]);
    }
}
// ✅ Get All Users Function
function getAllUsers($conn, $data = []) {
    $limit = isset($data['limit']) ? intval($data['limit']) : 100;
    $offset = isset($data['offset']) ? intval($data['offset']) : 0;
    
    $stmt = $conn->prepare("
        SELECT 
            id, username, name, email, country, created_at, 
            (SELECT COUNT(*) FROM room_participants WHERE user_id = users.id) as room_count,
            (SELECT COUNT(*) FROM room_seats WHERE user_id = users.id) as seat_count
        FROM users 
        ORDER BY created_at DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param("ii", $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Users retrieved successfully",
        "data" => [
            "total_users" => count($users),
            "users" => $users
        ]
    ]);
}

// ✅ Assign User to Seat Function
function assignUserToSeat($conn, $room_id, $user_id, $seat_number, $admin_id) {
    // Check if room exists
    $room_check = $conn->prepare("SELECT id, max_participants FROM rooms WHERE id = ?");
    $room_check->bind_param("i", $room_id);
    $room_check->execute();
    
    if ($room_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Room not found"
        ]);
        return;
    }
    
    // Check if user exists
    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    
    if ($user_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User not found"
        ]);
        return;
    }
    
    // Check if user is in room
    $participant_check = $conn->prepare("SELECT id FROM room_participants WHERE room_id = ? AND user_id = ?");
    $participant_check->bind_param("ii", $room_id, $user_id);
    $participant_check->execute();
    
    if ($participant_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User is not in this room. Add them to the room first."
        ]);
        return;
    }
    
    // Check if seat exists and is available
    $seat_check = $conn->prepare("SELECT id, user_id FROM room_seats WHERE room_id = ? AND seat_number = ?");
    $seat_check->bind_param("ii", $room_id, $seat_number);
    $seat_check->execute();
    $seat_result = $seat_check->get_result();
    
    if ($seat_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Seat not found"
        ]);
        return;
    }
    
    $seat_data = $seat_result->fetch_assoc();
    if ($seat_data['user_id'] !== null) {
        echo json_encode([
            "status" => "error", 
            "message" => "Seat is already occupied"
        ]);
        return;
    }
    
    // Check if user is already seated in this room
    $user_seat_check = $conn->prepare("SELECT id FROM room_seats WHERE room_id = ? AND user_id = ?");
    $user_seat_check->bind_param("ii", $room_id, $user_id);
    $user_seat_check->execute();
    
    if ($user_seat_check->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User is already seated in this room"
        ]);
        return;
    }
    
    // Assign user to seat
    $update_stmt = $conn->prepare("UPDATE room_seats SET user_id = ?, is_occupied = TRUE WHERE room_id = ? AND seat_number = ?");
    $update_stmt->bind_param("iii", $user_id, $room_id, $seat_number);
    
    if ($update_stmt->execute()) {
        echo json_encode([
            "status" => "success",
            "message" => "User assigned to seat successfully"
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to assign user to seat"
        ]);
    }
}

// ✅ Get Available Seats Function
function getAvailableSeats($conn, $room_id) {
    $stmt = $conn->prepare("
        SELECT 
            rs.*,
            u.username,
            u.name
        FROM room_seats rs
        LEFT JOIN users u ON rs.user_id = u.id
        WHERE rs.room_id = ?
        ORDER BY rs.seat_number ASC
    ");
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $seats = [];
    while ($row = $result->fetch_assoc()) {
        $seats[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Seats retrieved successfully",
        "data" => [
            "total_seats" => count($seats),
            "seats" => $seats
        ]
    ]);
}
// ✅ Search Users Function
function searchUsers($conn, $data) {
    $search_term = $data['search_term'] ?? '';
    $limit = isset($data['limit']) ? intval($data['limit']) : 20;
    
    if (empty($search_term)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Search term is required"
        ]);
        return;
    }
    
    $search_like = "%$search_term%";
    $stmt = $conn->prepare("
        SELECT id, unique_user_id, username, name, email, country, created_at
        FROM users 
        WHERE username LIKE ? OR name LIKE ? OR email LIKE ?
           OR CAST(id AS CHAR) = ? OR unique_user_id = ?
        LIMIT ?
    ");
    $stmt->bind_param("sssssi", $search_like, $search_like, $search_like, $search_term, $search_term, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Users search completed",
        "data" => [
            "total_results" => count($users),
            "users" => $users
        ]
    ]);
}

// ✅ Get Room Transactions Function
function getRoomTransactions($conn, $room_id) {
    $stmt = $conn->prepare("
        SELECT 
            ct.*,
            sender.username as sender_name,
            receiver.username as receiver_name
        FROM coin_transactions ct
        JOIN users sender ON ct.sender_id = sender.id
        JOIN users receiver ON ct.receiver_id = receiver.id
        WHERE ct.room_id = ?
        ORDER BY ct.created_at DESC
        LIMIT 50
    ");
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $transactions = [];
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Room transactions retrieved successfully",
        "data" => [
            "total_transactions" => count($transactions),
            "transactions" => $transactions
        ]
    ]);
}

// ✅ Get Room Messages Function
function getRoomMessages($conn, $room_id) {
    $limit = isset($_POST['limit']) ? max(1, min(200, intval($_POST['limit']))) : 100;
    $stmt = $conn->prepare("
        SELECT rm.id, rm.room_id, rm.user_id, rm.message, rm.created_at,
               u.username, u.name, u.profile_url
        FROM room_messages rm
        LEFT JOIN users u ON u.id = rm.user_id
        WHERE rm.room_id = ?
        ORDER BY rm.created_at DESC, rm.id DESC
        LIMIT ?
    ");
    $stmt->bind_param("ii", $room_id, $limit);
    $stmt->execute();
    $result = $stmt->get_result();

    $messages = [];
    while ($row = $result->fetch_assoc()) {
        $messages[] = $row;
    }

    echo json_encode([
        "status" => "success",
        "message" => "Room messages retrieved successfully",
        "data" => [
            "total_messages" => count($messages),
            "messages" => $messages
        ]
    ]);
}

// ✅ Get All Rooms Function
function getAllRooms($conn) {
    $search = trim((string) ($_POST['search'] ?? $_GET['search'] ?? $_POST['user_id'] ?? ''));

    $sql = "
        SELECT 
            r.*,
            u.name as creator_name,
            u.username as creator_username,
            COALESCE(NULLIF(CAST(u.unique_user_id AS CHAR), ''), CAST(u.id AS CHAR)) as creator_unique_id,
            u.unique_user_id as creator_unique_user_id,
            COUNT(DISTINCT rp.user_id) as participant_count
        FROM rooms r
        JOIN users u ON u.id = COALESCE(NULLIF(r.host_user_id, 0), r.creator_id)
        LEFT JOIN room_participants rp ON r.id = rp.room_id
    ";

    if ($search !== '') {
        $esc = $conn->real_escape_string($search);
        $sql .= " WHERE (
            r.name LIKE '%{$esc}%'
            OR r.room_code LIKE '%{$esc}%'
            OR r.topic LIKE '%{$esc}%'
            OR u.name LIKE '%{$esc}%'
            OR u.username LIKE '%{$esc}%'
            OR CAST(u.unique_user_id AS CHAR) LIKE '%{$esc}%'
            OR CAST(r.creator_id AS CHAR) = '{$esc}'
            OR CAST(r.id AS CHAR) = '{$esc}'
            OR EXISTS (
                SELECT 1
                FROM room_participants rp2
                INNER JOIN users u2 ON u2.id = rp2.user_id
                WHERE rp2.room_id = r.id
                  AND (
                    CAST(u2.id AS CHAR) = '{$esc}'
                    OR CAST(u2.unique_user_id AS CHAR) LIKE '%{$esc}%'
                    OR u2.username LIKE '%{$esc}%'
                  )
            )
        )";
    }

    $sql .= " GROUP BY r.id, u.id ORDER BY r.created_at DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $rooms = [];
    while ($row = $result->fetch_assoc()) {
        $row['room_profile_url'] = room_profile_absolute_url($row['room_profile'] ?? '');
        $rooms[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "All rooms retrieved successfully",
        "data" => [
            "total_rooms" => count($rooms),
            "search" => $search,
            "rooms" => $rooms
        ]
    ]);
}

// ✅ Helper Functions

function generateUniqueRoomCode($conn) {
    do {
        $code = str_pad(random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $check = $conn->prepare("SELECT id FROM rooms WHERE room_code = ?");
        $check->bind_param("s", $code);
        $check->execute();
        $result = $check->get_result();
    } while ($result->num_rows > 0);
    return $code;
}

function initializeRoomSeats($conn, $room_id) {
    $insert_seat = $conn->prepare("INSERT INTO room_seats (room_id, seat_number, is_occupied) VALUES (?, ?, FALSE)");
    for ($i = 1; $i <= 10; $i++) {
        $insert_seat->bind_param("ii", $room_id, $i);
        $insert_seat->execute();
    }
}

function updateParticipantCount($conn, $room_id) {
    $count_stmt = $conn->prepare("
        UPDATE rooms 
        SET participant_count = (SELECT COUNT(*) FROM room_participants WHERE room_id = ?),
            updated_at = NOW() 
        WHERE id = ?
    ");
    $count_stmt->bind_param("ii", $room_id, $room_id);
    $count_stmt->execute();
}
?>
