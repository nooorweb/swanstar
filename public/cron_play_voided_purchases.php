#!/usr/bin/env php
<?php
/**
 * Poll Google Play Voided Purchases API and auto reverse coins + permanent ban.
 *
 * Crontab (every 10 minutes):
 *   (every-10-min) /usr/bin/php /var/www/swanstar/public/cron_play_voided_purchases.php >> /var/www/swanstar/public/logs/play_voided_cron.log 2>&1
 *   Example schedule expression: slash-10 * * * *
 *
 * Optional CLI flags:
 *   --dry-run          List/match only; do not debit or ban
 *   --lookback-days=N  Override start window (default: resume from sync cursor, else 7 days)
 *   --package=NAME     Override package (default: com.company.swanstar + DB packages)
 */
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('SKIP_SESSION', true);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/play_iap_void_handler.php';

$opts = [
    'dry_run' => false,
    'lookback_days' => null,
    'packages' => [],
];
foreach ($argv as $i => $arg) {
    if ($i === 0) {
        continue;
    }
    if ($arg === '--dry-run') {
        $opts['dry_run'] = true;
    } elseif (str_starts_with($arg, '--lookback-days=')) {
        $opts['lookback_days'] = max(1, (int) substr($arg, strlen('--lookback-days=')));
    } elseif (str_starts_with($arg, '--package=')) {
        $pkg = trim(substr($arg, strlen('--package=')));
        if ($pkg !== '') {
            $opts['packages'][] = $pkg;
        }
    }
}

ensure_play_iap_void_schema($conn);

$defaultPackage = 'com.company.swanstar';
$packages = $opts['packages'];
if ($packages === []) {
    $packages = [$defaultPackage];
    $pkgRes = @$conn->query("
        SELECT DISTINCT package_name
        FROM play_iap_orders
        WHERE package_name IS NOT NULL AND package_name != ''
        LIMIT 20
    ");
    if ($pkgRes) {
        while ($row = $pkgRes->fetch_assoc()) {
            $p = trim((string) ($row['package_name'] ?? ''));
            if ($p !== '' && !in_array($p, $packages, true)) {
                $packages[] = $p;
            }
        }
    }
}

$summary = [
    'ran_at' => date('c'),
    'dry_run' => $opts['dry_run'],
    'packages' => [],
    'handled' => 0,
    'matched' => 0,
    'unmatched' => 0,
    'errors' => 0,
];

foreach ($packages as $packageName) {
    $pkgSummary = [
        'package' => $packageName,
        'fetched' => 0,
        'matched' => 0,
        'handled' => 0,
        'unmatched' => 0,
        'errors' => [],
        'items' => [],
    ];

    $lastMs = 0;
    $syncStmt = $conn->prepare('SELECT last_voided_time_ms FROM play_iap_void_sync WHERE package_name = ? LIMIT 1');
    if ($syncStmt) {
        $syncStmt->bind_param('s', $packageName);
        $syncStmt->execute();
        $syncRow = $syncStmt->get_result()->fetch_assoc();
        $syncStmt->close();
        $lastMs = (int) ($syncRow['last_voided_time_ms'] ?? 0);
    }

    $lookbackDays = $opts['lookback_days'] !== null ? (int) $opts['lookback_days'] : 7;
    $startTimeMs = $lastMs > 0
        ? max(0, $lastMs - 60000) // overlap 1 minute to avoid gaps
        : ((int) (microtime(true) * 1000) - ($lookbackDays * 86400000));

    $pageToken = null;
    $accessToken = null;
    $maxVoidedMs = $lastMs;
    $pages = 0;

    do {
        $pages++;
        $api = list_google_play_voided_purchases(
            $packageName,
            $startTimeMs,
            0,
            100,
            $pageToken,
            0,
            $accessToken
        );
        if (!$api['ok']) {
            $pkgSummary['errors'][] = $api['message'] ?? 'voided API failed';
            $summary['errors']++;
            break;
        }
        if (!empty($api['access_token'])) {
            $accessToken = (string) $api['access_token'];
        }

        $voidedList = $api['voidedPurchases'] ?? [];
        $pkgSummary['fetched'] += count($voidedList);

        foreach ($voidedList as $voidItem) {
            if (!is_array($voidItem)) {
                continue;
            }
            $purchaseToken = trim((string) ($voidItem['purchaseToken'] ?? ''));
            $orderId = trim((string) ($voidItem['orderId'] ?? ''));
            $voidedMs = (int) ($voidItem['voidedTimeMillis'] ?? 0);
            if ($voidedMs > $maxVoidedMs) {
                $maxVoidedMs = $voidedMs;
            }

            $order = play_iap_find_order_for_void($conn, $purchaseToken, $orderId);
            if (!$order) {
                $pkgSummary['unmatched']++;
                $summary['unmatched']++;
                continue;
            }

            $pkgSummary['matched']++;
            $summary['matched']++;

            if ($opts['dry_run']) {
                $pkgSummary['items'][] = [
                    'dry_run' => true,
                    'order_row_id' => (int) $order['id'],
                    'user_id' => (int) $order['user_id'],
                    'status' => $order['status'],
                    'order_id' => $order['order_id'],
                ];
                continue;
            }

            $handled = play_iap_handle_voided_order($conn, $order, $voidItem, 0, true);
            $pkgSummary['items'][] = [
                'ok' => !empty($handled['ok']),
                'order_row_id' => $handled['order_row_id'] ?? null,
                'user_id' => $handled['user_id'] ?? null,
                'order_id' => $handled['order_id'] ?? null,
                'already_refunded' => !empty($handled['already_refunded']),
                'gold_debited' => $handled['gold_debited'] ?? 0,
                'gold_shortfall' => !empty($handled['gold_shortfall']),
                'ban_ok' => !empty($handled['ban']['account_ban']['ok']),
                'message' => $handled['message'] ?? null,
            ];
            if (!empty($handled['ok'])) {
                $pkgSummary['handled']++;
                $summary['handled']++;
            } else {
                $pkgSummary['errors'][] = $handled['message'] ?? 'handle failed';
                $summary['errors']++;
            }
        }

        $pageToken = $api['nextPageToken'] ?? null;
    } while ($pageToken !== null && $pageToken !== '' && $pages < 20);

    if (!$opts['dry_run']) {
        $resultJson = json_encode($pkgSummary, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $upsert = $conn->prepare("
            INSERT INTO play_iap_void_sync (package_name, last_voided_time_ms, last_run_at, last_result)
            VALUES (?, ?, NOW(), ?)
            ON DUPLICATE KEY UPDATE
                last_voided_time_ms = GREATEST(last_voided_time_ms, VALUES(last_voided_time_ms)),
                last_run_at = VALUES(last_run_at),
                last_result = VALUES(last_result)
        ");
        if ($upsert) {
            $upsert->bind_param('sis', $packageName, $maxVoidedMs, $resultJson);
            $upsert->execute();
            $upsert->close();
        }
    }

    $summary['packages'][] = $pkgSummary;
}

echo date('Y-m-d H:i:s') . ' play_voided ' . json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
