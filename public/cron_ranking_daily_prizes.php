#!/usr/bin/env php
<?php
/**
 * Credit yesterday's Wealth and Charm Top 3 after each country's local midnight.
 * Only days that were opened by ranking_daily_prizes.php are paid.
 *
 * Crontab: 5 * * * * php /var/www/swanstar/public/cron_ranking_daily_prizes.php
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/ranking_daily_prize_helper.php';

ranking_daily_ensure_schema($conn);
ranking_daily_settle_closed($conn, null);
echo date('Y-m-d H:i:s') . " ranking daily prizes settled\n";
