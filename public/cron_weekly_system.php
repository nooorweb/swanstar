#!/usr/bin/env php
<?php
/**
 * Weekly cron — run every hour.
 * Pays room-owner 10% weekly gold once local Monday 00:00 has passed
 * in each room owner's country/user timezone (catch-up safe / idempotent).
 *
 * Crontab: 0 * * * * php /var/www/swanstar/public/cron_weekly_system.php
 *
 * One-shot catch-up for all countries:
 *   php /var/www/swanstar/public/cron_weekly_force_payout.php
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/room_weekly_level_helper.php';
require_once __DIR__ . '/cp_relationship_helper.php';
require_once __DIR__ . '/cp_gift_flow_helper.php';
require_once __DIR__ . '/withdrawal_seller_credit_helper.php';
require_once __DIR__ . '/withdrawal_coin_seller_helper.php';

rwl_ensure_schema($conn);
cp_rel_ensure_schema($conn);
cp_gift_flow_ensure_schema($conn);

echo date('Y-m-d H:i:s') . " weekly cron (per-room owner country timezone)\n";

if (!rwl_weekly_reward_enabled($conn)) {
    echo "Skip rewards — weekly reward is turned off on the admin dashboard.\n";
} elseif (rwl_should_run_monday_job($conn)) {
    $summary = rwl_distribute_weekly_rewards($conn);
    rwl_mark_monday_job_done($conn);
    echo 'Rewards distributed: ' . json_encode([
        'mode' => $summary['mode'] ?? null,
        'rooms_processed' => $summary['rooms_processed'] ?? 0,
        'paid' => $summary['paid'] ?? 0,
        'skipped' => $summary['skipped'] ?? 0,
        'already_processed' => $summary['already_processed'] ?? 0,
        'errors' => count($summary['errors'] ?? []),
    ]) . "\n";
} else {
    echo "Skip — no room owner timezone has reached Monday 00:00 yet.\n";
}

$cpExpire = cp_gift_expire_due($conn);
echo 'CP gift expire: ' . json_encode($cpExpire) . "\n";

$wdExpire = withdrawal_cs_expire_due($conn, 200);
echo 'Withdrawal expire: ' . json_encode($wdExpire) . "\n";
