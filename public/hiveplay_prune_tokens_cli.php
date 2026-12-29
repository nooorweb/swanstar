<?php
/**
 * One-shot / cron: prune bloated hiveplay_tokens rows per user.
 *
 * Usage:
 *   php hiveplay_prune_tokens_cli.php
 *   php hiveplay_prune_tokens_cli.php --keep=8
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$opts = getopt('', ['keep::', 'help']);
if (isset($opts['help'])) {
    echo "Usage: php hiveplay_prune_tokens_cli.php [--keep=8]\n";
    exit(0);
}
$keep = isset($opts['keep']) ? (int) $opts['keep'] : 8;

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';
require_once dirname(__DIR__) . '/server/hiveplay/bootstrap.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    fwrite(STDERR, "DB unavailable\n");
    exit(1);
}

$before = (int) ($conn->query('SELECT COUNT(*) AS c FROM hiveplay_tokens')->fetch_assoc()['c'] ?? 0);
$res = $conn->query('SELECT user_id FROM hiveplay_tokens GROUP BY user_id HAVING COUNT(*) > ' . (int) $keep);
if (!$res) {
    fwrite(STDERR, 'Query failed: ' . $conn->error . "\n");
    exit(1);
}

$n = 0;
while ($row = $res->fetch_assoc()) {
    hiveplay_prune_user_tokens($conn, (int) $row['user_id'], $keep);
    $n++;
}

$after = (int) ($conn->query('SELECT COUNT(*) AS c FROM hiveplay_tokens')->fetch_assoc()['c'] ?? 0);
$max = (int) ($conn->query(
    'SELECT MAX(c) AS m FROM (SELECT COUNT(*) AS c FROM hiveplay_tokens GROUP BY user_id) t'
)->fetch_assoc()['m'] ?? 0);

echo "users_pruned={$n} before={$before} after={$after} max_per_user={$max} keep={$keep}\n";
exit(0);
