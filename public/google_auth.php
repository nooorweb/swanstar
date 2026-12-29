<?php
// update_user.php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'config.php';

// Optional: token check (agar tum use karte ho to)
// $headers = function_exists('apache_request_headers') ? apache_request_headers() : [];
// $token = $headers['Authorization'] ?? '';
// if ($token !== "Bearer $API_TOKEN") {
//     echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
//     exit;
// }

// Required: id to update or fetch
$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
if ($id <= 0) {
    echo json_encode(["status" => "error", "message" => "Missing or invalid id"]);
    exit;
}

// Allowed fields list
$fieldsMap = [
    'google_id' => 's',
    'username' => 's',   // duplicate allowed
    'name' => 's',
    'email' => 's',
    'phone' => 's',
    'country' => 's',
    'gender' => 's',
    'dob' => 's',
    'host' => 'i',
    'merchant' => 'i',
    'merchant_coins' => 'i',
    'profile_url' => 's' // profile picture URL
];

// Collect provided fields
$updateFields = [];
foreach ($fieldsMap as $field => $type) {
    if (array_key_exists($field, $_POST)) {
        $val = $_POST[$field];
        if ($type === 'i') {
            if ($val === '' || $val === null) {
                $updateFields[$field] = null;
            } else {
                $updateFields[$field] = intval($val);
            }
        } else {
            // allow empty string for string fields
            $updateFields[$field] = $val;
        }
    }
}

// If no fields provided, return the full user record for this id
if (empty($updateFields)) {
    $get = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    if (!$get) {
        echo json_encode(["status" => "error", "message" => "Prepare failed: " . $conn->error]);
        exit;
    }
    $get->bind_param("i", $id);
    $get->execute();
    $res = $get->get_result();
    if ($res && $res->num_rows > 0) {
        $user = $res->fetch_assoc();
        echo json_encode(["status" => "success", "message" => "User fetched", "user" => $user]);
    } else {
        echo json_encode(["status" => "error", "message" => "User not found"]);
    }
    $get->close();
    exit;
}

// Duplicate checks for email and phone only, ignore current id
function fieldExistsExcludingId($conn, $field, $value, $id) {
    if ($value === null || $value === '') return false;
    $sql = "SELECT id FROM users WHERE `$field` = ? AND id != ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return true; // conservative if prepare fails
    $stmt->bind_param("si", $value, $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = ($res && $res->num_rows > 0);
    $stmt->close();
    return $exists;
}

if (array_key_exists('email', $updateFields)) {
    if (fieldExistsExcludingId($conn, 'email', $updateFields['email'], $id)) {
        echo json_encode(["status" => "error", "message" => "Email already registered by another user"]);
        exit;
    }
}
if (array_key_exists('phone', $updateFields)) {
    if (fieldExistsExcludingId($conn, 'phone', $updateFields['phone'], $id)) {
        echo json_encode(["status" => "error", "message" => "Phone already registered by another user"]);
        exit;
    }
}

// Build dynamic SQL for update
$setParts = [];
$params = [];
$types = '';

foreach ($updateFields as $field => $value) {
    if ($value === null && $fieldsMap[$field] === 'i') {
        $setParts[] = "`$field` = NULL";
    } else {
        $setParts[] = "`$field` = ?";
        $params[] = $value;
        $types .= $fieldsMap[$field] === 'i' ? 'i' : 's';
    }
}

$setSql = implode(", ", $setParts);
$sql = "UPDATE users SET $setSql WHERE id = ? LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(["status" => "error", "message" => "Prepare failed: " . $conn->error]);
    exit;
}

// bind params dynamically
$finalTypes = $types . 'i';
$bindParams = [];
$bindParams[] = & $finalTypes;
foreach ($params as $k => $v) {
    $bindParams[] = & $params[$k];
}
$bindParams[] = & $id;

call_user_func_array([$stmt, 'bind_param'], $bindParams);

// execute update
if (!$stmt->execute()) {
    echo json_encode(["status" => "error", "message" => "Execute failed: " . $stmt->error]);
    $stmt->close();
    exit;
}
$stmt->close();

// fetch updated user row
$get = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
if (!$get) {
    echo json_encode(["status" => "error", "message" => "Prepare failed: " . $conn->error]);
    exit;
}
$get->bind_param("i", $id);
$get->execute();
$res = $get->get_result();
if ($res && $res->num_rows > 0) {
    $user = $res->fetch_assoc();
    echo json_encode(["status" => "success", "message" => "User updated", "user" => $user]);
} else {
    echo json_encode(["status" => "error", "message" => "Updated, but failed to fetch user"]);
}
$get->close();
?>
