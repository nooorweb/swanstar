<?php 
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');

try {
    include 'config.php';
    require_once __DIR__ . '/room_country_helper.php';
    require_once __DIR__ . '/room_voice_engine_helper.php';
    require_once __DIR__ . '/room_profile_moderation_helper.php';
    require_once __DIR__ . '/room_mic_seat_helpers.php';
    
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection failed: " . ($conn->connect_error ?? "Unknown error"));
    }
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database connection error",
        "error" => $e->getMessage()
    ]);
    exit;
}

// ✅ Maximum input validation with detailed error messages
$roomReq = room_request_params();
$errors = [];
$user_id = isset($roomReq['user_id']) ? intval($roomReq['user_id']) : 0;
$id = isset($roomReq['id']) ? intval($roomReq['id']) : 0;
$room_name = isset($roomReq['room_name']) ? trim($roomReq['room_name']) : '';
$topic = isset($roomReq['topic']) && !empty(trim($roomReq['topic'])) ? trim($roomReq['topic']) : null;
$is_private = isset($roomReq['is_private']) ? intval($roomReq['is_private']) : 0;
$password = isset($roomReq['password']) ? trim($roomReq['password']) : '';
$max_participants = isset($roomReq['max_participants']) ? intval($roomReq['max_participants']) : 0;
$status = isset($roomReq['status']) && in_array($roomReq['status'], ['open','closed','ended']) ? $roomReq['status'] : 'open';
$is_pin = isset($roomReq['is_pin']) ? (filter_var($roomReq['is_pin'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0) : 0;
$profile_country = trim((string) ($roomReq['country'] ?? ''));
if ($user_id > 0 && $profile_country !== '') {
    room_ensure_user_country($conn, $user_id, $profile_country);
}

// ✅ Case 1: Fetch single room by id (GET method or POST with id only)
if ($id > 0 && empty($room_name)) {
    try {
        $query = $conn->prepare("SELECT r.*, u.name as creator_name FROM rooms r LEFT JOIN users u ON r.creator_id = u.id WHERE r.id = ?");
        if (!$query) {
            throw new Exception("Query preparation failed: " . $conn->error);
        }
        
        $query->bind_param("i", $id);
        if (!$query->execute()) {
            throw new Exception("Query execution failed: " . $query->error);
        }
        
        $result = $query->get_result();

        if ($result->num_rows > 0) {
            $room = $result->fetch_assoc();
            echo json_encode([
                "status" => "success",
                "message" => "Room fetched successfully",
                "room" => formatRoomData($room),
                "timestamp" => date('Y-m-d H:i:s')
            ]);
        } else {
            echo json_encode([
                "status" => "error",
                "message" => "No room found with this id",
                "searched_id" => $id,
                "timestamp" => date('Y-m-d H:i:s')
            ]);
        }
        $query->close();
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error",
            "message" => "Error fetching room",
            "error" => $e->getMessage()
        ]);
    }
    $conn->close();
    exit;
}

// Case 2: one open room per user (not full history)
if ($user_id > 0 && empty($room_name) && $id == 0) {
    try {
        $row = room_find_primary_open_room($conn, $user_id);
        if ($row) {
            $nameStmt = $conn->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
            $creatorName = null;
            if ($nameStmt) {
                $nameStmt->bind_param('i', $user_id);
                $nameStmt->execute();
                $u = $nameStmt->get_result()->fetch_assoc();
                $nameStmt->close();
                $creatorName = $u['name'] ?? null;
            }
            $row['creator_name'] = $creatorName;
            echo json_encode([
                'status' => 'success',
                'message' => 'User room fetched successfully',
                'rooms' => [formatRoomData($row)],
                'total_rooms' => 1,
                'user_id' => $user_id,
                'timestamp' => date('Y-m-d H:i:s'),
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'No open room found for this user',
                'rooms' => [],
                'total_rooms' => 0,
                'user_id' => $user_id,
                'timestamp' => date('Y-m-d H:i:s'),
            ]);
        }
    } catch (Exception $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Error fetching user rooms',
            'error' => $e->getMessage(),
        ]);
    }
    $conn->close();
    exit;
}

// ✅ MAXIMUM VALIDATION CHECKS (for room creation)
if (!empty($room_name) || $user_id > 0) {
    // Validate user_id
    if ($user_id <= 0) {
        $errors[] = "Invalid user_id - must be greater than 0";
    } else {
        try {
            $check_user = $conn->prepare("SELECT id FROM users WHERE id = ?");
            if ($check_user) {
                $check_user->bind_param("i", $user_id);
                $check_user->execute();
                if ($check_user->get_result()->num_rows === 0) {
                    $errors[] = "User does not exist with id: " . $user_id;
                }
                $check_user->close();
            }
        } catch (Exception $e) {
            $errors[] = "Error checking user: " . $e->getMessage();
        }
    }

    // Validate room_name
    if (!empty($room_name)) {
        if (strlen($room_name) < 3) {
            $errors[] = "Room name must be at least 3 characters long";
        }
        if (strlen($room_name) > 100) {
            $errors[] = "Room name must not exceed 100 characters";
        }
        if (!preg_match('/^[a-zA-Z0-9\s\-_]+$/u', $room_name)) {
            $errors[] = "Room name contains invalid characters. Only letters, numbers, spaces, hyphens and underscores allowed";
        }
    }

    // Validate topic
    if ($topic !== null && strlen($topic) > 500) {
        $errors[] = "Topic must not exceed 500 characters";
    }

    // Validate is_private
    if ($is_private !== 0 && $is_private !== 1) {
        $errors[] = "is_private must be 0 or 1";
    }

    // Validate password
    if (!empty($password)) {
        if (strlen($password) < 4) {
            $errors[] = "Password must be at least 4 characters long";
        }
        if (strlen($password) > 50) {
            $errors[] = "Password must not exceed 50 characters";
        }
    }

    // Validate max_participants
    if ($max_participants < 0) {
        $errors[] = "max_participants cannot be negative";
    }
    if ($max_participants > 0 && $max_participants < 2) {
        $errors[] = "max_participants must be at least 2 or 0 for unlimited";
    }
    if ($max_participants > 1000) {
        $errors[] = "max_participants cannot exceed 1000";
    }

    // Return validation errors
    if (!empty($errors)) {
        echo json_encode([
            "status" => "error",
            "message" => "Validation failed",
            "errors" => $errors,
            "error_count" => count($errors)
        ]);
        $conn->close();
        exit;
    }
}

// ✅ Handle image upload for room_profile with maximum validation
$room_profile = null;
$existingRoomForRequest = $user_id > 0 ? room_find_primary_open_room($conn, $user_id) : null;
$hasRoomProfileUpload =
    (isset($_FILES['room_profile']) && ($_FILES['room_profile']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK)
    || (isset($roomReq['room_profile']) && trim((string) $roomReq['room_profile']) !== '');
if ($existingRoomForRequest && $hasRoomProfileUpload) {
    $roomDpBan = room_profile_is_room_dp_banned($conn, (int) $existingRoomForRequest['id']);
    if (empty($roomDpBan['ok'])) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Room picture moderation is temporarily unavailable. Please try again later.',
        ]);
        $conn->close();
        exit;
    }
    if ($roomDpBan['is_banned']) {
        echo json_encode([
            'status' => 'error',
            'message' => "This room's picture privileges have been suspended. You cannot upload a new room picture until an administrator lifts the ban.",
            'reason' => $roomDpBan['reason'] ?? null,
            'ban_id' => $roomDpBan['ban_id'] ?? null,
        ]);
        $conn->close();
        exit;
    }
}
if (isset($_FILES['room_profile']) && $_FILES['room_profile']['error'] === UPLOAD_ERR_OK) {
    try {
        $upload_dir = 'uploads/room_profiles/';

        $inspection = room_profile_inspect_file((string) $_FILES['room_profile']['tmp_name']);
        if (!$inspection['ok']) {
            throw new Exception($inspection['message']);
        }
        $allowedUpload = room_profile_upload_allowed($conn, $inspection['sha256']);
        if (!$allowedUpload['ok']) {
            throw new Exception($allowedUpload['message']);
        }
        
        // Create directory if it doesn't exist
        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0755, true)) {
                throw new Exception("Failed to create upload directory");
            }
        }
        
        $file_extension = $inspection['extension'];
        $file_name = 'room_profile_' . time() . '_' . uniqid() . '.' . $file_extension;
        $file_path = $upload_dir . $file_name;
        
        if (!move_uploaded_file($_FILES['room_profile']['tmp_name'], $file_path)) {
            throw new Exception("Failed to upload file");
        }
        
        $room_profile = $file_path;
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error",
            "message" => "Image upload error",
            "error" => $e->getMessage()
        ]);
        $conn->close();
        exit;
    }
} elseif (isset($roomReq['room_profile']) && !empty(trim((string) $roomReq['room_profile']))) {
    try {
        $room_profile_data = trim((string) $roomReq['room_profile']);
        $decoded = room_profile_decode_data_uri($room_profile_data);
        if (!$decoded['ok']) {
            throw new Exception($decoded['message']);
        }
        $allowedUpload = room_profile_upload_allowed($conn, $decoded['sha256']);
        if (!$allowedUpload['ok']) {
            throw new Exception($allowedUpload['message']);
        }

        $upload_dir = 'uploads/room_profiles/';
        if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
            throw new Exception("Failed to create upload directory");
        }
        $file_name = 'room_profile_' . time() . '_' . uniqid() . '.' . $decoded['extension'];
        $file_path = $upload_dir . $file_name;
        if (file_put_contents($file_path, $decoded['bytes']) === false) {
            throw new Exception("Failed to save base64 image");
        }
        $room_profile = $file_path;
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error",
            "message" => "Base64 image error",
            "error" => $e->getMessage()
        ]);
        $conn->close();
        exit;
    }
}

// ✅ Case 3: Create new room with maximum validation
if ($user_id <= 0 || empty($room_name)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required fields",
        "required_fields" => ["user_id (>0)", "room_name (not empty)"],
        "provided" => [
            "user_id" => $user_id,
            "room_name" => $room_name
        ]
    ]);
    $conn->close();
    exit;
}

// ✅ Generate unique 6-digit room code with maximum attempts
function generateUniqueRoomCode($conn) {
    $max_attempts = 100;
    $attempts = 0;
    
    do {
        $attempts++;
        if ($attempts > $max_attempts) {
            return false;
        }
        
        $code = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $check = $conn->prepare("SELECT id FROM rooms WHERE room_code = ?");
        if (!$check) {
            return false;
        }
        $check->bind_param("s", $code);
        $check->execute();
        $result = $check->get_result();
        $check->close();
    } while ($result->num_rows > 0);
    
    return $code;
}

try {
    // One open room per user — reuse existing instead of creating duplicates
    $existingRoom = $existingRoomForRequest;
    if ($existingRoom) {
        $room_id = (int)$existingRoom['id'];
        room_close_duplicate_open_rooms($conn, $user_id, $room_id);

        $profileToSave = $room_profile !== null ? $room_profile : ($existingRoom['room_profile'] ?? null);
        $password_hash = null;
        if (!empty($password)) {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
        }

        if ($password_hash !== null) {
            $upd = $conn->prepare("
                UPDATE rooms
                SET name = ?, topic = ?, room_profile = ?, is_private = ?, password = ?,
                    max_participants = ?, status = ?, is_pin = ?, updated_at = NOW()
                WHERE id = ? AND (is_room_dp_banned = 0 OR ? = 0)
            ");
            $upd->bind_param(
                'sssisissii',
                $room_name,
                $topic,
                $profileToSave,
                $is_private,
                $password_hash,
                $max_participants,
                $status,
                $is_pin,
                $room_id,
                $hasRoomProfileUpload
            );
        } else {
            $upd = $conn->prepare("
                UPDATE rooms
                SET name = ?, topic = ?, room_profile = ?, is_private = ?,
                    max_participants = ?, status = ?, is_pin = ?, updated_at = NOW()
                WHERE id = ? AND (is_room_dp_banned = 0 OR ? = 0)
            ");
            $upd->bind_param(
                'sssiisiii',
                $room_name,
                $topic,
                $profileToSave,
                $is_private,
                $max_participants,
                $status,
                $is_pin,
                $room_id,
                $hasRoomProfileUpload
            );
        }
        if (!$upd->execute()) {
            throw new Exception('Failed to update existing room: ' . $upd->error);
        }
        if ($hasRoomProfileUpload && $upd->affected_rows === 0) {
            $upd->close();
            if ($room_profile !== null) {
                room_profile_backup_and_delete($room_profile);
            }
            throw new Exception("This room's picture privileges have been suspended. You cannot upload a new room picture until an administrator lifts the ban.");
        }
        $upd->close();

        $hostCheck = $conn->prepare("SELECT id FROM room_participants WHERE room_id = ? AND user_id = ? LIMIT 1");
        $hostCheck->bind_param('ii', $room_id, $user_id);
        $hostCheck->execute();
        $hasParticipant = $hostCheck->get_result()->num_rows > 0;
        $hostCheck->close();
        if (!$hasParticipant) {
            $is_host = 1;
            $insert_participant = $conn->prepare("INSERT INTO room_participants (room_id, user_id, is_host) VALUES (?, ?, ?)");
            $insert_participant->bind_param('iii', $room_id, $user_id, $is_host);
            $insert_participant->execute();
            $insert_participant->close();
        }

        echo json_encode([
            'status' => 'success',
            'message' => 'Existing room reopened',
            'reused' => true,
            'room' => [
                'room_id' => $room_id,
                'room_code' => $existingRoom['room_code'] ?? null,
                'room_name' => $room_name,
                'topic' => $topic,
                'room_profile' => $profileToSave,
                'is_private' => $is_private,
                'has_password' => !empty($password) || !empty($existingRoom['password']),
                'max_participants' => $max_participants,
                'status' => $status,
                'is_pin' => (bool)$is_pin,
                'created_by' => $user_id,
                'seats_created' => 0,
                'participant_added' => true,
            ],
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
        $conn->close();
        exit;
    }

    $room_code = generateUniqueRoomCode($conn);
    if ($room_code === false) {
        throw new Exception("Failed to generate unique room code");
    }

    // ✅ Handle password and privacy logic
    $password_hash = null;
    if (!empty($password)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        if ($password_hash === false) {
            throw new Exception("Failed to hash password");
        }
    }

    // ✅ Prepare dynamic SQL query
    $fields = ["creator_id", "name", "room_code"];
    $types = "iss";
    $values = [$user_id, $room_name, $room_code];

    // Optional fields
    if ($topic !== null) {
        $fields[] = "topic";
        $types .= "s";
        $values[] = $topic;
    }

    $fields[] = "room_profile";
    $types .= "s";
    $values[] = $room_profile;

    $fields[] = "is_private";
    $types .= "i";
    $values[] = $is_private;

    $fields[] = "password";
    $types .= "s";
    $values[] = $password_hash;

    $fields[] = "max_participants";
    $types .= "i";
    $values[] = $max_participants;

    $fields[] = "status";
    $types .= "s";
    $values[] = $status;

    $fields[] = "is_pin";
    $types .= "i";
    $values[] = $is_pin;

    room_voice_engine_ensure_schema($conn);
    $voice_engine = room_voice_engine_default_for_new_room($conn);
    $fields[] = "voice_engine";
    $types .= "s";
    $values[] = $voice_engine;

    $fields[] = "max_mic_seats";
    $types .= "i";
    $values[] = room_mic_default_count();

    $current_time = date('Y-m-d H:i:s');
    $fields[] = "created_at";
    $types .= "s";
    $values[] = $current_time;

    $fields[] = "updated_at";
    $types .= "s";
    $values[] = $current_time;

    // ✅ Build SQL query
    $placeholders = implode(', ', array_fill(0, count($fields), '?'));
    $sql = "INSERT INTO rooms (" . implode(', ', $fields) . ") VALUES ($placeholders)";

    // ✅ Insert room
    $insert = $conn->prepare($sql);
    if (!$insert) {
        throw new Exception("Database preparation failed: " . $conn->error);
    }

    $insert->bind_param($types, ...$values);

    if (!$insert->execute()) {
        throw new Exception("Failed to create room: " . $insert->error);
    }

    $room_id = $insert->insert_id;
    $insert->close();

    // ✅ Add creator as host
    $is_host = 1;
    $insert_participant = $conn->prepare("INSERT INTO room_participants (room_id, user_id, is_host) VALUES (?, ?, ?)");
    if (!$insert_participant) {
        throw new Exception("Failed to prepare participant: " . $conn->error);
    }
    
    $insert_participant->bind_param("iii", $room_id, $user_id, $is_host);
    if (!$insert_participant->execute()) {
        throw new Exception("Failed to add participant: " . $insert_participant->error);
    }
    $insert_participant->close();

    // ✅ Create room seats
    $seats_created = createRoomSeats($conn, $room_id);

    echo json_encode([
        "status" => "success",
        "message" => "Room created successfully",
        "room" => [
            "room_id" => $room_id,
            "room_code" => $room_code,
            "room_name" => $room_name,
            "topic" => $topic,
            "room_profile" => $room_profile,
            "is_private" => $is_private,
            "has_password" => !empty($password),
            "max_participants" => $max_participants,
            "status" => $status,
            "is_pin" => (bool)$is_pin,
            "created_by" => $user_id,
            "seats_created" => $seats_created,
            "participant_added" => true
        ],
        "timestamp" => date('Y-m-d H:i:s')
    ]);

} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Room creation failed",
        "error" => $e->getMessage()
    ]);
}

$conn->close();
exit;

// ✅ Helper function to format room data
function formatRoomData($room) {
    global $conn;
    require_once __DIR__ . '/room_effects_helpers.php';
    require_once __DIR__ . '/room_moderation_helpers.php';
    require_once __DIR__ . '/room_voice_engine_helper.php';
    $room_profile_url = null;
    if (!empty($room['room_profile'])) {
        if (strpos($room['room_profile'], 'http') === 0) {
            $room_profile_url = $room['room_profile'];
        } else {
            $room_profile_url = 'https://' . $_SERVER['HTTP_HOST'] . '/' . $room['room_profile'];
        }
    }
    
    $payload = [
        "room_id" => (int)$room['id'],
        "room_code" => $room['room_code'],
        "room_name" => $room['name'],
        "topic" => $room['topic'],
        "room_profile" => $room_profile_url,
        "is_private" => (int)$room['is_private'],
        "has_password" => !empty($room['password']),
        "max_participants" => (int)$room['max_participants'],
        "status" => $room['status'],
        "is_pin" => (bool)($room['is_pin'] ?? false),
        "created_by" => (int)$room['creator_id'],
        "creator_name" => $room['creator_name'] ?? null,
        "country" => $room['country'] ?? null,
        "created_at" => $room['created_at'],
        "updated_at" => $room['updated_at'] ?? null
    ];
    if (empty($payload['country']) && !empty($room['creator_id']) && isset($conn) && $conn instanceof mysqli) {
        $payload['country'] = room_lookup_user_country($conn, (int) $room['creator_id']);
    }
    $payload = room_attach_country_fields($payload);
    $payload = room_effects_attach_to_payload($payload, $conn, (int) $room['id']);
    if (function_exists('attachRoomChatMuteToPayload')) {
        $payload = attachRoomChatMuteToPayload($payload, $conn, (int) $room['id']);
    }
    return $payload;
}

// // ✅ Helper function to create room seats
// function createRoomSeats($conn, $room_id) {
//     $successful_seats = 0;
//     $failed_seats = [];
    
//     for ($i = 1; $i <= 20; $i++) {
//         $stmt = $conn->prepare("INSERT INTO room_seats (room_id, seat_number) VALUES (?, ?)");
//         if ($stmt) {
//             $stmt->bind_param("ii", $room_id, $i);
//             if ($stmt->execute()) {
//                 $successful_seats++;
//             } else {
//                 $failed_seats[] = $i;
//             }
//             $stmt->close();
//         } else {
//             $failed_seats[] = $i;
//         }
//     }
    
//     return [
//         "total_seats" => 20,
//         "successful" => $successful_seats,
//         "failed" => count($failed_seats),
//         "failed_seat_numbers" => $failed_seats
//     ];
// }
function createRoomSeats($conn, $room_id) {
    $seatCount = function_exists('room_mic_default_count') ? room_mic_default_count() : 10;
    // First check if seats already exist
    $check = $conn->prepare("SELECT COUNT(*) as count FROM room_seats WHERE room_id = ?");
    if ($check) {
        $check->bind_param("i", $room_id);
        $check->execute();
        $result = $check->get_result();
        $row = $result->fetch_assoc();
        $check->close();
        
        if ($row['count'] > 0) {
            return [
                "total_seats" => $seatCount,
                "successful" => $row['count'],
                "failed" => 0,
                "failed_seat_numbers" => [],
                "note" => "Seats already exist"
            ];
        }
    }
    
    $successful_seats = 0;
    $failed_seats = [];
    
    for ($i = 1; $i <= $seatCount; $i++) {
        $stmt = $conn->prepare("INSERT INTO room_seats (room_id, seat_number) VALUES (?, ?)");
        if ($stmt) {
            $stmt->bind_param("ii", $room_id, $i);
            if ($stmt->execute()) {
                $successful_seats++;
            } else {
                $failed_seats[] = $i;
            }
            $stmt->close();
        } else {
            $failed_seats[] = $i;
        }
    }
    
    return [
        "total_seats" => $seatCount,
        "successful" => $successful_seats,
        "failed" => count($failed_seats),
        "failed_seat_numbers" => $failed_seats
    ];
}







?>















