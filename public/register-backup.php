<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'config.php';

// optional: protect with static token
$headers = function_exists('apache_request_headers') ? apache_request_headers() : [];
$token = $headers['Authorization'] ?? '';
if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// collect POST data safely
$google_id       = isset($_POST['google_id']) ? trim($_POST['google_id']) : null;
$username        = isset($_POST['username']) ? trim($_POST['username']) : ''; // blank allowed
$email           = isset($_POST['email']) ? trim($_POST['email']) : '';
$name            = isset($_POST['name']) ? trim($_POST['name']) : '';
$phone           = isset($_POST['phone']) ? trim($_POST['phone']) : '';
$country         = isset($_POST['country']) ? trim($_POST['country']) : '';
$gender          = isset($_POST['gender']) ? trim($_POST['gender']) : '';
$dob             = isset($_POST['dob']) ? trim($_POST['dob']) : null;
$host            = isset($_POST['host']) ? intval($_POST['host']) : 0;
$merchant        = isset($_POST['merchant']) ? intval($_POST['merchant']) : 0;
$merchant_coins  = isset($_POST['merchant_coins']) ? intval($_POST['merchant_coins']) : 0;
$password        = isset($_POST['password']) ? $_POST['password'] : null;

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

        // Step 1: Generate unique digits (0-9)
        $digits = range(0, 9);
        shuffle($digits);

        // pick 8 unique digits
        $arr = array_slice($digits, 0, 8);

        // ensure ID does not start with 0
        if ($arr[0] == 0) {
            continue;
        }

        // convert to number string
        $candidate = implode("", $arr);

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
        echo json_encode([
            "status" => "success",
            "message" => "User already registered via Google",
            "user" => $existing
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
        echo json_encode(["status" => "success", "message" => "Google user already exists", "user" => $user]);
        exit;
    }
}

// generate unique_user_id
$unique_user_id = generate_unique_user_id($conn);
if ($unique_user_id === false) {
    echo json_encode(["status" => "error", "message" => "Failed to generate unique user id"]);
    exit;
}

// password hash if provided
$pwHash = null;
if (!empty($password)) {
    $pwHash = password_hash($password, PASSWORD_DEFAULT);
}

// Note: username is allowed to be blank, we do not auto-generate it anymore.

// safely insert new user, now including unique_user_id
$query = "
    INSERT INTO users (google_id, username, password, name, email, phone, country, gender, dob, host, merchant, merchant_coins, unique_user_id)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
";
$insert = $conn->prepare($query);

if (!$insert) {
    echo json_encode(["status" => "error", "message" => "SQL prepare failed: " . $conn->error]);
    exit;
}

$dobSafe = !empty($dob) ? $dob : null;

$insert->bind_param(
    "sssssssssiiii",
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
    $unique_user_id
);

if (!$insert->execute()) {
    echo json_encode(["status" => "error", "message" => "Execute failed: " . $insert->error]);
    exit;
}

// success response
$id = $conn->insert_id;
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
    "unique_user_id" => $unique_user_id
];

echo json_encode([
    "status" => "success",
    "message" => "User registered successfully",
    "user" => $user
]);
?>
