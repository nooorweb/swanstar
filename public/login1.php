<?php
include 'config.php';
header('Content-Type: application/json');

$logFile = __DIR__ . '/login.log';

function api_log($title, $data = null) {
    global $logFile;

    $entry  = "\n=============================\n";
    $entry .= date('Y-m-d H:i:s') . " | $title\n";

    if ($data !== null) {
        $entry .= print_r($data, true);
    }

    file_put_contents($logFile, $entry, FILE_APPEND);
}

// Log request basics
api_log("REQUEST URI", $_SERVER['REQUEST_URI']);
api_log("REQUEST METHOD", $_SERVER['REQUEST_METHOD']);

// Log headers
if (function_exists('apache_request_headers')) {
    api_log("HEADERS", apache_request_headers());
}

// Log POST data
api_log("POST DATA", $_POST);

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");


// Inputs
$identifier = trim($_POST['identifier'] ?? '');
$password   = $_POST['password'] ?? '';
$google_id  = $_POST['google_id'] ?? '';
$name       = $_POST['name'] ?? '';
$email      = $_POST['email'] ?? '';


function isUserBanned($conn, $user_id, $room_id = null) {
    $current_time = date('Y-m-d H:i:s');

    /**
     * ----------------------------------
     * 1️⃣ CHECK ACCOUNT / GLOBAL BAN
     * ----------------------------------
     */
    $stmt = $conn->prepare("
        SELECT is_banned, ban_reason, ban_expires_at
        FROM users
        WHERE id = ?
        AND is_banned = 1
        AND (ban_expires_at IS NULL OR ban_expires_at > ?)
        LIMIT 1
    ");
    $stmt->bind_param("is", $user_id, $current_time);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $ban = $result->fetch_assoc();
        return [
            'is_banned' => true,
            'ban_type'  => 'account_ban',
            'ban_details' => [
                'room'        => 'All Rooms',
                'ban_reason'  => $ban['ban_reason'] ?? 'Account banned',
                'banned_until'=> $ban['ban_expires_at']
            ]
        ];
    }

    /**
     * ----------------------------------
     * 2️⃣ CHECK ROOM BAN (IF ROOM ID PROVIDED)
     * ----------------------------------
     */
    if ($room_id !== null) {
        $stmt = $conn->prepare("
            SELECT 
                ub.*, 
                r.name AS room_name,
                a.username AS banned_by_admin
            FROM user_bans ub
            LEFT JOIN rooms r ON ub.room_id = r.id
            LEFT JOIN admins a ON ub.banned_by = a.id
            WHERE ub.user_id = ?
            AND ub.room_id = ?
            AND ub.banned_until > ?
            ORDER BY ub.created_at DESC
            LIMIT 1
        ");
        $stmt->bind_param("iis", $user_id, $room_id, $current_time);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $ban = $result->fetch_assoc();
            return [
                'is_banned' => true,
                'ban_type'  => 'room_ban',
                'ban_details' => [
                    'room_id'     => $ban['room_id'],
                    'room_name'   => $ban['room_name'],
                    'ban_reason'  => $ban['ban_reason'],
                    'banned_by'   => $ban['banned_by_admin'],
                    'banned_until'=> $ban['banned_until']
                ]
            ];
        }
    }

    /**
     * ----------------------------------
     * 3️⃣ NO BAN
     * ----------------------------------
     */
    return [
        'is_banned' => false
    ];
}



// Function to get user's agency info
function getUserAgencyInfo($conn, $user_id) {
    $agency_info = [
        'has_agency' => 0, // Changed to 0/1 for boolean
        'agency_details' => null,
        'is_member_of_agency' => 0,
        'member_agencies' => []
    ];
    
    try {
        // Check if user owns an agency
        $stmt = $conn->prepare("SELECT * FROM agencies WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $agency = $result->fetch_assoc();
            $agency_info['has_agency'] = 1;
            $agency_info['agency_details'] = [
                'agency_id' => $agency['id'],
                'agency_name' => $agency['agency_name'],
                'agency_code' => $agency['agency_code'],
                'created_at' => $agency['created_at']
            ];
        }
        
        // Check if user is a member of any agencies
        $stmt = $conn->prepare("
            SELECT a.*, am.joined_at 
            FROM agencies a 
            JOIN agency_members am ON a.id = am.agency_id 
            WHERE am.user_id = ?
        ");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $agency_info['is_member_of_agency'] = 1;
            while ($agency = $result->fetch_assoc()) {
                $agency_info['member_agencies'][] = [
                    'agency_id' => $agency['id'],
                    'agency_name' => $agency['agency_name'],
                    'agency_code' => $agency['agency_code'],
                    'joined_at' => $agency['joined_at']
                ];
            }
        }
        
    } catch (Exception $e) {
        // Silent fail - agency info is optional
        error_log("Agency info error: " . $e->getMessage());
    }
    
    return $agency_info;
}

// Case 1: Continue with Google
if (!empty($google_id)) {
    // Check if Google user already exists
    $stmt = $conn->prepare("SELECT * FROM users WHERE google_id = ?");
    $stmt->bind_param("s", $google_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        // Existing Google user
        $user = $result->fetch_assoc();
    } else {
        // New Google user (auto register)
        $insert = $conn->prepare("INSERT INTO users (google_id, name, email) VALUES (?, ?, ?)");
        $insert->bind_param("sss", $google_id, $name, $email);
        if (!$insert->execute()) {
            echo json_encode(["status" => "error", "message" => "Failed to create Google user"]);
            exit;
        }
        $user_id = $insert->insert_id;
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
    }

    // Get agency information
    $agency_info = getUserAgencyInfo($conn, $user['id']);
    
    // Generate API token
    $token = bin2hex(random_bytes(16));
    $update = $conn->prepare("UPDATE users SET api_token = ? WHERE id = ?");
    $update->bind_param("si", $token, $user['id']);
    $update->execute();

    echo json_encode([
        "status" => "success",
        "message" => "Google login successful",
        "token" => $token,
        "user" => [
            "id" => $user['id'],
            "user_id" => $user['id'],
            "google_id" => $user['google_id'],
            "username" => $user['username'],
            "name" => $user['name'],
            "email" => $user['email'],
            "phone" => $user['phone'],
            "country" => $user['country'],
            "gender" => $user['gender'],
            "dob" => $user['dob'],
            "host" => $user['host'],
            "merchant" => $user['merchant'],
            "merchant_coins" => $user['merchant_coins'],
            "profile_url" => $user['profile_url']
        ],
        "agency_info" => $agency_info
    ]);
    exit;
}

// Case 2: Normal login (email/username + password)
if ($identifier === '' || $password === '') {
    echo json_encode(["status" => "error", "message" => "Missing identifier or password"]);
    exit;
}

$isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL);
if ($isEmail) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
} else {
    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
}
$stmt->bind_param("s", $identifier);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["status" => "error", "message" => "User not found"]);
    exit;
}

$user = $result->fetch_assoc();

// Check if password is set
if (empty($user['password'])) {
    echo json_encode(["status" => "error", "message" => "This account is linked with Google. Use 'Continue with Google' to login."]);
    exit;
}

// Verify password
if (!password_verify($password, $user['password'])) {
    echo json_encode(["status" => "error", "message" => "Invalid password"]);
    exit;
}
// 🔒 CHECK IF USER IS BANNED
$banCheck = isUserBanned($conn, $user['id']);

if ($banCheck['is_banned'] === true) {
    echo json_encode([
        "status" => "banned",
        "message" => "Your account is banned",
        "ban_type" => $banCheck['ban_type'],
        "ban_details" => $banCheck['ban_details']
    ]);
    exit;
}

// Get agency information
$agency_info = getUserAgencyInfo($conn, $user['id']);

// Generate and store token
$token = bin2hex(random_bytes(16));
$update = $conn->prepare("UPDATE users SET api_token = ? WHERE id = ?");
$update->bind_param("si", $token, $user['id']);
$update->execute();

// Response
echo json_encode([
    "status" => "success",
    "message" => "Login successful",
    "token" => $token,
    "user" => [
        "id" => $user['id'],
        "user_id" => $user['id'],
        "google_id" => $user['google_id'],
        "username" => $user['username'],
        "name" => $user['name'],
        "email" => $user['email'],
        "phone" => $user['phone'],
        "country" => $user['country'],
        "gender" => $user['gender'],
        "dob" => $user['dob'],
        "host" => $user['host'],
        "merchant" => $user['merchant'],
        "merchant_coins" => $user['merchant_coins'],
        "profile_url" => $user['profile_url']
    ],
    "agency_info" => $agency_info
]);
?>

















































