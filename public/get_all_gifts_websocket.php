<?php

/**
 * GIFTS MANAGEMENT WEBSOCKET SERVER
 * Real-time gift management using WebSockets
 * Handles gift listing, filtering, sending, and real-time updates
 */

require_once 'vendor/autoload.php';
require_once 'wealth_level_helper.php';
require_once __DIR__ . '/user_level_helpers.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/broadcast_message_helper.php';
require_once __DIR__ . '/session_auth_helper.php';
require_once __DIR__ . '/websocket_push_helper.php';
require_once __DIR__ . '/global_gift_helper.php';

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class GiftsWebSocket implements MessageComponentInterface
{
    protected $clients;
    protected $userConnections;
    /** @var array<string, array<string, true>> roomKey => connId => true */
    protected $connectionsByRoom = [];
    /** @var array<string,int> gift_send_id => ts (dedupe global fan-out) */
    protected $recentGlobalSends = [];
    protected $giftsData;
    protected $conn; // Database connection

    // ✅ Database connection settings
    private $db_host;
    private $db_user;
    private $db_pass;
    private $db_name;
    private $appApiToken = '';

    public function __construct()
    {
        $this->clients = new \SplObjectStorage;
        $this->userConnections = [];
        $this->giftsData = [];
        $this->initializeDatabase();

        echo "🎁 Gifts WebSocket Server Started\n";
        echo "📡 Listening on port 8085\n";
    }

    /**
     * Initialize database connection
     */
    private function initializeDatabase()
    {
        try {
            // Include your config file
            include 'websocket_config.php';
            $this->appApiToken = (string) ($API_TOKEN ?? $GLOBALS['API_TOKEN'] ?? '');

            // Store credentials for reconnection (must match websocket_config.php)
            $this->db_host = $this->normalizeDbHost((string) ($host ?? 'localhost'));
            $this->db_user = $user ?? 'root';
            $this->db_pass = $pass ?? '';
            $this->db_name = $this->resolveDbName($db ?? null);

            $this->conn = $conn;
            echo "✅ Database connection established\n";

            // Set connection parameters to prevent timeout
            if ($this->conn) {
            $this->conn->query("SET SESSION wait_timeout=28800"); // 8 hours
            $this->conn->query("SET SESSION interactive_timeout=28800");
            $this->conn->query("SET SESSION net_read_timeout=60");
            $this->conn->query("SET SESSION net_write_timeout=60");
            }
        } catch (Exception $e) {
            echo "❌ Database connection failed: " . $e->getMessage() . "\n";
        }
    }


    /**
     * Strip persistent mysqli prefix — WS must use plain host.
     */
    private function normalizeDbHost(string $host): string
    {
        return str_starts_with($host, 'p:') ? substr($host, 2) : $host;
    }

    private function resolveDbName($db): string
    {
        $name = trim((string) $db);
        if ($name !== '') {
            return $name;
        }
        $env = getenv('DB_NAME');
        if ($env !== false && trim((string) $env) !== '') {
            return trim((string) $env);
        }
        return 'swanstar_api';
    }

    /**
     * Ensure default schema is selected (mysqli ping can reconnect without a DB).
     */
    private function ensureDatabaseSelected(): bool
    {
        if (!$this->conn) {
            return $this->reconnectDatabase();
        }
        try {
            $result = $this->conn->query('SELECT DATABASE() AS db');
            if ($result) {
                $row = $result->fetch_assoc();
                if (!empty($row['db'])) {
                    return true;
                }
            }
        } catch (Exception $e) {
            echo '⚠️ ensureDatabaseSelected: ' . $e->getMessage() . "\n";
        }
        return $this->reconnectDatabase();
    }

    /**
     * ✅ Check and reconnect database if needed
     */
    private function checkDatabaseConnection()
    {
        try {
            if ($this->conn && @$this->conn->ping()) {
                return $this->ensureDatabaseSelected();
            }
            echo "⚠️ Database connection lost, reconnecting...\n";
            return $this->reconnectDatabase();
        } catch (Exception $e) {
            echo "⚠️ Database ping failed: " . $e->getMessage() . "\n";
            return $this->reconnectDatabase();
        }
    }
    /**
     * ✅ Reconnect to database
     */
    private function reconnectDatabase()
    {
        try {
            if ($this->conn) {
                $this->conn->close();
            }

            $this->db_name = $this->resolveDbName($this->db_name);
            $this->conn = new mysqli(
                $this->normalizeDbHost((string) $this->db_host),
                $this->db_user,
                $this->db_pass,
                $this->db_name
            );

            if ($this->conn->connect_error) {
                throw new Exception("Connection failed: " . $this->conn->connect_error);
            }

            if (!$this->conn->select_db($this->db_name)) {
                throw new Exception('No database selected (db=' . $this->db_name . ')');
            }

            $this->conn->set_charset('utf8mb4');
            $this->conn->query("SET SESSION wait_timeout=28800");
            $this->conn->query("SET SESSION interactive_timeout=28800");

            echo "✅ Database reconnected successfully\n";
            return true;
        } catch (Exception $e) {
            echo "❌ Database reconnection failed: " . $e->getMessage() . "\n";
            return false;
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

            $userId = isset($params['user_id']) ? (int) $params['user_id'] : 0;
            $roomId = isset($params['room_id']) ? trim((string) $params['room_id']) : '';
            if ($roomId !== '' && is_numeric($roomId) && (int) $roomId > 0) {
                $roomId = (string) ((int) $roomId);
            }
            $isInternal = isset($params['internal']) && (string) $params['internal'] === '1';
            $peerAddress = (string) $conn->remoteAddress;
            $peerIp = filter_var($peerAddress, FILTER_VALIDATE_IP) ? $peerAddress
                : trim((string) parse_url(str_contains($peerAddress, '://') ? $peerAddress : 'tcp://' . $peerAddress, PHP_URL_HOST), '[]');
            $realIp = trim($request->getHeaderLine('X-Real-IP'));
            // Only our loopback Nginx peer may supply the overwritten X-Real-IP header.
            $isLoopback = in_array($peerIp, ['127.0.0.1', '::1'], true);
            $clientIp = $isLoopback && $realIp !== '' ? $realIp : $peerIp;
            $authTokens = array_intersect_key($params, array_flip(['api_token', 'token', 'login_token']));

            $userCountry = null;
            if (!empty($params['country'])) {
                $userCountry = trim((string) $params['country']);
            } elseif (!empty($params['country_code'])) {
                $userCountry = trim((string) $params['country_code']);
            }
            if (!$userCountry && $userId > 0 && $this->conn instanceof mysqli) {
                $userCountry = room_lookup_user_country($this->conn, $userId);
            }

            $deviceId = isset($params['device_id']) ? trim((string) $params['device_id']) : (isset($params['deviceId']) ? trim((string) $params['deviceId']) : '');
            if ($userId > 0 && !$isInternal && $deviceId !== '' && $this->conn instanceof mysqli) {
                if (is_file(__DIR__ . '/session_auth_helper.php')) {
                    require_once __DIR__ . '/session_auth_helper.php';
                }
                $enforceSingle = function_exists('session_is_single_device_enforced') ? session_is_single_device_enforced($this->conn) : true;
                if ($enforceSingle && function_exists('session_device_conflict')) {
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

            $this->userConnections[$connId] = [
                'user_id' => $userId > 0 ? $userId : null,
                'auth_user_id' => $userId > 0 ? gift_resolve_user_id($this->conn, $userId) : 0,
                'auth_tokens' => $authTokens,
                'client_ip' => filter_var($clientIp, FILTER_VALIDATE_IP) ? $clientIp : '',
                'origin' => trim($request->getHeaderLine('Origin')),
                'user_agent' => $request->getHeaderLine('User-Agent'),
                'internal_direct' => $isInternal && $isLoopback && $realIp === '' && $request->getHeaderLine('X-Forwarded-For') === '',
                'device_id' => $deviceId,
                'room_id' => $roomId !== '' ? $roomId : null,
                'username' => $params['username'] ?? null,
                'user_name' => $params['name'] ?? null,
                'profile_url' => $params['profile_url'] ?? null,
                'country' => $userCountry,
                'country_code' => !empty($params['country_code']) ? trim((string) $params['country_code']) : ($userCountry ? room_country_iso_upper($userCountry) : null),
                'internal' => $isInternal,
                'connection' => $conn,
            ];
            if ($roomId !== '' && !$isInternal) {
                $this->indexGiftRoomConnection($connId, $roomId);
            }

            if ($userId > 0) {
                echo "👤 User $userId connected room=" . ($roomId !== '' ? $roomId : '-') . " (Connection: $connId)\n";
            } else {
                echo "⚠️ Connection without user_id room=" . ($roomId !== '' ? $roomId : '-') . ": {$connId}\n";
            }
        } catch (Exception $e) {
            echo "❌ Error extracting query params: {$e->getMessage()}\n";
        }

        echo "🔗 New connection: {$connId}\n";
    }

    private function authorizeWsUserAction(ConnectionInterface $conn, int $userId, array $data): bool
    {
        $meta = $this->userConnections[$this->getConnectionId($conn)] ?? [];
        try {
            if ($userId <= 0 || !$this->checkDatabaseConnection()) {
                $this->sendError($conn, 'Unauthorized');
                return false;
            }
            $stmt = $this->conn->prepare('SELECT api_token, is_banned FROM users WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$user || (int) $user['is_banned'] !== 0) {
                $this->sendError($conn, 'Unauthorized');
                return false;
            }

            $storedToken = trim((string) ($user['api_token'] ?? ''));
            $tokens = array_values($meta['auth_tokens'] ?? []);
            foreach (['api_token', 'token', 'login_token'] as $key) {
                if (array_key_exists($key, $data)) {
                    $tokens[] = $data[$key];
                }
            }
            // A blank field and the shared app token are not a user session.
            // They must not veto a valid login token, and they must not block
            // the official app once this phone has logged in.
            $userTokens = [];
            foreach ($tokens as $token) {
                if (!is_string($token)) {
                    $userTokens[] = "\0";
                    continue;
                }
                if (trim($token) === '') {
                    continue;
                }
                $token = trim($token);
                if (!empty($meta['internal_direct']) && hash_equals(ws_internal_token(), $token)) {
                    return true;
                }
                if ($this->appApiToken !== '' && hash_equals($this->appApiToken, $token)) {
                    continue;
                }
                $userTokens[] = $token;
            }
            $sawUserToken = $userTokens !== [];
            if ($storedToken !== '') {
                foreach ($userTokens as $token) {
                    if (hash_equals($storedToken, $token) || session_is_token_recently_valid($userId, $token)) {
                        return true;
                    }
                }
            } else {
                // Nothing stored yet. A stale value is not a credential.
                $sawUserToken = false;
            }
            if ($sawUserToken) {
                $this->sendError($conn, 'Unauthorized');
                return false;
            }

            // No user token was sent. The official app is allowed on the phone
            // that logged in: same recent IP, or the device saved at login.
            if ((int) ($meta['auth_user_id'] ?? 0) !== $userId
                || ($meta['origin'] ?? '') !== ''
                || !str_starts_with((string) ($meta['user_agent'] ?? ''), 'Dart/')
                || empty($meta['client_ip'])) {
                $this->sendError($conn, 'Unauthorized');
                return false;
            }
            $ip = $meta['client_ip'];
            $deviceId = trim((string) ($meta['device_id'] ?? ''));
            $matched = false;
            $stmt = $this->conn->prepare('SELECT 1 FROM user_login_ips WHERE user_id = ? AND ip_address = ? AND logged_at >= (NOW() - INTERVAL 14 DAY) LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('is', $userId, $ip);
                $stmt->execute();
                $matched = (bool) $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
            if (!$matched && $deviceId !== '') {
                $stmt = $this->conn->prepare('SELECT 1 FROM users WHERE id = ? AND last_device_id = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('is', $userId, $deviceId);
                    $stmt->execute();
                    $matched = (bool) $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                }
            }
            if (!$matched && $storedToken === '') {
                $stmt = $this->conn->prepare('SELECT 1 FROM user_login_ips WHERE user_id = ? AND logged_at >= (NOW() - INTERVAL 14 DAY) LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('i', $userId);
                    $stmt->execute();
                    $matched = (bool) $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                }
            }
            if ($matched) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Gift WS authorization failed: ' . get_class($e));
        }
        $this->sendError($conn, 'Unauthorized');
        return false;
    }

    public function onMessage(ConnectionInterface $from, $msg)
    {
        try {
            $data = json_decode($msg, true);

            if (!$data || !isset($data['action'])) {
                $this->sendError($from, 'Invalid message format');
                return;
            }

            $action = $data['action'];
            $userId = $data['user_id'] ?? null;

            echo "📨 Action: $action, User: $userId\n";

            switch ($action) {
                case 'ping':
                    $from->send(json_encode([
                        'event' => 'pong',
                        'action' => 'pong',
                        'timestamp' => time()
                    ]));
                    break;

                case 'get_gifts':
                    $this->handleGetGifts($from, $data);
                    break;

                case 'get_gift_by_id':
                    $this->handleGetGiftById($from, $data);
                    break;

                case 'filter_gifts':
                    $this->handleFilterGifts($from, $data);
                    break;

                case 'search_gifts':
                    $this->handleSearchGifts($from, $data);
                    break;

                case 'refresh_gifts':
                    $this->handleRefreshGifts($from, $data);
                    break;

                case 'send_gift':
                    $this->handleSendGift($from, $data);
                    break;

                case 'join_room':
                case 'set_room':
                case 'enter_room':
                    $this->handleJoinRoom($from, $data);
                    break;

                case 'leave_room':
                    $this->handleLeaveRoom($from, $data);
                    break;

                case 'get_user_balance':
                    $this->handleGetUserBalance($from, $data);
                    break;

                case 'push_event':
                    $this->handlePushEvent($from, $data);
                    break;

                case 'push_events':
                    $this->handlePushEventsBatch($from, $data);
                    break;

                case 'send_global_message':
                case 'global_message':
                case 'global_flying_message':
                    $this->handleSendGlobalMessage($from, $data);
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
            $this->unindexGiftRoomConnection($connId, $userInfo['room_id'] ?? '');
            echo "👋 User {$userInfo['user_id']} disconnected (Connection: $connId)\n";
            unset($this->userConnections[$connId]);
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

    /**
     * Categories excluded from the public gift-getting API.
     * For now: 'lucky' is served by its own dedicated lucky gift API,
     * so it is excluded from the general gift lists and search.
     */
    private function getExcludedCategories(): array
    {
        require_once __DIR__ . '/gift_category_helpers.php';
        return gift_excluded_categories($this->conn instanceof mysqli ? $this->conn : null);
    }

    /**
     * Handle get all gifts request
     */
    private function handleGetGifts(ConnectionInterface $conn, $data)
    {
        try {
            // ✅ Check database connection before operation
            if (!$this->checkDatabaseConnection()) {
                $this->sendError($conn, 'Database connection issue. Please try again.');
                return;
            }

            $filters = [
                'category' => $data['category'] ?? 'all',
                'coin_type' => $data['coin_type'] ?? 'all',
                'is_active' => $data['is_active'] ?? 1,
                'limit' => $data['limit'] ?? 50,
                'offset' => $data['offset'] ?? 0,
                'page' => $data['page'] ?? 1,
                'lite' => !empty($data['lite']) || in_array(strtolower((string) ($data['fields'] ?? '')), ['lite', 'light', 'minimal'], true),
                'updated_since' => $data['updated_since'] ?? $data['since'] ?? null,
            ];

            $gifts = $this->fetchGiftsFromDatabase($filters);

            $response = [
                "event" => "gifts:list",
                "data" => $gifts
            ];

            $conn->send(json_encode($response));
            echo "✅ Sent gifts list to user {$data['user_id']}\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to fetch gifts: ' . $e->getMessage());
        }
    }

    /**
     * Handle get gift by ID
     */
    private function handleGetGiftById(ConnectionInterface $conn, $data)
    {
        $giftId = $data['gift_id'] ?? null;

        if (!$giftId) {
            $this->sendError($conn, 'Missing gift_id');
            return;
        }

        try {
            $gift = $this->fetchGiftByIdFromDatabase($giftId);

            if ($gift) {
                $response = [
                    "event" => "gift:detail",
                    "data" => $gift
                ];
                $conn->send(json_encode($response));
                echo "✅ Sent gift detail for ID: $giftId\n";
            } else {
                $this->sendError($conn, 'Gift not found');
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to fetch gift: ' . $e->getMessage());
        }
    }

    /**
     * Handle gift filtering
     */
    private function handleFilterGifts(ConnectionInterface $conn, $data)
    {
        try {
            $filters = [
                'category' => $data['category'] ?? 'all',
                'coin_type' => $data['coin_type'] ?? 'all',
                'is_active' => $data['is_active'] ?? 1,
                'min_price' => $data['min_price'] ?? null,
                'max_price' => $data['max_price'] ?? null,
                'limit' => $data['limit'] ?? 50,
                'offset' => $data['offset'] ?? 0
            ];

            $gifts = $this->fetchGiftsFromDatabase($filters);

            $response = [
                "event" => "gifts:filtered",
                "data" => $gifts
            ];

            $conn->send(json_encode($response));
            echo "✅ Sent filtered gifts to user {$data['user_id']}\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to filter gifts: ' . $e->getMessage());
        }
    }

    /**
     * Handle gift search
     */
    private function handleSearchGifts(ConnectionInterface $conn, $data)
    {
        $searchTerm = $data['search_term'] ?? '';

        if (empty($searchTerm)) {
            $this->sendError($conn, 'Missing search term');
            return;
        }

        try {
            $gifts = $this->searchGiftsInDatabase($searchTerm);

            $response = [
                "event" => "gifts:search",
                "data" => [
                    "search_term" => $searchTerm,
                    "results" => $gifts
                ]
            ];

            $conn->send(json_encode($response));
            echo "✅ Sent search results for: '$searchTerm'\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Search failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle refresh gifts
     */
    private function handleRefreshGifts(ConnectionInterface $conn, $data)
    {
        try {
            $filters = [
                'category' => $data['category'] ?? 'all',
                'coin_type' => $data['coin_type'] ?? 'all',
                'is_active' => $data['is_active'] ?? 1,
                'limit' => $data['limit'] ?? 50
            ];

            $gifts = $this->fetchGiftsFromDatabase($filters);

            $response = [
                "event" => "gifts:refreshed",
                "data" => $gifts
            ];

            $conn->send(json_encode($response));
            echo "✅ Refreshed gifts for user {$data['user_id']}\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Refresh failed: ' . $e->getMessage());
        }
    }

    // private function handleSendGift(ConnectionInterface $conn, $data)
    // {
    //     $sender_id = $data['sender_id'] ?? 0;
    //     $receiver_id = $data['receiver_id'] ?? 0;
    //     $gift_id = $data['gift_id'] ?? 0;
    //     $room_id = $data['room_id'] ?? null;
    //     $seat_number = $data['seat_number'] ?? null;

    //     // Validate required fields
    //     if ($sender_id <= 0 || $receiver_id <= 0 || $gift_id <= 0) {
    //         $this->sendError($conn, 'Missing required fields: sender_id, receiver_id, gift_id');
    //         return;
    //     }

    //     try {
    //         if (!$this->checkDatabaseConnection()) {
    //             $this->sendError($conn, 'Database connection issue. Please try again.');
    //             return;
    //         }
    //         // ✅ Start transaction
    //         $this->conn->begin_transaction();

    //         // ✅ Get gift details
    //         $gift_stmt = $this->conn->prepare("SELECT * FROM gifts WHERE id = ? AND is_active = 1");
    //         $gift_stmt->bind_param("i", $gift_id);
    //         $gift_stmt->execute();
    //         $gift_result = $gift_stmt->get_result();

    //         if ($gift_result->num_rows === 0) {
    //             $this->conn->rollback();
    //             $this->sendError($conn, 'Gift not found or inactive');
    //             return;
    //         }

    //         $gift = $gift_result->fetch_assoc();
    //         $gift_price = $gift['gift_price'];
    //         $coin_type = $gift['coin_type']; // 'gold' or 'diamond'


    //         // ✅ Check if sender has sufficient coins
    //         $sender_coins_stmt = $this->conn->prepare("
    //         SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE
    //     ");
    //         $sender_coins_stmt->bind_param("i", $sender_id);
    //         $sender_coins_stmt->execute();
    //         $sender_coins_result = $sender_coins_stmt->get_result();

    //         if ($sender_coins_result->num_rows === 0) {
    //             $this->conn->rollback();
    //             $this->sendError($conn, 'Sender coins account not found');
    //             return;
    //         }

    //         $sender_coins = $sender_coins_result->fetch_assoc();

    //         // Check balance based on coin type
    //         if ($coin_type === 'gold') {
    //             if ($sender_coins['gold_coins'] < $gift_price) {
    //                 $this->conn->rollback();
    //                 $this->sendError($conn, 'Insufficient gold coins balance');
    //                 return;
    //             }
    //         } else { // diamond
    //             if ($sender_coins['diamond_coins'] < $gift_price) {
    //                 $this->conn->rollback();
    //                 $this->sendError($conn, 'Insufficient diamond coins balance');
    //                 return;
    //             }
    //         }

    //         // ✅ Get or create receiver coins account
    //         $receiver_coins_stmt = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
    //         $receiver_coins_stmt->bind_param("i", $receiver_id);
    //         $receiver_coins_stmt->execute();
    //         $receiver_coins_result = $receiver_coins_stmt->get_result();

    //         if ($receiver_coins_result->num_rows === 0) {
    //             // Create receiver coins account with zero balance
    //             $create_receiver = $this->conn->prepare("
    //             INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
    //             VALUES (?, 0.00, 0.00)
    //         ");
    //             $create_receiver->bind_param("i", $receiver_id);
    //             $create_receiver->execute();
    //         }

    //         // ✅ Update sender's coins (DEDUCT based on gift coin type)
    //         if ($coin_type === 'gold') {
    //             $update_sender = $this->conn->prepare("
    //             UPDATE user_coins 
    //             SET gold_coins = gold_coins - ?, updated_at = NOW() 
    //             WHERE user_id = ?
    //         ");
    //         } else {
    //             $update_sender = $this->conn->prepare("
    //             UPDATE user_coins 
    //             SET diamond_coins = diamond_coins - ?, updated_at = NOW() 
    //             WHERE user_id = ?
    //         ");
    //         }
    //         $update_sender->bind_param("di", $gift_price, $sender_id);
    //         $update_sender->execute();

    //         // ✅ Update receiver's coins (ADD SAME COIN TYPE)
    //         if ($coin_type === 'gold') {
    //             $update_receiver = $this->conn->prepare("
    //             UPDATE user_coins 
    //             SET gold_coins = gold_coins + ?, updated_at = NOW() 
    //             WHERE user_id = ?
    //         ");
    //         } else {
    //             $update_receiver = $this->conn->prepare("
    //             UPDATE user_coins 
    //             SET diamond_coins = diamond_coins + ?, updated_at = NOW() 
    //             WHERE user_id = ?
    //         ");
    //         }
    //         $update_receiver->bind_param("di", $gift_price, $receiver_id);
    //         $update_receiver->execute();

    //         // ✅ Record gift transaction
    //         $transaction_stmt = $this->conn->prepare("
    //         INSERT INTO gift_transactions 
    //         (sender_id, receiver_id, gift_id, gift_price, coin_type, room_id, seat_number, created_at) 
    //         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    //     ");
    //         $transaction_stmt->bind_param("iiidsii", $sender_id, $receiver_id, $gift_id, $gift_price, $coin_type, $room_id, $seat_number);
    //         $transaction_stmt->execute();

    //         $transaction_id = $transaction_stmt->insert_id;

    //         // ✅ Record gift message in room (if room_id provided)
    //         $gift_message_text = '';
    //         if (!empty($room_id)) {
    //             $gift_message = $this->conn->prepare("
    //             INSERT INTO room_messages (room_id, user_id, message) 
    //             VALUES (?, ?, ?)
    //         ");

    //             $get_names = $this->conn->prepare("
    //             SELECT 
    //                 (SELECT username FROM users WHERE id = ?) as sender_name,
    //                 (SELECT username FROM users WHERE id = ?) as receiver_name
    //         ");
    //             $get_names->bind_param("ii", $sender_id, $receiver_id);
    //             $get_names->execute();
    //             $names_result = $get_names->get_result();
    //             $names = $names_result->fetch_assoc();

    //             $gift_message_text = "🎁 " . $names['sender_name'] . " sent a " . $gift['gift_name'] . " gift to " . $names['receiver_name'] . "!";
    //             $gift_message->bind_param("iis", $room_id, $sender_id, $gift_message_text);
    //             $gift_message->execute();
    //         }

    //         // ✅ Commit transaction
    //         $this->conn->commit();

    //         // ✅ Get updated sender balance
    //         $updated_sender = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
    //         $updated_sender->bind_param("i", $sender_id);
    //         $updated_sender->execute();
    //         $sender_balance = $updated_sender->get_result()->fetch_assoc();

    //         // ✅ Get updated receiver balance
    //         $updated_receiver = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
    //         $updated_receiver->bind_param("i", $receiver_id);
    //         $updated_receiver->execute();
    //         $receiver_balance = $updated_receiver->get_result()->fetch_assoc();

    //         // ✅ Send success response to sender
    //         $this->sendSuccess($conn, 'Gift sent successfully', [
    //             "transaction_id" => $transaction_id,
    //             "sender_id" => $sender_id,
    //             "receiver_id" => $receiver_id,
    //             "gift_id" => $gift_id,
    //             "gift_name" => $gift['gift_name'],
    //             "gift_price" => $gift_price,
    //             "coin_type" => $coin_type,
    //             "room_id" => $room_id,
    //             "seat_number" => $seat_number,
    //             "sender_balance" => $sender_balance,
    //             "receiver_balance" => $receiver_balance,
    //             "gift_message" => $gift_message_text,
    //             "timestamp" => date("Y-m-d H:i:s")
    //         ]);

    //         // ✅ Broadcast gift event to room (if room_id provided)
    //         if (!empty($room_id)) {
    //             $this->broadcastGiftToRoom($room_id, [
    //                 'event' => 'gift:sent',
    //                 'data' => [
    //                     'sender_id' => $sender_id,
    //                     'receiver_id' => $receiver_id,
    //                     'gift_id' => $gift_id,
    //                     'gift_name' => $gift['gift_name'],
    //                     'gift_image' => $gift['gift_image'],
    //                     'gift_price' => $gift_price,
    //                     'coin_type' => $coin_type,
    //                     'room_id' => $room_id,
    //                     'message' => $gift_message_text,
    //                     'timestamp' => date("Y-m-d H:i:s")
    //                 ]
    //             ]);
    //         }

    //         echo "✅ Gift sent from user $sender_id to user $receiver_id (Gift ID: $gift_id, Coin Type: $coin_type)\n";
    //     } catch (Exception $e) {
    //         $this->conn->rollback();
    //         $this->sendError($conn, 'Gift sending failed: ' . $e->getMessage());
    //     }
    // }




//     private function handleSendGift(ConnectionInterface $conn, $data)
// {
//     $sender_id = $data['sender_id'] ?? 0;
//     $receiver_id = $data['receiver_id'] ?? 0;
//     $gift_id = $data['gift_id'] ?? 0;
//     $room_id = $data['room_id'] ?? null;
//     $seat_number = $data['seat_number'] ?? null;

//     // Validate required fields
//     if ($sender_id <= 0 || $receiver_id <= 0 || $gift_id <= 0) {
//         $this->sendError($conn, 'Missing required fields: sender_id, receiver_id, gift_id');
//         return;
//     }

//     try {
//         if (!$this->checkDatabaseConnection()) {
//             $this->sendError($conn, 'Database connection issue. Please try again.');
//             return;
//         }
        
//         // ✅ Start transaction
//         $this->conn->begin_transaction();

//         // ✅ Get gift details
//         $gift_stmt = $this->conn->prepare("SELECT * FROM gifts WHERE id = ? AND is_active = 1");
//         $gift_stmt->bind_param("i", $gift_id);
//         $gift_stmt->execute();
//         $gift_result = $gift_stmt->get_result();

//         if ($gift_result->num_rows === 0) {
//             $this->conn->rollback();
//             $this->sendError($conn, 'Gift not found or inactive');
//             return;
//         }

//         $gift = $gift_result->fetch_assoc();
//         $gift_price = $gift['gift_price'];
//         $coin_type = $gift['coin_type']; // 'gold' or 'diamond'

//         // ✅ Check if sender has sufficient coins
//         $sender_coins_stmt = $this->conn->prepare("
//             SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE
//         ");
//         $sender_coins_stmt->bind_param("i", $sender_id);
//         $sender_coins_stmt->execute();
//         $sender_coins_result = $sender_coins_stmt->get_result();

//         if ($sender_coins_result->num_rows === 0) {
//             $this->conn->rollback();
//             $this->sendError($conn, 'Sender coins account not found');
//             return;
//         }

//         $sender_coins = $sender_coins_result->fetch_assoc();

//         // Check sender's balance based on gift coin type
//         if ($coin_type === 'gold') {
//             if ($sender_coins['gold_coins'] < $gift_price) {
//                 $this->conn->rollback();
//                 $this->sendError($conn, 'Insufficient gold coins balance');
//                 return;
//             }
//         } else { // diamond
//             if ($sender_coins['diamond_coins'] < $gift_price) {
//                 $this->conn->rollback();
//                 $this->sendError($conn, 'Insufficient diamond coins balance');
//                 return;
//             }
//         }

//         // ✅ Get or create receiver coins account
//         $receiver_coins_stmt = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
//         $receiver_coins_stmt->bind_param("i", $receiver_id);
//         $receiver_coins_stmt->execute();
//         $receiver_coins_result = $receiver_coins_stmt->get_result();

//         if ($receiver_coins_result->num_rows === 0) {
//             // Create receiver coins account with zero balance
//             $create_receiver = $this->conn->prepare("
//                 INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
//                 VALUES (?, 0.00, 0.00)
//             ");
//             $create_receiver->bind_param("i", $receiver_id);
//             if (!$create_receiver->execute()) {
//                 throw new Exception("Failed to create receiver coins account");
//             }
//         }

//         // ✅ CRITICAL FIX: Receiver ALWAYS gets DIAMOND coins regardless of gift price type
//         $diamond_value_for_receiver = $gift_price; // Same value but in diamonds
        
//         // ✅ Update sender's coins (DEDUCT based on gift coin type)
//         if ($coin_type === 'gold') {
//             // Sender pays with gold
//             $update_sender = $this->conn->prepare("
//                 UPDATE user_coins 
//                 SET gold_coins = gold_coins - ?, updated_at = NOW() 
//                 WHERE user_id = ?
//             ");
//         } else {
//             // Sender pays with diamonds
//             $update_sender = $this->conn->prepare("
//                 UPDATE user_coins 
//                 SET diamond_coins = diamond_coins - ?, updated_at = NOW() 
//                 WHERE user_id = ?
//             ");
//         }
//         $update_sender->bind_param("di", $gift_price, $sender_id);
//         if (!$update_sender->execute()) {
//             throw new Exception("Failed to deduct coins from sender");
//         }

//         // ✅ CRITICAL FIX: Receiver ALWAYS receives DIAMOND coins
//         $update_receiver = $this->conn->prepare("
//             UPDATE user_coins 
//             SET diamond_coins = diamond_coins + ?, updated_at = NOW() 
//             WHERE user_id = ?
//         ");
//         $update_receiver->bind_param("di", $diamond_value_for_receiver, $receiver_id);
//         if (!$update_receiver->execute()) {
//             throw new Exception("Failed to add diamond coins to receiver");
//         }

//         // ✅ Record gift transaction
//         $transaction_stmt = $this->conn->prepare("
//             INSERT INTO gift_transactions 
//             (sender_id, receiver_id, gift_id, gift_price, coin_type, room_id, seat_number, created_at) 
//             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
//         ");
//         $transaction_stmt->bind_param("iiidsii", $sender_id, $receiver_id, $gift_id, $gift_price, $coin_type, $room_id, $seat_number);
//         if (!$transaction_stmt->execute()) {
//             throw new Exception("Failed to record gift transaction");
//         }

//         $transaction_id = $transaction_stmt->insert_id;

//         // ✅ Record gift message in room (if room_id provided)
//         $gift_message_text = '';
//         if (!empty($room_id)) {
//             $get_names = $this->conn->prepare("
//                 SELECT 
//                     (SELECT username FROM users WHERE id = ?) as sender_name,
//                     (SELECT username FROM users WHERE id = ?) as receiver_name
//             ");
//             $get_names->bind_param("ii", $sender_id, $receiver_id);
//             $get_names->execute();
//             $names_result = $get_names->get_result();
//             $names = $names_result->fetch_assoc();

//             $gift_message_text = "🎁 " . $names['sender_name'] . " sent a " . $gift['gift_name'] . " gift to " . $names['receiver_name'] . "!";
            
//             $gift_message = $this->conn->prepare("
//                 INSERT INTO room_messages (room_id, user_id, message) 
//                 VALUES (?, ?, ?)
//             ");
//             $gift_message->bind_param("iis", $room_id, $sender_id, $gift_message_text);
//             if (!$gift_message->execute()) {
//                 throw new Exception("Failed to record room message");
//             }
//         }

//         // ✅ Commit transaction
//         $this->conn->commit();

//         // ✅ Get updated sender balance
//         $updated_sender = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
//         $updated_sender->bind_param("i", $sender_id);
//         $updated_sender->execute();
//         $sender_balance = $updated_sender->get_result()->fetch_assoc();

//         // ✅ Get updated receiver balance
//         $updated_receiver = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
//         $updated_receiver->bind_param("i", $receiver_id);
//         $updated_receiver->execute();
//         $receiver_balance = $updated_receiver->get_result()->fetch_assoc();

//         // ✅ Send success response to sender
//         $this->sendSuccess($conn, 'Gift sent successfully', [
//             "transaction_id" => $transaction_id,
//             "sender_id" => $sender_id,
//             "receiver_id" => $receiver_id,
//             "gift_id" => $gift_id,
//             "gift_name" => $gift['gift_name'],
//             "gift_price" => $gift_price,
//             "sender_paid_coin_type" => $coin_type, // What sender paid with
//             "receiver_received_coin_type" => 'diamond', // Receiver always gets diamonds
//             "room_id" => $room_id,
//             "seat_number" => $seat_number,
//             "sender_balance" => [
//                 "gold_coins" => $sender_balance['gold_coins'],
//                 "diamond_coins" => $sender_balance['diamond_coins']
//             ],
//             "receiver_balance" => [
//                 "gold_coins" => $receiver_balance['gold_coins'],
//                 "diamond_coins" => $receiver_balance['diamond_coins']
//             ],
//             "gift_message" => $gift_message_text,
//             "timestamp" => date("Y-m-d H:i:s")
//         ]);

//         // ✅ Broadcast gift event to room (if room_id provided)
//         if (!empty($room_id)) {
//             $this->broadcastGiftToRoom($room_id, [
//                 'event' => 'gift:sent',
//                 'data' => [
//                     'sender_id' => $sender_id,
//                     'receiver_id' => $receiver_id,
//                     'gift_id' => $gift_id,
//                     'gift_name' => $gift['gift_name'],
//                     'gift_image' => $gift['gift_image'],
//                     'gift_price' => $gift_price,
//                     'sender_paid_with' => $coin_type,
//                     'receiver_received' => 'diamond',
//                     'room_id' => $room_id,
//                     'message' => $gift_message_text,
//                     'timestamp' => date("Y-m-d H:i:s")
//                 ]
//             ]);
//         }

//         echo "✅ Gift sent from user $sender_id to user $receiver_id\n";
//         echo "   Sender paid: $gift_price $coin_type coins\n";
//         echo "   Receiver received: $diamond_value_for_receiver diamond coins\n";
        
//     } catch (Exception $e) {
//         $this->conn->rollback();
//         $this->sendError($conn, 'Gift sending failed: ' . $e->getMessage());
//         echo "❌ Gift sending failed: " . $e->getMessage() . "\n";
//     }
// }


private function handleSendGift(ConnectionInterface $conn, $data)
{
    $senderRaw = $data['sender_id'] ?? $data['user_id'] ?? 0;
    $receiverRaw = $data['receiver_id'] ?? $data['to_user_id'] ?? 0;
    $gift_id = (int) ($data['gift_id'] ?? 0);
    $room_id = $data['room_id'] ?? null;
    $seat_number = $data['seat_number'] ?? null;
    $sender_seat_number = $data['sender_seat_number'] ?? null;
    $connId = $this->getConnectionId($conn);
    if (!empty($room_id) && isset($this->userConnections[$connId])) {
        $this->userConnections[$connId]['room_id'] = $this->giftWsRoomKey($room_id);
    }

    $quantity = isset($data['quantity']) ? (int) $data['quantity'] : 1;
    if ($quantity < 1) {
        $this->sendError($conn, 'quantity must be at least 1');
        return;
    }

    $walletCommitted = false;

    if ($gift_id <= 0) {
        $this->sendError($conn, 'Missing required fields: sender_id, receiver_id, gift_id');
        return;
    }

    try {
        if (!$this->checkDatabaseConnection()) {
            $this->sendError($conn, 'Database connection issue. Please try again.');
            return;
        }

        // Gift Send Kill Switch (Admin → Gift Send Settings)
        $_gs_row = @$this->conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'gift_send_enabled' LIMIT 1");
        $_gs_val = $_gs_row ? $_gs_row->fetch_row() : null;
        $_gift_enabled = ($_gs_val === null || (string) ($_gs_val[0] ?? '1') === '1');
        if (!$_gift_enabled) {
            $_gs_msg_row = @$this->conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'gift_send_disabled_message' LIMIT 1");
            $_gs_msg = $_gs_msg_row ? ($_gs_msg_row->fetch_row()[0] ?? null) : null;
            $this->sendError($conn, $_gs_msg ?: '🚧 Gift sending is temporarily disabled. Please try again later.');
            return;
        }

        require_once __DIR__ . '/room_seat_switch_helper.php';

        // Resolve unique_user_id OR users.id (normalize "77.0", history, etc.)
        $sender_id = gift_resolve_user_id($this->conn, $senderRaw);
        $receiver_id = gift_resolve_user_id($this->conn, $receiverRaw);

        // Seat fallback: app shows seated user but may send stale/mismatched display id
        $roomIdInt = (int) $room_id;
        $seatInt = (int) $seat_number;
        if ($receiver_id <= 0 && $roomIdInt > 0 && $seatInt > 0) {
            $seatRow = $this->conn->prepare(
                'SELECT user_id FROM room_seats
                 WHERE room_id = ? AND seat_number = ? AND COALESCE(is_occupied, 0) <> 0
                 LIMIT 1'
            );
            if ($seatRow) {
                $seatRow->bind_param('ii', $roomIdInt, $seatInt);
                $seatRow->execute();
                $srow = $seatRow->get_result()->fetch_assoc();
                $seatRow->close();
                $seatUid = $srow['user_id'] ?? null;
                if ($seatUid !== null && (string) $seatUid !== '' && (string) $seatUid !== '0') {
                    $receiver_id = gift_resolve_user_id($this->conn, $seatUid);
                    echo "🎁 send_gift receiver fallback from seat room={$roomIdInt} seat={$seatInt} seat_uid={$seatUid} → {$receiver_id}\n";
                }
            }
        }

        // Sender fallback from WS connection query user_id
        if ($sender_id <= 0 && isset($this->userConnections[$connId]['user_id'])) {
            $sender_id = gift_resolve_user_id($this->conn, $this->userConnections[$connId]['user_id']);
        }

        if ($sender_id <= 0 || $receiver_id <= 0) {
            $which = [];
            if ($sender_id <= 0) {
                $which[] = 'sender';
            }
            if ($receiver_id <= 0) {
                $which[] = 'receiver';
            }
            $msg = 'Sender or receiver user not found (' . implode(',', $which) . ')'
                . " raw_sender={$senderRaw} raw_receiver={$receiverRaw}"
                . " room_id={$roomIdInt} seat={$seatInt}";
            echo "❌ send_gift resolve fail: {$msg}\n";
            $this->sendError($conn, $msg);
            return;
        }

        if (!$this->authorizeWsUserAction($conn, (int) $sender_id, $data)) {
            return;
        }

        echo "✅ send_gift resolve ok sender_raw={$senderRaw}→{$sender_id} receiver_raw={$receiverRaw}→{$receiver_id} room={$roomIdInt} seat={$seatInt}\n";

        if (!function_exists('user_feature_block_deny')) {
            require_once __DIR__ . '/user_exchange_helper.php';
        }
        $walletDeny = user_feature_block_deny($this->conn, (int) $sender_id, 'wallet');
        if ($walletDeny !== null) {
            $this->sendError($conn, $walletDeny['message']);
            return;
        }

        $isSelfGift = ($sender_id === $receiver_id);
        $this->ensureGiftTransactionQuantityColumn();

        // ✅ Start transaction
        $this->conn->begin_transaction();

        // ✅ Get gift details
        $gift_stmt = $this->conn->prepare("SELECT * FROM gifts WHERE id = ? AND is_active = 1");
        $gift_stmt->bind_param("i", $gift_id);
        $gift_stmt->execute();
        $gift_result = $gift_stmt->get_result();

        if ($gift_result->num_rows === 0) {
            $this->conn->rollback();
            $this->sendError($conn, 'Gift not found or inactive');
            return;
        }

        $gift = $gift_result->fetch_assoc();
        $gift_price = (float) $gift['gift_price'];
        $total_price = $gift_price * $quantity;
        $coin_type = strtolower(trim((string) ($gift['coin_type'] ?? 'gold')));
        if ($coin_type !== 'diamond') {
            $coin_type = 'gold';
        }
        $gift_category = $gift['category']; // vip

        // Lucky gifts use dedicated spin API (multiplier + win coins + lucky_gift:spin broadcast)
        if ($gift_category === 'lucky') {
            $this->conn->rollback();
            require_once __DIR__ . '/lucky_gift_helpers.php';
            if (!lucky_gift_is_enabled($this->conn)) {
                $this->sendError($conn, lucky_gift_disabled_message($this->conn));
                return;
            }
            $this->forwardToLuckyGiftApi($conn, $data, $gift);
            return;
        }

        // ---------------------------------------CP USER CODE STARTS HERE-------------------------------

        // VIP gift handling — never make a user their own CP (breaks later gifts)
        if ($gift_category === 'vip' && !$isSelfGift) {

            // Lock both users
            $cpStmt = $this->conn->prepare("
                SELECT id, is_cp 
                FROM users 
                WHERE id IN (?, ?) 
                FOR UPDATE
            ");
            $cpStmt->bind_param("ii", $sender_id, $receiver_id);
            $cpStmt->execute();
            $res = $cpStmt->get_result();

            $users = [];
            while ($r = $res->fetch_assoc()) {
                $users[$r['id']] = (int)$r['is_cp'];
            }

            $canPromoteToCp = true;

            // ❌ Sender already CP → skip promotion
            if (!empty($users[$sender_id])) {
                $canPromoteToCp = false;
            }

            // ❌ Receiver already CP → skip promotion
            if (!empty($users[$receiver_id])) {
                $canPromoteToCp = false;
            }

            // ✅ Promote ONLY if allowed
            if ($canPromoteToCp) {
                $makeCp = $this->conn->prepare("
                    UPDATE users
                    SET
                        is_cp = 1,
                        cp_maker = CASE
                            WHEN id = ? THEN ?   -- receiver → cp_maker = sender
                            WHEN id = ? THEN ?   -- sender   → cp_maker = receiver
                        END,
                        cp_since = NOW()
                    WHERE id IN (?, ?)
                ");

                $makeCp->bind_param(
                    "iiiiii",
                    $receiver_id, // WHEN id = ?  (receiver)
                    $sender_id,   // THEN cp_maker = sender_id
                    $sender_id,   // WHEN id = ?  (sender)
                    $receiver_id, // THEN cp_maker = receiver_id
                    $sender_id,   // WHERE id IN (?, ?) → sender
                    $receiver_id  // WHERE id IN (?, ?) → receiver
                );

                $makeCp->execute();
            }

            // ⛔ No exception, no return → execution continues normally
        }

        // BEFORE adding ranking credit
        $isEligibleForRanking = false;

        $rankCheck = $this->conn->prepare("
            SELECT id, is_cp, cp_maker
            FROM users
            WHERE id IN (?, ?)
        ");
        $rankCheck->bind_param("ii", $sender_id, $receiver_id);
        $rankCheck->execute();

        $result = $rankCheck->get_result();

        $users = [];
        while ($u = $result->fetch_assoc()) {
            $users[$u['id']] = [
                'is_cp' => (int) $u['is_cp'],
                'cp_maker' => (int) $u['cp_maker']
            ];
        }


        // ✅ ONLY CP → CP gifts count (self-gift is not a CP pair)
        if (
            !$isSelfGift &&
            !empty($users[$sender_id]) &&
            !empty($users[$receiver_id]) &&

            // both are CP
            $users[$sender_id]['is_cp'] == 1 &&
            $users[$receiver_id]['is_cp'] == 1 &&

            // mutual cp_maker relationship
            $users[$sender_id]['cp_maker'] == $receiver_id &&
            $users[$receiver_id]['cp_maker'] == $sender_id
        ) {
            $isEligibleForRanking = true;
        }

        // ---------------------------------------CP USER CODE ENDS HERE-------------------------------

        // Heal wallet from users.gold_coins before lock/deduct
        user_wallet_live_balances($this->conn, (int) $sender_id);

        // ✅ Check if sender has sufficient coins
        $sender_coins_stmt = $this->conn->prepare("
            SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE
        ");
        $sender_coins_stmt->bind_param("i", $sender_id);
        $sender_coins_stmt->execute();
        $sender_coins_result = $sender_coins_stmt->get_result();

        if ($sender_coins_result->num_rows === 0) {
            $this->conn->rollback();
            $this->sendError($conn, 'Sender coins account not found');
            return;
        }

        $sender_coins = $sender_coins_result->fetch_assoc();
        $sender_coins_stmt->close();

        // Check sender's balance based on gift coin type (unit price × quantity)
        if ($coin_type === 'gold') {
            if ((float) $sender_coins['gold_coins'] < $total_price) {
                $this->conn->rollback();
                $this->sendError($conn, 'Insufficient gold coins balance');
                return;
            }
        } else { // diamond
            if ((float) $sender_coins['diamond_coins'] < $total_price) {
                $this->conn->rollback();
                $this->sendError($conn, 'Insufficient diamond coins balance');
                return;
            }
        }

        // ✅ Get or create receiver coins account (same row on self-gift — do not lock twice)
        if (!$isSelfGift) {
            $receiver_coins_stmt = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
            $receiver_coins_stmt->bind_param("i", $receiver_id);
            $receiver_coins_stmt->execute();
            $receiver_coins_result = $receiver_coins_stmt->get_result();

            if ($receiver_coins_result->num_rows === 0) {
                // Create receiver coins account with zero balance
                $create_receiver = $this->conn->prepare("
                    INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
                    VALUES (?, 0.00, 0.00)
                ");
                $create_receiver->bind_param("i", $receiver_id);
                if (!$create_receiver->execute()) {
                    throw new Exception("Failed to create receiver coins account");
                }
            }
            $receiver_coins_stmt->close();
        }

        // ✅ FIX: Receiver gets diamond coins (total = unit × quantity)
        $receiver_gains = $total_price;

        if ($isEligibleForRanking) {
            $weekStart = date('Y-m-d', strtotime('monday this week'));
            $weekEnd   = date('Y-m-d', strtotime('sunday this week'));

            $rankUpsert = $this->conn->prepare("
                INSERT INTO cp_weekly_ranking 
                    (week_start, week_end, receiver_id, total_diamond)
                VALUES 
                    (?, ?, ?, ?),   -- receiver gets coins
                    (?, ?, ?, 0)    -- sender row exists but gets 0
                ON DUPLICATE KEY UPDATE 
                    total_diamond = total_diamond + VALUES(total_diamond)
            ");

            $rankUpsert->bind_param(
                "ssisssi",
                $weekStart, $weekEnd, $receiver_id, $receiver_gains, // receiver
                $weekStart, $weekEnd, $sender_id                      // sender (0 coins)
            );

            $rankUpsert->execute();
        }

        // ✅ Update sender's coins (DEDUCT based on gift coin type)
        if ($coin_type === 'gold') {
            // Sender pays with gold
            $update_sender = $this->conn->prepare("
                UPDATE user_coins 
                SET gold_coins = gold_coins - ?, updated_at = NOW() 
                WHERE user_id = ?
            ");
        } else {
            // Sender pays with diamonds
            $update_sender = $this->conn->prepare("
                UPDATE user_coins 
                SET diamond_coins = diamond_coins - ?, updated_at = NOW() 
                WHERE user_id = ?
            ");
        }
        $update_sender->bind_param("di", $total_price, $sender_id);
        if (!$update_sender->execute() || $update_sender->affected_rows < 1) {
            throw new Exception("Failed to deduct coins from sender");
        }
        $update_sender->close();

        if ($coin_type === 'gold') {
            // Re-read after deduct so users.gold_coins cannot stay above user_coins
            // when lucky combo runs in parallel.
            user_wallet_sync_users_gold_from_coins($this->conn, (int) $sender_id);
        }

        // Receiver ALWAYS receives DIAMOND coins on users.id wallet
        if (!user_wallet_credit_diamonds($this->conn, (int) $receiver_id, (float) $receiver_gains)) {
            throw new Exception('Failed to add diamond coins to receiver');
        }

        // Receiver backup: diamonds received → gold_coins (rate from diamond_return_helper)
        $gold_return_bonus = apply_diamond_return_gold_bonus($this->conn, (int)$receiver_id, (float)$receiver_gains, 'websocket_gift');
        $gold_return_rate_label = get_diamond_return_gold_rate_label($this->conn);

        $transaction_stmt = $this->conn->prepare("
            INSERT INTO gift_transactions 
            (sender_id, receiver_id, gift_id, gift_price, coin_type, room_id, seat_number, quantity, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $transaction_stmt->bind_param("iiidsiii", 
            $sender_id, 
            $receiver_id, 
            $gift_id, 
            $gift_price, 
            $coin_type, 
            $room_id, 
            $seat_number,
            $quantity
        );
        
        if (!$transaction_stmt->execute()) {
            throw new Exception("Failed to record gift transaction in database: " . $transaction_stmt->error);
        }

        $transaction_id = $this->conn->insert_id;
        echo "✅ Gift transaction recorded with ID: $transaction_id\n";

        // ✅ Record gift message in room (if room_id provided)
        $gift_message_text = '';
        require_once __DIR__ . '/gift_broadcast_helper.php';
        $giftPeople = gift_broadcast_fetch_users($this->conn, (int) $sender_id, (int) $receiver_id);
        $sender_name = $giftPeople[(int) $sender_id]['name'] ?? '';
        $receiver_name = $giftPeople[(int) $receiver_id]['name'] ?? '';
        if (!empty($room_id)) {
            $qtyLabel = $quantity > 1 ? (' ×' . $quantity) : '';
            $gift_message_text = "🎁 " . ($sender_name !== '' ? $sender_name : 'Someone')
                . " sent a " . $gift['gift_name'] . $qtyLabel . " gift to "
                . ($receiver_name !== '' ? $receiver_name : 'someone') . "!";

            $gift_message = $this->conn->prepare("
                INSERT INTO room_messages (room_id, user_id, message, created_at)
                VALUES (?, ?, ?, NOW())
            ");
            $gift_message->bind_param("iis", $room_id, $sender_id, $gift_message_text);
            if (!$gift_message->execute()) {
                throw new Exception("Failed to record room message: " . $gift_message->error);
            }

            echo "✅ Room message recorded: $gift_message_text\n";
        }

        // ✅ Commit wallet + transaction FIRST (no DDL / side hooks inside txn)
        if (!$this->conn->commit()) {
            throw new Exception("Failed to commit transaction");
        }
        $walletCommitted = true;

        echo "✅ Transaction committed successfully\n";

        // ── Post-commit hooks (must never roll back wallet) ──────────────────
        try {
            if ($coin_type === 'gold') {
                $levelUpdate = updateUserWealthLevel($this->conn, $sender_id);
                if (!empty($levelUpdate['level_changed'])) {
                    echo "🎉 User $sender_id leveled up! Level {$levelUpdate['old_level']} → {$levelUpdate['new_level']}\n";
                }
            }
        } catch (Throwable $e) {
            echo "⚠️ Warning: Could not update wealth level for user $sender_id\n";
        }

        try {
            $isLuckyGift = ((string) ($gift_category ?? '')) === 'lucky';
            $levelExp = user_level_apply_gift_exp(
                $this->conn,
                (int) $sender_id,
                (int) $receiver_id,
                (float) $total_price,
                $isLuckyGift
            );
            if (!empty($levelExp['ok'])) {
                echo '✅ User level EXP updated: ' . json_encode($levelExp) . "\n";
            }
        } catch (Throwable $levelEx) {
            echo '⚠️ User level EXP hook: ' . $levelEx->getMessage() . "\n";
        }

        try {
            require_once __DIR__ . '/family_helper.php';
            family_record_gift_progress(
                $this->conn,
                (int) $sender_id,
                (int) $receiver_id,
                (int) $gift_id,
                (float) $total_price,
                (int) $transaction_id,
                $room_id ? (int) $room_id : null
            );
        } catch (Throwable $e) {
            echo "⚠️ Family ranking hook: " . $e->getMessage() . "\n";
        }

        // CP Gift Flow — pending requests (does NOT auto-create CP)
        $cpGiftFlow = null;
        try {
            require_once __DIR__ . '/cp_gift_flow_helper.php';
            $cpBatchId = trim((string) ($data['cp_batch_id'] ?? $data['batch_id'] ?? ''));
            if (cp_gift_is_eligible_gift($this->conn, (int) $gift_id)) {
                $cpGiftFlow = cp_gift_on_gift_sent(
                    $this->conn,
                    (int) $sender_id,
                    (int) $receiver_id,
                    (int) $gift_id,
                    (int) $transaction_id,
                    $cpBatchId !== '' ? $cpBatchId : null
                );
                if (!empty($cpGiftFlow['ok'])) {
                    echo '✅ CP gift request flow: ' . json_encode($cpGiftFlow) . "\n";
                }
            }
        } catch (Throwable $cpFlowEx) {
            echo '⚠️ CP gift flow hook: ' . $cpFlowEx->getMessage() . "\n";
        }

        // CP Relationship points — only for existing active CP (assigned gifts)
        try {
            require_once __DIR__ . '/cp_relationship_helper.php';
            require_once __DIR__ . '/room_weekly_level_helper.php';
            $cpApplied = cp_rel_apply_gift($this->conn, (int) $sender_id, (int) $receiver_id, (int) $gift_id, (float) $total_price, (int) $transaction_id);
            if (!empty($cpApplied)) {
                echo '✅ CP relationship progress: ' . json_encode($cpApplied) . "\n";
            }
            if (!empty($room_id)) {
                rwl_add_gift_progress($this->conn, (int) $room_id, (float) $total_price, (int) $transaction_id);
            }
        } catch (Throwable $cpRoomEx) {
            echo '⚠️ CP/Room level hook: ' . $cpRoomEx->getMessage() . "\n";
        }

        // ✅ Seat receiving counter: add received value to receiver's seat (coins received on seat)
        if (!empty($room_id) && !empty($receiver_id)) {
            try {
                if (!function_exists('room_seat_user_id_candidates')) {
                    require_once __DIR__ . '/room_seat_switch_helper.php';
                }
                $recvIds = room_seat_user_id_candidates($this->conn, (int) $receiver_id);
                if ($recvIds === []) {
                    $recvIds = [(int) $receiver_id];
                }
                $placeholders = implode(',', array_fill(0, count($recvIds), '?'));
                $upSql = "UPDATE room_seats SET receiving_value = COALESCE(receiving_value, 0) + ? WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IN ($placeholders)";
                $up_receiving = $this->conn->prepare($upSql);
                if ($up_receiving) {
                    $types = 'di' . str_repeat('i', count($recvIds));
                    mysqli_stmt_bind($up_receiving, $types, array_merge([(float) $receiver_gains, (int) $room_id], $recvIds));
                    $up_receiving->execute();
                }
            } catch (Exception $e) {
                echo "⚠️ Could not update seat receiving_value: " . $e->getMessage() . "\n";
            }
        }

        // ✅ Get updated sender balance
        $updated_sender = $this->conn->prepare("SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ?");
        $updated_sender->bind_param("i", $sender_id);
        $updated_sender->execute();
        $sender_balance_result = $updated_sender->get_result();
        $sender_balance = $sender_balance_result->fetch_assoc();

        // ✅ Get updated receiver balance
        $updated_receiver = $this->conn->prepare("SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ?");
        $updated_receiver->bind_param("i", $receiver_id);
        $updated_receiver->execute();
        $receiver_balance_result = $updated_receiver->get_result();
        $receiver_balance = $receiver_balance_result->fetch_assoc();

        // ✅ Send success response to sender
        $response_data = [
            "transaction_id" => $transaction_id,
            "sender_id" => $sender_id,
            "receiver_id" => $receiver_id,
            "gift_id" => $gift_id,
            "gift_name" => $gift['gift_name'],
            "gift_price" => (float) $gift_price,
            "unit_price" => (float) $gift_price,
            "quantity" => $quantity,
            "gift_value" => (float) $total_price,
            "total_price" => (float) $total_price,
            "diamonds_received" => (float) $receiver_gains,
            "receiver_coins" => (float) $receiver_gains,
            "sender_paid_coin_type" => $coin_type,
            "receiver_received_coin_type" => 'diamond',
            "gold_return_bonus" => (float) $gold_return_bonus,
            "gold_return_rate" => $gold_return_rate_label,
            "room_id" => $room_id,
            "seat_number" => $seat_number,
            "sender_balance" => [
                "gold_coins" => (float)$sender_balance['gold_coins'],
                "diamond_coins" => (float)$sender_balance['diamond_coins']
            ],
            "receiver_balance" => [
                "gold_coins" => (float)$receiver_balance['gold_coins'],
                "diamond_coins" => (float)$receiver_balance['diamond_coins']
            ],
            "gift_message" => $gift_message_text,
            "timestamp" => date("Y-m-d H:i:s")
        ];
        if (is_array($cpGiftFlow) && !empty($cpGiftFlow['ok'])) {
            $response_data['cp_gift_flow'] = $cpGiftFlow;
        }

        $this->sendSuccess($conn, 'Gift sent successfully', $response_data);

        // ✅ Broadcast gift event to all users in the same room (if room_id provided)
        if (!empty($room_id)) {
            $giftAnimation = $gift['gift_animation'] ?? $gift['gift_svg'] ?? $gift['animation_file'] ?? $gift['gift_file'] ?? $gift['gift_video'] ?? null;
            require_once __DIR__ . '/room_effects_helpers.php';
            require_once __DIR__ . '/gift_broadcast_helper.php';
            $giftPayload = room_effects_apply_gift_broadcast($this->conn, (int) $room_id, [
                'transaction_id' => $transaction_id,
                'sender_id' => $sender_id,
                'receiver_id' => $receiver_id,
                'gift_id' => $gift_id,
                'gift_name' => $gift['gift_name'],
                'gift_image' => $gift['gift_image'],
                'gift_svg' => $giftAnimation,
                'gift_animation' => $giftAnimation,
                'animation_file' => $giftAnimation,
                'gift_file' => $gift['gift_file'] ?? null,
                'gift_video' => $gift['gift_video'] ?? null,
                'gift_price' => (float) $gift_price,
                'unit_price' => (float) $gift_price,
                'gift_value' => (float) $total_price,
                'total_price' => (float) $total_price,
                'quantity' => $quantity,
                'combo_count' => $quantity,
                'diamonds_received' => (int) round((float) $receiver_gains),
                'receiver_coins' => (int) round((float) $receiver_gains),
                'receiver_received_coins' => (int) round((float) $receiver_gains),
                'sender_paid_with' => $coin_type,
                'sender_paid_coin_type' => $coin_type,
                'receiver_received' => 'diamond',
                'receiver_received_coin_type' => 'diamond',
                'gold_return_bonus' => (float) $gold_return_bonus,
                'gold_return_rate' => $gold_return_rate_label,
                'room_id' => $room_id,
                'seat_number' => $seat_number,
                'message' => $gift_message_text,
                'timestamp' => date("Y-m-d H:i:s"),
            ]);
            $giftPayload = gift_broadcast_enrich_payload($this->conn, $giftPayload, (int) $sender_id, (int) $receiver_id);
            $frame = gift_broadcast_ws_envelope('gift:sent', $giftPayload);
            if ($frame) {
                $this->broadcastGiftToRoom($room_id, $frame);
                // NOTE: ws_push_room_gift_fx is intentionally NOT called here.
                // broadcastGiftToRoom() already delivers to all connected clients on this daemon.
                // Calling ws_push_room_gift_fx() would create a TCP loopback to port 28085 (this
                // same process), causing every room client to receive gift:sent twice.
            }
        }

        echo "✅ Gift sent from user $sender_id to user $receiver_id\n";
        echo "   Quantity: $quantity\n";
        echo "   Sender paid: $total_price $coin_type coins ($gift_price x $quantity)\n";
        echo "   Receiver received: $receiver_gains diamond coins + {$gold_return_bonus} gold backup ({$gold_return_rate_label})\n";
        echo "   Transaction ID: $transaction_id\n";
        
    } catch (Exception $e) {
        // ✅ Rollback only if wallet txn not yet committed
        if ($this->conn && empty($walletCommitted)) {
            $this->conn->rollback();
        }
        if (empty($walletCommitted)) {
            $this->sendError($conn, 'Gift sending failed: ' . $e->getMessage());
        }
        echo "❌ Gift sending failed: " . $e->getMessage() . "\n";
        echo "❌ Stack trace: " . $e->getTraceAsString() . "\n";
    }
    }


    private function ensureGiftTransactionQuantityColumn(): void
    {
        return;
    }


    private function handleGetUserBalance(ConnectionInterface $conn, $data)
    {
        $user_id = $data['user_id'] ?? null;

        if (!$user_id) {
            $this->sendError($conn, 'Missing user_id');
            return;
        }

        try {
            $resolved = gift_resolve_user_id($this->conn, $user_id);
            if ($resolved <= 0) {
                $this->sendError($conn, 'User not found');
                return;
            }
            if (!$this->authorizeWsUserAction($conn, $resolved, $data)) {
                return;
            }
            user_wallet_live_balances($this->conn, $resolved);
            $balance_stmt = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
            $balance_stmt->bind_param("i", $resolved);
            $balance_stmt->execute();
            $balance_result = $balance_stmt->get_result();

            if ($balance_result->num_rows === 0) {
                $this->sendError($conn, 'User balance not found');
                return;
            }

            $balance = $balance_result->fetch_assoc();

            $this->sendSuccess($conn, 'Balance retrieved successfully', [
                'user_id' => $resolved,
                'gold_coins' => $balance['gold_coins'],
                'diamond_coins' => $balance['diamond_coins'],
                'updated_at' => $balance['updated_at']
            ]);
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to get balance: ' . $e->getMessage());
        }
    }

    /**
     * Internal push from lucky_gift_api.php (lucky_gift:spin win animation).
     */
    private function isTrustedInternalPush(ConnectionInterface $conn, string $token): bool
    {
        $meta = $this->userConnections[$this->getConnectionId($conn)] ?? [];
        return !empty($meta['internal_direct']) && $token !== '' && hash_equals(ws_internal_token(), $token);
    }

    private function handlePushEvent(ConnectionInterface $conn, array $data): void
    {
        require_once __DIR__ . '/websocket_push_helper.php';
        $token = (string) ($data['token'] ?? '');
        if (!$this->isTrustedInternalPush($conn, $token)) {
            $this->sendError($conn, 'Unauthorized');
            return;
        }

        $event = (string) ($data['event'] ?? '');
        $payload = is_array($data['data'] ?? null) ? $data['data'] : [];

        if ($event === 'session_replaced' || $event === 'force_logout') {
            $targetUid = (int) ($payload['user_id'] ?? $data['user_id'] ?? $data['deliver_to_user_id'] ?? 0);
            if ($targetUid > 0) {
                $logoutMsg = json_encode([
                    'event' => 'session_replaced',
                    'action' => 'force_logout',
                    'code' => 'session_replaced',
                    'user_id' => $targetUid,
                    'message' => $payload['message'] ?? 'Someone has logged in with another device',
                ], JSON_UNESCAPED_UNICODE);
                $kicked = 0;
                foreach ($this->clients as $client) {
                    $cId = $this->getConnectionId($client);
                    $connMeta = $this->userConnections[$cId] ?? null;
                    if (!$connMeta || !empty($connMeta['internal'])) {
                        continue;
                    }
                    if ((int) ($connMeta['user_id'] ?? 0) !== $targetUid) {
                        continue;
                    }
                    $keepDev = trim((string) ($payload['keep_device_id'] ?? ''));
                    $connDev = trim((string) ($connMeta['device_id'] ?? ''));
                    $db = ($this->conn instanceof mysqli) ? $this->conn : null;
                    if (function_exists('session_ws_is_current_device') && session_ws_is_current_device($db, $connDev, $keepDev)) {
                        continue;
                    }
                    try {
                        $client->send($logoutMsg);
                        $client->close();
                        $kicked++;
                    } catch (\Throwable $e) {}
                    unset($this->userConnections[$cId]);
                }
                $conn->send(json_encode([
                    'status' => 'success',
                    'event' => 'push_ack',
                    'data' => ['kicked_connections' => $kicked, 'user_id' => $targetUid],
                ]));
                return;
            }
        }

        $roomId = (int) ($data['room_id'] ?? $payload['room_id'] ?? 0);

        if ($event === 'gift:global') {
            $this->fanOutGlobalGift($payload, false);
            $conn->send(json_encode(['status' => 'success', 'event' => 'push_ack', 'data' => ['event' => $event]]));
            return;
        }
        if ($event === 'room:effects_updated' && $roomId > 0) {
            $this->broadcastGiftToRoom($roomId, array_merge($payload, ['event' => $event, 'data' => $payload]));
            $conn->send(json_encode(['status' => 'success', 'event' => 'push_ack', 'data' => ['event' => $event, 'room_id' => $roomId]]));
            return;
        }

        $isGlobalFlying = in_array($event, [
            'global_flying_message',
            'global_message',
            'flying_screen_message',
            'global_message_sent',
            'flying_message'
        ], true);

        if ($isGlobalFlying) {
            $targetCountry = $data['country'] ?? $payload['country'] ?? $data['country_code'] ?? $payload['country_code'] ?? null;
            $targetCountryCode = $data['country_code'] ?? $payload['country_code'] ?? ($targetCountry ? room_country_iso_upper($targetCountry) : null);
            $flyingMsg = [
                'event' => 'global_flying_message',
                'action' => 'global_flying_message',
                'country' => $targetCountry,
                'country_code' => $targetCountryCode,
                'data' => array_merge($payload, [
                    'country' => $targetCountry,
                    'country_code' => $targetCountryCode,
                ]),
            ];
            $this->broadcastToAll($flyingMsg, (string) ($targetCountry ?: $targetCountryCode));
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event, 'target_country' => $targetCountry],
            ]));
            return;
        }

        if ($this->conn instanceof mysqli) {
            require_once __DIR__ . '/gift_broadcast_helper.php';
            $payload = gift_broadcast_enrich_payload($this->conn, $payload);
            $frame = gift_broadcast_ws_envelope($event, $payload);
        } else {
            $frame = ['event' => $event, 'data' => $payload];
        }

        if ($frame) {
            if ($roomId > 0) {
                $this->broadcastGiftToRoom($roomId, $frame);
            } else {
                $this->broadcastToAll($frame);
            }
        }

        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'push_ack',
            'data' => ['broadcasted' => (bool) $frame, 'event' => $event, 'room_id' => $roomId],
        ]));
    }

    /**
     * Batch internal push — one handshake, many broadcasts.
     */
    private function handlePushEventsBatch(ConnectionInterface $conn, array $data): void
    {
        require_once __DIR__ . '/websocket_push_helper.php';
        $token = (string) ($data['token'] ?? '');
        if (!$this->isTrustedInternalPush($conn, $token)) {
            $this->sendError($conn, 'Unauthorized');
            return;
        }

        $events = $data['events'] ?? [];
        if (!is_array($events)) {
            $this->sendError($conn, 'events array required');
            return;
        }

        $count = 0;
        foreach ($events as $ev) {
            if (!is_array($ev)) {
                continue;
            }
            $event = (string) ($ev['event'] ?? '');
            if ($event === '') {
                continue;
            }
            $payload = is_array($ev['data'] ?? null) ? $ev['data'] : [];
            $roomId = (int) ($ev['room_id'] ?? $payload['room_id'] ?? $data['room_id'] ?? 0);

            if ($event === 'gift:global') {
                $this->fanOutGlobalGift($payload, false);
                $count++;
                continue;
            }
            if ($event === 'room:effects_updated' && $roomId > 0) {
                $this->broadcastGiftToRoom($roomId, array_merge($payload, ['event' => $event, 'data' => $payload]));
                $count++;
                continue;
            }

            $isGlobalFlying = in_array($event, [
                'global_flying_message',
                'global_message',
                'flying_screen_message',
                'global_message_sent',
                'flying_message'
            ], true);

            if ($isGlobalFlying) {
                $targetCountry = $ev['country'] ?? $payload['country'] ?? $ev['country_code'] ?? $payload['country_code'] ?? null;
                $targetCountryCode = $ev['country_code'] ?? $payload['country_code'] ?? ($targetCountry ? room_country_iso_upper($targetCountry) : null);
                $flyingMsg = [
                    'event' => 'global_flying_message',
                    'action' => 'global_flying_message',
                    'country' => $targetCountry,
                    'country_code' => $targetCountryCode,
                    'data' => array_merge($payload, [
                        'country' => $targetCountry,
                        'country_code' => $targetCountryCode,
                    ]),
                ];
                $this->broadcastToAll($flyingMsg, (string) ($targetCountry ?: $targetCountryCode));
                $count++;
                continue;
            }

            if ($this->conn instanceof mysqli) {
                require_once __DIR__ . '/gift_broadcast_helper.php';
                $payload = gift_broadcast_enrich_payload($this->conn, $payload);
                $message = gift_broadcast_ws_envelope($event, $payload);
            } else {
                $message = ['event' => $event, 'data' => $payload];
            }
            if (!$message) {
                continue;
            }
            if ($roomId > 0) {
                $this->broadcastGiftToRoom($roomId, $message);
            } else {
                $this->broadcastToAll($message);
            }
            $count++;
        }

        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'push_ack',
            'data' => ['broadcasted' => true, 'count' => $count],
        ]));
    }

    private function broadcastToAll(array $message, ?string $targetCountry = null): void
    {
        $scopeCountry = $targetCountry !== null && trim($targetCountry) !== '' ? trim($targetCountry) : null;
        $isGlobalFlying = in_array((string) ($message['event'] ?? ($message['action'] ?? '')), [
            'global_flying_message',
            'global_message',
            'flying_screen_message',
            'global_message_sent',
            'flying_message'
        ], true);

        foreach ($this->userConnections as $connId => $userInfo) {
            if (!empty($userInfo['internal']) || empty($userInfo['connection'])) {
                continue;
            }
            if ($scopeCountry !== null || $isGlobalFlying) {
                $effectiveCountry = $scopeCountry ?? ($message['country'] ?? ($message['data']['country'] ?? null));
                if ($effectiveCountry !== null && trim($effectiveCountry) !== '') {
                    $userCountry = $userInfo['country'] ?? null;
                    if (($userCountry === null || $userCountry === '') && !empty($userInfo['user_id']) && $this->conn instanceof mysqli) {
                        $userCountry = room_lookup_user_country($this->conn, (int) $userInfo['user_id']);
                        $this->userConnections[$connId]['country'] = $userCountry;
                    }
                    if (!empty($userCountry) && !room_same_country($userCountry, $effectiveCountry)) {
                        continue;
                    }
                }
            }
            try {
                $userInfo['connection']->send(json_encode($message));
            } catch (Exception $e) {
                echo "❌ Error broadcasting to connection {$connId}: {$e->getMessage()}\n";
                unset($this->userConnections[$connId]);
            }
        }
    }

    private function handleSendGlobalMessage(ConnectionInterface $conn, array $data): void
    {
        $connId = $this->getConnectionId($conn);
        $userId = (int) ($data['user_id'] ?? ($this->userConnections[$connId]['user_id'] ?? 0));
        $message = trim((string) ($data['message'] ?? ''));

        if ($userId <= 0 || $message === '') {
            $this->sendError($conn, 'Missing user_id or message');
            return;
        }

        if (!$this->authorizeWsUserAction($conn, $userId, $data)) {
            return;
        }

        if (stripos($message, 'lucky bag') !== false) {
            $message = str_ireplace('lucky bag', 'gift bag', $message);
        }

        require_once __DIR__ . '/room_country_helper.php';
        $country = trim((string) ($data['country'] ?? ($data['sender_country'] ?? ($this->userConnections[$connId]['country'] ?? ''))));
        $countryCode = trim((string) ($data['country_code'] ?? ''));

        if ($country === '' && $countryCode === '' && $this->conn instanceof mysqli) {
            $country = room_lookup_user_country($this->conn, $userId) ?: '';
        }

        if ($country !== '') {
            $country = room_normalize_country($country) ?: $country;
            if ($countryCode === '') {
                $countryCode = room_country_match_key($country);
            }
        } elseif ($countryCode !== '') {
            $countryCode = strtoupper($countryCode);
            $country = room_normalize_country($countryCode) ?: $countryCode;
        }

        if (($country === '' || $countryCode === '') && room_app_requires_country_filter()) {
            $country = 'Pakistan';
            $countryCode = 'PK';
        }

        $senderName = (string) ($data['sender_name'] ?? ($data['username'] ?? ''));
        $username = (string) ($data['username'] ?? ($data['sender_name'] ?? ''));
        $profileUrl = (string) ($data['profile_url'] ?? ($data['sender_profile_url'] ?? ''));
        if (($senderName === '' || $profileUrl === '') && $this->conn instanceof mysqli) {
            $stmt = $this->conn->prepare("SELECT username, name, profile_url FROM users WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $urow = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($urow) {
                    if ($senderName === '') {
                        $senderName = $urow['name'] ?: $urow['username'];
                    }
                    if ($username === '') {
                        $username = $urow['username'] ?: $urow['name'];
                    }
                    if ($profileUrl === '') {
                        require_once __DIR__ . '/broadcast_message_helper.php';
                        $profileUrl = broadcast_message_format_profile_url($urow['profile_url'] ?? '');
                    }
                }
            }
        }

        $event = 'global_flying_message';
        $broadcastPayload = [
            'id' => (int) ($data['id'] ?? ($data['broadcast_id'] ?? 0)),
            'broadcast_id' => (int) ($data['id'] ?? ($data['broadcast_id'] ?? 0)),
            'message' => $message,
            'user_id' => $userId,
            'room_id' => !empty($data['room_id']) ? (int) $data['room_id'] : ($this->userConnections[$connId]['room_id'] ?? null),
            'sender_name' => $senderName,
            'username' => $username,
            'sender_profile_url' => $profileUrl,
            'profile_url' => $profileUrl,
            'country' => $country !== '' ? $country : null,
            'country_code' => $countryCode !== '' ? $countryCode : null,
        ];

        $flyingMessage = [
            'event' => $event,
            'action' => $event,
            'country' => $country,
            'country_code' => $countryCode,
            'data' => $broadcastPayload,
        ];

        // Broadcast to all online users in the same country on gifts socket
        $this->broadcastToAll($flyingMessage, $country !== '' ? $country : $countryCode);

        // Also push to rooms (28084) and seats (28083) so users on those sockets get it
        require_once __DIR__ . '/websocket_push_helper.php';
        $extra = ['country' => $country, 'country_code' => $countryCode];
        ws_push_event(ws_port('rooms'), $event, $broadcastPayload, $extra, 1500000);
        ws_push_event(ws_port('seats'), $event, $broadcastPayload, $extra, 1500000);

        // ACK sender
        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'global_flying_message_sent',
            'action' => 'send_global_message',
            'data' => $broadcastPayload,
        ]));
    }

    /**
     * Route WebSocket lucky gift sends through lucky_gift_api.php spin logic.
     */
    private function forwardToLuckyGiftApi(ConnectionInterface $conn, $data, array $gift): void
    {
        $sender_id = (int) ($data['sender_id'] ?? 0);
        $receiver_id = (int) ($data['receiver_id'] ?? 0);
        $room_id = $data['room_id'] ?? '';
        $quantity = max(1, (int) ($data['quantity'] ?? 1));
        $mode = isset($data['mode']) ? trim((string) $data['mode']) : 'normal';

        $postFields = http_build_query([
            'sender_id' => $sender_id,
            'receiver_id' => $receiver_id,
            'gift_price' => (float) $gift['gift_price'],
            'quantity' => $quantity,
            'mode' => $mode,
            'room_id' => $room_id,
            'gift_id' => (int) ($gift['id'] ?? $data['gift_id'] ?? 0),
            'seat_number' => (int) ($data['seat_number'] ?? 0),
        ]);

        $host = $this->luckyGiftApiHost();
        $url = 'https://' . $host . '/lucky_gift_api.php';

        $headers = [
            "Host: {$host}",
            'X-Lucky-Gift-Skip-Push: 1',
        ];
        $userToken = trim((string) ($data['api_token'] ?? $data['token'] ?? $data['login_token'] ?? ''));
        if ($userToken !== '') {
            $headers[] = 'Authorization: Bearer ' . $userToken;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_RESOLVE => ["{$host}:443:127.0.0.1"],
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 8,
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $httpCode < 200 || $httpCode >= 300) {
            $this->sendError($conn, 'Lucky gift spin failed: ' . ($curlErr ?: "HTTP {$httpCode}"));
            return;
        }

        $body = json_decode($raw, true);
        if (!is_array($body) || ($body['status'] ?? '') !== 'success') {
            $msg = is_array($body) ? ($body['message'] ?? 'Lucky gift spin failed') : 'Invalid lucky gift response';
            $this->sendError($conn, $msg);
            return;
        }

        $spinData = is_array($body['data'] ?? null) ? $body['data'] : [];
        $spinData['gift_id'] = (int) ($gift['id'] ?? 0);
        $spinData['gift_name'] = $gift['gift_name'] ?? '';
        $spinData['gift_image'] = $gift['gift_image'] ?? '';
        $spinData['sender_id'] = $sender_id;
        $spinData['receiver_id'] = $receiver_id;
        $spinData['is_lucky'] = true;
        if ($room_id !== '' && $room_id !== null) {
            $spinData['room_id'] = is_numeric($room_id) ? (int) $room_id : $room_id;
        }
        if (!empty($data['seat_number'])) {
            $spinData['seat_number'] = (int) $data['seat_number'];
        }
        if (!empty($data['receiver_seat_numbers'])) {
            $spinData['receiver_seat_numbers'] = $data['receiver_seat_numbers'];
        }
        if (!empty($data['receiver_ids'])) {
            $spinData['receiver_ids'] = $data['receiver_ids'];
        }

        require_once __DIR__ . '/gift_broadcast_helper.php';
        $roomIdInt = is_numeric($room_id) ? (int) $room_id : 0;
        $seatPack = gift_broadcast_resolve_receiver_seats(
            $this->conn,
            $roomIdInt,
            !empty($spinData['receiver_ids']) ? (array) $spinData['receiver_ids'] : [$receiver_id],
            !empty($spinData['receiver_seat_numbers'])
                ? (array) $spinData['receiver_seat_numbers']
                : (!empty($spinData['seat_number']) ? [(int) $spinData['seat_number']] : [])
        );
        $spinData['seat_number'] = $seatPack['seat_number'];
        $spinData['receiver_seat_numbers'] = $seatPack['receiver_seat_numbers'];
        $spinData['receiver_ids'] = $seatPack['receiver_ids'];
        $spinData = gift_broadcast_enrich_payload($this->conn, $spinData, $sender_id, $receiver_id);
        $isWinBool = !empty($spinData['is_win']) && (float) ($spinData['multiplier'] ?? 0) > 0 && (float) ($spinData['win_coins'] ?? 0) > 0;
        $winCoinsInt = $isWinBool ? (int) round((float) $spinData['win_coins']) : 0;
        $multiplierInt = $isWinBool ? (int) ($spinData['multiplier'] ?? 0) : 0;
        $spinData['is_win'] = $isWinBool;
        $spinData['is_win_int'] = $isWinBool ? 1 : 0;
        $spinData['win_coins'] = $winCoinsInt;
        $spinData['multiplier'] = $multiplierInt;
        $spinData['lucky_num_points'] = $winCoinsInt;
        if (empty($spinData['spin_id'])) {
            $spinData['spin_id'] = 'lucky_' . time() . '_' . $sender_id . '_' . mt_rand(1000, 9999);
        } else {
            $spinData['spin_id'] = (string) $spinData['spin_id'];
        }
        $spinData['room_id'] = $roomIdInt;
        $spinData['seats'] = $seatPack['receiver_seat_numbers'];

        $this->sendSuccess($conn, $body['message'] ?? 'Lucky gift spin completed', $spinData);

        if ($roomIdInt > 0) {
            $giftSent = gift_broadcast_ws_envelope('gift:sent', $spinData);
            $luckySpin = gift_broadcast_ws_envelope('lucky_gift:spin', $spinData);
            $luckyResult = gift_broadcast_ws_envelope('lucky_gift:result', $spinData);
            if ($giftSent) {
                $this->broadcastGiftToRoom($roomIdInt, $giftSent);
            }
            if ($luckySpin) {
                $this->broadcastGiftToRoom($roomIdInt, $luckySpin);
            }
            if ($luckyResult) {
                $this->broadcastGiftToRoom($roomIdInt, $luckyResult);
            }
            require_once __DIR__ . '/websocket_push_helper.php';
            $seatEvents = [];
            if ($giftSent) {
                $seatEvents[] = array_merge($giftSent, ['event' => $giftSent['event'], 'data' => $giftSent['data'] ?? $giftSent, 'room_id' => $roomIdInt]);
            }
            if ($luckySpin) {
                $seatEvents[] = array_merge($luckySpin, ['event' => $luckySpin['event'], 'data' => $luckySpin['data'] ?? $luckySpin, 'room_id' => $roomIdInt]);
            }
            if ($luckyResult) {
                $seatEvents[] = array_merge($luckyResult, ['event' => $luckyResult['event'], 'data' => $luckyResult['data'] ?? $luckyResult, 'room_id' => $roomIdInt]);
            }
            if ($seatEvents !== [] && function_exists('ws_push_room_gift_fx')) {
                ws_push_room_gift_fx($seatEvents, $roomIdInt);
            } elseif ($seatEvents !== [] && function_exists('ws_push_seats_batch')) {
                ws_push_seats_batch($seatEvents, $roomIdInt);
            }
        }
    }

    private function luckyGiftApiHost(): string
    {
        $base = trim((string) (getenv('APP_BASE_URL') ?: ''));
        if ($base !== '') {
            $parsed = parse_url($base, PHP_URL_HOST);
            if (is_string($parsed) && $parsed !== '' && strpos($parsed, '127.') === false) {
                return $parsed;
            }
        }
        $dir = str_replace('\\', '/', (string) __DIR__);
        $appCode = strtolower((string) (getenv('APP_CODE') ?: ''));
        if (strpos($dir, 'oniza-voice') !== false || $appCode === 'oniza') {
            return 'swanstarvoice.online';
        }
        if (strpos($dir, 'foorparty-voice') !== false || $appCode === 'foorparty') {
            return 'foorparty.online';
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = preg_replace('/:\\d+$/', '', $host);
        if ($host !== '' && strpos($host, '127.') === false && $host !== 'localhost') {
            return $host;
        }
        return 'swanstarvoice.online';
    }

    /**
     * Normalize room id so 123 / "123" / "0123" all match after join_room.
     */
    private function giftWsRoomKey($roomId): string
    {
        if ($roomId === null || $roomId === '') {
            return '';
        }
        if (is_numeric($roomId)) {
            $n = (int) $roomId;
            return $n > 0 ? (string) $n : '';
        }
        $s = trim((string) $roomId);
        if ($s !== '' && is_numeric($s)) {
            $n = (int) $s;
            return $n > 0 ? (string) $n : '';
        }
        return $s;
    }

    private function indexGiftRoomConnection(string $connId, $roomId): void
    {
        $roomKey = $this->giftWsRoomKey($roomId);
        if ($roomKey === '' || $connId === '') {
            return;
        }
        if (!isset($this->connectionsByRoom[$roomKey])) {
            $this->connectionsByRoom[$roomKey] = [];
        }
        $this->connectionsByRoom[$roomKey][$connId] = true;
    }

    private function unindexGiftRoomConnection(string $connId, $roomId): void
    {
        $roomKey = $this->giftWsRoomKey($roomId);
        if ($roomKey === '' || !isset($this->connectionsByRoom[$roomKey][$connId])) {
            return;
        }
        unset($this->connectionsByRoom[$roomKey][$connId]);
        if ($this->connectionsByRoom[$roomKey] === []) {
            unset($this->connectionsByRoom[$roomKey]);
        }
    }

    /**
     * Broadcast gift event to every socket that joined this room (not only sender/receiver).
     */
    private function broadcastGiftToRoom($roomId, $message)
    {
        $roomKey = $this->giftWsRoomKey($roomId);
        if ($roomKey === '') {
            $this->broadcastToAll($message);
            return;
        }
        $message['room_id'] = (int) $roomKey;
        if (isset($message['data']) && is_array($message['data'])) {
            $message['data']['room_id'] = (int) $roomKey;
        }
        $payload = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return;
        }

        $targetIds = $this->connectionsByRoom[$roomKey] ?? [];
        foreach ($this->userConnections as $connId => $userInfo) {
            if (!empty($userInfo['internal'])) {
                continue;
            }
            if ($this->giftWsRoomKey($userInfo['room_id'] ?? '') === $roomKey) {
                $targetIds[$connId] = true;
            }
        }

        $sent = 0;
        $seen = [];
        foreach (array_keys($targetIds) as $connId) {
            if (isset($seen[$connId]) || empty($this->userConnections[$connId]['connection'])) {
                continue;
            }
            $seen[$connId] = true;
            if (!empty($this->userConnections[$connId]['internal'])) {
                continue;
            }
            try {
                $this->userConnections[$connId]['connection']->send($payload);
                $sent++;
            } catch (Exception $e) {
                $this->unindexGiftRoomConnection($connId, $roomKey);
                unset($this->userConnections[$connId]);
            }
        }
        $ev = (string) ($message['event'] ?? '');
        echo "📡 gifts WS {$ev} room={$roomKey} sockets={$sent}\n";

        // Global gift: origin got gift:sent above; fan out playback to same-country rooms.
        if ($ev === 'gift:sent') {
            $giftData = is_array($message['data'] ?? null) ? $message['data'] : $message;
            if (!empty($giftData['is_global'])) {
                $this->fanOutGlobalGift($giftData, true);
            }
        }
    }

    /**
     * Playback-only gift:global to occupied same-country rooms (never origin, never opted-out).
     * Also forwards to seat WS (/ws/seat) when $pushToSeats.
     */
    private function fanOutGlobalGift(array $data, bool $pushToSeats): void
    {
        try {
            if (!($this->conn instanceof mysqli)) {
                return;
            }
            // Reload from catalog: origin room may have stripped media (gift effects off).
            $data = global_gift_enrich($this->conn, $data);
            if (empty($data['is_global'])) {
                return;
            }
            $now = time();
            foreach ($this->recentGlobalSends as $id => $ts) {
                if ($now - $ts > 120) {
                    unset($this->recentGlobalSends[$id]);
                }
            }
            $sendId = (string) ($data['gift_send_id'] ?? '');
            if ($sendId !== '' && isset($this->recentGlobalSends[$sendId])) {
                return;
            }
            if ($sendId !== '') {
                $this->recentGlobalSends[$sendId] = $now;
            }

            $playback = global_gift_playback_payload($data);
            $occupied = array_map('intval', array_keys($this->connectionsByRoom));
            foreach ($this->userConnections as $info) {
                if (empty($info['internal']) && (int) ($info['room_id'] ?? 0) > 0) {
                    $occupied[] = (int) $info['room_id'];
                }
            }
            $targets = global_gift_target_rooms($this->conn, $playback, $occupied);
            $json = json_encode(global_gift_frame($playback), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $sent = 0;
            if ($json !== false && $targets !== []) {
                $targetSet = array_flip($targets);
                foreach ($this->userConnections as $connId => $info) {
                    if (!empty($info['internal']) || empty($info['connection'])) {
                        continue;
                    }
                    $inTarget = isset($targetSet[(int) ($info['room_id'] ?? 0)]);
                    if (!$inTarget) {
                        foreach ($targets as $t) {
                            if (isset($this->connectionsByRoom[(string) $t][$connId])) {
                                $inTarget = true;
                                break;
                            }
                        }
                    }
                    if (!$inTarget) {
                        continue;
                    }
                    try {
                        $info['connection']->send($json);
                        $sent++;
                    } catch (\Throwable $e) {
                    }
                }
            }
            echo "🌍 gifts WS gift:global origin=" . ($playback['origin_room_id'] ?? 0)
                . " country=" . ($playback['country_code'] ?? '') . " rooms=" . count($targets) . " sockets={$sent}\n";
            if ($pushToSeats) {
                ws_push_event(ws_port('seats'), 'gift:global', $playback, [], 2000000);
            }
        } catch (\Throwable $e) {
            // Origin gift is committed; delivery failure must never affect it.
            error_log('Global gift fan-out failed: ' . $e->getMessage());
        }
    }

    private function handleJoinRoom(ConnectionInterface $conn, array $data): void
    {
        $connId = $this->getConnectionId($conn);
        $roomKey = $this->giftWsRoomKey($data['room_id'] ?? '');
        $userId = (int) ($data['user_id'] ?? 0);
        if ($roomKey === '') {
            $this->sendError($conn, 'room_id is required');
            return;
        }
        if (!isset($this->userConnections[$connId])) {
            $this->userConnections[$connId] = [
                'user_id' => $userId > 0 ? $userId : null,
                'room_id' => $roomKey,
                'internal' => false,
                'connection' => $conn,
            ];
        } else {
            $oldRoom = $this->userConnections[$connId]['room_id'] ?? '';
            $this->unindexGiftRoomConnection($connId, $oldRoom);
            $this->userConnections[$connId]['room_id'] = $roomKey;
            if ($userId > 0) {
                $this->userConnections[$connId]['user_id'] = $userId;
            }
            $this->userConnections[$connId]['connection'] = $conn;
        }
        $this->indexGiftRoomConnection($connId, $roomKey);
        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'room_joined',
            'data' => [
                'room_id' => (int) $roomKey,
                'user_id' => $this->userConnections[$connId]['user_id'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        echo "✅ join_room user=" . (int) ($this->userConnections[$connId]['user_id'] ?? 0) . " room={$roomKey}\n";
    }

    private function handleLeaveRoom(ConnectionInterface $conn, array $data): void
    {
        $connId = $this->getConnectionId($conn);
        if (isset($this->userConnections[$connId])) {
            $this->unindexGiftRoomConnection($connId, $this->userConnections[$connId]['room_id'] ?? '');
            $this->userConnections[$connId]['room_id'] = null;
        }
        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'room_left',
            'data' => ['room_id' => null],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Fetch gifts from database
     */
    private function fetchGiftsFromDatabase($filters)
    {
        if (!$this->conn) {
            throw new Exception("Database connection not available");
        }

        require_once __DIR__ . '/gift_category_helpers.php';

        $whereConditions = ["is_active = " . ($filters['is_active'] ?? 1)];
        $params = [];
        $paramTypes = '';

        // ✅ Exclude the 'lucky' category (served by its own lucky gift API).
        foreach ($this->getExcludedCategories() as $ex) {
            $whereConditions[] = "category != ?";
            $params[] = $ex;
            $paramTypes .= 's';
        }

        // Category filter
        if (!empty($filters['category']) && $filters['category'] != 'all') {
            $whereConditions[] = "category = ?";
            $params[] = $filters['category'];
            $paramTypes .= 's';
        }

        // Coin type filter
        if (!empty($filters['coin_type']) && $filters['coin_type'] != 'all') {
            $whereConditions[] = "coin_type = ?";
            $params[] = $filters['coin_type'];
            $paramTypes .= 's';
        }

        $updatedSince = null;
        if (!empty($filters['updated_since']) && function_exists('gift_parse_updated_since')) {
            $updatedSince = gift_parse_updated_since(['updated_since' => $filters['updated_since']]);
            if ($updatedSince !== null) {
                $whereConditions[] = "updated_at > ?";
                $params[] = $updatedSince;
                $paramTypes .= 's';
            }
        }

        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
        $limit = isset($filters['limit']) ? "LIMIT " . intval($filters['limit']) : '';
        $offset = isset($filters['offset']) ? "OFFSET " . intval($filters['offset']) : '';
        $lite = !empty($filters['lite']);

        // Get total count
        $countQuery = "SELECT COUNT(*) as total FROM gifts $whereClause";
        $countStmt = $this->conn->prepare($countQuery);

        if (!empty($params)) {
            $countStmt->bind_param($paramTypes, ...$params);
        }

        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $totalRow = $countResult->fetch_assoc();
        $totalGifts = $totalRow['total'];
        $countStmt->close();

        // Get gifts with pagination
        $sql = "SELECT 
                    id,
                    gift_name,
                    gift_price,
                    coin_type,
                    category,
                    description,
                    gift_image,
                    gift_video,
                    gift_svg,
                    gift_file,
                    file_type,
                    is_active,
                    is_global,
                    created_at,
                    updated_at
                FROM gifts 
                $whereClause 
                ORDER BY created_at DESC 
                $limit $offset";

        $stmt = $this->conn->prepare($sql);

        if (!empty($params)) {
            $stmt->bind_param($paramTypes, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();

        $baseUrl = function_exists('gift_media_base_url') ? gift_media_base_url() : 'https://swanstarvoice.online/';
        $gifts = [];
        while ($gift = $result->fetch_assoc()) {
            if ($lite && function_exists('format_gift_row_lite')) {
                $gifts[] = format_gift_row_lite($gift, $baseUrl);
                continue;
            }
            $gifts[] = [
                "id" => (int)$gift['id'],
                "gift_name" => $gift['gift_name'] ?? '',
                "gift_price" => $gift['gift_price'] ?? '0.00',
                "coin_type" => $gift['coin_type'] ?? 'gold',
                "category" => $gift['category'] ?? 'normal',
                "description" => $gift['description'] ?? '',
                "gift_image" => $gift['gift_image'] ?
                    (strpos($gift['gift_image'], 'http') === 0 ? $gift['gift_image'] : 'https://swanstarvoice.online/' . $gift['gift_image']) : '',
                "gift_video" => $gift['gift_video'] ?? '',
                "gift_svg" => $gift['gift_svg'] ?? '',
                "gift_file" => $gift['gift_file'] ?? '',
                "file_type" => $gift['file_type'] ?? '',
                "is_active" => (bool)$gift['is_active'],
                "is_global" => (int) ($gift['is_global'] ?? 0),
                "created_at" => $gift['created_at'] ?? '',
                "updated_at" => $gift['updated_at'] ?? ''
            ];
        }

        $stmt->close();

        // Calculate pagination info
        $current_page = isset($filters['page']) ? $filters['page'] : 1;
        $total_pages = ceil($totalGifts / ($filters['limit'] ?? 50));

        return [
            "status" => "success",
            "message" => "Gifts retrieved successfully",
            "data" => [
                "total_gifts" => (int)$totalGifts,
                "returned_gifts" => count($gifts),
                "limit" => $filters['limit'] ?? 50,
                "offset" => $filters['offset'] ?? 0,
                "current_page" => $current_page,
                "total_pages" => $total_pages,
                "fields" => $lite ? 'lite' : 'full',
                "updated_since" => $updatedSince,
                "filters" => $filters,
                "gifts" => $gifts
            ]
        ];
    }

    /**
     * Fetch single gift by ID
     */
    private function fetchGiftByIdFromDatabase($giftId)
    {
        if (!$this->conn) {
            throw new Exception("Database connection not available");
        }

        $stmt = $this->conn->prepare("SELECT * FROM gifts WHERE id = ? AND is_active = 1");
        $stmt->bind_param("i", $giftId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            return null;
        }

        $gift = $result->fetch_assoc();
        $stmt->close();

        return [
            "status" => "success",
            "message" => "Gift retrieved successfully",
            "data" => [
                "id" => (int)$gift['id'],
                "gift_name" => $gift['gift_name'] ?? '',
                "gift_price" => $gift['gift_price'] ?? '0.00',
                "coin_type" => $gift['coin_type'] ?? 'gold',
                "category" => $gift['category'] ?? 'normal',
                "description" => $gift['description'] ?? '',
                "gift_image" => $gift['gift_image'] ?
                    (strpos($gift['gift_image'], 'http') === 0 ? $gift['gift_image'] : 'https://swanstarvoice.online/' . $gift['gift_image']) : '',
                "gift_video" => $gift['gift_video'] ?? '',
                "gift_svg" => $gift['gift_svg'] ?? '',
                "gift_file" => $gift['gift_file'] ?? '',
                "file_type" => $gift['file_type'] ?? '',
                "is_active" => (bool)$gift['is_active'],
                "is_global" => (int) ($gift['is_global'] ?? 0),
                "created_at" => $gift['created_at'] ?? '',
                "updated_at" => $gift['updated_at'] ?? ''
            ]
        ];
    }

    /**
     * Search gifts in database
     */
    private function searchGiftsInDatabase($searchTerm)
    {
        if (!$this->conn) {
            throw new Exception("Database connection not available");
        }

        $searchTerm = "%$searchTerm%";
        $stmt = $this->conn->prepare("
            SELECT * FROM gifts
            WHERE (gift_name LIKE ? OR description LIKE ?) AND is_active = 1
            ORDER BY created_at DESC
        ");
        $stmt->bind_param("ss", $searchTerm, $searchTerm);
        $stmt->execute();
        $result = $stmt->get_result();

        $excluded = $this->getExcludedCategories();

        $gifts = [];
        while ($gift = $result->fetch_assoc()) {
            if (in_array($gift['category'] ?? '', $excluded, true)) {
                continue;
            }
            $gifts[] = [
                "id" => (int)$gift['id'],
                "gift_name" => $gift['gift_name'] ?? '',
                "gift_price" => $gift['gift_price'] ?? '0.00',
                "coin_type" => $gift['coin_type'] ?? 'gold',
                "category" => $gift['category'] ?? 'normal',
                "description" => $gift['description'] ?? '',
                "gift_image" => $gift['gift_image'] ?
                    (strpos($gift['gift_image'], 'http') === 0 ? $gift['gift_image'] : 'https://swanstarvoice.online/' . $gift['gift_image']) : '',
                "gift_video" => $gift['gift_video'] ?? '',
                "gift_svg" => $gift['gift_svg'] ?? '',
                "gift_file" => $gift['gift_file'] ?? '',
                "file_type" => $gift['file_type'] ?? '',
                "is_active" => (bool)$gift['is_active'],
                "is_global" => (int) ($gift['is_global'] ?? 0),
                "created_at" => $gift['created_at'] ?? '',
                "updated_at" => $gift['updated_at'] ?? ''
            ];
        }

        $stmt->close();

        return [
            "status" => "success",
            "message" => "Search completed",
            "data" => [
                "search_term" => $searchTerm,
                "results" => $gifts,
                "total_results" => count($gifts)
            ]
        ];
    }

    /**
     * Send success response
     */
    private function sendSuccess(ConnectionInterface $conn, $message, $data = [])
    {
        $response = [
            'status' => 'success',
            'message' => $message,
            'data' => $data
        ];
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
echo "🚀 Starting Gifts WebSocket Server...\n";

require_once __DIR__ . '/websocket_keepalive_helper.php';
require_once __DIR__ . '/backend_gate.php';

$port = (int) (getenv('GIFTS_WS_PORT') ?: 8085);
$giftsWs = new GiftsWebSocket();
$giftsGate = new BackendGateWs($giftsWs);

$server = IoServer::factory(
    new HttpServer(
        new WsServer($giftsGate)
    ),
    $port
);

backend_gate_arm($server, $giftsGate);
ws_register_keepalive($server, $giftsWs, 20.0);

echo "✅ Gifts WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "💡 Make sure to allow port $port in your firewall\n";
echo "💓 Keepalive ping: every 45s\n";

$server->run();






