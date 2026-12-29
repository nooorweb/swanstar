<?php
/**
 * Live in-room game sessions for Discover → Game room tab.
 * Tracks SUD / Fahswe / HivePlay voice-room games and pushes WS events.
 */

if (!function_exists('rag_ensure_schema')) {
    function rag_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $conn->query("CREATE TABLE IF NOT EXISTS room_active_games (
            id INT NOT NULL AUTO_INCREMENT,
            room_id INT NOT NULL,
            provider VARCHAR(32) NOT NULL DEFAULT 'sud',
            game_id VARCHAR(128) NOT NULL,
            game_name VARCHAR(255) NOT NULL DEFAULT '',
            game_icon_url TEXT NULL,
            session_id VARCHAR(128) NOT NULL,
            player_count INT NOT NULL DEFAULT 1,
            started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_room (room_id),
            KEY idx_session (session_id),
            KEY idx_started (started_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

if (!function_exists('rag_helper_path')) {
    function rag_helper_path(): string
    {
        return __DIR__;
    }
}

if (!function_exists('rag_load_deps')) {
    function rag_load_deps(): void
    {
        if (!function_exists('room_app_requires_country_filter')) {
            require_once rag_helper_path() . '/room_country_helper.php';
        }
        if (!function_exists('ws_push_rooms')) {
            require_once rag_helper_path() . '/websocket_push_helper.php';
        }
    }
}

if (!function_exists('rag_resolve_room_id')) {
    function rag_resolve_room_id(mysqli $conn, $roomRef): int
    {
        $ref = trim((string) $roomRef);
        if ($ref === '' || $ref === 'unknown' || $ref === 'verify_room') {
            return 0;
        }
        if (preg_match('/^\d+$/', $ref)) {
            $rid = (int) $ref;
            if ($rid <= 0) {
                return 0;
            }
            $chk = $conn->prepare('SELECT id FROM rooms WHERE id = ? LIMIT 1');
            if ($chk) {
                $chk->bind_param('i', $rid);
                $chk->execute();
                $ok = $chk->get_result()->num_rows > 0;
                $chk->close();
                return $ok ? $rid : 0;
            }
        }
        $stmt = $conn->prepare('SELECT id FROM rooms WHERE room_code = ? OR CAST(id AS CHAR) = ? LIMIT 1');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ss', $ref, $ref);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['id'] ?? 0);
    }
}

if (!function_exists('rag_abs_url')) {
    function rag_abs_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (stripos($path, 'http://') === 0 || stripos($path, 'https://') === 0) {
            return $path;
        }
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return 'https://' . $host . '/' . ltrim($path, '/');
    }
}

if (!function_exists('rag_country_flag')) {
    function rag_country_flag(?string $country): string
    {
        $country = trim((string) $country);
        if ($country === '') {
            return '';
        }
        if (function_exists('room_country_to_flag')) {
            return (string) room_country_to_flag($country);
        }
        return '';
    }
}

if (!function_exists('rag_lookup_game_meta')) {
    /** @return array{game_id:string,game_name:string,game_icon_url:string} */
    function rag_lookup_game_meta(mysqli $conn, string $provider, string $gameId, array $hints = []): array
    {
        $gameId = trim($gameId);
        $name = trim((string) ($hints['game_name'] ?? $hints['name'] ?? ''));
        $icon = trim((string) ($hints['game_icon_url'] ?? $hints['icon'] ?? $hints['iconUrl'] ?? ''));

        if ($provider === 'fahswe' && $gameId !== '') {
            $slug = $gameId;
            $stmt = $conn->prepare(
                'SELECT game_name FROM fahswe_game_visibility WHERE game_slug = ? OR game_id = ? LIMIT 1'
            );
            if ($stmt) {
                $stmt->bind_param('ss', $slug, $slug);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row && $name === '') {
                    $name = trim((string) ($row['game_name'] ?? ''));
                }
            }
        }

        if ($provider === 'hiveplay' && $gameId !== '') {
            $schema = rag_helper_path() . '/../server/hiveplay/schema.php';
            if (is_file($schema)) {
                require_once $schema;
            }
            if (function_exists('hiveplay_find_game')) {
                hiveplay_ensure_schema($conn);
                $row = hiveplay_find_game($conn, $gameId, $gameId);
                if (is_array($row)) {
                    if ($name === '') {
                        $name = trim((string) ($row['name'] ?? ''));
                    }
                    if ($icon === '') {
                        $icon = trim((string) ($row['icon'] ?? ''));
                    }
                }
            }
        }

        if ($name === '') {
            $name = $gameId !== '' ? $gameId : 'Game';
        }

        return [
            'game_id' => $gameId !== '' ? $gameId : 'unknown',
            'game_name' => $name,
            'game_icon_url' => rag_abs_url($icon),
        ];
    }
}

if (!function_exists('rag_fetch_room_list_row')) {
    function rag_fetch_room_list_row(mysqli $conn, int $roomId): ?array
    {
        if ($roomId <= 0) {
            return null;
        }
        $activeWhere = function_exists('room_list_active_where_sql')
            ? room_list_active_where_sql('r')
            : "(r.room_status = 'active' OR r.status = 'open')";
        $hostJoin = function_exists('room_list_host_join_sql')
            ? room_list_host_join_sql('r', 'u')
            : 'LEFT JOIN users u ON u.id = COALESCE(NULLIF(r.host_user_id, 0), r.creator_id)';

        $sql = "
            SELECT r.*, u.name AS creator_name, u.country AS country,
                   COALESCE(u.is_verified, 0) AS is_verified,
                   u.profile_url AS creator_profile_url,
                   COALESCE(rp.participant_count, 0) AS participant_count
            FROM rooms r
            {$hostJoin}
            LEFT JOIN (
                SELECT room_id, COUNT(DISTINCT user_id) AS participant_count
                FROM room_participants
                GROUP BY room_id
            ) rp ON rp.room_id = r.id
            WHERE r.id = ? AND {$activeWhere}
            LIMIT 1
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        if (!empty($row['room_profile'])) {
            $row['room_profile'] = rag_abs_url($row['room_profile']);
        }
        if (!empty($row['creator_profile_url'])) {
            $row['creator_profile_url'] = rag_abs_url($row['creator_profile_url']);
        }
        if (function_exists('room_attach_host_key')) {
            $row = room_attach_host_key($row);
        }
        return $row;
    }
}

if (!function_exists('rag_build_payload')) {
    /** @param array<string,mixed> $activeRow */
    function rag_build_payload(mysqli $conn, array $activeRow, ?array $roomRow = null): ?array
    {
        $roomId = (int) ($activeRow['room_id'] ?? 0);
        if ($roomId <= 0) {
            return null;
        }
        if ($roomRow === null) {
            $roomRow = rag_fetch_room_list_row($conn, $roomId);
        }
        if ($roomRow === null) {
            return null;
        }

        $participantCount = (int) ($roomRow['participant_count'] ?? 0);
        if ($participantCount <= 0) {
            return null;
        }

        $country = trim((string) ($roomRow['country'] ?? ''));
        $creatorId = (int) ($roomRow['creator_id'] ?? $roomRow['host_user_id'] ?? 0);
        $startedAt = $activeRow['started_at'] ?? null;
        if ($startedAt !== null && $startedAt !== '') {
            try {
                $dt = new DateTime((string) $startedAt);
                $dt->setTimezone(new DateTimeZone('UTC'));
                $startedAt = $dt->format('Y-m-d\TH:i:s\Z');
            } catch (Throwable $e) {
            }
        }

        return [
            'room_id' => $roomId,
            'id' => $roomId,
            'room_name' => (string) ($roomRow['room_name'] ?? $roomRow['name'] ?? ''),
            'room_profile' => (string) ($roomRow['room_profile'] ?? ''),
            'country' => $country,
            'country_flag' => rag_country_flag($country),
            'participant_count' => $participantCount,
            'creator_id' => $creatorId,
            'creator_profile_url' => (string) ($roomRow['creator_profile_url'] ?? ''),
            'host_name' => (string) ($roomRow['creator_name'] ?? $roomRow['host_name'] ?? ''),
            'is_game_playing' => true,
            'game_id' => (string) ($activeRow['game_id'] ?? ''),
            'game_name' => (string) ($activeRow['game_name'] ?? ''),
            'game_icon_url' => rag_abs_url($activeRow['game_icon_url'] ?? ''),
            'game_provider' => (string) ($activeRow['provider'] ?? ''),
            'game_player_count' => (int) ($activeRow['player_count'] ?? 1),
            'session_id' => (string) ($activeRow['session_id'] ?? ''),
            'started_at' => $startedAt,
        ];
    }
}

if (!function_exists('rag_broadcast')) {
    function rag_broadcast(string $event, array $payload, ?string $country = null): void
    {
        rag_load_deps();
        if (function_exists('ws_push_rooms')) {
            ws_push_rooms($event, $payload, $country);
        }
    }
}

if (!function_exists('rag_game_started')) {
    /** @param array<string,mixed> $opts */
    function rag_game_started(mysqli $conn, array $opts): ?array
    {
        rag_ensure_schema($conn);
        rag_stale_cleanup($conn);

        $roomId = (int) ($opts['room_id'] ?? 0);
        if ($roomId <= 0 && isset($opts['room_ref'])) {
            $roomId = rag_resolve_room_id($conn, $opts['room_ref']);
        }
        if ($roomId <= 0) {
            return null;
        }

        $provider = strtolower(trim((string) ($opts['provider'] ?? 'sud')));
        $sessionId = trim((string) ($opts['session_id'] ?? ''));
        if ($sessionId === '') {
            $sessionId = 'sess_' . $roomId . '_' . time();
        }
        $gameId = trim((string) ($opts['game_id'] ?? 'unknown'));
        $meta = rag_lookup_game_meta($conn, $provider, $gameId, $opts);
        $playerDelta = max(1, (int) ($opts['player_delta'] ?? 1));

        $existing = $conn->prepare('SELECT * FROM room_active_games WHERE room_id = ? LIMIT 1');
        $row = null;
        if ($existing) {
            $existing->bind_param('i', $roomId);
            $existing->execute();
            $row = $existing->get_result()->fetch_assoc();
            $existing->close();
        }

        if ($row && (string) ($row['session_id'] ?? '') === $sessionId) {
            $newCount = (int) ($row['player_count'] ?? 0) + $playerDelta;
            $stmt = $conn->prepare(
                'UPDATE room_active_games SET player_count = ?, updated_at = NOW() WHERE room_id = ?'
            );
            if ($stmt) {
                $stmt->bind_param('ii', $newCount, $roomId);
                $stmt->execute();
                $stmt->close();
            }
            $row['player_count'] = $newCount;
        } else {
            $stmt = $conn->prepare(
                'INSERT INTO room_active_games
                (room_id, provider, game_id, game_name, game_icon_url, session_id, player_count, started_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    provider = VALUES(provider),
                    game_id = VALUES(game_id),
                    game_name = VALUES(game_name),
                    game_icon_url = VALUES(game_icon_url),
                    session_id = VALUES(session_id),
                    player_count = VALUES(player_count),
                    started_at = NOW(),
                    updated_at = NOW()'
            );
            if (!$stmt) {
                return null;
            }
            $gName = $meta['game_name'];
            $gIcon = $meta['game_icon_url'];
            $stmt->bind_param('isssssi', $roomId, $provider, $meta['game_id'], $gName, $gIcon, $sessionId, $playerDelta);
            $stmt->execute();
            $stmt->close();
            $row = [
                'room_id' => $roomId,
                'provider' => $provider,
                'game_id' => $meta['game_id'],
                'game_name' => $gName,
                'game_icon_url' => $gIcon,
                'session_id' => $sessionId,
                'player_count' => $playerDelta,
                'started_at' => date('Y-m-d H:i:s'),
            ];
        }

        $payload = rag_build_payload($conn, $row);
        if ($payload === null) {
            rag_game_ended($conn, $roomId, $sessionId, false);
            return null;
        }

        rag_broadcast('game:started', $payload, $payload['country'] ?? null);
        return $payload;
    }
}

if (!function_exists('rag_game_updated')) {
    function rag_game_updated(mysqli $conn, int $roomId, array $fields = []): ?array
    {
        rag_ensure_schema($conn);
        if ($roomId <= 0) {
            return null;
        }
        $stmt = $conn->prepare('SELECT * FROM room_active_games WHERE room_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }

        if (isset($fields['player_count'])) {
            $pc = max(0, (int) $fields['player_count']);
            $up = $conn->prepare('UPDATE room_active_games SET player_count = ?, updated_at = NOW() WHERE room_id = ?');
            if ($up) {
                $up->bind_param('ii', $pc, $roomId);
                $up->execute();
                $up->close();
            }
            $row['player_count'] = $pc;
        }

        $payload = rag_build_payload($conn, $row);
        if ($payload === null) {
            return rag_game_ended($conn, $roomId, (string) ($row['session_id'] ?? ''), false);
        }

        rag_broadcast('game:updated', $payload, $payload['country'] ?? null);
        return $payload;
    }
}

if (!function_exists('rag_game_ended')) {
    function rag_game_ended(mysqli $conn, int $roomId, ?string $sessionId = null, bool $broadcast = true): ?array
    {
        rag_ensure_schema($conn);
        if ($roomId <= 0) {
            return null;
        }

        $stmt = $conn->prepare('SELECT * FROM room_active_games WHERE room_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        if ($sessionId !== null && $sessionId !== '' && (string) ($row['session_id'] ?? '') !== $sessionId) {
            return null;
        }

        $del = $conn->prepare('DELETE FROM room_active_games WHERE room_id = ?');
        if ($del) {
            $del->bind_param('i', $roomId);
            $del->execute();
            $del->close();
        }

        $roomRow = rag_fetch_room_list_row($conn, $roomId);
        $country = trim((string) ($roomRow['country'] ?? ''));
        $payload = [
            'room_id' => $roomId,
            'id' => $roomId,
            'is_game_playing' => false,
            'game_id' => (string) ($row['game_id'] ?? ''),
            'game_name' => (string) ($row['game_name'] ?? ''),
            'session_id' => (string) ($row['session_id'] ?? ''),
        ];

        if ($broadcast) {
            rag_broadcast('game:ended', $payload, $country !== '' ? $country : null);
        }
        return $payload;
    }
}

if (!function_exists('rag_stale_cleanup')) {
    function rag_stale_cleanup(mysqli $conn, int $maxAgeSeconds = 7200): void
    {
        rag_ensure_schema($conn);
        $maxAgeSeconds = max(300, $maxAgeSeconds);
        $stmt = $conn->prepare('DELETE FROM room_active_games WHERE updated_at < DATE_SUB(NOW(), INTERVAL ? SECOND)');
        if ($stmt) {
            $stmt->bind_param('i', $maxAgeSeconds);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('rag_list_active_rooms')) {
    /** @return array{rooms:list<array<string,mixed>>,total:int,page:int,per_page:int,last_page:int,has_more:bool} */
    function rag_list_active_rooms(
        mysqli $conn,
        ?string $countryFilter,
        int $page = 1,
        int $perPage = 20,
        int $viewerUserId = 0
    ): array {
        rag_ensure_schema($conn);
        rag_stale_cleanup($conn);
        rag_load_deps();

        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));

        $requiresCountry = function_exists('room_app_requires_country_filter')
            && room_app_requires_country_filter();

        if (($countryFilter === null || $countryFilter === '') && $requiresCountry && $viewerUserId > 0
            && function_exists('room_lookup_user_country')) {
            $countryFilter = room_lookup_user_country($conn, $viewerUserId);
        }

        $res = $conn->query('SELECT * FROM room_active_games ORDER BY updated_at DESC');
        $items = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $payload = rag_build_payload($conn, $row);
                if ($payload === null) {
                    rag_game_ended($conn, (int) ($row['room_id'] ?? 0), (string) ($row['session_id'] ?? ''), true);
                    continue;
                }
                if ($countryFilter !== null && $countryFilter !== '' && function_exists('room_same_country')) {
                    if (!room_same_country($payload['country'] ?? '', $countryFilter)) {
                        continue;
                    }
                }
                $items[] = $payload;
            }
        }

        usort($items, static function ($a, $b) {
            $pc = ((int) ($b['participant_count'] ?? 0)) <=> ((int) ($a['participant_count'] ?? 0));
            return $pc !== 0 ? $pc : strcmp((string) ($b['started_at'] ?? ''), (string) ($a['started_at'] ?? ''));
        });

        $total = count($items);
        $offset = ($page - 1) * $perPage;
        $paged = array_values(array_slice($items, $offset, $perPage));
        $lastPage = $total > 0 ? (int) ceil($total / $perPage) : 1;

        return [
            'rooms' => $paged,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'has_more' => $page < $lastPage,
        ];
    }
}

if (!function_exists('rag_handle_sud_report')) {
    function rag_handle_sud_report(mysqli $conn, string $reportType, array $reportMsg): void
    {
        $roomRef = $reportMsg['room_id'] ?? $reportMsg['roomId'] ?? '';
        $sessionId = trim((string) ($reportMsg['game_round_id'] ?? $reportMsg['round_id'] ?? ''));
        $gameId = trim((string) ($reportMsg['mg_id'] ?? $reportMsg['mg_id_str'] ?? ''));

        if ($reportType === 'game_start') {
            rag_game_started($conn, [
                'room_ref' => $roomRef,
                'provider' => 'sud',
                'game_id' => $gameId !== '' ? $gameId : 'sud',
                'session_id' => $sessionId !== '' ? $sessionId : null,
                'player_delta' => 1,
            ]);
            return;
        }

        if ($reportType === 'game_settle') {
            $roomId = rag_resolve_room_id($conn, $roomRef);
            if ($roomId > 0) {
                rag_game_ended($conn, $roomId, $sessionId !== '' ? $sessionId : null);
            }
        }
    }
}

if (!function_exists('rag_handle_provider_session')) {
    function rag_handle_provider_session(
        mysqli $conn,
        string $provider,
        string $gameId,
        $roomRef,
        ?string $sessionId = null,
        array $hints = []
    ): void {
        if (trim((string) $roomRef) === '') {
            return;
        }
        rag_game_started($conn, array_merge([
            'room_ref' => $roomRef,
            'provider' => $provider,
            'game_id' => $gameId,
            'session_id' => $sessionId,
            'player_delta' => 1,
        ], $hints));
    }
}

if (!function_exists('rag_handle_provider_settlement')) {
    function rag_handle_provider_settlement(mysqli $conn, $roomRef, ?string $sessionId = null): void
    {
        $roomId = is_int($roomRef) ? $roomRef : rag_resolve_room_id($conn, $roomRef);
        if ($roomId > 0) {
            rag_game_ended($conn, $roomId, $sessionId);
        }
    }
}
