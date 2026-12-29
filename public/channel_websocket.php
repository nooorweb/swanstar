<?php
/**
 * CHANNEL WEBSOCKET SERVER
 * Real-time public channel chat with presence, typing, and moderation sync.
 */

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/channel_helper.php';
if (file_exists(__DIR__ . '/channel_chat_mute_helper.php')) {
    require_once __DIR__ . '/channel_chat_mute_helper.php';
}
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/ban_enforcement_helper.php';

use Ratchet\ConnectionInterface;
use Ratchet\Http\HttpServer;
use Ratchet\MessageComponentInterface;
use Ratchet\Server\IoServer;
use Ratchet\WebSocket\WsServer;

class ChannelWebSocket implements MessageComponentInterface
{
    private \SplObjectStorage $clients;
    private array $connections = [];
    private array $userConnectionIds = [];
    private ?mysqli $db = null;
    private array $dbConfig = [];
    private string $baseUrl = '';

    public function __construct()
    {
        $this->clients = new \SplObjectStorage();
        $this->initializeRuntime();
        $this->initializeDatabase();

        echo "📢 Channel WebSocket Server Started\n";
        echo "🌐 Base URL: {$this->baseUrl}\n";
    }

    private function initializeRuntime(): void
    {
        $this->baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: 'https://swanstarvoice.online/'), '/') . '/';
        $parts = parse_url($this->baseUrl);
        $_SERVER['HTTP_HOST'] = (string) ($parts['host'] ?? 'localhost');
        $_SERVER['HTTPS'] = (($parts['scheme'] ?? 'https') === 'https') ? 'on' : 'off';
    }

    private function initializeDatabase(): void
    {
        mysqli_report(MYSQLI_REPORT_OFF);

        $this->dbConfig = [
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'user' => getenv('DB_USER') ?: 'root',
            'pass' => getenv('DB_PASS') ?: '',
            'db' => getenv('DB_NAME') ?: 'swanstar_api',
            'port' => (int) (getenv('DB_PORT') ?: 3306),
            'socket' => getenv('DB_SOCKET') ?: '',
        ];

        $this->db = $this->connectDatabase();
        if (!$this->db) {
            throw new RuntimeException('Unable to connect to database for channel websocket');
        }

        channel_ensure_schema($this->db);
        echo "🗄️ Channel database connected ({$this->dbConfig['db']})\n";
    }

    private function connectDatabase(): ?mysqli
    {
        $attempts = [];
        $attempts[] = [$this->dbConfig['host'], $this->dbConfig['socket'] ?: null];
        if ($this->dbConfig['host'] === 'localhost' || $this->dbConfig['host'] === '127.0.0.1') {
            $attempts[] = ['127.0.0.1', null];
            $attempts[] = ['localhost', '/var/run/mysqld/mysqld.sock'];
            $attempts[] = ['127.0.0.1', '/var/run/mysqld/mysqld.sock'];
        }

        foreach ($attempts as [$host, $socket]) {
            $conn = mysqli_init();
            if (!$conn) {
                continue;
            }

            $connected = @mysqli_real_connect(
                $conn,
                $host,
                $this->dbConfig['user'],
                $this->dbConfig['pass'],
                $this->dbConfig['db'],
                $this->dbConfig['port'],
                $socket
            );

            if ($connected && $conn->connect_errno === 0) {
                $conn->query("SET SESSION wait_timeout = 28800");
                $conn->query("SET SESSION interactive_timeout = 28800");
                return $conn;
            }

            $conn->close();
        }

        return null;
    }

    private function ensureDatabase(): void
    {
        if (!$this->db || !$this->db->ping()) {
            echo "⚠️ Channel DB connection lost, reconnecting...\n";
            $this->db = $this->connectDatabase();
            if (!$this->db) {
                throw new RuntimeException('Database reconnection failed');
            }
            channel_ensure_schema($this->db);
        }
    }

    private function connectionId(ConnectionInterface $conn): string
    {
        return spl_object_hash($conn);
    }

    /** @return bool true if rejected */
    private function rejectIfBanned(ConnectionInterface $conn, int $userId, string $deviceId = ''): bool
    {
        if (!($this->db instanceof mysqli) || !function_exists('ban_enforce_check')) {
            return false;
        }
        $payload = ban_enforce_check($this->db, $userId, $deviceId !== '' ? $deviceId : null);
        if ($payload === null) {
            return false;
        }
        $payload = ban_enforce_ws_payload($payload);
        ban_enforce_ws_reject(
            static function ($json) use ($conn) {
                $conn->send($json);
            },
            static function () use ($conn) {
                $conn->close();
            },
            $payload
        );
        $connId = $this->connectionId($conn);
        unset($this->connections[$connId]);
        return true;
    }

    private function parseQuery(ConnectionInterface $conn): array
    {
        $request = $conn->httpRequest;
        $queryString = $request->getUri()->getQuery();
        parse_str($queryString, $params);
        return is_array($params) ? $params : [];
    }

    private function publicWsPort(): int
    {
        $env = (int) (getenv('CHANNEL_WS_PORT') ?: 9094);
        if ($env === 29094 || $env === 19094) {
            return 9094;
        }
        if ($env > 20000 && $env < 40000) {
            return $env - 20000;
        }
        return $env > 0 ? $env : 9094;
    }

    private function bindAuthenticatedUser(string $connId, ConnectionInterface $conn, array $user): void
    {
        $prev = (int) ($this->connections[$connId]['user_id'] ?? 0);
        if ($prev > 0 && $prev !== (int) $user['id'] && isset($this->userConnectionIds[$prev])) {
            $this->userConnectionIds[$prev] = array_values(array_filter(
                $this->userConnectionIds[$prev],
                static fn(string $existingConnId): bool => $existingConnId !== $connId
            ));
        }

        $channels = $this->getJoinedChannelIds((int) $user['id']);
        $this->connections[$connId] = [
            'connection' => $conn,
            'user_id' => (int) $user['id'],
            'username' => $user['username'],
            'name' => $user['name'],
            'profile_url' => $user['profile_url'],
            'channels' => $channels,
        ];
        $this->userConnectionIds[(int) $user['id']][] = $connId;
        $this->userConnectionIds[(int) $user['id']] = array_values(array_unique($this->userConnectionIds[(int) $user['id']]));

        $this->sendSuccess($conn, 'Connected to channel websocket', [
            'event' => 'channel:connected',
            'data' => [
                'user' => $user,
                'joined_channel_ids' => $channels,
                'ws_port' => $this->publicWsPort(),
            ],
        ]);
    }

    private function authenticateUser(int $userId): ?array
    {
        $this->ensureDatabase();

        if ($userId <= 0) {
            return null;
        }

        $stmt = $this->db->prepare("
            SELECT id, unique_user_id, username, name, profile_url, api_token
            FROM users
            WHERE id = ? OR unique_user_id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $userIdStr = (string) $userId;
        $stmt->bind_param('is', $userId, $userIdStr);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        if (!$user) {
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'unique_user_id' => $user['unique_user_id'] ?? null,
            'username' => trim((string) ($user['username'] ?? '')) !== '' ? (string) $user['username'] : (string) ($user['name'] ?? 'User'),
            'name' => trim((string) ($user['name'] ?? '')) !== '' ? (string) $user['name'] : (string) ($user['username'] ?? 'User'),
            'profile_url' => !empty($user['profile_url']) ? $this->absoluteUrl((string) $user['profile_url']) : null,
            'api_token' => (string) $user['api_token'],
        ];
    }

    private function absoluteUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        if (preg_match('/^https?:\/\//i', $path)) {
            return $path;
        }
        return $this->baseUrl . ltrim($path, '/');
    }

    private function getJoinedChannelIds(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT channel_id
            FROM channel_members
            WHERE user_id = ? AND is_active = 1
        ");
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $channelIds = [];
        while ($row = $result->fetch_assoc()) {
            $channelIds[] = (int) $row['channel_id'];
        }
        $stmt->close();
        return $channelIds;
    }

    private function isMember(int $channelId, int $userId): bool
    {
        return channel_member_role($this->db, $channelId, $userId) !== null;
    }

    private function requireMember(ConnectionInterface $conn, int $channelId, int $userId): bool
    {
        if (!$this->isMember($channelId, $userId)) {
            $this->sendError($conn, 'Join this channel first');
            return false;
        }
        return true;
    }

    private function fetchChannel(int $channelId, int $viewerUserId): ?array
    {
        return channel_fetch_channel_dashboard($this->db, $channelId, $viewerUserId);
    }

    private function formatMessage(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['channel_id'] = (int) $row['channel_id'];
        $row['sender_id'] = (int) $row['sender_id'];
        $row['media_duration'] = $row['media_duration'] !== null ? (int) $row['media_duration'] : null;
        $row['file_url'] = !empty($row['file_path']) ? $this->absoluteUrl((string) $row['file_path']) : null;
        $row['profile_url'] = !empty($row['profile_url']) ? $this->absoluteUrl((string) $row['profile_url']) : null;
        if (!empty($row['metadata_json']) && !isset($row['metadata'])) {
            $decoded = json_decode((string) $row['metadata_json'], true);
            $row['metadata'] = is_array($decoded) ? $decoded : null;
        }
        return $row;
    }

    private function fetchMessageById(int $messageId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT
                msg.*,
                u.username,
                COALESCE(NULLIF(u.name, ''), u.username) AS display_name,
                u.profile_url
            FROM channel_messages msg
            JOIN users u ON u.id = msg.sender_id
            WHERE msg.id = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $messageId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        return $row ? $this->formatMessage($row) : null;
    }

    private function updateConnectionChannels(string $connId, int $userId): void
    {
        if (!isset($this->connections[$connId])) {
            return;
        }
        $this->connections[$connId]['channels'] = $this->getJoinedChannelIds($userId);
    }

    private function subscribeChannel(string $connId, int $channelId): void
    {
        if (!isset($this->connections[$connId])) {
            return;
        }
        if (!in_array($channelId, $this->connections[$connId]['channels'], true)) {
            $this->connections[$connId]['channels'][] = $channelId;
        }
    }

    private function unsubscribeChannel(string $connId, int $channelId): void
    {
        if (!isset($this->connections[$connId])) {
            return;
        }
        $this->connections[$connId]['channels'] = array_values(array_filter(
            $this->connections[$connId]['channels'],
            static fn(int $existingId): bool => $existingId !== $channelId
        ));
    }

    private function sendSuccess(ConnectionInterface $conn, string $message, array $payload = []): void
    {
        $conn->send(json_encode(array_merge([
            'status' => 'success',
            'message' => $message,
        ], $payload), JSON_UNESCAPED_SLASHES));
    }

    private function sendError(ConnectionInterface $conn, string $message, array $payload = []): void
    {
        $conn->send(json_encode(array_merge([
            'status' => 'error',
            'message' => $message,
        ], $payload), JSON_UNESCAPED_SLASHES));
    }

    private function broadcastToChannel(int $channelId, array $payload, ?ConnectionInterface $excludeConnection = null): void
    {
        $excludedId = $excludeConnection ? $this->connectionId($excludeConnection) : null;

        foreach ($this->connections as $connId => $info) {
            if ($excludedId !== null && $connId === $excludedId) {
                continue;
            }
            if (!in_array($channelId, $info['channels'], true)) {
                continue;
            }

            try {
                $info['connection']->send(json_encode($payload, JSON_UNESCAPED_SLASHES));
            } catch (\Throwable $e) {
                echo "❌ Channel broadcast failed for {$connId}: {$e->getMessage()}\n";
            }
        }
    }

    private function broadcastPresence(int $channelId, int $userId, string $state, ?ConnectionInterface $excludeConnection = null): void
    {
        $this->broadcastToChannel($channelId, [
            'event' => 'channel:user_status',
            'data' => [
                'channel_id' => $channelId,
                'user_id' => $userId,
                'status' => $state,
            ],
        ], $excludeConnection);
    }

    public function onOpen(ConnectionInterface $conn): void
    {
        $this->clients->attach($conn);
        $connId = $this->connectionId($conn);

        try {
            $params = $this->parseQuery($conn);
            $userId = (int) ($params['user_id'] ?? $params['userId'] ?? $params['unique_user_id'] ?? 0);

            $this->ensureDatabase();
            if ($userId > 0 && function_exists('unique_id_resolve_user_id')) {
                $userId = unique_id_resolve_user_id($this->db, $userId);
            }

            $user = $this->authenticateUser($userId);
            if ($user) {
                $deviceId = ban_enforce_normalize_device_id(
                    (string) ($params['device_id'] ?? $params['deviceId'] ?? '')
                );
                if ($this->rejectIfBanned($conn, (int) $user['id'], $deviceId)) {
                    return;
                }
                if ($deviceId !== '' && $this->db instanceof mysqli) {
                    if (!function_exists('session_device_conflict') && is_file(__DIR__ . '/session_auth_helper.php')) {
                        require_once __DIR__ . '/session_auth_helper.php';
                    }
                    $enforceSingle = function_exists('session_is_single_device_enforced') ? session_is_single_device_enforced($this->db) : true;
                    if ($enforceSingle && function_exists('session_device_conflict')) {
                        $uid = (int) $user['id'];
                        $chkDev = $this->db->prepare('SELECT last_device_id FROM users WHERE id = ? LIMIT 1');
                        if ($chkDev) {
                            $chkDev->bind_param('i', $uid);
                            $chkDev->execute();
                            $dRow = $chkDev->get_result()->fetch_assoc();
                            $chkDev->close();
                            $activeDev = trim((string) ($dRow['last_device_id'] ?? ''));
                            if (session_device_conflict($this->db, $activeDev, $deviceId)) {
                                echo "⛔ Rejecting replaced device connection on /ws/channel user={$uid} dev={$deviceId} active={$activeDev}\n";
                                $conn->send(json_encode([
                                    'event' => 'session_replaced',
                                    'action' => 'force_logout',
                                    'code' => 'session_replaced',
                                    'user_id' => $uid,
                                    'message' => defined('SESSION_REPLACED_MESSAGE') ? SESSION_REPLACED_MESSAGE : 'Someone has logged in with another device',
                                ], JSON_UNESCAPED_UNICODE));
                                $conn->close();
                                return;
                            }
                        }
                    }
                }
                $this->bindAuthenticatedUser($connId, $conn, $user);
                if ($deviceId !== '' && isset($this->connections[$connId])) {
                    $this->connections[$connId]['device_id'] = $deviceId;
                }
                echo "🔗 Channel connection open for user {$user['id']} ({$connId})\n";
                return;
            }

            $this->connections[$connId] = [
                'connection' => $conn,
                'user_id' => 0,
                'username' => '',
                'name' => '',
                'profile_url' => null,
                'channels' => [],
            ];
            $this->sendSuccess($conn, 'Connected to channel websocket', [
                'event' => 'channel:connected',
                'data' => [
                    'user' => null,
                    'joined_channel_ids' => [],
                    'ws_port' => $this->publicWsPort(),
                    'need_auth' => true,
                ],
            ]);
            echo "🔗 Channel connection open pending auth ({$connId})\n";
        } catch (\Throwable $e) {
            $this->sendError($conn, 'Connection failed: ' . $e->getMessage());
            $conn->close();
        }
    }

    public function onMessage(ConnectionInterface $from, $msg): void
    {
        $connId = $this->connectionId($from);
        if (!isset($this->connections[$connId])) {
            $this->sendError($from, 'User not authenticated');
            return;
        }

        try {
            $this->ensureDatabase();
            $payload = json_decode((string) $msg, true);
            if (!is_array($payload)) {
                $this->sendError($from, 'Invalid JSON payload');
                return;
            }

            $action = strtolower(trim((string) ($payload['action'] ?? '')));
            $userId = (int) $this->connections[$connId]['user_id'];
            $deviceId = ban_enforce_normalize_device_id(
                (string) ($payload['device_id'] ?? $payload['deviceId']
                    ?? ($this->connections[$connId]['device_id'] ?? ''))
            );

            if ($userId <= 0) {
                $tryId = (int) ($payload['user_id'] ?? $payload['userId'] ?? $payload['unique_user_id'] ?? 0);
                if ($tryId > 0) {
                    $user = $this->authenticateUser($tryId);
                    if ($user) {
                        if ($this->rejectIfBanned($from, (int) $user['id'], $deviceId)) {
                            return;
                        }
                        $this->bindAuthenticatedUser($connId, $from, $user);
                        $userId = (int) $user['id'];
                        if ($deviceId !== '') {
                            $this->connections[$connId]['device_id'] = $deviceId;
                        }
                        echo "🔐 Channel auth completed for user {$userId} ({$connId})\n";
                        if (in_array($action, ['auth', 'authenticate', 'connect', 'join', 'login', ''], true)) {
                            return;
                        }
                    }
                }
            }

            if ($action !== 'ping' && ($userId > 0 || $deviceId !== '')) {
                if ($this->rejectIfBanned($from, $userId, $deviceId)) {
                    return;
                }
            }

            if ($userId <= 0 && !in_array($action, ['ping', 'auth', 'authenticate', 'connect', 'join', 'login'], true)) {
                $this->sendError($from, 'user_id is required');
                return;
            }

            switch ($action) {
                case 'auth':
                case 'authenticate':
                case 'connect':
                case 'join':
                case 'login':
                    if ($userId <= 0) {
                        $this->sendError($from, 'user_id is required');
                    }
                    break;

                case 'ping':
                    $this->sendSuccess($from, 'pong', [
                        'event' => 'pong',
                        'timestamp' => date('c'),
                    ]);
                    break;

                case 'list_channels':
                    $this->sendSuccess($from, 'Channels fetched successfully', [
                        'event' => 'channels:list',
                        'data' => [
                            'channels' => array_values(array_filter(
                                channel_fetch_channels($this->db, $userId),
                                static fn(array $channel): bool => (int) $channel['is_active'] === 1
                            )),
                        ],
                    ]);
                    break;

                case 'get_channel':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    if ($channelId <= 0) {
                        $this->sendError($from, 'channel_id is required');
                        return;
                    }
                    if (!$this->requireMember($from, $channelId, $userId)) {
                        return;
                    }
                    channel_touch_member($this->db, $channelId, $userId);
                    $this->subscribeChannel($connId, $channelId);
                    $channel = $this->fetchChannel($channelId, $userId);
                    $this->sendSuccess($from, 'Channel fetched successfully', [
                        'event' => 'channel:detail',
                        'data' => [
                            'channel' => $channel,
                        ],
                    ]);
                    break;

                case 'join_channel':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    if ($channelId <= 0) {
                        $this->sendError($from, 'channel_id is required');
                        return;
                    }

                    $channel = $this->fetchChannel($channelId, $userId);
                    if (!$channel) {
                        $this->sendError($from, 'Channel not found');
                        return;
                    }
                    if ((int) $channel['is_active'] !== 1) {
                        $this->sendError($from, 'This channel is currently disabled');
                        return;
                    }

                    $existingRole = channel_member_role($this->db, $channelId, $userId);
                    channel_join_member($this->db, $channelId, $userId, $existingRole ?: 'member');
                    channel_touch_member($this->db, $channelId, $userId);
                    $this->updateConnectionChannels($connId, $userId);

                    if ($existingRole === null) {
                        channel_log_activity($this->db, $channelId, 'joined_channel', $userId, null, null, [
                            'source' => 'websocket',
                        ]);
                    }

                    $channel = $this->fetchChannel($channelId, $userId);
                    $this->sendSuccess($from, 'Channel joined successfully', [
                        'event' => 'channel:joined',
                        'data' => [
                            'channel' => $channel,
                        ],
                    ]);

                    $this->broadcastToChannel($channelId, [
                        'event' => 'channel:member_joined',
                        'data' => [
                            'channel_id' => $channelId,
                            'user_id' => $userId,
                            'members' => channel_fetch_members($this->db, $channelId),
                        ],
                    ], $from);
                    $this->broadcastPresence($channelId, $userId, 'online', $from);
                    break;

                case 'leave_channel':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    if ($channelId <= 0) {
                        $this->sendError($from, 'channel_id is required');
                        return;
                    }
                    if (!$this->requireMember($from, $channelId, $userId)) {
                        return;
                    }

                    $stmt = $this->db->prepare("
                        UPDATE channel_members
                        SET is_active = 0, last_seen_at = NOW()
                        WHERE channel_id = ? AND user_id = ?
                    ");
                    if (!$stmt) {
                        $this->sendError($from, 'Database error');
                        return;
                    }
                    $stmt->bind_param('ii', $channelId, $userId);
                    $stmt->execute();
                    $stmt->close();

                    channel_log_activity($this->db, $channelId, 'left_channel', $userId, null, null, [
                        'source' => 'websocket',
                    ]);

                    $this->unsubscribeChannel($connId, $channelId);
                    $this->sendSuccess($from, 'Channel left successfully', [
                        'event' => 'channel:left',
                        'data' => [
                            'channel_id' => $channelId,
                        ],
                    ]);

                    $this->broadcastToChannel($channelId, [
                        'event' => 'channel:member_left',
                        'data' => [
                            'channel_id' => $channelId,
                            'user_id' => $userId,
                            'members' => channel_fetch_members($this->db, $channelId),
                        ],
                    ], $from);
                    break;

                case 'subscribe_channel':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    if ($channelId <= 0) {
                        $this->sendError($from, 'channel_id is required');
                        return;
                    }
                    if (!$this->requireMember($from, $channelId, $userId)) {
                        return;
                    }
                    $this->subscribeChannel($connId, $channelId);
                    channel_touch_member($this->db, $channelId, $userId);
                    $this->sendSuccess($from, 'Subscribed to channel successfully', [
                        'event' => 'channel:subscribed',
                        'data' => [
                            'channel_id' => $channelId,
                        ],
                    ]);
                    $this->broadcastPresence($channelId, $userId, 'online', $from);
                    break;

                case 'unsubscribe_channel':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    if ($channelId <= 0) {
                        $this->sendError($from, 'channel_id is required');
                        return;
                    }
                    $this->unsubscribeChannel($connId, $channelId);
                    $this->sendSuccess($from, 'Unsubscribed from channel successfully', [
                        'event' => 'channel:unsubscribed',
                        'data' => [
                            'channel_id' => $channelId,
                        ],
                    ]);
                    break;

                case 'get_messages':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    $limit = max(1, min((int) ($payload['limit'] ?? 100), 200));
                    $offset = max(0, (int) ($payload['offset'] ?? 0));
                    if ($channelId <= 0) {
                        $this->sendError($from, 'channel_id is required');
                        return;
                    }
                    if (!$this->requireMember($from, $channelId, $userId)) {
                        return;
                    }
                    $this->subscribeChannel($connId, $channelId);
                    channel_touch_member($this->db, $channelId, $userId);
                    $this->sendSuccess($from, 'Messages fetched successfully', [
                        'event' => 'channel:messages',
                        'data' => [
                            'channel_id' => $channelId,
                            'messages' => channel_fetch_messages($this->db, $channelId, $limit, $offset),
                            'limit' => $limit,
                            'offset' => $offset,
                        ],
                    ]);
                    break;

                case 'send_message':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    $messageType = strtolower(trim((string) ($payload['message_type'] ?? 'text')));
                    $message = trim((string) ($payload['message'] ?? ''));
                    $filePath = trim((string) ($payload['file_path'] ?? ''));
                    $mediaDuration = isset($payload['media_duration']) ? (int) $payload['media_duration'] : null;
                    $metadata = $payload['metadata'] ?? null;

                    if ($channelId <= 0) {
                        $this->sendError($from, 'channel_id is required');
                        return;
                    }
                    if (!in_array($messageType, ['text', 'image', 'voice', 'file'], true)) {
                        $this->sendError($from, 'Invalid message_type');
                        return;
                    }
                    if (!$this->requireMember($from, $channelId, $userId)) {
                        return;
                    }
                    if ($messageType === 'text' && $message === '') {
                        $this->sendError($from, 'message is required for text messages');
                        return;
                    }
                    if ($messageType !== 'text' && $message === '' && $filePath === '') {
                        $this->sendError($from, 'Provide a file_path or caption for media messages');
                        return;
                    }

                    $metadataJson = null;
                    if (is_array($metadata)) {
                        $metadataJson = json_encode($metadata, JSON_UNESCAPED_SLASHES);
                    } elseif (is_string($metadata) && trim($metadata) !== '') {
                        $metadataJson = trim($metadata);
                    }

                    $stmt = $this->db->prepare("
                        INSERT INTO channel_messages
                            (channel_id, sender_id, message, message_type, file_path, media_duration, metadata_json)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    if (!$stmt) {
                        $this->sendError($from, 'Database error while saving message');
                        return;
                    }
                    $durationValue = ($mediaDuration !== null && $mediaDuration > 0) ? $mediaDuration : null;
                    $dbFilePath = $filePath !== '' ? $filePath : null;
                    $stmt->bind_param('iisssis', $channelId, $userId, $message, $messageType, $dbFilePath, $durationValue, $metadataJson);
                    $stmt->execute();
                    $messageId = (int) $stmt->insert_id;
                    $stmt->close();

                    channel_touch_member($this->db, $channelId, $userId);
                    $this->subscribeChannel($connId, $channelId);

                    channel_log_activity($this->db, $channelId, 'sent_message', $userId, null, null, [
                        'source' => 'websocket',
                        'message_id' => $messageId,
                        'message_type' => $messageType,
                    ]);

                    $messageRow = $this->fetchMessageById($messageId);
                    $channel = $this->fetchChannel($channelId, $userId);

                    $this->sendSuccess($from, 'Message sent successfully', [
                        'event' => 'channel:message_sent',
                        'data' => [
                            'channel_id' => $channelId,
                            'message' => $messageRow,
                            'channel' => $channel,
                        ],
                    ]);

                    $this->broadcastToChannel($channelId, [
                        'event' => 'channel:message_created',
                        'data' => [
                            'channel_id' => $channelId,
                            'message' => $messageRow,
                        ],
                    ], $from);
                    break;

                case 'typing_start':
                case 'typing_stop':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    if ($channelId <= 0 || !$this->requireMember($from, $channelId, $userId)) {
                        return;
                    }
                    $this->broadcastToChannel($channelId, [
                        'event' => 'channel:typing',
                        'data' => [
                            'channel_id' => $channelId,
                            'user_id' => $userId,
                            'username' => $this->connections[$connId]['username'],
                            'is_typing' => ($action === 'typing_start'),
                        ],
                    ], $from);
                    break;

                case 'mark_seen':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    if ($channelId <= 0 || !$this->requireMember($from, $channelId, $userId)) {
                        return;
                    }
                    channel_touch_member($this->db, $channelId, $userId);
                    $this->broadcastPresence($channelId, $userId, 'online', $from);
                    $this->sendSuccess($from, 'Presence updated successfully', [
                        'event' => 'channel:seen',
                        'data' => [
                            'channel_id' => $channelId,
                            'user_id' => $userId,
                        ],
                    ]);
                    break;

                case 'delete_message':
                    $channelId = (int) ($payload['channel_id'] ?? 0);
                    $messageId = (int) ($payload['message_id'] ?? 0);
                    if ($channelId <= 0 || $messageId <= 0) {
                        $this->sendError($from, 'channel_id and message_id are required');
                        return;
                    }
                    if (!$this->requireMember($from, $channelId, $userId)) {
                        return;
                    }

                    $role = channel_member_role($this->db, $channelId, $userId) ?? 'member';
                    $stmt = $this->db->prepare("
                        SELECT sender_id
                        FROM channel_messages
                        WHERE id = ? AND channel_id = ? AND is_deleted = 0
                        LIMIT 1
                    ");
                    if (!$stmt) {
                        $this->sendError($from, 'Database error');
                        return;
                    }
                    $stmt->bind_param('ii', $messageId, $channelId);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $messageRow = $result ? $result->fetch_assoc() : null;
                    $stmt->close();

                    if (!$messageRow) {
                        $this->sendError($from, 'Message not found');
                        return;
                    }
                    if ((int) $messageRow['sender_id'] !== $userId && $role !== 'admin') {
                        $this->sendError($from, 'You are not allowed to delete this message');
                        return;
                    }

                    $stmt = $this->db->prepare("
                        UPDATE channel_messages
                        SET is_deleted = 1, deleted_at = NOW()
                        WHERE id = ? AND channel_id = ?
                    ");
                    if (!$stmt) {
                        $this->sendError($from, 'Database error');
                        return;
                    }
                    $stmt->bind_param('ii', $messageId, $channelId);
                    $stmt->execute();
                    $stmt->close();

                    channel_log_activity($this->db, $channelId, 'message_deleted', $userId, null, null, [
                        'source' => 'websocket',
                        'message_id' => $messageId,
                    ]);

                    $this->sendSuccess($from, 'Message deleted successfully', [
                        'event' => 'channel:message_deleted',
                        'data' => [
                            'channel_id' => $channelId,
                            'message_id' => $messageId,
                        ],
                    ]);
                    $this->broadcastToChannel($channelId, [
                        'event' => 'channel:message_deleted',
                        'data' => [
                            'channel_id' => $channelId,
                            'message_id' => $messageId,
                            'deleted_by' => $userId,
                        ],
                    ], $from);
                    break;

                default:
                    $this->sendError($from, 'Unknown action: ' . $action);
                    break;
            }
        } catch (\Throwable $e) {
            $this->sendError($from, 'WebSocket error: ' . $e->getMessage());
        }
    }

    public function onClose(ConnectionInterface $conn): void
    {
        $connId = $this->connectionId($conn);
        if (isset($this->connections[$connId])) {
            $userId = (int) $this->connections[$connId]['user_id'];
            $channels = $this->connections[$connId]['channels'];

            if ($userId > 0) {
                foreach ($channels as $channelId) {
                    $this->broadcastPresence((int) $channelId, $userId, 'offline', $conn);
                }

                if (isset($this->userConnectionIds[$userId])) {
                    $this->userConnectionIds[$userId] = array_values(array_filter(
                        $this->userConnectionIds[$userId],
                        static fn(string $existingConnId): bool => $existingConnId !== $connId
                    ));
                    if (empty($this->userConnectionIds[$userId])) {
                        unset($this->userConnectionIds[$userId]);
                    }
                }
            }

            unset($this->connections[$connId]);
        }

        $this->clients->detach($conn);
        echo "❌ Channel connection closed: {$connId}\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e): void
    {
        echo "❌ Channel socket error: {$e->getMessage()}\n";
        $conn->close();
    }
}

echo "🚀 Starting Channel WebSocket Server...\n";

$defaultPort = 59094;
$port = (int) (getenv('CHANNEL_WS_PORT') ?: $defaultPort);

require_once __DIR__ . '/websocket_keepalive_helper.php';
require_once __DIR__ . '/backend_gate.php';
$channelWs = new ChannelWebSocket();
$channelGate = new BackendGateWs($channelWs);

$server = IoServer::factory(
    new HttpServer(
        new WsServer($channelGate)
    ),
    $port
);

backend_gate_arm($server, $channelGate);
ws_register_keepalive($server, $channelWs, 45.0);

echo "✅ Channel WebSocket Server running on port {$port}\n";
echo "📡 Use ws://localhost:{$port}?user_id=ID for connections\n";
echo "💓 Keepalive ping: every 45s\n";

$server->run();
