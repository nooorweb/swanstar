#!/usr/bin/env php
<?php
/**
 * Manually zero room-header gold trophy for ALL rooms.
 *
 * Usage: php public/cron_room_trophy_reset_all.php
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/room_trophy_helper.php';

room_trophy_ensure_schema($conn);
$n = room_trophy_reset_all($conn);
echo date('Y-m-d H:i:s') . " trophy reset for rooms affected={$n}\n";

// Spot-check a few high-activity rooms via SQL (post-reset sum should be 0)
$res = $conn->query("
    SELECT r.id,
           r.trophy_reset_at,
           COALESCE((
             SELECT SUM(gt.gift_price)
             FROM gift_transactions gt
             WHERE gt.room_id = r.id
               AND (r.trophy_reset_at IS NULL OR gt.created_at >= r.trophy_reset_at)
           ), 0) AS trophy_now
    FROM rooms r
    ORDER BY r.id ASC
    LIMIT 10
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo "room {$row['id']}: reset_at={$row['trophy_reset_at']} trophy_now={$row['trophy_now']}\n";
    }
}
echo "Done.\n";
