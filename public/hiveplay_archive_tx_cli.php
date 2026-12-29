<?php
/**
 * Archive old HivePlay transactions so bet INSERTs stay fast.
 *
 *   php hiveplay_archive_tx_cli.php --days=3 --batch=20000 --max-batches=50
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

@set_time_limit(0);
ini_set('memory_limit', '512M');

$opts = getopt('', ['days::', 'batch::', 'max-batches::', 'help']);
if (isset($opts['help'])) {
    echo "Usage: php hiveplay_archive_tx_cli.php [--days=3] [--batch=20000] [--max-batches=50]\n";
    exit(0);
}
$days = isset($opts['days']) ? max(1, (int) $opts['days']) : 3;
$batch = isset($opts['batch']) ? max(1000, (int) $opts['batch']) : 20000;
$maxBatches = isset($opts['max-batches']) ? max(1, (int) $opts['max-batches']) : 50;

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    fwrite(STDERR, "DB unavailable\n");
    exit(1);
}

$conn->query('CREATE TABLE IF NOT EXISTS hiveplay_transactions_archive LIKE hiveplay_transactions');

$cutoff = date('Y-m-d H:i:s', time() - ($days * 86400));
$moved = 0;
$deleted = 0;

for ($i = 0; $i < $maxBatches; $i++) {
    $ids = [];
    $res = $conn->query(
        'SELECT id FROM hiveplay_transactions WHERE created_at < \''
        . $conn->real_escape_string($cutoff) . '\' ORDER BY id ASC LIMIT ' . (int) $batch
    );
    if (!$res) {
        fwrite(STDERR, 'SELECT failed: ' . $conn->error . "\n");
        exit(1);
    }
    while ($row = $res->fetch_assoc()) {
        $ids[] = (int) $row['id'];
    }
    $res->free();
    if ($ids === []) {
        break;
    }
    $in = implode(',', $ids);

    if (!$conn->query(
        "INSERT IGNORE INTO hiveplay_transactions_archive
         SELECT * FROM hiveplay_transactions WHERE id IN ($in)"
    )) {
        fwrite(STDERR, 'ARCHIVE insert failed: ' . $conn->error . "\n");
        exit(1);
    }
    $moved += $conn->affected_rows;

    if (!$conn->query("DELETE FROM hiveplay_transactions WHERE id IN ($in)")) {
        fwrite(STDERR, 'DELETE failed: ' . $conn->error . "\n");
        exit(1);
    }
    $deleted += $conn->affected_rows;
    echo "batch=" . ($i + 1) . " moved_total={$moved} deleted_total={$deleted}\n";
    usleep(50000);
}

$left = (int) ($conn->query(
    'SELECT COUNT(*) c FROM hiveplay_transactions WHERE created_at < \''
    . $conn->real_escape_string($cutoff) . '\''
)->fetch_assoc()['c'] ?? 0);
$live = (int) ($conn->query('SELECT COUNT(*) c FROM hiveplay_transactions')->fetch_assoc()['c'] ?? 0);
echo "DONE days={$days} moved={$moved} deleted={$deleted} live_rows={$live} still_old={$left}\n";
exit(0);
