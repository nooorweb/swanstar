<?php
/**
 * CLI: Staff commission payout (Manager / AM / Super Admin / Admin / BD).
 *
 * Default = DRY-RUN (no diamond credits). Use --live only after confirm.
 *
 *   php staff_commission_payout_cli.php --dry-run
 *   php staff_commission_payout_cli.php --dry-run --previous
 *   php staff_commission_payout_cli.php --dry-run --period=2026-09-H1
 *   php staff_commission_payout_cli.php --live --period=2026-09-H1
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

@set_time_limit(0);
ini_set('memory_limit', '1024M');

$opts = getopt('', ['dry-run', 'live', 'previous', 'period::', 'country::', 'limit::', 'help']);
if (isset($opts['help'])) {
    echo "Usage: php staff_commission_payout_cli.php [--dry-run|--live] [--previous] [--period=YYYY-MM] [--country=NAME] [--limit=N]\n";
    exit(0);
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
require_once __DIR__ . '/staff_commission_helper.php';
require_once __DIR__ . '/room_weekly_level_helper.php';

staff_commission_ensure_schema($conn);

$cur = agency_salary_period_bounds_utc('Asia/Karachi');
$periodKey = '';
if (!empty($opts['period'])) {
    $periodKey = strtoupper(trim((string) $opts['period']));
} elseif (isset($opts['previous'])) {
    $periodKey = (string) ($cur['last_period_key'] ?? '');
} else {
    $periodKey = (string) ($cur['period_key'] ?? '');
}

$built = staff_commission_build_candidates($conn, $periodKey, $countryFilter, $limit);
$period = $built['period'];
$candidates = $built['candidates'];
$summary = $built['summary'];

if (!$period) {
    fwrite(STDERR, "Invalid period key: {$periodKey}\n");
    exit(1);
}

$roleLabels = [
    'manager' => 'Manager',
    'assistant_manager' => 'Assistant Manager',
    'super_admin' => 'Super Admin',
    'admin' => 'Admin',
    'bd' => 'BD',
];
$TITLE = 'Staff Salary Credited';

echo "=== Staff Commission Payout ===\n";
echo "mode=" . ($dryRun ? 'DRY-RUN (no credits)' : 'LIVE') . " period={$period['period_key']} ({$period['label']})\n";
echo "window UTC {$period['this_start']} -> {$period['this_end']}\n";
echo "base: Agency Salary \$ = diamonds × \$0.80 / 1M | credit: \$0.60 = 1M diamonds\n";
echo "rates: Manager 12% | AM 10% | SA 3% | BD 5% | Admin tier 3.5–10%\n";
if ($countryFilter !== '') {
    echo "country filter={$countryFilter}\n";
}
echo "\n";

echo "to_pay={$summary['staff']} staff | agency_salary\$=" . number_format((float) $summary['agency_salary_usd'], 2)
    . " | commission\$=" . number_format((float) $summary['commission_usd'], 2)
    . " | diamonds=" . number_format((float) $summary['diamonds']) . "\n\n";

$byRole = [];
foreach ($candidates as $c) {
    $r = $c['staff_role'];
    if (!isset($byRole[$r])) {
        $byRole[$r] = ['n' => 0, 'usd' => 0.0, 'd' => 0.0];
    }
    $byRole[$r]['n']++;
    $byRole[$r]['usd'] += (float) $c['commission_usd'];
    $byRole[$r]['d'] += (float) $c['diamonds_to_credit'];
}
ksort($byRole);
foreach ($byRole as $r => $x) {
    echo sprintf(
        "  %-18s staff=%d  commission\$=%s  diamonds=%s\n",
        $r,
        $x['n'],
        number_format($x['usd'], 2),
        number_format($x['d'])
    );
}
echo "\n";

// Show first 15 rows
$show = array_slice($candidates, 0, 15);
foreach ($show as $c) {
    echo sprintf(
        "STAFF#%d %s [%s] agencies=%d diamonds=%s salary\$=%s rate=%s%% commission\$=%s -> %s diamonds\n",
        $c['staff_user_id'],
        $c['staff_name'] !== '' ? $c['staff_name'] : '-',
        $c['staff_role'],
        $c['agency_count'],
        number_format($c['period_diamonds']),
        number_format($c['agency_salary_usd'], 2),
        number_format($c['commission_rate'] * 100, 2),
        number_format($c['commission_usd'], 2),
        number_format($c['diamonds_to_credit'])
    );
}
if (count($candidates) > 15) {
    echo "... +" . (count($candidates) - 15) . " more\n";
}

if ($dryRun) {
    echo "\n=== DRY-RUN DONE (no wallet credits) ===\n";
    echo "Confirm with Ali, then re-run with --live --period={$period['period_key']}\n";
    exit(0);
}

$ok = 0;
$fail = 0;
$errors = [];

foreach ($candidates as $c) {
    $uid = (int) $c['staff_user_id'];
    $role = (string) $c['staff_role'];
    $usd = (float) $c['commission_usd'];
    $diamonds = (float) $c['diamonds_to_credit'];
    $rate = (float) $c['commission_rate'];
    $agencyUsd = (float) $c['agency_salary_usd'];
    $periodD = (int) $c['period_diamonds'];
    $agencyCount = (int) $c['agency_count'];
    $periodYm = (string) $period['period_key'];
    $roleLabel = $roleLabels[$role] ?? ucwords(str_replace('_', ' ', $role));
    $MSG = "Dear {$roleLabel}\n\n"
        . "Your salary has been successfully credited to your diamond Wallet. "
        . "Please check your wallet and confirm that the amount has been received.\n\n"
        . "Thank you for your cooperation.";

    $conn->begin_transaction();
    try {
        $lock = $conn->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        if (!$lock) {
            throw new RuntimeException('lock failed');
        }
        $lock->bind_param('i', $uid);
        $lock->execute();
        $lr = $lock->get_result()->fetch_assoc();
        $lock->close();
        if (!$lr) {
            throw new RuntimeException('staff user missing');
        }

        $dup = $conn->prepare('SELECT id FROM staff_commission_payouts WHERE staff_user_id=? AND staff_role=? AND period_ym=? AND dry_run=0 LIMIT 1');
        if ($dup) {
            $dup->bind_param('iss', $uid, $role, $periodYm);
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
            $ensure->bind_param('i', $uid);
            $ensure->execute();
            $ensure->close();
        }
        $up = $conn->prepare('UPDATE user_coins SET diamond_coins = diamond_coins + ?, updated_at = NOW() WHERE user_id = ?');
        if (!$up) {
            throw new RuntimeException('credit prepare failed: ' . $conn->error);
        }
        $up->bind_param('di', $diamonds, $uid);
        if (!$up->execute() || $up->affected_rows < 1) {
            throw new RuntimeException('credit update failed');
        }
        $up->close();
        @$conn->query(
            'UPDATE users SET diamond_coins = diamond_coins + ' . floatval($diamonds)
            . ', updated_at = NOW() WHERE id = ' . intval($uid)
        );

        $ins = $conn->prepare('
            INSERT INTO staff_commission_payouts
              (staff_user_id, staff_role, period_ym, agency_count, period_diamonds,
               agency_salary_usd, commission_rate, commission_usd, diamonds_credited,
               message_ok, dry_run)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0)
        ');
        if (!$ins) {
            throw new RuntimeException('log prepare failed');
        }
        $ins->bind_param(
            'issiidddd',
            $uid,
            $role,
            $periodYm,
            $agencyCount,
            $periodD,
            $agencyUsd,
            $rate,
            $usd,
            $diamonds
        );
        if (!$ins->execute()) {
            throw new RuntimeException('log insert failed: ' . $ins->error);
        }
        $payoutId = (int) $ins->insert_id;
        $ins->close();
        $conn->commit();

        $msgOk = false;
        if (function_exists('rwl_send_assistant_notice')) {
            $msgOk = rwl_send_assistant_notice($conn, $uid, $TITLE, $MSG);
        }
        if ($msgOk && $payoutId > 0) {
            @$conn->query('UPDATE staff_commission_payouts SET message_ok=1 WHERE id=' . (int) $payoutId);
        }

        $ok++;
        echo "OK staff#{$uid} {$role} \${$usd} -> " . number_format($diamonds) . " diamonds msg=" . ($msgOk ? '1' : '0') . "\n";
    } catch (Throwable $e) {
        @$conn->rollback();
        $fail++;
        $errors[] = "staff#{$uid}: " . $e->getMessage();
        echo "FAIL staff#{$uid}: " . $e->getMessage() . "\n";
    }
}

echo "\n=== DONE ===\n";
echo "ok={$ok} fail={$fail}\n";
if ($errors) {
    echo "errors:\n- " . implode("\n- ", array_slice($errors, 0, 30)) . "\n";
}
exit($fail > 0 ? 2 : 0);
