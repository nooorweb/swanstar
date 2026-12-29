<?php
/**
 * SET FAMILY ADMIN API — transfer leadership to another member.
 * Parameters: family_id, leader_id (current leader), user_id (new leader)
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
$user_id = (int) familyParam('user_id', familyParam('admin_id', 0));

if ($family_id === '' || $leader_id <= 0 || $user_id <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameters: family_id, leader_id, user_id',
    ]);
    exit;
}

family_ensure_schema($conn);

try {
    $conn->begin_transaction();

    $familyStmt = $conn->prepare('SELECT leader_id FROM families WHERE family_id = ? LIMIT 1');
    $familyStmt->bind_param('s', $family_id);
    $familyStmt->execute();
    $family = $familyStmt->get_result()->fetch_assoc();
    $familyStmt->close();

    if (!$family) {
        throw new Exception('Family not found');
    }
    if ((int) ($family['leader_id'] ?? 0) !== $leader_id) {
        throw new Exception('Only the current family leader can assign admin');
    }
    if ($user_id === $leader_id) {
        throw new Exception('User is already the family leader');
    }

    $memberStmt = $conn->prepare('SELECT id FROM family_members WHERE family_id = ? AND user_id = ? LIMIT 1');
    $memberStmt->bind_param('si', $family_id, $user_id);
    $memberStmt->execute();
    if ($memberStmt->get_result()->num_rows === 0) {
        $memberStmt->close();
        throw new Exception('Target user is not a member of this family');
    }
    $memberStmt->close();

    $demoteStmt = $conn->prepare("UPDATE family_members SET role = 'member' WHERE family_id = ? AND user_id = ?");
    $demoteStmt->bind_param('si', $family_id, $leader_id);
    $demoteStmt->execute();
    $demoteStmt->close();

    $promoteStmt = $conn->prepare("UPDATE family_members SET role = 'leader' WHERE family_id = ? AND user_id = ?");
    $promoteStmt->bind_param('si', $family_id, $user_id);
    $promoteStmt->execute();
    $promoteStmt->close();

    $updateFamily = $conn->prepare('UPDATE families SET leader_id = ?, updated_at = NOW() WHERE family_id = ?');
    $updateFamily->bind_param('is', $user_id, $family_id);
    $updateFamily->execute();
    $updateFamily->close();

    $conn->commit();

    echo json_encode([
        'status' => 'success',
        'message' => 'Family admin updated successfully',
        'family_id' => $family_id,
        'leader_id' => $user_id,
        'previous_leader_id' => $leader_id,
    ]);
} catch (Exception $e) {
    @$conn->rollback();
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}
