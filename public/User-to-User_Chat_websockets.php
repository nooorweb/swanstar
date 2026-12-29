<?php
/**
 * USER-TO-USER CHAT WEBSOCKET SERVER
 * Real-time direct messaging between users using WebSockets
 * Port: 8088
 */

require_once 'vendor/autoload.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/fcm_config.php';
require_once __DIR__ . '/fcm_send_helper.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/chat_realtime_helper.php';
require_once __DIR__ . '/friend_helpers.php';
require_once __DIR__ . '/ban_enforcement_helper.php';
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class UserChatWebSocket implements MessageComponentInterface
{
    protected $clients;
    protected $userConnections;
    protected $conn; // Database connection
    protected $dbConfig;
    protected $loop = null;
    protected $pendingOffline = [];
    protected $offlineGraceSeconds = 180;

    public function __construct($loop = null)
    {
        $this->clients = new \SplObjectStorage;
        $this->userConnections = [];
        $this->conn = null;
        $this->loop = $loop;
        $this->initializeDatabase();
        if ($this->conn instanceof mysqli) {
            chat_ensure_presence_table($this->conn);
        }

        echo "💬 User Chat WebSocket Server Started\n";
        $listenPort = (int) (getenv('CHAT_WS_PORT') ?: 8088);
        echo "📡 Listening on port {$listenPort}\n";
    }

    public function setLoop($loop): void
    {
        $this->loop = $loop;
        if ($this->loop && method_exists($this->loop, 'addPeriodicTimer')) {
            $this->loop->addPeriodicTimer(5, function () {
                $this->processOfflineGrace();
            });
        }
    }

    /**
     * Initialize database connection
     */
    private function initializeDatabase()
    {
        try {
            include __DIR__ . '/websocket_config.php';
            $this->dbConfig = [
                'host' => $host,
                'user' => $user,
                'pass' => $pass,
                'db' => $db,
            ];
            $this->conn = $conn;
            $this->ensureDatabaseSelected();
            echo "✅ Database connection established (db={$db})\n";
        } catch (Throwable $e) {
            echo "❌ Database connection failed: " . $e->getMessage() . "\n";
            $this->conn = null;
        }
    }

    private function ensureDatabaseSelected(): void
    {
        $dbName = (string) ($this->dbConfig['db'] ?? '');
        if ($dbName === '') {
            throw new RuntimeException('No database selected (DB_NAME empty)');
        }
        if (!$this->conn instanceof mysqli) {
            throw new RuntimeException('Database connection missing');
        }
        if (!$this->conn->select_db($dbName)) {
            throw new RuntimeException('Cannot select database: ' . $dbName);
        }
        $this->conn->set_charset('utf8mb4');
    }

    /**
     * Connect to database
     */
    private function connectDatabase()
    {
        $host = (string) ($this->dbConfig['host'] ?? '127.0.0.1');
        if (str_starts_with($host, 'p:')) {
            $host = substr($host, 2);
        }

        $this->conn = new mysqli(
            $host,
            $this->dbConfig['user'],
            $this->dbConfig['pass'],
            $this->dbConfig['db']
        );

        if ($this->conn->connect_error) {
            throw new Exception("Database connection failed: " . $this->conn->connect_error);
        }

        $this->ensureDatabaseSelected();
        $this->conn->query("SET SESSION wait_timeout = 28800");
        $this->conn->query("SET SESSION interactive_timeout = 28800");
    }

    /**
     * Check and reconnect to database if needed
     */
    private function checkDatabaseConnection()
    {
        try {
            if (!$this->conn || !$this->conn->ping()) {
                echo "⚠️ Database connection lost, reconnecting...\n";
                $this->connectDatabase();
                echo "✅ Database reconnected successfully\n";
                return;
            }
            $this->ensureDatabaseSelected();
        } catch (Exception $e) {
            echo "❌ Database reconnect failed: " . $e->getMessage() . "\n";
            sleep(1);
            $this->connectDatabase();
        }
    }

    /**
     * Safe database query with auto-reconnect
     */
    private function safeQuery($sql, $params = [])
    {
        $maxRetries = 3;
        $retryCount = 0;

        while ($retryCount < $maxRetries) {
            try {
                $this->checkDatabaseConnection();

                if (!empty($params)) {
                    $stmt = $this->conn->prepare($sql);
                    if (!$stmt) {
                        throw new Exception("Prepare failed: " . $this->conn->error);
                    }

                    // Bind parameters
                    $types = '';
                    $values = [];
                    foreach ($params as $param) {
                        if (is_int($param)) {
                            $types .= 'i';
                        } elseif (is_float($param)) {
                            $types .= 'd';
                        } elseif (is_string($param)) {
                            $types .= 's';
                        } else {
                            $types .= 'b'; // blob
                        }
                        $values[] = $param;
                    }

                    if (!empty($types)) {
                        $stmt->bind_param($types, ...$values);
                    }

                    $stmt->execute();
                    return $stmt;
                } else {
                    $result = $this->conn->query($sql);
                    if (!$result) {
                        throw new Exception("Query failed: " . $this->conn->error);
                    }
                    return $result;
                }
            } catch (Exception $e) {
                $retryCount++;
                echo "❌ Query failed (attempt $retryCount): " . $e->getMessage() . "\n";

                if ($retryCount >= $maxRetries) {
                    throw $e;
                }

                // Reconnect and retry
                sleep(1);
                $this->connectDatabase();
            }
        }
    }

    public function onOpen(ConnectionInterface $conn)
    {
        $this->clients->attach($conn);
        $connId = $this->getConnectionId($conn);

        // ✅ Extract query parameters
        try {
            $request = $conn->httpRequest;
            $queryString = $request->getUri()->getQuery();
            parse_str($queryString, $params);

            $rawUser = $params['user_id'] ?? $params['userId'] ?? '';
            $isInternal = isset($params['internal']) && (string) $params['internal'] === '1';

            if ($isInternal) {
                $this->userConnections[$connId] = [
                    'user_id' => 0,
                    'raw_user_id' => '',
                    'username' => 'internal',
                    'user_name' => 'internal',
                    'profile_url' => null,
                    'internal' => true,
                    'connection' => $conn,
                ];
                echo "🔧 Internal push connection: {$connId}\n";
                return;
            }

            $userId = 0;
            if ($this->conn instanceof mysqli && function_exists('gift_resolve_user_id')) {
                $userId = gift_resolve_user_id($this->conn, $rawUser);
            } else {
                $userId = (int) $rawUser;
            }

            if ($userId > 0) {
                $deviceId = ban_enforce_normalize_device_id(
                    (string) ($params['device_id'] ?? $params['deviceId'] ?? '')
                );
                if ($this->rejectIfBanned($conn, $userId, $deviceId)) {
                    return;
                }
                if ($deviceId !== '' && $this->conn instanceof mysqli) {
                    if (!function_exists('session_device_conflict') && is_file(__DIR__ . '/session_auth_helper.php')) {
                        require_once __DIR__ . '/session_auth_helper.php';
                    }
                    $enforceSingle = function_exists('session_is_single_device_enforced') ? session_is_single_device_enforced($this->conn) : true;
                    if ($enforceSingle && $deviceId !== '' && function_exists('session_device_conflict')) {
                        $chkDev = $this->conn->prepare('SELECT last_device_id FROM users WHERE id = ? LIMIT 1');
                        if ($chkDev) {
                            $chkDev->bind_param('i', $userId);
                            $chkDev->execute();
                            $dRow = $chkDev->get_result()->fetch_assoc();
                            $chkDev->close();
                            $activeDev = trim((string) ($dRow['last_device_id'] ?? ''));
                            if (session_device_conflict($this->conn, $activeDev, $deviceId)) {
                                $conn->send(json_encode([
                                    'event' => 'session_replaced',
                                    'action' => 'force_logout',
                                    'code' => 'session_replaced',
                                    'user_id' => $userId,
                                    'message' => defined('SESSION_REPLACED_MESSAGE') ? SESSION_REPLACED_MESSAGE : 'Someone has logged in with another device',
                                ], JSON_UNESCAPED_UNICODE));
                                $conn->close();
                                return;
                            }
                        }
                    }
                }

                if ($deviceId !== '' && $this->conn instanceof mysqli) {
                    if (is_file(__DIR__ . '/session_auth_helper.php')) {
                        require_once __DIR__ . '/session_auth_helper.php';
                    }
                    $enforceSingle = function_exists('session_is_single_device_enforced') ? session_is_single_device_enforced($this->conn) : true;
                    if ($enforceSingle) {
                        $chkDev = $this->conn->prepare('SELECT last_device_id FROM users WHERE id = ? LIMIT 1');
                        if ($chkDev) {
                            $chkDev->bind_param('i', $userId);
                            $chkDev->execute();
                            $dRow = $chkDev->get_result()->fetch_assoc();
                            $chkDev->close();
                            $activeDev = trim((string) ($dRow['last_device_id'] ?? ''));
                            if ($activeDev !== '' && $deviceId !== $activeDev) {
                                echo "⛔ Rejecting replaced device connection on /ws/chat user={$userId} dev={$deviceId} active={$activeDev}\n";
                                $conn->send(json_encode([
                                    'event' => 'session_replaced',
                                    'action' => 'force_logout',
                                    'code' => 'session_replaced',
                                    'user_id' => $userId,
                                    'message' => defined('SESSION_REPLACED_MESSAGE') ? SESSION_REPLACED_MESSAGE : 'Someone has logged in with another device',
                                ], JSON_UNESCAPED_UNICODE));
                                $conn->close();
                                return;
                            }
                        }
                    }
                }

                $this->userConnections[$connId] = [
                    'user_id' => $userId,
                    'raw_user_id' => (string) $rawUser,
                    'username' => $params['username'] ?? null,
                    'user_name' => $params['name'] ?? null,
                    'profile_url' => $params['profile_url'] ?? null,
                    'open_chatroom_id' => 0,
                    'device_id' => $deviceId,
                    'connection' => $conn
                ];

                echo "👤 User $userId connected (Connection: $connId)\n";
                unset($this->pendingOffline[$userId]);
                $alreadyOnline = $this->countUserConnections($userId) > 1;
                chat_presence_set($this->conn, $userId, true, 'online', 0);

                $this->sendSuccess($conn, 'Connected to chat server', [
                    'event' => 'chat:connected',
                    'user_id' => $userId,
                    'connection_id' => $connId
                ]);

                if (!$alreadyOnline) {
                    $this->broadcastPresence($userId, true, 'online');
                }
            } else {
                echo "⚠️ Connection without user_id: {$connId} (waiting for auth)\n";
                $this->userConnections[$connId] = [
                    'user_id' => 0,
                    'raw_user_id' => (string) $rawUser,
                    'username' => $params['username'] ?? null,
                    'user_name' => $params['name'] ?? null,
                    'profile_url' => $params['profile_url'] ?? null,
                    'open_chatroom_id' => 0,
                    'pending_auth' => true,
                    'connection' => $conn
                ];
                $this->sendSuccess($conn, 'Connected to chat server', [
                    'event' => 'chat:connected',
                    'user_id' => 0,
                    'need_auth' => true,
                    'connection_id' => $connId
                ]);
            }
        } catch (Exception $e) {
            echo "❌ Error extracting query params: {$e->getMessage()}\n";
            $this->sendError($conn, 'Connection error');
            $conn->close();
            return;
        }

        echo "🔗 New connection: {$connId}\n";
    }

    public function onMessage(ConnectionInterface $from, $msg)
    {
        try {
            $data = $this->parseClientJson($msg);

            if (!$data || empty($data['action'])) {
                $this->sendError($from, 'Invalid message format');
                return;
            }

            $action = strtolower(trim((string) $data['action']));
            $userId = $data['user_id'] ?? null;

            echo "📨 Action: $action, User: $userId\n";

            if (in_array($action, ['push_event', 'push_events'], true)) {
                if ($action === 'push_events') {
                    $this->handlePushEventsBatch($from, $data);
                } else {
                    $this->handlePushEvent($from, $data);
                }
                return;
            }

            // Validate user is connected and authorized
            $connId = $this->getConnectionId($from);
            if (!isset($this->userConnections[$connId])) {
                $this->sendError($from, 'User not authenticated');
                return;
            }
            if (!empty($this->userConnections[$connId]['internal'])) {
                $this->sendError($from, 'Internal connection cannot use client actions');
                return;
            }
            if ((int) ($this->userConnections[$connId]['user_id'] ?? 0) <= 0) {
                $rawAuth = $data['user_id'] ?? $data['userId'] ?? $data['unique_user_id'] ?? '';
                $authId = 0;
                if ($this->conn instanceof mysqli && function_exists('gift_resolve_user_id')) {
                    $authId = gift_resolve_user_id($this->conn, $rawAuth);
                } else {
                    $authId = (int) $rawAuth;
                }
                $deviceId = ban_enforce_normalize_device_id(
                    (string) ($data['device_id'] ?? $data['deviceId'] ?? '')
                );
                if ($authId > 0) {
                    if ($this->rejectIfBanned($from, $authId, $deviceId)) {
                        return;
                    }
                    $this->userConnections[$connId]['user_id'] = $authId;
                    $this->userConnections[$connId]['raw_user_id'] = (string) $rawAuth;
                    if ($deviceId !== '') {
                        $this->userConnections[$connId]['device_id'] = $deviceId;
                    }
                    unset($this->userConnections[$connId]['pending_auth']);
                    unset($this->pendingOffline[$authId]);
                    chat_presence_set($this->conn, $authId, true, 'online', 0);
                    echo "🔐 Chat auth completed for user {$authId} ({$connId})\n";
                    if (in_array($action, ['auth', 'authenticate', 'connect', 'join', 'login'], true)) {
                        $this->sendSuccess($from, 'Connected to chat server', [
                            'event' => 'chat:connected',
                            'user_id' => $authId,
                            'connection_id' => $connId
                        ]);
                        return;
                    }
                } elseif ($action !== 'ping') {
                    $this->sendError($from, 'User ID required');
                    return;
                }
            }

            if ($action !== 'ping') {
                $uid = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
                $deviceId = ban_enforce_normalize_device_id(
                    (string) ($data['device_id'] ?? $data['deviceId']
                        ?? ($this->userConnections[$connId]['device_id'] ?? ''))
                );
                if ($uid > 0 || $deviceId !== '') {
                    if ($this->rejectIfBanned($from, $uid, $deviceId)) {
                        return;
                    }
                }
            }

            switch ($action) {
                case 'ping':
                    // Keep chat_presence.updated_at fresh while WS is alive so
                    // open-chat FCM skip only applies to actively viewing clients.
                    $pingConnId = $this->getConnectionId($from);
                    $pingInfo = $this->userConnections[$pingConnId] ?? null;
                    $pingUid = (int) ($pingInfo['user_id'] ?? 0);
                    if ($pingUid > 0 && function_exists('chat_presence_set')) {
                        $openId = (int) ($pingInfo['open_chatroom_id'] ?? 0);
                        chat_presence_set(
                            $this->conn,
                            $pingUid,
                            true,
                            'online',
                            $openId > 0 ? $openId : null
                        );
                    }
                    $from->send(json_encode([
                        'event' => 'pong',
                        'action' => 'pong',
                        'timestamp' => time()
                    ]));
                    break;

                case 'search_users':
                case 'users:search':
                    $this->handleSearchUsers($from, $data);
                    break;

                case 'create_chatroom':
                    $this->handleCreateChatroom($from, $data);
                    break;

                case 'send_message':
                    $this->handleSendMessage($from, $data);
                    break;

                case 'get_messages':
                case 'get_chat_messages':
                case 'messages:list':
                    $this->handleGetMessages($from, $data);
                    break;

                case 'get_chatrooms':
                case 'chatrooms:list':
                    $this->handleGetChatrooms($from, $data);
                    break;

                case 'delete_message':
                    $this->handleDeleteMessage($from, $data);
                    break;

                case 'delete_chatroom':
                case 'delete_conversation':
                case 'hide_chatroom':
                    $this->handleDeleteChatroom($from, $data);
                    break;

                case 'typing_start':
                    $this->handleTypingStart($from, $data);
                    break;

                case 'typing_stop':
                    $this->handleTypingStop($from, $data);
                    break;

                case 'mark_read':
                case 'mark_as_read':
                    $this->handleMarkRead($from, $data);
                    break;

                case 'mark_delivered':
                case 'mark_as_delivered':
                    $this->handleMarkDelivered($from, $data);
                    break;

                case 'update_user_status':
                    $this->handleUpdateUserStatus($from, $data);
                    break;

                case 'close_chat':
                    $this->handleCloseChat($from, $data);
                    break;

                default:
                    echo "❌ Unknown action: $action\n";
                    $this->sendError($from, 'Unknown action: ' . $action);
            }
        } catch (Exception $e) {
            $this->sendError($from, 'Error: ' . $e->getMessage());
        }
    }

    public function onClose(ConnectionInterface $conn)
    {
        $connId = $this->getConnectionId($conn);

        if (isset($this->userConnections[$connId])) {
            $userInfo = $this->userConnections[$connId];
            $userId = (int) ($userInfo['user_id'] ?? 0);
            echo "👋 User {$userId} disconnected (Connection: $connId)\n";
            unset($this->userConnections[$connId]);
            if ($userId > 0 && $this->countUserConnections($userId) === 0) {
                $this->pendingOffline[$userId] = time();
                echo "⏳ Offline grace started for user {$userId} ({$this->offlineGraceSeconds}s)\n";
            }
        }

        $this->clients->detach($conn);
        echo "❌ Connection closed: {$connId}\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e)
    {
        $connId = $this->getConnectionId($conn);
        echo "❌ Error for connection {$connId}: {$e->getMessage()}\n";
        $conn->close();
    }

    /**
     * Get unique connection ID
     */
    private function getConnectionId(ConnectionInterface $conn)
    {
        return spl_object_hash($conn);
    }

    /** @return bool true if rejected */
    private function rejectIfBanned(ConnectionInterface $conn, int $userId, string $deviceId = ''): bool
    {
        if (!($this->conn instanceof mysqli) || !function_exists('ban_enforce_check')) {
            return false;
        }
        $payload = ban_enforce_check($this->conn, $userId, $deviceId !== '' ? $deviceId : null);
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
        $connId = $this->getConnectionId($conn);
        unset($this->userConnections[$connId]);
        return true;
    }

    private function parseClientJson($msg): ?array
    {
        $raw = trim((string) $msg);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        if ($raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = json_decode(stripslashes($raw), true);
        }
        if (!is_array($data) && $this->looksLikeFormEncoded($raw)) {
            $parsed = [];
            parse_str($raw, $parsed);
            if (is_array($parsed) && $parsed !== []) {
                $data = $parsed;
            }
        }
        if (!is_array($data)) {
            return null;
        }
        if (isset($data['data']) && is_array($data['data'])) {
            $data = array_merge($data['data'], $data);
        }
        $action = '';
        foreach ($data as $key => $val) {
            if (strtolower((string) $key) === 'action' && $val !== '' && $val !== null) {
                $action = (string) $val;
                break;
            }
        }
        if ($action === '') {
            foreach (['event', 'type', 'cmd'] as $k) {
                if (!empty($data[$k]) && is_string($data[$k])) {
                    $action = $data[$k];
                    break;
                }
            }
        }
        $action = strtolower(trim($action));
        $aliases = [
            'createchatroom' => 'create_chatroom',
            'create_room' => 'create_chatroom',
            'sendmessage' => 'send_message',
            'send' => 'send_message',
            'getchatrooms' => 'get_chatrooms',
            'chatrooms:list' => 'get_chatrooms',
            'chatrooms_list' => 'get_chatrooms',
            'get_chat_messages' => 'get_messages',
            'getchatmessages' => 'get_messages',
            'get_messages' => 'get_messages',
            'messages:list' => 'get_messages',
            'messages_list' => 'get_messages',
            'markasread' => 'mark_read',
            'mark_as_read' => 'mark_read',
            'markasdelivered' => 'mark_as_delivered',
            'mark_delivered' => 'mark_as_delivered',
            'mark_as_delivered' => 'mark_as_delivered',
            'updateuserstatus' => 'update_user_status',
            'search_users' => 'search_users',
            'searchusers' => 'search_users',
            'search_user' => 'search_users',
            'users:search' => 'search_users',
            'users_search' => 'search_users',
            'users:search_results' => 'search_users',
        ];
        $data['action'] = $aliases[$action] ?? $action;
        return $data;
    }

    private function looksLikeFormEncoded(string $raw): bool
    {
        if ($raw === '') {
            return false;
        }
        $first = $raw[0];
        if ($first === '{' || $first === '[') {
            return false;
        }
        return strpos($raw, '=') !== false;
    }

    private function resolveUserId($raw): int
    {
        if ($this->conn instanceof mysqli && function_exists('gift_resolve_user_id')) {
            return gift_resolve_user_id($this->conn, $raw);
        }
        $n = (int) $raw;
        return $n > 0 ? $n : 0;
    }

    private function handleSearchUsers(ConnectionInterface $from, array $data): void
    {
        $connId = $this->getConnectionId($from);
        $selfId = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
        $requested = $data['user_id'] ?? $selfId;
        $userId = $this->resolveUserId($requested);
        if ($userId <= 0) {
            $userId = $selfId;
        }
        if ($userId <= 0) {
            $this->sendError($from, 'user_id is required');
            return;
        }

        $term = trim((string) ($data['search_term'] ?? $data['query'] ?? $data['keyword'] ?? $data['q'] ?? ''));
        if ($term === '') {
            $this->sendError($from, 'search_term is required');
            return;
        }

        $limit = (int) ($data['limit'] ?? 50);
        $offset = (int) ($data['offset'] ?? 0);
        if ($limit <= 0) {
            $limit = 50;
        }
        if ($limit > 50) {
            $limit = 50;
        }
        if ($offset < 0) {
            $offset = 0;
        }

        try {
            $this->checkDatabaseConnection();
            $users = $this->searchUsersForChat($term, $userId, $limit, $offset);
            $this->sendSuccess($from, 'Search completed', [
                'event' => 'users:search_results',
                'action' => 'search_users',
                'data' => [
                    'users' => $users,
                    'results' => $users,
                    'search_term' => $term,
                    'limit' => $limit,
                    'offset' => $offset,
                    'total_results' => count($users),
                ],
            ]);
        } catch (Exception $e) {
            $this->sendError($from, 'Search failed: ' . $e->getMessage());
        }
    }

    private function searchUsersForChat(string $term, int $excludeUserId, int $limit, int $offset): array
    {
        if (function_exists('unique_id_normalize')) {
            $term = unique_id_normalize($term);
        } else {
            $term = trim($term);
        }
        $like = '%' . $term . '%';
        $hasUnique = false;
        $col = @$this->conn->query("SHOW COLUMNS FROM users LIKE 'unique_user_id'");
        if ($col && $col->num_rows > 0) {
            $hasUnique = true;
        }

        $resolvedId = 0;
        if (function_exists('unique_id_resolve_user_id') && $term !== '') {
            $resolvedId = (int) unique_id_resolve_user_id($this->conn, $term);
            if ($resolvedId === $excludeUserId) {
                $resolvedId = 0;
            }
        }

        $where = '(u.username LIKE ? OR u.name LIKE ? OR CAST(u.id AS CHAR) = ? OR (? > 0 AND u.id = ?))';
        $params = [$excludeUserId, $like, $like, $term, $resolvedId, $resolvedId];
        $types = 'isssii';
        if ($hasUnique) {
            $where = '(u.username LIKE ? OR u.name LIKE ? OR CAST(u.unique_user_id AS CHAR) LIKE ? OR CAST(u.id AS CHAR) = ? OR (? > 0 AND u.id = ?))';
            $params = [$excludeUserId, $like, $like, $like, $term, $resolvedId, $resolvedId];
            $types = 'issssii';
        }

        $uniqueSelect = $hasUnique ? 'u.unique_user_id' : 'NULL AS unique_user_id';
        $sql = "
            SELECT
                u.id,
                {$uniqueSelect},
                u.username,
                u.name,
                u.profile_url
            FROM users u
            WHERE u.id != ?
              AND {$where}
            ORDER BY
                CASE
                    WHEN CAST(u.id AS CHAR) = ? THEN 0
                    WHEN (? > 0 AND u.id = ?) THEN 0
                    WHEN u.username = ? THEN 1
                    WHEN u.name = ? THEN 2
                    WHEN u.username LIKE ? THEN 3
                    WHEN u.name LIKE ? THEN 4
                    ELSE 5
                END,
                u.id DESC
            LIMIT ? OFFSET ?
        ";
        $params[] = $term;
        $params[] = $resolvedId;
        $params[] = $resolvedId;
        $params[] = $term;
        $params[] = $term;
        $params[] = $like;
        $params[] = $like;
        $params[] = $limit;
        $params[] = $offset;
        $types .= 'siissssii';

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('Search query failed');
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $users = [];
        while ($row = $result->fetch_assoc()) {
            $item = [
                'id' => (int) $row['id'],
                'user_id' => (int) $row['id'],
                'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
                'username' => (string) ($row['username'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'profile_url' => (string) ($row['profile_url'] ?? ''),
            ];
            if (function_exists('unique_id_with_display_fields')) {
                $item = unique_id_with_display_fields($item, $this->conn);
            }
            $users[] = $item;
        }
        $stmt->close();
        return $users;
    }

    private function messageTableName(): string
    {
        static $table = null;
        if ($table !== null) {
            return $table;
        }
        $this->checkDatabaseConnection();
        $r = $this->conn->query("SHOW TABLES LIKE 'chat_messages'");
        if ($r && $r->num_rows > 0) {
            $table = 'chat_messages';
            return $table;
        }
        $r = $this->conn->query("SHOW TABLES LIKE 'messages'");
        $table = ($r && $r->num_rows > 0) ? 'messages' : 'chat_messages';
        return $table;
    }

    private function messageHasColumn(string $column): bool
    {
        static $cache = [];
        $table = $this->messageTableName();
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $col = $this->conn->query('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . $this->conn->real_escape_string($column) . '\'');
        $cache[$key] = $col && $col->num_rows > 0;
        return $cache[$key];
    }

    private function insertChatMessage(int $chatroomId, int $senderId, int $receiverId, string $message, string $messageType): int
    {
        $table = $this->messageTableName();
        $hasReceiver = $this->messageHasColumn('receiver_id');
        $hasType = $this->messageHasColumn('message_type');
        $hasDelivery = $this->messageHasColumn('delivery_status');
        $deliveryCol = $hasDelivery ? ', delivery_status' : '';
        $deliveryVal = $hasDelivery ? ", 'sent'" : '';
        if ($hasReceiver && $hasType) {
            $st = $this->safeQuery(
                "INSERT INTO `$table` (chatroom_id, sender_id, receiver_id, message, message_type{$deliveryCol}, created_at) VALUES (?, ?, ?, ?, ?{$deliveryVal}, NOW())",
                [$chatroomId, $senderId, $receiverId, $message, $messageType]
            );
        } elseif ($hasReceiver) {
            $st = $this->safeQuery(
                "INSERT INTO `$table` (chatroom_id, sender_id, receiver_id, message{$deliveryCol}, created_at) VALUES (?, ?, ?, ?{$deliveryVal}, NOW())",
                [$chatroomId, $senderId, $receiverId, $message]
            );
        } elseif ($hasType) {
            $st = $this->safeQuery(
                "INSERT INTO `$table` (chatroom_id, sender_id, message, message_type{$deliveryCol}, created_at) VALUES (?, ?, ?, ?{$deliveryVal}, NOW())",
                [$chatroomId, $senderId, $message, $messageType]
            );
        } else {
            $st = $this->safeQuery(
                "INSERT INTO `$table` (chatroom_id, sender_id, message{$deliveryCol}, created_at) VALUES (?, ?, ?{$deliveryVal}, NOW())",
                [$chatroomId, $senderId, $message]
            );
        }
        $id = (int) $st->insert_id;
        $st->close();
        return $id;
    }

    /**
     * Handle create/get chatroom
     */
    private function handleCreateChatroom(ConnectionInterface $conn, $data)
    {
        $user1_id = $this->resolveUserId(
            $data['user1_id'] ?? $data['user1Id'] ?? $data['sender_id'] ?? $data['user_id'] ?? 0
        );
        $user2_id = $this->resolveUserId(
            $data['user2_id'] ?? $data['user2Id'] ?? $data['receiver_id'] ?? $data['other_user_id'] ?? $data['to_user_id'] ?? 0
        );

        if ($user1_id <= 0 || $user2_id <= 0) {
            $this->sendError($conn, 'Both user1_id and user2_id are required');
            return;
        }

        if ($user1_id === $user2_id) {
            $this->sendError($conn, 'Cannot create chatroom with same user');
            return;
        }

        if (chat_is_protected_system_peer($this->conn, $user1_id) || chat_is_protected_system_peer($this->conn, $user2_id)) {
            $this->sendError($conn, 'Cannot create chat with Swan Star Admin or Assistant. Use system message feeds.');
            return;
        }

        try {
            // Create on open-chat so clients that require room id > 0 can navigate.
            // Inbox still hides empty rooms via chat_inbox_has_real_message.
            $chatroom_id = (int) chat_get_or_create_chatroom($this->conn, $user1_id, $user2_id);
            if ($chatroom_id <= 0) {
                $this->sendError($conn, 'Failed to create chatroom');
                return;
            }

            $result = $this->safeQuery("
                SELECT
                    cr.id,
                    cr.user1_id,
                    cr.user2_id,
                    u1.username AS user1_username,
                    u1.name AS user1_name,
                    u1.profile_url AS user1_profile,
                    u1.unique_user_id AS user1_unique_user_id,
                    u2.username AS user2_username,
                    u2.name AS user2_name,
                    u2.profile_url AS user2_profile,
                    u2.unique_user_id AS user2_unique_user_id
                FROM chatrooms cr
                JOIN users u1 ON u1.id = cr.user1_id
                JOIN users u2 ON u2.id = cr.user2_id
                WHERE cr.id = ?
            ", [$chatroom_id]);

            $row = $result->get_result()->fetch_assoc();
            $result->close();

            $connId = $this->getConnectionId($conn);
            $viewerId = (int) ($this->userConnections[$connId]['user_id'] ?? $user1_id);
            $rawUnique = '';
            if ($row) {
                $otherIsUser2 = ($viewerId === (int) $row['user1_id']);
                $otherId = $otherIsUser2 ? (int) $row['user2_id'] : (int) $row['user1_id'];
                $otherName = $otherIsUser2 ? (string) ($row['user2_name'] ?? '') : (string) ($row['user1_name'] ?? '');
                $otherUsername = $otherIsUser2 ? (string) ($row['user2_username'] ?? '') : (string) ($row['user1_username'] ?? '');
                $otherProfile = $otherIsUser2 ? ($row['user2_profile'] ?? '') : ($row['user1_profile'] ?? '');
                $rawUnique = $otherIsUser2 ? (string) ($row['user2_unique_user_id'] ?? '') : (string) ($row['user1_unique_user_id'] ?? '');
                if ($otherName === '') {
                    $otherName = $otherUsername;
                }
            } else {
                $otherId = $user2_id;
                $otherName = '';
                $otherUsername = '';
                $otherProfile = '';
            }

            if ($rawUnique === '' && $otherId > 0 && function_exists('chat_resolve_user_row')) {
                $uRow = chat_resolve_user_row($this->conn, $otherId);
                $rawUnique = (string) ($uRow['unique_user_id'] ?? '');
            }

            $uniqueUserId = (string) $otherId;
            if (function_exists('unique_id_display_fields')) {
                $df = unique_id_display_fields($otherId, $rawUnique, $this->conn);
                $uniqueUserId = (string) ($df['unique_user_id'] ?? $otherId);
            } elseif ($rawUnique !== '') {
                $uniqueUserId = $rawUnique;
            }

            $payload = [
                'id' => $chatroom_id,
                'chatroom_id' => $chatroom_id,
                'room_id' => $chatroom_id,
                'deferred' => false,
                'user1_id' => $user1_id,
                'user2_id' => $user2_id,
                'other_user_id' => $otherId,
                'unique_user_id' => $uniqueUserId,
                'new_id' => $uniqueUserId,
                'other_user_unique_user_id' => $uniqueUserId,
                'other_user_name' => $otherName,
                'other_user_username' => $otherUsername,
                'other_user_profile_url' => $otherProfile,
                'other_user' => [
                    'user_id' => $otherId,
                    'unique_user_id' => $uniqueUserId,
                    'new_id' => $uniqueUserId,
                    'name' => $otherName,
                    'username' => $otherUsername,
                    'profile_url' => $otherProfile,
                ],
            ];

            $this->sendSuccess($conn, 'Chatroom created/retrieved successfully', [
                'event' => 'chatroom:created',
                'data' => $payload,
            ]);

            echo "✅ Chatroom created/retrieved: $chatroom_id for users $user1_id and $user2_id\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to create chatroom: ' . $e->getMessage());
        }
    }

    /**
     * Handle send message
     */
    private function handleSendMessage(ConnectionInterface $conn, $data)
    {
        if (isset($data['data']) && is_array($data['data'])) {
            $data = array_merge($data, $data['data']);
        }

        $connId = $this->getConnectionId($conn);
        $authUserId = isset($this->userConnections[$connId]['user_id'])
            ? (int) $this->userConnections[$connId]['user_id']
            : 0;

        $sender_id = $this->resolveUserId(
            $data['sender_id'] ?? $data['user_id'] ?? $data['from_user_id'] ?? $data['user1_id'] ?? $authUserId
        );
        if ($sender_id <= 0) {
            $sender_id = $authUserId;
        }
        $chatroom_id = (int) (
            $data['chatroom_id']
            ?? $data['room_id']
            ?? $data['chat_id']
            ?? $data['chatRoomId']
            ?? 0
        );
        $receiver_id = $this->resolveUserId(
            $data['receiver_id'] ?? $data['to_user_id'] ?? $data['user2_id'] ?? 0
        );
        $message = trim((string) (
            $data['message']
            ?? $data['text']
            ?? $data['content']
            ?? $data['msg']
            ?? ''
        ));
        $message_type = (string) ($data['message_type'] ?? $data['type'] ?? 'text');
        if ($message_type === 'send_message') {
            $message_type = 'text';
        }
        $media_url = trim((string) ($data['media_url'] ?? $data['image_url'] ?? $data['voice_url'] ?? ''));

        if ($chatroom_id <= 0) {
            $user1 = $sender_id;
            $user2 = $receiver_id;
            if ($user1 > 0 && $user2 > 0) {
                try {
                    $chatroom_id = (int) $this->getOrCreateChatroom($user1, $user2);
                } catch (Exception $e) {
                    $this->sendError($conn, 'Failed to resolve chatroom: ' . $e->getMessage());
                    return;
                }
            }
        }

        if ($receiver_id <= 0 && $chatroom_id > 0) {
            $roomStmt = $this->safeQuery(
                'SELECT user1_id, user2_id FROM chatrooms WHERE id = ? LIMIT 1',
                [$chatroom_id]
            );
            $room = $roomStmt->get_result()->fetch_assoc();
            $roomStmt->close();
            if ($room) {
                $u1 = (int) $room['user1_id'];
                $u2 = (int) $room['user2_id'];
                $receiver_id = ($u1 === $sender_id) ? $u2 : $u1;
            }
        }

        if ($sender_id <= 0 || $receiver_id <= 0 || $chatroom_id <= 0 || ($message === '' && $media_url === '')) {
            $this->sendError($conn, 'chatroom_id, message, sender_id and receiver_id are required');
            return;
        }
        if ($message === '' && $media_url !== '') {
            $message = chat_preview_text($message_type, '');
        }

        try {
            $verify_stmt = $this->safeQuery("
                SELECT id, user1_id, user2_id FROM chatrooms
                WHERE id = ?
            ", [$chatroom_id]);

            $chatroom_result = $verify_stmt->get_result();
            $chatroom = $chatroom_result->num_rows > 0 ? $chatroom_result->fetch_assoc() : null;
            $verify_stmt->close();

            // Stale/conversation id → resolve by pair (same as history/read).
            if (!$chatroom) {
                $resolved = chat_resolve_chatroom_for_user(
                    $this->conn,
                    (int) $sender_id,
                    $chatroom_id,
                    (int) $receiver_id,
                    true
                );
                if (!empty($resolved['ok']) && (int) ($resolved['chatroom_id'] ?? 0) > 0) {
                    $chatroom_id = (int) $resolved['chatroom_id'];
                    $receiver_id = (int) ($resolved['other_user_id'] ?? $receiver_id);
                    $chatroom = [
                        'id' => $chatroom_id,
                        'user1_id' => (int) $resolved['user1_id'],
                        'user2_id' => (int) $resolved['user2_id'],
                    ];
                }
            }
            if (!$chatroom) {
                $this->sendError($conn, 'Chatroom not found');
                return;
            }
            $u1 = (int) $chatroom['user1_id'];
            $u2 = (int) $chatroom['user2_id'];
            if (!$this->userInChatroomRefs((int) $sender_id, $u1, $u2)) {
                $this->sendError($conn, 'User not part of this chatroom');
                return;
            }
            $senderRefs = function_exists('chat_user_refs')
                ? array_map('intval', chat_user_refs($this->conn, $sender_id))
                : [(int) $sender_id];
            if (in_array($u1, $senderRefs, true) && !in_array($u2, $senderRefs, true)) {
                $receiver_id = $u2;
            } elseif (in_array($u2, $senderRefs, true) && !in_array($u1, $senderRefs, true)) {
                $receiver_id = $u1;
            } elseif ($receiver_id !== $u1 && $receiver_id !== $u2) {
                $receiver_id = $u2;
            }

            // Mutual friends required (Admin/Assistant / system peers exempt)
            if (!friend_can_send_dm($this->conn, (int) $sender_id, (int) $receiver_id)) {
                $this->sendError($conn, 'You must be friends to send messages');
                return;
            }

            // Min level 5 for 1:1 sends (Admin/Assistant exempt)
            $levelGate = chat_can_send_dm_by_level($this->conn, (int) $sender_id, (int) $receiver_id);
            if (empty($levelGate['ok'])) {
                $this->sendError($conn, (string) ($levelGate['message'] ?? 'Sending level 5 required'));
                return;
            }

            $message_id = $this->insertChatMessage($chatroom_id, $sender_id, $receiver_id, $message, $message_type);

            $deliver = chat_after_message_saved(
                $this->conn,
                $message_id,
                $chatroom_id,
                $sender_id,
                $receiver_id,
                $message,
                $message_type,
                $media_url !== '' ? $media_url : null,
                date('Y-m-d H:i:s'),
                false
            );
            $payload = $deliver['payload'];

            $this->sendSuccess($conn, 'Message sent successfully', [
                'event' => 'message:sent',
                'data' => $payload,
            ]);

            $delivered = $this->broadcastToUser($receiver_id, [
                'status' => 'success',
                'event' => 'message:new',
                'data' => $payload,
            ]);

            echo "✅ Message sent in chatroom $chatroom_id from user $sender_id to user $receiver_id (ws=$delivered fcm=" . (!empty($deliver['fcm']['sent']) ? '1' : '0') . ")\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to send message: ' . $e->getMessage());
        }
    }

    /**
     * Handle get messages (aliases: get_chat_messages, messages:list).
     * Friendship is NOT required — history must work for existing threads.
     */
    private function handleGetMessages(ConnectionInterface $conn, $data)
    {
        $chatroom_id = (int) ($data['chatroom_id'] ?? $data['conversation_id'] ?? $data['room_id'] ?? 0);
        $user_id = (int) ($data['user_id'] ?? 0);
        $other_user_id = (int) ($data['other_user_id'] ?? $data['receiver_id'] ?? $data['to_user_id'] ?? $data['peer_id'] ?? 0);

        if ($user_id <= 0) {
            $this->sendError($conn, 'user_id is required');
            return;
        }
        if ($chatroom_id <= 0 && $other_user_id <= 0) {
            $this->sendError($conn, 'chatroom_id or other_user_id is required');
            return;
        }

        try {
            $limit = (int) ($data['limit'] ?? 50);
            $offset = (int) ($data['offset'] ?? 0);
            if ($limit <= 0) {
                $limit = 50;
            }
            if ($offset < 0) {
                $offset = 0;
            }

            $resolved = chat_resolve_chatroom_for_user(
                $this->conn,
                $user_id,
                $chatroom_id,
                $other_user_id,
                true
            );
            if (empty($resolved['ok'])) {
                $this->sendError($conn, (string) ($resolved['message'] ?? 'Chatroom not found'));
                return;
            }

            $chatroom_id = (int) ($resolved['chatroom_id'] ?? 0);
            $other_user_id = (int) ($resolved['other_user_id'] ?? $other_user_id);
            $user_id = gift_resolve_user_id($this->conn, $user_id);

            if ($chatroom_id > 0) {
                $this->setConnectionOpenChat($conn, $chatroom_id);
                chat_presence_set($this->conn, $user_id, true, 'online', $chatroom_id);
            }

            $table = $this->messageTableName();
            $whereDeleted = $this->messageHasColumn('is_deleted')
                ? ' AND (m.is_deleted = 0 OR m.is_deleted IS NULL)'
                : '';

            // Prefer chatroom_id; fall back to user-pair (same as HTTP get_conversation_messages).
            if ($chatroom_id > 0) {
                $messages_stmt = $this->safeQuery("
                    SELECT 
                        m.*,
                        u.username as sender_name,
                        u.profile_url as sender_profile
                    FROM `$table` m
                    JOIN users u ON m.sender_id = u.id
                    WHERE m.chatroom_id = ?{$whereDeleted}
                    ORDER BY m.created_at DESC
                    LIMIT ? OFFSET ?
                ", [$chatroom_id, $limit, $offset]);
            } else {
                $messages_stmt = $this->safeQuery("
                    SELECT 
                        m.*,
                        u.username as sender_name,
                        u.profile_url as sender_profile
                    FROM `$table` m
                    JOIN users u ON m.sender_id = u.id
                    WHERE ((m.sender_id = ? AND m.receiver_id = ?)
                        OR (m.sender_id = ? AND m.receiver_id = ?))
                    {$whereDeleted}
                    ORDER BY m.created_at DESC
                    LIMIT ? OFFSET ?
                ", [$user_id, $other_user_id, $other_user_id, $user_id, $limit, $offset]);
            }

            $messages_result = $messages_stmt->get_result();

            $messages = [];
            while ($row = $messages_result->fetch_assoc()) {
                if (function_exists('chat_attach_receipt_fields')) {
                    $row = chat_attach_receipt_fields($row, $row);
                    if (!isset($row['id']) && isset($row['message_id'])) {
                        $row['id'] = (int) $row['message_id'];
                    } elseif (isset($row['id'])) {
                        $row['id'] = (int) $row['id'];
                        $row['message_id'] = (int) ($row['message_id'] ?? $row['id']);
                    }
                }
                $messages[] = $row;
            }

            $messages_stmt->close();

            // Reverse to show oldest first
            $messages = array_reverse($messages);

            $otherUniqueUserId = (string) $other_user_id;
            if ($other_user_id > 0 && function_exists('chat_resolve_user_row')) {
                $uRow = chat_resolve_user_row($this->conn, $other_user_id);
                $rawU = (string) ($uRow['unique_user_id'] ?? '');
                if (function_exists('unique_id_display_fields')) {
                    $df = unique_id_display_fields($other_user_id, $rawU, $this->conn);
                    $otherUniqueUserId = (string) ($df['unique_user_id'] ?? $other_user_id);
                } elseif ($rawU !== '') {
                    $otherUniqueUserId = $rawU;
                }
            }

            $this->sendSuccess($conn, 'Messages retrieved successfully', [
                'event' => 'messages:list',
                'data' => [
                    'chatroom_id' => $chatroom_id,
                    'other_user_id' => $other_user_id,
                    'unique_user_id' => $otherUniqueUserId,
                    'new_id' => $otherUniqueUserId,
                    'other_user_unique_user_id' => $otherUniqueUserId,
                    'total_messages' => count($messages),
                    'messages' => $messages,
                ]
            ]);

            echo "✅ Sent messages list for chatroom $chatroom_id (peer $other_user_id) to user $user_id\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to fetch messages: ' . $e->getMessage());
        }
    }

    /**
     * Handle get chatrooms
     */
    private function handleGetChatrooms(ConnectionInterface $conn, $data)
    {
        $user_id = (int) ($data['user_id'] ?? 0);

        if ($user_id <= 0) {
            $this->sendError($conn, 'user_id is required');
            return;
        }

        $this->setConnectionOpenChat($conn, 0);

        try {
            $inbox = chat_list_inbox_for_user($this->conn, $user_id);
            if (empty($inbox['ok'])) {
                $this->sendError($conn, (string) ($inbox['message'] ?? 'Failed to fetch chatrooms'));
                return;
            }
            $resolvedUserId = (int) ($inbox['user_id'] ?? $user_id);
            chat_presence_set($this->conn, $resolvedUserId, true, 'online', 0);
            $chatrooms = $inbox['chatrooms'] ?? [];

            $this->sendSuccess($conn, 'Chatrooms retrieved successfully', [
                'event' => 'chatrooms:list',
                'data' => [
                    'user_id' => $resolvedUserId,
                    'total_chatrooms' => count($chatrooms),
                    'chatrooms' => $chatrooms,
                    'conversations' => $chatrooms,
                ]
            ]);

            echo "✅ Sent chatrooms list to user $resolvedUserId\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to fetch chatrooms: ' . $e->getMessage());
        }
    }

    /**
     * Hide/delete a 1:1 chat for this user only (Admin/Assistant protected).
     */
    private function handleDeleteChatroom(ConnectionInterface $conn, $data): void
    {
        $user_id = (int) ($data['user_id'] ?? 0);
        $chatroom_id = (int) ($data['chatroom_id'] ?? $data['conversation_id'] ?? $data['room_id'] ?? 0);
        if ($user_id <= 0 || $chatroom_id <= 0) {
            $this->sendError($conn, 'user_id and chatroom_id are required');
            return;
        }
        $user_id = gift_resolve_user_id($this->conn, $user_id);
        $hide = chat_hide_chatroom_for_user($this->conn, $user_id, $chatroom_id);
        if (empty($hide['ok'])) {
            $this->sendError($conn, $hide['message'] ?? 'Unable to delete chat', [
                'protected' => !empty($hide['protected']),
                'can_delete' => empty($hide['protected']),
            ]);
            return;
        }
        $this->sendSuccess($conn, $hide['message'], [
            'event' => 'chatroom:deleted',
            'chatroom_id' => $chatroom_id,
            'can_delete' => true,
        ]);
    }

    /**
     * Handle delete message
     */
    private function handleDeleteMessage(ConnectionInterface $conn, $data)
    {
        $message_id = $data['message_id'] ?? 0;
        $user_id = $data['user_id'] ?? 0;

        if ($message_id <= 0 || $user_id <= 0) {
            $this->sendError($conn, 'message_id and user_id are required');
            return;
        }

        try {
            // Verify user is sender of message
            $verify_stmt = $this->safeQuery("
                SELECT id, chatroom_id FROM chat_messages WHERE id = ? AND sender_id = ?
            ", [$message_id, $user_id]);

            $verify_result = $verify_stmt->get_result();

            if ($verify_result->num_rows === 0) {
                $this->sendError($conn, 'Message not found or user not authorized to delete');
                $verify_stmt->close();
                return;
            }

            $message_data = $verify_result->fetch_assoc();
            $chatroom_id = $message_data['chatroom_id'];
            $verify_stmt->close();

            // Soft delete message
            $delete_stmt = $this->safeQuery("
                UPDATE chat_messages SET is_deleted = 1, deleted_at = NOW() WHERE id = ?
            ", [$message_id]);

            $delete_stmt->close();

            $this->sendSuccess($conn, 'Message deleted successfully', [
                'event' => 'message:deleted',
                'data' => [
                    'message_id' => $message_id,
                    'chatroom_id' => $chatroom_id
                ]
            ]);

            // Broadcast deletion to other users in chatroom
            $this->broadcastToChatroom($chatroom_id, [
                'event' => 'message:deleted',
                'data' => [
                    'message_id' => $message_id,
                    'chatroom_id' => $chatroom_id,
                    'deleted_by' => $user_id
                ]
            ], $conn);

            echo "✅ Message $message_id deleted by user $user_id\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to delete message: ' . $e->getMessage());
        }
    }

    /**
     * Handle typing start
     */
    private function handleTypingStart(ConnectionInterface $conn, $data)
    {
        $chatroom_id = $data['chatroom_id'] ?? 0;
        $user_id = $data['user_id'] ?? 0;

        if ($chatroom_id <= 0 || $user_id <= 0) {
            return; // Silent fail for typing events
        }

        try {
            // Get chatroom info to find other user
            $chatroom_stmt = $this->safeQuery("
                SELECT user1_id, user2_id FROM chatrooms WHERE id = ?
            ", [$chatroom_id]);

            $chatroom_result = $chatroom_stmt->get_result();

            if ($chatroom_result->num_rows > 0) {
                $chatroom = $chatroom_result->fetch_assoc();
                $receiver_id = ($chatroom['user1_id'] == $user_id) ? $chatroom['user2_id'] : $chatroom['user1_id'];

                $chatroom_stmt->close();

                // Broadcast typing indicator to receiver
                $this->broadcastToUser($receiver_id, [
                    'event' => 'user:typing',
                    'data' => [
                        'chatroom_id' => $chatroom_id,
                        'user_id' => $user_id,
                        'is_typing' => true
                    ]
                ]);
            } else {
                $chatroom_stmt->close();
            }
        } catch (Exception $e) {
            // Silent fail for typing events
        }
    }

    /**
     * Handle typing stop
     */
    private function handleTypingStop(ConnectionInterface $conn, $data)
    {
        $chatroom_id = $data['chatroom_id'] ?? 0;
        $user_id = $data['user_id'] ?? 0;

        if ($chatroom_id <= 0 || $user_id <= 0) {
            return; // Silent fail for typing events
        }

        try {
            // Get chatroom info to find other user
            $chatroom_stmt = $this->safeQuery("
                SELECT user1_id, user2_id FROM chatrooms WHERE id = ?
            ", [$chatroom_id]);

            $chatroom_result = $chatroom_stmt->get_result();

            if ($chatroom_result->num_rows > 0) {
                $chatroom = $chatroom_result->fetch_assoc();
                $receiver_id = ($chatroom['user1_id'] == $user_id) ? $chatroom['user2_id'] : $chatroom['user1_id'];

                $chatroom_stmt->close();

                // Broadcast typing stop to receiver
                $this->broadcastToUser($receiver_id, [
                    'event' => 'user:typing',
                    'data' => [
                        'chatroom_id' => $chatroom_id,
                        'user_id' => $user_id,
                        'is_typing' => false
                    ]
                ]);
            } else {
                $chatroom_stmt->close();
            }
        } catch (Exception $e) {
            // Silent fail for typing events
        }
    }

    /**
     * Handle mark messages as read.
     * Friendship is NOT required — receipts for existing threads must still work.
     * Supports both 1:1 chat conversations and system / assistant notice messages.
     */
    private function handleMarkRead(ConnectionInterface $conn, $data)
    {
        $logDir = __DIR__ . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        $logLine = date('Y-m-d H:i:s') . " [WS_MARK_READ] " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
        @file_put_contents($logDir . '/chat_mark_read.log', $logLine, FILE_APPEND);

        $chatroom_id = (int) ($data['chatroom_id'] ?? $data['conversation_id'] ?? $data['room_id'] ?? 0);
        $user_id = (int) ($data['user_id'] ?? 0);
        $other_user_id = (int) ($data['other_user_id'] ?? $data['receiver_id'] ?? $data['to_user_id'] ?? 0);

        if ($user_id <= 0) {
            $this->sendError($conn, 'user_id is required');
            return;
        }

        $type = strtolower(trim((string) ($data['type'] ?? '')));
        $rawMsgId = $data['message_ids'] ?? $data['message_id'] ?? $data['id'] ?? $data['notice_id'] ?? null;
        $isExplicitNotice = in_array($type, ['notice', 'system', 'assistant', 'admin', 'user_message'], true);
        $isNoticePayload = ($other_user_id <= 0 && $chatroom_id <= 0) && ($rawMsgId !== null || $isExplicitNotice);

        if ($isExplicitNotice || $isNoticePayload) {
            $this->handleMarkNoticeRead($conn, $user_id, $data);
            return;
        }

        try {
            $resolved = chat_resolve_chatroom_for_user(
                $this->conn,
                $user_id,
                $chatroom_id,
                $other_user_id,
                true
            );
            if (empty($resolved['ok']) || ((int) ($resolved['other_user_id'] ?? 0) <= 0)) {
                // If no conversation resolved, check if this was actually a notice/system message call
                if ($rawMsgId !== null) {
                    $this->handleMarkNoticeRead($conn, $user_id, $data);
                    return;
                }

                // Match HTTP mark_as_read: nothing to mark is success, not a hard error.
                $this->sendSuccess($conn, 'No conversation to mark as read', [
                    'event' => 'messages:read',
                    'data' => [
                        'chatroom_id' => 0,
                        'user_id' => $user_id,
                        'unread_count' => 0,
                        'deferred' => true,
                    ]
                ]);
                return;
            }

            $chatroom_id = (int) ($resolved['chatroom_id'] ?? 0);
            $other_user_id = (int) $resolved['other_user_id'];
            $user_id = gift_resolve_user_id($this->conn, $user_id);

            $receipt = chat_reset_unread($this->conn, $user_id, $other_user_id, $chatroom_id);
            $chatroom_id = (int) ($receipt['chatroom_id'] ?? $chatroom_id);
            if ($chatroom_id > 0) {
                $this->setConnectionOpenChat($conn, $chatroom_id);
            }

            $messageIds = $receipt['message_ids'] ?? [];
            $readAt = $receipt['read_at'] ?? chat_iso8601(date('Y-m-d H:i:s'));
            $readPayload = [
                'chatroom_id' => $chatroom_id,
                'message_ids' => $messageIds,
                'read_at' => $readAt,
                'read_by' => $user_id,
                'reader_id' => $user_id,
                'user_id' => $user_id,
                'other_user_id' => $other_user_id,
                'unread_count' => 0,
                'sender_id' => $other_user_id,
            ];

            $this->sendSuccess($conn, 'Messages marked as read', [
                'event' => 'messages:read',
                'data' => $readPayload,
            ]);

            // Notify original sender only (2 blue ticks).
            if ($other_user_id > 0) {
                $senderEvent = [
                    'status' => 'success',
                    'event' => 'message:read',
                    'data' => $readPayload,
                ];
                $this->broadcastToUserFlexible($other_user_id, $senderEvent);
                $this->broadcastToUserFlexible($other_user_id, array_merge($senderEvent, [
                    'event' => 'chat:messages_read',
                ]));
            }

        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to mark messages as read: ' . $e->getMessage());
        }
    }

    /**
     * Mark system notice / assistant user_messages as read.
     * Supports matching either user_messages.id or user_messages.message_id (admin_messages.id).
     */
    private function handleMarkNoticeRead(ConnectionInterface $conn, int $userId, array $data): void
    {
        try {
            $this->checkDatabaseConnection();
            $userId = gift_resolve_user_id($this->conn, $userId);
            $rawMsgId = $data['message_ids'] ?? $data['message_id'] ?? $data['id'] ?? $data['notice_id'] ?? null;
            $markAllRaw = $data['mark_all'] ?? $data['all'] ?? false;
            $markAll = in_array($markAllRaw, [true, 1, '1', 'true', 'yes'], true);
            $targetIds = [];
            if (!$markAll) {
                if (is_array($rawMsgId)) {
                    foreach ($rawMsgId as $m) {
                        $val = (int) $m;
                        if ($val > 0) {
                            $targetIds[] = $val;
                        }
                    }
                } elseif ($rawMsgId !== null && (int) $rawMsgId > 0) {
                    $targetIds[] = (int) $rawMsgId;
                }
            }

            if (!$markAll && !empty($targetIds)) {
                $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
                $types = str_repeat('i', count($targetIds));
                $stmt = $this->conn->prepare("
                    UPDATE user_messages
                    SET is_read = 1
                    WHERE user_id = ? AND (id IN ($placeholders) OR message_id IN ($placeholders))
                ");
                if ($stmt) {
                    $allTypes = 'i' . $types . $types;
                    $allParams = array_merge([$userId], $targetIds, $targetIds);
                    $stmt->bind_param($allTypes, ...$allParams);
                    $stmt->execute();
                    $stmt->close();
                }
            } else {
                // If no specific message ID sent, mark all unread notices for this user as read
                $stmt = $this->conn->prepare("UPDATE user_messages SET is_read = 1 WHERE user_id = ? AND (is_read = 0 OR is_read IS NULL)");
                if ($stmt) {
                    $stmt->bind_param('i', $userId);
                    $stmt->execute();
                    $stmt->close();
                }
            }

            // Get remaining unread count for user_messages
            $countStmt = $this->conn->prepare("
                SELECT COUNT(*) as total, SUM(CASE WHEN is_read = 0 OR is_read IS NULL THEN 1 ELSE 0 END) as unread
                FROM user_messages
                WHERE user_id = ?
            ");
            $unreadCount = 0;
            $totalCount = 0;
            if ($countStmt) {
                $countStmt->bind_param('i', $userId);
                $countStmt->execute();
                $cRow = $countStmt->get_result()->fetch_assoc();
                $unreadCount = (int) ($cRow['unread'] ?? 0);
                $totalCount = (int) ($cRow['total'] ?? 0);
                $countStmt->close();
            }

            $payload = [
                'type' => 'notice',
                'user_id' => $userId,
                'message_ids' => $targetIds,
                'unread_count' => $unreadCount,
                'total_messages' => $totalCount,
                'read_at' => chat_iso8601(date('Y-m-d H:i:s')),
            ];

            $this->sendSuccess($conn, 'Notice marked as read', [
                'event' => 'messages:read',
                'data' => $payload,
            ]);

            // Broadcast to all active connections of this user so badges update everywhere
            $this->broadcastToUserFlexible($userId, [
                'status' => 'success',
                'event' => 'notice:read',
                'data' => $payload,
            ]);
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to mark notice as read: ' . $e->getMessage());
        }
    }

    private function handleMarkDelivered(ConnectionInterface $conn, $data)
    {
        $chatroom_id = (int) ($data['chatroom_id'] ?? $data['conversation_id'] ?? $data['room_id'] ?? 0);
        $user_id = (int) ($data['user_id'] ?? 0);
        $other_user_id = (int) ($data['other_user_id'] ?? $data['sender_id'] ?? $data['from_user_id'] ?? 0);
        $rawIds = $data['message_ids'] ?? $data['message_id'] ?? [];
        if (!is_array($rawIds)) {
            $rawIds = $rawIds !== '' && $rawIds !== null ? [(int) $rawIds] : [];
        }

        if ($user_id <= 0) {
            $this->sendError($conn, 'user_id is required');
            return;
        }
        if ($chatroom_id <= 0 && $other_user_id <= 0) {
            $this->sendError($conn, 'chatroom_id or other_user_id is required');
            return;
        }

        try {
            $resolved = chat_resolve_chatroom_for_user(
                $this->conn,
                $user_id,
                $chatroom_id,
                $other_user_id,
                true
            );
            if (empty($resolved['ok']) || ((int) ($resolved['other_user_id'] ?? 0) <= 0)) {
                $this->sendError($conn, (string) ($resolved['message'] ?? 'Chatroom not found'));
                return;
            }

            $chatroom_id = (int) ($resolved['chatroom_id'] ?? 0);
            $other_user_id = (int) $resolved['other_user_id'];
            $user_id = gift_resolve_user_id($this->conn, $user_id);

            $receipt = chat_mark_messages_delivered(
                $this->conn,
                $user_id,
                $other_user_id,
                $chatroom_id,
                $rawIds
            );
            $chatroom_id = (int) ($receipt['chatroom_id'] ?? $chatroom_id);
            $messageIds = $receipt['message_ids'] ?? [];
            $deliveredAt = $receipt['delivered_at'] ?? chat_iso8601(date('Y-m-d H:i:s'));
            $payload = [
                'chatroom_id' => $chatroom_id,
                'message_ids' => $messageIds,
                'delivered_at' => $deliveredAt,
                'delivered_by' => $user_id,
                'other_user_id' => $other_user_id,
                'sender_id' => $other_user_id,
            ];

            $this->sendSuccess($conn, 'Messages marked as delivered', [
                'event' => 'message:delivered',
                'data' => $payload,
            ]);

            if ($other_user_id > 0 && $messageIds !== []) {
                $senderEvent = [
                    'status' => 'success',
                    'event' => 'message:delivered',
                    'data' => $payload,
                ];
                $this->broadcastToUserFlexible($other_user_id, $senderEvent);
                $this->broadcastToUserFlexible($other_user_id, array_merge($senderEvent, [
                    'event' => 'message_delivered',
                ]));
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to mark messages as delivered: ' . $e->getMessage());
        }
    }

    private function handleUpdateUserStatus(ConnectionInterface $conn, $data)
    {
        $connId = $this->getConnectionId($conn);
        $authId = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? $authId);
        if ($userId <= 0) {
            $userId = $authId;
        }
        $status = strtolower(trim((string) ($data['status'] ?? 'online')));
        if (!in_array($status, ['online', 'offline', 'away', 'busy'], true)) {
            $this->sendError($conn, 'status must be online, offline, away, or busy');
            return;
        }
        $isOnline = $status !== 'offline';
        if (!$isOnline) {
            $this->pendingOffline[$userId] = time() - $this->offlineGraceSeconds;
            $this->processOfflineGrace();
        } else {
            unset($this->pendingOffline[$userId]);
            chat_presence_set($this->conn, $userId, true, $status, null);
            $this->broadcastPresence($userId, true, $status);
        }
        $this->sendSuccess($conn, 'Status updated', [
            'event' => 'user:online_status',
            'data' => [
                'user_id' => $userId,
                'is_online' => $isOnline,
                'status' => $status,
            ],
        ]);
    }

    private function handleCloseChat(ConnectionInterface $conn, $data)
    {
        $connId = $this->getConnectionId($conn);
        $userId = (int) ($this->userConnections[$connId]['user_id'] ?? $data['user_id'] ?? 0);
        $this->setConnectionOpenChat($conn, 0);
        if ($userId > 0) {
            chat_presence_set($this->conn, $userId, true, 'online', 0);
        }
        $this->sendSuccess($conn, 'Chat closed', [
            'event' => 'chat:closed',
            'data' => ['user_id' => $userId],
        ]);
    }

    /**
     * Get or create chatroom between two users (ref-aware: id + unique_user_id).
     * Never inserts a twin room for the same peer pair.
     */
    private function getOrCreateChatroom($user1_id, $user2_id)
    {
        $user1_id = $this->resolveUserId($user1_id);
        $user2_id = $this->resolveUserId($user2_id);
        if ($user1_id <= 0 || $user2_id <= 0) {
            throw new Exception('Invalid users for chatroom');
        }
        if (function_exists('chat_get_or_create_chatroom')) {
            $id = (int) chat_get_or_create_chatroom($this->conn, $user1_id, $user2_id);
            if ($id > 0) {
                return $id;
            }
            throw new Exception('Failed to resolve chatroom');
        }
        // Fallback lookup only
        $check_stmt = $this->safeQuery("
            SELECT id FROM chatrooms 
            WHERE (user1_id = ? AND user2_id = ?) OR (user1_id = ? AND user2_id = ?)
            LIMIT 1
        ", [$user1_id, $user2_id, $user2_id, $user1_id]);
        $result = $check_stmt->get_result();
        if ($result->num_rows > 0) {
            $chatroom = $result->fetch_assoc();
            $chatroom_id = (int) $chatroom['id'];
            $check_stmt->close();
            return $chatroom_id;
        }
        $check_stmt->close();
        throw new Exception('chat_get_or_create_chatroom unavailable');
    }

    /** True if $userId (or its id/unique refs) is a participant of the room row. */
    private function userInChatroomRefs(int $userId, int $u1, int $u2): bool
    {
        $refs = [$userId];
        if (function_exists('chat_user_refs')) {
            $refs = chat_user_refs($this->conn, $userId);
        } elseif (function_exists('gift_resolve_user_id')) {
            $resolved = gift_resolve_user_id($this->conn, $userId);
            if ($resolved > 0) {
                $refs[] = $resolved;
            }
        }
        $refs = array_values(array_unique(array_filter(array_map('intval', $refs))));
        return in_array($u1, $refs, true) || in_array($u2, $refs, true);
    }

    private function broadcastToUser($user_id, $message, $excludeConnection = null)
    {
        return $this->broadcastToUserFlexible((int) $user_id, $message, $excludeConnection);
    }

    /**
     * Deliver to connected sockets matching internal id or unique_user_id ref.
     */
    private function broadcastToUserFlexible($userRef, $message, $excludeConnection = null)
    {
        $targets = $this->resolveUserIdTargets($userRef);
        if ($targets === []) {
            return 0;
        }
        $sent = 0;
        $excludeId = $excludeConnection ? $this->getConnectionId($excludeConnection) : null;
        foreach ($this->userConnections as $connId => $userInfo) {
            if (!empty($userInfo['internal'])) {
                continue;
            }
            $connUid = (int) ($userInfo['user_id'] ?? 0);
            $rawUid = trim((string) ($userInfo['raw_user_id'] ?? ''));
            $match = in_array($connUid, $targets, true)
                || ($rawUid !== '' && in_array((int) $rawUid, $targets, true));
            if (!$match) {
                continue;
            }
            if ($excludeId !== null && $excludeId === $connId) {
                continue;
            }
            try {
                $userInfo['connection']->send(json_encode($message));
                $sent++;
                echo "📤 Broadcasted to user ref $userRef (conn uid=$connUid): " . ($message['event'] ?? '') . "\n";
            } catch (Exception $e) {
                echo "❌ Error broadcasting to user ref $userRef: {$e->getMessage()}\n";
            }
        }
        return $sent;
    }

    /** @return int[] */
    private function resolveUserIdTargets($userRef): array
    {
        $targets = [];
        $internal = 0;
        if ($this->conn instanceof mysqli && function_exists('gift_resolve_user_id')) {
            $internal = gift_resolve_user_id($this->conn, $userRef);
        } else {
            $internal = (int) $userRef;
        }
        if ($internal > 0) {
            $targets[] = $internal;
        }
        $raw = trim((string) $userRef);
        if ($raw !== '' && ctype_digit($raw)) {
            $n = (int) $raw;
            if ($n > 0 && !in_array($n, $targets, true)) {
                $targets[] = $n;
            }
        }
        if ($this->conn instanceof mysqli && $internal > 0) {
            $stmt = $this->conn->prepare('SELECT unique_user_id FROM users WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $internal);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $unique = (int) ($row['unique_user_id'] ?? 0);
                if ($unique > 0 && !in_array($unique, $targets, true)) {
                    $targets[] = $unique;
                }
            }
        }
        return $targets;
    }

    private function deliverChatPush(string $event, array $payload): int
    {
        $sender = (int) ($payload['sender_id'] ?? $payload['from_user_id'] ?? 0);
        $receiver = (int) ($payload['receiver_id'] ?? $payload['to_user_id'] ?? 0);
        if (in_array($event, ['chat:message', 'message:new', 'message:received', 'message:sent'], true)) {
            $data = $this->enrichIncomingMessagePayload($payload, $sender, $receiver);
            $sent = 0;
            if ($event === 'message:sent') {
                if ($sender > 0) {
                    $sent += $this->broadcastToUserFlexible($sender, [
                        'status' => 'success',
                        'event' => 'message:sent',
                        'data' => $data,
                    ]);
                }
                return $sent;
            }
            if ($receiver > 0) {
                $sent += $this->broadcastToUserFlexible($receiver, [
                    'status' => 'success',
                    'event' => 'message:new',
                    'data' => $data,
                ]);
            }
            if ($sender > 0 && $event === 'chat:message') {
                $sent += $this->broadcastToUserFlexible($sender, [
                    'status' => 'success',
                    'event' => 'message:sent',
                    'data' => $data,
                ]);
            }
            return $sent;
        }

        // Delivery / read receipts → original sender only
        if (in_array($event, [
            'message:delivered',
            'message_delivered',
            'message:read',
            'messages:read',
            'chat:messages_read',
        ], true)) {
            $notifyId = (int) ($payload['notify_user_id']
                ?? $payload['deliver_to_user_id']
                ?? $payload['sender_id']
                ?? $sender
                ?? 0);
            if ($notifyId <= 0) {
                return 0;
            }
            return $this->broadcastToUserFlexible($notifyId, [
                'status' => 'success',
                'event' => $event,
                'data' => $payload,
            ]);
        }

        if ($event === 'user:online_status' || $event === 'user:status') {
            $uid = (int) ($payload['user_id'] ?? 0);
            $status = (string) ($payload['status'] ?? 'online');
            $isOnline = array_key_exists('is_online', $payload)
                ? (bool) $payload['is_online']
                : ($status !== 'offline');
            return $this->broadcastPresence($uid, $isOnline, $status);
        }

        $sent = 0;
        $primary = [
            'status' => 'success',
            'event' => $event,
            'data' => $payload,
        ];
        foreach (array_unique(array_filter([$receiver, $sender])) as $uid) {
            $sent += $this->broadcastToUserFlexible($uid, $primary);
        }
        return $sent;
    }

    private function handlePushEvent(ConnectionInterface $conn, array $data): void
    {
        require_once __DIR__ . '/websocket_push_helper.php';
        $token = (string) ($data['token'] ?? '');
        if ($token !== ws_internal_token()) {
            $this->sendError($conn, 'Unauthorized');
            return;
        }

        $event = (string) ($data['event'] ?? '');
        $payload = is_array($data['data'] ?? null) ? $data['data'] : [];
        if ($event === '') {
            $this->sendError($conn, 'event is required');
            return;
        }

        if ($event === 'session_replaced' || $event === 'force_logout') {
            $targetUid = (int) ($payload['user_id'] ?? $data['user_id'] ?? $data['deliver_to_user_id'] ?? 0);
            if ($targetUid > 0) {
                $msgText = $payload['message'] ?? (defined('SESSION_REPLACED_MESSAGE') ? SESSION_REPLACED_MESSAGE : 'Someone has logged in with another device');
                $logoutMsg = json_encode([
                    'event' => 'session_replaced',
                    'action' => 'force_logout',
                    'code' => 'session_replaced',
                    'type' => 'session_replaced',
                    'user_id' => $targetUid,
                    'message' => $msgText,
                    'reason' => 'session_replaced',
                ], JSON_UNESCAPED_UNICODE);
                $kicked = 0;
                foreach ($this->userConnections as $cId => $userInfo) {
                    if (!empty($userInfo['internal'])) {
                        continue;
                    }
                    $cUser = (int) ($userInfo['user_id'] ?? 0);
                    $cRawUser = (int) ($userInfo['raw_user_id'] ?? 0);
                    if ($cUser !== $targetUid && $cRawUser !== $targetUid) {
                        continue;
                    }
                    $keepDev = trim((string) ($payload['keep_device_id'] ?? ''));
                    $connDev = trim((string) ($userInfo['device_id'] ?? ''));
                    $db = ($this->conn instanceof mysqli) ? $this->conn : null;
                    if (function_exists('session_ws_is_current_device') && session_ws_is_current_device($db, $connDev, $keepDev)) {
                        continue;
                    }
                    $cConn = $userInfo['connection'] ?? null;
                    if ($cConn instanceof ConnectionInterface) {
                        try {
                            $cConn->send($logoutMsg);
                            $cConn->close();
                            $kicked++;
                        } catch (\Throwable $e) {}
                    }
                    unset($this->userConnections[$cId]);
                }
                echo "🚪 Force logout user={$targetUid} kicked={$kicked} chat connections\n";
                $conn->send(json_encode([
                    'status' => 'success',
                    'event' => 'push_ack',
                    'data' => ['kicked_connections' => $kicked, 'user_id' => $targetUid],
                ]));
                return;
            }
        }

        $delivered = $this->deliverChatPush($event, $payload);
        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'push_ack',
            'data' => ['broadcasted' => true, 'event' => $event, 'delivered' => $delivered],
        ]));
    }

    private function handlePushEventsBatch(ConnectionInterface $conn, array $data): void
    {
        require_once __DIR__ . '/websocket_push_helper.php';
        $token = (string) ($data['token'] ?? '');
        if ($token !== ws_internal_token()) {
            $this->sendError($conn, 'Unauthorized');
            return;
        }

        $events = $data['events'] ?? [];
        if (!is_array($events)) {
            $this->sendError($conn, 'events array required');
            return;
        }

        $count = 0;
        $delivered = 0;
        foreach ($events as $ev) {
            if (!is_array($ev)) {
                continue;
            }
            $event = (string) ($ev['event'] ?? '');
            if ($event === '') {
                continue;
            }
            $payload = is_array($ev['data'] ?? null) ? $ev['data'] : [];
            $delivered += $this->deliverChatPush($event, $payload);
            $count++;
        }

        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'push_ack',
            'data' => ['broadcasted' => true, 'count' => $count, 'delivered' => $delivered],
        ]));
    }

    /**
     * Broadcast message to all users in a chatroom
     */
    private function broadcastToChatroom($chatroom_id, $message, $excludeConnection = null)
    {
        try {
            // Get users in chatroom
            $users_stmt = $this->safeQuery("
                SELECT user1_id, user2_id FROM chatrooms WHERE id = ?
            ", [$chatroom_id]);

            $users_result = $users_stmt->get_result();

            if ($users_result->num_rows > 0) {
                $chatroom = $users_result->fetch_assoc();
                $user1_id = $chatroom['user1_id'];
                $user2_id = $chatroom['user2_id'];

                $users_stmt->close();

                // Broadcast to both users
                $this->broadcastToUser($user1_id, $message, $excludeConnection);
                $this->broadcastToUser($user2_id, $message, $excludeConnection);
            } else {
                $users_stmt->close();
            }
        } catch (Exception $e) {
            echo "❌ Error broadcasting to chatroom: {$e->getMessage()}\n";
        }
    }

    private function notifyUserStatus($user_id, $status)
    {
        $isOnline = ($status !== 'offline');
        $this->broadcastPresence((int) $user_id, $isOnline, (string) $status);
    }

    private function broadcastPresence(int $userId, bool $isOnline, string $status): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $event = [
            'status' => 'success',
            'event' => 'user:online_status',
            'data' => [
                'user_id' => $userId,
                'is_online' => $isOnline,
                'status' => $isOnline ? ($status ?: 'online') : 'offline',
            ],
        ];
        $sent = 0;
        $partners = [];
        try {
            $this->checkDatabaseConnection();
            $refs = [$userId];
            if (function_exists('chat_user_refs')) {
                $found = chat_user_refs($this->conn, $userId);
                if ($found) {
                    $refs = $found;
                }
            }
            foreach (chat_partner_ids($this->conn, $userId) as $oid) {
                if ($oid > 0 && $oid !== $userId) {
                    $partners[$oid] = true;
                }
            }
            $ph = implode(',', array_fill(0, count($refs), '?'));
            foreach (['chatrooms', 'chat_conversations'] as $table) {
                $tbl = $this->conn->query("SHOW TABLES LIKE '{$table}'");
                if (!$tbl || $tbl->num_rows === 0) {
                    continue;
                }
                $stmt = $this->safeQuery(
                    "SELECT user1_id, user2_id FROM `{$table}` WHERE user1_id IN ({$ph}) OR user2_id IN ({$ph})",
                    array_merge($refs, $refs)
                );
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $a = (int) $row['user1_id'];
                    $b = (int) $row['user2_id'];
                    $other = in_array($a, $refs, true) ? $b : $a;
                    if ($other > 0 && $other !== $userId) {
                        $partners[$other] = true;
                    }
                }
                $stmt->close();
            }
        } catch (Exception $e) {
            echo "⚠️ presence partner lookup failed: {$e->getMessage()}\n";
        }

        $targets = array_keys($partners);
        foreach ($targets as $otherId) {
            $sent += $this->broadcastToUser($otherId, $event);
        }
        echo "📡 user:online_status user={$userId} online=" . ($isOnline ? '1' : '0') . " partners=" . count($targets) . " sent={$sent}\n";
        return $sent;
    }

    private function countUserConnections(int $userId): int
    {
        $n = 0;
        foreach ($this->userConnections as $info) {
            if (!empty($info['internal'])) {
                continue;
            }
            if ((int) ($info['user_id'] ?? 0) === $userId) {
                $n++;
            }
        }
        return $n;
    }

    private function setConnectionOpenChat(ConnectionInterface $conn, int $chatroomId): void
    {
        $connId = $this->getConnectionId($conn);
        if (isset($this->userConnections[$connId])) {
            $this->userConnections[$connId]['open_chatroom_id'] = $chatroomId > 0 ? $chatroomId : 0;
        }
    }

    public function processOfflineGrace(): void
    {
        if ($this->pendingOffline === []) {
            return;
        }
        $now = time();
        foreach ($this->pendingOffline as $userId => $since) {
            $userId = (int) $userId;
            if ($this->countUserConnections($userId) > 0) {
                unset($this->pendingOffline[$userId]);
                continue;
            }
            if (($now - (int) $since) < $this->offlineGraceSeconds) {
                continue;
            }
            unset($this->pendingOffline[$userId]);
            chat_presence_set($this->conn, $userId, false, 'offline', 0);
            $this->broadcastPresence($userId, false, 'offline');
            echo "📴 User {$userId} marked offline after grace\n";
        }
    }

    private function enrichIncomingMessagePayload(array $payload, int $sender, int $receiver): array
    {
        $chatroomId = (int) ($payload['chatroom_id'] ?? 0);
        if ($chatroomId <= 0 && $sender > 0 && $receiver > 0) {
            $chatroomId = chat_get_or_create_chatroom($this->conn, $sender, $receiver);
        }
        $messageId = (int) ($payload['id'] ?? $payload['message_id'] ?? 0);
        $message = (string) ($payload['message'] ?? '');
        $messageType = (string) ($payload['message_type'] ?? 'text');
        $created = (string) ($payload['created_at'] ?? date('Y-m-d H:i:s'));
        $senderProfile = [
            'id' => $sender,
            'name' => (string) ($payload['sender_name'] ?? ''),
            'username' => (string) ($payload['sender_username'] ?? ''),
            'profile_url' => (string) ($payload['sender_profile_url'] ?? ''),
        ];
        if ($sender > 0 && $senderProfile['name'] === '') {
            $senderProfile = chat_sender_profile($this->conn, $sender);
        }
        $media = $payload['media_url'] ?? null;
        $data = chat_build_message_payload(
            $messageId,
            $chatroomId,
            $sender,
            $receiver,
            $message,
            $created,
            $senderProfile,
            $messageType,
            is_string($media) ? $media : null
        );
        return array_merge($payload, $data);
    }

    /**
     * Send success response
     */
    private function sendSuccess(ConnectionInterface $conn, $message, $data = [])
    {
        $response = array_merge([
            'status' => 'success',
            'message' => $message
        ], $data);
        $conn->send(json_encode($response));
    }

    /**
     * Send error response
     */
    private function sendError(ConnectionInterface $conn, $message)
    {
        $response = [
            'status' => 'error',
            'message' => $message
        ];
        $conn->send(json_encode($response));
    }
}

// 🚀 Start WebSocket Server
echo "🚀 Starting User Chat WebSocket Server...\n";

$port = (int) (getenv('CHAT_WS_PORT') ?: 8088);

require_once __DIR__ . '/backend_gate.php';
$chatApp = new UserChatWebSocket();
$chatGate = new BackendGateWs($chatApp);
$server = IoServer::factory(
    new HttpServer(
        new WsServer($chatGate)
    ),
    $port
);
if (isset($server->loop)) {
    $chatApp->setLoop($server->loop);
}
require_once __DIR__ . '/websocket_keepalive_helper.php';
backend_gate_arm($server, $chatGate);
ws_register_keepalive($server, $chatApp, 15.0);

echo "✅ User Chat WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "💡 Make sure to allow port $port in your firewall\n";
echo "💓 Keepalive ping: every 15s (slow-net friendly)\n";
echo "⏳ Offline grace: 180s before marking user offline\n";

$server->run();
?>