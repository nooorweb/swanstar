<?php
/**
 * CP (Couple) Transactions API
 * Returns gift transactions involving CP users.
 * Method: GET
 * Params: cp_user_id, start_date, end_date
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

$cpUserId = isset($_GET['cp_user_id']) ? (int) $_GET['cp_user_id'] : 0;
$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');

try {
    $where = ["(s.is_cp = 1 OR r.is_cp = 1 OR g.category IN ('special', 'vip'))"];
    $params = [];
    $types = '';

    if ($cpUserId > 0) {
        $where[] = '(gt.sender_id = ? OR gt.receiver_id = ?)';
        $params[] = $cpUserId;
        $params[] = $cpUserId;
        $types .= 'ii';
    }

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

    $whereSql = implode(' AND ', $where);

    $query = "
        SELECT
            gt.id AS transaction_id,
            gt.sender_id,
            gt.receiver_id,
            gt.gift_id,
            gt.gift_price,
            gt.coin_type,
            gt.room_id,
            gt.seat_number,
            gt.created_at AS transaction_date,
            s.username AS sender_username,
            s.email AS sender_email,
            s.country AS sender_country,
            s.is_cp AS sender_is_cp,
            s.cp_maker AS sender_cp_maker,
            r.username AS receiver_username,
            r.email AS receiver_email,
            r.country AS receiver_country,
            r.is_cp AS receiver_is_cp,
            r.cp_maker AS receiver_cp_maker,
            g.gift_name,
            g.category AS gift_category,
            partner.username AS cp_partner_username,
            partner.email AS cp_partner_email,
            partner.country AS cp_partner_country
        FROM gift_transactions gt
        INNER JOIN users s ON s.id = gt.sender_id
        INNER JOIN users r ON r.id = gt.receiver_id
        LEFT JOIN gifts g ON g.id = gt.gift_id
        LEFT JOIN users partner ON partner.id = CASE
            WHEN r.is_cp = 1 THEN r.cp_maker
            WHEN s.is_cp = 1 THEN s.cp_maker
            ELSE NULL
        END
        WHERE {$whereSql}
        ORDER BY gt.created_at DESC, gt.id DESC
        LIMIT 1000
    ";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Query preparation failed: ' . $conn->error);
    }

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $transactions = [];
    $totalDiamond = 0.0;

    while ($row = $result->fetch_assoc()) {
        $senderIsCp = (int) ($row['sender_is_cp'] ?? 0) === 1;
        $receiverIsCp = (int) ($row['receiver_is_cp'] ?? 0) === 1;

        if ($receiverIsCp || in_array($row['gift_category'] ?? '', ['special', 'vip'], true)) {
            $cpUserIdValue = (int) $row['receiver_id'];
            $cpUsername = $row['receiver_username'];
            $cpEmail = $row['receiver_email'];
            $cpCountry = $row['receiver_country'];
            $cpMaker = (int) ($row['receiver_cp_maker'] ?? 0);
        } elseif ($senderIsCp) {
            $cpUserIdValue = (int) $row['sender_id'];
            $cpUsername = $row['sender_username'];
            $cpEmail = $row['sender_email'];
            $cpCountry = $row['sender_country'];
            $cpMaker = (int) ($row['sender_cp_maker'] ?? 0);
        } else {
            $cpUserIdValue = (int) $row['receiver_id'];
            $cpUsername = $row['receiver_username'];
            $cpEmail = $row['receiver_email'];
            $cpCountry = $row['receiver_country'];
            $cpMaker = (int) ($row['receiver_cp_maker'] ?? 0);
        }

        if (($row['coin_type'] ?? '') === 'diamond') {
            $totalDiamond += (float) $row['gift_price'];
        }

        $transactions[] = [
            'transaction_id' => (int) $row['transaction_id'],
            'transaction_type' => 'gift',
            'sender_id' => (int) $row['sender_id'],
            'sender_username' => $row['sender_username'],
            'sender_email' => $row['sender_email'],
            'sender_country' => $row['sender_country'],
            'cp_user_id' => $cpUserIdValue,
            'cp_username' => $cpUsername,
            'cp_email' => $cpEmail,
            'cp_country' => $cpCountry,
            'cp_maker' => $cpMaker > 0 ? $cpMaker : null,
            'cp_partner_username' => $row['cp_partner_username'],
            'cp_partner_email' => $row['cp_partner_email'],
            'cp_partner_country' => $row['cp_partner_country'],
            'gift_id' => (int) $row['gift_id'],
            'gift_name' => $row['gift_name'] ?? 'Unknown Gift',
            'gift_category' => $row['gift_category'] ?? null,
            'gift_price' => (float) $row['gift_price'],
            'coin_type' => $row['coin_type'],
            'room_id' => $row['room_id'] !== null ? (int) $row['room_id'] : null,
            'seat_number' => $row['seat_number'] !== null ? (int) $row['seat_number'] : null,
            'transaction_date' => $row['transaction_date'],
        ];
    }
    $stmt->close();

    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $weekEnd = date('Y-m-d', strtotime('sunday this week'));

    $rankStmt = $conn->prepare("
        SELECT
            cwr.receiver_id,
            cwr.total_diamond,
            cwr.rank_position,
            u.username,
            u.cp_maker
        FROM cp_weekly_ranking cwr
        LEFT JOIN users u ON u.id = cwr.receiver_id
        WHERE cwr.week_start = ? AND cwr.week_end = ?
        ORDER BY cwr.rank_position ASC, cwr.total_diamond DESC
        LIMIT 20
    ");
    $topCpRankings = [];
    if ($rankStmt) {
        $rankStmt->bind_param('ss', $weekStart, $weekEnd);
        $rankStmt->execute();
        $rankResult = $rankStmt->get_result();
        while ($rankRow = $rankResult->fetch_assoc()) {
            $topCpRankings[] = [
                'receiver_id' => (int) $rankRow['receiver_id'],
                'username' => $rankRow['username'],
                'cp_maker' => $rankRow['cp_maker'] !== null ? (int) $rankRow['cp_maker'] : null,
                'total_diamond' => (float) $rankRow['total_diamond'],
                'rank_position' => $rankRow['rank_position'] !== null ? (int) $rankRow['rank_position'] : null,
                'week_start' => $weekStart,
                'week_end' => $weekEnd,
            ];
        }
        $rankStmt->close();
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'CP transactions loaded',
        'transactions' => $transactions,
        'summary' => [
            'total_transactions' => count($transactions),
            'total_diamond_coins' => round($totalDiamond, 2),
        ],
        'top_cp_rankings' => $topCpRankings,
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to load CP transactions',
        'error' => $e->getMessage(),
    ]);
}
