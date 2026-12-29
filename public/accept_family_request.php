<?php
/**
 * ACCEPT FAMILY REQUEST API
 * Family leader accepts a join request
 * Parameters: request_id, leader_id (user_id of leader)
 */

include 'config.php';
require_once __DIR__ . '/family_helper.php';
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

$request_id = getParam('request_id');
$leader_id = getParam('leader_id');

if (empty($request_id) || empty($leader_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameters: request_id and leader_id"
    ]);
    exit;
}

$request_id = intval($request_id);
$leader_id = intval($leader_id);

family_ensure_schema($conn);

try {
    $conn->begin_transaction();
    
    // Get request details
    $get_request = $conn->prepare("
        SELECT fr.*, f.leader_id as family_leader_id, f.family_id, f.approval_status
        FROM family_requests fr
        JOIN families f ON fr.family_id = f.family_id
        WHERE fr.id = ? AND fr.status = 'pending'
    ");
    $get_request->bind_param("i", $request_id);
    $get_request->execute();
    $request_result = $get_request->get_result();
    
    if ($request_result->num_rows === 0) {
        throw new Exception("Request not found or already processed");
    }
    
    $request_data = $request_result->fetch_assoc();
    $get_request->close();
    
    // Verify leader
    if ($request_data['family_leader_id'] != $leader_id) {
        throw new Exception("Only the family leader can accept requests");
    }
    
    if (($request_data['approval_status'] ?? 'pending') !== 'approved') {
        throw new Exception("Only approved families can accept join requests");
    }

    $user_id = $request_data['user_id'];
    $family_id = $request_data['family_id']; // This is the string family_id
    
    // Check if user is still available (not in another family)
    $member_check = $conn->prepare("SELECT id FROM family_members WHERE user_id = ?");
    $member_check->bind_param("i", $user_id);
    $member_check->execute();
    if ($member_check->get_result()->num_rows > 0) {
        throw new Exception("User is already a member of another family");
    }
    $member_check->close();
    
    // Update request status
    $update_request = $conn->prepare("UPDATE family_requests SET status = 'accepted', responded_at = NOW() WHERE id = ?");
    $update_request->bind_param("i", $request_id);
    $update_request->execute();
    $update_request->close();
    
    // Add user to family (using string family_id)
    $add_member = $conn->prepare("INSERT INTO family_members (family_id, user_id, role) VALUES (?, ?, 'member')");
    $add_member->bind_param("si", $family_id, $user_id);
    $add_member->execute();
    $add_member->close();
    
    // Update user is_family status
    $update_user = $conn->prepare("UPDATE users SET is_family = 1 WHERE id = ?");
    $update_user->bind_param("i", $user_id);
    $update_user->execute();
    $update_user->close();
    
    // Reject all other pending requests from this user
    $reject_others = $conn->prepare("UPDATE family_requests SET status = 'rejected', responded_at = NOW() WHERE user_id = ? AND status = 'pending' AND id != ?");
    $reject_others->bind_param("ii", $user_id, $request_id);
    $reject_others->execute();
    $reject_others->close();
    
    $conn->commit();
    
    echo json_encode([
        "status" => "success",
        "message" => "Request accepted successfully. User has joined the family",
        "data" => [
            "request_id" => $request_id,
            "user_id" => $user_id,
            "family_id" => $family_id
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
