#!/usr/bin/env php
<?php
/**
 * Force weekly 10% room-owner payout + reset for EVERY room, using each
 * owner's country/user timezone for the settled week (Monday–Sunday local).
 *
 * Usage:
 *   php public/cron_weekly_force_payout.php
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/room_weekly_level_helper.php';

rwl_ensure_schema($conn);

if (!rwl_weekly_reward_enabled($conn)) {
    echo date('Y-m-d H:i:s') . " Weekly reward is OFF on the admin dashboard. No payout.\n";
    exit(0);
}

echo date('Y-m-d H:i:s') . " FORCE weekly 10% payout (all countries / owner TZ)\n";

$summary = rwl_distribute_weekly_rewards($conn, null, true);
rwl_mark_monday_job_done($conn);

$paid = (int) ($summary['paid'] ?? 0);
$skipped = (int) ($summary['skipped'] ?? 0);
$already = (int) ($summary['already_processed'] ?? 0);
$errors = $summary['errors'] ?? [];
$processed = (int) ($summary['rooms_processed'] ?? 0);

echo "Processed rooms: {$processed}\n";
echo "Paid: {$paid}\n";
echo "Skipped/cancelled: {$skipped}\n";
echo "Already processed: {$already}\n";
echo "Errors: " . count($errors) . "\n";

$goldTotal = 0;
$paidSamples = [];
foreach ($summary['details'] ?? [] as $d) {
    if (($d['status'] ?? '') === 'success') {
        $goldTotal += (int) ($d['reward_gold'] ?? 0);
        if (count($paidSamples) < 30) {
            $paidSamples[] = $d;
        }
    }
}
echo "Total gold credited: {$goldTotal}\n";
if ($paidSamples) {
    echo "Sample paid rooms: " . json_encode($paidSamples, JSON_UNESCAPED_UNICODE) . "\n";
}
if ($errors) {
    echo "Error samples: " . json_encode(array_slice($errors, 0, 20), JSON_UNESCAPED_UNICODE) . "\n";
}

echo "Done.\n";
