<?php
header("Content-Type: application/json");
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "Method not allowed. Use POST."]);
    exit;
}



$reviewer_email = "test.darkparty@gmail.com"; 



$stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
$stmt->bind_param("s", $reviewer_email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $user = $result->fetch_assoc();
    
   
    $token = bin2hex(random_bytes(32)); 

    if ($user['is_banned'] == 1) {
         echo json_encode([
            "status" => "error", 
            "message" => "Reviewer account is banned."
        ]);
        exit;
    }

    echo json_encode([
        "status" => "success",
        "message" => "Reviewer login successful",
        "token" => $token,
        "user" => [
            "id" => $user['id'],
            "username" => $user['username'],
            "email" => $user['email'],
            "name" => $user['name'] ?? $user['username'],
            "profile_pic" => $user['profile_pic'],
            "is_verified" => $user['is_verified'] ?? 0,
            "merchant" => $user['merchant'] ?? 0,
            "wealth_level" => $user['wealth_level'] ?? 0
        ]
    ]);
} else {
    // If user doesn't exist, create it on the fly (Safety fallback)
    $username = "Reviewer";
    $google_id = "reviewer_test_id_12345";
    $stmt = $conn->prepare("INSERT INTO users (username, email, google_id, name, created_at) VALUES (?, ?, ?, ?, NOW())");
    $stmt->bind_param("ssss", $username, $reviewer_email, $google_id, $username);
    
    if ($stmt->execute()) {
        $new_id = $stmt->insert_id;
        echo json_encode([
            "status" => "success",
            "message" => "Reviewer account created and logged in",
            "token" => bin2hex(random_bytes(32)),
            "user" => [
                "id" => $new_id,
                "username" => $username,
                "email" => $reviewer_email,
                "name" => $username,
                "merchant" => 0,
                "wealth_level" => 0
            ]
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to create reviewer account"]);
    }
}

$stmt->close();
$conn->close();
?>