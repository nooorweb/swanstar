<?php
/**
 * CLI: Pay Host $ salary as diamonds to agency owners.
 *
 * Target table (host column only):
 *   10M diamonds = $6 host  ($0.60 per 1M)
 *   Agent $ is not paid.
 * Diamond credit rate: $0.60 = 1M diamonds, so $6 host = 10M diamonds.
 *
 * Usage:
 *   php agency_host_salary_payout_cli.php --dry-run --period=2026-10
 *   php agency_host_salary_payout_cli.php --live --period=2026-10
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

@set_time_limit(0);
ini_set('memory_limit', '1024M');

$opts = getopt('', ['dry-run', 'live', 'period:', 'country::', 'limit::', 'help']);
if (isset($opts['help']) || !isset($opts['period'])) {
    echo "Usage: php agency_host_salary_payout_cli.php [--dry-run|--live] --period=YYYY-MM [--country=NAME] [--limit=N]\n";
    exit(isset($opts['help']) ? 0 : 1);
}
$live = isset($opts['live']);
$dryRun = !$live || isset($opts['dry-run']);
if ($live && isset($opts['dry-run'])) {
    $dryRun = true;
    $live = false;
}
$countryFilter = isset($opts['country']) ? trim((string) $opts['country']) : '';
$limit = isset($opts['limit']) ? max(0, (int) $opts['limit']) : 0;

require __DIR__ . '/config.php';
require_once __DIR__ . '/agency_salary_helper.php';
require_once __DIR__ . '/room_weekly_level_helper.php';

agency_salary_ensure_schema($conn);

$periodOpt = strtoupper(trim((string) $opts['period']));
$bounds = agency_salary_period_bounds_for_key($periodOpt, 'Asia/Karachi');
if ($bounds === null) {
    fwrite(STDERR, "Invalid --period={$periodOpt}. Use YYYY-MM\n");
    exit(1);
}
$periodYm = $bounds['period_key'];

@$conn->query("
    CREATE TABLE IF NOT EXISTS agency_host_salary_payouts (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        agency_id INT NOT NULL,
        owner_user_id INT NOT NULL,
        period_ym VARCHAR(16) NOT NULL,
        host_salary_usd DECIMAL(18,2) NOT NULL DEFAULT 0,
        diamonds_credited DECIMAL(18,2) NOT NULL DEFAULT 0,
        period_diamonds BIGINT NOT NULL DEFAULT 0,
        message_ok TINYINT(1) NOT NULL DEFAULT 0,
        dry_run TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uk_agency_period_live (agency_id, period_ym, dry_run),
        KEY idx_period (period_ym)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$MSG = "Dear Agency Owner,\n\n"
    . "Your host salary has been successfully credited to your diamond Wallet. "
    . "Please check your wallet and confirm that the amount has been received.\n\n"
    . "Thank you for your cooperation.";
$TITLE = 'Host Salary Credited';

echo "=== Agency Host-\$ Payout ===\n";
echo "mode=" . ($dryRun ? 'DRY-RUN' : 'LIVE') . " period={$periodYm} ({$bounds['label']}) tz={$bounds['tz']}\n";
echo "window UTC {$bounds['this_start']} -> {$bounds['this_end']}\n";
echo "host table: 10M diamonds = \$6 (\$0.60 per 1M). Agent \$ is not included.\n";
echo "credit: \$0.60 = 1M diamonds, so \$6 host = 10M diamonds.\n";
if ($countryFilter !== '') {
    echo "country filter={$countryFilter}\n";
}
echo "\n";

$where = '1=1';
$types = '';
$params = [];
if ($countryFilter !== '' && strcasecmp($countryFilter, 'all') !== 0) {
    $aliases = agency_salary_country_aliases($countryFilter);
    $lower = [];
    foreach ($aliases as $a) {
        $lk = strtolower(trim((string) $a));
        if ($lk !== '') {
            $lower[$lk] = $lk;
        }
    }
    $lower = array_values($lower);
    if ($lower === []) {
        $lower = [strtolower($countryFilter)];
    }
    $ph = implode(',', array_fill(0, count($lower), '?'));
    $where .= " AND LOWER(TRIM(a.country)) IN ($ph)";
    $types .= str_repeat('s', count($lower));
    foreach ($lower as $lk) {
        $params[] = $lk;
    }
}

$sql = "
    SELECT a.id, a.agency_name, a.agency_code, a.country, a.user_id AS owner_id,
           u.name AS owner_name, u.unique_user_id AS owner_unique_id
    FROM agencies a
    LEFT JOIN users u ON u.id = a.user_id
    WHERE {$where}
    ORDER BY a.country ASC, a.id ASC
";
$st = $conn->prepare($sql);
if (!$st) {
    fwrite(STDERR, "DB prepare failed: {$conn->error}\n");
    exit(1);
}
if ($types !== '') {
    $st->bind_param($types, ...$params);
}
$st->execute();
$res = $st->get_result();
$agencies = [];
$ids = [];
while ($row = $res->fetch_assoc()) {
    $aid = (int) $row['id'];
    if ($aid <= 0) {
        continue;
    }
    $ids[] = $aid;
    $agencies[$aid] = $row;
}
$st->close();

echo "agencies scanned: " . count($ids) . "\n";
echo "computing host salary for this half…\n";
$monthStats = agency_month_stats_batch($conn, $ids, 'Asia/Karachi', $bounds);

$candidates = [];
$sumUsd = 0.0;
$sumDiamondsPay = 0.0;
$sumTargets = 0;
foreach ($ids as $aid) {
    $row = $agencies[$aid];
    $monthD = (int) ($monthStats[$aid]['this_month_agency_diamonds'] ?? 0);
    $hostUsd = agency_host_salary_usd($monthD);
    if ($hostUsd <= 0) {
        continue;
    }
    $payDiamonds = (float) round($hostUsd * 1000000.0 / 0.60, 2);
    if ($payDiamonds <= 0) {
        continue;
    }
    $ownerId = (int) ($row['owner_id'] ?? 0);
    if ($ownerId <= 0) {
        continue;
    }

    $chk = $conn->prepare('SELECT id FROM agency_host_salary_payouts WHERE agency_id=? AND period_ym=? AND dry_run=0 LIMIT 1');
    $already = false;
    if ($chk) {
        $chk->bind_param('is', $aid, $periodYm);
        $chk->execute();
        $already = (bool) $chk->get_result()->fetch_assoc();
        $chk->close();
    }
    if ($already) {
        continue;
    }

    $candidates[] = [
        'agency_id' => $aid,
        'agency_name' => (string) ($row['agency_name'] ?? ''),
        'country' => (string) ($row['country'] ?? ''),
        'owner_id' => $ownerId,
        'owner_name' => (string) ($row['owner_name'] ?? ''),
        'owner_unique_id' => (string) ($row['owner_unique_id'] ?? ''),
        'period_diamonds' => $monthD,
        'host_salary_usd' => $hostUsd,
        'diamonds_to_credit' => $payDiamonds,
    ];
    $sumUsd += $hostUsd;
    $sumDiamondsPay += $payDiamonds;
    $sumTargets += $monthD;
    if ($limit > 0 && count($candidates) >= $limit) {
        break;
    }
}

echo "\n=== PLAN (host column only) ===\n";
echo "check: 10,000,000 diamonds => host \$" . number_format(agency_host_salary_usd(10000000), 2) . " => credit " . number_format(round(agency_host_salary_usd(10000000) * 1000000.0 / 0.60, 2), 2) . " diamonds\n";
echo "to_pay=" . count($candidates) . "\n";
echo "period_target_diamonds=" . number_format($sumTargets) . "\n";
echo "total_host_usd=" . number_format($sumUsd, 2) . "\n";
echo "total_diamonds=" . number_format($sumDiamondsPay, 2) . "\n\n";

$show = min(12, count($candidates));
for ($i = 0; $i < $show; $i++) {
    $c = $candidates[$i];
    echo sprintf(
        "#%d %s | %s | owner=%d | targets=%s | host\$=%s | pay_diamonds=%s\n",
        $c['agency_id'],
        $c['country'],
        $c['agency_name'],
        $c['owner_id'],
        number_format($c['period_diamonds']),
        number_format($c['host_salary_usd'], 2),
        number_format($c['diamonds_to_credit'], 2)
    );
}
if (count($candidates) > $show) {
    echo '... +' . (count($candidates) - $show) . " more\n";
}

if ($dryRun) {
    echo "\nDRY-RUN complete. No wallets credited.\n";
    exit(0);
}

if ($candidates === []) {
    echo "Nothing to pay.\n";
    exit(0);
}

echo "\n=== LIVE HOST PAYOUT START ===\n";
$ok = 0;
$fail = 0;
$errors = [];

foreach ($candidates as $c) {
    $aid = (int) $c['agency_id'];
    $ownerId = (int) $c['owner_id'];
    $usd = (float) $c['host_salary_usd'];
    $diamonds = (float) $c['diamonds_to_credit'];
    $monthD = (int) $c['period_diamonds'];

    $conn->begin_transaction();
    try {
        $dup = $conn->prepare('SELECT id FROM agency_host_salary_payouts WHERE agency_id=? AND period_ym=? AND dry_run=0 LIMIT 1 FOR UPDATE');
        if ($dup) {
            $dup->bind_param('is', $aid, $periodYm);
            $dup->execute();
            if ($dup->get_result()->fetch_assoc()) {
                $dup->close();
                $conn->rollback();
                continue;
            }
            $dup->close();
        }

        $ensure = $conn->prepare('INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)');
        if ($ensure) {
            $ensure->bind_param('i', $ownerId);
            $ensure->execute();
            $ensure->close();
        }
        $up = $conn->prepare('UPDATE user_coins SET diamond_coins = diamond_coins + ?, updated_at = NOW() WHERE user_id = ?');
        if (!$up) {
            throw new RuntimeException('credit prepare failed: ' . $conn->error);
        }
        $up->bind_param('di', $diamonds, $ownerId);
        if (!$up->execute() || $up->affected_rows < 1) {
            throw new RuntimeException('credit update failed');
        }
        $up->close();
        @$conn->query(
            'UPDATE users SET diamond_coins = diamond_coins + ' . floatval($diamonds)
            . ', updated_at = NOW() WHERE id = ' . intval($ownerId)
        );

        $ins = $conn->prepare('
            INSERT INTO agency_host_salary_payouts
              (agency_id, owner_user_id, period_ym, host_salary_usd, diamonds_credited, period_diamonds, message_ok, dry_run)
            VALUES (?, ?, ?, ?, ?, ?, 0, 0)
        ');
        if (!$ins) {
            throw new RuntimeException('log prepare failed');
        }
        $ins->bind_param('iisddi', $aid, $ownerId, $periodYm, $usd, $diamonds, $monthD);
        if (!$ins->execute()) {
            throw new RuntimeException('log insert failed: ' . $ins->error);
        }
        $payoutId = (int) $ins->insert_id;
        $ins->close();

        $conn->commit();

        $msgOk = false;
        if (function_exists('rwl_send_assistant_notice')) {
            $msgOk = rwl_send_assistant_notice($conn, $ownerId, $TITLE, $MSG);
        }
        if ($msgOk && $payoutId > 0) {
            @$conn->query('UPDATE agency_host_salary_payouts SET message_ok=1 WHERE id=' . (int) $payoutId);
        }

        $ok++;
        echo "OK agency#{$aid} owner#{$ownerId} host\${$usd} -> " . number_format($diamonds) . " diamonds msg=" . ($msgOk ? '1' : '0') . "\n";
    } catch (Throwable $e) {
        @$conn->rollback();
        $fail++;
        $errors[] = "agency#{$aid}: " . $e->getMessage();
        echo "FAIL agency#{$aid}: " . $e->getMessage() . "\n";
    }
}

echo "\n=== DONE ===\n";
echo "ok={$ok} fail={$fail}\n";
if ($errors) {
    echo "errors:\n- " . implode("\n- ", array_slice($errors, 0, 30)) . "\n";
}
exit($fail > 0 ? 2 : 0);
