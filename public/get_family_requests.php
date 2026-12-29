<?php
/**
 * GET FAMILY REQUESTS API
 * Get all join requests for a family (leader only)
 * Parameters: family_id (or leader_id)
 * Returns: List of all pending/accepted/rejected requests with user details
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

// Read and parse input based on content type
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

$family_id = getParam('family_id');
$leader_id = getParam('leader_id');
$status = getParam('status'); // Optional: 'pending', 'accepted', 'rejected', or 'all' (default: all)

// Validate parameters
if (empty($family_id) && empty($leader_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameter: family_id or leader_id"
    ]);
    exit;
}

$leader_id = !empty($leader_id) ? intval($leader_id) : null;
$family_id = !empty($family_id) ? trim($family_id) : null;

family_ensure_schema($conn);

try {
    // If only leader_id provided, get family_id from leader
    if (empty($family_id) && !empty($leader_id)) {
        $get_family = $conn->prepare("SELECT family_id FROM families WHERE leader_id = ?");
        $get_family->bind_param("i", $leader_id);
        $get_family->execute();
        $family_result = $get_family->get_result();
        
        if ($family_result->num_rows === 0) {
            throw new Exception("No family found for this leader");
        }
        
        $family_row = $family_result->fetch_assoc();
        $family_id = $family_row['family_id'];
        $get_family->close();
    }
    
    // Verify family exists and get leader_id if not provided
    if (!empty($family_id)) {
        $family_check = $conn->prepare("SELECT family_id, leader_id, name, approval_status FROM families WHERE family_id = ?");
        $family_check->bind_param("s", $family_id);
        $family_check->execute();
        $family_result = $family_check->get_result();
        
        if ($family_result->num_rows === 0) {
            throw new Exception("Family not found");
        }
        
        $family_data = $family_result->fetch_assoc();
        $family_check->close();
        
        // If leader_id provided, verify they are the leader
        if ($leader_id !== null && $family_data['leader_id'] != $leader_id) {
            throw new Exception("Only the family leader can view join requests");
        }
        
        // Use the actual leader_id from database if not provided
        if ($leader_id === null) {
            $leader_id = $family_data['leader_id'];
        }
        
        if (($family_data['approval_status'] ?? 'pending') === 'rejected') {
            throw new Exception("This family has been rejected by admin");
        }

        $family_name = $family_data['name'];
    } else {
        throw new Exception("Unable to determine family");
    }
    
    // Build query based on status filter
    $status_filter = '';
    if (!empty($status) && $status !== 'all') {
        $status_filter = " AND fr.status = ?";
    }
    
    // Get all join requests with user details
    $query = "
        SELECT 
            fr.id as request_id,
            fr.family_id,
            fr.user_id AS request_user_id,
            fr.status,
            fr.requested_at,
            fr.responded_at,
            u.id as profile_user_id,
            u.username,
            u.name as user_name,
            u.email,
            u.phone,
            u.country,
            u.gender,
            u.profile_url,
            u.created_at as user_created_at
        FROM family_requests fr
        LEFT JOIN users u ON fr.user_id = u.id
        WHERE fr.family_id = ?
        " . $status_filter . "
        ORDER BY fr.requested_at DESC
    ";
    
    $stmt = $conn->prepare($query);
    
    if (!empty($status) && $status !== 'all') {
        $stmt->bind_param("ss", $family_id, $status);
    } else {
        $stmt->bind_param("s", $family_id);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $requests = [];
    $stats = [
        'pending' => 0,
        'accepted' => 0,
        'rejected' => 0,
        'total' => 0
    ];
    
    while ($row = $result->fetch_assoc()) {
        $request_data = [
            "request_id" => (int)$row['request_id'],
            "family_id" => $row['family_id'],
            "status" => $row['status'],
            "requested_at" => $row['requested_at'],
            "responded_at" => $row['responded_at'] ?? null,
            "user" => [
                "user_id" => (int)$row['request_user_id'],
                "username" => $row['username'] ?? '',
                "name" => $row['user_name'] ?? '',
                "email" => $row['email'] ?? '',
                "phone" => $row['phone'] ?? '',
                "country" => $row['country'] ?? '',
                "gender" => $row['gender'] ?? '',
                "profile_url" => $row['profile_url'] ?? '',
                "created_at" => $row['user_created_at'] ?? '',
                "exists" => !empty($row['username']) || !empty($row['user_name']) || !empty($row['email']) || !empty($row['profile_url'])
            ]
        ];
        
        $requests[] = $request_data;
        
        // Count by status
        $stats[$row['status']]++;
        $stats['total']++;
    }
    
    $stmt->close();
    
    // Get family info
    $family_info = [
        "family_id" => $family_id,
        "family_name" => $family_name ?? '',
        "leader_id" => $leader_id
    ];
    
    echo json_encode([
        "status" => "success",
        "message" => "Family requests retrieved successfully",
        "data" => [
        "family" => $family_info,
            "statistics" => $stats,
            "requests" => $requests,
            "total_requests" => count($requests)
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

$conn->close();
?>
