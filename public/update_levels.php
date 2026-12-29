<?php
/**
 * USER LEVEL UPDATE API
 * Handles manual level and EXP updates from admin panel
 * Endpoint: update_levels.php
 * Method: POST
 * 
 * @author Saad Developer
 */

include 'config.php';
header('Content-Type: application/json');

// Accept JSON body (admin panel sends application/json)
$jsonIn = json_decode(file_get_contents('php://input'), true);
if (is_array($jsonIn)) {
    foreach ($jsonIn as $k => $v) {
        if (!isset($_POST[$k])) {
            $_POST[$k] = $v;
        }
    }
}

function ensure_user_level_tables(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $conn->query("
        CREATE TABLE IF NOT EXISTS user_levels (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            sending_exp BIGINT NOT NULL DEFAULT 0,
            sending_level INT NOT NULL DEFAULT 1,
            receiving_exp BIGINT NOT NULL DEFAULT 0,
            receiving_level INT NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_user_levels_user (user_id),
            KEY idx_sending_exp (sending_exp),
            KEY idx_receiving_exp (receiving_exp)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS level_config (
            id INT AUTO_INCREMENT PRIMARY KEY,
            level INT NOT NULL,
            min_exp BIGINT NOT NULL,
            max_exp BIGINT NOT NULL,
            UNIQUE KEY uk_level_config_level (level),
            KEY idx_level_config_exp (min_exp, max_exp)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $cnt = 0;
    $res = $conn->query("SELECT COUNT(*) AS c FROM level_config");
    if ($res) {
        $cnt = (int) ($res->fetch_assoc()['c'] ?? 0);
    }
    if ($cnt === 0) {
        $values = [];
        for ($level = 1; $level <= 100; $level++) {
            $min = (int) (($level - 1) * ($level - 1) * 1000);
            $max = (int) (($level * $level * 1000) - 1);
            if ($level === 100) {
                $max = 999999999999;
            }
            $values[] = "($level, $min, $max)";
        }
        $conn->query("INSERT INTO level_config (level, min_exp, max_exp) VALUES " . implode(',', $values));
    }
}

ensure_user_level_tables($conn);

// ✅ Authentication check
function authenticateAdmin() {
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    if (!$headers) {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (strpos($k, 'HTTP_') === 0) {
                $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($k, 5)))))] = $v;
            }
        }
    }
    $auth_header = $headers['Authorization'] ?? ($headers['authorization'] ?? '');
    $auth_token = str_replace('Bearer ', '', $auth_header);
    $valid_token = '<CHANGE_ME>';

    if ($auth_token !== $valid_token) {
        echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
        exit;
    }
}

// ✅ Function to update user levels and EXP
function updateUserLevel($user_id, $sending_exp = null, $receiving_exp = null, $sending_level = null, $receiving_level = null) {
    global $conn;
    
    try {
        $conn->begin_transaction();
        
        // Initialize user level record if not exists
        $check_stmt = $conn->prepare("SELECT id FROM user_levels WHERE user_id = ?");
        $check_stmt->bind_param("i", $user_id);
        $check_stmt->execute();
        
        if ($check_stmt->get_result()->num_rows === 0) {
            $insert_stmt = $conn->prepare("INSERT INTO user_levels (user_id) VALUES (?)");
            $insert_stmt->bind_param("i", $user_id);
            $insert_stmt->execute();
        }
        
        // Build update query dynamically based on provided parameters
        $update_fields = [];
        $update_types = "";
        $update_values = [];
        
        if ($sending_exp !== null) {
            $update_fields[] = "sending_exp = ?";
            $update_types .= "i";
            $update_values[] = $sending_exp;
        }
        
        if ($receiving_exp !== null) {
            $update_fields[] = "receiving_exp = ?";
            $update_types .= "i";
            $update_values[] = $receiving_exp;
        }
        
        if ($sending_level !== null) {
            $update_fields[] = "sending_level = ?";
            $update_types .= "i";
            $update_values[] = $sending_level;
        }
        
        if ($receiving_level !== null) {
            $update_fields[] = "receiving_level = ?";
            $update_types .= "i";
            $update_values[] = $receiving_level;
        }
        
        // Always update the timestamp
        $update_fields[] = "updated_at = NOW()";
        
        if (!empty($update_fields)) {
            $update_types .= "i"; // for user_id parameter
            $update_values[] = $user_id;
            
            $sql = "UPDATE user_levels SET " . implode(", ", $update_fields) . " WHERE user_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($update_types, ...$update_values);
            $stmt->execute();
            
            if ($stmt->affected_rows > 0) {
                $conn->commit();
                
                // Get updated user data
                $user_stmt = $conn->prepare("SELECT * FROM user_levels WHERE user_id = ?");
                $user_stmt->bind_param("i", $user_id);
                $user_stmt->execute();
                $user_data = $user_stmt->get_result()->fetch_assoc();
                
                // Get level progress
                $progress_stmt = $conn->prepare("SELECT * FROM level_config WHERE ? BETWEEN min_exp AND max_exp LIMIT 1");
                
                $sending_progress = null;
                $receiving_progress = null;
                
                if ($user_data['sending_exp'] > 0) {
                    $progress_stmt->bind_param("i", $user_data['sending_exp']);
                    $progress_stmt->execute();
                    $sending_level_data = $progress_stmt->get_result()->fetch_assoc();
                    
                    if ($sending_level_data) {
                        $current_level_exp = $user_data['sending_exp'] - $sending_level_data['min_exp'];
                        $level_range = $sending_level_data['max_exp'] - $sending_level_data['min_exp'];
                        $progress_percentage = ($level_range > 0) ? round(($current_level_exp / $level_range) * 100, 2) : 100;
                        
                        $sending_progress = [
                            'current_level' => $sending_level_data['level'],
                            'current_exp' => $user_data['sending_exp'],
                            'min_exp' => $sending_level_data['min_exp'],
                            'max_exp' => $sending_level_data['max_exp'],
                            'exp_to_next_level' => $sending_level_data['max_exp'] - $user_data['sending_exp'],
                            'progress_percentage' => $progress_percentage,
                            'level_range' => $level_range
                        ];
                    }
                }
                
                if ($user_data['receiving_exp'] > 0) {
                    $progress_stmt->bind_param("i", $user_data['receiving_exp']);
                    $progress_stmt->execute();
                    $receiving_level_data = $progress_stmt->get_result()->fetch_assoc();
                    
                    if ($receiving_level_data) {
                        $current_level_exp = $user_data['receiving_exp'] - $receiving_level_data['min_exp'];
                        $level_range = $receiving_level_data['max_exp'] - $receiving_level_data['min_exp'];
                        $progress_percentage = ($level_range > 0) ? round(($current_level_exp / $level_range) * 100, 2) : 100;
                        
                        $receiving_progress = [
                            'current_level' => $receiving_level_data['level'],
                            'current_exp' => $user_data['receiving_exp'],
                            'min_exp' => $receiving_level_data['min_exp'],
                            'max_exp' => $receiving_level_data['max_exp'],
                            'exp_to_next_level' => $receiving_level_data['max_exp'] - $user_data['receiving_exp'],
                            'progress_percentage' => $progress_percentage,
                            'level_range' => $level_range
                        ];
                    }
                }
                
                return [
                    "status" => "success",
                    "message" => "User levels updated successfully",
                    "data" => [
                        "user_id" => $user_id,
                        "sending_exp" => $user_data['sending_exp'],
                        "receiving_exp" => $user_data['receiving_exp'],
                        "sending_level" => $user_data['sending_level'],
                        "receiving_level" => $user_data['receiving_level'],
                        "sending_progress" => $sending_progress,
                        "receiving_progress" => $receiving_progress
                    ]
                ];
            } else {
                $conn->rollback();
                return ["status" => "error", "message" => "No changes made to user levels"];
            }
        } else {
            return ["status" => "error", "message" => "No fields to update"];
        }
        
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
}

// ✅ Function to calculate level based on EXP (same as in level.php)
function calculateLevel($exp) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT level FROM level_config WHERE ? BETWEEN min_exp AND max_exp LIMIT 1");
    $stmt->bind_param("i", $exp);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        return $result->fetch_assoc()['level'];
    }
    
    return 1; // Default level
}

// ✅ Main API Logic
try {
    authenticateAdmin();
    
    $action = $_POST['action'] ?? $_GET['action'] ?? '';
    $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
    
    // Alias admin UI action names
    if ($action === 'add_user_exp') {
        $action = 'add_exp';
        if (!isset($_POST['exp_amount']) && isset($_POST['amount'])) {
            $_POST['exp_amount'] = $_POST['amount'];
        }
        if (!isset($_POST['exp_type']) && isset($_POST['type'])) {
            $_POST['exp_type'] = $_POST['type'];
        }
    }

    switch ($action) {
        case 'update_user_levels':
            // ✅ Update user levels and EXP
            if ($user_id <= 0) {
                echo json_encode(["status" => "error", "message" => "Valid user_id is required"]);
                exit;
            }
            
            $sending_exp = isset($_POST['sending_exp']) ? intval($_POST['sending_exp']) : null;
            $receiving_exp = isset($_POST['receiving_exp']) ? intval($_POST['receiving_exp']) : null;
            $sending_level = isset($_POST['sending_level']) ? intval($_POST['sending_level']) : null;
            $receiving_level = isset($_POST['receiving_level']) ? intval($_POST['receiving_level']) : null;
            
            // If EXP is provided but level is not, calculate level automatically
            if ($sending_exp !== null && $sending_level === null) {
                $sending_level = calculateLevel($sending_exp);
            }
            
            if ($receiving_exp !== null && $receiving_level === null) {
                $receiving_level = calculateLevel($receiving_exp);
            }
            
            $result = updateUserLevel($user_id, $sending_exp, $receiving_exp, $sending_level, $receiving_level);
            echo json_encode($result);
            break;
            
        case 'reset_user_levels':
            // ✅ Reset user levels to default
            if ($user_id <= 0) {
                echo json_encode(["status" => "error", "message" => "Valid user_id is required"]);
                exit;
            }
            
            $result = updateUserLevel($user_id, 0, 0, 1, 1);
            echo json_encode($result);
            break;
            
        case 'add_exp':
            // ✅ Add EXP to user (similar to gift sending but manual)
            if ($user_id <= 0) {
                echo json_encode(["status" => "error", "message" => "Valid user_id is required"]);
                exit;
            }
            
            $exp_amount = isset($_POST['exp_amount']) ? intval($_POST['exp_amount']) : 0;
            $exp_type = $_POST['exp_type'] ?? 'sending'; // 'sending' or 'receiving'
            
            if ($exp_amount <= 0) {
                echo json_encode(["status" => "error", "message" => "Valid exp_amount is required"]);
                exit;
            }
            
            // Get current EXP
            $current_stmt = $conn->prepare("SELECT sending_exp, receiving_exp FROM user_levels WHERE user_id = ?");
            $current_stmt->bind_param("i", $user_id);
            $current_stmt->execute();
            $current_data = $current_stmt->get_result()->fetch_assoc();
            
            if (!$current_data) {
                // Initialize user level record
                $init_stmt = $conn->prepare("INSERT INTO user_levels (user_id) VALUES (?)");
                $init_stmt->bind_param("i", $user_id);
                $init_stmt->execute();
                $current_data = ['sending_exp' => 0, 'receiving_exp' => 0];
            }
            
            if ($exp_type === 'sending') {
                $new_sending_exp = $current_data['sending_exp'] + $exp_amount;
                $new_sending_level = calculateLevel($new_sending_exp);
                $result = updateUserLevel($user_id, $new_sending_exp, null, $new_sending_level, null);
            } else {
                $new_receiving_exp = $current_data['receiving_exp'] + $exp_amount;
                $new_receiving_level = calculateLevel($new_receiving_exp);
                $result = updateUserLevel($user_id, null, $new_receiving_exp, null, $new_receiving_level);
            }
            
            echo json_encode($result);
            break;
            
        default:
            echo json_encode(["status" => "error", "message" => "Invalid action"]);
            break;
    }
    
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
}
?>