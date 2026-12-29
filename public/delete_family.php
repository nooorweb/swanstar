<?php
/**
 * DELETE FAMILY API
 * Delete a family (only leader can delete)
 * Parameters: family_id, leader_id
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

$family_id = getParam('family_id'); // This is the string family_id (e.g., "ABC12")
$leader_id = getParam('leader_id');

if (empty($family_id) || empty($leader_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameters: family_id and leader_id"
    ]);
    exit;
}

$leader_id = intval($leader_id);
$family_id = trim($family_id); // Clean the family_id string

try {
    $conn->begin_transaction();
    
    // Verify family exists and leader (using family_id string)
    $family_check = $conn->prepare("SELECT family_id, leader_id FROM families WHERE family_id = ?");
    $family_check->bind_param("s", $family_id);
    $family_check->execute();
    $family_result = $family_check->get_result();
    
    if ($family_result->num_rows === 0) {
        throw new Exception("Family not found");
    }
    
    $family_data = $family_result->fetch_assoc();
    $family_check->close();
    
    if ($family_data['leader_id'] != $leader_id) {
        throw new Exception("Only the family leader can delete the family");
    }
    
    // Get all member user_ids before deletion (using family_id string)
    $get_members = $conn->prepare("SELECT user_id FROM family_members WHERE family_id = ?");
    $get_members->bind_param("s", $family_id);
    $get_members->execute();
    $members_result = $get_members->get_result();
    $member_ids = [];
    while ($row = $members_result->fetch_assoc()) {
        $member_ids[] = $row['user_id'];
    }
    $get_members->close();
    
    // Delete family (cascade will delete members and requests) - using family_id string
    $delete_family = $conn->prepare("DELETE FROM families WHERE family_id = ?");
    $delete_family->bind_param("s", $family_id);
    $delete_family->execute();
    $delete_family->close();
    
    // Update all members' is_family status
    if (!empty($member_ids)) {
        $placeholders = implode(',', array_fill(0, count($member_ids), '?'));
        $update_members = $conn->prepare("UPDATE users SET is_family = 0 WHERE id IN ($placeholders)");
        $types = str_repeat('i', count($member_ids));
        $update_members->bind_param($types, ...$member_ids);
        $update_members->execute();
        $update_members->close();
    }
    
    $conn->commit();
    
    echo json_encode([
        "status" => "success",
        "message" => "Family deleted successfully",
        "data" => [
            "family_id" => $family_id,
            "members_affected" => count($member_ids)
        ]
    ]);
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

$conn->close();
?>
