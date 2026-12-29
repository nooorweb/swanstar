<?php
/**
 * Queue seat events from HTTP APIs → long-running seat_websocket worker broadcasts to room.
 * Works across PHP-FPM (HTTP) and Ratchet worker (WS) without restart/nginx.
 */

function seat_ws_internal_port(): int
{
    $p = getenv('SEAT_WS_INTERNAL_PORT');
    if ($p !== false && $p !== '') {
        return (int) $p;
    }
    if (strpos(__DIR__, 'swanstar') !== false) {
        return 58083;
    }
    if (strpos(__DIR__, 'foorparty-voice') !== false) {
        return 38083;
    }
    return 18083;
}

function seat_ws_queue_path(): string
{
    return sys_get_temp_dir() . '/seat_ws_push_' . seat_ws_internal_port() . '.jsonl';
}

/**
 * Notify all users in room via seat WebSocket worker.
 */
function seat_ws_notify_room(int $roomId, string $event, array $data): bool
{
    if ($roomId <= 0 || $event === '') {
        return false;
    }

    $payload = [
        'room_id' => $roomId,
        'event' => $event,
        'data' => $data,
        'ts' => time(),
    ];

    $line = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($line === false) {
        return false;
    }

    $line .= "\n";
    $written = @file_put_contents(seat_ws_queue_path(), $line, FILE_APPEND | LOCK_EX);

    if (is_file(__DIR__ . '/websocket_push_helper.php')) {
        require_once __DIR__ . '/websocket_push_helper.php';
        if (function_exists('ws_push_seats')) {
            ws_push_seats($event, $data, $roomId);
        }
    }

    return $written !== false;
}

function seat_ws_notify_vacated(int $roomId, int $userId, int $seatNumber, string $reason = 'http_vacate'): bool
{
    return seat_ws_notify_room($roomId, 'seat:vacated', [
        'room_id' => $roomId,
        'seat_number' => $seatNumber,
        'user_id' => $userId,
        'reason' => $reason,
    ]);
}

function seat_ws_notify_occupied(int $roomId, int $userId, int $seatNumber, string $reason = 'http_occupy'): bool
{
    return seat_ws_notify_room($roomId, 'seat:occupied', [
        'room_id' => $roomId,
        'seat_number' => $seatNumber,
        'user_id' => $userId,
        'reason' => $reason,
    ]);
}

function seat_ws_notify_switched(int $roomId, int $userId, int $fromSeat, int $toSeat, array $extra = []): bool
{
    return seat_ws_notify_room($roomId, 'seat:switched', array_merge([
        'room_id' => $roomId,
        'user_id' => $userId,
        'from_seat' => $fromSeat,
        'to_seat' => $toSeat,
        'seat_number' => $toSeat,
        'reason' => 'switch',
    ], $extra));
}

