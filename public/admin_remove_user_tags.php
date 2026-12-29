<?php
include 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

$input = json_decode(file_get_contents('php://input'), true);
$user_id = $input['user_id'] ?? 0;
$tag_ids = $input['tag_ids'] ?? []; // Frontend sends IDs: [101, 102]

if ($user_id <= 0 || empty($tag_ids)) {
    echo json_encode(["status" => "error", "message" => "User ID and Tag IDs are required"]);
    exit;
}

try {
    // Delete by ID (More secure and accurate)
    $stmt = $conn->prepare("DELETE FROM user_tags WHERE id = ? AND user_id = ?");
    
    $deleted_count = 0;

    foreach ($tag_ids as $tag_id) {
        $stmt->bind_param("ii", $tag_id, $user_id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $deleted_count++;
        }
    }

    if ($deleted_count > 0) {
        echo json_encode([
            "status" => "success", 
            "message" => "Successfully removed $deleted_count tags."
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "No tags were deleted. They might have already been removed."
        ]);
    }

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
}
?>