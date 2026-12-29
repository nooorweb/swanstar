<?php
/**
 * Legacy name kept — now pushes to existing Ratchet WebSocket servers only.
 */
require_once __DIR__ . '/websocket_push_helper.php';

if (!function_exists('realtime_notify')) {
    function realtime_notify(string $event, array $data = [], string $channel = 'global'): void
    {
        ws_notify($event, $data, $channel);
    }
}
