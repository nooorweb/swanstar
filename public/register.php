<?php
// Prevent any output before JSON and suppress warnings/errors
error_reporting(0);
ini_set('display_errors', 0);

// Start output buffering to catch any unwanted output
ob_start();

include 'config.php';
require_once __DIR__ . '/ip_ban_helper.php';
require_once __DIR__ . '/device_accounts_helper.php';
require_once __DIR__ . '/ban_enforcement_helper.php';
require_once __DIR__ . '/mobile_api_compat_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/referral_apply_helper.php';
require_once __DIR__ . '/session_auth_helper.php';

// Set proper headers for JSON response
header('Content-Type: application/json; charset=utf-8', true);
header('Cache-Control: no-store, no-cache, must-revalidate', true);
header('Pragma: no-cache', true);

// Clean any output that might have been generated
ob_clean();

// Allow JSON body (Flutter sends application/json) in addition to form POST
$json_input = [];
if (($raw = file_get_contents('php://input')) !== false && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json_input = $decoded;
        foreach ($decoded as $k => $v) {
            if (!isset($_POST[$k])) {
                $_POST[$k] = $v;
            }
            if (!isset($_GET[$k])) {
                $_GET[$k] = $v;
            }
        }
    }
}
$req = array_merge($_GET, $json_input, $_POST);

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

// Get Authorization header from multiple sources (Flutter variants supported)
$authHeader = mobile_read_auth_header();

// Expected format: "Bearer <CHANGE_ME>" (+ mobile compat variants)
$expectedToken = "Bearer $API_TOKEN";

// Compare the full header value (with Bearer prefix)
if (!mobile_api_token_valid($API_TOKEN)) {
    ob_clean();
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8', true);
    
    // Debug info (remove in production)
    $debug_info = [
        "status" => "error",
        "message" => "Unauthorized access",
        "debug" => [
            "received" => $authHeader ? substr($authHeader, 0, 20) . "..." : "empty",
            "expected_length" => strlen($expectedToken),
            "received_length" => strlen($authHeader),
            "headers_available" => $authHeader !== '',
            "server_auth" => isset($_SERVER['HTTP_AUTHORIZATION'])
        ]
    ];
    
    echo json_encode($debug_info);
    exit;
}

// collect POST/JSON data safely
$google_id          = isset($req['google_id']) ? trim((string) $req['google_id']) : null;
$username           = isset($req['username']) ? trim((string) $req['username']) : ''; // blank allowed
$email              = trim((string) ($req['email'] ?? $req['google_email'] ?? ''));
$name               = trim((string) ($req['name'] ?? $req['google_name'] ?? $req['display_name'] ?? ''));
$phone              = isset($req['phone']) ? trim((string) $req['phone']) : '';
$country            = isset($req['country']) ? trim((string) $req['country']) : '';
$gender             = isset($req['gender']) ? trim((string) $req['gender']) : '';
$dob                = isset($req['dob']) ? trim((string) $req['dob']) : null;
$host               = isset($req['host']) ? intval($req['host']) : 0;
// Signup cannot create a coin seller. Admin / seller tools set merchant later.
$merchant           = 0;
$merchant_coins     = 0;
$password           = isset($req['password']) ? $req['password'] : null;
$user_referral_code = isset($req['user_referral_code']) ? $req['user_referral_code'] : null;
$mac_address        = trim((string) ($req['mac_address'] ?? ''));
$device_id          = function_exists('ipban_client_device_id') ? ipban_client_device_id($req) : '';
$device_platform    = function_exists('ipban_client_device_platform') ? ipban_client_device_platform($req) : '';
$fcm_token          = trim((string) ($req['fcm_token'] ?? $req['fcmToken'] ?? ''));

// 🌐 IP / MAC / DEVICE BAN CHECK — block before registration
$client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
$ipmac_ban = ipban_check($conn, $client_ip, $mac_address, $device_id);
if ($ipmac_ban !== null) {
    ob_clean();
    echo json_encode(ipban_deny_payload($ipmac_ban));
    exit;
}

/* ---------- CHECK USER EXIST WITH REFERRAL CODE ---------- */
/* ---------- CHECK USER EXIST WITH REFERRAL CODE (STRICT) ---------- */
if (!empty($user_referral_code) && !referral_invite_enabled($conn)) {
    // Invite feature disabled from admin — ignore code so registration still works
    $user_referral_code = null;
}
if (!empty($user_referral_code)) {
    $user_referral_code = strtoupper(trim((string) $user_referral_code));
    $checkReferrer = $conn->prepare(
        "SELECT id, my_referral_code FROM users WHERE UPPER(TRIM(my_referral_code)) = ? LIMIT 1"
    );

    if (!$checkReferrer) {
        echo json_encode([
            "status" => "error",
            "message" => "Server error. Please try again."
        ]);
        exit;
    }

    $checkReferrer->bind_param("s", $user_referral_code);
    $checkReferrer->execute();
    $refRes = $checkReferrer->get_result();

    // ❌ INVALID REFERRAL CODE → STOP REGISTRATION
    if ($refRes->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid referral code"
        ]);
        exit;
    }
    $refRow = $refRes->fetch_assoc();
    if (!empty($refRow['my_referral_code'])) {
        $user_referral_code = (string) $refRow['my_referral_code'];
    }
    $checkReferrer->close();
}

/* ---------- GENERATE MY REFERRAL CODE ---------- */
do {
    $my_referral_code = strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
    $check = $conn->prepare("SELECT 1 FROM users WHERE my_referral_code = ?");
    $check->bind_param("s", $my_referral_code);
    $check->execute();
    $exists = $check->get_result()->num_rows;
} while ($exists);

// validation: email required
if (empty($email)) {
    echo json_encode(["status" => "error", "message" => "Missing required field: email"]);
    exit;
}

// if google_id not provided, password required
if (empty($google_id) && empty($password)) {
    echo json_encode(["status" => "error", "message" => "Password required for non-Google signup"]);
    exit;
}

// helper, generate unique 6-7 digit numeric id
// function generate_unique_user_id($conn, $maxAttempts = 20) {
//     $attempt = 0;
//     while ($attempt < $maxAttempts) {
//         // Always generate a 8-digit number
//  $candidate = mt_rand(10000000, 99999999);

//         $stmt = $conn->prepare("SELECT id FROM users WHERE unique_user_id = ?");
//         if (!$stmt) {
//             return false;
//         }
//         $stmt->bind_param("s", $candidate);
//         $stmt->execute();
//         $res = $stmt->get_result();

//         if ($res && $res->num_rows === 0) {
//             return $candidate;
//         }
//         $attempt++;
//     }
//     return false;
// }
function generate_unique_user_id($conn, $maxAttempts = 30) {
    $attempt = 0;

    while ($attempt < $maxAttempts) {

        // Step 1: Generate ID starting with 86 followed by 6 random digits
        // ID format: 86XXXXXX (8 digits total)
        $random_part = str_pad(mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $candidate = '86' . $random_part;

        // Step 2: Check DB for usage
        $stmt = $conn->prepare("SELECT id FROM users WHERE unique_user_id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("s", $candidate);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res && $res->num_rows === 0) {
            return $candidate;
        }

        $attempt++;
    }
    return false;
}


// check duplicates by email
$dupStmt = $conn->prepare("SELECT id, google_id, email FROM users WHERE email = ?");
if (!$dupStmt) {
    echo json_encode(["status" => "error", "message" => "SQL prepare failed: " . $conn->error]);
    exit;
}
$dupStmt->bind_param("s", $email);
$dupStmt->execute();
$dupRes = $dupStmt->get_result();

if ($dupRes && $dupRes->num_rows > 0) {
    $existing = $dupRes->fetch_assoc();

    // if google_id matches, return user
    if (!empty($google_id) && !empty($existing['google_id']) && $existing['google_id'] === $google_id) {
        $session = session_deny_shared_device(session_issue_new_token($conn, (int)$existing['id'], $fcm_token, $device_id));
        $token = $session['token'] ?? '';
        $existing['token'] = $token;
        echo json_encode([
            "status" => "success",
            "message" => "User already registered via Google",
            "user" => $existing,
            "token" => $token,
            "is_bd" => isUserBd($conn, (int)$existing['id'])
        ]);
        exit;
    }

    echo json_encode(["status" => "error", "message" => "Email already exists"]);
    exit;
}

// check if google_id exists (login-like)
if (!empty($google_id)) {
    $gstmt = $conn->prepare("SELECT * FROM users WHERE google_id = ?");
    if (!$gstmt) {
        echo json_encode(["status" => "error", "message" => "SQL prepare failed: " . $conn->error]);
        exit;
    }
    $gstmt->bind_param("s", $google_id);
    $gstmt->execute();
    $gres = $gstmt->get_result();
    if ($gres && $gres->num_rows > 0) {
        $user = $gres->fetch_assoc();
        $session = session_deny_shared_device(session_issue_new_token($conn, (int)$user['id'], $fcm_token, $device_id));
        $token = $session['token'] ?? '';
        $user['token'] = $token;
        echo json_encode([
            "status" => "success",
            "message" => "Google user already exists",
            "user" => $user,
            "token" => $token,
            "is_bd" => isUserBd($conn, (int)$user['id'])
        ]);
        exit;
    }
}

// Re-check device limit immediately before insert (after duplicate/existing-user exits)
$deviceLimit = device_accounts_check_register($conn, $device_id, 'register.php:pre_insert');
if ($deviceLimit !== null) {
    ob_clean();
    http_response_code(403);
    echo json_encode($deviceLimit);
    exit;
}

// generate unique_user_id
$unique_user_id = generate_unique_user_id($conn);
if ($unique_user_id === false) {
    echo json_encode(["status" => "error", "message" => "Failed to generate unique user id"]);
    exit;
}

// password hash if provided: For Google signup, do not store a password
$pwHash = null;
if (empty($google_id) && !empty($password)) {
    $pwHash = password_hash($password, PASSWORD_DEFAULT);
}

// Note: username is allowed to be blank, we do not auto-generate it anymore.

// safely insert new user, now including unique_user_id
$query = "
INSERT INTO users (
    google_id, username, password, name, email, phone,
    country, gender, dob,
    host, merchant, merchant_coins,
    unique_user_id, my_referral_code, user_referral_code
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
";
$insert = $conn->prepare($query);

if (!$insert) {
    echo json_encode(["status" => "error", "message" => "SQL prepare failed: " . $conn->error]);
    exit;
}

$dobSafe = !empty($dob) ? $dob : null;

$insert->bind_param(
    "sssssssssiiisss",
    $google_id,
    $username,
    $pwHash,
    $name,
    $email,
    $phone,
    $country,
    $gender,
    $dobSafe,
    $host,
    $merchant,
    $merchant_coins,
    $unique_user_id,
    $my_referral_code,
    $user_referral_code
);

if (!$insert->execute()) {
    echo json_encode(["status" => "error", "message" => "Execute failed: " . $insert->error]);
    exit;
}

// success response
$id = $conn->insert_id;

// ✅ Send welcome email to new user (Resend – only on new registration)
if (is_file(__DIR__ . '/send_welcome_email.php')) {
    require_once __DIR__ . '/send_welcome_email.php';
    send_welcome_email($email);
}

// ✅ Create user_coins entry with 500 gold coins for new user
$signupGold = 500.00;
$create_coins = $conn->prepare("
    INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at) 
    VALUES (?, ?, 0.00, NOW(), NOW())
    ON DUPLICATE KEY UPDATE gold_coins = gold_coins + VALUES(gold_coins), updated_at = NOW()
");
if ($create_coins) {
    $create_coins->bind_param("id", $id, $signupGold);
    $create_coins->execute();
    $create_coins->close();
}
@$conn->query('UPDATE users SET gold_coins = COALESCE(gold_coins, 0) + ' . (float) $signupGold . ' WHERE id = ' . (int) $id);
$txSignup = @$conn->prepare("
    INSERT INTO coin_transactions
        (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
    VALUES (?, ?, ?, 0, 'signup_reward', 'Signup welcome gold')
");
if ($txSignup) {
    $txSignup->bind_param('iid', $id, $id, $signupGold);
    @$txSignup->execute();
    $txSignup->close();
}


$user = [
    "id" => $id,
    "google_id" => $google_id,
    "username" => $username,
    "name" => $name,
    "email" => $email,
    "phone" => $phone,
    "country" => $country,
    "gender" => $gender,
    "dob" => $dob,
    "host" => $host,
    "merchant" => $merchant,
    "merchant_coins" => $merchant_coins,
    "unique_user_id" => $unique_user_id,
    "my_referral_code" => $my_referral_code,
    "user_referral_code" => $user_referral_code,
    "gold_coins" => $signupGold,
    "diamond_coins" => 0,
    "signup_reward_gold" => $signupGold,
];

if($user_referral_code && referral_invite_enabled($conn)){
    // Reward the referrer with 1,000 gold coins in user_coins table
    $rewardReferrer = $conn->prepare("
        INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
        SELECT u.id, 1000.00, 0.00, NOW(), NOW()
        FROM users u
        WHERE u.my_referral_code = ?
        ON DUPLICATE KEY UPDATE gold_coins = gold_coins + 1000.00, updated_at = NOW()
    ");
    if ($rewardReferrer) {
        $rewardReferrer->bind_param("s", $user_referral_code);
        $rewardReferrer->execute();
        $rewardReferrer->close();
    }
    @$conn->query("
        UPDATE users u
        SET gold_coins = COALESCE(u.gold_coins, 0) + 1000.00
        WHERE u.my_referral_code = '" . $conn->real_escape_string((string) $user_referral_code) . "'
    ");
}

// 📝 Record registration IP / MAC / device_id
ipban_record_login(
    $conn,
    $id,
    $client_ip,
    $mac_address,
    $_SERVER['HTTP_USER_AGENT'] ?? null,
    ipban_client_device_name($req),
    $device_id,
    $device_platform
);

// 📱 Bind device ↔ new user (idempotent upsert)
device_accounts_record($conn, $device_id, (int) $id, $device_platform, $req);
ban_enforce_store_session_device($conn, (int) $id, $device_id);

unique_id_attach_display_fields($user, $conn);

$session = session_deny_shared_device(session_issue_new_token($conn, (int) $id, $fcm_token, $device_id));
$token = $session['token'] ?? '';
$user['token'] = $token;

echo json_encode([
    "status" => "success",
    "message" => "User registered successfully",
    "user" => $user,
    "token" => $token,
    "is_bd" => false,
    "country_saved" => $country !== '',
    "agency_visibility" => [
        "note" => "Hosts see Global agencies plus agencies matching their registered country.",
        "country" => $country,
        "agencies_api" => "get_all_agencies.php?user_id={user_id}",
    ],
]);
?>


