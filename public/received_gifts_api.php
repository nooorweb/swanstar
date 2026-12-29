<?php
/**
 * Public profile Props → Frames → Gifts.
 * Aggregated gifts a user has received (all rooms, all time).
 *
 * GET /received_gifts_api.php?user_id={profileUserId}&limit=100&offset=0
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

include __DIR__ . '/config.php';
require_once __DIR__ . '/gift_broadcast_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function received_gifts_fail(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode([
        'status' => 'error',
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$userRaw = isset($_GET['user_id']) ? trim((string) $_GET['user_id']) : '';
if ($userRaw === '' || !ctype_digit($userRaw) || (int) $userRaw <= 0) {
    received_gifts_fail(400, 'user_id is required and must be a positive integer');
}

$requestedUserId = (int) $userRaw;
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 100;
$offset = isset($_GET['offset']) ? (int) $_GET['offset'] : 0;
if ($limit < 1) {
    $limit = 100;
}
if ($limit > 500) {
    $limit = 500;
}
if ($offset < 0) {
    $offset = 0;
}

$internalUserId = null;
$byId = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
if ($byId) {
    $byId->bind_param('i', $requestedUserId);
    $byId->execute();
    $found = $byId->get_result();
    if ($found && $found->num_rows > 0) {
        $internalUserId = (int) $found->fetch_assoc()['id'];
    }
    $byId->close();
}

if ($internalUserId === null) {
    $uniqueCol = $conn->query("SHOW COLUMNS FROM users LIKE 'unique_user_id'");
    if ($uniqueCol && $uniqueCol->num_rows > 0) {
        $byUnique = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
        if ($byUnique) {
            $uniqueKey = (string) $requestedUserId;
            $byUnique->bind_param('s', $uniqueKey);
            $byUnique->execute();
            $foundUnique = $byUnique->get_result();
            if ($foundUnique && $foundUnique->num_rows > 0) {
                $internalUserId = (int) $foundUnique->fetch_assoc()['id'];
            }
            $byUnique->close();
        }
    }
    if ($uniqueCol) {
        $uniqueCol->close();
    }
}

if ($internalUserId === null) {
    echo json_encode([
        'status' => 'success',
        'user_id' => $requestedUserId,
        'gifts' => [],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$hasQuantity = false;
$qtyCol = $conn->query("SHOW COLUMNS FROM gift_transactions LIKE 'quantity'");
if ($qtyCol && $qtyCol->num_rows > 0) {
    $hasQuantity = true;
}
if ($qtyCol) {
    $qtyCol->close();
}

$totalExpr = $hasQuantity
    ? 'SUM(CASE WHEN gt.quantity IS NULL THEN 1 ELSE gt.quantity END)'
    : 'COUNT(*)';

$sql = "
    SELECT
        g.id AS gift_id,
        g.gift_name,
        g.gift_image,
        {$totalExpr} AS total_received
    FROM gift_transactions gt
    INNER JOIN gifts g ON gt.gift_id = g.id
    WHERE gt.receiver_id = ?
    GROUP BY g.id, g.gift_name, g.gift_image
    HAVING total_received > 0
    ORDER BY total_received DESC, g.id ASC
    LIMIT {$limit} OFFSET {$offset}
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    received_gifts_fail(500, 'Could not load received gifts');
}

$stmt->bind_param('i', $internalUserId);
$stmt->execute();
$result = $stmt->get_result();

$gifts = [];
while ($row = $result->fetch_assoc()) {
    $total = (int) $row['total_received'];
    if ($total <= 0) {
        continue;
    }
    $gifts[] = [
        'gift_id' => (int) $row['gift_id'],
        'gift_name' => (string) ($row['gift_name'] ?? ''),
        'gift_image' => gift_broadcast_absolutize_url((string) ($row['gift_image'] ?? '')),
        'total_received' => $total,
    ];
}
$stmt->close();

echo json_encode([
    'status' => 'success',
    'user_id' => $requestedUserId,
    'gifts' => $gifts,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
