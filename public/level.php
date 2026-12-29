<?php
/**
 * USER LEVEL SYSTEM API
 * Endpoint: level.php
 */

define('SKIP_SESSION', true);

include 'config.php';
require_once __DIR__ . '/user_level_helpers.php';
require_once __DIR__ . '/user_follow_helper.php';

header('Content-Type: application/json');

$jsonBody = json_decode(file_get_contents('php://input'), true);
if (is_array($jsonBody)) {
    foreach ($jsonBody as $k => $v) {
        if (!isset($_POST[$k])) {
            $_POST[$k] = $v;
        }
    }
}

user_level_ensure_tables($conn);

function calculateLevel($exp)
{
    return user_level_from_exp((int) $exp);
}

function getLevelProgress($exp)
{
    return user_level_progress_from_exp((int) $exp);
}

function initializeUserLevel($user_id)
{
    global $conn;
    user_level_initialize($conn, (int) $user_id);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$rawUserId = $_POST['user_id'] ?? $_GET['user_id'] ?? '';
$user_id = user_level_resolve_user_id($conn, $rawUserId) ?? 0;

try {
    switch ($action) {
        case 'get_user_levels':
            if ($user_id <= 0) {
                echo json_encode(["status" => "error", "message" => "Valid user_id is required"]);
                exit;
            }
            
            $levels = user_level_get_for_user($conn, $user_id);
            if ($levels) {
                echo json_encode([
                    "status" => "success",
                    "message" => "User levels retrieved successfully",
                    "data" => $levels,
                ]);
            } else {
                echo json_encode(["status" => "error", "message" => "User levels not found"]);
            }
            break;
            
        case 'add_gift_exp':
            $sender_id = user_level_resolve_user_id($conn, $_POST['sender_id'] ?? 0) ?? 0;
            $receiver_id = user_level_resolve_user_id($conn, $_POST['receiver_id'] ?? 0) ?? 0;
            $gift_price = isset($_POST['gift_price']) ? floatval($_POST['gift_price']) : 0;
            $is_lucky_gift = isset($_POST['is_lucky_gift']) ? boolval($_POST['is_lucky_gift']) : false;

            if ($sender_id <= 0 || $receiver_id <= 0 || $gift_price <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Missing required fields: sender_id, receiver_id, gift_price']);
                exit;
            }

            $result = user_level_apply_gift_exp($conn, $sender_id, $receiver_id, $gift_price, $is_lucky_gift);
            if (empty($result['ok'])) {
                echo json_encode(['status' => 'error', 'message' => $result['message'] ?? 'Failed to add gift EXP']);
                exit;
            }

            echo json_encode([
                'status' => 'success',
                'message' => 'Gift EXP added successfully',
                'data' => array_merge([
                    'gift_price' => $gift_price,
                    'is_lucky_gift' => $is_lucky_gift,
                ], $result),
            ]);
            break;
            
        case 'get_level_config':
            // ✅ Get all level configuration
            $stmt = $conn->prepare("SELECT * FROM level_config ORDER BY level ASC");
            $stmt->execute();
            $result = $stmt->get_result();
            
            $levels = [];
            while ($row = $result->fetch_assoc()) {
                $levels[] = $row;
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "Level configuration retrieved",
                "data" => [
                    "total_levels" => count($levels),
                    "levels" => $levels
                ]
            ]);
            break;
            
        case 'get_top_users':
            // ✅ Get top users by sending or receiving levels
            $type = $_GET['type'] ?? 'sending'; // 'sending' or 'receiving'
            $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;
            
            if (!in_array($type, ['sending', 'receiving'])) {
                echo json_encode(["status" => "error", "message" => "Invalid type. Use 'sending' or 'receiving'"]);
                exit;
            }
            
            $exp_field = $type . '_exp';
            $level_field = $type . '_level';
            
            $stmt = $conn->prepare("
                SELECT ul.*, u.username, u.name, u.profile_url 
                FROM user_levels ul 
                JOIN users u ON ul.user_id = u.id 
                ORDER BY ul.$exp_field DESC 
                LIMIT ?
            ");
            $stmt->bind_param("i", $limit);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $top_users = [];
            while ($row = $result->fetch_assoc()) {
                $progress = getLevelProgress($row[$exp_field]);
                $top_users[] = [
                    "user_id" => $row['user_id'],
                    "username" => $row['username'],
                    "name" => $row['name'],
                    "profile_url" => $row['profile_url'],
                    "exp" => $row[$exp_field],
                    "level" => $row[$level_field],
                    "progress" => $progress
                ];
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "Top users retrieved",
                "data" => [
                    "type" => $type,
                    "limit" => $limit,
                    "users" => $top_users
                ]
            ]);
            break;
            
        default:
            echo json_encode(["status" => "error", "message" => "Invalid action"]);
            break;
    }
    
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
}
exit();

?>



<!-- 
HOW TO USE THIS API:

1. Get User Levels:
GET http://yourserver.com/level.php?action=get_user_levels&user_id=123

2. Add Gift EXP:
POST http://yourserver.com/level.php
Content-Type: application/x-www-form-urlencoded

action=add_gift_exp&sender_id=123&receiver_id=456&gift_price=50.00&is_lucky_gift=true

3. Get Level Configuration:
GET http://yourserver.com/level.php?action=get_level_config

4. Get Top Users:
GET http://yourserver.com/evel.php?action=get_top_users&type=sending&limit=10

RESPONSE EXAMPLE (get_user_levels):
{
    "status": "success",
    "message": "User levels retrieved successfully",
    "data": {
        "user_id": 123,
        "sending": {
            "current_level": 15,
            "current_exp": 2500000,
            "min_exp": 2230001,
            "max_exp": 3230000,
            "exp_to_next_level": 730000,
            "progress_percentage": 27.00,
            "level_range": 1000000
        },
        "receiving": {
            "current_level": 12,
            "current_exp": 800000,
            "min_exp": 450001,
            "max_exp": 840000,
            "exp_to_next_level": 40000,
            "progress_percentage": 89.74,
            "level_range": 390000
        },
        "total_sending_exp": 2500000,
        "total_receiving_exp": 800000
    }
}
-->



































































