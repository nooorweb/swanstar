<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$conn->query("
    CREATE TABLE IF NOT EXISTS daily_signin_state (
        user_id INT NOT NULL PRIMARY KEY,
        current_day TINYINT NOT NULL DEFAULT 0,
        last_claim_date DATE NULL,
        total_claims INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_daily_signin_state_user_admin
            FOREIGN KEY (user_id) REFERENCES users(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$conn->query("
    CREATE TABLE IF NOT EXISTS daily_signin_history (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        claim_date DATE NOT NULL,
        reward_day TINYINT NOT NULL,
        reward_coins DECIMAL(15,2) NOT NULL,
        created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_daily_signin_user_date (user_id, claim_date),
        INDEX idx_daily_signin_user (user_id),
        CONSTRAINT fk_daily_signin_history_user_admin
            FOREIGN KEY (user_id) REFERENCES users(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$today = date('Y-m-d');
$fromDate = trim((string) ($_GET['from_date'] ?? date('Y-m-d', strtotime('-6 days'))));
$toDate = trim((string) ($_GET['to_date'] ?? $today));
$userFilter = trim((string) ($_GET['user_id'] ?? ''));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $fromDate = date('Y-m-d', strtotime('-6 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $toDate = $today;
}

$where = ['h.claim_date BETWEEN ? AND ?'];
$types = 'ss';
$params = [$fromDate, $toDate];

if ($userFilter !== '' && ctype_digit($userFilter)) {
    $where[] = 'h.user_id = ?';
    $types .= 'i';
    $params[] = (int) $userFilter;
}

$whereSql = implode(' AND ', $where);

function bind_stmt_params(mysqli_stmt $stmt, string $types, array &$params): void
{
    if ($types === '') {
        return;
    }
    $refs = [];
    $refs[] = $types;
    foreach ($params as $key => &$value) {
        $refs[] = &$value;
    }
    call_user_func_array([$stmt, 'bind_param'], $refs);
}

$summary = [
    'total_claims' => 0,
    'unique_users' => 0,
    'total_coins' => 0,
    'today_claims' => 0,
];

$summarySql = "
    SELECT
        COUNT(*) AS total_claims,
        COUNT(DISTINCT h.user_id) AS unique_users,
        COALESCE(SUM(h.reward_coins), 0) AS total_coins,
        SUM(CASE WHEN h.claim_date = CURDATE() THEN 1 ELSE 0 END) AS today_claims
    FROM daily_signin_history h
    WHERE $whereSql
";
$summaryStmt = $conn->prepare($summarySql);
if ($summaryStmt) {
    bind_stmt_params($summaryStmt, $types, $params);
    $summaryStmt->execute();
    $summary = array_merge($summary, $summaryStmt->get_result()->fetch_assoc() ?: []);
    $summaryStmt->close();
}

$dayStats = [];
$dayStatsSql = "
    SELECT h.reward_day, COUNT(*) AS claims, COALESCE(SUM(h.reward_coins), 0) AS coins
    FROM daily_signin_history h
    WHERE $whereSql
    GROUP BY h.reward_day
    ORDER BY h.reward_day ASC
";
$dayStmt = $conn->prepare($dayStatsSql);
if ($dayStmt) {
    bind_stmt_params($dayStmt, $types, $params);
    $dayStmt->execute();
    $result = $dayStmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $dayStats[(int) $row['reward_day']] = $row;
    }
    $dayStmt->close();
}

$rows = [];
$rowsSql = "
    SELECT
        h.id,
        h.user_id,
        h.claim_date,
        h.reward_day,
        h.reward_coins,
        h.created_at,
        u.name,
        u.username,
        u.email,
        u.unique_user_id,
        COALESCE(uc.gold_coins, u.gold_coins, 0) AS current_gold_coins
    FROM daily_signin_history h
    LEFT JOIN users u ON u.id = h.user_id
    LEFT JOIN user_coins uc ON uc.user_id = h.user_id
    WHERE $whereSql
    ORDER BY h.claim_date DESC, h.created_at DESC
    LIMIT 500
";
$rowsStmt = $conn->prepare($rowsSql);
if ($rowsStmt) {
    bind_stmt_params($rowsStmt, $types, $params);
    $rowsStmt->execute();
    $result = $rowsStmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $rowsStmt->close();
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Reward - Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-100">
    <div class="container-fluid px-4 py-4">
        <div class="bg-white rounded-lg shadow-lg p-6 mb-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-6">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">Daily Reward</h1>
                    <p class="text-gray-600">View users who claimed daily sign-in rewards day by day.</p>
                </div>
                <a href="daily_reward.php" class="inline-flex items-center justify-center bg-gray-700 hover:bg-gray-800 text-white px-4 py-2 rounded-lg">
                    <i class="fas fa-sync-alt mr-2"></i> Reset Filters
                </a>
            </div>

            <form method="get" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                    <input type="date" name="from_date" value="<?= e($fromDate) ?>" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                    <input type="date" name="to_date" value="<?= e($toDate) ?>" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">User ID</label>
                    <input type="number" name="user_id" value="<?= e($userFilter) ?>" placeholder="Optional" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg">
                        <i class="fas fa-search mr-2"></i> Search
                    </button>
                </div>
            </form>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
            <div class="bg-white rounded-lg shadow p-5 border-l-4 border-blue-500">
                <p class="text-sm text-gray-500 font-semibold">TOTAL CLAIMS</p>
                <p class="text-3xl font-bold text-gray-800"><?= number_format((int) $summary['total_claims']) ?></p>
            </div>
            <div class="bg-white rounded-lg shadow p-5 border-l-4 border-green-500">
                <p class="text-sm text-gray-500 font-semibold">UNIQUE USERS</p>
                <p class="text-3xl font-bold text-gray-800"><?= number_format((int) $summary['unique_users']) ?></p>
            </div>
            <div class="bg-white rounded-lg shadow p-5 border-l-4 border-yellow-500">
                <p class="text-sm text-gray-500 font-semibold">TOTAL COINS GIVEN</p>
                <p class="text-3xl font-bold text-gray-800"><?= number_format((float) $summary['total_coins'], 0) ?></p>
            </div>
            <div class="bg-white rounded-lg shadow p-5 border-l-4 border-purple-500">
                <p class="text-sm text-gray-500 font-semibold">TODAY CLAIMS</p>
                <p class="text-3xl font-bold text-gray-800"><?= number_format((int) $summary['today_claims']) ?></p>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-lg p-6 mb-6">
            <h2 class="text-xl font-bold text-gray-800 mb-4">Day Wise Summary</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3">
                <?php for ($day = 1; $day <= 7; $day++): ?>
                    <?php
                    $claims = (int) ($dayStats[$day]['claims'] ?? 0);
                    $coins = (float) ($dayStats[$day]['coins'] ?? 0);
                    ?>
                    <div class="rounded-lg border border-yellow-200 bg-yellow-50 p-4">
                        <p class="text-xs font-bold text-yellow-700 uppercase">Day <?= $day ?></p>
                        <p class="text-lg font-bold text-gray-800"><?= number_format($claims) ?> claims</p>
                        <p class="text-sm text-gray-600"><?= number_format($coins, 0) ?> coins</p>
                    </div>
                <?php endfor; ?>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-lg p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-xl font-bold text-gray-800">Reward Claim History</h2>
                <p class="text-sm text-gray-500">Showing latest 500 records</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Claim ID</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Claim Date</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">User</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Unique ID</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Reward Day</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Coins Given</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Current Gold</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Claimed At</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="8" class="px-4 py-8 text-center text-gray-500">No daily reward claims found for this filter.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($rows as $row): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-sm font-semibold text-gray-700">#<?= e($row['id']) ?></td>
                                <td class="px-4 py-3 text-sm text-gray-700"><?= e($row['claim_date']) ?></td>
                                <td class="px-4 py-3 text-sm text-gray-700">
                                    <div class="font-semibold"><?= e($row['name'] ?: $row['username'] ?: 'User') ?></div>
                                    <div class="text-xs text-gray-500">ID: <?= e($row['user_id']) ?><?= $row['email'] ? ' | ' . e($row['email']) : '' ?></div>
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-700"><?= e($row['unique_user_id'] ?: '-') ?></td>
                                <td class="px-4 py-3 text-sm">
                                    <span class="inline-flex px-3 py-1 rounded-full bg-yellow-100 text-yellow-800 font-bold">
                                        Day <?= e($row['reward_day']) ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-sm font-bold text-green-700"><?= number_format((float) $row['reward_coins'], 0) ?></td>
                                <td class="px-4 py-3 text-sm text-gray-700"><?= number_format((float) $row['current_gold_coins'], 0) ?></td>
                                <td class="px-4 py-3 text-sm text-gray-700"><?= e($row['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
