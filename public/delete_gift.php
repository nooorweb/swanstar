<?php
/**
 * DELETE GIFT API
 * Allows admin to delete gifts from the system
 * Endpoint: delete_gift.php
 * Method: POST
 * Parameters: gift_id
 * 
 * @author Saad Developer
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        "status" => "error", 
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

// ✅ Input validation
$gift_id = isset($_POST['gift_id']) ? intval($_POST['gift_id']) : 0;

// ✅ Validate gift ID
if ($gift_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid gift ID is required"
    ]);
    exit;
}

try {
    // ✅ Check if gift exists
    $check_stmt = $conn->prepare("SELECT id, gift_image, gift_file FROM gifts WHERE id = ?");
    $check_stmt->bind_param("i", $gift_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Gift not found"
        ]);
        exit;
    }
    
    $gift_data = $result->fetch_assoc();
    
    // ✅ Delete gift from database
    $delete_stmt = $conn->prepare("DELETE FROM gifts WHERE id = ?");
    $delete_stmt->bind_param("i", $gift_id);
    
    if ($delete_stmt->execute()) {
        // ✅ Delete associated files
        if (!empty($gift_data['gift_image']) && file_exists($gift_data['gift_image'])) {
            unlink($gift_data['gift_image']);
        }
        
        if (!empty($gift_data['gift_file']) && file_exists($gift_data['gift_file'])) {
            unlink($gift_data['gift_file']);
        }
        
        echo json_encode([
            "status" => "success",
            "message" => "Gift deleted successfully",
            "deleted_id" => $gift_id
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to delete gift from database"
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>