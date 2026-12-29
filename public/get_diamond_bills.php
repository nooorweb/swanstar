<?php
/**
 * GET DIAMOND BILLS API
 *
 * Retrieves diamond transaction bills for a user.
 * Shows sender transfers with full amount deducted and 60/40 split.
 *
 * Endpoint: GET/POST /get_diamond_bills.php
 * Parameters:
 *   - user_id (required): User ID
 *   - direction (optional): 'all', 'out', 'in' (default: 'all')
 *   - limit (optional): 1-100 (default: 50)
 *   - offset (optional): int (default: 0)
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

include_once __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

$raw_user_id = $_REQUEST['user_id'] ?? '';
$user_id = 0;
if (function_exists('unique_id_resolve_user_id')) {
    $user_id = unique_id_resolve_user_id($conn, $raw_user_id);
} elseif (is_numeric($raw_user_id)) {
    $user_id = (int) $raw_user_id;
}

if ($user_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Valid user_id is required']);
    exit;
}

$direction = strtolower(trim((string) ($_REQUEST['direction'] ?? 'all')));
$limit = isset($_REQUEST['limit']) ? max(1, min(100, (int) $_REQUEST['limit'])) : 50;
$offset = isset($_REQUEST['offset']) ? max(0, (int) $_REQUEST['offset']) : 0;

try {
    $chk = @$conn->query("SHOW TABLES LIKE 'diamond_bills'");
    if (!$chk || $chk->num_rows === 0) {
        echo json_encode([
            'status' => 'success',
            'message' => 'No bills found',
            'data' => [
                'bills' => [],
                'total' => 0
            ]
        ]);
        exit;
    }

    $where = 'WHERE db.user_id = ?';
    $params = [$user_id];
    $types = 'i';

    if ($direction === 'out' || $direction === 'sent') {
        $where .= ' AND db.direction = "out"';
    } elseif ($direction === 'in' || $direction === 'received') {
        $where .= ' AND db.direction = "in"';
    }

    $sql = "
        SELECT 
            db.*,
            cp.username AS counterparty_username,
            cp.unique_user_id AS counterparty_unique_id
        FROM diamond_bills db
        LEFT JOIN users cp ON cp.id = db.counterparty_id
        $where
        ORDER BY db.created_at DESC
        LIMIT ? OFFSET ?
    ";

    $params[] = $limit;
    $params[] = $offset;
    $types .= 'ii';

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Query prepare failed: ' . $conn->error);
    }
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $bills = [];
    while ($row = $result->fetch_assoc()) {
        $bills[] = [
            'id' => (int) $row['id'],
            'bill_number' => $row['bill_number'],
            'user_id' => (int) $row['user_id'],
            'counterparty_id' => (int) $row['counterparty_id'],
            'counterparty_username' => $row['counterparty_username'] ?? ('User ' . $row['counterparty_id']),
            'counterparty_unique_id' => $row['counterparty_unique_id'] ?? null,
            'direction' => $row['direction'],
            'type' => $row['type'],
            'diamond_amount' => (float) $row['diamond_amount'],
            'full_deducted_amount' => (float) $row['full_deducted_amount'],
            'receiver_diamonds' => (float) $row['receiver_diamonds'],
            'company_diamonds' => (float) $row['company_diamonds'],
            'split_ratio' => $row['split_ratio'],
            'balance_before' => (float) $row['balance_before'],
            'balance_after' => (float) $row['balance_after'],
            'description' => $row['description'],
            'created_at' => $row['created_at'],
        ];
    }
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'Diamond bills loaded',
        'data' => [
            'bills' => $bills,
            'count' => count($bills),
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to load diamond bills: ' . $e->getMessage(),
    ]);
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
