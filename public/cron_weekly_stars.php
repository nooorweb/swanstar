#!/usr/bin/env php
<?php
/**
 * Weekly Stars Auto-Payout Cron — run hourly via crontab (Swan Star).
 *
 * 1. Idempotently settles Top 1 rewards (10,000,000 Gold Coins each) for Pakistan & Bangladesh
 *    for the last closed Monday-Monday week and delivers official inbox/deliveries notices.
 * 2. Checks for any previously pending Rank 1 Astrolabe Luxury Avatar Frame rewards and delivers
 *    them to winners' backpacks as soon as the admin adds the item to `mall_items`.
 *
 * Crontab: 10 * * * * php /var/www/swanstar/public/cron_weekly_stars.php >> /var/log/swanstar_weekly_stars_cron.log 2>&1
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/weekly_stars_fulfillment_helper.php';

$summary = weekly_stars_settle_last_closed_week($conn);
echo date('Y-m-d H:i:s') . ' weekly_stars_cron: ' . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
