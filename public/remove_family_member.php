<?php
/**
 * REMOVE FAMILY MEMBER API
 * Parameters: family_id, leader_id, user_id (member to remove)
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
    $familyStmt = $conn->prepare('SELECT leader_id, approval_status FROM families WHERE family_id = ? LIMIT 1');
    $familyStmt->bind_param('s', $family_id);
    $familyStmt->execute();
    $family = $familyStmt->get_result()->fetch_assoc();
    $familyStmt->close();

    if (!$family) {
        throw new Exception('Family not found');
    }
    if ((int) ($family['leader_id'] ?? 0) !== $leader_id) {
        throw new Exception('Only the family leader can remove members');
    }
    if ($user_id === $leader_id) {
        throw new Exception('Leader cannot remove themselves. Transfer leadership first.');
    }

    $memberStmt = $conn->prepare('SELECT id FROM family_members WHERE family_id = ? AND user_id = ? LIMIT 1');
    $memberStmt->bind_param('si', $family_id, $user_id);
    $memberStmt->execute();
    if ($memberStmt->get_result()->num_rows === 0) {
        $memberStmt->close();
        throw new Exception('User is not a member of this family');
    }
    $memberStmt->close();

    $conn->begin_transaction();

    $deleteStmt = $conn->prepare('DELETE FROM family_members WHERE family_id = ? AND user_id = ?');
    $deleteStmt->bind_param('si', $family_id, $user_id);
    $deleteStmt->execute();
    $deleteStmt->close();

    // Remove member transactions for this family
    $deleteTx = $conn->prepare('DELETE FROM family_gift_transactions WHERE family_id = ? AND sender_id = ?');
    $deleteTx->bind_param('si', $family_id, $user_id);
    $deleteTx->execute();
    $deleteTx->close();

    // Recalculate family sending stats and sync level
    $newStats = family_recalculate_stats($conn, $family_id);

    // Reset user is_family flag if not in other families
    $otherCheck = $conn->prepare('SELECT COUNT(*) AS total FROM family_members WHERE user_id = ?');
    $otherCheck->bind_param('i', $user_id);
    $otherCheck->execute();
    $hasOther = (int) ($otherCheck->get_result()->fetch_assoc()['total'] ?? 0);
    $otherCheck->close();

    if ($hasOther === 0) {
        $uUpdate = $conn->prepare('UPDATE users SET is_family = 0 WHERE id = ?');
        $uUpdate->bind_param('i', $user_id);
        $uUpdate->execute();
        $uUpdate->close();
    }

    $conn->commit();

    echo json_encode([
        'status' => 'success',
        'message' => 'Family member removed successfully and family total sending updated',
        'family_id' => $family_id,
        'user_id' => $user_id,
        'updated_total_sending' => (float) ($newStats['total_sending'] ?? 0),
        'updated_monthly_sending' => (float) ($newStats['monthly_sending'] ?? 0),
        'updated_level' => $newStats['current_level'] ?? null,
    ]);
    exit;
    // previous code below bypassed
    $deleteStmt_old = null;
    $deleteStmt->bind_param('si', $family_id, $user_id);
    $deleteStmt->execute();
    $deleteStmt->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'Family member removed successfully',
        'family_id' => $family_id,
        'user_id' => $user_id,
    ]);
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}
