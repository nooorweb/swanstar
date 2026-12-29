<?php
/**
 * AGORA TOKEN GENERATION API
 * Generates Agora RTC tokens for video/audio rooms
 * 
 * Endpoint: agora_token.php
 * Method: POST
 * Parameters: action, room_id, user_id, [channel_name, uid]
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle OPTIONS preflight request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ✅ HOME ROUTE (GET method - Documentation)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        "API_Title" => "🎯 AGORA TOKEN GENERATION API",
        "Description" => "Generates dynamic Agora tokens for real-time audio/video rooms",
        "Version" => "1.0",
        "Base_URL" => "https://yourdomain.com/agora_token.php",
        "Available_Actions" => [
            [
                "action" => "generate_token",
                "method" => "POST",
                "description" => "Generate Agora token for joining a room",
                "required_params" => [
                    "room_id" => "Room ID from your database",
                    "user_id" => "User ID requesting the token"
                ],
                "optional_params" => [
                    "channel_name" => "Custom channel name (defaults to 'room_XX')",
                    "uid" => "Custom user ID for Agora (defaults to user_id)"
                ],
                "example_request" => "action=generate_token&room_id=123&user_id=456"
            ],
            [
                "action" => "validate_room",
                "method" => "POST",
                "description" => "Check if room exists and get room details",
                "required_params" => [
                    "room_id" => "Room ID to validate"
                ],
                "example_request" => "action=validate_room&room_id=123"
            ]
        ],
        "Agora_Setup" => [
            "Step_1" => "Get App ID from console.agora.io",
            "Step_2" => "Get App Certificate from console.agora.io",
            "Step_3" => "Update AGORA_APP_ID and AGORA_APP_CERTIFICATE below",
            "Step_4" => "Call API from your mobile app to get token before joining room"
        ],
        "Note" => "Tokens expire in 1 hour. Generate fresh token for each session."
    ], JSON_PRETTY_PRINT);
    exit;
}


// ✅ CONFIGURATION - UPDATE THESE VALUES
// Get these from Agora Console: https://console.agora.io/
define('AGORA_APP_ID', 'dddc2bffb5de4168870ded168e35f39a');          // e.g., 'a1234567890abcdef1234567890abcde'
// define('AGORA_APP_CERTIFICATE', '89e5b73bfa0d428d8106ab63acf78618'); // e.g., 'a1234567890abcdef1234567890abcde1234567890abcdef'
define('AGORA_APP_CERTIFICATE', '690ba5daedd841d282f736ef33a7b811');

// ✅ DATABASE CONNECTION
$host = "localhost";
$username = getenv('DB_USER') ?: 'swanstar';        // Change to your DB username
$password = "";            // Change to your DB password
$database = "swanstar_api"; // Your database name

// Create connection
$conn = new mysqli($host, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    echo json_encode([
        "status" => "error",
        "message" => "Database connection failed: " . $conn->connect_error
    ]);
    exit;
}

// Set charset to UTF-8
$conn->set_charset("utf8mb4");

// ✅ INPUT VALIDATION
$action = $_POST['action'] ?? '';
$room_id = isset($_POST['room_id']) ? intval($_POST['room_id']) : 0;
$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
$channel_name = $_POST['channel_name'] ?? '';
$uid = isset($_POST['uid']) ? intval($_POST['uid']) : $user_id;

// Log incoming request (optional for debugging)
error_log("Agora Token API - Action: $action, Room: $room_id, User: $user_id");

// Validate required parameters
if (empty($action)) {
    echo json_encode([
        "status" => "error",
        "message" => "Action parameter is required",
        "valid_actions" => ["generate_token", "validate_room"]
    ]);
    exit;
}

// ✅ PROCESS ACTIONS
try {
    switch ($action) {
        case 'generate_token':
            generateAgoraToken($room_id, $user_id, $channel_name, $uid, $conn);
            break;
            
        case 'validate_room':
            validateRoom($room_id, $conn);
            break;
            
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action. Use: generate_token or validate_room"
            ]);
            break;
    }
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Server error: " . $e->getMessage()
    ]);
}

// Close database connection
$conn->close();

// ✅ FUNCTION TO GENERATE AGORA TOKEN
function generateAgoraToken($room_id, $user_id, $channel_name, $uid, $conn) {
    // Validate inputs
    if ($room_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Valid room_id is required"
        ]);
        return;
    }
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Valid user_id is required"
        ]);
        return;
    }
    
    // Check if room exists
    $room_check = $conn->prepare("
        SELECT id, room_code, creator_id, name 
        FROM rooms 
        WHERE id = ? AND status = 'open'
    ");
    $room_check->bind_param("i", $room_id);
    $room_check->execute();
    $room_result = $room_check->get_result();
    
    if ($room_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Room not found or closed"
        ]);
        return;
    }
    
    $room_data = $room_result->fetch_assoc();
    
    // Check if user exists
    $user_check = $conn->prepare("
        SELECT id, username, unique_user_id 
        FROM users 
        WHERE id = ?
    ");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    $user_result = $user_check->get_result();
    
    if ($user_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);
        return;
    }
    
    $user_data = $user_result->fetch_assoc();
    
    // Use provided channel name or generate one
    if (empty($channel_name)) {
        $channel_name = "room_" . $room_id . "_" . $room_data['room_code'];
    }
    
    // Generate Agora token
    $token = generateToken($channel_name, $uid);
    
    // Log token generation (optional)
    logTokenGeneration($room_id, $user_id, $channel_name, $uid, $conn);
    
    // Return success response
    echo json_encode([
        "status" => "success",
        "message" => "Token generated successfully",
        "data" => [
            "token" => $token,
            "channel_name" => $channel_name,
            "uid" => $uid,
            "agora_app_id" => AGORA_APP_ID,
            "room_info" => [
                "room_id" => $room_data['id'],
                "room_code" => $room_data['room_code'],
                "room_name" => $room_data['name'],
                "creator_id" => $room_data['creator_id']
            ],
            "user_info" => [
                "user_id" => $user_data['id'],
                "username" => $user_data['username'],
                "unique_id" => $user_data['unique_user_id']
            ],
            "token_expiry" => 3600, // 1 hour
            "generated_at" => date("Y-m-d H:i:s"),
            "expires_at" => date("Y-m-d H:i:s", time() + 3600)
        ]
    ]);
}



// ✅ FUNCTION TO VALIDATE ROOM
function validateRoom($room_id, $conn) {
    if ($room_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Valid room_id is required"
        ]);
        return;
    }
    
    $room_check = $conn->prepare("
        SELECT 
            r.id, 
            r.room_code, 
            r.name, 
            r.topic, 
            r.creator_id,
            r.is_private,
            r.status,
            r.created_at,
            r.room_profile,
            u.username as creator_name,
            u.profile_url as creator_profile,
            COUNT(rp.user_id) as participant_count
        FROM rooms r
        LEFT JOIN users u ON r.creator_id = u.id
        LEFT JOIN room_participants rp ON r.id = rp.room_id
        WHERE r.id = ?
        GROUP BY r.id
    ");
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
    
    // Get seat information
    $seats_query = $conn->prepare("
        SELECT 
            COUNT(*) as total_seats,
            SUM(CASE WHEN is_occupied = 1 THEN 1 ELSE 0 END) as occupied_seats,
            SUM(CASE WHEN is_occupied = 0 THEN 1 ELSE 0 END) as available_seats
        FROM room_seats 
        WHERE room_id = ?
    ");
    $seats_query->bind_param("i", $room_id);
    $seats_query->execute();
    $seats_result = $seats_query->get_result();
    $seats_data = $seats_result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "message" => "Room validated successfully",
        "data" => [
            "room_info" => $room_data,
            "seats_info" => $seats_data,
            "agora_setup" => [
                "app_id" => AGORA_APP_ID,
                "channel_name_suggestion" => "room_" . $room_id . "_" . $room_data['room_code']
            ]
        ]
    ]);
}

// ✅ AGORA TOKEN GENERATION FUNCTION
function generateToken($channelName, $uid) {
    // Check if Agora credentials are set
    if (AGORA_APP_ID === 'YOUR_AGORA_APP_ID_HERE' || AGORA_APP_CERTIFICATE === 'YOUR_AGORA_APP_CERTIFICATE_HERE') {
        throw new Exception("Agora credentials not configured. Please update AGORA_APP_ID and AGORA_APP_CERTIFICATE in the code.");
    }
    
    // Define token privileges
    $privilegeExpiredTs = time() + 3600; // Token expires in 1 hour
    $role = 1; // 1 = Publisher (can stream), 2 = Subscriber (can only watch)
    
    // Generate token using Agora algorithm
    $token = buildTokenWithUid(AGORA_APP_ID, AGORA_APP_CERTIFICATE, $channelName, $uid, $role, $privilegeExpiredTs);
    
    return $token;
}

// ✅ AGORA TOKEN BUILDER FUNCTIONS
function buildTokenWithUid($appId, $appCertificate, $channelName, $uid, $role, $privilegeExpiredTs) {
    return buildTokenWithAccount($appId, $appCertificate, $channelName, $uid, $role, $privilegeExpiredTs);
}

// function buildTokenWithAccount($appId, $appCertificate, $channelName, $account, $role, $privilegeExpiredTs) {
//     $token = AccessToken::init($appId, $appCertificate, $channelName, $account);
//     $token->addPrivilege(AccessToken::Privileges["kJoinChannel"], $privilegeExpiredTs);
    
//     if ($role == 1) {
//         $token->addPrivilege(AccessToken::Privileges["kPublishAudioStream"], $privilegeExpiredTs);
//         $token->addPrivilege(AccessToken::Privileges["kPublishVideoStream"], $privilegeExpiredTs);
//         $token->addPrivilege(AccessToken::Privileges["kPublishDataStream"], $privilegeExpiredTs);
//     }
    
//     return $token->build();
// }
function buildTokenWithAccount($appId, $appCertificate, $channelName, $account, $role, $privilegeExpiredTs) {
    $token = AccessToken::init($appId, $appCertificate, $channelName, $account);
    
    // ✅ FIX: Pass the correct timestamp to privileges
    $token->addPrivilege(AccessToken::Privileges["kJoinChannel"], $privilegeExpiredTs);
    
    if ($role == 1) {
        $token->addPrivilege(AccessToken::Privileges["kPublishAudioStream"], $privilegeExpiredTs);
        $token->addPrivilege(AccessToken::Privileges["kPublishVideoStream"], $privilegeExpiredTs);
        $token->addPrivilege(AccessToken::Privileges["kPublishDataStream"], $privilegeExpiredTs);
    }
    
    return $token->build();
}
// ✅ LOG TOKEN GENERATION (Optional)
function logTokenGeneration($room_id, $user_id, $channel_name, $uid, $conn) {
    $log_query = $conn->prepare("
        INSERT INTO agora_token_logs 
        (room_id, user_id, channel_name, uid, created_at) 
        VALUES (?, ?, ?, ?, NOW())
    ");
    $log_query->bind_param("iisi", $room_id, $user_id, $channel_name, $uid);
    $log_query->execute();
}

// ✅ AGORA ACCESS TOKEN CLASS (Included for completeness)
class AccessToken {
    const Privileges = array(
        "kJoinChannel" => 1,
        "kPublishAudioStream" => 2,
        "kPublishVideoStream" => 3,
        "kPublishDataStream" => 4,
        "kPublishAudioCdn" => 5,
        "kPublishVideoCdn" => 6,
        "kRequestToken" => 7,
        "kLogin" => 101
    );
    
    private $appId;
    private $appCertificate;
    private $channelName;
    private $uid;
    private $message;
    
    public static function init($appId, $appCertificate, $channelName, $uid) {
        $token = new self();
        $token->appId = $appId;
        $token->appCertificate = $appCertificate;
        $token->channelName = $channelName;
        $token->uid = $uid;
        $token->message = new Message();
        return $token;
    }
    
    public function addPrivilege($privilege, $expireTimestamp) {
        $this->message->privileges[$privilege] = $expireTimestamp;
        return $this;
    }
    
//     public function build() {
//         // Serialize message
//         $msg = $this->packMessage();
        
//         // Sign with app certificate
//         $signature = hash_hmac('sha256', $msg, $this->appCertificate, true);
        
//         // Combine signature with message
//         $data = $signature . $msg;
        
//         // Encode in base64
//         // return $this->appId . ":" . base64_encode($data);
// // ✅ CORRECT - Return ONLY the base64 token
// // ✅ CORRECT - Return ONLY the base64 token
// return base64_encode($data);    }
//     public function build() {
//     // Serialize message
//     $msg = $this->packMessage();
    
//     // Sign with app certificate
//     $signature = hash_hmac('sha256', $msg, $this->appCertificate, true);
    
//     // Combine signature with message
//     $data = $signature . $msg;
    
//     // ✅ CORRECT FORMAT - Include App ID prefix
//     return "006" . $this->appId . $this->encodeString($this->channelName) . $this->encodeString($this->uid) . base64_encode($data);
// }

// public function build() {
//     // Serialize message
//     $msg = $this->packMessage();
    
//     // Sign with app certificate
//     $signature = hash_hmac('sha256', $msg, $this->appCertificate, true);
    
//     // Combine signature with message
//     $data = $signature . $msg;
    
//     // ✅ Convert UID to string before encoding
//     $uidString = strval($this->uid);
    
//     // ✅ CORRECT FORMAT - Include App ID prefix
//     return "006" . $this->appId . $this->encodeString($this->channelName) . $this->encodeString($uidString) . base64_encode($data);
// }
public function build() {
    $msg = $this->packMessage();
    $signature = hash_hmac('sha256', $msg, $this->appCertificate, true);
    
    // ✅ FIX: Build proper Agora token format
    $version = pack("n", 6);  // Version 006
    $appIdPacked = pack("H*", $this->appId);  // Convert hex AppID to binary
    
    // Pack channel name
    $channelBytes = $this->channelName;
    $channelPacked = pack("n", strlen($channelBytes)) . $channelBytes;
    
    // Pack UID as string
    $uidString = strval($this->uid);
    $uidPacked = pack("n", strlen($uidString)) . $uidString;
    
    // Combine message
    $message = $version . $appIdPacked . $channelPacked . $uidPacked . $signature . $msg;
    
    return base64_encode($message);
}
// private function encodeString($str) {
//     return pack("n", strlen($str)) . $str;
// }
private function encodeString($str) {
    $str = strval($str); // Convert to string first
    $len = strlen($str);
    return pack("n", $len) . $str;
}
//     private function packMessage() {
//         $this->message->salt = rand(1, 99999999);
// $this->message->ts = time() + 3600; // 1 hour expiration
//         $this->message->messages = array();
        
//         return json_encode($this->message);
//     }
private function packMessage() {
    $this->message->salt = rand(1, 99999999);
    $this->message->ts = time();
    
    // ✅ Pack in BINARY format (not JSON)
    // Pack salt (4 bytes)
    $buffer = pack("N", $this->message->salt);
    
    // Pack timestamp (4 bytes)
    $buffer .= pack("N", $this->message->ts);
    
    // Pack privileges count (2 bytes)
    $buffer .= pack("n", count($this->message->privileges));
    
    // Pack each privilege
    foreach ($this->message->privileges as $privilege => $expire) {
        $buffer .= pack("n", $privilege);
        $buffer .= pack("N", $expire);
    }
    
    return $buffer;
}
}

class Message {
    public $salt;
    public $ts;
    public $privileges = array();
    public $messages = array();
}
?>
































































































































































































