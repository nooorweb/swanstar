<?php
/**
 * Per-room voice engine (zego | livekit) + Zego quota failover.
 */
declare(strict_types=1);

const VOICE_ENGINE_ZEGO = 'zego';
const VOICE_ENGINE_LIVEKIT = 'livekit';

const VOICE_SETTING_ZEGO_LIMIT = 'zego_monthly_minutes_limit';
const VOICE_SETTING_ZEGO_USED = 'zego_minutes_used';
const VOICE_SETTING_ZEGO_THRESHOLD = 'zego_failover_threshold_minutes';
const VOICE_SETTING_ZEGO_PERIOD = 'zego_usage_period';
const VOICE_SETTING_PROVIDER_MODE = 'voice_provider_mode';
const VOICE_PROVIDER_AUTO = 'auto';
const VOICE_PROVIDER_ZEGO = 'zego';
const VOICE_PROVIDER_LIVEKIT = 'livekit';

if (!function_exists('voice_token_expire_seconds')) {
    /**
     * The app sometimes asks for a 300 second token. That ends the call at
     * about five minutes. Keep every voice token between 12 and 24 hours.
     */
    function voice_token_expire_seconds(int $requested): int
    {
        if ($requested < 43200) {
            return 43200;
        }
        if ($requested > 86400) {
            return 86400;
        }
        return $requested;
    }
}

if (!function_exists('room_voice_engine_ensure_schema')) {
    function room_voice_engine_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        if (!function_exists('room_mic_ensure_schema')) {
            require_once __DIR__ . '/room_mic_seat_helpers.php';
        }
        room_mic_ensure_schema($conn);

        $col = @$conn->query("SHOW COLUMNS FROM rooms LIKE 'voice_engine'");
        if (!$col || $col->num_rows === 0) {
            @$conn->query("
                ALTER TABLE rooms
                ADD COLUMN voice_engine VARCHAR(16) NOT NULL DEFAULT 'livekit'
                COMMENT 'zego|livekit — one engine per room'
                AFTER max_mic_seats
            ");
        } else {
            @$conn->query("ALTER TABLE rooms MODIFY COLUMN voice_engine VARCHAR(16) NOT NULL DEFAULT 'livekit'");
        }

        if (function_exists('zego_ensure_settings_table')) {
            zego_ensure_settings_table($conn);
        } else {
            $conn->query("
                CREATE TABLE IF NOT EXISTS app_settings (
                    setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
                    setting_value TEXT NULL,
                    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        $period = date('Y-m');
        $current = voice_engine_setting_get($conn, VOICE_SETTING_ZEGO_PERIOD, '');
        if ($current !== $period) {
            voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_PERIOD, $period);
            if ($current !== '') {
                voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_USED, '0');
            }
        }

        if (voice_engine_setting_get($conn, VOICE_SETTING_ZEGO_LIMIT, '') === '') {
            voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_LIMIT, '10000');
        }
        if (voice_engine_setting_get($conn, VOICE_SETTING_ZEGO_THRESHOLD, '') === '') {
            voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_THRESHOLD, '0');
        }
        if (voice_engine_setting_get($conn, VOICE_SETTING_ZEGO_USED, '') === '') {
            voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_USED, '0');
        }
        if (voice_engine_setting_get($conn, VOICE_SETTING_PROVIDER_MODE, '') === '') {
            voice_engine_setting_set($conn, VOICE_SETTING_PROVIDER_MODE, VOICE_PROVIDER_LIVEKIT);
        }
        
        if (voice_engine_setting_get($conn, VOICE_SETTING_PROVIDER_MODE, '') !== VOICE_PROVIDER_LIVEKIT) {
            voice_engine_setting_set($conn, VOICE_SETTING_PROVIDER_MODE, VOICE_PROVIDER_LIVEKIT);
            @$conn->query("UPDATE rooms SET voice_engine = 'livekit'");
        }
    }
}

if (!function_exists('voice_engine_setting_get')) {
    function voice_engine_setting_get(mysqli $conn, string $key, string $default = ''): string
    {
        if (function_exists('zego_setting_get')) {
            return zego_setting_get($conn, $key, $default);
        }
        room_voice_engine_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) {
            return $default;
        }
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $val = trim((string) ($row['setting_value'] ?? ''));
        return $val !== '' ? $val : $default;
    }
}

if (!function_exists('voice_engine_setting_set')) {
    function voice_engine_setting_set(mysqli $conn, string $key, string $value): void
    {
        if (function_exists('zego_setting_set')) {
            zego_setting_set($conn, $key, $value);
            return;
        }
        room_voice_engine_ensure_schema($conn);
        $stmt = $conn->prepare('
            INSERT INTO app_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ');
        if ($stmt) {
            $stmt->bind_param('ss', $key, $value);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('voice_engine_normalize')) {
    function voice_engine_normalize(?string $engine): string
    {
        $engine = strtolower(trim((string) $engine));
        return $engine === VOICE_ENGINE_LIVEKIT ? VOICE_ENGINE_LIVEKIT : VOICE_ENGINE_ZEGO;
    }
}

if (!function_exists('voice_provider_mode_normalize')) {
    function voice_provider_mode_normalize(?string $mode): string
    {
        $mode = strtolower(trim((string) $mode));
        if ($mode === VOICE_PROVIDER_LIVEKIT || $mode === 'livekit_only') {
            return VOICE_PROVIDER_LIVEKIT;
        }
        if ($mode === VOICE_PROVIDER_ZEGO || $mode === 'zego_only') {
            return VOICE_PROVIDER_ZEGO;
        }
        return VOICE_PROVIDER_AUTO;
    }
}

if (!function_exists('voice_provider_mode_get')) {
    function voice_provider_mode_get(mysqli $conn): string
    {
        room_voice_engine_ensure_schema($conn);
        return voice_provider_mode_normalize(
            voice_engine_setting_get($conn, VOICE_SETTING_PROVIDER_MODE, VOICE_PROVIDER_LIVEKIT)
        );
    }
}

if (!function_exists('voice_provider_mode_set')) {
    function voice_provider_mode_set(mysqli $conn, string $mode): string
    {
        $mode = voice_provider_mode_normalize($mode);
        voice_engine_setting_set($conn, VOICE_SETTING_PROVIDER_MODE, $mode);
        return $mode;
    }
}

if (!function_exists('voice_provider_mode_labels')) {
    /** @return array<string,string> */
    function voice_provider_mode_labels(): array
    {
        return [
            VOICE_PROVIDER_ZEGO => 'Zego only',
            VOICE_PROVIDER_LIVEKIT => 'LiveKit only',
            VOICE_PROVIDER_AUTO => 'Auto (Zego → LiveKit on quota)',
        ];
    }
}

if (!function_exists('voice_client_should_use_livekit')) {
    /**
     * What Flutter should connect with right now.
     * LiveKit-only mode must not keep reporting use_livekit=false just because Zego minutes remain.
     */
    function voice_client_should_use_livekit(mysqli $conn): bool
    {
        $mode = voice_provider_mode_get($conn);
        if ($mode === VOICE_PROVIDER_LIVEKIT) {
            return true;
        }
        if ($mode === VOICE_PROVIDER_ZEGO) {
            return false;
        }
        return !empty(zego_quota_status($conn)['use_livekit']);
    }
}

if (!function_exists('zego_quota_status')) {
    /**
     * @return array{
     *   limit:int,used:int,remaining:int,threshold:int,use_livekit:bool,period:string
     * }
     */
    function zego_quota_status(mysqli $conn): array
    {
        room_voice_engine_ensure_schema($conn);
        $period = date('Y-m');
        $storedPeriod = voice_engine_setting_get($conn, VOICE_SETTING_ZEGO_PERIOD, $period);
        if ($storedPeriod !== $period) {
            voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_PERIOD, $period);
            voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_USED, '0');
        }

        $limit = max(0, (int) voice_engine_setting_get($conn, VOICE_SETTING_ZEGO_LIMIT, '10000'));
        $used = max(0, (int) voice_engine_setting_get($conn, VOICE_SETTING_ZEGO_USED, '0'));
        $threshold = max(0, (int) voice_engine_setting_get($conn, VOICE_SETTING_ZEGO_THRESHOLD, '0'));
        $remaining = max(0, $limit - $used);
        $useLivekit = $limit > 0 ? $remaining <= $threshold : false;

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => $remaining,
            'threshold' => $threshold,
            'use_livekit' => $useLivekit,
            'period' => $period,
        ];
    }
}

if (!function_exists('zego_quota_add_minutes')) {
    function zego_quota_add_minutes(mysqli $conn, int $minutes): array
    {
        $minutes = max(0, $minutes);
        $status = zego_quota_status($conn);
        $used = $status['used'] + $minutes;
        voice_engine_setting_set($conn, VOICE_SETTING_ZEGO_USED, (string) $used);
        return zego_quota_status($conn);
    }
}

if (!function_exists('room_voice_engine_default_for_new_room')) {
    function room_voice_engine_default_for_new_room(mysqli $conn): string
    {
        $mode = voice_provider_mode_get($conn);
        if ($mode === VOICE_PROVIDER_ZEGO) {
            return VOICE_ENGINE_ZEGO;
        }
        if ($mode === VOICE_PROVIDER_LIVEKIT) {
            return VOICE_ENGINE_LIVEKIT;
        }
        $status = zego_quota_status($conn);
        return $status['use_livekit'] ? VOICE_ENGINE_LIVEKIT : VOICE_ENGINE_ZEGO;
    }
}

if (!function_exists('room_voice_engine_get_stored')) {
    function room_voice_engine_get_stored(mysqli $conn, int $roomId): string
    {
        if ($roomId <= 0) {
            return VOICE_ENGINE_ZEGO;
        }
        room_voice_engine_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT voice_engine FROM rooms WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return VOICE_ENGINE_ZEGO;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return voice_engine_normalize($row['voice_engine'] ?? VOICE_ENGINE_ZEGO);
    }
}

if (!function_exists('room_voice_engine_get')) {
    function room_voice_engine_get(mysqli $conn, int $roomId): string
    {
        $mode = voice_provider_mode_get($conn);
        if ($mode === VOICE_PROVIDER_ZEGO) {
            return VOICE_ENGINE_ZEGO;
        }
        if ($mode === VOICE_PROVIDER_LIVEKIT) {
            return VOICE_ENGINE_LIVEKIT;
        }
        return room_voice_engine_get_stored($conn, $roomId);
    }
}

if (!function_exists('room_voice_engine_set')) {
    function room_voice_engine_set(mysqli $conn, int $roomId, string $engine): bool
    {
        if ($roomId <= 0) {
            return false;
        }
        room_voice_engine_ensure_schema($conn);
        $engine = voice_engine_normalize($engine);
        $stmt = $conn->prepare('UPDATE rooms SET voice_engine = ?, updated_at = NOW() WHERE id = ?');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('si', $engine, $roomId);
        $ok = $stmt->execute();
        $stmt->close();
        return (bool) $ok;
    }
}

if (!function_exists('room_voice_engine_attach_to_payload_safe')) {
    function room_voice_engine_attach_to_payload_safe(array $payload, mysqli $conn, int $roomId): array
    {
        try {
            return room_voice_engine_attach_to_payload($payload, $conn, $roomId);
        } catch (Throwable $e) {
            $payload['voice_engine'] = VOICE_ENGINE_LIVEKIT;
            $payload['use_livekit'] = true;
            $payload['voice_token_api'] = 'get_livekit_token.php';
            return $payload;
        }
    }
}

if (!function_exists('room_voice_engine_attach_to_payload')) {
  /**
   * @param array<string,mixed> $payload
   * @return array<string,mixed>
   */
    function room_voice_engine_attach_to_payload(array $payload, mysqli $conn, int $roomId, bool $includeQuota = true): array
    {
        $engine = room_voice_engine_get($conn, $roomId);
        $mode = voice_provider_mode_get($conn);
        $payload['voice_engine'] = $engine;
        $payload['use_livekit'] = $engine === VOICE_ENGINE_LIVEKIT;
        $payload['voice_provider_mode'] = $mode;
        $payload['voice_token_api'] = $payload['use_livekit'] ? 'get_livekit_token.php' : 'get_voice_token.php';

        if ($includeQuota) {
            $quota = zego_quota_status($conn);
            $payload['zego_minutes_remaining'] = $quota['remaining'];
            $payload['zego_quota_exhausted'] = $quota['use_livekit'];
            $payload['use_livekit'] = voice_client_should_use_livekit($conn)
                || $engine === VOICE_ENGINE_LIVEKIT;
        }

        return $payload;
    }
}

if (!function_exists('room_voice_engine_broadcast_changed')) {
    function room_voice_engine_broadcast_changed(
        int $roomId,
        string $engine,
        string $reason = 'zego_minutes_exhausted',
        ?string $fromEngine = null
    ): bool {
        if ($roomId <= 0) {
            return false;
        }
        $engine = voice_engine_normalize($engine);
        $fromEngine = $fromEngine !== null ? voice_engine_normalize($fromEngine) : null;

        if (!is_file(__DIR__ . '/websocket_push_helper.php')) {
            return false;
        }
        require_once __DIR__ . '/websocket_push_helper.php';
        if (!function_exists('ws_push_seats')) {
            return false;
        }

        return ws_push_seats('voice_engine_changed', [
            'room_id' => $roomId,
            'voice_engine' => $engine,
            'use_livekit' => $engine === VOICE_ENGINE_LIVEKIT,
            'from_engine' => $fromEngine,
            'to_engine' => $engine,
            'reason' => $reason,
            'timestamp' => date('c'),
        ], $roomId);
    }
}

if (!function_exists('room_voice_engine_failover_room')) {
    function room_voice_engine_failover_room(
        mysqli $conn,
        int $roomId,
        string $reason = 'zego_minutes_exhausted'
    ): array {
        $from = room_voice_engine_get_stored($conn, $roomId);
        if ($from === VOICE_ENGINE_LIVEKIT) {
            return [
                'room_id' => $roomId,
                'changed' => false,
                'voice_engine' => VOICE_ENGINE_LIVEKIT,
                'reason' => 'already_livekit',
            ];
        }

        room_voice_engine_set($conn, $roomId, VOICE_ENGINE_LIVEKIT);
        $broadcasted = room_voice_engine_broadcast_changed($roomId, VOICE_ENGINE_LIVEKIT, $reason, $from);

        return [
            'room_id' => $roomId,
            'changed' => true,
            'voice_engine' => VOICE_ENGINE_LIVEKIT,
            'from_engine' => $from,
            'reason' => $reason,
            'broadcasted' => $broadcasted,
        ];
    }
}

if (!function_exists('room_voice_engine_failover_active_rooms')) {
    /**
     * Switch all rooms that currently have participants to LiveKit.
     *
     * @return array{changed:int,rooms:array<int,array<string,mixed>>}
     */
    function room_voice_engine_failover_active_rooms(mysqli $conn, string $reason = 'zego_minutes_exhausted'): array
    {
        room_voice_engine_ensure_schema($conn);
        $sql = "
            SELECT DISTINCT r.id
            FROM rooms r
            INNER JOIN room_participants rp ON rp.room_id = r.id
            WHERE COALESCE(r.voice_engine, 'zego') = 'zego'
        ";
        $res = $conn->query($sql);
        $changed = 0;
        $rooms = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $roomId = (int) ($row['id'] ?? 0);
                if ($roomId <= 0) {
                    continue;
                }
                $result = room_voice_engine_failover_room($conn, $roomId, $reason);
                if (!empty($result['changed'])) {
                    $changed++;
                }
                $rooms[] = $result;
            }
        }

        return ['changed' => $changed, 'rooms' => $rooms];
    }
}

if (!function_exists('room_voice_engine_assert_token_allowed')) {
    function room_voice_engine_assert_token_allowed(mysqli $conn, int $roomId, string $requestedEngine): ?array
    {
        if ($roomId <= 0) {
            return null;
        }
        $engine = room_voice_engine_get($conn, $roomId);
        $requestedEngine = voice_engine_normalize($requestedEngine);
        if ($engine === $requestedEngine) {
            return null;
        }

        return [
            'status' => 'error',
            'message' => 'Room uses ' . $engine . ' voice engine. All clients must use the same engine.',
            'data' => [
                'room_id' => $roomId,
                'voice_engine' => $engine,
                'use_livekit' => $engine === VOICE_ENGINE_LIVEKIT,
                'requested_engine' => $requestedEngine,
            ],
        ];
    }
}

if (!function_exists('voice_engine_role_can_publish')) {
    function voice_engine_role_can_publish(?string $role): bool
    {
        $role = strtolower(trim((string) $role));
        if ($role === '' || $role === 'speaker' || $role === 'host' || $role === 'publisher') {
            return true;
        }
        return !in_array($role, ['listener', 'audience', 'subscriber'], true);
    }
}

if (!function_exists('voice_user_is_on_mic_seat')) {
    /** True when user currently occupies a mic seat in the room. */
    function voice_user_is_on_mic_seat(mysqli $conn, int $roomId, $userRef): bool
    {
        if ($roomId <= 0) {
            return false;
        }
        $userId = is_numeric($userRef) ? (int) $userRef : 0;
        if ($userId <= 0 && function_exists('unique_id_resolve_user_id')) {
            $userId = (int) unique_id_resolve_user_id($conn, $userRef);
        }
        if ($userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare(
            'SELECT 1 FROM room_seats
             WHERE room_id = ? AND user_id = ? AND COALESCE(is_occupied, 0) <> 0
             LIMIT 1'
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $roomId, $userId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('voice_engine_resolve_role')) {
    /**
     * Default audience (subscribe-only). Promote to speaker only when seated,
     * unless the client explicitly sends role.
     */
    function voice_engine_resolve_role(mysqli $conn, int $roomId, $userRef, $roleParam): string
    {
        return voice_user_is_on_mic_seat($conn, $roomId, $userRef) ? 'speaker' : 'audience';
    }
}
