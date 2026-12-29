<?php
/**
 * CLI: sleep until invite TTL then expire + WS mic_invite_expired.
 * Usage: php mic_invite_expire_worker.php inv_xxx [delay_seconds]
 */
if (PHP_SAPI !== 'cli') {
    exit(0);
}

$inviteId = trim((string) ($argv[1] ?? ''));
$delay = (int) ($argv[2] ?? 16);
if ($inviteId === '') {
    exit(0);
}
if ($delay > 0) {
    sleep(min(30, max(1, $delay)));
}

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/websocket_push_helper.php';
require_once __DIR__ . '/mic_invite_helpers.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    exit(0);
}

mic_invite_expire_and_notify($conn, $inviteId);
