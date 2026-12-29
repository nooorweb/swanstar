<?php
/**
 * REGISTER API WITH GOOGLE AUTHENTICATION
 * Handles user registration with Google OAuth integration
 * Endpoint: register.php
 * Method: POST
 * Parameters: [name, email, password, google_id, auth_method]
 * 
 */

include 'config.php';
header('Content-Type: application/json');

function isUserBd($conn, $user_id) {
    $stmt = $conn->prepare("SELECT 1 FROM bd_developers WHERE user_id = ? AND is_bd = 1 LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $r = $stmt->get_result();
    $is = $r && $r->num_rows > 0;
    $stmt->close();
    return $is;
}

// ✅ Input validation
$name = $_POST['name'] ?? '';
$email = $_POST['email'] ?? '';
$password = $_POST['password'] ?? '';
$google_id = $_POST['google_id'] ?? '';
$auth_method = $_POST['auth_method'] ?? 'email'; // 'email' or 'google'

// Validate required fields based on auth method
if ($auth_method === 'email') {
    if (empty($name) || empty($email) || empty($password)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Missing required fields for email registration: name, email, password"
        ]);
        exit;
    }
} elseif ($auth_method === 'google') {
    if (empty($google_id) || empty($email)) {
        echo json_encode([
            "status" => "error", 
            "message" => "Missing required fields for Google registration: google_id, email"
        ]);
        exit;
    }
} else {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid auth_method. Use: email or google"
    ]);
    exit;
}

// Validate email format
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid email format"
    ]);
    exit;
}

try {
    // ✅ Check if user already exists
    $check_user = $conn->prepare("
        SELECT id, name, email, google_id, password, auth_method 
        FROM users 
        WHERE email = ? OR google_id = ?
    ");
    $check_user->bind_param("ss", $email, $google_id);
    $check_user->execute();
    $user_result = $check_user->get_result();
    
    if ($user_result->num_rows > 0) {
        $existing_user = $user_result->fetch_assoc();
        
        // ✅ User exists, handle login/redirect
        if ($auth_method === 'google' && $existing_user['google_id'] === $google_id) {
            // Google user exists, return user data (auto-login)
            echo json_encode([
                "status" => "success",
                "message" => "Google user logged in successfully",
                "data" => [
                    "user_id" => $existing_user['id'],
                    "name" => $existing_user['name'],
                    "email" => $existing_user['email'],
                    "auth_method" => $existing_user['auth_method'],
                    "action" => "login",
                    "is_bd" => isUserBd($conn, (int)$existing_user['id'])
                ]
            ]);
            exit;
        } elseif ($auth_method === 'email' && $existing_user['email'] === $email) {
            // Email user exists
            if (password_verify($password, $existing_user['password'])) {
                // Password correct, login
                echo json_encode([
                    "status" => "success",
                    "message" => "User logged in successfully",
                    "data" => [
                        "user_id" => $existing_user['id'],
                        "name" => $existing_user['name'],
                        "email" => $existing_user['email'],
                        "auth_method" => $existing_user['auth_method'],
                        "action" => "login",
                        "is_bd" => isUserBd($conn, (int)$existing_user['id'])
                    ]
                ]);
                exit;
            } else {
                // Password incorrect
                echo json_encode([
                    "status" => "error", 
                    "message" => "Invalid password for existing email account"
                ]);
                exit;
            }
        } else {
            // Account exists with different auth method
            echo json_encode([
                "status" => "error", 
                "message" => "Account already exists with different authentication method"
            ]);
            exit;
        }
    }
    
    // ✅ Create new user
    $username = generateUsername($name, $email);
    $auth_method_db = $auth_method;
    $password_hash = null;
    
    if ($auth_method === 'email') {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
    }
    
    $insert_user = $conn->prepare("
        INSERT INTO users (name, email, username, password, google_id, auth_method, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");
    $insert_user->bind_param("ssssss", $name, $email, $username, $password_hash, $google_id, $auth_method_db);
    $insert_user->execute();
    
    $user_id = $insert_user->insert_id;
    
    // ✅ Create coins account for new user with 5000 gold coins
    $signupGold = 5000.00;
    $create_coins = $conn->prepare("
        INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at) 
        VALUES (?, ?, 0.00, NOW(), NOW())
        ON DUPLICATE KEY UPDATE gold_coins = gold_coins + VALUES(gold_coins), updated_at = NOW()
    ");
    $create_coins->bind_param("id", $user_id, $signupGold);
    $create_coins->execute();
    $create_coins->close();
    @$conn->query('UPDATE users SET gold_coins = COALESCE(gold_coins, 0) + ' . (float) $signupGold . ' WHERE id = ' . (int) $user_id);
    
    echo json_encode([
        "status" => "success",
        "message" => "User registered successfully",
        "data" => [
            "user_id" => $user_id,
            "name" => $name,
            "email" => $email,
            "username" => $username,
            "auth_method" => $auth_method,
            "action" => "register",
            "is_bd" => false,
            "gold_coins" => $signupGold,
            "signup_reward_gold" => $signupGold,
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Registration failed: " . $e->getMessage()
    ]);
}

/**
 * Generate unique username from name and email
 */
function generateUsername($name, $email) {
    global $conn;
    
    // Try to create username from name
    $base_username = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($name));
    
    if (empty($base_username)) {
        // If name doesn't work, use part of email
        $email_parts = explode('@', $email);
        $base_username = preg_replace('/[^a-zA-Z0-9]/', '', $email_parts[0]);
    }
    
    $username = $base_username;
    $counter = 1;
    
    // Check if username exists and make it unique
    while (true) {
        $check_stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $check_stmt->bind_param("s", $username);
        $check_stmt->execute();
        
        if ($check_stmt->get_result()->num_rows === 0) {
            break;
        }
        
        $username = $base_username . $counter;
        $counter++;
        
        // Safety break
        if ($counter > 100) {
            $username = $base_username . uniqid();
            break;
        }
    }
    
    return $username;
}
?>

<!-- 
HOW TO CALL THIS API:

1. Email Registration:
POST http://yourserver.com/register.php
Content-Type: application/x-www-form-urlencoded

name=John Doe&email=john@example.com&password=securepassword123&auth_method=email

2. Google Registration/Login:
POST http://yourserver.com/register.php
Content-Type: application/x-www-form-urlencoded

name=John Doe&email=john@example.com&google_id=google_123456789&auth_method=google

RESPONSE (New Registration):
{
    "status": "success",
    "message": "User registered successfully",
    "data": {
        "user_id": 123,
        "name": "John Doe",
        "email": "john@example.com",
        "username": "johndoe",
        "auth_method": "email",
        "action": "register"
    }
}

RESPONSE (Existing User Login):
{
    "status": "success",
    "message": "Google user logged in successfully",
    "data": {
        "user_id": 123,
        "name": "John Doe",
        "email": "john@example.com",
        "auth_method": "google",
        "action": "login"
    }
}
-->
