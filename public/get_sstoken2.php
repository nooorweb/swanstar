<?php
/**
 * GET SSTOKEN API
 * Fetch existing SSToken (Session Token) for user authentication
 * Tokens expire after 7 days
 * Endpoint: get_sstoken.php
 * Method: POST/GET
 * Parameters: user_id (required)
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle OPTIONS for CORS
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Read and parse input based on content type
$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$json_input = null;
$raw_input = '';

// Read raw input
$raw_input = file_get_contents('php://input');

// Parse based on content type
if (strpos($content_type, 'application/json') !== false) {
    // JSON request
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
} elseif (strpos($content_type, 'application/x-www-form-urlencoded') !== false || strpos($content_type, 'multipart/form-data') !== false) {
    // Form data - already in $_POST
    $json_input = null;
} else {
    // Try to parse as JSON anyway (for cases where content-type isn't set)
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

// Function to get parameters from JSON body or POST
function getParam($key, $default = null) {
    global $json_input;
    
    // Try JSON body first
    if ($json_input !== null && isset($json_input[$key])) {
        $value = $json_input[$key];
        if ($value !== null && $value !== '') {
            return $value;
        }
    }
    // Fallback to POST (works for both form-urlencoded and multipart/form-data)
    if (isset($_POST[$key])) {
        $value = $_POST[$key];
        // Return even if empty string, let validation handle it
        return $value;
    }
    // Fallback to GET
    if (isset($_GET[$key])) {
        $value = $_GET[$key];
        return $value;
    }
    return $default;
}

// Function to get existing token from database and validate expiration
function getExistingToken($userId, $conn) {
    $stmt = $conn->prepare("SELECT token, expires_at FROM game_tokens WHERE user_id = ?");
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $row = $result->fetch_assoc()) {
        $stmt->close();
        
        // Check if token is expired
        $expiresAt = strtotime($row['expires_at']);
        $currentTime = time();
        
        if ($expiresAt <= $currentTime) {
            // Token is expired
            return [
                'token' => $row['token'],
                'expires_at' => $row['expires_at'],
                'expired' => true,
                'expire_date' => $expiresAt * 1000
            ];
        }
        
        // Token is valid
        // Convert expires_at to milliseconds timestamp
        $expiresTimestamp = $expiresAt * 1000;
        
        return [
            'ss_token' => $row['token'],
            'expire_date' => $expiresTimestamp,
            'expired' => false
        ];
    }
    
    $stmt->close();
    return null;
}

// Get user_id parameter
$userId = getParam('user_id');

// If still not set, try direct POST/GET access
if ($userId === null && isset($_POST['user_id'])) {
    $userId = $_POST['user_id'];
}
if ($userId === null && isset($_GET['user_id'])) {
    $userId = $_GET['user_id'];
}

// Validate user_id parameter (not using empty() because "0" is considered empty in PHP)
if ($userId === null || $userId === '') {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Missing user_id parameter"
    ], JSON_PRETTY_PRINT);
    exit;
}

// Convert string userId to integer if needed
$userId = is_numeric($userId) ? (int)$userId : $userId;

try {
    // Check if user exists in database
    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows === 0) {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ], JSON_PRETTY_PRINT);
        exit;
    }
    $stmt->close();
    
    // Get existing token from database
    $tokenData = getExistingToken($userId, $conn);
    
    if (!$tokenData) {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Token not found for this user. Please generate a token first."
        ], JSON_PRETTY_PRINT);
        exit;
    }
    
    // Check if token is expired
    if (isset($tokenData['expired']) && $tokenData['expired'] === true) {
        http_response_code(401);
        echo json_encode([
            "status" => "error",
            "message" => "Token has expired",
            "data" => [
                "user_id" => $userId,
                "expired_at" => $tokenData['expires_at'],
                "expire_date" => $tokenData['expire_date']
            ]
        ], JSON_PRETTY_PRINT);
        exit;
    }
    
    // Success response - token is valid
    echo json_encode([
        "status" => "success",
        "message" => "Token retrieved successfully",
        "data" => [
            "ss_token" => $tokenData['ss_token'],
            "expire_date" => $tokenData['expire_date'],
            "user_id" => $userId,
            "is_valid" => true
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Server error occurred",
        "error" => $e->getMessage()
    ]);
    
    error_log("Get SSToken API Error: " . $e->getMessage());
}

// Close connection
if (isset($conn) && $conn) {
    $conn->close();
}
?>










