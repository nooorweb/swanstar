<?php
include 'config.php';
header('Content-Type: application/json');

// ✅ Get user ID from POST
$user_id = isset($_POST['id']) ? intval($_POST['id']) : 0;

if ($user_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Missing or invalid user ID"]);
    exit;
}

// ✅ Check if user exists
$check = $conn->prepare("SELECT id FROM users WHERE id = ?");
$check->bind_param("i", $user_id);
$check->execute();
$result = $check->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["status" => "error", "message" => "User not found"]);
    exit;
}

// ✅ Expire (remove) token for this user
$update = $conn->prepare("UPDATE users SET api_token = NULL WHERE id = ?");
$update->bind_param("i", $user_id);

if ($update->execute()) {
    echo json_encode([
        "status" => "success",
        "message" => "Logout successful, token expired",
        "user_id" => $user_id
    ]);
} else {
    echo json_encode([
        "status" => "error",
        "message" => "Failed to logout user"
    ]);
}
?>
