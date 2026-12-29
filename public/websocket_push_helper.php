<?php
/**
 * Push events to existing Ratchet WebSocket servers (fail-open).
 * Optimized: one TCP+WS handshake per port per request (batch push_events).
 */
if (!function_exists('ws_internal_token')) {
    function ws_internal_token(): string
    {
        $env = getenv('WS_INTERNAL_TOKEN');
        if ($env !== false && trim($env) !== '') {
            return trim($env);
        }
        return (string) (getenv('WS_INTERNAL_TOKEN') ?: '<CHANGE_ME>');
    }

    function ws_default_internal_ports(): array
    {
        if (strpos(__DIR__, 'foorparty-voice') !== false
            || strtolower((string) (getenv('APP_CODE') ?: '')) === 'foorparty') {
            return ['rooms' => 38084, 'gifts' => 38085, 'chat' => 38088, 'seats' => 38083];
        }
        $isOniza = strpos(__DIR__, 'oniza-voice') !== false
            || strtolower((string) (getenv('APP_CODE') ?: '')) === 'oniza';
        if ($isOniza) {
            return ['rooms' => 18084, 'gifts' => 18085, 'chat' => 18088, 'seats' => 18083];
        }
        if (strpos(__DIR__, 'kingstar-voice') !== false
            || strtolower((string) (getenv('APP_CODE') ?: '')) === 'kingstar') {
            return ['rooms' => 48184, 'gifts' => 48185, 'chat' => 48188, 'seats' => 48183];
        }
        return ['rooms' => 58084, 'gifts' => 58085, 'chat' => 58088, 'seats' => 58083];
    }

    function ws_port(string $name): int
    {
        $envMap = [
            'rooms' => getenv('WS_ROOMS_PORT') ?: getenv('ROOMS_WS_PORT'),
            'gifts' => getenv('WS_GIFTS_PORT') ?: getenv('GIFTS_WS_PORT'),
            'chat' => getenv('WS_CHAT_PORT') ?: getenv('CHAT_WS_PORT'),
            'seats' => getenv('WS_PORT') ?: getenv('SEATS_WS_PORT'),
        ];
        if (!empty($envMap[$name])) {
            return (int) $envMap[$name];
        }
        $defaults = ws_default_internal_ports();
        return $defaults[$name] ?? 28084;
    }

    /** @return resource|false */
    function ws_connect_internal(int $port, int $timeoutUsec = 25000)
    {
        if (!function_exists('socket_create')) {
            return false;
        }
        $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        if ($socket === false) {
            return false;
        }
        // usec must be < 1_000_000 or socket_set_option fails (EINVAL) and pushes flake
        $timeoutUsec = max(25000, $timeoutUsec);
        $tvSec = intdiv($timeoutUsec, 1000000);
        $tvUsec = $timeoutUsec % 1000000;
        if ($tvSec === 0 && $tvUsec === 0) {
            $tvUsec = 25000;
        }
        socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => $tvSec, 'usec' => $tvUsec]);
        socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, ['sec' => $tvSec, 'usec' => $tvUsec]);
        if (defined('SOL_TCP') && defined('TCP_NODELAY')) {
            @socket_set_option($socket, SOL_TCP, TCP_NODELAY, 1);
        }
        if (@socket_connect($socket, '127.0.0.1', $port) === false) {
            socket_close($socket);
            return false;
        }

        $key = base64_encode(random_bytes(16));
        $handshake = "GET /?internal=1 HTTP/1.1\r\n" .
            "Host: 127.0.0.1:{$port}\r\n" .
            "Upgrade: websocket\r\n" .
            "Connection: Upgrade\r\n" .
            "Sec-WebSocket-Key: {$key}\r\n" .
            "Sec-WebSocket-Version: 13\r\n\r\n";
        if (@socket_write($socket, $handshake) === false) {
            socket_close($socket);
            return false;
        }
        $response = @socket_read($socket, 2048);
        if ($response === false || strpos($response, '101') === false) {
            socket_close($socket);
            return false;
        }
        return $socket;
    }

    /** @param resource $socket */
    function ws_write_frame($socket, string $payload): bool
    {
        $len = strlen($payload);
        $mask = random_bytes(4);
        $frame = chr(0x81);
        if ($len < 126) {
            $frame .= chr(0x80 | $len);
        } elseif ($len < 65536) {
            $frame .= chr(0x80 | 126) . pack('n', $len);
        } else {
            $frame .= chr(0x80 | 127) . pack('N', 0) . pack('N', $len);
        }
        $frame .= $mask;
        $masked = '';
        for ($i = 0; $i < $len; $i++) {
            $masked .= $payload[$i] ^ $mask[$i % 4];
        }
        $frame .= $masked;
        return @socket_write($socket, $frame) !== false;
    }

    /** @param resource $socket */
    function ws_read_server_text($socket, int $maxBytes = 65536): ?string
    {
        $hdr = @socket_read($socket, 2);
        if ($hdr === false || strlen($hdr) < 2) {
            return null;
        }
        $len = ord($hdr[1]) & 127;
        $masked = (ord($hdr[1]) & 0x80) !== 0;
        if ($len === 126) {
            $ext = @socket_read($socket, 2);
            if ($ext === false || strlen($ext) < 2) {
                return null;
            }
            $len = unpack('n', $ext)[1];
        } elseif ($len === 127) {
            $ext = @socket_read($socket, 8);
            if ($ext === false || strlen($ext) < 8) {
                return null;
            }
            $parts = unpack('N2', $ext);
            $len = (int) $parts[2];
        }
        $len = min($len, $maxBytes);
        $mask = '';
        if ($masked) {
            $mask = @socket_read($socket, 4);
            if ($mask === false || strlen($mask) < 4) {
                return null;
            }
        }
        $data = '';
        while (strlen($data) < $len) {
            $chunk = @socket_read($socket, $len - strlen($data));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
        }
        if ($masked && strlen($mask) === 4) {
            $out = '';
            for ($i = 0, $n = strlen($data); $i < $n; $i++) {
                $out .= $data[$i] ^ $mask[$i % 4];
            }
            $data = $out;
        }
        return $data !== '' ? $data : null;
    }

    /**
     * Run send_gift (or other client action) on the gifts worker and return its JSON.
     */
    function ws_invoke_gifts_action(array $data, int $timeoutUsec = 2000000): ?array
    {
        $socket = ws_connect_internal(ws_port('gifts'), $timeoutUsec);
        if ($socket === false) {
            return null;
        }
        try {
            if (empty($data['action'])) {
                $data['action'] = 'send_gift';
            }
            $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payload === false || !ws_write_frame($socket, $payload)) {
                socket_close($socket);
                return null;
            }
            $raw = ws_read_server_text($socket);
            socket_close($socket);
            if ($raw === null || $raw === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : null;
        } catch (Throwable $e) {
            @socket_close($socket);
            return null;
        }
    }

    /**
     * Push multiple events in ONE connection (fast — no per-event handshake).
     *
     * @param array<int, array{event:string,data:array}> $events
     */
    function ws_push_events_batch(int $port, array $events, array $extra = [], int $timeoutUsec = 25000): bool
    {
        $events = array_values(array_filter($events, static function ($ev) {
            return is_array($ev) && !empty($ev['event']);
        }));
        if ($events === []) {
            return true;
        }
        if (count($events) === 1) {
            $ev = $events[0];
            return ws_push_event($port, (string) $ev['event'], $ev['data'] ?? [], $extra, $timeoutUsec);
        }

        $socket = ws_connect_internal($port, $timeoutUsec);
        if ($socket === false) {
            return false;
        }
        try {
            $payload = json_encode(array_merge([
                'action' => 'push_events',
                'token' => ws_internal_token(),
                'events' => $events,
            ], $extra), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                socket_close($socket);
                return false;
            }
            $ok = ws_write_frame($socket, $payload);
            socket_close($socket);
            return $ok;
        } catch (Throwable $e) {
            @socket_close($socket);
            return false;
        }
    }

    function ws_push_event(int $port, string $event, array $data = [], array $extra = [], int $timeoutUsec = 25000): bool
    {
        $socket = ws_connect_internal($port, $timeoutUsec);
        if ($socket === false) {
            return false;
        }
        try {
            $payload = json_encode(array_merge([
                'action' => 'push_event',
                'token' => ws_internal_token(),
                'event' => $event,
                'data' => $data,
            ], $extra), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                socket_close($socket);
                return false;
            }
            $ok = ws_write_frame($socket, $payload);
            socket_close($socket);
            return $ok;
        } catch (Throwable $e) {
            @socket_close($socket);
            return false;
        }
    }

    function ws_push_rooms(string $event, array $data, ?string $countryCode = null): bool
    {
        $extra = [];
        if ($countryCode !== null && $countryCode !== '') {
            $extra['country_code'] = $countryCode;
        }
        return ws_push_event(ws_port('rooms'), $event, $data, $extra);
    }

    /**
     * Rooms-list / global WS push limited to specific user_id sockets (Home / background).
     * Uses deliver_to_user_ids so payload.target_user_id (PK invitee) is not confused with delivery.
     *
     * @param array<int,int|string> $userIds
     */
    function ws_push_rooms_to_users(string $event, array $data, array $userIds, ?string $countryCode = null): bool
    {
        $ids = [];
        foreach ($userIds as $uid) {
            $uid = (int) $uid;
            if ($uid > 0) {
                $ids[$uid] = $uid;
            }
        }
        if ($ids === []) {
            return false;
        }
        $ids = array_values($ids);
        $data['deliver_to_user_ids'] = $ids;
        $data['deliver_to_user_id'] = (int) reset($ids);
        $extra = [
            'deliver_to_user_ids' => $ids,
            'deliver_to_user_id' => (int) reset($ids),
        ];
        if ($countryCode !== null && $countryCode !== '') {
            $extra['country_code'] = $countryCode;
        }
        return ws_push_event(ws_port('rooms'), $event, $data, $extra);
    }

    function ws_push_rooms_batch(array $events, ?string $countryCode = null): bool
    {
        $extra = [];
        if ($countryCode !== null && $countryCode !== '') {
            $extra['country_code'] = $countryCode;
        }
        return ws_push_events_batch(ws_port('rooms'), $events, $extra);
    }

    function ws_push_gifts(string $event, array $data, $roomId = null): bool
    {
        $extra = [];
        if ($roomId !== null && (int) $roomId > 0) {
            $extra['room_id'] = (int) $roomId;
        }
        // Handshake + room fan-out; 150ms was dropping lucky FX under load.
        return ws_push_event(ws_port('gifts'), $event, $data, $extra, 2000000);
    }

    function ws_push_gifts_batch(array $events, $roomId = null): bool
    {
        $extra = [];
        if ($roomId !== null && (int) $roomId > 0) {
            $extra['room_id'] = (int) $roomId;
        }
        return ws_push_events_batch(ws_port('gifts'), $events, $extra, 2000000);
    }

    /**
     * When false, gift/lucky FX go only to /ws/gifts (canonical).
     * Default false — Flutter listens on gifts WS; set WS_GIFT_FX_MIRROR_SEATS=1 for legacy.
     */
    function ws_gift_fx_mirror_to_seats(): bool
    {
        $v = getenv('WS_GIFT_FX_MIRROR_SEATS');
        if ($v === false || $v === '') {
            return false;
        }
        return in_array(strtolower(trim((string) $v)), ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * When false, skip lightweight room:gift mirrors on /ws/rooms.
     * Default false. Set WS_GIFT_FX_MIRROR_ROOMS=1 for legacy home banners.
     */
    function ws_gift_fx_mirror_to_rooms(): bool
    {
        $v = getenv('WS_GIFT_FX_MIRROR_ROOMS');
        if ($v === false || $v === '') {
            return false;
        }
        return in_array(strtolower(trim((string) $v)), ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * Lucky / gift FX: canonical on gifts WS; optionally mirrored to seat WS.
     * 8085 and 19085 are nginx fronts for the same gifts process.
     *
     * @param array<int, array{event:string,data:array,room_id?:int|null}> $events
     */
    function ws_push_room_gift_fx(array $events, $roomId = null): bool
    {
        $roomId = $roomId !== null ? (int) $roomId : 0;
        $giftsOk = ws_push_gifts_batch($events, $roomId > 0 ? $roomId : null);
        $seatsOk = false;
        if ($roomId > 0 && ws_gift_fx_mirror_to_seats()) {
            $seatsOk = ws_push_seats_batch($events, $roomId);
        }
        return $giftsOk || $seatsOk;
    }

    function ws_push_chat(string $event, array $data): bool
    {
        return ws_push_event(ws_port('chat'), $event, $data, [], 250000);
    }

    function ws_push_seats(string $event, array $data, $roomId = null): bool
    {
        $extra = [];
        if ($roomId !== null && (int) $roomId > 0) {
            $extra['room_id'] = (int) $roomId;
        }
        return ws_push_event(ws_port('seats'), $event, $data, $extra, 2000000);
    }

    function ws_push_seats_batch(array $events, $roomId = null): bool
    {
        $extra = [];
        if ($roomId !== null && (int) $roomId > 0) {
            $extra['room_id'] = (int) $roomId;
        }
        return ws_push_events_batch(ws_port('seats'), $events, $extra, 2000000);
    }

    /** Map legacy channel names used in PHP hooks */
    function ws_notify(string $event, array $data = [], string $channel = 'global'): void
    {
        try {
            switch ($channel) {
                case 'rooms':
                    ws_push_rooms($event, $data, $data['country'] ?? $data['country_code'] ?? null);
                    break;
                case 'gifts':
                    ws_push_gifts($event, $data, $data['room_id'] ?? null);
                    if (!empty($data['room_id'])) {
                        if (ws_gift_fx_mirror_to_seats()) {
                            ws_push_seats($event, $data, $data['room_id']);
                        }
                        if (ws_gift_fx_mirror_to_rooms()) {
                            ws_push_rooms('room:gift', $data);
                        }
                    }
                    break;
                case 'chat':
                    ws_push_chat($event, $data);
                    break;
                default:
                    ws_push_rooms($event, $data);
                    break;
            }
        } catch (Throwable $e) {
            // fail-open
        }
    }
}
