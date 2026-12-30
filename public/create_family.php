<?php
/**
 * CREATE FAMILY API
 * User creates a family that goes live immediately. No admin approval wait.
 * Parameters: logo, name, description, user_id
 * Deducts admin-configured gold coins on creation
 */

include 'config.php';
require_once __DIR__ . '/family_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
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

function getParam($key, $default = null)
{
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

function generateFamilyId(mysqli $conn): string
{
    $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    do {
        $family_id = '';
        for ($i = 0; $i < 5; $i++) {
            $family_id .= $characters[random_int(0, strlen($characters) - 1)];
        }

        $check = $conn->prepare("SELECT id FROM families WHERE family_id = ?");
        $check->bind_param("s", $family_id);
        $check->execute();
        $result = $check->get_result();
        $exists = $result->num_rows > 0;
        $check->close();
    } while ($exists);

    return $family_id;
}

family_ensure_schema($conn);

$logo = null;
if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
    try {
        $upload_dir = 'uploads/family/';
        $max_file_size = 5 * 1024 * 1024;
        if ((int) $_FILES['logo']['size'] > $max_file_size) {
            throw new Exception("File too large. Maximum size is 5MB");
        }

        if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true)) {
            throw new Exception("Failed to create upload directory");
        }

        $file_extension = strtolower(pathinfo((string) $_FILES['logo']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (!in_array($file_extension, $allowed_extensions, true)) {
            throw new Exception("Invalid file type. Allowed: " . implode(', ', $allowed_extensions));
        }

        if (@getimagesize((string) $_FILES['logo']['tmp_name']) === false) {
            throw new Exception("File is not a valid image");
        }

        $file_name = 'family_logo_' . time() . '_' . uniqid('', true) . '.' . $file_extension;
        $file_path = $upload_dir . $file_name;
        if (!move_uploaded_file((string) $_FILES['logo']['tmp_name'], $file_path)) {
            throw new Exception("Failed to upload file");
        }

        $logo = $file_path;
    } catch (Exception $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Logo upload error: ' . $e->getMessage(),
        ]);
        $conn->close();
        exit;
    }
} elseif (isset($_POST['logo']) && trim((string) $_POST['logo']) !== '') {
    $logo = trim((string) $_POST['logo']);
}

$name = trim((string) getParam('name', ''));
$description = trim((string) getParam('description', ''));
$user_id = (int) getParam('user_id', 0);

if ($name === '' || $user_id <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameters: name and user_id',
    ]);
    exit;
}

user_feature_block_exit_if($conn, $user_id, 'wallet');

try {
    $conn->begin_transaction();

    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    if ($user_check->get_result()->num_rows === 0) {
        throw new Exception("User not found");
    }
    $user_check->close();

    $existing_family_stmt = $conn->prepare("
        SELECT id, approval_status, name
        FROM families
        WHERE leader_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $existing_family_stmt->bind_param("i", $user_id);
    $existing_family_stmt->execute();
    $existing_family_result = $existing_family_stmt->get_result();
    if ($existing_family_result->num_rows > 0) {
        $existingFamily = $existing_family_result->fetch_assoc();

        $status = (string) ($existingFamily['approval_status'] ?? 'pending');
        if ($status === 'approved') {
            throw new Exception("User already leads an approved family");
        }
        if ($status === 'pending') {
            family_auto_approve_pending($conn);
            throw new Exception("User already leads an approved family");
        }

        $oldFamilyId = (int) ($existingFamily['id'] ?? 0);
        $cleanupCodeStmt = $conn->prepare("SELECT family_id FROM families WHERE id = ? LIMIT 1");
        $cleanupCodeStmt->bind_param("i", $oldFamilyId);
        $cleanupCodeStmt->execute();
        $cleanupCodeResult = $cleanupCodeStmt->get_result();
        $oldFamilyCode = (string) (($cleanupCodeResult->fetch_assoc()['family_id'] ?? ''));
        $cleanupCodeStmt->close();

        $cleanupMembers = $conn->prepare("DELETE FROM family_members WHERE family_id = ?");
        $cleanupMembers->bind_param("s", $oldFamilyCode);
        $cleanupMembers->execute();
        $cleanupMembers->close();

        $cleanupRequests = $conn->prepare("DELETE FROM family_requests WHERE family_id = ?");
        $cleanupRequests->bind_param("s", $oldFamilyCode);
        $cleanupRequests->execute();
        $cleanupRequests->close();

        $cleanupFamily = $conn->prepare("DELETE FROM families WHERE id = ?");
        $cleanupFamily->bind_param("i", $oldFamilyId);
        $cleanupFamily->execute();
        $cleanupFamily->close();
    }
    $existing_family_stmt->close();

    $existing_member = $conn->prepare("SELECT id FROM family_members WHERE user_id = ?");
    $existing_member->bind_param("i", $user_id);
    $existing_member->execute();
    if ($existing_member->get_result()->num_rows > 0) {
        throw new Exception("User is already a member of another family");
    }
    $existing_member->close();

    $coins_check = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
    $coins_check->bind_param("i", $user_id);
    $coins_check->execute();
    $coins_result = $coins_check->get_result();

    if ($coins_result->num_rows === 0) {
        $create_coins = $conn->prepare("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0, 0)");
        $create_coins->bind_param("i", $user_id);
        $create_coins->execute();
        $create_coins->close();
        $current_coins = 0.0;
    } else {
        $coins_data = $coins_result->fetch_assoc();
        $current_coins = (float) ($coins_data['gold_coins'] ?? 0);
    }
    $coins_check->close();

    $required_coins = family_get_creation_deduction($conn);
    if ($current_coins < $required_coins) {
        throw new Exception("Insufficient gold coins. Required: {$required_coins}, Available: {$current_coins}");
    }

    $deduct_coins = $conn->prepare("UPDATE user_coins SET gold_coins = gold_coins - ? WHERE user_id = ?");
    $deduct_coins->bind_param("di", $required_coins, $user_id);
    $deduct_coins->execute();
    $deduct_coins->close();

    $family_id = generateFamilyId($conn);

    if ($logo !== null) {
        $create_family = $conn->prepare("
            INSERT INTO families (
                family_id, leader_id, name, logo, level, description, deducted_coins,
                approval_status, approved_at, approved_by, rejected_at, rejected_by, rejection_reason
            ) VALUES (?, ?, ?, ?, 0, ?, ?, 'approved', NOW(), NULL, NULL, NULL, NULL)
        ");
        $create_family->bind_param("sisssd", $family_id, $user_id, $name, $logo, $description, $required_coins);
    } else {
        $create_family = $conn->prepare("
            INSERT INTO families (
                family_id, leader_id, name, logo, level, description, deducted_coins,
                approval_status, approved_at, approved_by, rejected_at, rejected_by, rejection_reason
            ) VALUES (?, ?, ?, NULL, 0, ?, ?, 'approved', NOW(), NULL, NULL, NULL, NULL)
        ");
        $create_family->bind_param("sissd", $family_id, $user_id, $name, $description, $required_coins);
    }
    $create_family->execute();
    if ($create_family->error) {
        throw new Exception("Failed to create family: " . $create_family->error);
    }
    $family_db_id = (int) $create_family->insert_id;
    $create_family->close();

    $add_leader = $conn->prepare("INSERT INTO family_members (family_id, user_id, role) VALUES (?, ?, 'leader')");
    $add_leader->bind_param("si", $family_id, $user_id);
    $add_leader->execute();
    $add_leader->close();

    $flag_leader = $conn->prepare("UPDATE users SET is_family = 1 WHERE id = ?");
    $flag_leader->bind_param("i", $user_id);
    $flag_leader->execute();
    $flag_leader->close();

    $conn->commit();

    $get_family = $conn->prepare("
        SELECT f.*, u.username AS leader_username, u.name AS leader_name, u.profile_url AS leader_profile_url
        FROM families f
        LEFT JOIN users u ON u.id = f.leader_id
        WHERE f.id = ?
        LIMIT 1
    ");
    $get_family->bind_param("i", $family_db_id);
    $get_family->execute();
    $family = $get_family->get_result()->fetch_assoc();
    $get_family->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'Family created successfully.',
        'data' => [
            'family' => family_build_response($conn, $family, $user_id),
            'coins_deducted' => $required_coins,
            'remaining_coins' => $current_coins - $required_coins,
        ],
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}

$conn->close();
?>
