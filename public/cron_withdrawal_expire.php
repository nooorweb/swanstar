#!/usr/bin/env php
<?php
/**
 * Auto-expire coin-seller withdrawals still pending after 24 hours and refund reserved diamonds.
 * Crontab (every 5 minutes):
 *   php /var/www/swanstar/public/cron_withdrawal_expire.php
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/coin_seller_helpers.php';
require_once __DIR__ . '/withdrawal_seller_credit_helper.php';
require_once __DIR__ . '/withdrawal_coin_seller_helper.php';

coin_seller_ensure_schema($conn);
withdrawal_cs_ensure_schema($conn);
$summary = withdrawal_cs_expire_due($conn, 200);
$proofReminderSummary = withdrawal_cs_send_due_proof_reminders($conn, 200);
$proofSummary = withdrawal_cs_expire_due_proofs($conn, 200);
echo date('Y-m-d H:i:s') . ' withdrawal_expire ' . json_encode(array_merge($summary, [
    'proof_reminders_sent' => $proofReminderSummary['sent'],
    'proof_overdue' => $proofSummary['overdue'],
    'proof_suspended' => $proofSummary['suspended'],
])) . "\n";
