<?php
/**
 * GET ALL ROOMS WEBSOCKET SERVER
 * Real-time room updates using WebSockets
 * Handles room creation, updates, and real-time room list synchronization
 */

require_once 'vendor/autoload.php';
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class RoomsWebSocket implements MessageComponentInterface {
    protected $clients;
    protected $userConnections;
    /** @var array<string, array<int, true>> connId => [watched_user_id => true] */
    protected $presenceSubscriptions;
    protected $db;

    public function __construct() {
        $this->clients = new \SplObjectStorage;
        $this->userConnections = [];
        $this->presenceSubscriptions = [];
        
        // Database connection
        $this->initializeDatabase();
        
        echo "🎯 Rooms WebSocket Server Started\n";
        echo "📡 Listening on port 8084\n";
    }

    private function initializeDatabase() {
        try {
            require_once __DIR__ . '/websocket_config.php';
            require_once __DIR__ . '/room_country_helper.php';
            require_once __DIR__ . '/room_weekly_level_helper.php';
            $this->db = (isset($conn) && $conn instanceof mysqli) ? $conn : null;
            if (!$this->db instanceof mysqli) {
                throw new Exception('Database connection unavailable');
            }
            echo "✅ Database connected successfully\n";
        } catch (Exception $e) {
            echo "❌ Database connection failed: " . $e->getMessage() . "\n";
        }
    }

    private function checkDatabaseConnection(): void
    {
        try {
            if ($this->db && $this->db->ping()) {
                return;
            }
        } catch (Throwable $e) {
            // reconnect
        }
        $this->initializeDatabase();
    }

    public function onOpen(ConnectionInterface $conn) {
        $this->clients->attach($conn);
        $connId = $this->getConnectionId($conn);
        
        try {
            $request = $conn->httpRequest;
            $queryString = $request->getUri()->getQuery();
            parse_str($queryString, $params);
            
            $userId = isset($params['user_id']) ? (int)$params['user_id'] : null;
            $deviceId = isset($params['device_id']) ? trim((string)$params['device_id']) : (isset($params['deviceId']) ? trim((string)$params['deviceId']) : '');

            if ($userId) {
                if ($deviceId !== '' && $this->db instanceof mysqli) {
                    if (is_file(__DIR__ . '/session_auth_helper.php')) {
                        require_once __DIR__ . '/session_auth_helper.php';
                    }
                    $enforceSingle = function_exists('session_is_single_device_enforced') ? session_is_single_device_enforced($this->db) : true;
                    if ($enforceSingle && function_exists('session_device_conflict')) {
                        $chkDev = $this->db->prepare('SELECT last_device_id FROM users WHERE id = ? LIMIT 1');
                        if ($chkDev) {
                            $chkDev->bind_param('i', $userId);
                            $chkDev->execute();
                            $dRow = $chkDev->get_result()->fetch_assoc();
                            $chkDev->close();
                            $activeDev = trim((string) ($dRow['last_device_id'] ?? ''));
                            if (session_device_conflict($this->db, $activeDev, $deviceId)) {
                                echo "⛔ Rejecting replaced device connection on /ws/rooms user={$userId} dev={$deviceId} active={$activeDev}\n";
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
                $userCountry = room_lookup_user_country($this->db, $userId);
                if (($userCountry === null || $userCountry === '') && room_app_requires_country_filter()) {
                    $userCountry = 'Pakistan';
                }
                $this->userConnections[$connId] = [
                    'user_id' => $userId,
                    'device_id' => $deviceId,
                    'country' => $userCountry,
                    'connection' => $conn,
                ];

                echo "👤 User $userId connected (Connection: $connId) country=" . ($userCountry ?: 'n/a') . "\n";

                $this->sendAllRooms($conn, $userCountry, $userId);
            } else {
                echo "⚠️ Connection without user_id: {$connId}\n";
            }
        } catch (Exception $e) {
            echo "❌ Error extracting query params: {$e->getMessage()}\n";
        }
        
        echo "🔗 New connection: {$connId}\n";
    }

    public function onMessage(ConnectionInterface $from, $msg) {
        try {
            $data = json_decode($msg, true);
            
            if (!$data || !isset($data['action'])) {
                $this->sendError($from, 'Invalid message format');
                return;
            }

            $action = strtolower(trim((string) ($data['action'] ?? '')));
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

                case 'get_all_rooms':
                    $this->handleGetAllRooms($from, $data);
                    break;
                    
                case 'create_room':
                    $this->handleCreateRoom($from, $data);
                    break;
                    
                case 'join_room':
                    $this->handleJoinRoom($from, $data);
                    break;
                    
                case 'leave_room':
                    $this->handleLeaveRoom($from, $data);
                    break;
                    
                case 'refresh_rooms':
                    $this->handleRefreshRooms($from, $data);
                    break;

                case 'get_game_rooms':
                    $this->handleGetGameRooms($from, $data);
                    break;

                case 'push_event':
                    $this->handlePushEvent($from, $data);
                    break;

                case 'push_events':
                    $this->handlePushEventsBatch($from, $data);
                    break;

                case 'subscribe_user_presence':
                    $this->handleSubscribeUserPresence($from, $data, true);
                    break;

                case 'unsubscribe_user_presence':
                    $this->handleSubscribeUserPresence($from, $data, false);
                    break;

                // Seat actions — app sometimes sends these on rooms socket (:8084) instead of seat socket (:8083)
                case 'occupy_seat':
                case 'take_seat':
                case 'vacate_seat':
                case 'leave_seat':
                case 'leave_mic':
                case 'switch_seat':
                case 'switch':
                case 'change_seat':
                case 'get_seats':
                    $this->handleSeatAction($from, $data, $action);
                    break;

                // Chat inbox — app sometimes sends these on rooms socket (:8088) instead of chat socket (:8084)
                case 'get_chatrooms':
                case 'getchatrooms':
                case 'chatrooms:list':
                case 'chatrooms_list':
                    $this->handleGetChatrooms($from, $data);
                    break;

                case 'send_global_message':
                case 'global_message':
                case 'global_flying_message':
                    $this->handleSendGlobalMessage($from, $data);
                    break;

                case 'backpack:equipped':
                case 'backpack_equipped':
                case 'svip:equipped':
                case 'svip_equipped':
                case 'vip:equipped':
                case 'vip_equipped':
                    $this->handleBackpackEquipped($from, $data, (string) $action);
                    break;
                    
                default:
                    echo "❌ Unknown action: $action\n";
                    $this->sendError($from, 'Unknown action: ' . $action);
            }
        } catch (Exception $e) {
            $this->sendError($from, 'Error: ' . $e->getMessage());
        }
    }

    public function onClose(ConnectionInterface $conn) {
        $connId = $this->getConnectionId($conn);
        
        if (isset($this->userConnections[$connId])) {
            $userInfo = $this->userConnections[$connId];
            echo "👋 User {$userInfo['user_id']} disconnected\n";
            unset($this->userConnections[$connId]);
        }
        unset($this->presenceSubscriptions[$connId]);
        
        $this->clients->detach($conn);
        echo "❌ Connection closed: {$connId}\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e) {
        $connId = $this->getConnectionId($conn);
        echo "❌ Error for connection {$connId}: {$e->getMessage()}\n";
        $conn->close();
    }

    /**
     * Get unique connection ID
     */
    private function getConnectionId(ConnectionInterface $conn) {
        return spl_object_hash($conn);
    }

    /**
     * Handle get all rooms request
     */
    private function handleGetAllRooms(ConnectionInterface $conn, $data) {
        $connId = $this->getConnectionId($conn);
        $userId = (int) ($this->userConnections[$connId]['user_id'] ?? $data['user_id'] ?? 0);
        $userCountry = $this->userConnections[$connId]['country'] ?? null;
        if (!$userCountry && $userId > 0) {
            $userCountry = room_lookup_user_country($this->db, $userId);
            if (($userCountry === null || $userCountry === '') && room_app_requires_country_filter()) {
                $userCountry = 'Pakistan';
            }
        }
        $this->sendAllRooms($conn, $userCountry, $userId > 0 ? $userId : null);
    }

    /**
     * Handle create room request
     */
    private function handleCreateRoom(ConnectionInterface $conn, $data) {
        $userId = (int) ($data['user_id'] ?? 0);
        $roomName = trim((string) ($data['room_name'] ?? ''));
        
        if ($userId <= 0 || $roomName === '') {
            $this->sendError($conn, 'Missing user_id or room_name');
            return;
        }
        
        try {
            // Reuse existing open room — never stack duplicates (same as create_room.php)
            $existing = room_find_primary_open_room($this->db, $userId);
            if ($existing) {
                $roomId = (int) $existing['id'];
                room_close_duplicate_open_rooms($this->db, $userId, $roomId);
                $room = $this->getRoomById($roomId);
                if ($room) {
                    $this->sendSuccess($conn, 'Room already open', ['room' => $room]);
                    $this->broadcastRoomsListForCountry($room['country'] ?? null);
                    return;
                }
            }

            $roomCode = $this->generateRoomCode();
            $query = "INSERT INTO rooms (room_code, room_name, name, creator_id, host_user_id, status, room_status)
                      VALUES (?, ?, ?, ?, ?, 'open', 'active')";
            $stmt = $this->db->prepare($query);
            $stmt->bind_param('sssii', $roomCode, $roomName, $roomName, $userId, $userId);
            
            if ($stmt->execute()) {
                $roomId = (int) $this->db->insert_id;
                $stmt->close();
                room_close_duplicate_open_rooms($this->db, $userId, $roomId);
                
                $room = $this->getRoomById($roomId);
                
                if ($room) {
                    $this->sendSuccess($conn, 'Room created successfully', [
                        'room' => $room
                    ]);
                    $this->broadcastRoomsListForCountry($room['country'] ?? null);
                    
                    echo "✅ Room '$roomName' created by user $userId (Room ID: $roomId)\n";
                } else {
                    $this->sendError($conn, 'Failed to retrieve created room');
                }
            } else {
                $this->sendError($conn, 'Database error: ' . $stmt->error);
                $stmt->close();
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Error creating room: ' . $e->getMessage());
        }
    }

    /**
     * Push fresh deduped room list after create (stops mobile HTTP+WS duplicate stacking).
     */
    private function broadcastRoomsListForCountry(?string $roomCountry = null): void
    {
        foreach ($this->userConnections as $connId => $info) {
            $conn = $info['connection'] ?? null;
            if (!$conn) {
                continue;
            }
            $viewerCountry = $info['country'] ?? null;
            $viewerUserId = (int) ($info['user_id'] ?? 0);
            if (room_app_requires_country_filter() && $roomCountry !== null && $roomCountry !== ''
                && $viewerCountry !== null && $viewerCountry !== ''
                && strcasecmp($viewerCountry, $roomCountry) !== 0) {
                continue;
            }
            try {
                $this->sendAllRooms($conn, $viewerCountry, $viewerUserId > 0 ? $viewerUserId : null);
            } catch (Exception $e) {
                echo "❌ broadcastRoomsListForCountry {$connId}: {$e->getMessage()}\n";
            }
        }
    }

    /**
     * Listen-only join on the rooms list socket.
     * Must NOT insert into room_participants — that inflated Hot 🔥 counts.
     * Real occupancy is owned by the room/seat socket.
     */
    private function handleJoinRoom(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $roomId = $data['room_id'] ?? null;
        
        if (!$userId || !$roomId) {
            $this->sendError($conn, 'Missing user_id or room_id');
            return;
        }
        
        try {
            $room = $this->getRoomById($roomId);
            if (!$room) {
                $this->sendError($conn, 'Room not found');
                return;
            }
            $this->sendSuccess($conn, 'Listening to room list', [
                'room' => $room,
                'participant_count' => (int) ($room['participant_count'] ?? 0),
            ]);
            echo "📡 List-socket listen room $roomId user $userId (no participant insert)\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Error joining room: ' . $e->getMessage());
        }
    }

    /**
     * Listen-only leave on the rooms list socket.
     * Must NOT delete room_participants — that could drop a real occupant from Hot 🔥.
     */
    private function handleLeaveRoom(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $roomId = $data['room_id'] ?? null;
        
        if (!$userId || !$roomId) {
            $this->sendError($conn, 'Missing user_id or room_id');
            return;
        }
        
        try {
            $room = $this->getRoomById($roomId);
            $this->sendSuccess($conn, 'Stopped listening', [
                'room' => $room,
                'participant_count' => (int) ($room['participant_count'] ?? 0),
            ]);
            echo "📡 List-socket stop listen room $roomId user $userId (no participant delete)\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Error leaving room: ' . $e->getMessage());
        }
    }

    /**
     * Handle refresh rooms request
     */
    private function handleRefreshRooms(ConnectionInterface $conn, $data) {
        $connId = $this->getConnectionId($conn);
        $userId = (int) ($this->userConnections[$connId]['user_id'] ?? $data['user_id'] ?? 0);
        $userCountry = $this->userConnections[$connId]['country'] ?? null;
        if (($userCountry === null || $userCountry === '') && $userId > 0 && room_app_requires_country_filter()) {
            $userCountry = 'Pakistan';
        }
        $this->sendAllRooms($conn, $userCountry, $userId > 0 ? $userId : null);
        $this->sendSuccess($conn, 'Rooms refreshed successfully');
    }

    /**
     * Live game rooms for Discover → Game tab.
     */
    private function handleGetGameRooms(ConnectionInterface $conn, array $data): void
    {
        require_once __DIR__ . '/room_active_game_helper.php';
        $connId = $this->getConnectionId($conn);
        $userId = (int) ($this->userConnections[$connId]['user_id'] ?? $data['user_id'] ?? 0);
        $country = isset($data['country']) ? trim((string) $data['country']) : null;
        if ($country === '') {
            $country = $this->userConnections[$connId]['country'] ?? null;
        }
        $page = max(1, (int) ($data['page'] ?? 1));
        $perPage = max(1, min(50, (int) ($data['per_page'] ?? $data['limit'] ?? 20)));

        try {
            $result = rag_list_active_rooms($this->db, $country, $page, $perPage, $userId);
            $conn->send(json_encode([
                'event' => 'game:rooms',
                'action' => 'game:rooms',
                'data' => $result,
            ]));
        } catch (Throwable $e) {
            $this->sendError($conn, 'Failed to fetch game rooms: ' . $e->getMessage());
        }
    }

    /**
     * Send rooms to connection (Sukoon: same country only).
     */
    private function sendAllRooms(ConnectionInterface $conn, ?string $viewerCountry = null, ?int $viewerUserId = null) {
        try {
            $filterCountry = null;
            if (room_app_requires_country_filter()) {
                $filterCountry = $viewerCountry;
                if ($filterCountry === null || $filterCountry === '') {
                    $filterCountry = 'Pakistan';
                }
            }
            $rooms = $this->fetchAllRooms($filterCountry, $viewerUserId ?? 0);
            
            $response = [
                'event' => 'rooms:list',
                'data' => [
                    'rooms' => $rooms,
                    'total_rooms' => count($rooms),
                    'filtered_by_country' => $filterCountry,
                    'timestamp' => date('Y-m-d H:i:s')
                ]
            ];
            
            $conn->send(json_encode($response));
            echo "📤 Sent room list to connection\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Error fetching rooms: ' . $e->getMessage());
        }
    }

    /**
     * Fetch rooms from database (optional country filter for Sukoon).
     */
    private function fetchAllRooms(?string $countryFilter = null, int $viewerUserId = 0) {
        // Listing must not mass-vacate seats — dedupe is SQL-only (room_sql_one_per_host_join).
        $activeWhere = room_list_active_where_sql('r');
        $hostJoin = room_list_host_join_sql('r', 'u');
        $oneJoin = room_sql_one_per_host_join('r');
        $baseQuery = "
            SELECT
                r.id, r.room_code, r.room_name, r.room_status,
                r.host_user_id, r.creator_id, r.is_pin, r.created_at, r.updated_at,
                u.name as host_name,
                u.email as host_email,
                u.country as country,
                u.unique_user_id as host_unique_id,
                COALESCE(NULLIF(CAST(u.unique_user_id AS CHAR), ''), CAST(u.id AS CHAR)) as creator_unique_id,
                COALESCE(u.is_verified, 0) as is_verified,
                COALESCE(rp.participant_count, 0) as participant_count,
                COALESCE(ub.active_bans, 0) as active_bans
            FROM rooms r
            {$hostJoin}
            {$oneJoin}
            LEFT JOIN (
                SELECT room_id, COUNT(DISTINCT user_id) as participant_count
                FROM room_participants
                WHERE joined_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                   OR EXISTS (
                       SELECT 1 FROM room_seats rs 
                       WHERE rs.room_id = room_participants.room_id 
                         AND (rs.user_id = room_participants.user_id) 
                         AND COALESCE(rs.is_occupied, 0) <> 0
                   )
                GROUP BY room_id
            ) rp ON rp.room_id = r.id
            LEFT JOIN (
                SELECT room_id, COUNT(*) as active_bans
                FROM user_bans
                WHERE banned_until > NOW()
                GROUP BY room_id
            ) ub ON ub.room_id = r.id
            WHERE {$activeWhere}
        ";

        if (!empty($countryFilter)) {
            $cf = room_country_list_filter_sql($viewerUserId, (string) $countryFilter);
            $query = $baseQuery . $cf['sql'] . ' ORDER BY COALESCE(r.is_pin, 0) DESC, participant_count DESC, r.created_at DESC LIMIT 100';
            $stmt = $this->db->prepare($query);
            room_bind_country_list_filter($stmt, $cf['types'], $countryFilter, $viewerUserId, $cf['aliases']);
            $stmt->execute();
            $result = $stmt->get_result();
            $stmt->close();
        } else {
            $query = $baseQuery . " ORDER BY COALESCE(r.is_pin, 0) DESC, participant_count DESC, r.created_at DESC LIMIT 100";
            $result = $this->db->query($query);
        }

        if (!$result) {
            throw new Exception("Database query failed: " . $this->db->error);
        }

        $rooms = [];
        while ($row = $result->fetch_assoc()) {
            $rooms[] = room_attach_host_key($row);
        }

        $rooms = room_sort_pinned_first(room_dedupe_list_by_room_id(room_dedupe_list_by_creator($rooms)));
        if (function_exists('rwl_attach_list_fields')) {
            return rwl_attach_list_fields($this->db, $rooms);
        }
        return $rooms;
    }

    /**
     * Get room by ID
     */
    private function getRoomById($roomId) {
        $query = "
            SELECT
                r.id, r.room_code, r.room_name, r.room_status,
                r.host_user_id, r.is_pin, r.created_at, r.updated_at,
                u.name as host_name,
                u.email as host_email,
                u.country as country,
                u.unique_user_id as host_unique_id,
                COALESCE(NULLIF(CAST(u.unique_user_id AS CHAR), ''), CAST(u.id AS CHAR)) as creator_unique_id,
                COALESCE(u.is_verified, 0) as is_verified,
                COALESCE(rp.participant_count, 0) as participant_count,
                COALESCE(ub.active_bans, 0) as active_bans
            FROM rooms r
            LEFT JOIN users u ON u.id = COALESCE(NULLIF(r.host_user_id, 0), r.creator_id)
            LEFT JOIN (
                SELECT room_id, COUNT(DISTINCT user_id) as participant_count
                FROM room_participants
                WHERE joined_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                   OR EXISTS (
                       SELECT 1 FROM room_seats rs 
                       WHERE rs.room_id = room_participants.room_id 
                         AND (rs.user_id = room_participants.user_id) 
                         AND COALESCE(rs.is_occupied, 0) <> 0
                   )
                GROUP BY room_id
            ) rp ON rp.room_id = r.id
            LEFT JOIN (
                SELECT room_id, COUNT(*) as active_bans
                FROM user_bans
                WHERE banned_until > NOW()
                GROUP BY room_id
            ) ub ON ub.room_id = r.id
            WHERE r.id = ?
        ";

        $stmt = $this->db->prepare($query);
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            $row = room_attach_host_key($row);
            if (function_exists('rwl_attach_list_fields')) {
                $rooms = rwl_attach_list_fields($this->db, [$row]);
                return $rooms[0] ?? $row;
            }
            return $row;
        }

        return null;
    }

    /**
     * Internal HTTP-less push from PHP (lucky bag, global_message, etc.)
     */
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

        require_once __DIR__ . '/anti_ban_helper.php';
        $rejection = antiBanSocketRejection($this->db, $event, $payload);
        if ($rejection !== null) {
            $conn->send(json_encode($rejection));
            return;
        }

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
                    if (!$connMeta) {
                        continue;
                    }
                    if ((int) ($connMeta['user_id'] ?? 0) !== $targetUid) {
                        continue;
                    }
                    $keepDev = trim((string) ($payload['keep_device_id'] ?? ''));
                    $connDev = trim((string) ($connMeta['device_id'] ?? ''));
                    $db = ($this->db instanceof mysqli) ? $this->db : null;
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
                echo "🚪 Force logout user={$targetUid} kicked={$kicked} rooms connections\n";
                $conn->send(json_encode([
                    'status' => 'success',
                    'event' => 'push_ack',
                    'data' => ['kicked_connections' => $kicked, 'user_id' => $targetUid],
                ]));
                return;
            }
        }

        $message = [
            'event' => $event,
            'data' => $payload,
        ];
        // Profile in-room pill — Flutter matches action / aliases at top level
        if (in_array($event, ['user_presence', 'user_current_room', 'profile_user_room'], true)) {
            $message['action'] = $event;
            foreach ($payload as $k => $v) {
                if (!array_key_exists($k, $message)) {
                    $message[$k] = $v;
                }
            }
        }
        if ($event === 'room:updated') {
            $roomId = (int) ($payload['room_id'] ?? 0);
            $count = array_key_exists('participant_count', $payload)
                ? (int) $payload['participant_count']
                : -1;
            $room = $roomId > 0 ? $this->getRoomById($roomId) : null;
            if (is_array($room)) {
                if ($count >= 0) {
                    $room['participant_count'] = $count;
                } else {
                    $count = (int) ($room['participant_count'] ?? 0);
                }
                $payload['room'] = $room;
            }
            $payload['room_id'] = $roomId;
            $payload['participant_count'] = max(0, $count);
            $message['data'] = $payload;
            $message['room_id'] = $roomId;
            $message['participant_count'] = max(0, $count);

            if ($count === 0 && is_file(__DIR__ . '/room_active_game_helper.php')) {
                require_once __DIR__ . '/room_active_game_helper.php';
                try {
                    rag_game_ended($this->db, $roomId);
                } catch (Throwable $e) {
                    echo '❌ rag_game_ended on empty room: ' . $e->getMessage() . "\n";
                }
            } elseif ($count > 0 && is_file(__DIR__ . '/room_active_game_helper.php')) {
                require_once __DIR__ . '/room_active_game_helper.php';
                try {
                    rag_game_updated($this->db, $roomId);
                } catch (Throwable $e) {
                }
            }
        }

        if (in_array($event, ['game:started', 'game:updated', 'game:ended'], true)) {
            $message['action'] = $event;
            foreach ($payload as $k => $v) {
                if (!array_key_exists($k, $message)) {
                    $message[$k] = $v;
                }
            }
        }

        $roomCountry = null;
        $isGlobalFlying = in_array($event, [
            'global_flying_message',
            'global_message',
            'flying_screen_message',
            'global_message_sent',
            'flying_message'
        ], true);

        if ($isGlobalFlying) {
            $country = (string) ($payload['country'] ?? ($data['country'] ?? ''));
            $countryCode = (string) ($payload['country_code'] ?? ($data['country_code'] ?? ''));
            $roomCountry = $country !== '' ? $country : $countryCode;
            if ($country !== '') {
                $message['country'] = $country;
                $payload['country'] = $country;
            }
            if ($countryCode !== '') {
                $message['country_code'] = $countryCode;
                $payload['country_code'] = $countryCode;
            }
            $message['action'] = $event;
            $message['data'] = $payload;
        } elseif ($event === 'room:updated' && isset($room) && is_array($room)) {
            $roomCountry = $room['country'] ?? null;
        } elseif (in_array($event, ['game:started', 'game:updated', 'game:ended'], true)) {
            $roomCountry = $payload['country'] ?? null;
        }
        $targetUserIds = $this->extractPushTargetUserIds($data, $payload);
        $this->broadcastToAll($message, $roomCountry, $targetUserIds);

        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'push_ack',
            'data' => [
                'broadcasted' => true,
                'event' => $event,
                'target_user_ids' => $targetUserIds,
            ],
        ]));
    }

    /**
     * Handle send_global_message action from client on rooms socket.
     */
    private function handleSendGlobalMessage(ConnectionInterface $conn, array $data): void
    {
        $connId = $this->getConnectionId($conn);
        $userId = (int) ($data['user_id'] ?? ($this->userConnections[$connId]['user_id'] ?? 0));
        $message = trim((string) ($data['message'] ?? ''));

        if ($userId <= 0 || $message === '') {
            $this->sendError($conn, 'Missing user_id or message');
            return;
        }

        if (stripos($message, 'lucky bag') !== false) {
            $message = str_ireplace('lucky bag', 'gift bag', $message);
        }

        require_once __DIR__ . '/room_country_helper.php';
        $country = trim((string) ($data['country'] ?? ($data['sender_country'] ?? ($this->userConnections[$connId]['country'] ?? ''))));
        $countryCode = trim((string) ($data['country_code'] ?? ''));

        if ($country === '' && $countryCode === '' && $this->db instanceof mysqli) {
            $country = room_lookup_user_country($this->db, $userId) ?: '';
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
        if (($senderName === '' || $profileUrl === '') && $this->db instanceof mysqli) {
            $stmt = $this->db->prepare("SELECT username, name, profile_url FROM users WHERE id = ? LIMIT 1");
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
            'room_id' => !empty($data['room_id']) ? (int) $data['room_id'] : null,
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

        // Broadcast to all online users in the same country on rooms socket
        $this->broadcastToAll($flyingMessage, $country !== '' ? $country : $countryCode);

        // Also push to gifts (28085) and seats (28083) so users on those sockets get it
        require_once __DIR__ . '/websocket_push_helper.php';
        $extra = ['country' => $country, 'country_code' => $countryCode];
        ws_push_event(ws_port('gifts'), $event, $broadcastPayload, $extra, 1500000);
        ws_push_event(ws_port('seats'), $event, $broadcastPayload, $extra, 1500000);

        // ACK sender
        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'global_flying_message_sent',
            'action' => 'send_global_message',
            'data' => $broadcastPayload,
        ]));
    }

    private function handleBackpackEquipped(ConnectionInterface $conn, array $data, string $action): void
    {
        $connId = $this->getConnectionId($conn);
        $nested = is_array($data['data'] ?? null) ? $data['data'] : [];
        $payload = array_merge($data, $nested);
        $userId = (int) ($payload['user_id'] ?? $payload['userId'] ?? ($this->userConnections[$connId]['user_id'] ?? 0));
        $roomId = (int) ($payload['room_id'] ?? $payload['roomId'] ?? 0);

        require_once __DIR__ . '/websocket_push_helper.php';
        $eventName = $action;
        if (!empty($data['event'])) {
            $eventName = (string) $data['event'];
        }

        // Forward to seats daemon (28083) to fan out inside the room
        $targetRooms = [];
        if ($roomId > 0) {
            $targetRooms[$roomId] = $roomId;
        } elseif ($this->db instanceof mysqli && $userId > 0) {
            require_once __DIR__ . '/svip_equipment_helper.php';
            if (function_exists('svip_equipment_user_room_ids')) {
                foreach (svip_equipment_user_room_ids($this->db, $userId) as $rId) {
                    $targetRooms[$rId] = $rId;
                }
            }
        }

        foreach ($targetRooms as $rId) {
            $roomPayload = $payload;
            $roomPayload['room_id'] = $rId;
            $roomPayload['user_id'] = $userId;
            ws_push_seats($eventName, $roomPayload, $rId);
            if (!empty($roomPayload['play_mall_ride']) && is_array($roomPayload['entry_effect'] ?? null)) {
                ws_push_seats('room:entry_effect', [
                    'room_id' => $rId,
                    'user_id' => $userId,
                    'entry_effect' => $roomPayload['entry_effect'],
                    'timestamp' => date('Y-m-d H:i:s'),
                ], $rId);
            }
        }

        // Also broadcast on rooms socket for profile viewers
        $this->broadcastToAll([
            'event' => $eventName,
            'action' => $eventName,
            'data' => $payload,
        ]);

        $conn->send(json_encode([
            'status' => 'success',
            'event' => $eventName . '_ack',
            'data' => ['relayed' => true, 'user_id' => $userId, 'room_ids' => array_values($targetRooms)],
        ]));
    }

    /**
     * @param array $envelope push_event root
     * @param array $payload event data
     * @return list<int>
     */
    private function extractPushTargetUserIds(array $envelope, array $payload): array
    {
        $ids = [];
        // Prefer explicit delivery keys (PK invite to Home) over payload.target_user_id
        foreach (['deliver_to_user_ids', 'target_user_ids'] as $key) {
            $raw = $envelope[$key] ?? $payload[$key] ?? null;
            if (is_array($raw)) {
                foreach ($raw as $id) {
                    $id = (int) $id;
                    if ($id > 0) {
                        $ids[$id] = $id;
                    }
                }
            }
        }
        if ($ids !== []) {
            return array_values($ids);
        }
        foreach (['deliver_to_user_id', 'target_user_id'] as $key) {
            $id = (int) ($envelope[$key] ?? $payload[$key] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /**
     * Batch internal push — one handshake, many broadcasts (low latency).
     */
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
        foreach ($events as $ev) {
            if (!is_array($ev)) {
                continue;
            }
            $event = (string) ($ev['event'] ?? '');
            if ($event === '') {
                continue;
            }
            $payload = is_array($ev['data'] ?? null) ? $ev['data'] : [];

            require_once __DIR__ . '/anti_ban_helper.php';
            $rejection = antiBanSocketRejection($this->db, $event, $payload);
            if ($rejection !== null) {
                $conn->send(json_encode($rejection));
                return;
            }

            $targets = $this->extractPushTargetUserIds(array_merge($data, $ev), $payload);
            $this->broadcastToAll([
                'event' => $event,
                'data' => $payload,
            ], null, $targets);
            $count++;
        }

        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'push_ack',
            'data' => ['broadcasted' => true, 'count' => $count],
        ]));
    }

    /**
     * Optional: only receive user_presence for profiles being viewed.
     * { "action": "subscribe_user_presence", "user_id": 12345 }
     * Also accepts user_ids: [1,2,3]
     */
    private function handleSubscribeUserPresence(ConnectionInterface $conn, array $data, bool $subscribe): void
    {
        $connId = $this->getConnectionId($conn);
        if (!isset($this->presenceSubscriptions[$connId])) {
            $this->presenceSubscriptions[$connId] = [];
        }
        $ids = [];
        if (isset($data['user_ids']) && is_array($data['user_ids'])) {
            foreach ($data['user_ids'] as $id) {
                $ids[] = (int) $id;
            }
        }
        $one = (int) ($data['user_id'] ?? 0);
        if ($one > 0) {
            $ids[] = $one;
        }
        $ids = array_values(array_unique(array_filter($ids, static function ($v) {
            return (int) $v > 0;
        })));
        if ($ids === []) {
            $this->sendError($conn, 'user_id required');
            return;
        }
        foreach ($ids as $uid) {
            if ($subscribe) {
                $this->presenceSubscriptions[$connId][$uid] = true;
            } else {
                unset($this->presenceSubscriptions[$connId][$uid]);
            }
        }
        $conn->send(json_encode([
            'status' => 'success',
            'action' => $subscribe ? 'subscribe_user_presence' : 'unsubscribe_user_presence',
            'data' => [
                'user_ids' => array_keys($this->presenceSubscriptions[$connId] ?? []),
            ],
        ]));

        // On subscribe, push current presence snapshot(s)
        if ($subscribe && $this->db instanceof mysqli) {
            require_once __DIR__ . '/user_room_presence_helper.php';
            foreach ($ids as $uid) {
                $payload = user_room_presence_get($this->db, $uid);
                $msg = [
                    'event' => 'user_presence',
                    'action' => 'user_presence',
                    'data' => $payload,
                    'user_id' => (int) ($payload['user_id'] ?? $uid),
                    'is_in_room' => !empty($payload['is_in_room']),
                    'is_seated' => !empty($payload['is_seated']),
                    'current_room' => $payload['current_room'] ?? null,
                ];
                try {
                    $conn->send(json_encode($msg));
                } catch (Exception $e) {
                    // ignore
                }
            }
        }
    }

    /**
     * Broadcast message to connected clients (Sukoon: same country only).
     * Presence events: if a client has subscribed to specific user_ids, only those are delivered.
     * Clients with no subscription still receive all presence (global).
     * When $targetUserIds is non-empty, only those users receive the event (PK invite on Home, etc.).
     *
     * @param list<int> $targetUserIds
     */
    private function broadcastToAll($message, $roomCountry = null, array $targetUserIds = []) {
        $filterByCountry = room_app_requires_country_filter();
        $isPresence = false;
        $presenceUserId = 0;
        $targetLookup = [];
        foreach ($targetUserIds as $tid) {
            $tid = (int) $tid;
            if ($tid > 0) {
                $targetLookup[$tid] = true;
            }
        }
        if (is_array($message)) {
            $ev = (string) ($message['event'] ?? $message['action'] ?? '');
            $isPresence = in_array($ev, ['user_presence', 'user_current_room', 'profile_user_room'], true);
            if ($isPresence) {
                $presenceUserId = (int) ($message['user_id'] ?? $message['data']['user_id'] ?? 0);
            }
        }
        $isSvipEquipment = isset($ev) && in_array($ev, ['svip:equipped', 'svip_equipped'], true);
        $svipUserId = $isSvipEquipment
            ? (int) ($message['user_id'] ?? $message['data']['user_id'] ?? 0)
            : 0;
        foreach ($this->userConnections as $connId => $userInfo) {
            if (!isset($userInfo['connection'])) {
                continue;
            }
            $viewerUserId = (int) ($userInfo['user_id'] ?? 0);
            if ($targetLookup !== [] && ($viewerUserId <= 0 || empty($targetLookup[$viewerUserId]))) {
                continue;
            }
            $isGlobalFlying = is_array($message) && in_array((string) ($message['event'] ?? ($message['action'] ?? '')), ['global_flying_message', 'global_message', 'flying_screen_message', 'global_message_sent', 'flying_message'], true);
            if (($isGlobalFlying || $filterByCountry) && $roomCountry !== null && $roomCountry !== '') {
                $userCountry = $userInfo['country'] ?? null;
                if (($userCountry === null || $userCountry === '') && $viewerUserId > 0 && $this->db instanceof mysqli) {
                    $userCountry = room_lookup_user_country($this->db, $viewerUserId);
                    $this->userConnections[$connId]['country'] = $userCountry;
                }
                if ($userCountry === null || $userCountry === '' || !room_same_country($userCountry, $roomCountry)) {
                    continue;
                }
            }
            if ($isPresence && $presenceUserId > 0 && !empty($this->presenceSubscriptions[$connId])) {
                if (empty($this->presenceSubscriptions[$connId][$presenceUserId])) {
                    continue;
                }
            }
            if ($isSvipEquipment && $svipUserId > 0
                && $viewerUserId !== $svipUserId
                && !empty($this->presenceSubscriptions[$connId])
                && empty($this->presenceSubscriptions[$connId][$svipUserId])) {
                continue;
            }
            try {
                $userInfo['connection']->send(json_encode($message));
            } catch (Exception $e) {
                echo "❌ Error broadcasting to connection {$connId}: {$e->getMessage()}\n";
                unset($this->userConnections[$connId]);
                unset($this->presenceSubscriptions[$connId]);
            }
        }
    }

    /**
     * Generate unique room code
     */
    private function generateRoomCode() {
        return strtoupper(substr(md5(uniqid() . time()), 0, 8));
    }

    /**
     * Chat inbox list when client uses rooms WebSocket for get_chatrooms.
     */
    private function handleGetChatrooms(ConnectionInterface $conn, array $data): void
    {
        $userId = (int) ($data['user_id'] ?? 0);
        if ($userId <= 0) {
            $this->sendError($conn, 'user_id is required');
            return;
        }

        $this->checkDatabaseConnection();
        require_once __DIR__ . '/chat_realtime_helper.php';

        try {
            $result = chat_list_inbox_for_user($this->db, $userId);
            if (empty($result['ok'])) {
                $this->sendError($conn, (string) ($result['message'] ?? 'Failed to fetch chatrooms'));
                return;
            }
            $chatrooms = $result['chatrooms'] ?? [];
            $resolvedUserId = (int) ($result['user_id'] ?? $userId);
            $conn->send(json_encode(array_merge([
                'status' => 'success',
                'message' => 'Chatrooms retrieved successfully',
            ], [
                'event' => 'chatrooms:list',
                'data' => [
                    'user_id' => $resolvedUserId,
                    'total_chatrooms' => count($chatrooms),
                    'chatrooms' => $chatrooms,
                ],
            ])));
            echo "✅ Sent chatrooms list to user $resolvedUserId via rooms socket\n";
        } catch (Throwable $e) {
            $this->sendError($conn, 'Failed to fetch chatrooms: ' . $e->getMessage());
        }
    }

    /**
     * Proxy seat actions when client uses rooms WebSocket (:8084) for mic/seat events.
     */
    private function handleSeatAction(ConnectionInterface $conn, array $data, string $action): void
    {
        require_once __DIR__ . '/room_seat_switch_helper.php';

        $this->checkDatabaseConnection();
        require_once __DIR__ . '/account_ban_room_helper.php';
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        $seatNumber = (int) ($data['seat_number'] ?? $data['to_seat'] ?? 0);
        $reqStart = room_seat_request_started();

        if (in_array($action, ['occupy_seat', 'take_seat', 'switch_seat', 'switch', 'change_seat'], true)
            && function_exists('sukoon_live_ban_info')
            && sukoon_live_ban_info($this->db, $userId)) {
            $this->sendError($conn, 'Your account has been banned');
            return;
        }

        switch ($action) {
            case 'occupy_seat':
            case 'take_seat':
                if ($roomId <= 0 || $userId <= 0 || $seatNumber < 1) {
                    $this->sendError($conn, 'Missing room_id, user_id, or seat_number');
                    return;
                }
                $result = room_seat_occupy($this->db, $roomId, $userId, $seatNumber, $reqStart);
                if (empty($result['ok'])) {
                    $this->sendError($conn, $result['message'] ?? 'Seat occupy failed');
                    return;
                }
                $seatNum = (int) ($result['seat_number'] ?? $result['to_seat'] ?? $seatNumber);
                if (isset($result['from_seat']) && (int) $result['from_seat'] !== $seatNum) {
                    room_seat_notify_switch(
                        $roomId,
                        $userId,
                        (int) $result['from_seat'],
                        $seatNum,
                        room_seat_get_user_row($this->db, $userId) ?: []
                    );
                }
                room_seat_notify_seats_refresh($roomId);
                $this->sendSuccess($conn, isset($result['from_seat']) ? 'Seat switched successfully' : 'Seat occupied successfully', [
                    'room_id' => $roomId,
                    'user_id' => $userId,
                    'seat_number' => $seatNum,
                ]);
                return;

            case 'switch_seat':
            case 'switch':
            case 'change_seat':
                if ($roomId <= 0 || $userId <= 0 || $seatNumber < 1) {
                    $this->sendError($conn, 'Missing room_id, user_id, or seat_number');
                    return;
                }
                $result = room_seat_switch($this->db, $roomId, $userId, $seatNumber, null, $reqStart);
                if (empty($result['ok'])) {
                    $this->sendError($conn, $result['message'] ?? 'Seat switch failed');
                    return;
                }
                $fromSeat = (int) $result['from_seat'];
                $toSeat = (int) $result['to_seat'];
                $userRow = $result['user'] ?? room_seat_get_user_row($this->db, $userId) ?: [];
                room_seat_notify_switch($roomId, $userId, $fromSeat, $toSeat, $userRow);
                room_seat_notify_seats_refresh($roomId);
                $this->sendSuccess($conn, 'Seat switched successfully', [
                    'room_id' => $roomId,
                    'user_id' => $userId,
                    'from_seat' => $fromSeat,
                    'to_seat' => $toSeat,
                    'seat_number' => $toSeat,
                ]);
                return;

            case 'vacate_seat':
            case 'leave_seat':
            case 'leave_mic':
                if ($roomId <= 0 || $userId <= 0) {
                    $this->sendError($conn, 'Missing room_id or user_id');
                    return;
                }
                $result = room_seat_vacate_user($this->db, $roomId, $userId, $reqStart);
                if (empty($result['ok'])) {
                    $this->sendError($conn, $result['message'] ?? 'User is not seated in this room');
                    return;
                }
                $vacatedSeat = (int) ($result['seat_number'] ?? 0);
                if ($vacatedSeat > 0) {
                    room_seat_notify_vacated($roomId, $userId, $vacatedSeat, 'leave_seat');
                }
                room_seat_notify_seats_refresh($roomId);
                $this->sendSuccess($conn, 'Seat vacated successfully', [
                    'room_id' => $roomId,
                    'user_id' => $userId,
                    'seat_number' => $vacatedSeat,
                ]);
                return;

            case 'get_seats':
                if ($roomId <= 0) {
                    $this->sendError($conn, 'Missing room_id');
                    return;
                }
                $payload = room_seat_fetch_room_payload($this->db, $roomId);
                $this->sendSuccess($conn, 'Seats data retrieved successfully', array_merge(['room_id' => $roomId], $payload));
                return;
        }
    }

    /**
     * Send success response
     */
    private function sendSuccess(ConnectionInterface $conn, $message, $data = []) {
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
    private function sendError(ConnectionInterface $conn, $message) {
        $response = [
            'status' => 'error',
            'message' => $message
        ];
        $conn->send(json_encode($response));
    }
}

// 🚀 Start server
echo "🚀 Starting Rooms WebSocket Server...\n";

require_once __DIR__ . '/websocket_keepalive_helper.php';
require_once __DIR__ . '/backend_gate.php';

$port = (int) (getenv('ROOMS_WS_PORT') ?: 8084);
$roomsWs = new RoomsWebSocket();
$roomsGate = new BackendGateWs($roomsWs);

$server = IoServer::factory(
    new HttpServer(
        new WsServer($roomsGate)
    ),
    $port
);

backend_gate_arm($server, $roomsGate);
ws_register_keepalive($server, $roomsWs, 20.0);

echo "✅ Rooms WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "💓 Keepalive ping: every 45s\n";

$server->run();
?>
