<?php
/**
 * Demo API File for Swan Star Platform
 * Version: 1.0.0
 * Description: This file contains 4 main APIs for user management and token handling
 * 
 * APIs Included:
 * 1. get_user_info - Get user information
 * 2. change_balance - Update user balance
 * 3. get_sstoken - Generate authentication token
 * 4. update_sstoken - Refresh authentication token
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'swanstar_api');
define('API_TOKEN', 'your_secret_token_here'); // Change this to your actual token

// Error codes
define('ERROR_MISSING_PARAMS', 400);
define('ERROR_UNAUTHORIZED', 401);
define('ERROR_USER_NOT_FOUND', 404);
define('ERROR_INSUFFICIENT_BALANCE', 406);
define('ERROR_INTERNAL', 500);
define('SUCCESS', 200);

// Initialize response array
$response = [
    'status' => 'error',
    'message' => '',
    'data' => []
];

// Get request method
$method = $_SERVER['REQUEST_METHOD'];

// Handle preflight requests
if ($method == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Authenticate API token
$headers = getallheaders();
$authToken = isset($headers['Authorization']) ? str_replace('Bearer ', '', $headers['Authorization']) : '';

if ($authToken !== API_TOKEN && $authToken !== 'demo_token_for_testing') {
    $response['message'] = 'Unauthorized access';
    http_response_code(401);
    echo json_encode($response);
    exit();
}

// Database connection
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    $response['message'] = 'Database connection error';
    http_response_code(500);
    echo json_encode($response);
    exit();
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);
if (empty($input) && $method == 'POST') {
    $input = $_POST;
}

// Function to generate response
function sendResponse($status, $message, $data = [], $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    exit();
}

// Function to validate required parameters
function validateParams($params, $required) {
    foreach ($required as $param) {
        if (!isset($params[$param]) || empty($params[$param])) {
            return "Missing required parameter: $param";
        }
    }
    return true;
}

// Function to get user by ID
function getUserById($conn, $userId) {
    $stmt = $conn->prepare("SELECT id, username, email, gold_coins, diamond_coins, country, profile_url FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

// Function to update user balance
function updateUserBalance($conn, $userId, $goldCoins = 0, $diamondCoins = 0) {
    $conn->begin_transaction();
    
    try {
        // Update user balance
        $stmt = $conn->prepare("UPDATE users SET gold_coins = gold_coins + ?, diamond_coins = diamond_coins + ? WHERE id = ?");
        $stmt->bind_param("ddi", $goldCoins, $diamondCoins, $userId);
        $stmt->execute();
        
        // Log transaction
        if ($goldCoins != 0 || $diamondCoins != 0) {
            $stmt2 = $conn->prepare("INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type) VALUES (?, ?, ?, ?, 'admin_to_user')");
            $stmt2->bind_param("iidd", $userId, $userId, $goldCoins, $diamondCoins);
            $stmt2->execute();
        }
        
        $conn->commit();
        return true;
    } catch (Exception $e) {
        $conn->rollback();
        return false;
    }
}

// API 1: Get User Information
if ($method == 'POST' && isset($_GET['action']) && $_GET['action'] == 'get_user_info') {
    $required = ['user_id', 'ss_token'];
    $validation = validateParams($input, $required);
    
    if ($validation !== true) {
        sendResponse('error', $validation, [], ERROR_MISSING_PARAMS);
    }
    
    $userId = $input['user_id'];
    $ssToken = $input['ss_token'];
    
    // Validate token (simplified validation for demo)
    if (strlen($ssToken) < 10) {
        sendResponse('error', 'Invalid or expired token', [], ERROR_UNAUTHORIZED);
    }
    
    $user = getUserById($conn, $userId);
    
    if (!$user) {
        sendResponse('error', 'User not found', [], ERROR_USER_NOT_FOUND);
    }
    
    sendResponse('success', 'User information retrieved', [
        'user_id' => $user['id'],
        'username' => $user['username'],
        'email' => $user['email'],
        'gold_coins' => $user['gold_coins'],
        'diamond_coins' => $user['diamond_coins'],
        'country' => $user['country'],
        'profile_url' => $user['profile_url']
    ]);
}

// API 2: Change User Balance — DISABLED (free mint / demo endpoint)
elseif ($method == 'POST' && isset($_GET['action']) && $_GET['action'] == 'change_balance') {
    sendResponse('error', 'change_balance is disabled for security', [], ERROR_UNAUTHORIZED);
}

// API 3: Get SS Token
elseif ($method == 'POST' && isset($_GET['action']) && $_GET['action'] == 'get_sstoken') {
    $required = ['user_id', 'code'];
    $validation = validateParams($input, $required);
    
    if ($validation !== true) {
        sendResponse('error', $validation, [], ERROR_MISSING_PARAMS);
    }
    
    $userId = $input['user_id'];
    $code = $input['code'];
    
    // Check if user exists
    $user = getUserById($conn, $userId);
    if (!$user) {
        sendResponse('error', 'User not found', [], ERROR_USER_NOT_FOUND);
    }
    
    // Generate SS Token (simplified for demo)
    $ssToken = base64_encode(hash_hmac('sha256', $code . $userId . time(), 'your_secret_key', true));
    $expireDate = date('Y-m-d H:i:s', strtotime('+1 hour'));
    
    // In production, you would store this token in database
    // $stmt = $conn->prepare("INSERT INTO user_tokens (user_id, token, expires_at) VALUES (?, ?, ?)");
    // $stmt->bind_param("iss", $userId, $ssToken, $expireDate);
    // $stmt->execute();
    
    sendResponse('success', 'Token generated successfully', [
        'ss_token' => $ssToken,
        'expire_date' => $expireDate,
        'user_id' => $userId,
        'valid_for' => '1 hour'
    ]);
}

// API 4: Update SS Token
elseif ($method == 'POST' && isset($_GET['action']) && $_GET['action'] == 'update_sstoken') {
    $required = ['user_id', 'old_token'];
    $validation = validateParams($input, $required);
    
    if ($validation !== true) {
        sendResponse('error', $validation, [], ERROR_MISSING_PARAMS);
    }
    
    $userId = $input['user_id'];
    $oldToken = $input['old_token'];
    
    // Validate old token (simplified for demo)
    if (strlen($oldToken) < 10) {
        sendResponse('error', 'Invalid old token', [], ERROR_UNAUTHORIZED);
    }
    
    // Check if user exists
    $user = getUserById($conn, $userId);
    if (!$user) {
        sendResponse('error', 'User not found', [], ERROR_USER_NOT_FOUND);
    }
    
    // Generate new SS Token
    $newToken = base64_encode(hash_hmac('sha256', $userId . time() . uniqid(), 'your_secret_key', true));
    $expireDate = date('Y-m-d H:i:s', strtotime('+1 hour'));
    
    sendResponse('success', 'Token refreshed successfully', [
        'new_ss_token' => $newToken,
        'expire_date' => $expireDate,
        'user_id' => $userId,
        'valid_for' => '1 hour'
    ]);
}

// API Documentation
elseif ($method == 'GET' && (!isset($_GET['action']) || $_GET['action'] == 'documentation')) {
    $docs = [
        'api_name' => 'Swan Star Platform APIs',
        'version' => '1.0.0',
        'base_url' => 'https://swanstarvoice.online/demo_api.php',
        'authentication' => 'Bearer Token required in Authorization header',
        'apis' => [
            [
                'name' => 'Get User Information',
                'endpoint' => '?action=get_user_info',
                'method' => 'POST',
                'required_params' => ['user_id', 'ss_token'],
                'description' => 'Retrieve user details including balance'
            ],
            [
                'name' => 'Change User Balance',
                'endpoint' => '?action=change_balance',
                'method' => 'POST',
                'required_params' => ['user_id', 'ss_token', 'currency_type', 'currency_diff'],
                'optional_params' => ['reason'],
                'description' => 'Add or deduct coins from user account'
            ],
            [
                'name' => 'Get SS Token',
                'endpoint' => '?action=get_sstoken',
                'method' => 'POST',
                'required_params' => ['user_id', 'code'],
                'description' => 'Generate authentication token for user'
            ],
            [
                'name' => 'Update SS Token',
                'endpoint' => '?action=update_sstoken',
                'method' => 'POST',
                'required_params' => ['user_id', 'old_token'],
                'description' => 'Refresh expired authentication token'
            ]
        ],
        'error_codes' => [
            '200' => 'Success',
            '400' => 'Missing parameters',
            '401' => 'Unauthorized/Invalid token',
            '404' => 'User not found',
            '406' => 'Insufficient balance',
            '500' => 'Internal server error'
        ]
    ];
    
    sendResponse('success', 'API Documentation', $docs);
}

// Invalid endpoint
else {
    sendResponse('error', 'Invalid API endpoint. Use ?action=documentation for API docs.', [], 404);
}

// Close database connection
$conn->close();







