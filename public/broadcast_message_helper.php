<?php

function broadcast_message_column_exists(mysqli $conn, string $table, string $column): bool
{
    try {
        $safeTable = $conn->real_escape_string($table);
        $safeColumn = $conn->real_escape_string($column);
        $result = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
        return $result instanceof mysqli_result && $result->num_rows > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function broadcast_message_index_exists(mysqli $conn, string $table, string $indexName): bool
{
    try {
        $safeTable = $conn->real_escape_string($table);
        $safeIndex = $conn->real_escape_string($indexName);
        $result = $conn->query("SHOW INDEX FROM `{$safeTable}` WHERE Key_name = '{$safeIndex}'");
        return $result instanceof mysqli_result && $result->num_rows > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function broadcast_message_ensure_schema(mysqli $conn): void
{
    static $schemaChecked = false;
    if ($schemaChecked) {
        return;
    }
    $schemaChecked = true;

    try {
        $conn->query("
            CREATE TABLE IF NOT EXISTS broadcast_message_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                setting_key VARCHAR(100) NOT NULL UNIQUE,
                setting_value TEXT NOT NULL,
                updated_by INT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_broadcast_message_settings_key (setting_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS broadcast_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                message TEXT NOT NULL,
                coins_deducted DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                sender_username VARCHAR(255) DEFAULT NULL,
                sender_name VARCHAR(255) DEFAULT NULL,
                sender_profile_url TEXT DEFAULT NULL,
                country VARCHAR(100) DEFAULT NULL,
                country_code VARCHAR(10) DEFAULT NULL,
                room_id INT DEFAULT NULL,
                status ENUM('active', 'hidden') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_broadcast_messages_user (user_id),
                INDEX idx_broadcast_messages_status (status),
                INDEX idx_broadcast_messages_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $settingColumns = [
            'setting_key' => 'VARCHAR(100) NULL DEFAULT NULL',
            'setting_value' => 'TEXT NULL DEFAULT NULL',
            'updated_by' => 'INT NULL DEFAULT NULL',
            'created_at' => 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP',
        ];
        foreach ($settingColumns as $column => $definition) {
            if (!broadcast_message_column_exists($conn, 'broadcast_message_settings', $column)) {
                try {
                    $conn->query("ALTER TABLE broadcast_message_settings ADD COLUMN `{$column}` {$definition}");
                } catch (Throwable $e) {}
            }
        }
        if (!broadcast_message_index_exists($conn, 'broadcast_message_settings', 'uk_broadcast_setting_key')) {
            try {
                $conn->query('ALTER TABLE broadcast_message_settings ADD UNIQUE KEY uk_broadcast_setting_key (setting_key)');
            } catch (Throwable $e) {}
        }

        $messageColumns = [
            'user_id' => 'INT NULL DEFAULT NULL',
            'coins_deducted' => 'DECIMAL(15,2) NOT NULL DEFAULT 0.00',
            'sender_username' => 'VARCHAR(255) NULL DEFAULT NULL',
            'sender_name' => 'VARCHAR(255) NULL DEFAULT NULL',
            'sender_profile_url' => 'TEXT NULL DEFAULT NULL',
            'country' => 'VARCHAR(100) NULL DEFAULT NULL',
            'country_code' => 'VARCHAR(10) NULL DEFAULT NULL',
            'room_id' => 'INT NULL DEFAULT NULL',
            'status' => "VARCHAR(20) NOT NULL DEFAULT 'active'",
            'updated_at' => 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        ];
        foreach ($messageColumns as $column => $definition) {
            if (!broadcast_message_column_exists($conn, 'broadcast_messages', $column)) {
                try {
                    $conn->query("ALTER TABLE broadcast_messages ADD COLUMN `{$column}` {$definition}");
                } catch (Throwable $e) {}
            }
        }

        if (!broadcast_message_index_exists($conn, 'broadcast_messages', 'idx_broadcast_messages_country')) {
            try {
                $conn->query('CREATE INDEX idx_broadcast_messages_country ON broadcast_messages (country)');
            } catch (Throwable $e) {}
        }
        if (!broadcast_message_index_exists($conn, 'broadcast_messages', 'idx_broadcast_messages_country_code')) {
            try {
                $conn->query('CREATE INDEX idx_broadcast_messages_country_code ON broadcast_messages (country_code)');
            } catch (Throwable $e) {}
        }

        $defaultExists = false;
        $defaultCheck = $conn->prepare("
            SELECT id
            FROM broadcast_message_settings
            WHERE setting_key = 'broadcast_message_coin_deduction'
            LIMIT 1
        ");
        if ($defaultCheck) {
            $defaultCheck->execute();
            $defaultResult = $defaultCheck->get_result();
            $defaultExists = $defaultResult instanceof mysqli_result && $defaultResult->num_rows > 0;
            $defaultCheck->close();
        }

        if (!$defaultExists) {
            $defaultInsert = $conn->prepare("
                INSERT INTO broadcast_message_settings (setting_key, setting_value, updated_by)
                VALUES ('broadcast_message_coin_deduction', '0', NULL)
            ");
            if ($defaultInsert) {
                $defaultInsert->execute();
                $defaultInsert->close();
            }
        }
    } catch (Throwable $e) {
        error_log('broadcast_message_ensure_schema failed: ' . $e->getMessage());
    }
}

function broadcast_message_base_url(): string
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $https ? 'https' : 'http';

    if ($host !== '') {
        return $scheme . '://' . $host;
    }

    if (strpos(__DIR__, '/swanstar/') !== false) {
        return 'https://swanstarvoice.online';
    }

    return 'https://swanstarvoice.online';
}

function broadcast_message_format_profile_url(?string $profileUrl): ?string
{
    $profileUrl = trim((string) $profileUrl);
    if ($profileUrl === '') {
        return null;
    }

    if (preg_match('/^https?:\/\//i', $profileUrl)) {
        return $profileUrl;
    }

    return rtrim(broadcast_message_base_url(), '/') . '/' . ltrim($profileUrl, '/');
}

function broadcast_message_get_coin_deduction(mysqli $conn): float
{
    broadcast_message_ensure_schema($conn);

    $stmt = $conn->prepare("
        SELECT setting_value
        FROM broadcast_message_settings
        WHERE setting_key = 'broadcast_message_coin_deduction'
        LIMIT 1
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    $value = 0.0;
    if ($result instanceof mysqli_result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $value = max(0, (float) ($row['setting_value'] ?? 0));
    }
    $stmt->close();

    return $value;
}

function broadcast_message_get_user_gold_coins(mysqli $conn, int $userId, bool $forUpdate = false): float
{
    $sql = 'SELECT gold_coins FROM user_coins WHERE user_id = ?';
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }
    $sql .= ' LIMIT 1';

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $coins = 0.0;
    if ($result instanceof mysqli_result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $coins = (float) ($row['gold_coins'] ?? 0);
    }
    $stmt->close();

    return $coins;
}

function broadcast_message_validate_can_send(
    mysqli $conn,
    int $userId,
    bool $forUpdate = false,
    ?float $availableCoins = null
): array {
    $required = broadcast_message_get_coin_deduction($conn);

    if ($required <= 0) {
        $available = $availableCoins ?? broadcast_message_get_user_gold_coins($conn, $userId, $forUpdate);

        return [
            'can_send' => false,
            'required_coins' => 0.0,
            'available_coins' => $available,
            'message' => 'Global broadcast requires coins. Broadcast cost is not configured.',
            'error_code' => 'broadcast_cost_not_configured',
        ];
    }

    $available = $availableCoins ?? broadcast_message_get_user_gold_coins($conn, $userId, $forUpdate);
    if ($available < $required) {
        $requiredFormatted = number_format($required, 2, '.', '');
        $availableFormatted = number_format($available, 2, '.', '');

        return [
            'can_send' => false,
            'required_coins' => $required,
            'available_coins' => $available,
            'message' => "Insufficient gold coins. Required: {$requiredFormatted}, Available: {$availableFormatted}",
            'error_code' => 'insufficient_coins',
        ];
    }

    return [
        'can_send' => true,
        'required_coins' => $required,
        'available_coins' => $available,
        'message' => 'OK',
        'error_code' => null,
    ];
}

function broadcast_message_deduct_coins(mysqli $conn, int $userId, float $amount): void
{
    if ($amount <= 0) {
        throw new Exception('Broadcast coin deduction must be greater than zero.');
    }

    $deductStmt = $conn->prepare('
        UPDATE user_coins
        SET gold_coins = gold_coins - ?, updated_at = NOW()
        WHERE user_id = ? AND gold_coins >= ?
    ');
    $deductStmt->bind_param('did', $amount, $userId, $amount);
    $deductStmt->execute();
    $affectedRows = $deductStmt->affected_rows;
    $deductStmt->close();

    if ($affectedRows === 0) {
        throw new Exception('Insufficient gold coins for broadcast.');
    }
}

function broadcast_message_set_coin_deduction(mysqli $conn, float $amount, ?int $updatedBy = null): void
{
    broadcast_message_ensure_schema($conn);

    $normalizedAmount = max(0, $amount);
    $stmt = $conn->prepare("
        INSERT INTO broadcast_message_settings (setting_key, setting_value, updated_by)
        VALUES ('broadcast_message_coin_deduction', ?, ?)
        ON DUPLICATE KEY UPDATE
            setting_value = VALUES(setting_value),
            updated_by = VALUES(updated_by),
            updated_at = NOW()
    ");
    $stringAmount = number_format($normalizedAmount, 2, '.', '');
    $stmt->bind_param('si', $stringAmount, $updatedBy);
    $stmt->execute();
    $stmt->close();
}

function broadcast_message_build_payload(array $row): array
{
    require_once __DIR__ . '/room_country_helper.php';

    $rawCountry = trim((string) ($row['country'] ?? ($row['resolved_country'] ?? ($row['user_country'] ?? ''))));
    $rawCountryCode = trim((string) ($row['country_code'] ?? ($row['resolved_country_code'] ?? '')));

    $country = '';
    $countryCode = '';
    if ($rawCountry !== '') {
        $country = room_normalize_country($rawCountry) ?: $rawCountry;
        $countryCode = $rawCountryCode !== '' ? strtoupper($rawCountryCode) : room_country_match_key($country);
    } elseif ($rawCountryCode !== '') {
        $countryCode = strtoupper($rawCountryCode);
        $country = room_normalize_country($countryCode) ?: $countryCode;
    }

    $userId = (int) ($row['user_id'] ?? 0);
    $roomId = isset($row['room_id']) && (int) $row['room_id'] > 0 ? (int) $row['room_id'] : null;

    $profileUrl = broadcast_message_format_profile_url($row['resolved_profile_url'] ?? ($row['sender_profile_url'] ?? ''));
    $senderName = (string) ($row['resolved_name'] ?? ($row['sender_name'] ?? ''));
    $username = (string) ($row['resolved_username'] ?? ($row['sender_username'] ?? ''));

    return [
        'id' => (int) ($row['id'] ?? 0),
        'broadcast_id' => (int) ($row['id'] ?? 0),
        'user_id' => $userId,
        'message' => (string) ($row['message'] ?? ''),
        'coins_deducted' => (float) ($row['coins_deducted'] ?? 0),
        'status' => (string) ($row['status'] ?? 'active'),
        'created_at' => (string) ($row['created_at'] ?? ''),
        'room_id' => $roomId,
        'country' => $country !== '' ? $country : null,
        'country_code' => $countryCode !== '' ? $countryCode : null,
        'sender_name' => $senderName,
        'username' => $username,
        'sender_profile_url' => $profileUrl,
        'profile_url' => $profileUrl,
        'sender' => [
            'user_id' => $userId,
            'username' => $username,
            'name' => $senderName,
            'profile_url' => $profileUrl,
            'country' => $country !== '' ? $country : null,
            'country_code' => $countryCode !== '' ? $countryCode : null,
        ],
    ];
}

function broadcast_message_fetch_recent(
    mysqli $conn,
    int $limit = 20,
    int $offset = 0,
    bool $activeOnly = true,
    ?string $country = null,
    ?string $countryCode = null
): array {
    broadcast_message_ensure_schema($conn);
    require_once __DIR__ . '/room_country_helper.php';

    $limit = max(1, min(100, $limit));
    $offset = max(0, $offset);
    $whereParts = [];
    if ($activeOnly) {
        $whereParts[] = "bm.status = 'active'";
    }

    $targetCountry = trim((string) ($country !== null && $country !== '' ? $country : $countryCode));
    if ($targetCountry !== '') {
        $aliases = room_country_sql_aliases($targetCountry);
        $escaped = [];
        foreach ($aliases as $alias) {
            $escaped[] = "'" . $conn->real_escape_string(strtolower($alias)) . "'";
        }
        $inList = implode(',', $escaped);
        $whereParts[] = "(
            LOWER(bm.country_code) IN ({$inList})
            OR LOWER(bm.country) IN ({$inList})
            OR LOWER(u.country) IN ({$inList})
            OR bm.country IS NULL
            OR bm.country = ''
            OR LOWER(bm.country) = 'global'
        )";
    }

    $where = $whereParts !== [] ? 'WHERE ' . implode(' AND ', $whereParts) : '';

    $sql = "
        SELECT
            bm.*,
            COALESCE(NULLIF(u.username, ''), bm.sender_username, '') AS resolved_username,
            COALESCE(NULLIF(u.name, ''), bm.sender_name, '') AS resolved_name,
            COALESCE(NULLIF(u.profile_url, ''), bm.sender_profile_url, '') AS resolved_profile_url,
            COALESCE(NULLIF(CONVERT(bm.country USING utf8mb4), ''), NULLIF(CONVERT(u.country USING utf8mb4), ''), '') AS resolved_country,
            COALESCE(NULLIF(CONVERT(bm.country_code USING utf8mb4), ''), '') AS resolved_country_code
        FROM broadcast_messages bm
        LEFT JOIN users u ON u.id = bm.user_id
        {$where}
        ORDER BY bm.id DESC
        LIMIT ? OFFSET ?
    ";

    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $fallbackSql = "SELECT bm.* FROM broadcast_messages bm {$where} ORDER BY bm.id DESC LIMIT ? OFFSET ?";
            $stmt = $conn->prepare($fallbackSql);
        }
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('ii', $limit, $offset);
        $stmt->execute();
        $result = $stmt->get_result();

        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = broadcast_message_build_payload($row);
        }
        $stmt->close();

        return $rows;
    } catch (Throwable $e) {
        error_log('broadcast_message_fetch_recent failed: ' . $e->getMessage());
        return [];
    }
}

/**
 * Push global flying message banner to all 3 realtime WebSocket daemons:
 * - /ws/rooms (port 28084)
 * - /ws/gifts (port 28085)
 * - /ws/seat  (port 28083)
 * Scoped by sender's country so all online users in that country receive it.
 */
function broadcast_message_push_global_flying(array $payload, ?string $country = null, ?string $countryCode = null): array
{
    require_once __DIR__ . '/websocket_push_helper.php';
    require_once __DIR__ . '/room_country_helper.php';

    $c = trim((string) ($country ?: ($payload['country'] ?? '')));
    $cc = trim((string) ($countryCode ?: ($payload['country_code'] ?? '')));
    if ($c !== '') {
        $c = room_normalize_country($c) ?: $c;
        if ($cc === '') {
            $cc = room_country_match_key($c);
        }
    } elseif ($cc !== '') {
        $cc = strtoupper($cc);
        $c = room_normalize_country($cc) ?: $cc;
    }

    $event = 'global_flying_message';

    $data = [
        'id' => (int) ($payload['id'] ?? ($payload['broadcast_id'] ?? 0)),
        'broadcast_id' => (int) ($payload['id'] ?? ($payload['broadcast_id'] ?? 0)),
        'message' => (string) ($payload['message'] ?? ''),
        'user_id' => (int) ($payload['user_id'] ?? 0),
        'room_id' => !empty($payload['room_id']) ? (int) $payload['room_id'] : null,
        'sender_name' => (string) ($payload['sender_name'] ?? ($payload['sender']['name'] ?? '')),
        'username' => (string) ($payload['username'] ?? ($payload['sender']['username'] ?? '')),
        'sender_profile_url' => (string) ($payload['sender_profile_url'] ?? ($payload['profile_url'] ?? ($payload['sender']['profile_url'] ?? ''))),
        'profile_url' => (string) ($payload['profile_url'] ?? ($payload['sender_profile_url'] ?? ($payload['sender']['profile_url'] ?? ''))),
        'country' => $c !== '' ? $c : null,
        'country_code' => $cc !== '' ? $cc : null,
    ];

    $extra = [
        'country' => $c !== '' ? $c : null,
        'country_code' => $cc !== '' ? $cc : null,
        'action' => $event,
    ];

    // Push to /ws/rooms (28084)
    $roomsOk = ws_push_event(ws_port('rooms'), $event, $data, $extra, 1500000);
    // Push to /ws/gifts (28085)
    $giftsOk = ws_push_event(ws_port('gifts'), $event, $data, $extra, 1500000);
    // Push to /ws/seat (28083)
    $seatsOk = ws_push_event(ws_port('seats'), $event, $data, $extra, 1500000);

    // Also push to legacy broadcast socket if active (port 8097)
    $legacyOk = broadcast_message_push_to_socket([
        'event' => $event,
        'country' => $c,
        'country_code' => $cc,
        'data' => $data,
    ]);

    return [
        'rooms' => $roomsOk,
        'gifts' => $giftsOk,
        'seats' => $seatsOk,
        'legacy' => $legacyOk,
        'any' => ($roomsOk || $giftsOk || $seatsOk || $legacyOk),
    ];
}

function broadcast_message_default_ws_port(): int
{
    return 18197;
}

function broadcast_message_internal_token(): string
{
    $env = getenv('BROADCAST_MESSAGE_WS_INTERNAL_TOKEN');
    if ($env !== false && trim($env) !== '') {
        return trim($env);
    }

    return '<CHANGE_ME>';
}

function broadcast_message_check_server(string $host = '127.0.0.1', ?int $port = null): bool
{
    $port = $port ?? broadcast_message_default_ws_port();
    $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
    if ($socket === false) {
        return false;
    }

    socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 1, 'usec' => 0]);
    socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, ['sec' => 1, 'usec' => 0]);
    $connected = @socket_connect($socket, $host, $port);
    socket_close($socket);

    return $connected !== false;
}

function broadcast_message_push_to_socket(array $eventData, string $host = '127.0.0.1', ?int $port = null): bool
{
    $port = $port ?? broadcast_message_default_ws_port();
    if (!broadcast_message_check_server($host, $port)) {
        return false;
    }

    try {
        $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        if ($socket === false) {
            throw new Exception('Socket creation failed');
        }

        socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 2, 'usec' => 0]);
        socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, ['sec' => 2, 'usec' => 0]);

        if (@socket_connect($socket, $host, $port) === false) {
            $error = socket_strerror(socket_last_error($socket));
            socket_close($socket);
            throw new Exception('Failed to connect to broadcast websocket: ' . $error);
        }

        $key = base64_encode(random_bytes(16));
        $queryString = '?internal=1';
        $handshake = "GET /{$queryString} HTTP/1.1\r\n" .
            "Host: {$host}:{$port}\r\n" .
            "Upgrade: websocket\r\n" .
            "Connection: Upgrade\r\n" .
            "Sec-WebSocket-Key: {$key}\r\n" .
            "Sec-WebSocket-Version: 13\r\n\r\n";

        if (@socket_write($socket, $handshake) === false) {
            socket_close($socket);
            throw new Exception('Failed to send WebSocket handshake');
        }

        $response = @socket_read($socket, 2048);
        if ($response === false || strpos($response, '101 Switching Protocols') === false) {
            socket_close($socket);
            throw new Exception('WebSocket handshake failed');
        }

        $payload = json_encode([
            'action' => 'broadcast_message',
            'token' => broadcast_message_internal_token(),
            'event' => $eventData['event'] ?? 'broadcast_message',
            'data' => $eventData['data'] ?? $eventData,
        ], JSON_UNESCAPED_SLASHES);

        $messageLength = strlen($payload);
        $maskingKey = random_bytes(4);
        $frame = chr(0x81);
        if ($messageLength < 126) {
            $frame .= chr(0x80 | $messageLength);
        } elseif ($messageLength < 65536) {
            $frame .= chr(0x80 | 126) . pack('n', $messageLength);
        } else {
            $frame .= chr(0x80 | 127) . pack('N', 0) . pack('N', $messageLength);
        }
        $frame .= $maskingKey;

        $maskedMessage = '';
        for ($i = 0; $i < $messageLength; $i++) {
            $maskedMessage .= $payload[$i] ^ $maskingKey[$i % 4];
        }
        $frame .= $maskedMessage;

        if (@socket_write($socket, $frame) === false) {
            socket_close($socket);
            throw new Exception('Failed to send broadcast WebSocket frame');
        }

        socket_close($socket);
        return true;
    } catch (Exception $e) {
        error_log('Broadcast message websocket push failed: ' . $e->getMessage());
        return false;
    }
}
