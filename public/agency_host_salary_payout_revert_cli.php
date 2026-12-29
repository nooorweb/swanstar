<?php
/**
 * CLI: Revert live Agency Agent-$ salary payouts (wrong diamond rate).
 *
 * Undoes for each live payout row:
 * 1) Deduct diamonds_credited from owner wallet (floor at 0)
 * 2) Restore Agent $ (salary_agent_zeroed = 0)
 * 3) Delete payout audit row (so correct re-pay can run)
 *
 * Usage:
 *   php agency_salary_payout_revert_cli.php --dry-run
 *   php agency_salary_payout_revert_cli.php --live
 *   php agency_salary_payout_revert_cli.php --live --period=2026-09
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

@set_time_limit(0);
ini_set('memory_limit', '512M');

$opts = getopt('', ['dry-run', 'live', 'period::', 'help']);
if (isset($opts['help'])) {
    echo "Usage: php agency_salary_payout_revert_cli.php [--dry-run|--live] [--period=YYYY-MM]\n";
    exit(0);
}
$live = isset($opts['live']);
$dryRun = !$live || isset($opts['dry-run']);
if ($live && isset($opts['dry-run'])) {
    $dryRun = true;
    $live = false;
}
$periodYm = isset($opts['period']) ? trim((string) $opts['period']) : '2026-09';

require __DIR__ . '/config.php';
require_once __DIR__ . '/agency_salary_helper.php';

agency_salary_ensure_schema($conn);

echo "=== REVERT Agency Agent-$ Payouts ===\n";
echo "mode=" . ($dryRun ? 'DRY-RUN' : 'LIVE') . " period={$periodYm}\n";
echo "Will: deduct credited diamonds, restore Agent \$, delete payout rows\n\n";

$st = $conn->prepare('
    SELECT id, agency_id, owner_user_id, host_salary_usd AS agent_salary_usd, diamonds_credited, period_diamonds AS this_month_diamonds, created_at
    FROM agency_host_salary_payouts
    WHERE dry_run = 0 AND period_ym = ?
    ORDER BY id ASC
');
if (!$st) {
    fwrite(STDERR, "prepare failed: {$conn->error}\n");
    exit(1);
}
$st->bind_param('s', $periodYm);
$st->execute();
$res = $st->get_result();
$rows = [];
$sumUsd = 0.0;
$sumDiamonds = 0.0;
while ($row = $res->fetch_assoc()) {
    $rows[] = $row;
    $sumUsd += (float) $row['agent_salary_usd'];
    $sumDiamonds += (float) $row['diamonds_credited'];
}
$st->close();

echo "to_revert=" . count($rows) . "\n";
echo "total_agent_usd=" . number_format($sumUsd, 2) . "\n";
echo "total_diamonds_to_deduct=" . number_format($sumDiamonds, 2) . "\n\n";

$show = min(10, count($rows));
for ($i = 0; $i < $show; $i++) {
    $r = $rows[$i];
    echo sprintf(
        "payout#%d agency#%d owner#%d \$%s diamonds=%s\n",
        (int) $r['id'],
        (int) $r['agency_id'],
        (int) $r['owner_user_id'],
        number_format((float) $r['agent_salary_usd'], 2),
        number_format((float) $r['diamonds_credited'], 2)
    );
}
if (count($rows) > $show) {
    echo '... +' . (count($rows) - $show) . " more\n";
}

if ($dryRun) {
    echo "\nDRY-RUN complete. Re-run with --live to apply revert.\n";
    exit(0);
}

if ($rows === []) {
    echo "Nothing to revert.\n";
    exit(0);
}

echo "\n=== LIVE REVERT START ===\n";
$ok = 0;
$fail = 0;
$errors = [];

// Backup audit table before deleting
@$conn->query("CREATE TABLE IF NOT EXISTS agency_host_salary_payouts_backup_2026_09_H2 AS SELECT * FROM agency_host_salary_payouts WHERE period_ym = '2026-09-H2'");

$negativeBalances = [];

foreach ($rows as $r) {
    $payoutId = (int) $r['id'];
    $aid = (int) $r['agency_id'];
    $ownerId = (int) $r['owner_user_id'];
    $diamonds = (float) $r['diamonds_credited'];

    $conn->begin_transaction();
    try {
        // Still exists?
        $chk = $conn->prepare('SELECT id FROM agency_host_salary_payouts WHERE id=? AND dry_run=0 LIMIT 1 FOR UPDATE');
        if (!$chk) {
            throw new RuntimeException('lock payout failed');
        }
        $chk->bind_param('i', $payoutId);
        $chk->execute();
        if (!$chk->get_result()->fetch_assoc()) {
            $chk->close();
            $conn->rollback();
            continue;
        }
        $chk->close();

        // Deduct diamonds (allows negative balance if already withdrawn)
        $ensure = $conn->prepare('INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)');
        if ($ensure) {
            $ensure->bind_param('i', $ownerId);
            $ensure->execute();
            $ensure->close();
        }
        $up = $conn->prepare('
            UPDATE user_coins
            SET diamond_coins = diamond_coins - ?, updated_at = NOW()
            WHERE user_id = ?
        ');
        if (!$up) {
            throw new RuntimeException('deduct prepare failed: ' . $conn->error);
        }
        $up->bind_param('di', $diamonds, $ownerId);
        if (!$up->execute()) {
            throw new RuntimeException('deduct update failed');
        }
        $up->close();

        // Keep users.diamond_coins synchronized with user_coins.diamond_coins
        $conn->query('
            UPDATE users u
            JOIN user_coins uc ON u.id = uc.user_id
            SET u.diamond_coins = uc.diamond_coins, u.updated_at = NOW()
            WHERE u.id = ' . intval($ownerId)
        );

        // Check new balance
        $balRes = $conn->query('SELECT diamond_coins FROM user_coins WHERE user_id = ' . intval($ownerId));
        $newBal = $balRes ? (float) $balRes->fetch_row()[0] : 0.0;
        if ($newBal < -0.01) {
            $negativeBalances[] = [
                'agency_id' => $aid,
                'owner_id' => $ownerId,
                'diamonds_deducted' => $diamonds,
                'negative_balance' => $newBal
            ];
        }

        // Restore zero flags (all: host, agent, diamonds)
        agency_salary_set_zero($conn, $aid, 'all', false);

        // Remove payout record so correct re-pay can run
        $del = $conn->prepare('DELETE FROM agency_host_salary_payouts WHERE id = ?');
        if (!$del) {
            throw new RuntimeException('delete prepare failed');
        }
        $del->bind_param('i', $payoutId);
        if (!$del->execute()) {
            throw new RuntimeException('delete failed');
        }
        $del->close();

        $conn->commit();
        $ok++;
        echo "REVERTED payout#{$payoutId} agency#{$aid} owner#{$ownerId} -" . number_format($diamonds) . " diamonds\n";
    } catch (Throwable $e) {
        @$conn->rollback();
        $fail++;
        $errors[] = "payout#{$payoutId}: " . $e->getMessage();
        echo "FAIL payout#{$payoutId}: " . $e->getMessage() . "\n";
    }
}

echo "\n=== DONE ===\n";
echo "ok={$ok} fail={$fail}\n";

echo "\n=== NEGATIVE BALANCES REPORT ===\n";
echo "Total users put into negative balance (withdrawn/spent): " . count($negativeBalances) . "\n";
$sumNeg = 0.0;
foreach ($negativeBalances as $nb) {
    $sumNeg += $nb['negative_balance'];
}
echo "Total negative balance across all users: " . number_format($sumNeg, 2) . " diamonds\n\n";

if ($errors) {
    echo "errors:\n- " . implode("\n- ", array_slice($errors, 0, 30)) . "\n";
}
exit($fail > 0 ? 2 : 0);
