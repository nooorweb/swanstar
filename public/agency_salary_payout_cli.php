<?php
/**
 * CLI: Pay Agent $ salary as diamonds to agency owners (all countries).
 *
 * Rules:
 * - Salary month: full calendar month (Asia/Karachi). Older --period=YYYY-MM-H1|H2 still works.
 * - Pay Agent $ only (period diamonds × $0.20 / 800K)
 * - Diamonds credit rate: $0.60 = 1M diamonds
 * - Message from Swan Star Assistant
 * - After pay: zero Agent $ only; Host $ and salary diamonds remain untouched
 * - Skip Agent $ == 0 or already paid this month
 *
 * Usage (on server):
 *   php agency_salary_payout_cli.php --dry-run
 *   php agency_salary_payout_cli.php --live
 *   php agency_salary_payout_cli.php --live --country=Pakistan
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

@set_time_limit(0);
ini_set('memory_limit', '1024M');

$opts = getopt('', ['dry-run', 'live', 'country::', 'limit::', 'period::', 'help']);
if (isset($opts['help'])) {
    echo "Usage: php agency_salary_payout_cli.php [--dry-run|--live] [--country=NAME] [--limit=N]\n";
    exit(0);
}
$live = isset($opts['live']);
$dryRun = !$live || isset($opts['dry-run']);
if ($live && isset($opts['dry-run'])) {
    $dryRun = true; // prefer safety if both passed
    $live = false;
}
$countryFilter = isset($opts['country']) ? trim((string) $opts['country']) : '';
$limit = isset($opts['limit']) ? max(0, (int) $opts['limit']) : 0;

require __DIR__ . '/config.php';
require_once __DIR__ . '/agency_salary_helper.php';
require_once __DIR__ . '/room_weekly_level_helper.php';

agency_salary_ensure_schema($conn);

// Payout audit log (prevents double pay for same salary half)
@$conn->query("
    CREATE TABLE IF NOT EXISTS agency_salary_payouts (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        agency_id INT NOT NULL,
        owner_user_id INT NOT NULL,
        period_ym VARCHAR(16) NOT NULL,
        agent_salary_usd DECIMAL(18,2) NOT NULL DEFAULT 0,
        diamonds_credited DECIMAL(18,2) NOT NULL DEFAULT 0,
        this_month_diamonds BIGINT NOT NULL DEFAULT 0,
        message_ok TINYINT(1) NOT NULL DEFAULT 0,
        agent_zeroed TINYINT(1) NOT NULL DEFAULT 0,
        dry_run TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uk_agency_period_live (agency_id, period_ym, dry_run),
        KEY idx_period (period_ym),
        KEY idx_owner (owner_user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
@$conn->query('ALTER TABLE agency_salary_payouts MODIFY period_ym VARCHAR(16) NOT NULL');

$periodOpt = isset($opts['period']) ? strtoupper(trim((string) $opts['period'])) : '';
if ($periodOpt !== '') {
    $bounds = agency_salary_period_bounds_for_key($periodOpt, 'Asia/Karachi');
    if ($bounds === null) {
        fwrite(STDERR, "Invalid --period={$periodOpt}\n");
        exit(1);
    }
} else {
    $bounds = agency_salary_period_bounds_utc('Asia/Karachi');
}
$periodYm = $bounds['period_key'];

$MSG = "Dear Agency Owner,\n\n"
    . "Your salary has been successfully credited to your diamond Wallet. "
    . "Please check your wallet and confirm that the amount has been received.\n\n"
    . "Thank you for your cooperation.";
$TITLE = 'Agency Salary Credited';

echo "=== Agency Agent-$ Payout ===\n";
echo "mode=" . ($dryRun ? 'DRY-RUN' : 'LIVE') . " period={$periodYm} ({$bounds['label']}) tz={$bounds['tz']}\n";
echo "window UTC {$bounds['this_start']} -> {$bounds['this_end']}\n";
echo "rate: \$0.60 = 1M diamonds (\$1 Agent = " . number_format(1000000.0 / 0.60, 2) . " diamonds) | zero after: Agent only (Host+diamonds unchanged)\n";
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

$zeroFlags = agency_salary_flags_batch($conn, $ids);
$eligibleIds = [];
foreach ($ids as $aid) {
    // Skip if already zeroed for *this* half (effective flags)
    if (!empty($zeroFlags[$aid]['agent_zeroed'])) {
        continue;
    }
    $eligibleIds[] = $aid;
}

echo "agencies scanned: " . count($ids) . " | eligible this half (not agent-zeroed): " . count($eligibleIds) . "\n";
echo "computing salary-half diamonds (batched)…\n";
$monthStats = agency_month_stats_batch($conn, $eligibleIds, 'Asia/Karachi', $bounds);

$candidates = [];
$sumUsd = 0.0;
$sumDiamondsPay = 0.0;
foreach ($eligibleIds as $aid) {
    $row = $agencies[$aid];
    $monthD = (int) ($monthStats[$aid]['this_month_agency_diamonds'] ?? 0);
    $agentUsd = agency_salary_apply_agent(agency_agent_salary_usd($monthD), false);
    if ($agentUsd <= 0) {
        continue; // skip zero Agent $
    }
    $payDiamonds = (float) round($agentUsd * 1000000.0 / 0.60, 2);
    if ($payDiamonds <= 0) {
        continue;
    }
    $ownerId = (int) ($row['owner_id'] ?? 0);
    if ($ownerId <= 0) {
        continue;
    }

    // Skip if already paid live this half
    $chk = $conn->prepare('SELECT id FROM agency_salary_payouts WHERE agency_id=? AND period_ym=? AND dry_run=0 LIMIT 1');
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
        'this_month_diamonds' => $monthD,
        'agent_salary_usd' => $agentUsd,
        'diamonds_to_credit' => $payDiamonds,
    ];
    $sumUsd += $agentUsd;
    $sumDiamondsPay += $payDiamonds;
    if ($limit > 0 && count($candidates) >= $limit) {
        break;
    }
}

echo "\n=== PLAN ===\n";
echo "to_pay=" . count($candidates) . "\n";
echo "total_agent_usd=" . number_format($sumUsd, 2) . "\n";
echo "total_diamonds=" . number_format($sumDiamondsPay, 2) . "\n\n";

$show = min(15, count($candidates));
for ($i = 0; $i < $show; $i++) {
    $c = $candidates[$i];
    echo sprintf(
        "#%d %s | %s | owner=%d (%s) | month_d=%s | agent$=%s | pay_diamonds=%s\n",
        $c['agency_id'],
        $c['country'],
        $c['agency_name'],
        $c['owner_id'],
        $c['owner_unique_id'] !== '' ? $c['owner_unique_id'] : $c['owner_name'],
        number_format($c['this_month_diamonds']),
        number_format($c['agent_salary_usd'], 2),
        number_format($c['diamonds_to_credit'], 2)
    );
}
if (count($candidates) > $show) {
    echo "... +" . (count($candidates) - $show) . " more\n";
}

if ($dryRun) {
    echo "\nDRY-RUN complete. Re-run with --live to credit + message + zero Agent $.\n";
    exit(0);
}

if ($candidates === []) {
    echo "Nothing to pay.\n";
    exit(0);
}

echo "\n=== LIVE PAYOUT START ===\n";
$ok = 0;
$fail = 0;
$errors = [];

foreach ($candidates as $c) {
    $aid = (int) $c['agency_id'];
    $ownerId = (int) $c['owner_id'];
    $usd = (float) $c['agent_salary_usd'];
    $diamonds = (float) $c['diamonds_to_credit'];
    $monthD = (int) $c['this_month_diamonds'];

    $conn->begin_transaction();
    try {
        // Re-check effective zero flag + prior payout under lock
        $lock = $conn->prepare('SELECT salary_agent_zeroed, salary_zeroed_period FROM agencies WHERE id=? FOR UPDATE');
        if (!$lock) {
            throw new RuntimeException('lock failed');
        }
        $lock->bind_param('i', $aid);
        $lock->execute();
        $lr = $lock->get_result()->fetch_assoc();
        $lock->close();
        $zeroedPeriod = trim((string) ($lr['salary_zeroed_period'] ?? ''));
        $agentZeroedThisHalf = !empty($lr['salary_agent_zeroed']) && $zeroedPeriod === $periodYm;
        if (!$lr || $agentZeroedThisHalf) {
            $conn->rollback();
            continue;
        }

        $dup = $conn->prepare('SELECT id FROM agency_salary_payouts WHERE agency_id=? AND period_ym=? AND dry_run=0 LIMIT 1');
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

        // Credit diamonds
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

        // This is an Agent-only payout. Never alter Host salary or salary-diamond flags.
        if (!agency_salary_set_zero($conn, $aid, 'agent', true)) {
            throw new RuntimeException('zero agent salary failed');
        }
        $didZero = 1;

        // Log
        $ins = $conn->prepare('
            INSERT INTO agency_salary_payouts
              (agency_id, owner_user_id, period_ym, agent_salary_usd, diamonds_credited,
               this_month_diamonds, message_ok, agent_zeroed, dry_run)
            VALUES (?, ?, ?, ?, ?, ?, 0, ?, 0)
        ');
        if (!$ins) {
            throw new RuntimeException('log prepare failed');
        }
        $ins->bind_param('iisddii', $aid, $ownerId, $periodYm, $usd, $diamonds, $monthD, $didZero);
        if (!$ins->execute()) {
            throw new RuntimeException('log insert failed: ' . $ins->error);
        }
        $payoutId = (int) $ins->insert_id;
        $ins->close();

        $conn->commit();

        // Message after commit (non-fatal if fails)
        $msgOk = false;
        if (function_exists('rwl_send_assistant_notice')) {
            $msgOk = rwl_send_assistant_notice($conn, $ownerId, $TITLE, $MSG);
        }
        if ($msgOk && $payoutId > 0) {
            @$conn->query('UPDATE agency_salary_payouts SET message_ok=1 WHERE id=' . (int) $payoutId);
        }

        $ok++;
        echo "OK agency#{$aid} owner#{$ownerId} \${$usd} -> " . number_format($diamonds) . " diamonds msg=" . ($msgOk ? '1' : '0') . "\n";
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
