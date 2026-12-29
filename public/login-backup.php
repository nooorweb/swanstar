<?php
include 'config.php';
// header('Content-Type: application/json');

// Inputs
$identifier = trim($_POST['identifier'] ?? '');
$password   = $_POST['password'] ?? '';
$google_id  = $_POST['google_id'] ?? '';
$name       = $_POST['name'] ?? '';
$email      = $_POST['email'] ?? '';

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