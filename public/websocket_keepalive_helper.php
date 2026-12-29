<?php
/**
 * Keep WebSocket connections alive (server → client ping every N seconds).
 */

use Ratchet\Server\IoServer;

if (!function_exists('ws_keepalive_payload')) {
    function ws_keepalive_payload(): string
    {
        return json_encode([
            'event' => 'ping',
            'action' => 'ping',
            'timestamp' => time(),
        ]);
    }
}

if (!function_exists('ws_ping_clients_storage')) {
    function ws_ping_clients_storage(SplObjectStorage $clients): void
    {
        if ($clients->count() === 0) {
            return;
        }
        $msg = ws_keepalive_payload();
        foreach ($clients as $client) {
            try {
                $client->send($msg);
            } catch (Throwable $e) {
                // stale socket — Ratchet will clean on next send
            }
        }
    }
}

/**
 * Attach periodic keepalive to a Ratchet IoServer worker.
 * Pass the same component instance used in WsServer (must expose $clients or sendKeepaliveToAll).
 */
if (!function_exists('ws_register_keepalive')) {
    function ws_register_keepalive(IoServer $server, object $component, float $intervalSeconds = 45.0): void
    {
        $server->loop->addPeriodicTimer($intervalSeconds, function () use ($component) {
            if (method_exists($component, 'sendKeepaliveToAll')) {
                $component->sendKeepaliveToAll();
                return;
            }
            if (isset($component->clients) && $component->clients instanceof SplObjectStorage) {
                ws_ping_clients_storage($component->clients);
            }
        });
    }
}
