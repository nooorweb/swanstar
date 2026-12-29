<?php
/**
 * Top Rechargers — Printable / Save-as-PDF View.
 * Swan Star Admin Dashboard.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (ob_get_length()) {
    ob_end_clean();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    header('Location: ../../../login/');
    exit;
}

$country = trim((string) ($_GET['country'] ?? ''));
$period = trim((string) ($_GET['period'] ?? '30days'));
if ($period === '') {
    $period = '30days';
}
$limit = max(1, min(200, (int) ($_GET['limit'] ?? 50)));

$where = ["ct.transaction_type IN ('merchant_to_user', 'play_store_purchase', 'recharge')", "ct.gold_coins_sent > 0"];
$types = '';
$params = [];

if ($country !== '' && strcasecmp($country, 'all') !== 0 && strcasecmp($country, 'global') !== 0) {
    $where[] = "u.country = ?";
    $types .= 's';
    $params[] = $country;
}

if ($period === '30days' || $period === '1month') {
    $where[] = "ct.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
} elseif ($period === 'month') {
    $where[] = "ct.created_at >= DATE_FORMAT(NOW(), '%Y-%m-01 00:00:00')";
} elseif ($period === 'today') {
    $where[] = "ct.created_at >= DATE_FORMAT(NOW(), '%Y-%m-%d 00:00:00')";
}

$sql = "
    SELECT 
        ct.receiver_id AS user_id,
        COALESCE(u.unique_user_id, ct.receiver_id) AS unique_user_id,
        COALESCE(u.name, 'User') AS name,
        COALESCE(u.username, '') AS username,
        COALESCE(NULLIF(TRIM(u.country), ''), 'Unknown') AS country,
        COALESCE(u.profile_url, '') AS profile_url,
        COALESCE(u.wealth_level, 1) AS wealth_level,
        COALESCE(u.vip_level, 0) AS vip_level,
        COALESCE(u.svip_level, 0) AS svip_level,
        SUM(ct.gold_coins_sent) AS total_coins,
        COUNT(*) AS tx_count
    FROM coin_transactions ct
    LEFT JOIN users u ON u.id = ct.receiver_id
    WHERE " . implode(' AND ', $where) . "
    GROUP BY ct.receiver_id, u.unique_user_id, u.name, u.username, u.country, u.profile_url, u.wealth_level, u.vip_level, u.svip_level
    ORDER BY total_coins DESC
    LIMIT ?
";

$types .= 'i';
$params[] = $limit;

$stmt = $conn->prepare($sql);
$records = [];
$totalRechargeCoins = 0.0;

if ($stmt) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    $rank = 1;
    foreach ($rows as $r) {
        $coins = (float) $r['total_coins'];
        $totalRechargeCoins += $coins;
        
        $dpUrl = trim((string) ($r['profile_url'] ?? ''));
        if ($dpUrl === '' || $dpUrl === 'logo.png' || $dpUrl === '/logo.png') {
            $webDp = '/logo.png';
        } elseif (str_starts_with($dpUrl, 'http://') || str_starts_with($dpUrl, 'https://')) {
            $webDp = $dpUrl;
        } else {
            $webDp = '/' . ltrim($dpUrl, '/');
        }
        
        $records[] = [
            'rank' => $rank,
            'user_id' => (int) $r['user_id'],
            'unique_user_id' => (string) $r['unique_user_id'],
            'name' => (string) $r['name'],
            'country' => (string) $r['country'],
            'dp_url' => $webDp,
            'wealth_level' => (int) $r['wealth_level'],
            'total_coins' => $coins,
            'total_usd' => round($coins / 1000000, 2),
            'tx_count' => (int) $r['tx_count'],
        ];
        $rank++;
    }
}

$regionLabel = ($country === '' || strcasecmp($country, 'all') === 0 || strcasecmp($country, 'global') === 0)
    ? 'Global (All Countries)'
    : htmlspecialchars($country);

$periodLabel = match ($period) {
    '30days', '1month' => 'Last 30 Days (1 Month)',
    'month' => 'This Calendar Month',
    'today' => 'Today',
    default => 'All Time',
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Swan Star - <?php echo htmlspecialchars($regionLabel); ?> Top Rechargers Report</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 12mm 15mm 12mm;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        body {
            font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
            color: #1e293b;
            background: #fff;
            margin: 0;
            padding: 0;
            font-size: 11px;
            line-height: 1.4;
        }
        .print-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #0f172a;
            color: #fff;
            padding: 10px 18px;
            font-size: 13px;
            position: sticky;
            top: 0;
            z-index: 9999;
        }
        .print-actions button {
            border: none;
            padding: 7px 16px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 12px;
            cursor: pointer;
        }
        .btn-print {
            background: #16898c;
            color: #fff;
        }
        .btn-print:hover {
            background: #11686a;
        }
        .btn-close {
            background: #475569;
            color: #fff;
            margin-left: 8px;
        }
        .doc-container {
            padding: 18px 24px;
            max-width: 1050px;
            margin: 0 auto;
        }
        .header {
            border-bottom: 2px solid #16898c;
            padding-bottom: 12px;
            margin-bottom: 16px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
        }
        .title-area h1 {
            margin: 0 0 4px 0;
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
        }
        .title-area p {
            margin: 0;
            font-size: 12px;
            color: #64748b;
        }
        .meta-info {
            text-align: right;
            font-size: 11px;
            color: #64748b;
        }
        .summary-bar {
            display: flex;
            gap: 12px;
            margin-bottom: 16px;
        }
        .stat-card {
            flex: 1;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 8px 12px;
        }
        .stat-card .lbl {
            font-size: 10px;
            color: #64748b;
            text-transform: uppercase;
            font-weight: 600;
        }
        .stat-card .val {
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
            margin-top: 2px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        th, td {
            padding: 7px 8px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        th {
            background: #f1f5f9;
            color: #475569;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            border-top: 1px solid #cbd5e1;
            border-bottom: 1px solid #cbd5e1;
        }
        tr:nth-child(even) td {
            background: #fdfdfd;
        }
        tr {
            page-break-inside: avoid;
        }
        .rank-badge {
            display: inline-block;
            width: 24px;
            height: 24px;
            line-height: 24px;
            text-align: center;
            border-radius: 50%;
            font-weight: 700;
            font-size: 11px;
        }
        .rank-1 { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
        .rank-2 { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .rank-3 { background: #ffedd5; color: #c2410c; border: 1px solid #fed7aa; }
        .rank-other { color: #64748b; }
        .dp-thumb {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid #cbd5e1;
            display: block;
        }
        .user-cell {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .user-names .uname {
            font-weight: 600;
            color: #0f172a;
            font-size: 11px;
        }
        .user-names .uid {
            font-size: 10px;
            color: #64748b;
        }
        .coins-val {
            font-weight: 700;
            color: #0f172a;
        }
        .usd-val {
            color: #166534;
            font-weight: 600;
        }
        .country-pill {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 4px;
            background: #e2e8f0;
            color: #334155;
            font-size: 10px;
            font-weight: 600;
        }
        .footer {
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            font-size: 10px;
            color: #94a3b8;
            display: flex;
            justify-content: space-between;
        }
        @media print {
            .print-actions { display: none !important; }
            .doc-container { padding: 0 !important; }
            body { font-size: 10px; }
            .stat-card .val { font-size: 13px; }
        }
    </style>
</head>
<body>

<div class="print-actions">
    <div>
        <strong>Swan Star Recharger Report:</strong> <?php echo htmlspecialchars($regionLabel); ?> (<?php echo count($records); ?> users)
    </div>
    <div>
        <button class="btn-print" onclick="window.print()">🖨️ Print / Save as PDF</button>
        <button class="btn-close" onclick="window.close()">Close</button>
    </div>
</div>

<div class="doc-container">
    <div class="header">
        <div class="title-area">
            <h1>⭐ Swan Star Top Rechargers</h1>
            <p>Region: <strong><?php echo htmlspecialchars($regionLabel); ?></strong> | Period: <strong><?php echo htmlspecialchars($periodLabel); ?></strong></p>
        </div>
        <div class="meta-info">
            <div><strong>Generated:</strong> <?php echo date('Y-m-d H:i:s'); ?> UTC</div>
            <div><strong>Currency Rate:</strong> 1,000,000 coins = $1.00 USD</div>
        </div>
    </div>

    <div class="summary-bar">
        <div class="stat-card">
            <div class="lbl">Recharge Users Listed</div>
            <div class="val"><?php echo count($records); ?></div>
        </div>
        <div class="stat-card">
            <div class="lbl">Total Recharged (Coins)</div>
            <div class="val"><?php echo number_format($totalRechargeCoins, 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="lbl">Total Recharged (USD)</div>
            <div class="val" style="color:#166534;">$<?php echo number_format($totalRechargeCoins / 1000000, 2); ?></div>
        </div>
        <div class="stat-card">
            <div class="lbl">Top Recharger</div>
            <div class="val" style="color:#b45309;"><?php echo !empty($records) ? htmlspecialchars($records[0]['name']) : 'N/A'; ?></div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 40px; text-align: center;">Rank</th>
                <th style="width: 45px; text-align: center;">DP</th>
                <th>User Details</th>
                <th>Country</th>
                <th style="text-align: right;">Total Recharged (Coins)</th>
                <th style="text-align: right;">USD Value</th>
                <th style="width: 70px; text-align: center;">Transfers</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($records)): ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 25px; color: #64748b;">
                        No rechargers found for this criteria.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($records as $r): ?>
                    <?php
                        $rankClass = match ($r['rank']) {
                            1 => 'rank-1',
                            2 => 'rank-2',
                            3 => 'rank-3',
                            default => 'rank-other',
                        };
                    ?>
                    <tr>
                        <td style="text-align: center;">
                            <span class="rank-badge <?php echo $rankClass; ?>">
                                <?php echo $r['rank']; ?>
                            </span>
                        </td>
                        <td style="text-align: center;">
                            <img src="<?php echo htmlspecialchars($r['dp_url']); ?>" 
                                 class="dp-thumb" 
                                 alt="DP"
                                 onerror="this.src='/logo.png'">
                        </td>
                        <td>
                            <div class="user-names">
                                <div class="uname"><?php echo htmlspecialchars($r['name']); ?></div>
                                <div class="uid">
                                    Unique ID: <strong><?php echo htmlspecialchars($r['unique_user_id']); ?></strong> 
                                    (ID: <?php echo $r['user_id']; ?>)
                                    <?php if ($r['wealth_level'] > 1): ?>
                                        | Lv <?php echo $r['wealth_level']; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="country-pill"><?php echo htmlspecialchars($r['country']); ?></span>
                        </td>
                        <td style="text-align: right;" class="coins-val">
                            <?php echo number_format($r['total_coins'], 0); ?>
                        </td>
                        <td style="text-align: right;" class="usd-val">
                            $<?php echo number_format($r['total_usd'], 2); ?>
                        </td>
                        <td style="text-align: center; color: #64748b;">
                            <?php echo $r['tx_count']; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="footer">
        <div>Swan Star Official Admin Portal &bull; Confidential Financial Data</div>
        <div>Page 1 of 1</div>
    </div>
</div>

<?php if (isset($_GET['autoprint']) && $_GET['autoprint'] === '1'): ?>
<script>
    window.addEventListener('DOMContentLoaded', () => {
        setTimeout(() => { window.print(); }, 400);
    });
</script>
<?php endif; ?>

</body>
</html>
