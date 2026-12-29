<?php
/**
 * SET FAMILY MEMBER API — demote a user to regular member role.
 * Parameters: family_id, leader_id, user_id
 */
include 'config.php';
require_once __DIR__ . '/family_helper.php';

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
if (strpos($content_type, 'application/json') !== false && $raw_input !== '') {
    $json_input = json_decode($raw_input, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $json_input = null;
    }
}

function familyParam($key, $default = null)
{
    global $json_input;
    if (is_array($json_input) && array_key_exists($key, $json_input)) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

$family_id = trim((string) familyParam('family_id', ''));
$leader_id = (int) familyParam('leader_id', 0);
$user_id = (int) familyParam('user_id', familyParam('member_id', 0));

if ($family_id === '' || $leader_id <= 0 || $user_id <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameters: family_id, leader_id, user_id',
    ]);
    exit;
}

family_ensure_schema($conn);

try {
    $familyStmt = $conn->prepare('SELECT leader_id FROM families WHERE family_id = ? LIMIT 1');
    $familyStmt->bind_param('s', $family_id);
    $familyStmt->execute();
    $family = $familyStmt->get_result()->fetch_assoc();
    $familyStmt->close();

    if (!$family) {
        throw new Exception('Family not found');
    }
    if ((int) ($family['leader_id'] ?? 0) !== $leader_id) {
        throw new Exception('Only the family leader can change member roles');
    }
    if ($user_id === $leader_id) {
        throw new Exception('Cannot demote the family leader');
    }

    $memberStmt = $conn->prepare('SELECT id FROM family_members WHERE family_id = ? AND user_id = ? LIMIT 1');
    $memberStmt->bind_param('si', $family_id, $user_id);
    $memberStmt->execute();
    if ($memberStmt->get_result()->num_rows === 0) {
        $memberStmt->close();
        throw new Exception('User is not a member of this family');
    }
    $memberStmt->close();

    $updateStmt = $conn->prepare("UPDATE family_members SET role = 'member' WHERE family_id = ? AND user_id = ?");
    $updateStmt->bind_param('si', $family_id, $user_id);
    $updateStmt->execute();
    $updateStmt->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'Member role updated successfully',
        'family_id' => $family_id,
        'user_id' => $user_id,
        'role' => 'member',
    ]);
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}
