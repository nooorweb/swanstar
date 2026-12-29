<?php
/**
 * CLI: Refund HivePlay stakes left open when a game stream died mid-round.
 *
 * Usage:
 *   php hiveplay_orphan_refund_cli.php --dry-run
 *   php hiveplay_orphan_refund_cli.php --live
 *   php hiveplay_orphan_refund_cli.php --live --user_id=90086089
 *   php hiveplay_orphan_refund_cli.php --live --idle=120
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

@set_time_limit(0);
ini_set('memory_limit', '512M');

$opts = getopt('', ['dry-run', 'live', 'user_id::', 'idle::', 'help']);
if (isset($opts['help'])) {
    echo "Usage: php hiveplay_orphan_refund_cli.php [--dry-run|--live] [--user_id=ID] [--idle=SECONDS]\n";
    exit(0);
}

$live = isset($opts['live']);
$dryRun = !$live || isset($opts['dry-run']);
$userFilter = isset($opts['user_id']) ? (int) $opts['user_id'] : 0;
$idle = isset($opts['idle']) ? (int) $opts['idle'] : 300;

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';
require_once dirname(__DIR__) . '/server/hiveplay/bootstrap.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    fwrite(STDERR, "DB unavailable\n");
    exit(1);
}

hiveplay_ensure_schema($conn);

$sql = 'SELECT DISTINCT user_id FROM hiveplay_transactions
        WHERE created_at >= NOW() - INTERVAL 2 DAY';
if ($userFilter > 0) {
    $sql = 'SELECT ' . $userFilter . ' AS user_id';
}

$res = $conn->query($sql);
if (!$res) {
    fwrite(STDERR, "Query failed: " . $conn->error . "\n");
    exit(1);
}

$ok = 0;
$skip = 0;
$totalRefund = 0;

while ($row = $res->fetch_assoc()) {
    $uid = (int) ($row['user_id'] ?? 0);
    if ($uid <= 0) {
        continue;
    }

    if ($dryRun) {
        // Probe without writing: reuse detection path by checking open stake math.
        $last = $conn->prepare(
            'SELECT id, currency_diff, diff_msg, created_at FROM hiveplay_transactions
             WHERE user_id = ? ORDER BY id DESC LIMIT 1'
        );
        if (!$last) {
            $skip++;
            continue;
        }
        $last->bind_param('i', $uid);
        $last->execute();
        $lastRow = $last->get_result()->fetch_assoc();
        $last->close();
        if (!$lastRow || hiveplay_is_settle_diff_msg((string) ($lastRow['diff_msg'] ?? ''))) {
            $skip++;
            continue;
        }
        if ((int) ($lastRow['currency_diff'] ?? 0) >= 0) {
            $skip++;
            continue;
        }
        $lastAt = strtotime((string) ($lastRow['created_at'] ?? ''));
        if ($lastAt === false || (time() - $lastAt) < $idle) {
            $skip++;
            continue;
        }
        echo "[dry-run] user={$uid} last_bet_at={$lastRow['created_at']} would_check_refund\n";
        $ok++;
        continue;
    }

    $result = hiveplay_maybe_refund_orphan_stakes($conn, $uid, $idle);
    if ($result === null) {
        $skip++;
        continue;
    }
    $refunded = (int) ($result['refunded'] ?? 0);
    $totalRefund += $refunded;
    $ok++;
    echo "[live] user={$uid} refunded={$refunded} balance={$result['currency_balance']} order={$result['order_id']}\n";
}

echo ($dryRun ? 'DRY_RUN' : 'LIVE') . " done ok={$ok} skip={$skip} total_refunded={$totalRefund}\n";
exit(0);
