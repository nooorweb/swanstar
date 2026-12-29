<?php
/**
 * ADMIN USER COIN REPORT API
 * Full wallet audit for one user: balance, coin in/out, lucky gift win/loss,
 * game win/out (game_transactions), gifts, merchant transfers, recharge proofs,
 * admin adjustments — with timing.
 *
 * GET/POST: action=report&user_id=...
 * Optional: limit (default 500, max 3000), from_date, to_date (Y-m-d)
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/diamond_return_helper.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

function report_json(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function report_req(): array
{
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    return array_merge($_GET, $_POST, $json);
}

function report_table_exists(mysqli $conn, string $table): bool
{
    $safe = $conn->real_escape_string($table);
    $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
    return $res && $res->num_rows > 0;
}

/**
 * One bet or one win on the Game tab and the timeline.
 */
function report_push_game(
    array &$gameTx,
    array &$timeline,
    array &$gameByGame,
    int &$winCount,
    float &$winTotal,
    int &$outCount,
    float &$outTotal,
    bool $isWin,
    string $provider,
    string $gameKey,
    string $orderId,
    string $roundId,
    float $coins,
    string $typeLabel,
    string $result,
    float $balance,
    string $createdAt,
    string $sourceLabel
): void {
    $coins = abs($coins);
    if ($coins <= 0 || $createdAt === '') {
        return;
    }
    if (!isset($gameByGame[$gameKey])) {
        $gameByGame[$gameKey] = [
            'game_id' => $gameKey,
            'provider' => $provider,
            'win_coins' => 0.0,
            'out_coins' => 0.0,
            'win_count' => 0,
            'out_count' => 0,
        ];
    }
    if ($isWin) {
        $winCount++;
        $winTotal += $coins;
        $gameByGame[$gameKey]['win_coins'] += $coins;
        $gameByGame[$gameKey]['win_count']++;
        $dir = 'IN';
    } else {
        $outCount++;
        $outTotal += $coins;
        $gameByGame[$gameKey]['out_coins'] += $coins;
        $gameByGame[$gameKey]['out_count']++;
        $dir = 'OUT';
    }
    $entry = [
        'provider' => $provider,
        'order_id' => $orderId,
        'game_id' => $gameKey,
        'round_id' => $roundId,
        'coins_change' => $isWin ? $coins : -$coins,
        'coins' => $coins,
        'type' => $typeLabel,
        'result' => $result,
        'direction' => $dir,
        'new_balance' => $balance,
        'created_at' => $createdAt,
        'source_label' => $sourceLabel,
    ];
    $gameTx[] = $entry;
    $timeline[] = [
        'at' => $createdAt,
        'category' => 'game',
        'result' => $result,
        'title' => $sourceLabel . ($roundId !== '' ? (' round ' . $roundId) : ''),
        'gold' => $isWin ? $coins : -$coins,
        'diamond' => 0,
        'detail' => $entry,
    ];
}

function report_user_label(mysqli $conn, int $uid): array
{
    if ($uid <= 0) {
        return ['user_id' => 0, 'name' => null, 'username' => null, 'is_merchant' => 0, 'unique_user_id' => null];
    }
    static $cache = [];
    if (isset($cache[$uid])) {
        return $cache[$uid];
    }
    $stmt = $conn->prepare('SELECT id, name, username, merchant, unique_user_id FROM users WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['user_id' => $uid, 'name' => null, 'username' => null, 'is_merchant' => 0, 'unique_user_id' => null];
    }
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $out = [
        'user_id' => $uid,
        'name' => $row['name'] ?? null,
        'username' => $row['username'] ?? null,
        'is_merchant' => (int) ($row['merchant'] ?? 0),
        'unique_user_id' => $row['unique_user_id'] ?? null,
    ];
    $cache[$uid] = $out;
    return $out;
}

function report_match_user_ids(mysqli $conn, int $internalId): array
{
    $ids = [$internalId];
    $st = $conn->prepare('SELECT unique_user_id FROM users WHERE id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $internalId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        $u = trim((string) ($row['unique_user_id'] ?? ''));
        if ($u !== '' && ctype_digit($u)) {
            $ids[] = (int) $u;
        }
    }
    if (function_exists('unique_id_history_ensure_schema')) {
        unique_id_history_ensure_schema($conn);
        $h = $conn->prepare(
            'SELECT old_unique_id, new_unique_id FROM unique_id_change_history
             WHERE user_id = ? AND deleted_at IS NULL'
        );
        if ($h) {
            $h->bind_param('i', $internalId);
            $h->execute();
            $res = $h->get_result();
            while ($row = $res->fetch_assoc()) {
                foreach (['old_unique_id', 'new_unique_id'] as $col) {
                    $v = trim((string) ($row[$col] ?? ''));
                    if ($v !== '' && ctype_digit($v)) {
                        $ids[] = (int) $v;
                    }
                }
            }
            $h->close();
        }
    }
    $ids = array_values(array_unique(array_filter($ids, static function ($id) {
        return (int) $id > 0;
    })));
    return $ids === [] ? [$internalId] : $ids;
}

function report_gift_entry(mysqli $conn, array $row, bool $hasQty, float $goldReturnRate, bool $asReceived): array
{
    $unit = (float) $row['gift_price'];
    $qty = $hasQty ? max(1, (int) ($row['quantity'] ?? 1)) : 1;
    $total = $unit * $qty;
    $senderId = (int) $row['sender_id'];
    $recvId = (int) $row['receiver_id'];
    return [
        'id' => (int) $row['id'],
        'gift_id' => (int) $row['gift_id'],
        'gift_name' => $row['gift_name'] ?? null,
        'gift_price' => $unit,
        'quantity' => $qty,
        'total_price' => $total,
        'coin_type' => $row['coin_type'],
        'diamonds_received' => $asReceived ? $total : 0.0,
        'gold_bonus' => $asReceived ? round($total * $goldReturnRate, 2) : 0.0,
        'gold_spent' => $asReceived ? 0.0 : $total,
        'sender' => report_user_label($conn, $senderId),
        'receiver' => report_user_label($conn, $recvId),
        'room_id' => $row['room_id'] !== null ? (int) $row['room_id'] : null,
        'seat_number' => $row['seat_number'] !== null ? (int) $row['seat_number'] : null,
        'created_at' => $row['created_at'],
    ];
}

$req = report_req();
$action = strtolower(trim((string) ($req['action'] ?? 'report')));

if ($action === '' || $action === 'help') {
    report_json(200, [
        'API_Title' => 'Admin User Coin Report',
        'actions' => [
            'report' => 'GET/POST user_id — full coin/lucky/recharge/merchant report with timings',
        ],
    ]);
}

if ($action !== 'report') {
    report_json(400, ['status' => 'error', 'message' => 'Invalid action. Use action=report']);
}

$rawUserRef = trim((string) ($req['user_id'] ?? $req['unique_user_id'] ?? ''));
$userId = function_exists('unique_id_resolve_user_id')
    ? unique_id_resolve_user_id($conn, $rawUserRef)
    : (int) $rawUserRef;
if ($userId <= 0) {
    report_json(400, ['status' => 'error', 'message' => 'Valid user_id is required']);
}

$matchIds = report_match_user_ids($conn, $userId);

$limit = (int) ($req['limit'] ?? 500);
if ($limit < 1) {
    $limit = 500;
}
if ($limit > 3000) {
    $limit = 3000;
}

$fromDate = trim((string) ($req['from_date'] ?? ''));
$toDate = trim((string) ($req['to_date'] ?? ''));
$fromSql = '';
$toSql = '';
if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromSql = $fromDate . ' 00:00:00';
}
if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $toSql = $toDate . ' 23:59:59';
}

$userCols = [];
$colRes = $conn->query('SHOW COLUMNS FROM users');
if ($colRes) {
    while ($c = $colRes->fetch_assoc()) {
        $userCols[$c['Field']] = true;
    }
}
$selectParts = ['id', 'name', 'username', 'email', 'phone', 'merchant', 'country'];
foreach (['created_at', 'is_banned', 'host', 'vip_level', 'svip_level', 'unique_user_id', 'gold_coins', 'diamond_coins'] as $opt) {
    if (!empty($userCols[$opt])) {
        $selectParts[] = $opt;
    }
}
$userStmt = $conn->prepare('SELECT ' . implode(', ', $selectParts) . ' FROM users WHERE id = ? LIMIT 1');
if (!$userStmt) {
    report_json(500, ['status' => 'error', 'message' => 'DB prepare failed']);
}
$userStmt->bind_param('i', $userId);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$userStmt->close();
if (!$user) {
    report_json(404, ['status' => 'error', 'message' => 'User not found']);
}

$gold = 0.0;
$diamond = 0.0;
$balStmt = $conn->prepare('SELECT gold_coins, diamond_coins, updated_at FROM user_coins WHERE user_id = ? LIMIT 1');
if ($balStmt) {
    $balStmt->bind_param('i', $userId);
    $balStmt->execute();
    $bal = $balStmt->get_result()->fetch_assoc();
    $balStmt->close();
    if ($bal) {
        $gold = (float) $bal['gold_coins'];
        $diamond = (float) $bal['diamond_coins'];
    }
}
// Fallback: some older rows only have coins on users table
if (($gold == 0.0 && $diamond == 0.0) && !empty($userCols['gold_coins'])) {
    $ug = (float) ($user['gold_coins'] ?? 0);
    $ud = (float) ($user['diamond_coins'] ?? 0);
    if ($ug != 0.0 || $ud != 0.0) {
        $gold = $ug;
        $diamond = $ud;
    }
}

// --- Coin transactions (IN / OUT) ---
$coinIn = [];
$coinOut = [];
$merchantTransfers = [];
$sumInGold = 0.0;
$sumOutGold = 0.0;
$sumInDiamond = 0.0;
$sumOutDiamond = 0.0;

$matchPh = implode(',', array_fill(0, count($matchIds), '?'));
$matchTypes = str_repeat('i', count($matchIds));

$coinSql = 'SELECT id, sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, room_id, seat_number, description, created_at
            FROM coin_transactions
            WHERE (sender_id IN (' . $matchPh . ') OR receiver_id IN (' . $matchPh . '))';
$coinTypes = $matchTypes . $matchTypes;
$coinParams = array_merge($matchIds, $matchIds);
if ($fromSql !== '') {
    $coinSql .= ' AND created_at >= ?';
    $coinTypes .= 's';
    $coinParams[] = $fromSql;
}
if ($toSql !== '') {
    $coinSql .= ' AND created_at <= ?';
    $coinTypes .= 's';
    $coinParams[] = $toSql;
}
$coinSql .= ' ORDER BY created_at DESC LIMIT ?';
$coinTypes .= 'i';
$coinParams[] = $limit;

$cst = $conn->prepare($coinSql);
if ($cst) {
    $cst->bind_param($coinTypes, ...$coinParams);
    $cst->execute();
    $cres = $cst->get_result();
    while ($row = $cres->fetch_assoc()) {
        $sender = report_user_label($conn, (int) $row['sender_id']);
        $receiver = report_user_label($conn, (int) $row['receiver_id']);
        $g = (float) $row['gold_coins_sent'];
        $d = (float) $row['diamond_coins_received'];
        $type = (string) $row['transaction_type'];
        $direction = in_array((int) $row['receiver_id'], $matchIds, true) ? 'IN' : 'OUT';
        $entry = [
            'id' => (int) $row['id'],
            'direction' => $direction,
            'transaction_type' => $type,
            'gold' => $g,
            'diamond' => $d,
            'sender' => $sender,
            'receiver' => $receiver,
            'room_id' => $row['room_id'] !== null ? (int) $row['room_id'] : null,
            'seat_number' => $row['seat_number'] !== null ? (int) $row['seat_number'] : null,
            'description' => $row['description'],
            'created_at' => $row['created_at'],
            'source_label' => '',
        ];
        if ($direction === 'IN') {
            $sumInGold += $g;
            $sumInDiamond += $d;
            if ($type === 'merchant_to_user') {
                $entry['source_label'] = 'Merchant recharge / transfer from merchant #' . $sender['user_id']
                    . ($sender['name'] ? ' (' . $sender['name'] . ')' : '');
                $merchantTransfers[] = $entry;
            } elseif ($type === 'admin_to_merchant' || stripos($type, 'admin') !== false) {
                $entry['source_label'] = 'Admin / system credit';
            } else {
                $entry['source_label'] = 'Received via ' . $type;
            }
            $coinIn[] = $entry;
        } else {
            $sumOutGold += $g;
            $sumOutDiamond += $d;
            if ($type === 'user_to_merchant') {
                $entry['source_label'] = 'Sent to merchant #' . $receiver['user_id']
                    . ($receiver['name'] ? ' (' . $receiver['name'] . ')' : '');
                $merchantTransfers[] = $entry;
            } else {
                $entry['source_label'] = 'Spent via ' . $type;
            }
            $coinOut[] = $entry;
        }
    }
    $cst->close();
}

// --- Lucky gift spins ---
$luckySpins = [];
$luckyWinTotal = 0.0;
$luckyLossTotal = 0.0;
$luckyWinCount = 0;
$luckyLossCount = 0;
if (report_table_exists($conn, 'lucky_gift_spins')) {
    $lsql = 'SELECT id, sender_id, receiver_id, gift_price, multiplier, win_coins, mode, limit_capped, spin_date
             FROM lucky_gift_spins WHERE sender_id IN (' . $matchPh . ')';
    $ltypes = $matchTypes;
    $lparams = $matchIds;
    if ($fromSql !== '') {
        $lsql .= ' AND spin_date >= ?';
        $ltypes .= 's';
        $lparams[] = $fromSql;
    }
    if ($toSql !== '') {
        $lsql .= ' AND spin_date <= ?';
        $ltypes .= 's';
        $lparams[] = $toSql;
    }
    $lsql .= ' ORDER BY spin_date DESC LIMIT ?';
    $ltypes .= 'i';
    $lparams[] = $limit;
    $lst = $conn->prepare($lsql);
    if ($lst) {
        $lst->bind_param($ltypes, ...$lparams);
        $lst->execute();
        $lres = $lst->get_result();
        while ($row = $lres->fetch_assoc()) {
            $price = (float) $row['gift_price'];
            $win = (float) $row['win_coins'];
            $mult = (int) $row['multiplier'];
            $isWin = $win > 0 && $mult > 0;
            $net = $win - $price;
            if ($isWin) {
                $luckyWinCount++;
                $luckyWinTotal += $win;
                $result = 'WIN';
            } else {
                $luckyLossCount++;
                $luckyLossTotal += $price;
                $result = 'LOSS';
            }
            $luckySpins[] = [
                'id' => (int) $row['id'],
                'result' => $result,
                'gift_price' => $price,
                'multiplier' => $mult,
                'win_coins' => $win,
                'net_coins' => round($net, 2),
                'mode' => $row['mode'],
                'limit_capped' => (int) $row['limit_capped'],
                'receiver' => report_user_label($conn, (int) $row['receiver_id']),
                'spin_date' => $row['spin_date'],
            ];
        }
        $lst->close();
    }
}

// --- Gift transactions ---
$giftsSent = [];
$giftsReceived = [];
$giftsByDay = [];
$sumGiftsSent = 0.0;
$sumGiftsReceived = 0.0;
$sumGiftsReceivedDiamonds = 0.0;
$sumGiftsReceivedGoldBonus = 0.0;
$sumGiftsSentGold = 0.0;
$giftsReceivedTotalCount = 0;
$giftsSentTotalCount = 0;
$goldReturnRate = function_exists('get_diamond_return_gold_rate') ? get_diamond_return_gold_rate($conn) : 0.10;
if (report_table_exists($conn, 'gift_transactions')) {
    $hasGiftName = false;
    $gcol = $conn->query("SHOW COLUMNS FROM gifts LIKE 'gift_name'");
    if ($gcol && $gcol->num_rows > 0) {
        $hasGiftName = true;
    }
    $hasQty = false;
    $qcol = $conn->query("SHOW COLUMNS FROM gift_transactions LIKE 'quantity'");
    if ($qcol && $qcol->num_rows > 0) {
        $hasQty = true;
    }
    $qtyExpr = $hasQty ? 'GREATEST(COALESCE(gt.quantity, 1), 1)' : '1';
    $joinGift = $hasGiftName ? ' LEFT JOIN gifts g ON g.id = gt.gift_id' : '';
    $nameCol = $hasGiftName ? ', g.gift_name' : '';
    $qtyCol = $hasQty ? ', gt.quantity' : '';
    $dateWhere = '';
    $dateTypes = '';
    $dateParams = [];
    if ($fromSql !== '') {
        $dateWhere .= ' AND gt.created_at >= ?';
        $dateTypes .= 's';
        $dateParams[] = $fromSql;
    }
    if ($toSql !== '') {
        $dateWhere .= ' AND gt.created_at <= ?';
        $dateTypes .= 's';
        $dateParams[] = $toSql;
    }

    $agg = $conn->prepare(
        'SELECT
            COALESCE(SUM(CASE WHEN gt.receiver_id IN (' . $matchPh . ') THEN gt.gift_price * ' . $qtyExpr . ' ELSE 0 END), 0) AS recv_diamonds,
            COALESCE(SUM(CASE WHEN gt.sender_id IN (' . $matchPh . ') THEN gt.gift_price * ' . $qtyExpr . ' ELSE 0 END), 0) AS sent_gold,
            COALESCE(SUM(CASE WHEN gt.receiver_id IN (' . $matchPh . ') THEN 1 ELSE 0 END), 0) AS recv_count,
            COALESCE(SUM(CASE WHEN gt.sender_id IN (' . $matchPh . ') THEN 1 ELSE 0 END), 0) AS sent_count
         FROM gift_transactions gt
         WHERE (gt.sender_id IN (' . $matchPh . ') OR gt.receiver_id IN (' . $matchPh . '))' . $dateWhere
    );
    if ($agg) {
        $aggTypes = $matchTypes . $matchTypes . $matchTypes . $matchTypes . $matchTypes . $matchTypes . $dateTypes;
        $aggParams = array_merge($matchIds, $matchIds, $matchIds, $matchIds, $matchIds, $matchIds, $dateParams);
        $agg->bind_param($aggTypes, ...$aggParams);
        $agg->execute();
        $arow = $agg->get_result()->fetch_assoc() ?: [];
        $agg->close();
        $sumGiftsReceivedDiamonds = (float) ($arow['recv_diamonds'] ?? 0);
        $sumGiftsReceived = $sumGiftsReceivedDiamonds;
        $sumGiftsSentGold = (float) ($arow['sent_gold'] ?? 0);
        $sumGiftsSent = $sumGiftsSentGold;
        $giftsReceivedTotalCount = (int) ($arow['recv_count'] ?? 0);
        $giftsSentTotalCount = (int) ($arow['sent_count'] ?? 0);
        $sumGiftsReceivedGoldBonus = round($sumGiftsReceivedDiamonds * $goldReturnRate, 2);
    }

    $daySql = 'SELECT DATE(gt.created_at) AS d,
                COALESCE(SUM(gt.gift_price * ' . $qtyExpr . '), 0) AS diamonds,
                COUNT(*) AS gift_count
               FROM gift_transactions gt
               WHERE gt.receiver_id IN (' . $matchPh . ')' . $dateWhere . '
               GROUP BY DATE(gt.created_at)
               ORDER BY d DESC
               LIMIT 14';
    $daySt = $conn->prepare($daySql);
    if ($daySt) {
        $dayTypes = $matchTypes . $dateTypes;
        $dayParams = array_merge($matchIds, $dateParams);
        $daySt->bind_param($dayTypes, ...$dayParams);
        $daySt->execute();
        $dres = $daySt->get_result();
        while ($drow = $dres->fetch_assoc()) {
            $dia = (float) $drow['diamonds'];
            $giftsByDay[] = [
                'date' => $drow['d'],
                'gifts' => (int) $drow['gift_count'],
                'diamonds' => $dia,
                'gold_bonus' => round($dia * $goldReturnRate, 2),
            ];
        }
        $daySt->close();
    }

    $listSelect = 'SELECT gt.id, gt.sender_id, gt.receiver_id, gt.gift_id, gt.gift_price, gt.coin_type, gt.room_id, gt.seat_number, gt.created_at'
        . $qtyCol . $nameCol
        . ' FROM gift_transactions gt' . $joinGift;

    $recvSql = $listSelect . ' WHERE gt.receiver_id IN (' . $matchPh . ')' . $dateWhere
        . ' ORDER BY gt.created_at DESC LIMIT ?';
    $recvSt = $conn->prepare($recvSql);
    if ($recvSt) {
        $recvTypes = $matchTypes . $dateTypes . 'i';
        $recvParams = array_merge($matchIds, $dateParams, [$limit]);
        $recvSt->bind_param($recvTypes, ...$recvParams);
        $recvSt->execute();
        $rres = $recvSt->get_result();
        while ($row = $rres->fetch_assoc()) {
            $giftsReceived[] = report_gift_entry($conn, $row, $hasQty, $goldReturnRate, true);
        }
        $recvSt->close();
    }

    $sentSql = $listSelect . ' WHERE gt.sender_id IN (' . $matchPh . ')' . $dateWhere
        . ' ORDER BY gt.created_at DESC LIMIT ?';
    $sentSt = $conn->prepare($sentSql);
    if ($sentSt) {
        $sentTypes = $matchTypes . $dateTypes . 'i';
        $sentParams = array_merge($matchIds, $dateParams, [$limit]);
        $sentSt->bind_param($sentTypes, ...$sentParams);
        $sentSt->execute();
        $sres = $sentSt->get_result();
        while ($row = $sres->fetch_assoc()) {
            $giftsSent[] = report_gift_entry($conn, $row, $hasQty, $goldReturnRate, false);
        }
        $sentSt->close();
    }
}

$goldBonusLog = [];
if (report_table_exists($conn, 'diamond_return_bonuses')) {
    $bsql = 'SELECT id, user_id, diamonds_received, gold_bonus, source, created_at
             FROM diamond_return_bonuses
             WHERE user_id IN (' . $matchPh . ')';
    $btypes = $matchTypes;
    $bparams = $matchIds;
    if ($fromSql !== '') {
        $bsql .= ' AND created_at >= ?';
        $btypes .= 's';
        $bparams[] = $fromSql;
    }
    if ($toSql !== '') {
        $bsql .= ' AND created_at <= ?';
        $btypes .= 's';
        $bparams[] = $toSql;
    }
    $bsql .= ' ORDER BY created_at DESC LIMIT ?';
    $btypes .= 'i';
    $bparams[] = $limit;
    $bst = $conn->prepare($bsql);
    if ($bst) {
        $bst->bind_param($btypes, ...$bparams);
        $bst->execute();
        $bres = $bst->get_result();
        while ($row = $bres->fetch_assoc()) {
            $gb = (float) $row['gold_bonus'];
            $goldBonusLog[] = [
                'id' => (int) $row['id'],
                'diamonds_received' => (float) $row['diamonds_received'],
                'gold_bonus' => $gb,
                'source' => $row['source'],
                'created_at' => $row['created_at'],
            ];
        }
        $bst->close();
    }
    $bsum = $conn->prepare(
        'SELECT COALESCE(SUM(gold_bonus), 0) AS gold_bonus
         FROM diamond_return_bonuses
         WHERE user_id IN (' . $matchPh . ')'
        . ($fromSql !== '' ? ' AND created_at >= ?' : '')
        . ($toSql !== '' ? ' AND created_at <= ?' : '')
    );
    if ($bsum) {
        $bsumTypes = $matchTypes;
        $bsumParams = $matchIds;
        if ($fromSql !== '') {
            $bsumTypes .= 's';
            $bsumParams[] = $fromSql;
        }
        if ($toSql !== '') {
            $bsumTypes .= 's';
            $bsumParams[] = $toSql;
        }
        $bsum->bind_param($bsumTypes, ...$bsumParams);
        $bsum->execute();
        $bsumRow = $bsum->get_result()->fetch_assoc();
        $bsum->close();
        $loggedAll = (float) ($bsumRow['gold_bonus'] ?? 0);
        if ($loggedAll > 0) {
            $sumGiftsReceivedGoldBonus = round($loggedAll, 2);
        }
    }
}

// --- Payment / recharge proofs ---
$recharges = [];
$rechargeApprovedTotal = 0.0;
$rechargePendingTotal = 0.0;
if (report_table_exists($conn, 'payment_proof_submissions')) {
    $psql = 'SELECT id, user_id, submitted_user_id, applicant_email, amount_usdt, txid, screenshot_path, status, admin_note, reviewed_by, reviewed_at, created_at
             FROM payment_proof_submissions
             WHERE (user_id IN (' . $matchPh . ')';
    $ptypes = $matchTypes;
    $pparams = $matchIds;
    // Also match submitted_user_id as string forms of the same IDs
    $subOr = [];
    foreach ($matchIds as $mid) {
        $subOr[] = 'submitted_user_id = ?';
        $ptypes .= 's';
        $pparams[] = (string) $mid;
    }
    if ($subOr) {
        $psql .= ' OR (' . implode(' OR ', $subOr) . ')';
    }
    $psql .= ')';
    if ($fromSql !== '') {
        $psql .= ' AND created_at >= ?';
        $ptypes .= 's';
        $pparams[] = $fromSql;
    }
    if ($toSql !== '') {
        $psql .= ' AND created_at <= ?';
        $ptypes .= 's';
        $pparams[] = $toSql;
    }
    $psql .= ' ORDER BY created_at DESC LIMIT ?';
    $ptypes .= 'i';
    $pparams[] = $limit;
    $pst = $conn->prepare($psql);
    if ($pst) {
        $pst->bind_param($ptypes, ...$pparams);
        $pst->execute();
        $pres = $pst->get_result();
        while ($row = $pres->fetch_assoc()) {
            $amt = (float) $row['amount_usdt'];
            $st = (string) $row['status'];
            if ($st === 'approved') {
                $rechargeApprovedTotal += $amt;
            } elseif ($st === 'pending') {
                $rechargePendingTotal += $amt;
            }
            $recharges[] = [
                'id' => (int) $row['id'],
                'amount_usdt' => $amt,
                'txid' => $row['txid'],
                'status' => $st,
                'applicant_email' => $row['applicant_email'],
                'screenshot_path' => $row['screenshot_path'],
                'admin_note' => $row['admin_note'],
                'reviewed_by' => $row['reviewed_by'] !== null ? (int) $row['reviewed_by'] : null,
                'reviewed_at' => $row['reviewed_at'],
                'created_at' => $row['created_at'],
                'source_label' => 'USDT payment proof (manual recharge)',
            ];
        }
        $pst->close();
    }
}

// --- Admin wallet adjustments ---
$adminAdjustments = [];
if (report_table_exists($conn, 'admin_coin_transactions')) {
    // Schema differs across apps — only select columns that exist
    $actCols = [];
    $acRes = $conn->query('SHOW COLUMNS FROM admin_coin_transactions');
    if ($acRes) {
        while ($c = $acRes->fetch_assoc()) {
            $actCols[$c['Field']] = true;
        }
    }
    $want = ['id', 'admin_id', 'user_id', 'operation', 'gold_coins', 'diamond_coins', 'reason', 'coin_type', 'amount', 'action', 'note', 'created_at'];
    $sel = [];
    foreach ($want as $col) {
        if (!empty($actCols[$col])) {
            $sel[] = $col;
        }
    }
    if ($sel === []) {
        $sel = ['id', 'user_id', 'created_at'];
    }
    $asql = 'SELECT ' . implode(', ', $sel) . ' FROM admin_coin_transactions WHERE user_id IN (' . $matchPh . ')';
    $atypes = $matchTypes;
    $aparams = $matchIds;
    if ($fromSql !== '') {
        $asql .= ' AND created_at >= ?';
        $atypes .= 's';
        $aparams[] = $fromSql;
    }
    if ($toSql !== '') {
        $asql .= ' AND created_at <= ?';
        $atypes .= 's';
        $aparams[] = $toSql;
    }
    $asql .= ' ORDER BY created_at DESC LIMIT ?';
    $atypes .= 'i';
    $aparams[] = $limit;
    $ast = $conn->prepare($asql);
    if ($ast) {
        $ast->bind_param($atypes, ...$aparams);
        $ast->execute();
        $ares = $ast->get_result();
        while ($row = $ares->fetch_assoc()) {
            $adminAdjustments[] = [
                'id' => (int) ($row['id'] ?? 0),
                'admin_id' => (int) ($row['admin_id'] ?? 0),
                'operation' => $row['operation'] ?? ($row['action'] ?? ''),
                'gold_coins' => (float) ($row['gold_coins'] ?? 0),
                'diamond_coins' => (float) ($row['diamond_coins'] ?? 0),
                'amount' => (float) ($row['amount'] ?? 0),
                'coin_type' => $row['coin_type'] ?? null,
                'reason' => $row['reason'] ?? ($row['note'] ?? ''),
                'created_at' => $row['created_at'] ?? null,
                'source_label' => 'Admin wallet ' . ($row['operation'] ?? ($row['action'] ?? 'adjust')),
            ];
        }
        $ast->close();
    }
}

// --- Unified timeline ---
$timeline = [];
foreach ($coinIn as $e) {
    $timeline[] = [
        'at' => $e['created_at'],
        'category' => 'coin_in',
        'result' => 'IN',
        'title' => $e['source_label'],
        'gold' => $e['gold'],
        'diamond' => $e['diamond'],
        'detail' => $e,
    ];
}
foreach ($coinOut as $e) {
    $timeline[] = [
        'at' => $e['created_at'],
        'category' => 'coin_out',
        'result' => 'OUT',
        'title' => $e['source_label'],
        'gold' => $e['gold'],
        'diamond' => $e['diamond'],
        'detail' => $e,
    ];
}
foreach ($luckySpins as $e) {
    $timeline[] = [
        'at' => $e['spin_date'],
        'category' => 'lucky_gift',
        'result' => $e['result'],
        'title' => 'Lucky gift ' . $e['result'] . ' x' . $e['multiplier'] . ' (bet ' . $e['gift_price'] . ', win ' . $e['win_coins'] . ')',
        'gold' => $e['result'] === 'WIN' ? $e['win_coins'] : -$e['gift_price'],
        'diamond' => 0,
        'detail' => $e,
    ];
}
// Gifts are added once below (gift_in / gift_out) with qty + diamond/gold bonus — do not duplicate here.
foreach ($recharges as $e) {
    $timeline[] = [
        'at' => $e['created_at'],
        'category' => 'recharge',
        'result' => strtoupper($e['status']),
        'title' => 'Recharge proof ' . $e['amount_usdt'] . ' USDT — ' . $e['status'],
        'gold' => 0,
        'diamond' => 0,
        'detail' => $e,
    ];
}
foreach ($adminAdjustments as $e) {
    $timeline[] = [
        'at' => $e['created_at'],
        'category' => 'admin_adjust',
        'result' => strtoupper((string) $e['operation']),
        'title' => $e['source_label'] . ' (gold ' . $e['gold_coins'] . ', diamond ' . $e['diamond_coins'] . ')',
        'gold' => $e['gold_coins'],
        'diamond' => $e['diamond_coins'],
        'detail' => $e,
    ];
}

// --- Game win / consume (games_transactions) ---
$gameTx = [];
$gameWinTotal = 0.0;
$gameOutTotal = 0.0;
$gameWinCount = 0;
$gameOutCount = 0;
$gameByGame = [];
if (report_table_exists($conn, 'game_transactions')) {
    $gsql = 'SELECT id, order_id, user_id, game_id, round_id, coins_change, type, new_balance, created_at
             FROM game_transactions WHERE user_id IN (' . $matchPh . ')';
    $gtypes = $matchTypes;
    $gparams = $matchIds;
    if ($fromSql !== '') {
        $gsql .= ' AND created_at >= ?';
        $gtypes .= 's';
        $gparams[] = $fromSql;
    }
    if ($toSql !== '') {
        $gsql .= ' AND created_at <= ?';
        $gtypes .= 's';
        $gparams[] = $toSql;
    }
    $gsql .= ' ORDER BY created_at DESC LIMIT ?';
    $gtypes .= 'i';
    $gparams[] = $limit;
    $gst = $conn->prepare($gsql);
    if ($gst) {
        $gst->bind_param($gtypes, ...$gparams);
        $gst->execute();
        $gres = $gst->get_result();
        while ($row = $gres->fetch_assoc()) {
            $change = (float) $row['coins_change'];
            $type = strtolower(trim((string) $row['type']));
            $isWin = ($type === 'gain' || $type === 'win');
            if ($type === 'consume' || $type === 'bet' || $type === 'loss') {
                $isWin = false;
            } elseif (!$isWin && $change > 0 && $type !== 'consume') {
                $isWin = true;
            }
            $gameId = (string) $row['game_id'];
            if (!isset($gameByGame[$gameId])) {
                $gameByGame[$gameId] = [
                    'game_id' => $gameId,
                    'win_coins' => 0.0,
                    'out_coins' => 0.0,
                    'win_count' => 0,
                    'out_count' => 0,
                ];
            }
            if ($isWin) {
                $gameWinCount++;
                $gameWinTotal += abs($change);
                $gameByGame[$gameId]['win_coins'] += abs($change);
                $gameByGame[$gameId]['win_count']++;
                $result = 'WIN';
                $dir = 'IN';
            } else {
                $gameOutCount++;
                $gameOutTotal += abs($change);
                $gameByGame[$gameId]['out_coins'] += abs($change);
                $gameByGame[$gameId]['out_count']++;
                $result = 'OUT';
                $dir = 'OUT';
            }
            $entry = [
                'id' => (int) $row['id'],
                'provider' => 'sud',
                'order_id' => $row['order_id'],
                'game_id' => $gameId,
                'round_id' => $row['round_id'],
                'coins_change' => $change,
                'coins' => abs($change),
                'type' => $row['type'],
                'result' => $result,
                'direction' => $dir,
                'new_balance' => (float) $row['new_balance'],
                'created_at' => $row['created_at'],
                'source_label' => $isWin
                    ? ('Game WIN +' . abs($change) . ' (game ' . $gameId . ')')
                    : ('Game OUT -' . abs($change) . ' (game ' . $gameId . ')'),
            ];
            $gameTx[] = $entry;
            $timeline[] = [
                'at' => $entry['created_at'],
                'category' => 'game',
                'result' => $result,
                'title' => $entry['source_label'] . ' round ' . $entry['round_id'],
                'gold' => $isWin ? abs($change) : -abs($change),
                'diamond' => 0,
                'detail' => $entry,
            ];
        }
        $gst->close();
    }
}

// HivePlay bets / results / game-issue orphan_refund restores
if (report_table_exists($conn, 'hiveplay_transactions')) {
    $hsql = 'SELECT id, order_id, user_id, game_id, room_id, game_round_id, currency_diff, diff_msg, balance_after, created_at
             FROM hiveplay_transactions WHERE user_id IN (' . $matchPh . ')';
    $htypes = $matchTypes;
    $hparams = $matchIds;
    if ($fromSql !== '') {
        $hsql .= ' AND created_at >= ?';
        $htypes .= 's';
        $hparams[] = $fromSql;
    }
    if ($toSql !== '') {
        $hsql .= ' AND created_at <= ?';
        $htypes .= 's';
        $hparams[] = $toSql;
    }
    $hsql .= ' ORDER BY created_at DESC LIMIT ?';
    $htypes .= 'i';
    $hparams[] = $limit;
    $hst = $conn->prepare($hsql);
    if ($hst) {
        $hst->bind_param($htypes, ...$hparams);
        $hst->execute();
        $hres = $hst->get_result();
        while ($row = $hres->fetch_assoc()) {
            $change = (float) $row['currency_diff'];
            $diffMsg = strtolower(trim((string) ($row['diff_msg'] ?? '')));
            $gameId = (string) ($row['game_id'] ?? '');
            $roundId = (string) (($row['game_round_id'] ?? '') !== ''
                ? $row['game_round_id']
                : ($row['room_id'] ?? ''));
            $isRestore = ($diffMsg === 'orphan_refund' || strpos($diffMsg, 'orphan_refund') !== false);
            $isWin = $isRestore
                || $change > 0
                || strpos($diffMsg, 'result') !== false
                || strpos($diffMsg, 'win') !== false
                || strpos($diffMsg, 'refund') !== false
                || strpos($diffMsg, 'settle') !== false;
            if (!$isRestore && ($diffMsg === 'bet' || $change < 0)) {
                $isWin = false;
            }
            $gKey = $gameId !== '' ? $gameId : 'hiveplay';
            if (!isset($gameByGame[$gKey])) {
                $gameByGame[$gKey] = [
                    'game_id' => $gKey,
                    'win_coins' => 0.0,
                    'out_coins' => 0.0,
                    'win_count' => 0,
                    'out_count' => 0,
                ];
            }
            $abs = abs($change);
            if ($isWin) {
                $gameWinCount++;
                $gameWinTotal += $abs;
                $gameByGame[$gKey]['win_coins'] += $abs;
                $gameByGame[$gKey]['win_count']++;
                $result = $isRestore ? 'RESTORE' : 'WIN';
                $dir = 'IN';
                $typeLabel = $isRestore ? 'orphan_refund' : ($diffMsg !== '' ? $diffMsg : 'credit');
                $sourceLabel = $isRestore
                    ? ('Game RESTORE +' . $abs . ' (HivePlay orphan refund, game ' . $gKey . ')')
                    : ('HivePlay WIN +' . $abs . ' (game ' . $gKey . ')');
            } else {
                $gameOutCount++;
                $gameOutTotal += $abs;
                $gameByGame[$gKey]['out_coins'] += $abs;
                $gameByGame[$gKey]['out_count']++;
                $result = 'OUT';
                $dir = 'OUT';
                $typeLabel = $diffMsg !== '' ? $diffMsg : 'bet';
                $sourceLabel = 'HivePlay OUT -' . $abs . ' (game ' . $gKey . ')';
            }
            $entry = [
                'id' => (int) $row['id'],
                'provider' => 'hiveplay',
                'order_id' => (string) ($row['order_id'] ?? ''),
                'game_id' => $gKey,
                'round_id' => $roundId,
                'coins_change' => $change,
                'coins' => $abs,
                'type' => $typeLabel,
                'result' => $result,
                'direction' => $dir,
                'new_balance' => (float) ($row['balance_after'] ?? 0),
                'created_at' => $row['created_at'],
                'source_label' => $sourceLabel,
            ];
            $gameTx[] = $entry;
            $timeline[] = [
                'at' => $entry['created_at'],
                'category' => 'game',
                'result' => $result,
                'title' => $sourceLabel . ($roundId !== '' ? (' round ' . $roundId) : ''),
                'gold' => $isWin ? $abs : -$abs,
                'diamond' => 0,
                'detail' => $entry,
            ];
        }
        $hst->close();
    }
}

// LeaderCC bets (coin_delta < 0) and wins (coin_delta > 0).
if (report_table_exists($conn, 'leadercc_orders')) {
    $leaderRoundExpr = "'' AS round_id";
    $leaderCols = $conn->query("SHOW COLUMNS FROM leadercc_orders LIKE 'round_id'");
    if ($leaderCols && $leaderCols->num_rows > 0) {
        $leaderRoundExpr = 'round_id';
    }
    $lsql = 'SELECT order_id, user_id, game_id, room_id, ' . $leaderRoundExpr . ', coin_delta, balance_after, order_type, created_at
             FROM leadercc_orders WHERE user_id IN (' . $matchPh . ')';
    $ltypes = $matchTypes;
    $lparams = $matchIds;
    if ($fromSql !== '') {
        $lsql .= ' AND created_at >= ?';
        $ltypes .= 's';
        $lparams[] = $fromSql;
    }
    if ($toSql !== '') {
        $lsql .= ' AND created_at <= ?';
        $ltypes .= 's';
        $lparams[] = $toSql;
    }
    $lsql .= ' ORDER BY created_at DESC LIMIT ?';
    $ltypes .= 'i';
    $lparams[] = $limit;
    $lst = $conn->prepare($lsql);
    if ($lst) {
        $lst->bind_param($ltypes, ...$lparams);
        $lst->execute();
        $lres = $lst->get_result();
        while ($row = $lres->fetch_assoc()) {
            $change = (float) $row['coin_delta'];
            if ($change == 0.0) {
                continue;
            }
            $isWin = $change > 0;
            $gid = trim((string) ($row['game_id'] ?? ''));
            $gameKey = 'LeaderCC ' . ($gid !== '' ? $gid : 'game');
            $roundId = trim((string) ($row['round_id'] ?? ''));
            if ($roundId === '') {
                $roundId = trim((string) ($row['room_id'] ?? ''));
            }
            $abs = abs($change);
            report_push_game(
                $gameTx,
                $timeline,
                $gameByGame,
                $gameWinCount,
                $gameWinTotal,
                $gameOutCount,
                $gameOutTotal,
                $isWin,
                'leadercc',
                $gameKey,
                (string) ($row['order_id'] ?? ''),
                $roundId,
                $abs,
                (string) ($row['order_type'] ?? ($isWin ? 'win' : 'bet')),
                $isWin ? 'WIN' : 'OUT',
                (float) ($row['balance_after'] ?? 0),
                (string) $row['created_at'],
                ($isWin ? 'LeaderCC WIN +' : 'LeaderCC OUT -') . $abs . ' (game ' . $gameKey . ')'
            );
        }
        $lst->close();
    }
}

// WaveGames: type 1 is a bet, type 2 is a win. Amount is always positive.
// round_id is not part of the live table; only select it when the column exists.
if (report_table_exists($conn, 'wavegames_transactions')) {
    $waveRoundExpr = "'' AS round_id";
    $waveCols = $conn->query("SHOW COLUMNS FROM wavegames_transactions LIKE 'round_id'");
    if ($waveCols && $waveCols->num_rows > 0) {
        $waveRoundExpr = 'round_id';
    }
    $wsql = 'SELECT transaction_id, user_id, type, amount, balance_after, game_name, ' . $waveRoundExpr . ', created_at
             FROM wavegames_transactions WHERE user_id IN (' . $matchPh . ')';
    $wtypes = $matchTypes;
    $wparams = $matchIds;
    if ($fromSql !== '') {
        $wsql .= ' AND created_at >= ?';
        $wtypes .= 's';
        $wparams[] = $fromSql;
    }
    if ($toSql !== '') {
        $wsql .= ' AND created_at <= ?';
        $wtypes .= 's';
        $wparams[] = $toSql;
    }
    $wsql .= ' ORDER BY created_at DESC LIMIT ?';
    $wtypes .= 'i';
    $wparams[] = $limit;
    $wst = $conn->prepare($wsql);
    if ($wst) {
        $wst->bind_param($wtypes, ...$wparams);
        $wst->execute();
        $wres = $wst->get_result();
        while ($row = $wres->fetch_assoc()) {
            $amount = abs((float) $row['amount']);
            if ($amount <= 0) {
                continue;
            }
            $isWin = ((int) $row['type'] === 2);
            $gname = trim((string) ($row['game_name'] ?? ''));
            $gameKey = 'WaveGames ' . ($gname !== '' ? $gname : 'game');
            report_push_game(
                $gameTx,
                $timeline,
                $gameByGame,
                $gameWinCount,
                $gameWinTotal,
                $gameOutCount,
                $gameOutTotal,
                $isWin,
                'wavegames',
                $gameKey,
                (string) ($row['transaction_id'] ?? ''),
                (string) ($row['round_id'] ?? ''),
                $amount,
                $isWin ? 'win' : 'bet',
                $isWin ? 'WIN' : 'OUT',
                (float) ($row['balance_after'] ?? 0),
                (string) $row['created_at'],
                ($isWin ? 'WaveGames WIN +' : 'WaveGames OUT -') . $amount . ' (' . $gameKey . ')'
            );
        }
        $wst->close();
    }
}

// Fahswe stores one settlement: stake left the wallet, payout came back.
// Minor units are 100 per gold coin.
if (report_table_exists($conn, 'fahswe_settlements')) {
    $fsql = 'SELECT settlement_id, user_id, game_slug, room_id, stake_minor, payout_minor, net_minor, balance_minor_after, created_at
             FROM fahswe_settlements WHERE user_id IN (' . $matchPh . ')';
    $ftypes = $matchTypes;
    $fparams = $matchIds;
    if ($fromSql !== '') {
        $fsql .= ' AND created_at >= ?';
        $ftypes .= 's';
        $fparams[] = $fromSql;
    }
    if ($toSql !== '') {
        $fsql .= ' AND created_at <= ?';
        $ftypes .= 's';
        $fparams[] = $toSql;
    }
    $fsql .= ' ORDER BY created_at DESC LIMIT ?';
    $ftypes .= 'i';
    $fparams[] = $limit;
    $fst = $conn->prepare($fsql);
    if ($fst) {
        $fst->bind_param($ftypes, ...$fparams);
        $fst->execute();
        $fres = $fst->get_result();
        while ($row = $fres->fetch_assoc()) {
            $slug = trim((string) ($row['game_slug'] ?? ''));
            $gameKey = 'Fahswe ' . ($slug !== '' ? $slug : 'game');
            $roundId = trim((string) ($row['room_id'] ?? ''));
            $when = (string) $row['created_at'];
            $balance = round(((float) $row['balance_minor_after']) / 100, 2);
            $stake = round(((float) $row['stake_minor']) / 100, 2);
            $payout = round(((float) $row['payout_minor']) / 100, 2);
            $orderId = (string) ($row['settlement_id'] ?? '');
            if ($stake > 0) {
                report_push_game(
                    $gameTx,
                    $timeline,
                    $gameByGame,
                    $gameWinCount,
                    $gameWinTotal,
                    $gameOutCount,
                    $gameOutTotal,
                    false,
                    'fahswe',
                    $gameKey,
                    $orderId,
                    $roundId,
                    $stake,
                    'bet',
                    'OUT',
                    $balance,
                    $when,
                    'Fahswe OUT -' . $stake . ' (' . $gameKey . ')'
                );
            }
            if ($payout > 0) {
                report_push_game(
                    $gameTx,
                    $timeline,
                    $gameByGame,
                    $gameWinCount,
                    $gameWinTotal,
                    $gameOutCount,
                    $gameOutTotal,
                    true,
                    'fahswe',
                    $gameKey,
                    $orderId,
                    $roundId,
                    $payout,
                    ((float) $row['net_minor'] > 0) ? 'win' : 'return',
                    'WIN',
                    $balance,
                    $when,
                    'Fahswe WIN +' . $payout . ' (' . $gameKey . ')'
                );
            }
        }
        $fst->close();
    }
}

usort($gameTx, static function ($a, $b) {
    return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
});
if (count($gameTx) > $limit) {
    $gameTx = array_slice($gameTx, 0, $limit);
}

$gameByGameList = array_values($gameByGame);
foreach ($gameByGameList as &$gbg) {
    $gbg['win_coins'] = round($gbg['win_coins'], 2);
    $gbg['out_coins'] = round($gbg['out_coins'], 2);
    $gbg['net_coins'] = round($gbg['win_coins'] - $gbg['out_coins'], 2);
}
unset($gbg);

foreach ($giftsReceived as $e) {
    $timeline[] = [
        'at' => $e['created_at'],
        'category' => 'gift_in',
        'result' => 'IN',
        'title' => 'Gift from #' . (int) ($e['sender']['unique_user_id'] ?? $e['sender']['user_id'])
            . ' — ' . ($e['gift_name'] ?: ('gift #' . $e['gift_id']))
            . ' ×' . (int) $e['quantity'],
        'gold' => (float) $e['gold_bonus'],
        'diamond' => (float) $e['diamonds_received'],
        'detail' => $e,
    ];
}
foreach ($giftsSent as $e) {
    $timeline[] = [
        'at' => $e['created_at'],
        'category' => 'gift_out',
        'result' => 'OUT',
        'title' => 'Gift to #' . (int) ($e['receiver']['unique_user_id'] ?? $e['receiver']['user_id'])
            . ' — ' . ($e['gift_name'] ?: ('gift #' . $e['gift_id']))
            . ' ×' . (int) $e['quantity'],
        'gold' => -1 * (float) $e['gold_spent'],
        'diamond' => 0,
        'detail' => $e,
    ];
}

usort($timeline, static function ($a, $b) {
    return strcmp((string) $b['at'], (string) $a['at']);
});
if (count($timeline) > $limit) {
    $timeline = array_slice($timeline, 0, $limit);
}

report_json(200, [
    'status' => 'success',
    'message' => 'User coin report',
    'data' => [
        'user' => [
            'id' => (int) $user['id'],
            'name' => $user['name'] ?? null,
            'username' => $user['username'] ?? null,
            'email' => $user['email'] ?? null,
            'phone' => $user['phone'] ?? null,
            'country' => $user['country'] ?? null,
            'is_merchant' => (int) ($user['merchant'] ?? 0),
            'is_banned' => (int) ($user['is_banned'] ?? 0),
            'host' => (int) ($user['host'] ?? 0),
            'vip_level' => (int) ($user['vip_level'] ?? 0),
            'unique_user_id' => $user['unique_user_id'] ?? null,
        ],
        'balance' => [
            'gold_coins' => $gold,
            'diamond_coins' => $diamond,
        ],
        'summary' => [
            'coin_in_gold' => round($sumInGold, 2),
            'coin_out_gold' => round($sumOutGold, 2),
            'coin_in_diamond' => round($sumInDiamond, 2),
            'coin_out_diamond' => round($sumOutDiamond, 2),
            'lucky_win_count' => $luckyWinCount,
            'lucky_loss_count' => $luckyLossCount,
            'lucky_win_coins' => round($luckyWinTotal, 2),
            'lucky_loss_coins' => round($luckyLossTotal, 2),
            'game_win_count' => $gameWinCount,
            'game_out_count' => $gameOutCount,
            'game_win_coins' => round($gameWinTotal, 2),
            'game_out_coins' => round($gameOutTotal, 2),
            'game_net_coins' => round($gameWinTotal - $gameOutTotal, 2),
            'gifts_sent_total' => round($sumGiftsSent, 2),
            'gifts_received_total' => round($sumGiftsReceived, 2),
            'gifts_received_diamonds' => round($sumGiftsReceivedDiamonds, 2),
            'gifts_received_gold_bonus' => round($sumGiftsReceivedGoldBonus, 2),
            'gifts_sent_gold' => round($sumGiftsSentGold, 2),
            'gifts_received_count' => $giftsReceivedTotalCount,
            'gifts_sent_count' => $giftsSentTotalCount,
            'gifts_received_shown' => count($giftsReceived),
            'gifts_sent_shown' => count($giftsSent),
            'recharge_approved_usdt' => round($rechargeApprovedTotal, 4),
            'recharge_pending_usdt' => round($rechargePendingTotal, 4),
            'merchant_transfer_count' => count($merchantTransfers),
            'admin_adjust_count' => count($adminAdjustments),
        ],
        'filters' => [
            'from_date' => $fromDate ?: null,
            'to_date' => $toDate ?: null,
            'limit' => $limit,
        ],
        'coin_in' => $coinIn,
        'coin_out' => $coinOut,
        'merchant_transfers' => $merchantTransfers,
        'lucky_gift_spins' => $luckySpins,
        'game_transactions' => $gameTx,
        'game_by_game' => $gameByGameList,
        'gifts_sent' => $giftsSent,
        'gifts_received' => $giftsReceived,
        'gifts_by_day' => $giftsByDay,
        'gift_gold_bonus_log' => $goldBonusLog,
        'recharges' => $recharges,
        'admin_adjustments' => $adminAdjustments,
        'timeline' => $timeline,
    ],
]);
