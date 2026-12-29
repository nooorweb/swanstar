<?php

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/cp_legacy_schema_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed. Use POST.']);
    exit;
}

$json = json_decode((string) file_get_contents('php://input'), true);
$req = array_merge($_GET, $_POST, is_array($json) ? $json : []);
$userId = unique_id_resolve_user_id($conn, $req['user_id'] ?? $req['unique_user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Valid user_id is required']);
    exit;
}

cp_legacy_ensure_user_columns($conn);

try {
    $conn->begin_transaction();
    $stmt = $conn->prepare('SELECT is_cp, cp_maker FROM users WHERE id = ? FOR UPDATE');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$user) {
        $conn->rollback();
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        exit;
    }

    $partnerId = (int) ($user['cp_maker'] ?? 0);
    $clear = $conn->prepare('UPDATE users SET is_cp = 0, cp_maker = NULL, cp_since = NULL WHERE id = ?');
    $clear->bind_param('i', $userId);
    $clear->execute();
    $clear->close();

    if ($partnerId > 0) {
        $partner = $conn->prepare('UPDATE users SET is_cp = 0, cp_maker = NULL, cp_since = NULL WHERE id = ? AND cp_maker = ?');
        $partner->bind_param('ii', $partnerId, $userId);
        $partner->execute();
        $partner->close();
    }

    $conn->commit();

    if ($partnerId > 0 && is_file(__DIR__ . '/assistant_helper.php')) {
        require_once __DIR__ . '/assistant_helper.php';
        if (function_exists('assistant_send_notice')) {
            $userName = (string) ($user['name'] ?? 'Your partner');
            assistant_send_notice(
                $conn,
                $partnerId,
                'CP Relationship Ended',
                "Your CP relationship with {$userName} has been ended.",
                'cp_terminated',
                ['partner_id' => $userId]
            );
        }
    }
    echo json_encode([
        'status' => 'success',
        'message' => 'Removed from CP successfully',
        'data' => ['user_id' => $userId, 'former_partner_id' => $partnerId ?: null],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    @$conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Unable to remove CP relationship']);
}
