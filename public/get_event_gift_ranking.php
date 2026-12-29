<?php
/**
 * Event gift leaderboard — users ranked by event-category gifts sent.
 * Method: GET
 * Params: start_date, end_date, limit, offset, search
 */

ob_start();
include 'config.php';
ob_end_clean();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');
$search = trim($_GET['search'] ?? '');
$limit = isset($_GET['limit']) ? max(1, min(500, (int) $_GET['limit'])) : 100;
$offset = isset($_GET['offset']) ? max(0, (int) $_GET['offset']) : 0;

try {
    $where = ["g.category = 'event'"];
    $params = [];
    $types = '';

    if ($startDate !== '') {
        $where[] = 'DATE(gt.created_at) >= ?';
        $params[] = $startDate;
        $types .= 's';
    }

    if ($endDate !== '') {
        $where[] = 'DATE(gt.created_at) <= ?';
        $params[] = $endDate;
        $types .= 's';
    }

    if ($search !== '') {
        $where[] = '(u.username LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR CAST(u.id AS CHAR) LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'ssss';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "
        SELECT COUNT(DISTINCT gt.sender_id) AS total_users
        FROM gift_transactions gt
        INNER JOIN gifts g ON g.id = gt.gift_id
        INNER JOIN users u ON u.id = gt.sender_id
        WHERE {$whereSql}
    ";

    $countStmt = $conn->prepare($countSql);
    if (!$countStmt) {
        throw new Exception('Count query failed: ' . $conn->error);
    }
    if ($types !== '') {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $totalUsers = (int) ($countStmt->get_result()->fetch_assoc()['total_users'] ?? 0);
    $countStmt->close();

    $sql = "
        SELECT
            u.id AS user_id,
            u.username,
            u.name,
            u.email,
            u.country,
            u.profile_url,
            COUNT(*) AS event_gift_count,
            COALESCE(SUM(gt.gift_price), 0) AS total_coins,
            COALESCE(SUM(CASE WHEN gt.coin_type = 'gold' THEN gt.gift_price ELSE 0 END), 0) AS total_gold,
            COALESCE(SUM(CASE WHEN gt.coin_type = 'diamond' THEN gt.gift_price ELSE 0 END), 0) AS total_diamond,
            MAX(gt.created_at) AS last_event_gift_at
        FROM gift_transactions gt
        INNER JOIN gifts g ON g.id = gt.gift_id
        INNER JOIN users u ON u.id = gt.sender_id
        WHERE {$whereSql}
        GROUP BY u.id, u.username, u.name, u.email, u.country, u.profile_url
        ORDER BY COUNT(*) DESC, COALESCE(SUM(gt.gift_price), 0) DESC, u.id ASC
        LIMIT ? OFFSET ?
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Ranking query failed: ' . $conn->error);
    }

    $bindTypes = $types . 'ii';
    $bindParams = array_merge($params, [$limit, $offset]);
    $stmt->bind_param($bindTypes, ...$bindParams);
    $stmt->execute();
    $result = $stmt->get_result();

    $rankings = [];
    $rank = $offset + 1;
    $summaryCount = 0;
    $summaryCoins = 0.0;
    $summaryGold = 0.0;
    $summaryDiamond = 0.0;

    while ($row = $result->fetch_assoc()) {
        $eventCount = (int) $row['event_gift_count'];
        $totalCoins = (float) $row['total_coins'];
        $totalGold = (float) $row['total_gold'];
        $totalDiamond = (float) $row['total_diamond'];

        $summaryCount += $eventCount;
        $summaryCoins += $totalCoins;
        $summaryGold += $totalGold;
        $summaryDiamond += $totalDiamond;

        $displayName = trim((string) ($row['username'] ?? ''));
        if ($displayName === '') {
            $displayName = trim((string) ($row['name'] ?? ''));
        }
        if ($displayName === '') {
            $displayName = 'User #' . (int) $row['user_id'];
        }

        $rankings[] = [
            'rank' => $rank++,
            'user_id' => (int) $row['user_id'],
            'username' => $row['username'],
            'name' => $row['name'],
            'display_name' => $displayName,
            'email' => $row['email'],
            'country' => $row['country'],
            'profile_url' => $row['profile_url'],
            'event_gift_count' => $eventCount,
            'total_coins' => round($totalCoins, 2),
            'total_gold' => round($totalGold, 2),
            'total_diamond' => round($totalDiamond, 2),
            'last_event_gift_at' => $row['last_event_gift_at'],
        ];
    }
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'Event gift rankings loaded',
        'category' => 'event',
        'rankings' => $rankings,
        'pagination' => [
            'limit' => $limit,
            'offset' => $offset,
            'total_users' => $totalUsers,
            'returned' => count($rankings),
        ],
        'summary' => [
            'users_in_page' => count($rankings),
            'event_gifts_in_page' => $summaryCount,
            'total_coins_in_page' => round($summaryCoins, 2),
            'total_gold_in_page' => round($summaryGold, 2),
            'total_diamond_in_page' => round($summaryDiamond, 2),
        ],
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to load event gift rankings',
        'error' => $e->getMessage(),
    ]);
}
