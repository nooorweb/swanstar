#!/usr/bin/env php
<?php
/**
 * Expire pending CP gift requests (24 hour TTL).
 * Crontab: every 5 minutes — php /var/www/swanstar/public/cron_cp_gift_expire.php
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/cp_gift_flow_helper.php';
require_once __DIR__ . '/cp_relationship_helper.php';

cp_gift_flow_ensure_schema($conn);
cp_rel_ensure_schema($conn);
$summary = cp_gift_expire_due($conn);
$summary['relationships_expired'] = cp_rel_expire_pending_due($conn);
echo date('Y-m-d H:i:s') . ' cp_gift_expire ' . json_encode($summary) . "\n";
