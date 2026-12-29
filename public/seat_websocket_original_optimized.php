<?php
/**
 * SEAT MANAGEMENT WEBSOCKET SERVER - WITH BROADCAST TO ALL USERS
 * Real-time seat management with proper message broadcasting
 */

require_once 'vendor/autoload.php';
require_once __DIR__ . '/fcm_config.php';
require_once __DIR__ . '/fcm_send_helper.php';
require_once __DIR__ . '/lucky_bag_room_trait.php';
require_once __DIR__ . '/user_verification_helper.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/room_effects_helpers.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/websocket_push_helper.php';
require_once __DIR__ . '/account_ban_room_helper.php';
require_once __DIR__ . '/room_moderation_helpers.php';
require_once __DIR__ . '/room_music_session_helper.php';
require_once __DIR__ . '/mic_invite_helpers.php';
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class SeatWebSocket implements MessageComponentInterface
{
    use LuckyBagRoomTrait;

    protected $clients;
    protected $roomSeats;
    protected $userConnections;
    /** @var array<int, array<string, true>> room_id => [connId => true] */
    protected $connectionsByRoom = [];
    protected $db; // Database connection
    protected $userInfoCache; // Cache for user info to avoid repeated DB queries
    protected $lastDbPing = 0;
    protected $roomMicMaxCache = [];
    /** Avoid stale mic_count after host switch via HTTP API. */
    protected $roomMicMaxCacheAt = [];
    protected $roomMicMaxCacheTtl = 12;
    protected $seatHydrateAt = [];
    /** @var array<int, int> room_id => unix time of last seat DB mutation */
    protected $seatMutationAt = [];
    protected $kickoutCache = [];
    protected $accountBanCache = [];
    /** @var array<string, true> roomId:userId after owner/admin force_remove — next auto occupy_seat rejected */
    protected $forceMicBlock = [];
    /** @var array<string, int> roomId:userId => unix time of last admin force_remove */
    protected $forceMicRecentAt = [];
    /** @var array<string, int> roomId:userId => unix time when offline may be broadcast */
    protected $pendingOffline = [];
    /**
     * App reconnect spam: vacate_seat then occupy_seat on the same socket.
     * Delay the vacate; occupy/join cancels it so the seat never flickers.
     * @var array<string, array{room_id:int,user_id:int,seat_number:int,reason:string,due:float}>
     */
    protected $pendingSpamVacate = [];
    protected $spamVacateDelaySeconds = 2.0;
    /**
     * Soft socket drop: keep mic seat. Only vacate after this many seconds with NO
     * active seat WS (ping / join_room keepalive cancel the timer).
     * Must stay well above app keepalive (~25s) so brief reconnect does not flicker.
     */
    protected $offlineGraceSeconds = 180;
    /**
     * Slow-net: keep audience in get_room_users during soft-disconnect grace.
     * Key roomId:userId => occupant row + until (unix). Cleared on reconnect / leave / grace end.
     * @var array<string, array{room_id:int,user_id:int,username:string,name:string,profile_url:string,until:int}>
     */
    protected $softOfflineOccupants = [];
    /** @var int last unix time ghost-seat sweep ran */
    protected $lastGhostSeatSweepAt = 0;
    /** @var array<string, int> roomId:userId => first time we saw them seated with no WS */
    protected $seatOfflineSince = [];
    protected $seatUserIdCandidatesCache = [];
    /** @var array<int, int> display/host unique room number => rooms.id */
    protected $roomIdAliasCache = [];
    protected $appBaseUrl = null;
    /** @var array<string, float> room:uid:from:to => last switch fan-out (dedupe WS+HTTP) */
    protected $recentSwitchBroadcastAt = [];
    /** @var array<int, true> rooms waiting for coalesced seats:update */
    protected $pendingSeatBroadcastRooms = [];
    /** @var array<int, float> room_id => last seats:update broadcast time */
    protected $lastSeatBroadcastAt = [];
    /** @var array<int, string> room_id => last occupancy fingerprint (skip no-op rebuilds) */
    protected $lastSeatOccupancyFp = [];
    /** @var array<int, array<string, mixed>> room_id => active DJ music session (in-memory v1) */
    protected $musicSessions = [];
    /** @var mixed React event loop — defer heavy compat actions so occupy/voice stay first */
    protected $loop = null;

    public function setLoop($loop): void
    {
        $this->loop = $loop;
    }

    public function __construct()
    {
        $this->clients = new \SplObjectStorage;
        $this->roomSeats = [];
        $this->userConnections = [];
        $this->connectionsByRoom = [];
        $this->userInfoCache = []; // Initialize user info cache

        // Initialize database connection
        $this->initializeDatabase();

        echo "🎯 Seat WebSocket Server Started\n";
        echo "📡 Listening on port 8083\n";
        echo "🗄️ Database connected\n";
    }

    /**
     * Initialize database connection
     */
    private function initializeDatabase()
    {
        try {
            if (!defined('SKIP_SESSION')) {
                define('SKIP_SESSION', true);
            }
            include __DIR__ . '/websocket_config.php';
            $this->db = $conn;

            if (!$this->db || $this->db->connect_error) {
                echo "❌ Database connection failed: " . ($this->db->connect_error ?? 'unknown') . "\n";
                $this->db = null;
                return false;
            }

            // Set connection parameters to prevent timeout
            $this->db->query("SET SESSION wait_timeout=28800"); // 8 hours
            $this->db->query("SET SESSION interactive_timeout=28800");
            $this->db->query("SET SESSION net_read_timeout=30");
            $this->db->query("SET SESSION net_write_timeout=30");

            echo "✅ Database connection established\n";
            require_once __DIR__ . '/room_mic_seat_helpers.php';
            if (function_exists('room_mic_ensure_schema')) {
                room_mic_ensure_schema($this->db);
            }
            return true;
        } catch (Throwable $e) {
            echo "❌ Exception in initializeDatabase: " . $e->getMessage() . "\n";
            $this->db = null;
            return false;
        }
    }
    /**
     * ✅ NEW FUNCTION: Check seat time and reward 1000 coins if > 2 hours
     */

    /**
     * ✅ NEW FUNCTION: Check if DB is alive, if not, reconnect
     */
    private function checkDatabaseConnection()
    {
        try {
            $now = time();
            if ($this->db && ($now - $this->lastDbPing) < 30) {
                return;
            }

            // If connection is missing
            if (!$this->db) {
                echo "⚠️ Database connection missing. Reconnecting...\n";
                $this->initializeDatabase();
                $this->lastDbPing = $now;
                return;
            }

            // Try to ping the connection (throttled — not on every WS message)
            if (!$this->db->ping()) {
                echo "⚠️ Database connection lost. Reconnecting...\n";
                $this->initializeDatabase();
            }
            $this->lastDbPing = $now;
        } catch (Exception $e) {
            echo "❌ Database connection check failed: " . $e->getMessage() . "\n";
            echo "Attempting to reconnect...\n";
            try {
                $this->initializeDatabase();
            } catch (Exception $reconnectError) {
                echo "❌ Failed to reconnect to database: " . $reconnectError->getMessage() . "\n";
            }
        }
    }

    private function checkAndRewardSeatTime($userId, $startTimeString)
    {
        if (empty($startTimeString) || (int) $userId <= 0) {
            return;
        }
        try {
            require_once __DIR__ . '/daily_seat_activity_helper.php';
            daily_seat_flush_session($this->db, (int) $userId, $startTimeString);
        } catch (Throwable $e) {
            echo "❌ Reward Error: " . $e->getMessage() . "\n";
        }
    }

    public function tickDailySeatTime(): void
    {
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return;
        }
        try {
            require_once __DIR__ . '/daily_seat_activity_helper.php';
            daily_seat_flush_occupied($this->db);
        } catch (Throwable $e) {
            echo "❌ Seat time flush: " . $e->getMessage() . "\n";
        }
    }
    private function getAppBaseUrl(): string
    {
        if ($this->appBaseUrl !== null) {
            return $this->appBaseUrl;
        }
        $base = getenv('APP_BASE_URL') ?: 'https://swanstarvoice.online/';
        if (substr($base, -1) !== '/') {
            $base .= '/';
        }
        $this->appBaseUrl = $base;
        return $this->appBaseUrl;
    }

    private function absoluteAssetUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        if (preg_match('/^https?:\/\//i', $path)) {
            return $path;
        }
        return $this->getAppBaseUrl() . ltrim($path, '/');
    }

    /**
     * Get real user data from database
     */
    private function getUserInfo($userId)
    {
        // Check cache first
        if (isset($this->userInfoCache[$userId])) {
            return $this->userInfoCache[$userId];
        }

        try {
            // Ensure database connection is alive
            if (!$this->db) {
                $this->checkDatabaseConnection();
            }

            if (!$this->db) {
                // Return guest info if DB unavailable
                $guestInfo = [
                    'id' => $userId,
                    'username' => "Guest",
                    'name' => "Guest",
                    'profile_url' => null,
                    'email' => null,
                    'country' => null
                ];
                $this->userInfoCache[$userId] = $guestInfo;
                return $guestInfo;
            }

            // country optional for seat flags — do not SELECT if schema lacks it (Pathan WS get_room_users).
            $query = "SELECT id, unique_user_id, username, name, profile_url, email, COALESCE(is_verified, 0) AS is_verified
                      FROM users 
                      WHERE id = ? OR unique_user_id = ? 
                      LIMIT 1";

            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                return null;
            }

            $lookup = (string) $userId;
            $stmt->bind_param("ss", $lookup, $lookup);

            if (!$stmt->execute()) {
                $stmt->close();
                return null;
            }

            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();
                $stmt->close();

                $userInfo = [
                    'id' => (int) $user['id'],
                    'unique_user_id' => (string) ($user['unique_user_id'] ?? ''),
                    'username' => $user['username'] ?? $user['name'] ?? "User",
                    'name' => $user['name'] ?? $user['username'] ?? "User",
                    'profile_url' => $this->absoluteAssetUrl($user['profile_url'] ?? null),
                    'email' => $user['email'] ?? null,
                    'country' => null,
                    'is_verified' => user_verification_normalize($user['is_verified'] ?? 0),
                ];
                unique_id_attach_display_fields($userInfo, $this->db);

                // Cache the result
                $this->userInfoCache[$userId] = $userInfo;
                $internalId = (int) $user['id'];
                $this->userInfoCache[$internalId] = $userInfo;
                $uniqueKey = (string) ($userInfo['unique_user_id'] ?? '');
                if ($uniqueKey !== '' && ctype_digit($uniqueKey)) {
                    $this->userInfoCache[(int) $uniqueKey] = $userInfo;
                }
                return $userInfo;
            } else {
                $stmt->close();

                // Fallback - still better than "User 100252"
                $guestInfo = [
                    'id' => $userId,
                    'username' => "Guest",
                    'name' => "Guest",
                    'profile_url' => null,
                    'email' => null,
                    'country' => null
                ];

                // Cache guest info too
                $this->userInfoCache[$userId] = $guestInfo;
                return $guestInfo;
            }
        } catch (Exception $e) {
            // Return guest info on exception
            $guestInfo = [
                'id' => $userId,
                'username' => "Guest",
                'name' => "Guest",
                'profile_url' => null,
                'email' => null,
                'country' => null
            ];
            $this->userInfoCache[$userId] = $guestInfo;
            return $guestInfo;
        }
    }

    /**
     * Batch-load user rows for seat hydration (avoids N+1 queries).
     *
     * @return array<int, array>
     */
    private function getUserInfoBatch(array $userIds): array
    {
        $map = [];
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (empty($userIds)) {
            return $map;
        }

        $missing = [];
        foreach ($userIds as $uid) {
            if (isset($this->userInfoCache[$uid])) {
                $map[$uid] = $this->userInfoCache[$uid];
            } else {
                $missing[] = $uid;
            }
        }

        if (empty($missing)) {
            return $map;
        }

        if (!$this->db) {
            $this->checkDatabaseConnection();
        }
        if (!$this->db) {
            return $map;
        }

        try {
            $placeholders = implode(',', array_fill(0, count($missing), '?'));
            $sql = "SELECT id, unique_user_id, username, name, profile_url, email, COALESCE(is_verified, 0) AS is_verified
                    FROM users
                    WHERE id IN ($placeholders) OR unique_user_id IN ($placeholders)";
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                return $map;
            }

            $types = str_repeat('s', count($missing) * 2);
            $bindIds = array_merge($missing, $missing);
            $stmt->bind_param($types, ...$bindIds);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $userInfo = [
                    'id' => (int) $row['id'],
                    'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
                    'username' => $row['username'] ?? $row['name'] ?? 'User',
                    'name' => $row['name'] ?? $row['username'] ?? 'User',
                    'profile_url' => $row['profile_url'] ?? null,
                    'email' => $row['email'] ?? null,
                    'country' => null,
                    'is_verified' => user_verification_normalize($row['is_verified'] ?? 0),
                ];
                unique_id_attach_display_fields($userInfo, $this->db);
                $internalId = (int) $row['id'];
                $this->userInfoCache[$internalId] = $userInfo;
                $map[$internalId] = $userInfo;
                $uniqueKey = (string) ($userInfo['unique_user_id'] ?? '');
                if ($uniqueKey !== '' && ctype_digit($uniqueKey) && (int) $uniqueKey !== $internalId) {
                    $this->userInfoCache[(int) $uniqueKey] = $userInfo;
                    $map[(int) $uniqueKey] = $userInfo;
                }
            }
            $stmt->close();
        } catch (Exception $e) {
            echo '⚠️ getUserInfoBatch failed: ' . $e->getMessage() . "\n";
        }

        return $map;
    }

    /**
     * Match seat occupant against app user_id (internal id or unique_user_id).
     */
    private function seatUserMatches($seatUserId, $requestUserId): bool
    {
        if ($seatUserId === null || $requestUserId === null) {
            return false;
        }
        if ((int) $seatUserId === (int) $requestUserId) {
            return true;
        }

        $candidates = $this->getSeatUserIdCandidates((int) $requestUserId);
        if (in_array((int) $seatUserId, $candidates, true)) {
            return true;
        }
        $seatCandidates = $this->getSeatUserIdCandidates((int) $seatUserId);
        return in_array((int) $requestUserId, $seatCandidates, true);
    }

    private function getSeatUserIdCandidates(int $userRef): array
    {
        if (!isset($this->seatUserIdCandidatesCache[$userRef])) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
            $this->seatUserIdCandidatesCache[$userRef] = room_seat_user_id_candidates($this->db, $userRef);
        }
        return $this->seatUserIdCandidatesCache[$userRef];
    }

    // public function onOpen(ConnectionInterface $conn) {
    //     $this->clients->attach($conn);
    //     $connId = $this->getConnectionId($conn);

    //     echo "🔗 New connection: {$connId}\n";
    // }
    public function onOpen(ConnectionInterface $conn)
    {
        try {
            $this->clients->attach($conn);
            $connId = $this->getConnectionId($conn);

            // ✅ STEP 1: EXTRACT URL PARAMETERS
            $queryParams = [];
            try {
                if ($conn->httpRequest) {
                    $queryString = $conn->httpRequest->getUri()->getQuery();
                    parse_str($queryString, $queryParams);
                }
            } catch (Exception $e) {
                echo "⚠️ Error parsing query params: " . $e->getMessage() . "\n";
            }

            $roomId = isset($queryParams['room_id']) ? (int) $queryParams['room_id'] : null;
            $userId = isset($queryParams['user_id']) ? (int) $queryParams['user_id'] : null;
            if ($roomId) {
                $roomId = $this->resolveIncomingRoomId($roomId);
            }
            if ($userId) {
                $this->checkDatabaseConnection();
                if ($this->db && function_exists('unique_id_resolve_user_id')) {
                    $userId = unique_id_resolve_user_id($this->db, $userId);
                }
            }
            $isInternal = isset($queryParams['internal']) && (string) $queryParams['internal'] === '1';
            $username = $queryParams['username'] ?? null;
            $profileUrl = $queryParams['profile_url'] ?? null;

            echo "🎯 URL Params - Room: $roomId, User: $userId\n";

            if ($isInternal) {
                $this->rememberUserConnection($connId, [
                    'room_id' => $roomId,
                    'user_id' => 0,
                    'username' => 'internal',
                    'name' => 'internal',
                    'profile_url' => null,
                    'internal' => true,
                    'connection' => $conn,
                ]);
                return;
            }

            // ✅ STEP 2: REGISTER USER IMMEDIATELY IF PARAMETERS PROVIDED
            if ($roomId && $userId) {
                try {
                    if ($this->rejectIfAccountBanned($conn, $userId, $roomId)) {
                        return;
                    }
                    // Register connection immediately — seats before user DB lookup
                    $this->rememberUserConnection($connId, [
                        'room_id' => $roomId,
                        'user_id' => $userId,
                        'username' => $username ?? 'User',
                        'name' => $username ?? 'User',
                        'profile_url' => $this->absoluteAssetUrl($profileUrl),
                        'connection' => $conn,
                        'last_activity' => time(),
                    ]);

                    $this->cancelPendingOffline((int) $roomId, (int) $userId);
                    $this->cancelPendingSpamVacate((int) $roomId, (int) $userId);
                    if (function_exists('room_seat_mark_reconnect_burst')) {
                        room_seat_mark_reconnect_burst((int) $userId, (int) $roomId, 25);
                    }

                    if ($profileUrl) {
                        $this->userInfoCache[$userId] = [
                            'id' => $userId,
                            'username' => $username ?? 'User',
                            'name' => $username ?? 'User',
                            'profile_url' => $this->absoluteAssetUrl($profileUrl),
                            'email' => null,
                            'country' => null,
                        ];
                    }

                    // First seats:update from memory so the room Connecting banner drops fast.
                    $this->sendJoinSeatsNow($conn, $roomId);
                    $this->markSeatOccupancySent((int) $roomId);
                    $this->sendRoomChatMuteSnapshot($conn, $roomId);
                    $this->sendRoomMusicSessionSnapshot($conn, $roomId);

                    $userInfo = $this->getUserInfo($userId);

                    if ($userInfo && isset($userInfo['id'])) {
                        $this->userConnections[$connId]['username'] = $userInfo['username'] ?? 'Guest';
                        $this->userConnections[$connId]['name'] = $userInfo['name'] ?? 'Guest';
                        $this->userConnections[$connId]['profile_url'] = $userInfo['profile_url'] ?? null;

                        $offlineKey = $this->offlinePresenceKey((int) $roomId, (int) $userId);
                        $wasAlreadyInRoom = $this->userHasActiveConnection((int) $roomId, (int) $userId, $connId)
                            || isset($this->softOfflineOccupants[$offlineKey])
                            || isset($this->seatOfflineSince[$offlineKey]);

                        try {
                            $this->addUserToRoomParticipants($roomId, $userId);
                        } catch (Exception $e) {
                            echo "⚠️ Error adding to room_participants: " . $e->getMessage() . "\n";
                        }

                        $username = $userInfo['username'] ?? 'Guest';

                        // ✅ STEP 3: BROADCAST "joined the room" message (skip on reconnect / HTTP-first join)
                        try {
                            if ($wasAlreadyInRoom) {
                                $this->sendRoomUsersSnapshot($conn, $roomId);
                            } else {
                                $joinData = [
                                    'room_id' => $roomId,
                                    'user_id' => $userId,
                                    'username' => $userInfo['username'] ?? 'Guest',
                                    'user_name' => $userInfo['name'] ?? 'Guest',
                                    'profile_url' => $userInfo['profile_url'] ?? null,
                                    'timestamp' => date('Y-m-d H:i:s'),
                                    'message' => ($userInfo['username'] ?? 'Guest') . ' joined the room'
                                ];
                                $joinData = array_merge($joinData, $this->contractUserIds($userId));
                                if ($this->db instanceof mysqli) {
                                    $joinData = room_effects_attach_to_payload($joinData, $this->db, (int) $roomId);
                                    if (function_exists('attachRoomChatMuteToPayload')) {
                                        $joinData = attachRoomChatMuteToPayload($joinData, $this->db, (int) $roomId);
                                    }
                                }
                                $this->broadcastToRoom($roomId, [
                                    'event' => 'user:joined',
                                    'data' => $joinData
                                ]);
                                $this->publishHotParticipantCount($roomId);
                                $this->sendRoomUsersSnapshot($conn, $roomId);
                            }
                        } catch (Exception $e) {
                            echo "⚠️ Error broadcasting join message: " . $e->getMessage() . "\n";
                        }

                    } else {
                        $this->rememberUserConnection($connId, [
                            'room_id' => $roomId,
                            'user_id' => $userId,
                            'username' => 'Guest',
                            'name' => 'Guest',
                            'profile_url' => null,
                            'connection' => $conn
                        ]);

                        if (!isset($this->roomSeats[$roomId])) {
                            $this->initializeRoomSeats($roomId);
                        }

                        try {
                            $this->sendFreshSeatUpdate($conn, $roomId, true);
                            $this->publishHotParticipantCount($roomId);
                            $this->sendRoomUsersSnapshot($conn, $roomId);
                        } catch (Exception $e) {
                            echo "⚠️ Error sending seat update: " . $e->getMessage() . "\n";
                        }
                    }
                } catch (Exception $e) {
                    echo "❌ Error registering user: " . $e->getMessage() . "\n";
                }
            } else {
                echo "⚠️ Connection without room_id/user_id - user will need to send join_room action\n";
            }
        } catch (Exception $e) {
            echo "❌ CRITICAL ERROR in onOpen: " . $e->getMessage() . "\n";
            echo "Stack trace: " . $e->getTraceAsString() . "\n";
            // Don't close connection, let it continue
        }
    }
    public function onMessage(ConnectionInterface $from, $msg)
    {
        try {
            $data = json_decode($msg, true);

            if (!$data || !is_array($data)) {
                $this->sendError($from, 'Invalid message format');
                return;
            }

            $action = $this->resolveIncomingAction($data);
            if ($action === '') {
                $this->sendError($from, 'Invalid message format');
                return;
            }

            // Fast path: ping/heartbeat must not wait on DB (mobile keepalive every ~25s).
            if (in_array($action, ['ping', 'heartbeat', 'keepalive', 'background_keepalive'], true)) {
                $this->handleClientPing($from, $data);
                return;
            }

            $this->touchConnectionActivity($from);

            $this->checkDatabaseConnection();

            $roomId = $data['room_id'] ?? ($data['data']['room_id'] ?? null);
            $userId = $data['user_id'] ?? ($data['data']['user_id'] ?? null);
            if ($roomId) {
                $roomId = $this->resolveIncomingRoomId((int) $roomId);
                $data['room_id'] = $roomId;
                if (isset($data['data']) && is_array($data['data'])) {
                    $data['data']['room_id'] = $roomId;
                }
            }

            if (!in_array($action, ['get_seats', 'ping'], true)) {
                echo "📨 Action: $action, Room: $roomId, User: $userId\n";
            }

            switch ($action) {
                case 'join_room':
                    $this->handleJoinRoom($from, $data);
                    break;

                case 'occupy_seat':
                case 'take_seat':
                    $this->handleOccupySeat($from, $data);
                    break;

                case 'vacate_seat':
                case 'leave_seat':
                case 'leave_mic':
                    $this->handleVacateSeat($from, $data, $action);
                    break;

                case 'switch_seat':
                case 'switch':
                case 'change_seat':
                    $this->handleSwitchSeat($from, $data);
                    break;

                case 'leave_room':
                    $this->handleLeaveRoom($from, $data);
                    break;

                case 'get_room_users':
                case 'room:users':
                case 'room_users':
                case 'room:participants':
                    $this->handleGetRoomUsers($from, $data);
                    break;

                case 'push_event':
                    $this->handlePushEvent($from, $data);
                    break;

                case 'push_events':
                    $this->handlePushEventsBatch($from, $data);
                    break;

                case 'get_seats':
                    $this->handleGetSeats($from, $data);
                    break;

                case 'initialize_seats':
                    $this->handleInitializeSeats($from, $data);
                    break;

                case 'mic:on':
                case 'mic:off':
                case 'mic_status':
                    echo "🎤 Handling mic status: $action\n";
                    $this->handleMicStatus($from, $data, $action);
                    break;

                case 'mic_theme:updated':
                case 'mic_theme_updated':
                case 'mic_theme:update':
                case 'mic_theme_update':
                    echo "🎨 Handling mic theme update: $action\n";
                    $this->handleMicThemeUpdated($from, $data, $action);
                    break;

                case 'send_message':
                    echo "💬 Handling send message\n";
                    $this->handleSendMessage($from, $data);
                    break;
                case 'get_all_room_messages':
                    echo "📜 Getting all room messages\n";
                    $this->handleGetAllRoomMessages($from, $data);
                    break;

                case 'get_all_seats_info':
                    echo "🪑 Getting all seats info\n";
                    $this->handleGetAllSeatsInfo($from, $data);
                    break;


                case 'get_chat_history':
                    echo "📜 Loading chat history\n";
                    $this->handleGetChatHistory($from, $data);
                    break;

                case 'music_session:start':
                case 'music_session_start':
                    $this->handleMusicSessionStart($from, $data);
                    break;

                case 'music_session:update':
                case 'music_session_update':
                    $this->handleMusicSessionUpdate($from, $data);
                    break;

                case 'music_session:stop':
                case 'music_session_stop':
                    $this->handleMusicSessionStop($from, $data);
                    break;

                case 'lucky_bag:send':
                    $this->handleLuckyBagSend($from, $data);
                    break;

                case 'lucky_bag:click':
                case 'lucky_bag:open':
                case 'lucky_bag:claim':
                    $this->handleLuckyBagClick($from, $data);
                    break;

                case 'pong':
                    // Client ack of server ping — refresh presence only.
                    $this->handleClientPing($from, $data);
                    break;

                case 'get_feed':
                case 'get_posts':
                case 'get_moments':
                    $this->deferCompat(function () use ($from, $data) {
                        $this->handleCompatGetFeed($from, $data);
                    });
                    break;

                case 'get_chatrooms':
                case 'chatrooms:list':
                    $this->deferCompat(function () use ($from, $data) {
                        $this->handleCompatGetChatrooms($from, $data);
                    });
                    break;

                case 'send_gift':
                    $this->handleSendGift($from, $data);
                    break;

                case 'sticker:send':
                case 'sticker_send':
                case 'sticker:show':
                case 'sticker_show':
                case 'send_sticker':
                    $this->handleStickerSend($from, $data);
                    break;

                default:
                    echo "❌ Unknown action: $action\n";
                    $this->sendError($from, 'Unknown action: ' . $action);
            }
        } catch (Exception $e) {
            echo "❌ Error processing message: " . $e->getMessage() . "\n";
            $this->sendError($from, 'Error: ' . $e->getMessage());
        }
    }

    /**
     * ✅ FIXED: Handle message sending with BROADCAST to ALL users
     */
    // private function handleSendMessage(ConnectionInterface $conn, $data) {
    //     $roomId = $data['room_id'] ?? null;
    //     $userId = $data['user_id'] ?? null;
    //     $message = trim($data['message'] ?? '');

    //     if (!$roomId || !$userId || empty($message)) {
    //         $this->sendError($conn, 'Missing room_id, user_id, or message');
    //         return;
    //     }

    //     // Get REAL user info from database
    //     $userInfo = $this->getUserInfo($userId);
    //     if (!$userInfo) {
    //         $this->sendError($conn, 'User not found');
    //         return;
    //     }

    //     // ✅ 1. Save message to database FIRST
    //     $messageId = $this->saveMessageToDatabase($roomId, $userId, $message);

    //     if (!$messageId) {
    //         $this->sendError($conn, 'Failed to save message');
    //         return;
    //     }

    //     // ✅ 2. Prepare message data for broadcast
    //     $messageData = [
    //         'event' => 'message',
    //         'data' => [
    //             'message_id' => $messageId,
    //             'room_id' => $roomId,
    //             'user_id' => $userId,
    //             'username' => $userInfo['username'],        // ✅ REAL username
    //             'user_name' => $userInfo['name'],           // ✅ REAL name
    //             'message' => $message,
    //             'message_text' => $message,
    //             'profile_url' => $userInfo['profile_url'],   // ✅ REAL profile URL
    //             'timestamp' => date('Y-m-d H:i:s'),
    //             'created_at' => date('Y-m-d H:i:s')
    //         ]
    //     ];

    //     // ✅ 3. BROADCAST to ALL users in room (INCLUDING sender)
    //     $this->broadcastToRoom($roomId, $messageData);

    //     // ✅ 4. Send success response to sender
    //     $this->sendSuccess($conn, 'Message sent', [
    //         'room_id' => $roomId,
    //         'user_id' => $userId,
    //         'message_id' => $messageId,
    //         'message' => $message
    //     ]);

    //     echo "💬 Message from {$userInfo['username']} in room $roomId: $message (Broadcasted to all)\n";
    // }
    /**
     * ✅ OPTIMIZED: Handle message sending with BROADCAST to ALL users
     * Fixes the issue where users might receive "User 100423" instead of real username
     */
    /**
     * Get ALL room messages from database
     */
    private function handleGetAllRoomMessages(ConnectionInterface $conn, $data)
    {
        $roomId = $data['room_id'] ?? null;
        $limit = $data['limit'] ?? 100; // Default 100 messages

        if (!$roomId) {
            $this->sendError($conn, 'Missing room_id');
            return;
        }

        try {
            ensureRoomModerationColumns($this->db);
            $visibleSql = roomChatVisibleWhereSql('rm', 'r');
            // Query ALL messages from database for this room
            $query = "SELECT rm.*, u.username, u.name, u.profile_url 
                  FROM room_messages rm
                  LEFT JOIN users u ON rm.user_id = u.id OR rm.user_id = u.unique_user_id
                  JOIN rooms r ON r.id = rm.room_id
                  WHERE rm.room_id = ? AND $visibleSql
                  ORDER BY rm.created_at DESC
                  LIMIT ?";

            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                $this->sendError($conn, 'Database error');
                return;
            }

            $stmt->bind_param("ii", $roomId, $limit);
            $stmt->execute();
            $result = $stmt->get_result();

            $messages = [];
            while ($row = $result->fetch_assoc()) {
                $messages[] = [
                    'message_id' => $row['id'],
                    'room_id' => $row['room_id'],
                    'user_id' => $row['user_id'],
                    'username' => $row['username'] ?? 'User',
                    'user_name' => $row['name'] ?? 'User',
                    'message' => $row['message'],
                    'message_text' => $row['message'],
                    'profile_url' => $row['profile_url'],
                    'timestamp' => $row['created_at'],
                    'created_at' => $row['created_at']
                ];
            }

            $stmt->close();

            // Send ALL messages to requester
            $this->sendSuccess($conn, 'All room messages loaded', [
                'room_id' => $roomId,
                'total_messages' => count($messages),
                'messages' => array_reverse($messages) // Reverse to show oldest first
            ]);

            echo "📜 Sent ALL room messages for room $roomId: " . count($messages) . " messages\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading room messages: ' . $e->getMessage());
        }
    }

    /**
     * Get ALL seats information for a room from database
     */
    private function handleGetAllSeatsInfo(ConnectionInterface $conn, $data)
    {
        $roomId = (int) ($data['room_id'] ?? 0);

        if ($roomId <= 0) {
            $this->sendError($conn, 'Missing room_id');
            return;
        }

        try {
            $this->checkDatabaseConnection();
            if (!$this->db) {
                $this->sendError($conn, 'Database unavailable');
                return;
            }

            if (!function_exists('room_mic_build_seats_snapshot')) {
                require_once __DIR__ . '/room_mic_seat_helpers.php';
            }

            $this->ensureRoomSeatsFresh($roomId, false);
            if ($this->seatOccupancyAlreadySent($roomId)) {
                $this->sendSuccess($conn, 'Seats information loaded', [
                    'room_id' => $roomId,
                    'unchanged' => true,
                    'seats_complete' => true,
                ]);
                echo "🪑 seats unchanged room $roomId (skip rebuild)\n";
                return;
            }
            $snapshot = null;
            $payload = $this->buildSeatsPayload($roomId);
            if ($payload !== null) {
                $snapshot = $payload['data'];
            } elseif (function_exists('room_mic_build_seats_snapshot')) {
                $snapshot = room_mic_build_seats_snapshot($this->db, $roomId);
            }
            if ($snapshot === null) {
                $this->sendError($conn, 'Seats unavailable');
                return;
            }
            $this->sendSuccess($conn, 'Seats information loaded', $snapshot);
            $this->markSeatOccupancySent($roomId);

            $expected = (int) ($snapshot['total_seats'] ?? 0);
            $actual = count($snapshot['seats'] ?? []);
            echo "🪑 Sent complete seats info for room $roomId: {$actual}/{$expected} seats\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading seats information: ' . $e->getMessage());
        }
    }
    private function handleSendMessage(ConnectionInterface $conn, $data)
    {
        $roomId = $data['room_id'] ?? null;
        $userId = $data['user_id'] ?? null;
        $message = trim($data['message'] ?? '');

        echo "📨 Received message action - Room: $roomId, User: $userId, Message: '$message'\n";

        // ✅ 1. Validate inputs
        if (!$roomId || !$userId || empty($message)) {
            $this->sendError($conn, 'Missing room_id, user_id, or message');
            echo "❌ Validation failed - Missing required fields\n";
            return;
        }

        // ✅ Check if user is kicked from this room
        $kickout_info = $this->checkRoomKickout($userId, $roomId);
        if ($kickout_info) {
            $this->sendError($conn, $kickout_info['message'], [
                'kickout_info' => [
                    'duration' => $kickout_info['duration'],
                    'duration_message' => $kickout_info['duration_message'],
                    'expires_at' => $kickout_info['expires_at'],
                    'remaining_seconds' => $kickout_info['remaining_seconds'],
                    'remaining_message' => $kickout_info['remaining_message']
                ]
            ]);
            echo "❌ User $userId is kicked from room $roomId\n";
            return;
        }

        if ($this->rejectIfAccountBanned($conn, $userId, $roomId)) {
            return;
        }

        // ✅ 2. Get REAL user info from database
        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            echo "❌ User not found in database: $userId\n";
            return;
        }

        $internalUserId = (int) ($userInfo['id'] ?? $userId);
        if (
            function_exists('roomChatMuteBlocksSender')
            && $this->db instanceof mysqli
            && roomChatMuteBlocksSender($this->db, (int) $roomId, $internalUserId)
        ) {
            $conn->send($this->encodeSeatJson(roomChatMuteErrorPayload()));
            echo "❌ Chat muted for user $internalUserId in room $roomId\n";
            return;
        }

        if (function_exists('isRoomChatClearControlMessage') && isRoomChatClearControlMessage($message)) {
            if (!$this->db instanceof mysqli || !isRoomCreatorOrAdmin($this->db, (int) $roomId, $internalUserId)) {
                $this->sendError($conn, 'Only room owner or room admin can clear chat');
                return;
            }
            require_once __DIR__ . '/room_moderation_helpers.php';
            $result = performRoomChatClear($this->db, (int) $roomId, $internalUserId);
            if (empty($result['ok'])) {
                $this->sendError($conn, $result['message'] ?? 'Failed to clear room chat');
                return;
            }
            $payload = roomChatClearBroadcastPayload((int) $roomId, (int) $userId);
            $this->broadcastToRoom($roomId, array_merge($payload, [
                'event' => 'room:chat_cleared',
                'data' => $payload,
            ]));
            $this->sendSuccess($conn, 'Room chat cleared', $payload);
            return;
        }

        echo "✅ User found: ID={$userInfo['id']}, Username='{$userInfo['username']}', Profile='{$userInfo['profile_url']}'\n";

        // ✅ 3. Save message to database FIRST
        $messageId = $this->saveMessageToDatabase($roomId, $userId, $message);

        if (!$messageId) {
            $this->sendError($conn, 'Failed to save message');
            echo "❌ Failed to save message to database\n";
            return;
        }

        echo "💾 Message saved with ID: $messageId\n";

        // ✅ 4. Prepare message data for broadcast (EXACTLY as Flutter expects)
        $messageData = [
            'event' => 'message',
            'data' => [
                'message_id' => $messageId,
                'room_id' => (int) $roomId,
                'user_id' => (int) $userId,
                'username' => $userInfo['username'],        // ✅ REAL username from DB
                'user_name' => $userInfo['name'],           // ✅ REAL name from DB
                'message' => $message,
                'message_text' => $message,
                'profile_url' => $userInfo['profile_url'],   // ✅ REAL profile URL from DB
                'timestamp' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s')
            ]
        ];

        echo "📤 Prepared broadcast data:\n";
        echo json_encode($messageData, JSON_PRETTY_PRINT) . "\n";

        // ✅ 5. BROADCAST to ALL users in room (INCLUDING sender)
        $this->broadcastToRoom($roomId, $messageData);

        // ✅ 6. Send success response to sender ONLY
        $this->sendSuccess($conn, 'Message sent', [
            'room_id' => $roomId,
            'user_id' => $userId,
            'message_id' => $messageId,
            'message' => $message
        ]);

        echo "✅ Message from {$userInfo['username']} in room $roomId: '$message' (Broadcasted to all users)\n";
        echo "==========================================\n";
    }
    /**
     * ✅ NEW: Load chat history from database
     */
    private function handleGetChatHistory(ConnectionInterface $conn, $data)
    {
        $roomId = $data['room_id'] ?? null;
        $limit = $data['limit'] ?? 50; // Default 50 messages

        if (!$roomId) {
            $this->sendError($conn, 'Missing room_id');
            return;
        }

        try {
            ensureRoomModerationColumns($this->db);
            $visibleSql = roomChatVisibleWhereSql('rm', 'r');
            // Query messages from database
            $query = "SELECT rm.*, u.username, u.name, u.profile_url 
                      FROM room_messages rm
                      LEFT JOIN users u ON rm.user_id = u.id OR rm.user_id = u.unique_user_id
                      JOIN rooms r ON r.id = rm.room_id
                      WHERE rm.room_id = ? AND $visibleSql
                      ORDER BY rm.created_at DESC
                      LIMIT ?";

            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                $this->sendError($conn, 'Database error');
                return;
            }

            $stmt->bind_param("ii", $roomId, $limit);
            $stmt->execute();
            $result = $stmt->get_result();

            $messages = [];
            while ($row = $result->fetch_assoc()) {
                $messages[] = [
                    'message_id' => $row['id'],
                    'room_id' => $row['room_id'],
                    'user_id' => $row['user_id'],
                    'username' => $row['username'] ?? 'User',
                    'user_name' => $row['name'] ?? 'User',
                    'message' => $row['message'],
                    'message_text' => $row['message'],
                    'profile_url' => $row['profile_url'],
                    'timestamp' => $row['created_at'],
                    'created_at' => $row['created_at']
                ];
            }

            $stmt->close();

            // ✅ Send chat history to requester
            $this->sendSuccess($conn, 'Chat history loaded', [
                'room_id' => $roomId,
                'total_messages' => count($messages),
                'messages' => array_reverse($messages) // Reverse to show oldest first
            ]);

            echo "📜 Sent chat history for room $roomId: " . count($messages) . " messages\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading chat history: ' . $e->getMessage());
        }
    }

    /**
     * ✅ FIXED: Save message to database and return message ID
     */
    private function saveMessageToDatabase($roomId, $userId, $message)
    {
        try {
            $query = "INSERT INTO room_messages (room_id, user_id, message, created_at) 
                      VALUES (?, ?, ?, NOW())";

            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                echo "❌ Database prepare error: " . $this->db->error . "\n";
                return null;
            }

            $stmt->bind_param("iis", $roomId, $userId, $message);
            $stmt->execute();
            $messageId = $stmt->insert_id;
            $stmt->close();

            echo "💾 Message saved to database with ID: $messageId\n";
            return $messageId;

        } catch (Exception $e) {
            echo "❌ Failed to save message to DB: " . $e->getMessage() . "\n";
            return null;
        }
    }

    /**
     * Check if user is kicked from a room
     * @param int $userId User ID
     * @param int $roomId Room ID
     * @return array|null Kickout info if kicked, null if not kicked
     */
    private function checkRoomKickout($userId, $roomId)
    {
        if (!$this->db) {
            return null;
        }

        $cacheKey = (int) $roomId . ':' . (int) $userId;
        if (isset($this->kickoutCache[$cacheKey]) && $this->kickoutCache[$cacheKey]['expires'] > time()) {
            return $this->kickoutCache[$cacheKey]['result'];
        }

        try {
            $stmt = $this->db->prepare("
                SELECT id, duration, expires_at, kicked_at, kicked_by
                FROM room_kickouts
                WHERE room_id = ? 
                  AND user_id = ? 
                  AND expires_at > NOW()
                ORDER BY expires_at DESC
                LIMIT 1
            ");

            if (!$stmt) {
                return null;
            }

            $stmt->bind_param("ii", $roomId, $userId);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 0) {
                $stmt->close();
                return $this->cacheKickoutResult((int) $roomId, (int) $userId, null);
            }

            $kickout = $result->fetch_assoc();
            $stmt->close();

            // Calculate remaining time
            $expires_at = strtotime($kickout['expires_at']);
            $now = time();
            $remaining_seconds = max(0, $expires_at - $now);

            // Format remaining time message
            $remaining_message = $this->formatRemainingTime($remaining_seconds);

            // Format duration message
            $duration_message = $this->formatDurationMessage($kickout['duration']);

            return $this->cacheKickoutResult((int) $roomId, (int) $userId, [
                'is_kicked' => true,
                'duration' => $kickout['duration'],
                'duration_message' => $duration_message,
                'expires_at' => $kickout['expires_at'],
                'kicked_at' => $kickout['kicked_at'],
                'remaining_seconds' => $remaining_seconds,
                'remaining_message' => $remaining_message,
                'message' => "You are kicked out from this room for {$duration_message}. You can join again after {$remaining_message}."
            ]);
        } catch (Exception $e) {
            error_log("Error checking room kickout: " . $e->getMessage());
            return null;
        }
    }

    private function rejectIfAccountBanned(ConnectionInterface $conn, $userId, $roomId = 0): bool
    {
        $info = $this->checkAccountBan($userId);
        if (!$info) {
            return false;
        }
        $payload = sukoon_live_ban_error_payload($info);
        $this->sendError($conn, $payload['message'], $payload['ban_info'] ?? []);
        if ((int) $roomId > 0) {
            $this->disconnectUserFromRoom((int) $roomId, (int) $userId, $payload);
        }
        return true;
    }

    private function checkAccountBan($userId): ?array
    {
        $userId = (int) $userId;
        if ($userId <= 0 || !$this->db) {
            return null;
        }
        if (isset($this->accountBanCache[$userId]) && $this->accountBanCache[$userId]['expires'] > time()) {
            return $this->accountBanCache[$userId]['result'];
        }
        $info = function_exists('sukoon_live_ban_info') ? sukoon_live_ban_info($this->db, $userId) : null;
        $this->accountBanCache[$userId] = [
            'result' => $info,
            'expires' => time() + 5,
        ];
        return $info;
    }

    private function cacheKickoutResult(int $roomId, int $userId, ?array $result): ?array
    {
        $this->kickoutCache[$roomId . ':' . $userId] = [
            'result' => $result,
            'expires' => time() + 45,
        ];
        return $result;
    }

    /**
     * Format remaining time in a human-readable format
     */
    private function formatRemainingTime($seconds)
    {
        if ($seconds < 60) {
            return $seconds . ' second' . ($seconds != 1 ? 's' : '');
        } elseif ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            return $minutes . ' minute' . ($minutes != 1 ? 's' : '');
        } elseif ($seconds < 86400) {
            $hours = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            if ($minutes > 0) {
                return $hours . ' hour' . ($hours != 1 ? 's' : '') . ' and ' . $minutes . ' minute' . ($minutes != 1 ? 's' : '');
            }
            return $hours . ' hour' . ($hours != 1 ? 's' : '');
        } else {
            $days = floor($seconds / 86400);
            $hours = floor(($seconds % 86400) / 3600);
            if ($hours > 0) {
                return $days . ' day' . ($days != 1 ? 's' : '') . ' and ' . $hours . ' hour' . ($hours != 1 ? 's' : '');
            }
            return $days . ' day' . ($days != 1 ? 's' : '');
        }
    }

    /**
     * Format duration message
     */
    private function formatDurationMessage($duration)
    {
        $duration_lower = strtolower($duration);
        switch ($duration_lower) {
            case '5min':
                return '5 minutes';
            case '30min':
                return '30 minutes';
            case '1hour':
                return '1 hour';
            case '24hours':
                return '24 hours';
            default:
                return $duration;
        }
    }

    /**
     * Handle user joining a room
     */
    // private function handleJoinRoom(ConnectionInterface $conn, $data) {
    //     $roomId = $data['room_id'];
    //     $userId = $data['user_id'];
    //     $connId = $this->getConnectionId($conn);

    //     // Get REAL user info
    //     $userInfo = $this->getUserInfo($userId);
    //     if (!$userInfo) {
    //         $this->sendError($conn, 'User not found');
    //         return;
    //     }

    //     // Store user connection info with REAL data
    //     $this->userConnections[$connId] = [
    //         'room_id' => $roomId,
    //         'user_id' => $userId,
    //         'username' => $userInfo['username'],
    //         'name' => $userInfo['name'],
    //         'profile_url' => $userInfo['profile_url'],
    //         'connection' => $conn
    //     ];

    //     // Initialize room seats if needed
    //     if (!isset($this->roomSeats[$roomId])) {
    //         $this->initializeRoomSeats($roomId);
    //     }

    //     // Send current seat status to user
    //     $this->sendSeatUpdate($conn, $roomId);

    //     // ✅ BROADCAST "joined the room" message to ALL users
    //     $this->broadcastToRoom($roomId, [
    //         'event' => 'user:joined',
    //         'data' => [
    //             'room_id' => $roomId,
    //             'user_id' => $userId,
    //             'username' => $userInfo['username'],
    //             'user_name' => $userInfo['name'],
    //             'profile_url' => $userInfo['profile_url'],
    //             'timestamp' => date('Y-m-d H:i:s'),
    //             'message' => $userInfo['username'] . ' joined the room'
    //         ]
    //     ]);

    //     echo "👤 User {$userInfo['username']} ($userId) joined room $roomId\n";
    // }
    private function handleJoinRoom(ConnectionInterface $conn, $data)
    {
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Invalid room_id or user_id');
            return;
        }
        $connId = $this->getConnectionId($conn);

        if ($this->rejectIfAccountBanned($conn, $userId, $roomId)) {
            return;
        }

        // Keepalive / re-join on same socket: refresh presence only — never vacate, never rebroadcast join
        if (isset($this->userConnections[$connId])) {
            $existing = $this->userConnections[$connId];
            if (
                (int) $existing['room_id'] === $roomId
                && $this->seatUserMatches($existing['user_id'] ?? null, $userId)
            ) {
                $this->userConnections[$connId]['last_activity'] = time();
                $this->userConnections[$connId]['user_id'] = $userId;
                $this->cancelPendingOffline($roomId, $userId);
                $this->addUserToRoomParticipants($roomId, $userId);
                $this->cancelPendingSpamVacate($roomId, $userId);
                if ($this->db instanceof mysqli && function_exists('room_seat_mark_reconnect_burst_ids')) {
                    room_seat_mark_reconnect_burst_ids($this->db, (int) $userId, (int) $roomId, 25);
                } elseif (function_exists('room_seat_mark_reconnect_burst')) {
                    room_seat_mark_reconnect_burst((int) $userId, (int) $roomId, 25);
                }
                if ($this->db instanceof mysqli) {
                    require_once __DIR__ . '/user_room_presence_helper.php';
                    user_room_presence_touch($this->db, $userId);
                }
                $this->sendRoomChatMuteSnapshot($conn, $roomId);
                $this->sendRoomMusicSessionSnapshot($conn, $roomId);
                return;
            }
        }

        // ✅ Check if user is kicked or blocked from this room
        $kickout_info = $this->checkRoomKickout($userId, $roomId);
        if ($kickout_info) {
            $this->sendError($conn, $kickout_info['message'], [
                'code' => 'kicked',
                'action' => 'kick',
                'kickout_info' => $kickout_info,
            ]);
            return;
        }

        if ($this->db instanceof mysqli) {
            if (!function_exists('checkRoomBan')) {
                require_once __DIR__ . '/check_room_ban.php';
            }
            $ban_info = checkRoomBan($this->db, (int) $userId, (int) $roomId);
            if ($ban_info) {
                $this->sendError($conn, $ban_info['message'], [
                    'code' => 'blocked',
                    'action' => 'block',
                    'ban_info' => $ban_info,
                ]);
                return;
            }
        }

        // Get REAL user info (cached)
        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            return;
        }

        $offlineKey = $this->offlinePresenceKey((int) $roomId, (int) $userId);
        $wasAlreadyInRoom = $this->userHasActiveConnection($roomId, $userId, $connId)
            || isset($this->softOfflineOccupants[$offlineKey])
            || isset($this->seatOfflineSince[$offlineKey]);

        // Same socket switching rooms — leave previous room first.
        if (isset($this->userConnections[$connId])) {
            $prevRoom = (int) ($this->userConnections[$connId]['room_id'] ?? 0);
            $prevUser = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
            if ($prevRoom > 0 && $prevRoom !== $roomId && $this->seatUserMatches($prevUser, $userId)) {
                if (!$this->userHasActiveConnection($prevRoom, $userId, $connId)) {
                    $this->removeUserFromRoomParticipants($prevRoom, $userId);
                }
                $this->broadcastToRoom($prevRoom, [
                    'event' => 'user:left',
                    'data' => array_merge([
                        'room_id' => $prevRoom,
                        'reason' => 'switched_room',
                    ], $this->contractUserIds($userId)),
                ]);
                $this->publishHotParticipantCount($prevRoom);
            }
        }

        // Store/Update user connection info
        $this->rememberUserConnection($connId, [
            'room_id' => $roomId,
            'user_id' => $userId,
            'username' => $userInfo['username'],
            'name' => $userInfo['name'],
            'profile_url' => $userInfo['profile_url'],
            'connection' => $conn,
            'last_activity' => time(),
        ]);

        $this->cancelPendingOffline((int) $roomId, $userId);
        unset($this->seatOfflineSince[$this->offlinePresenceKey((int) $roomId, $userId)]);
        if (function_exists('room_seat_clear_disconnect_grace')) {
            room_seat_clear_disconnect_grace((int) $userId, (int) $roomId);
        }
        $this->cancelPendingSpamVacate((int) $roomId, (int) $userId);
        if ($this->db instanceof mysqli && function_exists('room_seat_mark_reconnect_burst_ids')) {
            room_seat_mark_reconnect_burst_ids($this->db, (int) $userId, (int) $roomId, 25);
        } elseif (function_exists('room_seat_mark_reconnect_burst')) {
            room_seat_mark_reconnect_burst((int) $userId, (int) $roomId, 25);
        }
        $this->sendJoinSeatsNow($conn, $roomId);
        $this->sendRoomChatMuteSnapshot($conn, $roomId);
        $this->sendRoomMusicSessionSnapshot($conn, $roomId);

        // Add user to room_participants (async/non-blocking)
        $this->addUserToRoomParticipants($roomId, $userId);

        // Profile "in-room" gold pill presence
        if ($this->db instanceof mysqli) {
            require_once __DIR__ . '/user_room_presence_helper.php';
            $seated = false;
            $seatNo = null;
            // Keep seated flag if already on mic in this room
            if (isset($this->roomSeats[$roomId]) && is_array($this->roomSeats[$roomId])) {
                foreach ($this->roomSeats[$roomId] as $sn => $seat) {
                    if (!empty($seat['is_occupied']) && $this->seatUserMatches($seat['user_id'] ?? null, $userId)) {
                        $seated = true;
                        $seatNo = (int) $sn;
                        break;
                    }
                }
            }
            user_room_presence_set($this->db, $userId, $roomId, true, $seated, $seatNo, true);
        }

        // BROADCAST "joined the room" message (optimized)
        $joinData = [
            'room_id' => $roomId,
            'user_id' => $userId,
            'username' => $userInfo['username'],
            'user_name' => $userInfo['name'],
            'profile_url' => $userInfo['profile_url'],
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => $userInfo['username'] . ' joined the room'
        ];
        $joinData = array_merge($joinData, $this->contractUserIds($userId));
        if ($this->db instanceof mysqli) {
            $joinData = room_effects_attach_to_payload($joinData, $this->db, (int) $roomId);
            if (function_exists('attachRoomChatMuteToPayload')) {
                $joinData = attachRoomChatMuteToPayload($joinData, $this->db, (int) $roomId);
            }
        }
        if (!$wasAlreadyInRoom) {
            $this->broadcastToRoom($roomId, [
                'event' => 'user:joined',
                'data' => $joinData
            ]);
            $this->publishHotParticipantCount($roomId);
        }
        $this->sendRoomUsersSnapshot($conn, $roomId);
    }
    /**
     * ✅ Helper method to count users in a room
     */
    private function countUsersInRoom($roomId)
    {
        $count = 0;
        foreach ($this->userConnections as $userInfo) {
            if ($userInfo['room_id'] == $roomId) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Live occupants currently connected to this room socket (unique user_id).
     * Audience + mic. Not chat history, not list-socket browsers.
     */
    private function liveOccupantRows($roomId): array
    {
        $roomId = (int) $roomId;
        $seen = [];
        $users = [];

        $seatedMap = [];
        $this->checkDatabaseConnection();
        if ($this->db) {
            try {
                $sStmt = $this->db->prepare("
                    SELECT user_id, seat_number FROM room_seats
                    WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IS NOT NULL
                ");
                if ($sStmt) {
                    $sStmt->bind_param('i', $roomId);
                    $sStmt->execute();
                    $sRes = $sStmt->get_result();
                    while ($sRow = $sRes->fetch_assoc()) {
                        $sUid = (int) ($sRow['user_id'] ?? 0);
                        if ($sUid > 0) {
                            $sIds = $this->contractUserIds($sUid);
                            $sInternal = (int) ($sIds['user_id'] ?? $sUid);
                            $seatedMap[$sInternal] = (int) ($sRow['seat_number'] ?? 1);
                        }
                    }
                    $sStmt->close();
                }
            } catch (Throwable $e) {
                // fail-open
            }
        }

        $append = function (int $uid, string $username = '', string $name = '', string $profile = '') use (&$seen, &$users, $seatedMap) {
            if ($uid <= 0) {
                return;
            }
            $ids = $this->contractUserIds($uid);
            $internal = (int) ($ids['user_id'] ?? 0);
            if ($internal <= 0) {
                $internal = $uid;
            }
            if (isset($seen[$internal])) {
                return;
            }
            foreach (array_keys($seen) as $existingId) {
                if ($this->seatUserMatches($existingId, $internal)) {
                    return;
                }
            }
            $seen[$internal] = true;
            if ($profile === '' || $username === '') {
                $info = $this->getUserInfo($internal);
                if (is_array($info)) {
                    if ($username === '') {
                        $username = (string) ($info['username'] ?? $info['name'] ?? '');
                    }
                    if ($name === '') {
                        $name = (string) ($info['name'] ?? '');
                    }
                    if ($profile === '') {
                        $profile = (string) ($info['profile_url'] ?? '');
                    }
                }
            }

            $isSeated = isset($seatedMap[$internal]);
            $seatNumber = $isSeated ? $seatedMap[$internal] : null;

            $users[] = [
                'user_id' => $internal,
                'unique_user_id' => $ids['unique_user_id'],
                'username' => $username !== '' ? $username : $name,
                'name' => $name,
                'profile_url' => $profile,
                'is_seated' => $isSeated,
                'is_on_mic' => $isSeated,
                'on_seat' => $isSeated ? 1 : 0,
                'seat_number' => $seatNumber,
            ];
        };

        // Removed userConnections and softOfflineOccupants to only show users who joined via join_room (in DB)
        // Seated users must stay in get_room_users even during brief WS reconnect gaps.
        if ($this->db) {
            try {
                require_once __DIR__ . '/room_seat_switch_helper.php';
                $userIds = [];
                
                $stmt = $this->db->prepare("SELECT user_id FROM room_seats WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IS NOT NULL");
                if ($stmt) {
                    $stmt->bind_param('i', $roomId);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) {
                        $seatUid = (int) ($row['user_id'] ?? 0);
                        if ($seatUid > 0) $userIds[] = $seatUid;
                    }
                    $stmt->close();
                }

                $partStmt = $this->db->prepare("SELECT user_id FROM room_participants WHERE room_id = ?");
                if ($partStmt) {
                    $partStmt->bind_param('i', $roomId);
                    $partStmt->execute();
                    $partRes = $partStmt->get_result();
                    while ($partRow = $partRes->fetch_assoc()) {
                        $partUid = (int) ($partRow['user_id'] ?? 0);
                        if ($partUid > 0) $userIds[] = $partUid;
                    }
                    $partStmt->close();
                }

                $usersInfo = $this->getUserInfoBatch($userIds);
                foreach ($userIds as $uid) {
                    $info = $usersInfo[$uid] ?? [];
                    $append(
                        $uid,
                        (string) ($info['username'] ?? ''),
                        (string) ($info['name'] ?? ''),
                        (string) ($info['profile_url'] ?? '')
                    );
                }
            } catch (Throwable $e) {
                // fail-open
            }
        }

        return $users;
    }

    private function uniqueLiveOccupantIds($roomId): array
    {
        $ids = [];
        foreach ($this->liveOccupantRows($roomId) as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid > 0) {
                $ids[$uid] = $uid;
            }
        }
        return array_values($ids);
    }

    private function syncLiveOccupantsToDb($roomId): int
    {
        $roomId = (int) $roomId;
        $ids = $this->uniqueLiveOccupantIds($roomId);
        if (!$this->db || $roomId <= 0) {
            return count($ids);
        }
        $count = 0;
        try {
            // Upsert live occupants only — never DELETE on join (concurrent joins caused missing users).
            foreach ($ids as $uid) {
                $this->addUserToRoomParticipants($roomId, $uid);
            }
            $cntStmt = $this->db->prepare('SELECT COUNT(*) AS c FROM room_participants WHERE room_id = ?');
            if ($cntStmt) {
                $cntStmt->bind_param('i', $roomId);
                $cntStmt->execute();
                $cntRow = $cntStmt->get_result()->fetch_assoc();
                $cntStmt->close();
                $count = (int) ($cntRow['c'] ?? 0);
            }
            $upd = $this->db->prepare('UPDATE rooms SET participant_count = ?, updated_at = NOW() WHERE id = ?');
            if ($upd) {
                $upd->bind_param('ii', $count, $roomId);
                $upd->execute();
                $upd->close();
            }
        } catch (Exception $e) {
            echo "⚠️ syncLiveOccupantsToDb room {$roomId}: " . $e->getMessage() . "\n";
        }
        return $count > 0 ? $count : count($ids);
    }

    private function publishHotParticipantCount($roomId): void
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0) {
            return;
        }
        $count = $this->syncLiveOccupantsToDb($roomId);
        $payload = [
            'room_id' => $roomId,
            'participant_count' => $count,
        ];
        try {
            if (!function_exists('ws_push_rooms')) {
                require_once __DIR__ . '/websocket_push_helper.php';
            }
            @ws_push_rooms('room:updated', $payload);
        } catch (Throwable $e) {
            echo "⚠️ publishHotParticipantCount room {$roomId}: " . $e->getMessage() . "\n";
        }
        try {
            if (!function_exists('api_cache_rooms_bust')) {
                require_once __DIR__ . '/api_cache_helper.php';
            }
            if (function_exists('api_cache_rooms_bust')) {
                api_cache_rooms_bust();
            }
        } catch (Throwable $e) {
            // fail-open
        }
    }

    private function sendRoomUsersSnapshot(ConnectionInterface $conn, $roomId, array $msg = []): void
    {
        $roomId = (int) $roomId;
        $allUsers = $this->liveOccupantRows($roomId);

        $filter = isset($msg['filter']) ? strtolower(trim((string) $msg['filter'])) : '';
        $audienceOnly = !empty($msg['audience_only']) || !empty($msg['exclude_seated']) || $filter === 'audience';
        $seatedOnly = !empty($msg['seated_only']) || $filter === 'seated';

        $users = [];
        $audienceUsers = [];
        $seatedUsers = [];
        foreach ($allUsers as $u) {
            $isSeated = !empty($u['is_seated']);
            if ($isSeated) {
                $seatedUsers[] = $u;
            } else {
                $audienceUsers[] = $u;
            }
            if ($audienceOnly && $isSeated) {
                continue;
            }
            if ($seatedOnly && !$isSeated) {
                continue;
            }
            $users[] = $u;
        }

        $payload = [
            'action' => 'get_room_users',
            'event' => 'get_room_users',
            'status' => 'success',
            'room_id' => $roomId,
            'users' => $users,
            'participants' => $users,
            'audience_users' => $audienceUsers,
            'seated_users' => $seatedUsers,
            'participant_count' => count($users),
            'audience_count' => count($audienceUsers),
            'seated_count' => count($seatedUsers),
            'data' => [
                'room_id' => $roomId,
                'users' => $users,
                'participants' => $users,
                'audience_users' => $audienceUsers,
                'seated_users' => $seatedUsers,
                'participant_count' => count($users),
                'audience_count' => count($audienceUsers),
                'seated_count' => count($seatedUsers),
            ],
        ];
        $conn->send($this->encodeSeatJson($payload));
    }

    private function handleGetRoomUsers(ConnectionInterface $conn, $data): void
    {
        $roomId = (int) ($data['room_id'] ?? 0);
        if ($roomId <= 0) {
            $connId = $this->getConnectionId($conn);
            $roomId = (int) ($this->userConnections[$connId]['room_id'] ?? 0);
        }
        if ($roomId <= 0) {
            $this->sendError($conn, 'Invalid room_id');
            return;
        }
        $this->sendRoomUsersSnapshot($conn, $roomId, is_array($data) ? $data : []);
    }
    /**
     * ✅ FIXED: Broadcast message to ALL users in a room
     */
    // private function broadcastToRoom($roomId, $message) {
    //     $messageJson = json_encode($message);
    //     $eventName = $message['event'] ?? 'unknown';
    //     $broadcastCount = 0;

    //     foreach ($this->userConnections as $connId => $userInfo) {
    //         if ($userInfo['room_id'] == $roomId && isset($userInfo['connection'])) {
    //             try {
    //                 $userInfo['connection']->send($messageJson);
    //                 $broadcastCount++;
    //                 echo "📤 Broadcasting {$eventName} to user {$userInfo['username']} ($connId)\n";
    //             } catch (Exception $e) {
    //                 echo "❌ Error broadcasting to connection {$connId}: {$e->getMessage()}\n";
    //                 unset($this->userConnections[$connId]);
    //             }
    //         }
    //     }

    //     echo "📡 Broadcasted {$eventName} to {$broadcastCount} users in room {$roomId}\n";
    // }
    /**
     * ✅ FIXED: Broadcast message to ALL users in a room
     */
    private function connectionBelongsToUser(array $userInfo, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $connUid = (int) ($userInfo['user_id'] ?? 0);
        if ($connUid <= 0) {
            return false;
        }
        // Resolve both sides to users.id so unique_user_id never excludes the wrong person.
        if ($this->db && function_exists('room_seat_resolve_store_id')) {
            $a = room_seat_resolve_store_id($this->db, $connUid);
            $b = room_seat_resolve_store_id($this->db, $userId);
            if ($a > 0 && $b > 0) {
                return $a === $b;
            }
        }
        if ($connUid === $userId) {
            return true;
        }
        return $this->seatUserMatches($connUid, $userId);
    }

    private function broadcastToRoom($roomId, $message, $excludeConn = null, $excludeUserId = null)
    {
        $roomId = (int) $roomId;
        $eventName = $message['event'] ?? 'unknown';
        $excludeUserId = $excludeUserId !== null ? (int) $excludeUserId : 0;
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $messageJson = json_encode($message, $flags);
        if ($messageJson === false) {
            echo "⚠️ Failed encoding {$eventName} for room {$roomId}\n";
            return;
        }

        $sendToConnIds = function (array $connIds) use ($roomId, $messageJson, $excludeConn, $excludeUserId): int {
            $broadcastCount = 0;
            foreach ($connIds as $connId) {
                if (!isset($this->userConnections[$connId])) {
                    unset($this->connectionsByRoom[$roomId][$connId]);
                    continue;
                }
                $userInfo = $this->userConnections[$connId];
                if (!empty($userInfo['internal'])) {
                    continue;
                }
                if ((int) ($userInfo['room_id'] ?? 0) !== $roomId || !isset($userInfo['connection'])) {
                    continue;
                }
                if ($excludeConn !== null && $userInfo['connection'] === $excludeConn) {
                    continue;
                }
                if ($excludeUserId > 0 && $this->connectionBelongsToUser($userInfo, $excludeUserId)) {
                    continue;
                }
                try {
                    $userInfo['connection']->send($messageJson);
                    $broadcastCount++;
                } catch (Exception $e) {
                    $this->dropDeadConnection($connId, 'disconnected');
                }
            }
            return $broadcastCount;
        };

        // Prefer room index, but if it yields 0 recipients fall back to full scan
        // (stale/partial connectionsByRoom was silently dropping mic:on/off to peers).
        $indexed = $this->connectionsByRoom[$roomId] ?? null;
        $broadcastCount = 0;
        if (is_array($indexed) && $indexed !== []) {
            $broadcastCount = $sendToConnIds(array_keys($indexed));
        }
        if ($broadcastCount === 0) {
            $broadcastCount = $sendToConnIds(array_keys($this->userConnections));
        }

        if (
            $broadcastCount === 0 && in_array($eventName, [
                'user:joined',
                'user:left',
                'user:offline',
                'seat:occupied',
                'seat:vacated',
                'seat:switched',
                'user:kicked',
                'seats:update',
                'mic:on',
                'mic:off',
                'mic_status',
                'mic_theme:updated',
                'mic_theme_updated',
            ], true)
        ) {
            echo "⚠️ No users to broadcast {$eventName} to in room {$roomId}\n";
        } elseif (in_array($eventName, ['mic:on', 'mic:off', 'mic_status', 'mic_theme:updated', 'mic_theme_updated'], true)) {
            echo "📡 {$eventName} room={$roomId} recipients={$broadcastCount}\n";
        }
    }
    /**
     * Handle seat occupation with REAL user data
     */
    private function handleOccupySeat(ConnectionInterface $conn, $data)
    {
        require_once __DIR__ . '/room_seat_switch_helper.php';

        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        $seatNumber = (int) ($data['seat_number'] ?? 0);

        if (!$this->validateSeatInputs($roomId, $userId, $seatNumber)) {
            $this->sendError($conn, 'Invalid inputs');
            return;
        }

        $kickout_info = $this->checkRoomKickout($userId, $roomId);
        if ($kickout_info) {
            $this->sendError($conn, $kickout_info['message'], [
                'kickout_info' => [
                    'duration' => $kickout_info['duration'],
                    'duration_message' => $kickout_info['duration_message'],
                    'expires_at' => $kickout_info['expires_at'],
                    'remaining_seconds' => $kickout_info['remaining_seconds'],
                    'remaining_message' => $kickout_info['remaining_message'],
                ],
            ]);
            return;
        }

        if ($this->rejectIfAccountBanned($conn, $userId, $roomId)) {
            return;
        }

        $forceBlockKey = $roomId . ':' . $userId;
        if (isset($this->forceMicBlock[$forceBlockKey])) {
            // Explicit seat tap after admin force_remove — allow occupy.
            unset($this->forceMicBlock[$forceBlockKey]);
        }

        if (!isset($this->roomSeats[$roomId])) {
            $this->ensureRoomSeatsSkeleton($roomId);
        }

        $this->checkDatabaseConnection();
        if (!$this->db) {
            $this->sendError($conn, 'Database unavailable');
            return;
        }

        $reqStart = room_seat_request_started();
        $result = room_seat_occupy($this->db, $roomId, $userId, $seatNumber, $reqStart);

        if (!empty($result['busy'])) {
            $this->sendError($conn, 'Seat action in progress, try again');
            return;
        }
        if (!empty($result['superseded'])) {
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $this->sendSeatUpdate($conn, $roomId);
            $this->sendSuccess($conn, 'Seat state refreshed', ['room_id' => $roomId, 'superseded' => true]);
            return;
        }
        if (empty($result['ok'])) {
            $this->sendError($conn, $result['message'] ?? 'Seat occupy failed');
            return;
        }

        unset($this->seatUserIdCandidatesCache[$userId]);
        $this->markRoomSeatsMutated((int) $roomId);
        $this->cancelPendingOffline((int) $roomId, (int) $userId);
        $this->cancelPendingSpamVacate((int) $roomId, (int) $userId);

        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            return;
        }
        $profileUrl = $this->absoluteAssetUrl($userInfo['profile_url']);
        $ids = $this->contractUserIds($userId);
        $internalId = (int) ($ids['user_id'] ?? ($userInfo['id'] ?? $userId));
        $eventUserId = $internalId > 0 ? $internalId : (int) $userId;

        $fromSeat = isset($result['from_seat']) ? (int) $result['from_seat'] : 0;
        $toSeat = (int) ($result['to_seat'] ?? $result['seat_number'] ?? $seatNumber);
        $isSwitch = $fromSeat > 0 && $fromSeat !== $toSeat;

        $this->ensureRoomSeatsSkeleton($roomId);
        $memUser = unique_id_with_display_fields([
            'id' => (int) ($userInfo['id'] ?? $userId),
            'username' => $userInfo['username'] ?? '',
            'name' => $userInfo['name'] ?? '',
            'profile_url' => $profileUrl,
            'unique_user_id' => $ids['unique_user_id'] ?? ($userInfo['unique_user_id'] ?? ''),
        ], $this->db);
        if ($isSwitch) {
            $this->applySeatSwitchInMemory($roomId, $eventUserId, $memUser, $fromSeat, $toSeat);
            $this->sendSuccess($conn, 'Seat switched successfully', $this->seatActionSuccessData($roomId, [
                'user_id' => $eventUserId,
                'unique_user_id' => $ids['unique_user_id'],
                'from_seat' => $fromSeat,
                'to_seat' => $toSeat,
                'seat_number' => $toSeat,
            ]));
            $this->publishSeatSwitchToRoom($conn, $roomId, $eventUserId, $fromSeat, $toSeat, $memUser);
        } else {
            $alreadyOnSeat = !empty($result['already']);
            $this->applySeatOccupiedInMemory($roomId, $eventUserId, $memUser, $toSeat);
            $this->sendSuccess($conn, $alreadyOnSeat ? 'Already on this seat' : 'Seat occupied successfully', $this->seatActionSuccessData($roomId, [
                'seat_number' => $toSeat,
                'user_id' => $eventUserId,
                'unique_user_id' => $ids['unique_user_id'],
                'username' => $userInfo['username'],
                'profile_url' => $profileUrl,
            ]));
            if (!$alreadyOnSeat) {
                $occupiedPayload = [
                    'room_id' => $roomId,
                    'seat_number' => $toSeat,
                    'user_id' => $eventUserId,
                    'unique_user_id' => $ids['unique_user_id'],
                    'username' => $userInfo['username'],
                    'user_name' => $userInfo['name'],
                    'profile_url' => $profileUrl,
                ];
                if ($this->db instanceof mysqli && function_exists('roomSeatRoleFields')) {
                    require_once __DIR__ . '/room_moderation_helpers.php';
                    $roleFields = roomSeatRoleFields($this->db, (int) $roomId, $internalId);
                    $occupiedPayload['is_admin'] = (int) $roleFields['is_admin'];
                    $occupiedPayload['is_owner'] = (int) $roleFields['is_owner'];
                    $occupiedPayload['role'] = $roleFields['role'];
                }
                $this->broadcastToRoom($roomId, [
                    'event' => 'seat:occupied',
                    'data' => $occupiedPayload,
                ], $conn, $eventUserId);
                $this->markSeatOccupancySent((int) $roomId);
            }
        }

        $this->syncVacatedOtherRooms($userId, $roomId);

        if ($this->db instanceof mysqli) {
            require_once __DIR__ . '/user_room_presence_helper.php';
            user_room_presence_set($this->db, $userId, $roomId, true, true, (int) $toSeat, true);
        }
    }

    /**
     * Handle mic status — ACK sender AND room-wide broadcast (mic:on / mic:off / mic_status).
     * Flutter listens for action/event on all clients in the same room_id.
     */
    private function handleMicStatus(ConnectionInterface $conn, $data, $action)
    {
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        $rawMuted = $data['is_muted'] ?? null;
        if ($rawMuted === null) {
            if ($action === 'mic:off') {
                $rawMuted = 1;
            } elseif ($action === 'mic:on') {
                $rawMuted = 0;
            } else {
                $rawMuted = 1;
            }
        }
        if (is_bool($rawMuted)) {
            $isMuted = $rawMuted ? 1 : 0;
        } elseif (is_string($rawMuted)) {
            $normalized = strtolower(trim($rawMuted));
            $isMuted = in_array($normalized, ['1', 'true', 'yes', 'on', 'muted'], true) ? 1 : 0;
        } else {
            $isMuted = ((int) $rawMuted) === 1 ? 1 : 0;
        }
        $action = $isMuted === 1 ? 'mic:off' : 'mic:on';
        $seatNumber = isset($data['seat_number']) ? (int) $data['seat_number'] : 0;

        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Missing room_id or user_id');
            return;
        }

        // Soft kickout check — still allow mute state sync so peers clear icons
        $kickout_info = $this->checkRoomKickout($userId, $roomId);
        if ($kickout_info) {
            // Do not block broadcast for mute UI sync after kick race
            echo "⚠ mic status while kicked user={$userId} room={$roomId} — still broadcasting\n";
        }

        $userInfo = $this->getUserInfo($userId);
        // Prefer seat-stored user_id (same id other clients see on seats).
        $broadcastUserId = $userId;
        if (isset($this->roomSeats[$roomId]) && is_array($this->roomSeats[$roomId])) {
            if (
                $seatNumber > 0
                && !empty($this->roomSeats[$roomId][$seatNumber]['is_occupied'])
                && $this->seatUserMatches($this->roomSeats[$roomId][$seatNumber]['user_id'] ?? null, $userId)
            ) {
                $broadcastUserId = (int) ($this->roomSeats[$roomId][$seatNumber]['user_id'] ?? $userId);
                $this->roomSeats[$roomId][$seatNumber]['is_muted'] = $isMuted;
            } else {
                foreach ($this->roomSeats[$roomId] as $sn => $seat) {
                    if (!empty($seat['is_occupied']) && $this->seatUserMatches($seat['user_id'] ?? null, $userId)) {
                        $broadcastUserId = (int) ($seat['user_id'] ?? $userId);
                        if ($seatNumber <= 0) {
                            $seatNumber = (int) $sn;
                        }
                        $this->roomSeats[$roomId][$sn]['is_muted'] = $isMuted;
                        break;
                    }
                }
            }
        }

        $payload = [
            'room_id' => $roomId,
            'user_id' => $broadcastUserId,
            'unique_user_id' => null,
            'seat_number' => $seatNumber > 0 ? $seatNumber : null,
            'is_muted' => $isMuted,
            'muted' => $isMuted === 1,
            'username' => $userInfo['username'] ?? null,
            'user_name' => $userInfo['name'] ?? null,
            'profile_url' => $userInfo['profile_url'] ?? null,
        ];
        $payload = array_merge($payload, $this->contractUserIds($broadcastUserId > 0 ? $broadcastUserId : $userId));

        // Flat root + nested data so clients matching either shape work.
        // Do NOT exclude sender — peers need the event; sender already updated UI locally.
        $roomMsg = array_merge($payload, [
            'event' => $action,
            'action' => $action,
            'type' => $action,
            'data' => $payload,
        ]);
        $this->broadcastToRoom($roomId, $roomMsg);

        // Alias for clients listening only for mic_status
        $statusMsg = array_merge($payload, [
            'event' => 'mic_status',
            'action' => 'mic_status',
            'type' => 'mic_status',
            'data' => array_merge($payload, ['action' => $action, 'event' => $action]),
        ]);
        $this->broadcastToRoom($roomId, $statusMsg);

        echo "🎤 mic broadcast room={$roomId} user={$broadcastUserId} seat={$seatNumber} muted={$isMuted} action={$action}\n";

        $this->sendSuccess($conn, 'Mic status updated', [
            'room_id' => $roomId,
            'user_id' => $broadcastUserId,
            'seat_number' => $seatNumber > 0 ? $seatNumber : null,
            'is_muted' => $isMuted,
            'action' => $action,
            'event' => $action,
        ]);
    }

    /**
     * Mic theme applied/changed — ACK sender + room-wide broadcast so peers update seat mic frame.
     * Client may send action mic_theme:updated or mic_theme_updated.
     */
    private function handleMicThemeUpdated(ConnectionInterface $conn, $data, $action = 'mic_theme:updated'): void
    {
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        $seatNumber = isset($data['seat_number']) ? (int) $data['seat_number'] : 0;

        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Missing room_id or user_id');
            return;
        }

        $broadcastUserId = $userId;
        if (isset($this->roomSeats[$roomId]) && is_array($this->roomSeats[$roomId])) {
            if (
                $seatNumber > 0
                && !empty($this->roomSeats[$roomId][$seatNumber]['is_occupied'])
                && $this->seatUserMatches($this->roomSeats[$roomId][$seatNumber]['user_id'] ?? null, $userId)
            ) {
                $broadcastUserId = (int) ($this->roomSeats[$roomId][$seatNumber]['user_id'] ?? $userId);
            } else {
                foreach ($this->roomSeats[$roomId] as $sn => $seat) {
                    if (!empty($seat['is_occupied']) && $this->seatUserMatches($seat['user_id'] ?? null, $userId)) {
                        $broadcastUserId = (int) ($seat['user_id'] ?? $userId);
                        if ($seatNumber <= 0) {
                            $seatNumber = (int) $sn;
                        }
                        break;
                    }
                }
            }
        }

        $themeId = $data['theme_id'] ?? ($data['mic_theme_id'] ?? null);
        $themeKey = $data['theme_key'] ?? ($data['mic_theme_key'] ?? null);
        $themeUrl = $data['theme_url'] ?? ($data['mic_theme_url'] ?? ($data['theme_file'] ?? null));
        $previewUrl = $data['preview_url'] ?? ($data['mic_theme_preview_url'] ?? null);
        $themeName = $data['theme_name'] ?? ($data['name'] ?? null);

        if (is_string($themeUrl) && $themeUrl !== '' && function_exists('mobile_absolutize_url')) {
            $themeUrl = mobile_absolutize_url($themeUrl);
        } elseif (is_string($themeUrl) && $themeUrl !== '') {
            $themeUrl = $this->absoluteAssetUrl($themeUrl);
        }
        if (is_string($previewUrl) && $previewUrl !== '' && function_exists('mobile_absolutize_url')) {
            $previewUrl = mobile_absolutize_url($previewUrl);
        } elseif (is_string($previewUrl) && $previewUrl !== '') {
            $previewUrl = $this->absoluteAssetUrl($previewUrl);
        }

        // Persist on in-memory seat so seats:update carries theme for late joiners this session
        if ($seatNumber > 0 && isset($this->roomSeats[$roomId][$seatNumber])) {
            $this->roomSeats[$roomId][$seatNumber]['mic_theme_id'] = $themeId !== null ? (int) $themeId : null;
            $this->roomSeats[$roomId][$seatNumber]['mic_theme_key'] = $themeKey;
            $this->roomSeats[$roomId][$seatNumber]['mic_theme_url'] = $themeUrl;
            $this->roomSeats[$roomId][$seatNumber]['mic_theme_preview_url'] = $previewUrl;
            $this->roomSeats[$roomId][$seatNumber]['mic_theme_name'] = $themeName;
        }

        $payload = [
            'room_id' => $roomId,
            'user_id' => $broadcastUserId,
            'seat_number' => $seatNumber > 0 ? $seatNumber : null,
            'theme_id' => $themeId !== null ? (int) $themeId : null,
            'mic_theme_id' => $themeId !== null ? (int) $themeId : null,
            'theme_key' => $themeKey,
            'theme_name' => $themeName,
            'theme_url' => $themeUrl,
            'preview_url' => $previewUrl,
            'mic_theme_url' => $themeUrl,
            'mic_theme_preview_url' => $previewUrl,
        ];

        foreach (['mic_theme:updated', 'mic_theme_updated'] as $ev) {
            $msg = array_merge($payload, [
                'event' => $ev,
                'action' => $ev,
                'type' => $ev,
                'data' => $payload,
            ]);
            $this->broadcastToRoom($roomId, $msg);
        }

        echo "🎨 mic_theme broadcast room={$roomId} user={$broadcastUserId} seat={$seatNumber} theme_id=" . ($themeId ?? 'null') . "\n";

        $this->sendSuccess($conn, 'Mic theme updated', array_merge($payload, [
            'action' => 'mic_theme:updated',
            'event' => 'mic_theme:updated',
        ]));
    }

    private function handleSwitchSeat(ConnectionInterface $conn, $data)
    {
        require_once __DIR__ . '/room_seat_switch_helper.php';

        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        $toSeat = (int) ($data['seat_number'] ?? $data['to_seat'] ?? 0);

        if (!$this->validateSeatInputs($roomId, $userId, $toSeat)) {
            $this->sendError($conn, 'Invalid inputs');
            return;
        }

        $kickout_info = $this->checkRoomKickout($userId, $roomId);
        if ($kickout_info) {
            $this->sendError($conn, $kickout_info['message'], ['kickout_info' => $kickout_info]);
            return;
        }

        if ($this->rejectIfAccountBanned($conn, $userId, $roomId)) {
            return;
        }

        if (!isset($this->roomSeats[$roomId])) {
            $this->ensureRoomSeatsSkeleton($roomId);
        }

        $this->checkDatabaseConnection();
        $reqStart = room_seat_request_started();
        $result = room_seat_switch($this->db, $roomId, $userId, $toSeat, null, $reqStart);
        if (!empty($result['busy'])) {
            $this->sendError($conn, 'Seat action in progress, try again');
            return;
        }
        if (!empty($result['superseded'])) {
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $this->sendSeatUpdate($conn, $roomId);
            $this->sendSuccess($conn, 'Seat state refreshed', ['room_id' => $roomId, 'superseded' => true]);
            return;
        }
        if (empty($result['ok'])) {
            $this->sendError($conn, $result['message'] ?? 'Seat switch failed');
            return;
        }

        $fromSeat = (int) $result['from_seat'];
        $toSeat = (int) $result['to_seat'];
        unset($this->seatUserIdCandidatesCache[$userId]);

        $userRow = $result['user'] ?? [];
        $ids = $this->contractUserIds($userId);
        $internalId = (int) ($ids['user_id'] ?? ($userRow['id'] ?? $userId));
        $eventUserId = $internalId > 0 ? $internalId : (int) $userId;
        $userInfo = unique_id_with_display_fields([
            'id' => (int) ($userRow['id'] ?? $internalId),
            'username' => $userRow['username'] ?? '',
            'name' => $userRow['name'] ?? '',
            'profile_url' => $userRow['profile_url'] ?? null,
            'unique_user_id' => $ids['unique_user_id'] ?? ($userRow['unique_user_id'] ?? ''),
        ], $this->db);
        if (!empty($userInfo['profile_url']) && function_exists('mobile_absolutize_url')) {
            @require_once __DIR__ . '/mobile_api_compat_helper.php';
            $userInfo['profile_url'] = mobile_absolutize_url($userInfo['profile_url']);
        }

        $this->markRoomSeatsMutated((int) $roomId);
        $this->ensureRoomSeatsSkeleton($roomId);
        $this->applySeatSwitchInMemory($roomId, $eventUserId, $userInfo, $fromSeat, $toSeat);

        $this->sendSuccess($conn, 'Seat switched successfully', $this->seatActionSuccessData($roomId, [
            'room_id' => $roomId,
            'user_id' => $eventUserId,
            'unique_user_id' => $ids['unique_user_id'],
            'from_seat' => $fromSeat,
            'to_seat' => $toSeat,
            'seat_number' => $toSeat,
        ]));

        $this->publishSeatSwitchToRoom($conn, $roomId, $eventUserId, $fromSeat, $toSeat, $userInfo);
    }

    /**
     * Peers get seat:switched (animation only) + one seats:update.
     * Actor gets the same seats:update (no double nested seats / no bounce).
     */
    private function publishSeatSwitchToRoom(ConnectionInterface $conn, $roomId, $userId, $fromSeat, $toSeat, array $userInfo): void
    {
        $username = $userInfo['username'] ?? '';
        $name = $userInfo['name'] ?? '';
        $profileUrl = $userInfo['profile_url'] ?? null;
        $ids = $this->contractUserIds($userId);

        $switchedEvent = [
            'event' => 'seat:switched',
            'data' => [
                'room_id' => (int) $roomId,
                'user_id' => (int) ($ids['user_id'] ?? $userId),
                'unique_user_id' => $ids['unique_user_id'],
                'username' => $username,
                'user_name' => $name,
                'profile_url' => $profileUrl,
                'from_seat' => (int) $fromSeat,
                'to_seat' => (int) $toSeat,
                'seat_number' => (int) $toSeat,
                'reason' => 'switch',
            ],
        ];
        // Animation for peers only (actor already applied locally via sendSuccess)
        $this->broadcastToRoom($roomId, $switchedEvent, $conn, $userId);
        $this->markSeatOccupancySent((int) $roomId);
        $this->markRecentSwitchBroadcast((int) $roomId, (int) $userId, (int) $fromSeat, (int) $toSeat);
    }

    private function switchBroadcastKey(int $roomId, int $userId, int $fromSeat, int $toSeat): string
    {
        return $roomId . ':' . $userId . ':' . $fromSeat . ':' . $toSeat;
    }

    private function markRecentSwitchBroadcast(int $roomId, int $userId, int $fromSeat, int $toSeat): void
    {
        $this->recentSwitchBroadcastAt[$this->switchBroadcastKey($roomId, $userId, $fromSeat, $toSeat)] = microtime(true);
        // prune old
        $now = microtime(true);
        foreach ($this->recentSwitchBroadcastAt as $k => $at) {
            if (($now - (float) $at) > 5) {
                unset($this->recentSwitchBroadcastAt[$k]);
            }
        }
    }

    private function wasRecentSwitchBroadcast(int $roomId, int $userId, int $fromSeat, int $toSeat, float $withinSec = 2.0): bool
    {
        $key = $this->switchBroadcastKey($roomId, $userId, $fromSeat, $toSeat);
        if (!isset($this->recentSwitchBroadcastAt[$key])) {
            return false;
        }
        return (microtime(true) - (float) $this->recentSwitchBroadcastAt[$key]) < $withinSec;
    }

    private function seatActionSuccessData($roomId, array $extra = []): array
    {
        $payload = $this->buildSeatsPayload($roomId);
        if ($payload === null) {
            return array_merge(['room_id' => (int) $roomId], $extra);
        }
        return array_merge($payload['data'], $extra);
    }

    private function applySeatSwitchInMemory($roomId, $userId, array $userInfo, $fromSeat, $toSeat): void
    {
        $this->ensureRoomSeatsSkeleton($roomId);

        if (isset($this->roomSeats[$roomId][$fromSeat])) {
            $carryReceiving = (float) ($this->roomSeats[$roomId][$fromSeat]['receiving_value'] ?? 0);
            $this->roomSeats[$roomId][$fromSeat]['is_occupied'] = false;
            $this->roomSeats[$roomId][$fromSeat]['user_id'] = null;
            $this->roomSeats[$roomId][$fromSeat]['unique_user_id'] = null;
            $this->roomSeats[$roomId][$fromSeat]['username'] = null;
            $this->roomSeats[$roomId][$fromSeat]['name'] = null;
            $this->roomSeats[$roomId][$fromSeat]['profile_url'] = null;
            $this->roomSeats[$roomId][$fromSeat]['occupied_at'] = null;
            $this->roomSeats[$roomId][$fromSeat]['receiving_value'] = 0;
        } else {
            $carryReceiving = 0.0;
        }

        if (!isset($this->roomSeats[$roomId][$toSeat])) {
            $this->roomSeats[$roomId][$toSeat] = $this->emptyInMemorySeat((int) $toSeat);
        }

        $uniqueRaw = (string) ($userInfo['unique_user_id'] ?? '');
        $this->roomSeats[$roomId][$toSeat]['is_occupied'] = true;
        $this->roomSeats[$roomId][$toSeat]['user_id'] = $userId;
        $this->roomSeats[$roomId][$toSeat]['unique_user_id'] = $uniqueRaw !== '' ? $uniqueRaw : null;
        $this->roomSeats[$roomId][$toSeat]['username'] = $userInfo['username'] ?? null;
        $this->roomSeats[$roomId][$toSeat]['name'] = $userInfo['name'] ?? null;
        $this->roomSeats[$roomId][$toSeat]['profile_url'] = $userInfo['profile_url'] ?? null;
        $this->roomSeats[$roomId][$toSeat]['occupied_at'] = date('Y-m-d H:i:s');
        $this->roomSeats[$roomId][$toSeat]['receiving_value'] = $carryReceiving;
        $this->roomSeats[$roomId][$toSeat]['is_reserved'] = false;
    }

    private function applySeatOccupiedInMemory($roomId, $userId, array $userInfo, $toSeat): void
    {
        $this->ensureRoomSeatsSkeleton($roomId);
        if (!isset($this->roomSeats[$roomId][$toSeat])) {
            $this->roomSeats[$roomId][$toSeat] = $this->emptyInMemorySeat((int) $toSeat);
        }
        $this->roomSeats[$roomId][$toSeat]['is_occupied'] = true;
        $this->roomSeats[$roomId][$toSeat]['user_id'] = $userId;
        $uniqueRaw = (string) ($userInfo['unique_user_id'] ?? '');
        $this->roomSeats[$roomId][$toSeat]['unique_user_id'] = $uniqueRaw !== '' ? $uniqueRaw : null;
        $this->roomSeats[$roomId][$toSeat]['username'] = $userInfo['username'] ?? null;
        $this->roomSeats[$roomId][$toSeat]['name'] = $userInfo['name'] ?? null;
        $this->roomSeats[$roomId][$toSeat]['profile_url'] = $userInfo['profile_url'] ?? null;
        $this->roomSeats[$roomId][$toSeat]['occupied_at'] = date('Y-m-d H:i:s');
        $this->roomSeats[$roomId][$toSeat]['receiving_value'] = 0;
        $this->roomSeats[$roomId][$toSeat]['is_reserved'] = false;
    }

    private function handleLeaveRoom(ConnectionInterface $conn, $data)
    {
        require_once __DIR__ . '/room_seat_switch_helper.php';

        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Invalid room_id or user_id');
            return;
        }

        $vacateResult = room_seat_vacate_user($this->db, $roomId, $userId);
        $seatNumber = 0;
        if (!empty($vacateResult['ok'])) {
            $seatNumber = (int) ($vacateResult['seat_number'] ?? 0);
            if (isset($this->roomSeats[$roomId][$seatNumber])) {
                $this->roomSeats[$roomId][$seatNumber]['is_occupied'] = false;
                $this->roomSeats[$roomId][$seatNumber]['user_id'] = null;
                $this->roomSeats[$roomId][$seatNumber]['username'] = null;
                $this->roomSeats[$roomId][$seatNumber]['name'] = null;
                $this->roomSeats[$roomId][$seatNumber]['profile_url'] = null;
                $this->roomSeats[$roomId][$seatNumber]['occupied_at'] = null;
                $this->roomSeats[$roomId][$seatNumber]['receiving_value'] = 0;
            }
        }

        $leaveIds = $this->contractUserIds($userId);
        $this->sendSuccess($conn, 'Left room successfully', array_merge([
            'room_id' => $roomId,
            'seat_vacated' => !empty($vacateResult['ok']),
            'seat_number' => $seatNumber,
        ], $leaveIds));

        $this->cancelPendingOffline($roomId, $userId);
        $this->cancelPendingSpamVacate($roomId, $userId);
        if ($this->db instanceof mysqli && function_exists('mic_invite_cancel_for_user')) {
            mic_invite_cancel_for_user($this->db, $roomId, $userId, 'left_room');
        }
        $connId = $this->getConnectionId($conn);
        $this->forgetUserConnection($connId);
        if (!$this->userHasActiveConnection($roomId, $userId)) {
            $this->removeUserFromRoomParticipants($roomId, $userId);
            if ($this->db instanceof mysqli) {
                require_once __DIR__ . '/user_room_presence_helper.php';
                user_room_presence_clear($this->db, $userId, true);
            }
        }
        $this->publishHotParticipantCount($roomId);

        if ($seatNumber > 0) {
            $this->broadcastToRoom($roomId, [
                'event' => 'seat:vacated',
                'data' => array_merge([
                    'room_id' => $roomId,
                    'seat_number' => $seatNumber,
                    'reason' => 'left_room',
                ], $leaveIds),
            ], $conn);
            $this->ensureRoomSeatsFresh($roomId, true);
            $this->broadcastRoomSeatsUpdate($roomId, $conn);
        }

        $this->broadcastToRoom($roomId, [
            'event' => 'user:left',
            'data' => array_merge([
                'room_id' => $roomId,
                'reason' => 'left_room',
                'seat_number' => $seatNumber > 0 ? $seatNumber : null,
                'seat_preserved' => false,
            ], $leaveIds),
        ], $conn);

        $this->endMusicSessionIfController($roomId, $userId, 'controller_left');
    }

    private function syncVacatedOtherRooms($userId, $exceptRoomId)
    {
        if (!$this->db) {
            return;
        }
        require_once __DIR__ . '/room_seat_switch_helper.php';
        $cleared = room_seat_vacate_other_rooms($this->db, (int) $userId, (int) $exceptRoomId);
        foreach ($cleared as $item) {
            $otherRoom = (int) $item['room_id'];
            $seatNumber = (int) $item['seat_number'];
            if (isset($this->roomSeats[$otherRoom][$seatNumber])) {
                $this->roomSeats[$otherRoom][$seatNumber]['is_occupied'] = false;
                $this->roomSeats[$otherRoom][$seatNumber]['user_id'] = null;
                $this->roomSeats[$otherRoom][$seatNumber]['username'] = null;
                $this->roomSeats[$otherRoom][$seatNumber]['name'] = null;
                $this->roomSeats[$otherRoom][$seatNumber]['profile_url'] = null;
                $this->roomSeats[$otherRoom][$seatNumber]['occupied_at'] = null;
                $this->roomSeats[$otherRoom][$seatNumber]['receiving_value'] = 0;
            }
            $this->broadcastToRoom($otherRoom, [
                'event' => 'seat:vacated',
                'data' => [
                    'room_id' => $otherRoom,
                    'seat_number' => $seatNumber,
                    'user_id' => (int) $userId,
                    'reason' => 'moved_room',
                ],
            ]);
        }
    }

    private function handlePushEvent(ConnectionInterface $conn, $data)
    {
        require_once __DIR__ . '/websocket_push_helper.php';
        $token = (string) ($data['token'] ?? '');
        if ($token !== ws_internal_token()) {
            $this->sendError($conn, 'Unauthorized');
            return;
        }

        $event = (string) ($data['event'] ?? '');
        $payload = is_array($data['data'] ?? null) ? $data['data'] : [];
        $roomId = (int) ($payload['room_id'] ?? $data['room_id'] ?? 0);
        $targetUserId = (int) ($payload['user_id'] ?? 0);

        if ($roomId <= 0) {
            $this->sendError($conn, 'room_id is required');
            return;
        }

        if ($event === 'gift_sent') {
            $event = 'gift:sent';
        }
        if ($event === 'gift:sent' || $event === 'lucky_gift:result' || $event === 'lucky_gift:spin') {
            require_once __DIR__ . '/gift_broadcast_helper.php';
            if ($this->db instanceof mysqli) {
                $payload = gift_broadcast_enrich_payload($this->db, $payload);
                $frame = gift_broadcast_ws_envelope($event, $payload);
            } else {
                $frame = gift_broadcast_ws_envelope($event, $payload) ?? array_merge($payload, ['event' => $event, 'data' => $payload]);
            }
            if ($frame) {
                $frame['room_id'] = $roomId;
                if (isset($frame['data']) && is_array($frame['data'])) {
                    $frame['data']['room_id'] = $roomId;
                }
                $this->broadcastToRoom($roomId, $frame);
            }
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => (bool) $frame, 'event' => $event, 'room_id' => $roomId],
            ]));
            return;
        }

        if (strpos($event, 'mic_invite') === 0) {
            $payload['action'] = $event;
            $payload['room_id'] = $roomId;
            $msg = array_merge($payload, [
                'event' => $event,
                'action' => $event,
                'data' => $payload,
            ]);
            $invitee = (int) ($payload['invited_user_id'] ?? $payload['user_id'] ?? 0);
            $inviter = (int) ($payload['inviter_user_id'] ?? 0);
            if (($event === 'mic_invite' || $event === 'mic_invite_expired') && $invitee > 0) {
                $this->sendPrivateToUser($roomId, $invitee, $msg);
            }
            if (($event === 'mic_invite_declined' || $event === 'mic_invite_accepted') && $inviter > 0) {
                $this->sendPrivateToUser($roomId, $inviter, $msg);
            }
            $this->broadcastToRoom($roomId, $msg);
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'room:admin_added' || $event === 'room:admin_removed') {
            $uid = (int) ($payload['target_user_id'] ?? $payload['user_id'] ?? 0);
            $msg = array_merge($payload, [
                'event' => $event,
                'room_id' => $roomId,
                'target_user_id' => $uid,
            ]);
            if ($uid > 0 && !empty($payload['powers'])) {
                $this->sendPrivateToUser($roomId, $uid, $msg);
            }
            $this->broadcastToRoom($roomId, $msg);
            if (!isset($this->roomSeats[$roomId])) {
                $this->initializeRoomSeats($roomId);
            }
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $this->broadcastRoomSeatsUpdate($roomId);
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'room:chat_cleared') {
            $msg = array_merge($payload, [
                'event' => 'room:chat_cleared',
                'room_id' => $roomId,
                'cleared_by' => (int) ($payload['cleared_by'] ?? 0),
                'chat_cleared' => true,
                'data' => array_merge($payload, [
                    'room_id' => $roomId,
                    'chat_cleared' => true,
                ]),
            ]);
            $this->broadcastToRoom($roomId, $msg);
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'seat:locked' || $event === 'seat:unlocked') {
            $msg = array_merge($payload, [
                'event' => $event,
                'room_id' => $roomId,
                'seat_number' => (int) ($payload['seat_number'] ?? 0),
                'is_locked' => !empty($payload['is_locked']),
                'locked_by_user_id' => $payload['locked_by_user_id'] ?? null,
            ]);
            $this->broadcastToRoom($roomId, $msg);
            if (!isset($this->roomSeats[$roomId])) {
                $this->initializeRoomSeats($roomId);
            }
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $this->broadcastRoomSeatsUpdate($roomId);
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'system:message') {
            $msg = array_merge($payload, [
                'event' => 'system:message',
                'room_id' => $roomId,
                'data' => array_merge($payload, ['room_id' => $roomId]),
            ]);
            $this->broadcastToRoom($roomId, $msg);
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'voice_engine_changed') {
            $engine = strtolower(trim((string) ($payload['voice_engine'] ?? $payload['to_engine'] ?? 'livekit')));
            if ($engine !== 'livekit') {
                $engine = 'zego';
            }
            $msg = array_merge($payload, [
                'event' => 'voice_engine_changed',
                'room_id' => $roomId,
                'voice_engine' => $engine,
                'use_livekit' => $engine === 'livekit',
                'reason' => (string) ($payload['reason'] ?? 'zego_minutes_exhausted'),
                'from_engine' => $payload['from_engine'] ?? null,
                'to_engine' => $payload['to_engine'] ?? $engine,
                'timestamp' => $payload['timestamp'] ?? date('c'),
                'data' => array_merge($payload, [
                    'room_id' => $roomId,
                    'voice_engine' => $engine,
                    'use_livekit' => $engine === 'livekit',
                ]),
            ]);
            $this->broadcastToRoom($roomId, $msg);
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'mic_count_changed') {
            $newCount = (int) ($payload['mic_count'] ?? $payload['seat_count'] ?? 0);
            if ($newCount > 0) {
                $this->reinitRoomSeatsForMicCount($roomId, $newCount);
            } else {
                if (!isset($this->roomSeats[$roomId])) {
                    $this->initializeRoomSeats($roomId);
                }
                $this->hydrateRoomSeatsFromDatabase($roomId);
            }
            $this->broadcastToRoom($roomId, [
                'event' => 'mic_count_changed',
                'data' => $payload,
            ]);
            $seatsPayload = $this->buildSeatsPayload($roomId);
            if ($seatsPayload !== null) {
                $this->broadcastToRoom($roomId, $seatsPayload);
            }
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'seats:update') {
            $mutatedAt = (float) ($this->seatMutationAt[$roomId] ?? 0);
            if ($mutatedAt > 0 && (microtime(true) - $mutatedAt) < 2.0) {
                $conn->send(json_encode([
                    'status' => 'success',
                    'event' => 'push_ack',
                    'data' => ['broadcasted' => false, 'event' => $event, 'deduped' => true],
                ]));
                return;
            }
            if (!isset($this->roomSeats[$roomId])) {
                $this->initializeRoomSeats($roomId);
            }
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $snapshotPayload = $this->buildSeatsPayload($roomId);
            if ($snapshotPayload === null) {
                $conn->send(json_encode([
                    'status' => 'success',
                    'event' => 'push_ack',
                    'data' => ['broadcasted' => false, 'event' => $event, 'skipped_empty' => true],
                ]));
                return;
            }
            $this->broadcastToRoom($roomId, $snapshotPayload);
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'seat:switched' || $event === 'seat:vacated') {
            $pushSeat = (int) ($payload['to_seat'] ?? $payload['seat_number'] ?? 0);
            $pushFrom = (int) ($payload['from_seat'] ?? 0);
            $pushUid = (int) ($payload['user_id'] ?? $payload['unique_user_id'] ?? 0);

            // WS path already fan-out within last 2s — skip HTTP duplicate (stops switch flicker)
            if (
                $event === 'seat:switched' && $pushUid > 0 && $pushSeat > 0
                && $this->wasRecentSwitchBroadcast($roomId, $pushUid, $pushFrom, $pushSeat, 2.0)
            ) {
                $conn->send(json_encode([
                    'status' => 'success',
                    'event' => 'push_ack',
                    'data' => ['broadcasted' => false, 'event' => $event, 'deduped' => true],
                ]));
                return;
            }

            if (!isset($payload['reason']) || $payload['reason'] === '') {
                $payload['reason'] = $event === 'seat:switched' ? 'switch' : 'server_push';
            }
            if ($event === 'seat:switched' && empty($payload['seat_number']) && !empty($payload['to_seat'])) {
                $payload['seat_number'] = (int) $payload['to_seat'];
            }

            if (!isset($this->roomSeats[$roomId])) {
                $this->initializeRoomSeats($roomId);
            }
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $snapshotPayload = $this->buildSeatsPayload($roomId);
            if ($pushUid > 0) {
                $payload = array_merge($payload, $this->contractUserIds($pushUid));
            }
            unset($payload['seats']);

            if ($event === 'seat:switched') {
                $this->broadcastToRoom($roomId, [
                    'event' => $event,
                    'data' => $payload,
                ], null, $pushUid > 0 ? $pushUid : null);
                if ($snapshotPayload !== null) {
                    $this->broadcastToRoom($roomId, $snapshotPayload, null, null);
                }
                $this->markRecentSwitchBroadcast($roomId, $pushUid, $pushFrom, $pushSeat);
            } else {
                $vacateReason = strtolower(trim((string) ($payload['reason'] ?? '')));
                $forceMicRemove = in_array($vacateReason, ['force_remove', 'force_remove_mic', 'admin_remove', 'remove_mic'], true);
                $vacatedMsg = array_merge($payload, [
                    'event' => $event,
                    'room_id' => $roomId,
                    'seat_number' => (int) ($payload['seat_number'] ?? 0),
                    'reason' => (string) ($payload['reason'] ?? 'server_push'),
                    'data' => $payload,
                ]);
                if (!empty($payload['removed_by'])) {
                    $vacatedMsg['removed_by'] = (int) $payload['removed_by'];
                }
                if (!empty($payload['actor_user_id'])) {
                    $vacatedMsg['actor_user_id'] = (int) $payload['actor_user_id'];
                }
                $this->broadcastToRoom($roomId, $vacatedMsg, null, $forceMicRemove ? null : ($pushUid > 0 ? $pushUid : null));
                if ($snapshotPayload !== null) {
                    $this->broadcastToRoom($roomId, $snapshotPayload, null, null);
                }
            }
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if (!isset($this->roomSeats[$roomId])) {
            $this->initializeRoomSeats($roomId);
        }
        $this->hydrateRoomSeatsFromDatabase($roomId);

        if (($event === 'user:kicked' || $event === 'kicked') && $targetUserId > 0) {
            $action = (string) ($payload['action'] ?? 'kick');
            $reason = $action === 'block' ? 'blocked' : 'kicked';
            $fromSeat = $this->clearUserSeatInMemory($roomId, $targetUserId);
            if ($fromSeat !== null) {
                $payload['from_seat'] = $fromSeat;
                $this->broadcastToRoom($roomId, [
                    'event' => 'seat:vacated',
                    'data' => [
                        'room_id' => $roomId,
                        'seat_number' => $fromSeat,
                        'user_id' => $targetUserId,
                        'reason' => $reason,
                    ],
                ]);
            }

            $kickPayload = array_merge([
                'type' => 'user:kicked',
                'room_id' => $roomId,
                'user_id' => $targetUserId,
                'action' => $action,
            ], $payload);

            $this->broadcastToRoom($roomId, [
                'event' => 'user:kicked',
                'data' => $kickPayload,
            ]);
            $this->broadcastToRoom($roomId, [
                'event' => 'kicked',
                'data' => $kickPayload,
            ]);

            $this->broadcastToRoom($roomId, [
                'event' => 'user:left',
                'data' => array_merge([
                    'room_id' => $roomId,
                    'reason' => $reason,
                ], $this->contractUserIds($targetUserId)),
            ]);

            $this->broadcastCanonicalSeatsUpdate($roomId);
            $this->disconnectUserFromRoom($roomId, $targetUserId, $kickPayload);
            $this->removeUserFromRoomParticipants($roomId, $targetUserId);
            if ($this->db instanceof mysqli && function_exists('mic_invite_cancel_for_user')) {
                mic_invite_cancel_for_user($this->db, $roomId, $targetUserId, 'left_room');
            }
            $this->publishHotParticipantCount($roomId);
        } else {
            $this->broadcastToRoom($roomId, [
                'event' => $event,
                'data' => $payload,
            ]);
        }

        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'push_ack',
            'data' => ['broadcasted' => true, 'event' => $event],
        ]));
    }

    /**
     * Batch internal push — one handshake, many room broadcasts.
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

        $defaultRoomId = (int) ($data['room_id'] ?? 0);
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
            $roomId = (int) ($ev['room_id'] ?? $payload['room_id'] ?? $defaultRoomId);
            if ($roomId <= 0) {
                continue;
            }
            $eventName = $event;
            if ($eventName === 'gift_sent') {
                $eventName = 'gift:sent';
            }
            if ($eventName === 'gift:sent' || $eventName === 'lucky_gift:result' || $eventName === 'lucky_gift:spin') {
                require_once __DIR__ . '/gift_broadcast_helper.php';
                if ($this->db instanceof mysqli) {
                    $payload = gift_broadcast_enrich_payload($this->db, $payload);
                    $frame = gift_broadcast_ws_envelope($eventName, $payload);
                } else {
                    $frame = gift_broadcast_ws_envelope($eventName, $payload) ?? array_merge($payload, ['event' => $eventName, 'data' => $payload]);
                }
                if ($frame) {
                    $frame['room_id'] = $roomId;
                    if (isset($frame['data']) && is_array($frame['data'])) {
                        $frame['data']['room_id'] = $roomId;
                    }
                    $this->broadcastToRoom($roomId, $frame);
                    $count++;
                }
                continue;
            }
            if ($event === 'room:admin_added' || $event === 'room:admin_removed') {
                $uid = (int) ($payload['target_user_id'] ?? $payload['user_id'] ?? 0);
                $msg = array_merge($payload, [
                    'event' => $event,
                    'room_id' => $roomId,
                    'target_user_id' => $uid,
                ]);
                $this->broadcastToRoom($roomId, $msg);
                if (!isset($this->roomSeats[$roomId])) {
                    $this->initializeRoomSeats($roomId);
                }
                $this->hydrateRoomSeatsFromDatabase($roomId);
                $this->broadcastRoomSeatsUpdate($roomId);
                $count++;
                continue;
            }
            if ($event === 'room:chat_cleared') {
                $msg = array_merge($payload, [
                    'event' => 'room:chat_cleared',
                    'room_id' => $roomId,
                    'cleared_by' => (int) ($payload['cleared_by'] ?? 0),
                    'chat_cleared' => true,
                    'data' => array_merge($payload, [
                        'room_id' => $roomId,
                        'chat_cleared' => true,
                    ]),
                ]);
                $this->broadcastToRoom($roomId, $msg);
                $count++;
                continue;
            }
            if ($event === 'seat:locked' || $event === 'seat:unlocked' || $event === 'system:message') {
                $msg = array_merge($payload, [
                    'event' => $event,
                    'room_id' => $roomId,
                    'data' => array_merge($payload, ['room_id' => $roomId]),
                ]);
                $this->broadcastToRoom($roomId, $msg);
                if ($event === 'seat:locked' || $event === 'seat:unlocked') {
                    if (!isset($this->roomSeats[$roomId])) {
                        $this->initializeRoomSeats($roomId);
                    }
                    $this->hydrateRoomSeatsFromDatabase($roomId);
                    $this->broadcastRoomSeatsUpdate($roomId);
                }
                $count++;
                continue;
            }
            if (!isset($this->roomSeats[$roomId])) {
                $this->initializeRoomSeats($roomId);
            }
            $this->broadcastToRoom($roomId, [
                'event' => $event,
                'data' => $payload,
            ]);
            $count++;
        }

        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'push_ack',
            'data' => ['broadcasted' => true, 'count' => $count],
        ]));
    }

    private function buildSeatsSnapshot($roomId)
    {
        $this->ensureRoomSeatsFresh((int) $roomId, true);
        $payload = $this->buildSeatsPayload($roomId);
        return $payload !== null ? $payload['data'] : null;
    }

    private function broadcastCanonicalSeatsUpdate(int $roomId, $excludeConn = null, $excludeUserId = null): void
    {
        $payload = $this->buildSeatsPayload($roomId);
        if ($payload === null) {
            return;
        }
        $this->broadcastToRoom($roomId, $payload, $excludeConn, $excludeUserId);
    }

    private function getRoomMicMax($roomId, int $override = 0): int
    {
        if ($override > 0) {
            return max(1, min(30, $override));
        }
        $roomId = (int) $roomId;
        $now = microtime(true);
        if (isset($this->roomMicMaxCache[$roomId])) {
            $age = $now - (float) ($this->roomMicMaxCacheAt[$roomId] ?? 0);
            if ($age <= $this->roomMicMaxCacheTtl) {
                return (int) $this->roomMicMaxCache[$roomId];
            }
            unset($this->roomMicMaxCache[$roomId], $this->roomMicMaxCacheAt[$roomId]);
        }
        $max = 20;
        $this->checkDatabaseConnection();
        if ($this->db) {
            if (!function_exists('room_mic_get_room_max_seats')) {
                require_once __DIR__ . '/room_mic_seat_helpers.php';
            }
            if (function_exists('room_mic_get_room_max_seats')) {
                $max = room_mic_get_room_max_seats($this->db, (int) $roomId);
            } else {
                $stmt = $this->db->prepare('SELECT max_mic_seats FROM rooms WHERE id = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('i', $roomId);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($row && (int) ($row['max_mic_seats'] ?? 0) > 0) {
                        $max = (int) $row['max_mic_seats'];
                    }
                }
            }
        }
        $max = max(1, min(30, $max));
        $this->roomMicMaxCache[$roomId] = $max;
        $this->roomMicMaxCacheAt[$roomId] = $now;
        return $max;
    }

    private function reinitRoomSeatsForMicCount($roomId, int $micCount): void
    {
        $micCount = max(1, min(30, $micCount));
        $this->roomMicMaxCache[$roomId] = $micCount;
        $this->roomMicMaxCacheAt[$roomId] = microtime(true);
        $this->roomSeats[$roomId] = [];
        for ($i = 1; $i <= $micCount; $i++) {
            $this->roomSeats[$roomId][$i] = $this->emptyInMemorySeat($i);
        }
        $this->hydrateRoomSeatsFromDatabase($roomId);
    }

    private function broadcastSeatSwitch($roomId, $userId, array $userInfo, $fromSeat, $toSeat, array $seatsPayload)
    {
        $this->broadcastToRoom($roomId, [
            'event' => 'seat:switched',
            'data' => [
                'room_id' => $roomId,
                'user_id' => $userId,
                'username' => $userInfo['username'] ?? '',
                'user_name' => $userInfo['name'] ?? '',
                'profile_url' => $userInfo['profile_url'] ?? null,
                'from_seat' => $fromSeat,
                'to_seat' => $toSeat,
                'seats' => $seatsPayload['seats'],
            ],
        ]);

        $this->broadcastToRoom($roomId, [
            'event' => 'seat:vacated',
            'data' => [
                'room_id' => $roomId,
                'seat_number' => $fromSeat,
                'user_id' => $userId,
                'reason' => 'switch',
            ],
        ]);

        $this->broadcastToRoom($roomId, [
            'event' => 'seat:occupied',
            'data' => [
                'room_id' => $roomId,
                'seat_number' => $toSeat,
                'user_id' => $userId,
                'username' => $userInfo['username'] ?? '',
                'user_name' => $userInfo['name'] ?? '',
                'profile_url' => $userInfo['profile_url'] ?? null,
                'reason' => 'switch',
            ],
        ]);

        $this->broadcastToRoom($roomId, [
            'event' => 'seats:update',
            'data' => $seatsPayload,
        ]);
    }

    private function clearUserSeatInMemory($roomId, $userId)
    {
        if (!isset($this->roomSeats[$roomId])) {
            return null;
        }
        foreach ($this->roomSeats[$roomId] as $seatNumber => &$seat) {
            if (!empty($seat['is_occupied']) && $this->seatUserMatches($seat['user_id'], $userId)) {
                $seat['is_occupied'] = false;
                $seat['user_id'] = null;
                $seat['unique_user_id'] = null;
                $seat['username'] = null;
                $seat['name'] = null;
                $seat['profile_url'] = null;
                $seat['occupied_at'] = null;
                $seat['receiving_value'] = 0;
                return (int) $seatNumber;
            }
        }
        return null;
    }

    private function disconnectUserFromRoom($roomId, $userId, array $payload = [])
    {
        foreach ($this->userConnections as $connId => $userInfo) {
            if (
                (int) ($userInfo['room_id'] ?? 0) === (int) $roomId
                && $this->seatUserMatches($userInfo['user_id'] ?? null, $userId)
                && !empty($userInfo['connection'])
            ) {
                try {
                    $userInfo['connection']->send(json_encode([
                        'event' => 'user:kicked',
                        'status' => 'error',
                        'message' => $payload['message'] ?? 'You were removed from this room',
                        'data' => $payload,
                    ]));
                    $userInfo['connection']->send(json_encode([
                        'event' => 'kicked',
                        'status' => 'error',
                        'message' => $payload['message'] ?? 'You were removed from this room',
                        'data' => $payload,
                    ]));
                } catch (Exception $e) {
                    // ignore
                }
                $this->forgetUserConnection($connId);
            }
        }
    }

    // ==================== EXISTING METHODS (Keep as is) ====================

    private function resolveSeatUserRef($ref): int
    {
        $ref = (int) $ref;
        if ($ref <= 0 || !$this->db) {
            return $ref;
        }
        if (function_exists('unique_id_resolve_user_id')) {
            $resolved = unique_id_resolve_user_id($this->db, $ref);
            if ($resolved > 0) {
                return $resolved;
            }
        }
        return $ref;
    }

    private function buildForceVacatedEvent(int $roomId, int $seatNumber, int $userId, string $reason, int $actorId): array
    {
        $ids = $this->contractUserIds($userId);
        $data = array_merge([
            'room_id' => $roomId,
            'seat_number' => $seatNumber,
            'target_user_id' => $ids['user_id'],
            'reason' => $reason,
        ], $ids);
        if ($actorId > 0) {
            $actorIds = $this->contractUserIds($actorId);
            $data['removed_by'] = $actorIds['user_id'];
            $data['actor_user_id'] = $actorIds['user_id'];
            $data['actor_unique_user_id'] = $actorIds['unique_user_id'];
        }
        return array_merge($data, [
            'event' => 'seat:vacated',
            'data' => $data,
        ]);
    }

    private function handleVacateSeat(ConnectionInterface $conn, $data, $action = 'vacate_seat')
    {
        require_once __DIR__ . '/room_seat_switch_helper.php';
        require_once __DIR__ . '/room_moderation_helpers.php';

        $data = $this->flattenSeatPayload(is_array($data) ? $data : []);

        $roomId = (int) ($data['room_id'] ?? 0);
        $payloadUserId = (int) ($data['user_id'] ?? 0);
        $targetRef = (int) ($data['target_user_id'] ?? 0);
        $actorRef = (int) ($data['actor_user_id'] ?? $data['removed_by'] ?? 0);
        $reason = strtolower(trim((string) ($data['reason'] ?? '')));
        $requestedSeat = (int) ($data['seat_number'] ?? 0);

        $connId = $this->getConnectionId($conn);
        $connUserId = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
        if ($actorRef <= 0) {
            $actorRef = $connUserId;
        }
        if ($targetRef <= 0) {
            $targetRef = $payloadUserId;
        }

        $forceReasons = ['force_remove', 'force_remove_mic', 'admin_remove', 'remove_mic'];
        $isForce = in_array($reason, $forceReasons, true)
            || ($actorRef > 0 && $targetRef > 0 && $actorRef !== $targetRef);

        $userId = $isForce ? $targetRef : $payloadUserId;
        if ($isForce) {
            $reason = 'force_remove';
        } elseif ($reason === '') {
            $reason = 'user_left';
        }

        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Invalid room_id or user_id');
            return;
        }

        // Client echo after admin force_remove must not rebroadcast user_left to the room.
        if (!$isForce && $reason === 'user_left' && $this->wasRecentForceMicRemove($roomId, $userId)) {
            $this->sendSuccess($conn, 'Seat vacated successfully', [
                'room_id' => $roomId,
                'user_id' => $userId,
                'seat_number' => $requestedSeat,
                'already_vacated' => true,
                'reason' => 'force_remove',
                'suppressed_user_left_echo' => true,
            ]);
            return;
        }

        $this->checkDatabaseConnection();
        if (!$this->db) {
            $this->sendError($conn, 'Database unavailable');
            return;
        }

        if ($isForce) {
            $actorInternal = $this->resolveSeatUserRef($actorRef);
            $targetInternal = $this->resolveSeatUserRef($userId);
            if ($actorInternal <= 0 || !isRoomCreatorOrAdmin($this->db, $roomId, $actorInternal)) {
                $this->sendError($conn, 'Only room owner or room admin can remove a user from mic');
                return;
            }
            if ($targetInternal > 0 && isRoomCreator($this->db, $roomId, $targetInternal)) {
                $this->sendError($conn, 'Cannot remove the room owner from mic');
                return;
            }
        }

        // App reconnect spam: vacate_seat + occupy_seat loop. Do not clear the seat.
        if (!$isForce) {
            $data['reason'] = $reason;
            $explicitLeave = in_array($action, ['leave_mic', 'leave_seat'], true)
                || in_array($reason, ['manual', 'user_tap', 'user_leave', 'leave_mic', 'leave_seat'], true)
                || !empty($data['force_vacate'])
                || !empty($data['user_initiated']);
            if (
                !$explicitLeave
                && $this->db instanceof mysqli
                && function_exists('room_seat_vacate_blocked_by_presence_ids')
                && room_seat_vacate_blocked_by_presence_ids($this->db, $userId, $roomId, $data)
            ) {
                echo "🪑 preserve vacate (reconnect burst) user={$userId} room={$roomId} action={$action}\n";
                $this->ackSeatPreserved($conn, $roomId, $userId, $requestedSeat);
                return;
            }
            $spamReasons = ['user_left', 'disconnected', 'connection_closed', 'reconnect', 'join'];
            if (
                !$explicitLeave
                && in_array($reason, $spamReasons, true)
                && $this->userHasActiveConnection($roomId, $userId)
            ) {
                echo "🪑 debounce spam vacate user={$userId} room={$roomId} (still connected)\n";
                $this->scheduleSpamVacate($roomId, $userId, $requestedSeat, $reason);
                $this->ackSeatPreserved($conn, $roomId, $userId, $requestedSeat);
                return;
            }
        }

        $this->cancelPendingSpamVacate($roomId, $userId);
        $reqStart = room_seat_request_started();
        $vacateResult = room_seat_vacate_user($this->db, $roomId, $userId, $reqStart);

        if (!empty($vacateResult['busy'])) {
            $this->sendError($conn, 'Seat action in progress, try again');
            return;
        }

        $alreadyEmpty = empty($vacateResult['ok']) && !room_seat_find_user_seat_row($this->db, $roomId, $userId);
        $vacatedSeat = (int) ($vacateResult['seat_number'] ?? 0);
        if ($vacatedSeat <= 0) {
            $vacatedSeat = $requestedSeat;
        }

        if ($alreadyEmpty) {
            $this->sendSuccess($conn, 'Seat vacated successfully', [
                'room_id' => $roomId,
                'user_id' => $userId,
                'seat_number' => $vacatedSeat,
                'already_vacated' => true,
                'reason' => $reason,
            ]);
            $this->hydrateRoomSeatsFromDatabase($roomId);
            if ($isForce && $vacatedSeat > 0) {
                $this->markForceMicRemoved($roomId, $userId);
                $this->broadcastToRoom($roomId, $this->buildForceVacatedEvent($roomId, $vacatedSeat, $userId, $reason, $actorRef));
                $this->broadcastForceMicSystemMessage($roomId, $actorRef, $userId);
                $this->broadcastRoomSeatsUpdate($roomId);
                $this->endMusicSessionIfController($roomId, $userId, 'controller_unseated');
            } else {
                $this->sendSeatUpdate($conn, $roomId);
            }
            return;
        }

        if (empty($vacateResult['ok'])) {
            $this->sendError($conn, $vacateResult['message'] ?? 'You are not seated in this room');
            return;
        }

        unset($this->seatUserIdCandidatesCache[$userId]);
        unset($this->seatUserIdCandidatesCache[$payloadUserId]);
        $this->markRoomSeatsMutated((int) $roomId);
        $this->clearUserSeatInMemory($roomId, $userId);
        $this->hydrateRoomSeatsFromDatabase($roomId);

        $this->sendSuccess($conn, 'Seat vacated successfully', $this->seatActionSuccessData($roomId, [
            'room_id' => $roomId,
            'seat_number' => $vacatedSeat,
            'user_id' => $userId,
            'reason' => $reason,
            'removed_by' => $isForce ? $actorRef : null,
            'actor_user_id' => $isForce ? $actorRef : null,
        ]));

        if ($vacatedSeat > 0) {
            if ($isForce) {
                $this->markForceMicRemoved($roomId, $userId);
            }
            $this->broadcastToRoom($roomId, $this->buildForceVacatedEvent($roomId, $vacatedSeat, $userId, $reason, $isForce ? $actorRef : 0));
        }
        if ($isForce) {
            $this->broadcastForceMicSystemMessage($roomId, $actorRef, $userId);
        }

        $this->broadcastRoomSeatsUpdate($roomId);
        echo "🔄 User $userId vacated seat $vacatedSeat in room $roomId reason={$reason} (db-first)\n";

        $this->endMusicSessionIfController($roomId, $userId, 'controller_unseated');

        if ($this->db instanceof mysqli) {
            require_once __DIR__ . '/user_room_presence_helper.php';
            // Still in room (audience) unless force-kick also removed participant
            $stillIn = $this->userHasActiveConnection($roomId, $userId)
                || $this->userHasRoomParticipant($roomId, $userId);
            if ($stillIn) {
                user_room_presence_set($this->db, $userId, $roomId, true, false, null, true);
            } else {
                user_room_presence_clear($this->db, $userId, true);
            }
        }
    }

    private function spamVacateKey(int $roomId, int $userId): string
    {
        return $roomId . ':' . $userId;
    }

    private function cancelPendingSpamVacate(int $roomId, int $userId): void
    {
        if ($roomId <= 0 || $userId <= 0) {
            return;
        }
        $ids = [$userId];
        if ($this->db) {
            $candidates = $this->getSeatUserIdCandidates($userId);
            if ($candidates !== []) {
                $ids = $candidates;
            }
        }
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if ($id > 0) {
                unset($this->pendingSpamVacate[$this->spamVacateKey($roomId, $id)]);
            }
        }
    }

    private function scheduleSpamVacate(int $roomId, int $userId, int $seatNumber, string $reason): void
    {
        $key = $this->spamVacateKey($roomId, $userId);
        if (isset($this->pendingSpamVacate[$key])) {
            return;
        }
        $this->pendingSpamVacate[$key] = [
            'room_id' => $roomId,
            'user_id' => $userId,
            'seat_number' => $seatNumber,
            'reason' => $reason,
            'due' => microtime(true) + $this->spamVacateDelaySeconds,
        ];
    }

    private function flushPendingSpamVacates(): void
    {
        if ($this->pendingSpamVacate === []) {
            return;
        }
        $now = microtime(true);
        foreach ($this->pendingSpamVacate as $key => $pending) {
            if ($now < (float) ($pending['due'] ?? 0)) {
                continue;
            }
            unset($this->pendingSpamVacate[$key]);
            $this->commitDebouncedVacate(
                (int) ($pending['room_id'] ?? 0),
                (int) ($pending['user_id'] ?? 0),
                (int) ($pending['seat_number'] ?? 0),
                (string) ($pending['reason'] ?? 'user_left')
            );
        }
    }

    /** Honor a vacate_seat that was not followed by occupy (real leave-mic). */
    private function commitDebouncedVacate(int $roomId, int $userId, int $requestedSeat, string $reason): void
    {
        if ($roomId <= 0 || $userId <= 0) {
            return;
        }
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return;
        }
        $reqStart = room_seat_request_started();
        $vacateResult = room_seat_vacate_user($this->db, $roomId, $userId, $reqStart);
        if (empty($vacateResult['ok'])) {
            return;
        }
        $vacatedSeat = (int) ($vacateResult['seat_number'] ?? 0);
        if ($vacatedSeat <= 0) {
            $vacatedSeat = $requestedSeat;
        }
        unset($this->seatUserIdCandidatesCache[$userId]);
        $this->markRoomSeatsMutated($roomId);
        $this->clearUserSeatInMemory($roomId, $userId);
        $this->hydrateRoomSeatsFromDatabase($roomId);
        if ($vacatedSeat > 0) {
            $this->broadcastToRoom($roomId, $this->buildForceVacatedEvent($roomId, $vacatedSeat, $userId, $reason, 0));
        }
        $this->broadcastRoomSeatsUpdate($roomId);
        $this->endMusicSessionIfController($roomId, $userId, 'controller_unseated');
        echo "🪑 debounce vacate committed user={$userId} room={$roomId} seat={$vacatedSeat}\n";
    }

    private function ackSeatPreserved(ConnectionInterface $conn, int $roomId, int $userId, int $requestedSeat): void
    {
        $seatNo = $requestedSeat;
        if ($this->db && function_exists('room_seat_find_user_seat')) {
            $found = room_seat_find_user_seat($this->db, $roomId, $userId);
            if ($found) {
                $seatNo = (int) $found;
            }
        }
        $this->sendSuccess($conn, 'Seat preserved', [
            'room_id' => $roomId,
            'user_id' => $userId,
            'seat_number' => $seatNo,
            'seat_preserved' => true,
        ]);
    }

    private function markForceMicRemoved(int $roomId, int $userId): void
    {
        if ($roomId > 0 && $userId > 0) {
            $key = $this->forceMicKey($roomId, $userId);
            $this->forceMicBlock[$key] = true;
            $this->forceMicRecentAt[$key] = time();
        }
    }

    private function broadcastForceMicSystemMessage(int $roomId, int $actorRef, int $targetRef): void
    {
        $actor = $this->getUserInfo($actorRef) ?: [];
        $target = $this->getUserInfo($targetRef) ?: [];
        $actorName = (string) ($actor['username'] ?? $actor['name'] ?? 'User');
        $targetName = (string) ($target['username'] ?? $target['name'] ?? 'User');
        $this->broadcastToRoom($roomId, [
            'event' => 'system:message',
            'data' => [
                'room_id' => $roomId,
                'message' => $actorName . ' removed ' . $targetName . ' from the mic',
            ],
        ]);
    }

    private function sendPrivateToUser(int $roomId, int $userId, array $message): void
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $json = json_encode($message, $flags);
        if ($json === false) {
            return;
        }
        foreach ($this->userConnections as $userInfo) {
            if (!empty($userInfo['internal'])) {
                continue;
            }
            if ((int) ($userInfo['room_id'] ?? 0) !== $roomId) {
                continue;
            }
            if (!$this->connectionBelongsToUser($userInfo, $userId) || empty($userInfo['connection'])) {
                continue;
            }
            try {
                $userInfo['connection']->send($json);
            } catch (Exception $e) {
                // ignore
            }
        }
    }

    private function handleGetSeats(ConnectionInterface $conn, $data)
    {
        $roomId = $data['room_id'];
        $this->sendFreshSeatUpdate($conn, $roomId, false);
    }

    private function handleInitializeSeats(ConnectionInterface $conn, $data)
    {
        $roomId = $data['room_id'];
        $this->initializeRoomSeats($roomId);
        $this->sendSeatUpdate($conn, $roomId);
        $this->sendSuccess($conn, 'Seats initialized successfully');
    }

    public function onClose(ConnectionInterface $conn)
    {
        $this->checkDatabaseConnection(); // <--- ADD THIS LINE
        $this->handleUserDisconnect($conn);
        $this->clients->detach($conn);
        $connId = $this->getConnectionId($conn);
        echo "❌ Connection closed: {$connId}\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e)
    {
        $connId = $this->getConnectionId($conn);
        echo "❌ Error for connection {$connId}: {$e->getMessage()}\n";
        echo "Stack trace: " . $e->getTraceAsString() . "\n";
        // Don't close connection immediately, let it try to recover
        try {
            $conn->close();
        } catch (Exception $closeError) {
            echo "⚠️ Error closing connection: " . $closeError->getMessage() . "\n";
        }
    }

    private function getConnectionId(ConnectionInterface $conn)
    {
        return spl_object_hash($conn);
    }

    private function encodeSeatJson($payload): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $json = json_encode($payload, $flags);
        return $json === false ? '{}' : $json;
    }

    /**
     * Run moments/chat-list work after the current occupy/mic messages.
     */
    private function deferCompat(callable $fn): void
    {
        if ($this->loop) {
            $this->loop->addTimer(0.01, $fn);
            return;
        }
        $fn();
    }

    /**
     * App sometimes sends moments/chat list on the seat socket (8083/19083).
     * Handle those here; do not change occupy/voice paths.
     */
    private function handleCompatGetFeed(ConnectionInterface $conn, array $data): void
    {
        require_once __DIR__ . '/posts_moment_helpers.php';
        $this->checkDatabaseConnection();
        $result = posts_moment_load_feed($this->db, $data);
        if (empty($result['ok'])) {
            $this->sendError($conn, (string) ($result['message'] ?? 'Failed to load feed'));
            return;
        }
        $payload = [
            'status' => 'success',
            'event' => 'feed',
            'action' => 'get_feed',
            'message' => 'Feed loaded',
            'data' => [
                'posts' => $result['posts'] ?? [],
                'feed_type' => $result['feed_type'] ?? 'for_you',
                'has_more' => !empty($result['has_more']),
                'limit' => (int) ($result['limit'] ?? 20),
                'offset' => (int) ($result['offset'] ?? 0),
                'pagination' => $result['pagination'] ?? [],
            ],
        ];
        $conn->send($this->encodeSeatJson($payload));
    }

    private function handleCompatGetChatrooms(ConnectionInterface $conn, array $data): void
    {
        $userId = (int) ($data['user_id'] ?? $data['unique_user_id'] ?? 0);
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
            $conn->send($this->encodeSeatJson([
                'status' => 'success',
                'message' => 'Chatrooms retrieved successfully',
                'event' => 'chatrooms:list',
                'data' => [
                    'user_id' => $resolvedUserId,
                    'total_chatrooms' => count($chatrooms),
                    'chatrooms' => $chatrooms,
                ],
            ]));
        } catch (Throwable $e) {
            $this->sendError($conn, 'Failed to fetch chatrooms: ' . $e->getMessage());
        }
    }

    private function handleSendGift(ConnectionInterface $from, $data)
    {
        $data['internal_secret'] = 'INTERNAL_WS_SERVER_SECRET_987654';

        if (empty($data['sender_id']) && !empty($data['user_id'])) {
            $data['sender_id'] = $data['user_id'];
        }
        if (empty($data['receiver_id'])) {
            if (!empty($data['to_user_id'])) {
                $data['receiver_id'] = $data['to_user_id'];
            } elseif (!empty($data['target_user_id'])) {
                $data['receiver_id'] = $data['target_user_id'];
            }
        }

        $host = 'swanstarvoice.online';
        $url = "https://{$host}/send_gift.php";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_RESOLVE => ["{$host}:443:127.0.0.1"],
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                "Host: {$host}"
            ],
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        $resData = json_decode((string) $response, true);
        if (!is_array($resData)) {
            error_log("handleSendGift failed: HTTP {$httpcode}, cURL error: '{$curlErr}', Response: " . substr((string) $response, 0, 500));
            $errMsg = $curlErr !== '' ? $curlErr : ($httpcode >= 400 ? "Server returned HTTP {$httpcode}" : "Invalid response from gift service");
            $this->sendError($from, "Gift processing failed ({$errMsg})", 'send_gift');
            return;
        }

        if ($httpcode == 200 && isset($resData['status']) && $resData['status'] === 'success') {
            // Success response from API, forward it to client
            $resData['event'] = 'send_gift';
            $resData['action'] = 'send_gift';
            $this->sendSuccess($from, $resData['message'] ?? 'Gift sent successfully', $resData);
        } else {
            $msg = $resData['message'] ?? 'Failed to send gift';
            $this->sendError($from, $msg, 'send_gift');
        }
    }

    /**
     * Handle room sticker broadcast (sticker:send)
     * Rebroadcasts sticker event to all users in the same room_id.
     */
    private function handleStickerSend(ConnectionInterface $conn, $data): void
    {
        $payload = is_array($data) ? $data : [];
        if (isset($payload['data']) && is_array($payload['data'])) {
            $payload = array_merge($payload, $payload['data']);
        }

        $roomId = isset($payload['room_id']) ? (int) $payload['room_id'] : 0;
        if ($roomId <= 0 && isset($conn->roomId)) {
            $roomId = (int) $conn->roomId;
        }

        $userId = isset($payload['user_id']) ? (int) $payload['user_id'] : 0;
        if ($userId <= 0 && isset($conn->userId)) {
            $userId = (int) $conn->userId;
        }

        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'room_id and user_id are required for sticker:send');
            return;
        }

        $stickerId = (int) ($payload['sticker_id'] ?? 0);
        $categoryId = (int) ($payload['category_id'] ?? 0);
        $stickerName = (string) ($payload['sticker_name'] ?? $payload['name'] ?? '');
        $fileUrl = (string) ($payload['file_url'] ?? $payload['url'] ?? $payload['image'] ?? '');
        $ts = isset($payload['ts']) ? (float) $payload['ts'] : round(microtime(true) * 1000);

        $eventData = [
            'room_id' => $roomId,
            'user_id' => $userId,
            'sticker_id' => $stickerId,
            'category_id' => $categoryId,
            'sticker_name' => $stickerName,
            'file_url' => $fileUrl,
            'ts' => $ts,
        ];

        // Format required by client spec:
        // {
        //   "event": "sticker:sent",
        //   "data": {
        //     "room_id": ...,
        //     "user_id": ...,
        //     "sticker_id": ...,
        //     "category_id": ...,
        //     "sticker_name": ...,
        //     "file_url": ...,
        //     "ts": ...
        //   }
        // }
        // Includes event, action, type, and top-level fields for universal client support.
        $broadcastMessage = [
            'event' => 'sticker:sent',
            'action' => 'sticker:sent',
            'type' => 'sticker:sent',
            'room_id' => $roomId,
            'user_id' => $userId,
            'sticker_id' => $stickerId,
            'category_id' => $categoryId,
            'sticker_name' => $stickerName,
            'file_url' => $fileUrl,
            'ts' => $ts,
            'data' => $eventData,
        ];

        echo "🏷️ Sticker broadcast in room {$roomId} by user {$userId} (sticker_id: {$stickerId}, name: {$stickerName})\n";
        $this->broadcastToRoom($roomId, $broadcastMessage);
    }

    private function sendSuccess(ConnectionInterface $conn, $message, $data = [])
    {
        $response = [
            'status' => 'success',
            'message' => $message,
            'data' => $data
        ];
        $conn->send($this->encodeSeatJson($response));
    }

    private function sendError(ConnectionInterface $conn, $message, $data = null)
    {
        $response = [
            'status' => 'error',
            'message' => $message
        ];
        if ($data !== null) {
            $response['data'] = $data;
        }
        $conn->send($this->encodeSeatJson($response));
    }

    private function validateSeatInputs($roomId, $userId, $seatNumber)
    {
        $max = $this->getRoomMicMax($roomId);
        return !empty($roomId) && !empty($userId) &&
            $seatNumber >= 1 && $seatNumber <= $max;
    }

    private function ensureRoomSeatsSkeleton($roomId): void
    {
        if (isset($this->roomSeats[$roomId])) {
            return;
        }
        $max = $this->getRoomMicMax($roomId);
        $this->roomSeats[$roomId] = [];
        for ($i = 1; $i <= $max; $i++) {
            $this->roomSeats[$roomId][$i] = $this->emptyInMemorySeat($i);
        }
        // Empty skeleton without DB hydrate hides seated users on seats:update.
        $this->hydrateRoomSeatsFromDatabase((int) $roomId);
    }

    private function initializeRoomSeats($roomId)
    {
        $max = $this->getRoomMicMax($roomId);
        $this->roomSeats[$roomId] = [];

        for ($i = 1; $i <= $max; $i++) {
            $this->roomSeats[$roomId][$i] = $this->emptyInMemorySeat($i);
        }

        $this->ensureRoomSeatRows($roomId);
        $this->hydrateRoomSeatsFromDatabase($roomId);

        echo "🎯 Initialized {$max} seats for room $roomId\n";
    }

    private function ensureRoomSeatRows($roomId)
    {
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return;
        }
        if (!function_exists('room_mic_ensure_seat_rows')) {
            require_once __DIR__ . '/room_mic_seat_helpers.php';
        }
        if (function_exists('room_mic_ensure_seat_rows')) {
            room_mic_ensure_seat_rows($this->db, (int) $roomId);
        }
    }

    private function emptyInMemorySeat(int $seatNumber): array
    {
        return [
            'seat_number' => $seatNumber,
            'is_occupied' => false,
            'user_id' => null,
            'unique_user_id' => null,
            'username' => null,
            'name' => null,
            'user_name' => null,
            'profile_url' => null,
            'occupied_at' => null,
            'receiving_value' => 0,
            'is_reserved' => false,
            'is_admin' => 0,
            'is_owner' => 0,
            'role' => 'member',
        ];
    }

    /** Always return exactly mic_count seats (1..max), never a partial list. */
    private function normalizeInMemorySeats(int $roomId): array
    {
        $max = $this->getRoomMicMax($roomId);
        $this->ensureRoomSeatsSkeleton($roomId);
        $normalized = [];
        for ($i = 1; $i <= $max; $i++) {
            if (isset($this->roomSeats[$roomId][$i]) && is_array($this->roomSeats[$roomId][$i])) {
                $seat = $this->roomSeats[$roomId][$i];
                $seat['seat_number'] = $i;
                $normalized[$i] = $seat;
            } else {
                $normalized[$i] = $this->emptyInMemorySeat($i);
            }
        }
        $this->roomSeats[$roomId] = $normalized;
        return array_values($normalized);
    }

    private function markRoomSeatsMutated(int $roomId): void
    {
        $this->seatMutationAt[$roomId] = microtime(true);
    }

    private function hydrateRoomSeatsFromDatabase($roomId)
    {
        $this->checkDatabaseConnection();
        if (!$this->db || !isset($this->roomSeats[$roomId])) {
            return;
        }

        try {
            $stmt = $this->db->prepare("
                SELECT
                    rs.seat_number,
                    rs.user_id,
                    rs.is_occupied,
                    rs.is_reserved,
                    rs.locked_by_user_id,
                    rs.occupied_at,
                    rs.receiving_value,
                    COALESCE(u.id, u2.id) AS u_internal_id,
                    COALESCE(u.unique_user_id, u2.unique_user_id) AS unique_user_id,
                    COALESCE(u.username, u2.username) AS username,
                    COALESCE(u.name, u2.name) AS name,
                    COALESCE(u.profile_url, u2.profile_url) AS profile_url,
                    COALESCE(u.is_verified, u2.is_verified, 0) AS is_verified
                FROM room_seats rs
                LEFT JOIN users u ON u.id = rs.user_id
                LEFT JOIN users u2 ON u.id IS NULL AND u2.unique_user_id = CAST(rs.user_id AS CHAR)
                WHERE rs.room_id = ?
                ORDER BY rs.seat_number ASC
            ");
            if (!$stmt) {
                return;
            }

            $stmt->bind_param("i", $roomId);
            $stmt->execute();
            $result = $stmt->get_result();
            $max = $this->getRoomMicMax($roomId);
            $roleCtx = null;
            if ($this->db instanceof mysqli && function_exists('roomSeatRoleContext')) {
                require_once __DIR__ . '/room_moderation_helpers.php';
                $roleCtx = roomSeatRoleContext($this->db, (int) $roomId);
            }

            while ($row = $result->fetch_assoc()) {
                $seatNumber = (int) $row['seat_number'];
                if ($seatNumber < 1 || $seatNumber > $max) {
                    continue;
                }

                $isOccupied = (int) ($row['is_occupied'] ?? 0) === 1 && !empty($row['user_id']);
                $uid = $isOccupied ? (int) $row['user_id'] : 0;
                $internalId = (int) ($row['u_internal_id'] ?? $uid);
                $uniqueRaw = (string) ($row['unique_user_id'] ?? '');
                $ids = $isOccupied
                    ? (function_exists('room_seat_contract_ids')
                        ? room_seat_contract_ids($internalId > 0 ? $internalId : $uid, $uniqueRaw, $uid)
                        : ['user_id' => ($internalId > 0 ? $internalId : $uid), 'unique_user_id' => null])
                    : ['user_id' => null, 'unique_user_id' => null];
                $appUserId = (int) ($ids['user_id'] ?? 0);
                $uniqueId = (int) ($ids['unique_user_id'] ?? 0);
                $username = $row['username'] ?? null;
                $name = $row['name'] ?? null;
                $profileUrl = $row['profile_url'] ?? null;
                if (!empty($profileUrl)) {
                    if (!function_exists('mobile_absolutize_url')) {
                        @require_once __DIR__ . '/mobile_api_compat_helper.php';
                    }
                    if (function_exists('mobile_absolutize_url')) {
                        $profileUrl = mobile_absolutize_url($profileUrl);
                    }
                }
                $isVerified = user_verification_normalize($row['is_verified'] ?? 0);

                if ($isOccupied && $username) {
                    $userInfo = unique_id_with_display_fields([
                        'id' => $internalId,
                        'unique_user_id' => $uniqueRaw,
                        'username' => $username,
                        'name' => $name ?? $username,
                        'profile_url' => $profileUrl,
                        'email' => null,
                        'country' => null,
                        'is_verified' => $isVerified,
                    ], $this->db);
                    $this->userInfoCache[$internalId] = $userInfo;
                    if ($uniqueId > 0) {
                        $this->userInfoCache[$uniqueId] = $userInfo;
                    }
                    if ($uid > 0) {
                        $this->userInfoCache[$uid] = $userInfo;
                    }
                }

                $prevMuted = 0;
                $prev = $this->roomSeats[$roomId][$seatNumber] ?? null;
                if (
                    $isOccupied
                    && is_array($prev)
                    && $this->seatUserMatches($prev['user_id'] ?? null, $appUserId)
                ) {
                    $prevMuted = (int) ($prev['is_muted'] ?? 0);
                }
                $protectMemory = (microtime(true) - (float) ($this->seatMutationAt[$roomId] ?? 0)) < 3.0;
                if ($protectMemory && is_array($prev) && !empty($prev['is_occupied']) && !$isOccupied) {
                    continue;
                }
                if ($protectMemory && is_array($prev) && !empty($prev['is_occupied']) && $isOccupied && empty($username)) {
                    $username = $prev['username'] ?? $username;
                    $name = $prev['name'] ?? $name;
                    $profileUrl = $prev['profile_url'] ?? $profileUrl;
                }
                if ($isOccupied && ($username === null || $username === '' || $profileUrl === null || $profileUrl === '')) {
                    $info = $this->getUserInfo($internalId > 0 ? $internalId : $uid);
                    if (is_array($info)) {
                        if ($username === null || $username === '') {
                            $username = $info['username'] ?? $info['name'] ?? $username;
                        }
                        if ($name === null || $name === '') {
                            $name = $info['name'] ?? $username;
                        }
                        if ($profileUrl === null || $profileUrl === '') {
                            $profileUrl = $info['profile_url'] ?? $profileUrl;
                        }
                    }
                }

                $this->roomSeats[$roomId][$seatNumber] = [
                    'seat_number' => $seatNumber,
                    'is_occupied' => $isOccupied,
                    'user_id' => $isOccupied ? $appUserId : null,
                    'unique_user_id' => $isOccupied ? $uniqueId : null,
                    'username' => $username,
                    'name' => $name,
                    'user_name' => $name,
                    'profile_url' => $profileUrl,
                    'is_verified' => $isOccupied ? $isVerified : 0,
                    'occupied_at' => $row['occupied_at'] ?? null,
                    'receiving_value' => (float) ($row['receiving_value'] ?? 0),
                    'is_muted' => $isOccupied ? $prevMuted : 0,
                    'is_reserved' => (int) ($row['is_reserved'] ?? 0) === 1,
                    'locked_by_user_id' => isset($row['locked_by_user_id']) ? (int) $row['locked_by_user_id'] : null,
                    'is_locked' => (int) ($row['is_reserved'] ?? 0) === 1 ? 1 : 0,
                    'is_admin' => 0,
                    'is_owner' => 0,
                    'role' => 'member',
                ];
                if ($isOccupied) {
                    $this->roomSeats[$roomId][$seatNumber]['user_info'] = [
                        'user_id' => $appUserId,
                        'unique_user_id' => $uniqueId,
                        'username' => $username,
                        'name' => $name,
                        'profile_url' => $profileUrl,
                        'is_verified' => $isVerified,
                        'is_admin' => 0,
                        'is_owner' => 0,
                        'role' => 'member',
                    ];
                }
                if ($this->db instanceof mysqli && function_exists('roomSeatAttachRoleFields')) {
                    roomSeatAttachRoleFields($this->db, (int) $roomId, $this->roomSeats[$roomId][$seatNumber], $internalId, $isOccupied, $roleCtx);
                }
                if ($this->db instanceof mysqli && function_exists('room_seat_attach_lock_fields')) {
                    require_once __DIR__ . '/room_seat_lock_helper.php';
                    room_seat_attach_lock_fields($this->roomSeats[$roomId][$seatNumber], $this->db);
                }
            }
            $stmt->close();

            foreach (array_keys($this->roomSeats[$roomId]) as $seatKey) {
                if ((int) $seatKey > $max) {
                    unset($this->roomSeats[$roomId][$seatKey]);
                }
            }
            $this->seatHydrateAt[$roomId] = microtime(true);
        } catch (Exception $e) {
            echo "⚠️ Failed hydrating room $roomId seats from DB: " . $e->getMessage() . "\n";
        }
    }

    private function persistSeatOccupied($roomId, $seatNumber, $userId)
    {
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return;
        }

        try {
            require_once __DIR__ . '/room_seat_switch_helper.php';
            $ids = room_seat_user_id_candidates($this->db, (int) $userId);
            if (empty($ids)) {
                $ids = [(int) $userId];
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));

            $clearSql = "
                UPDATE room_seats
                SET is_occupied = 0, user_id = NULL, occupied_at = NULL, receiving_value = 0, updated_at = NOW()
                WHERE room_id = ? AND user_id IN ($placeholders) AND seat_number <> ?
            ";
            $clear = $this->db->prepare($clearSql);
            if ($clear) {
                $types = 'i' . str_repeat('i', count($ids)) . 'i';
                $params = array_merge([(int) $roomId], $ids, [(int) $seatNumber]);
                $clear->bind_param($types, ...$params);
                $clear->execute();
                $clear->close();
            }

            $stmt = $this->db->prepare("
                INSERT INTO room_seats
                    (room_id, seat_number, user_id, is_occupied, is_reserved, occupied_at, receiving_value, sending_value, created_at, updated_at)
                VALUES (?, ?, ?, 1, 0, NOW(), 0, 0, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    user_id = VALUES(user_id),
                    is_occupied = 1,
                    occupied_at = NOW(),
                    receiving_value = 0,
                    updated_at = NOW()
            ");
            if (!$stmt) {
                return;
            }

            $stmt->bind_param("iii", $roomId, $seatNumber, $userId);
            $stmt->execute();
            $stmt->close();
        } catch (Exception $e) {
            echo "⚠️ Failed persisting occupied seat $seatNumber in room $roomId: " . $e->getMessage() . "\n";
        }
    }

    private function persistSeatVacated($roomId, $seatNumber, $userId = null)
    {
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return;
        }

        try {
            if ($userId !== null) {
                require_once __DIR__ . '/daily_seat_activity_helper.php';
                $peek = $this->db->prepare('SELECT user_id, occupied_at FROM room_seats WHERE room_id = ? AND seat_number = ? LIMIT 1');
                if ($peek) {
                    $peek->bind_param('ii', $roomId, $seatNumber);
                    $peek->execute();
                    $row = $peek->get_result()->fetch_assoc();
                    $peek->close();
                    if ($row && !empty($row['occupied_at'])) {
                        daily_seat_flush_session($this->db, (int) ($row['user_id'] ?? $userId), $row['occupied_at']);
                    }
                }
                require_once __DIR__ . '/room_seat_switch_helper.php';
                $ids = $this->getSeatUserIdCandidates((int) $userId);
                if (empty($ids)) {
                    $ids = [(int) $userId];
                }
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $sql = "
                    UPDATE room_seats
                    SET is_occupied = 0, user_id = NULL, occupied_at = NULL, receiving_value = 0, updated_at = NOW()
                    WHERE room_id = ? AND seat_number = ? AND user_id IN ($placeholders)
                ";
                $stmt = $this->db->prepare($sql);
                if (!$stmt) {
                    return;
                }
                $types = 'ii' . str_repeat('i', count($ids));
                $params = array_merge([(int) $roomId, (int) $seatNumber], $ids);
                $stmt->bind_param($types, ...$params);
            } else {
                $stmt = $this->db->prepare("
                    UPDATE room_seats
                    SET is_occupied = 0, user_id = NULL, occupied_at = NULL, receiving_value = 0, updated_at = NOW()
                    WHERE room_id = ? AND seat_number = ?
                ");
                if (!$stmt) {
                    return;
                }
                $stmt->bind_param("ii", $roomId, $seatNumber);
            }
            $stmt->execute();
            $stmt->close();
        } catch (Exception $e) {
            echo "⚠️ Failed persisting vacated seat $seatNumber in room $roomId: " . $e->getMessage() . "\n";
        }
    }

    private function ensureRoomSeatsFresh(int $roomId, bool $force = true): void
    {
        if (!isset($this->roomSeats[$roomId])) {
            $this->initializeRoomSeats($roomId);
            return;
        }

        $mutatedAt = (float) ($this->seatMutationAt[$roomId] ?? 0);
        $lastHydrate = (float) ($this->seatHydrateAt[$roomId] ?? 0);
        // In-memory occupy/switch is newer than DB — do not wipe seated users.
        if ($mutatedAt > 0 && $mutatedAt >= $lastHydrate && (microtime(true) - $mutatedAt) < 3.0) {
            return;
        }

        if ($force) {
            $this->hydrateRoomSeatsFromDatabase($roomId);
            return;
        }

        if ((microtime(true) - $lastHydrate) > 2) {
            $this->hydrateRoomSeatsFromDatabase($roomId);
        }
    }

    private function rememberUserConnection(string $connId, array $info): void
    {
        $this->forgetUserConnection($connId);
        $this->userConnections[$connId] = $info;
        $roomId = (int) ($info['room_id'] ?? 0);
        if ($roomId > 0) {
            $this->connectionsByRoom[$roomId][$connId] = true;
        }
    }

    private function forgetUserConnection(string $connId): void
    {
        if (!isset($this->userConnections[$connId])) {
            return;
        }
        $roomId = (int) ($this->userConnections[$connId]['room_id'] ?? 0);
        unset($this->userConnections[$connId]);
        if ($roomId > 0) {
            unset($this->connectionsByRoom[$roomId][$connId]);
            if (isset($this->connectionsByRoom[$roomId]) && $this->connectionsByRoom[$roomId] === []) {
                unset($this->connectionsByRoom[$roomId]);
            }
        }
    }

    /** App may send host unique_user_id (18101) instead of rooms.id (190). */
    private function resolveIncomingRoomId(int $roomId): int
    {
        if ($roomId <= 0) {
            return 0;
        }
        if (isset($this->roomIdAliasCache[$roomId])) {
            return (int) $this->roomIdAliasCache[$roomId];
        }
        $resolved = $roomId;
        if ($this->db instanceof mysqli && function_exists('room_resolve_internal_id')) {
            $mapped = room_resolve_internal_id($this->db, $roomId);
            if ($mapped > 0) {
                $resolved = $mapped;
            }
        }
        $this->roomIdAliasCache[$roomId] = $resolved;
        return $resolved;
    }

    /** Join snapshot must match DB — stale empty in-memory skeleton hid seated users. */
    private function sendJoinSeatsNow(ConnectionInterface $conn, $roomId): void
    {
        $force = !isset($this->roomSeats[$roomId]);
        $this->sendFreshSeatUpdate($conn, (int) $roomId, $force);
    }

    private function sendRoomChatMuteSnapshot(ConnectionInterface $conn, $roomId): void
    {
        if (!($this->db instanceof mysqli) || !function_exists('isRoomChatMuted')) {
            return;
        }
        $roomId = (int) $roomId;
        if ($roomId <= 0) {
            return;
        }
        $muted = isRoomChatMuted($this->db, $roomId);
        $payload = function_exists('roomChatMuteBroadcastPayload')
            ? roomChatMuteBroadcastPayload($roomId, $muted)
            : [
                'room_id' => $roomId,
                'chat_muted' => $muted,
                'is_chat_muted' => $muted,
                'muted' => $muted,
            ];
        $events = function_exists('roomChatMuteEventNames')
            ? roomChatMuteEventNames($muted)
            : ['room:chat_mute_updated', 'room_chat_mute_updated', $muted ? 'room:chat_muted' : 'room:chat_unmuted'];
        foreach ($events as $event) {
            $conn->send($this->encodeSeatJson([
                'event' => $event,
                'data' => $payload,
            ]));
        }
    }

    private function getMusicSession(int $roomId): ?array
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0 || !isset($this->musicSessions[$roomId])) {
            return null;
        }
        return $this->musicSessions[$roomId];
    }

    private function musicSessionIsController(int $roomId, $controllerRef, int $userRef): bool
    {
        return $this->seatUserMatches($controllerRef, $userRef);
    }

    private function musicSessionUserCanModerate(int $roomId, int $userRef): bool
    {
        if (!($this->db instanceof mysqli)) {
            return false;
        }
        $internal = $this->resolveSeatUserRef($userRef);
        if ($internal <= 0) {
            return false;
        }
        return room_music_session_can_start($this->db, $roomId, $internal);
    }

    private function broadcastMusicSession(int $roomId, array $payload): void
    {
        $this->broadcastToRoom((int) $roomId, $payload);
    }

    private function sendRoomMusicSessionSnapshot(ConnectionInterface $conn, int $roomId): void
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0) {
            return;
        }
        $session = $this->getMusicSession($roomId);
        $payload = room_music_session_snapshot($roomId, $session, $session !== null);
        $conn->send($this->encodeSeatJson($payload));
    }

    private function endMusicSessionIfController(int $roomId, int $userRef, string $reason): void
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0 || $userRef <= 0) {
            return;
        }
        $session = $this->getMusicSession($roomId);
        if ($session === null) {
            return;
        }
        if (!$this->musicSessionIsController($roomId, $session['controller_user_id'] ?? 0, $userRef)) {
            return;
        }
        unset($this->musicSessions[$roomId]);
        $payload = room_music_session_snapshot($roomId, null, false, $reason);
        $this->broadcastMusicSession($roomId, $payload);
        echo "🎵 Music session ended room {$roomId} reason={$reason}\n";
    }

    private function handleMusicSessionStart(ConnectionInterface $conn, array $data): void
    {
        $data = $this->flattenSeatPayload($data);
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Invalid room_id or user_id', ['code' => 'invalid_request']);
            return;
        }

        $this->checkDatabaseConnection();
        if (!$this->db) {
            $this->sendError($conn, 'Database unavailable');
            return;
        }

        $internalUserId = $this->resolveSeatUserRef($userId);
        if ($internalUserId <= 0 || !room_music_session_can_start($this->db, $roomId, $internalUserId)) {
            $this->sendError($conn, 'Only room owner or room admin can start room music', [
                'code' => 'music_not_allowed',
            ]);
            return;
        }

        $title = isset($data['title']) ? trim((string) $data['title']) : '';
        $durationMs = null;
        if (isset($data['duration_ms']) && is_numeric($data['duration_ms'])) {
            $durationMs = (int) $data['duration_ms'];
        }

        $existing = $this->getMusicSession($roomId);
        $replaced = $existing !== null
            && !$this->musicSessionIsController($roomId, $existing['controller_user_id'] ?? 0, $userId);

        $session = room_music_session_new($roomId, $userId, $title !== '' ? $title : null, $durationMs);
        $this->musicSessions[$roomId] = $session;

        $payload = room_music_session_snapshot($roomId, $session, true);
        if ($replaced) {
            $payload['replaced_previous'] = true;
            $payload['data']['replaced_previous'] = true;
        }

        $this->broadcastMusicSession($roomId, $payload);
        $this->sendSuccess($conn, 'Music session started', $payload);

        echo "🎵 Music session started room {$roomId} controller {$userId}\n";
    }

    private function handleMusicSessionUpdate(ConnectionInterface $conn, array $data): void
    {
        $data = $this->flattenSeatPayload($data);
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Invalid room_id or user_id', ['code' => 'invalid_request']);
            return;
        }

        $session = $this->getMusicSession($roomId);
        if ($session === null) {
            $this->sendError($conn, 'No active music session in this room', ['code' => 'music_not_active']);
            return;
        }

        $isController = function ($controllerRef, $actorRef) use ($roomId) {
            return $this->musicSessionIsController($roomId, $controllerRef, (int) $actorRef);
        };
        if (!room_music_session_can_update($session, $userId, $isController)) {
            $this->sendError($conn, 'Only the DJ can control this music session', [
                'code' => 'music_not_controller',
                'controller_user_id' => (int) ($session['controller_user_id'] ?? 0),
            ]);
            return;
        }

        if (array_key_exists('is_playing', $data)) {
            $session['is_playing'] = filter_var($data['is_playing'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('position_ms', $data) && is_numeric($data['position_ms'])) {
            $session['position_ms'] = room_music_session_clamp_position($data['position_ms']);
        }
        if (array_key_exists('volume', $data)) {
            $session['volume'] = room_music_session_clamp_volume($data['volume']);
        }
        if (array_key_exists('title', $data)) {
            $session['title'] = trim((string) $data['title']);
        }
        if (array_key_exists('duration_ms', $data) && is_numeric($data['duration_ms'])) {
            $durationMs = (int) $data['duration_ms'];
            $session['duration_ms'] = $durationMs > 0 ? $durationMs : null;
        }

        $this->musicSessions[$roomId] = $session;
        $payload = room_music_session_snapshot($roomId, $session, true);
        $this->broadcastMusicSession($roomId, $payload);
        $this->sendSuccess($conn, 'Music session updated', $payload);
    }

    private function handleMusicSessionStop(ConnectionInterface $conn, array $data): void
    {
        $data = $this->flattenSeatPayload($data);
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Invalid room_id or user_id', ['code' => 'invalid_request']);
            return;
        }

        $session = $this->getMusicSession($roomId);
        if ($session === null) {
            $this->sendError($conn, 'No active music session in this room', ['code' => 'music_not_active']);
            return;
        }

        $this->checkDatabaseConnection();
        if (!$this->db) {
            $this->sendError($conn, 'Database unavailable');
            return;
        }

        $internalUserId = $this->resolveSeatUserRef($userId);
        $isController = function ($controllerRef, $actorRef) use ($roomId) {
            return $this->musicSessionIsController($roomId, $controllerRef, (int) $actorRef);
        };
        if ($internalUserId <= 0 || !room_music_session_can_stop($this->db, $roomId, $userId, $internalUserId, $session, $isController)) {
            $this->sendError($conn, 'Only the DJ, room owner, or room admin can stop room music', [
                'code' => 'music_not_allowed',
            ]);
            return;
        }

        unset($this->musicSessions[$roomId]);
        $payload = room_music_session_snapshot($roomId, null, false, 'stopped');
        $this->broadcastMusicSession($roomId, $payload);
        $this->sendSuccess($conn, 'Music session stopped', $payload);

        echo "🎵 Music session stopped room {$roomId} by user {$userId}\n";
    }

    /** Single seats:update from DB — avoids stale-then-fresh UI flip. */
    private function sendFreshSeatUpdate(ConnectionInterface $conn, $roomId, bool $forceHydrate = true): void
    {
        $this->ensureRoomSeatsFresh((int) $roomId, $forceHydrate);
        $this->sendSeatUpdate($conn, $roomId);
    }

    private function sendSeatsFast(ConnectionInterface $conn, $roomId): void
    {
        $this->sendFreshSeatUpdate($conn, (int) $roomId, true);
    }

    private function buildSeatsPayload($roomId): ?array
    {
        $roomId = (int) $roomId;
        $this->ensureRoomSeatsFresh($roomId, false);
        if (!isset($this->roomSeats[$roomId])) {
            return null;
        }

        $seatList = $this->normalizeInMemorySeats((int) $roomId);
        $occupiedCount = 0;
        $availableCount = 0;
        foreach ($seatList as $seat) {
            if (!empty($seat['is_occupied'])) {
                $occupiedCount++;
            } else {
                $availableCount++;
            }
        }
        // Never push an empty snapshot over a room that still has occupied DB seats
        // (join/reconnect flicker: voice up, avatars gone).
        if ($occupiedCount === 0) {
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $seatList = $this->normalizeInMemorySeats((int) $roomId);
            $occupiedCount = 0;
            $availableCount = 0;
            foreach ($seatList as $seat) {
                if (!empty($seat['is_occupied'])) {
                    $occupiedCount++;
                } else {
                    $availableCount++;
                }
            }
        }
        if ($occupiedCount === 0 && $this->dbOccupiedSeatCount($roomId) > 0) {
            echo "⚠️ skip empty seats:update room={$roomId} (DB still occupied)\n";
            return null;
        }

        $seatList = $this->sanitizeSeatListForContract($seatList);
        $micMax = $this->getRoomMicMax($roomId);
        $adminUserIds = [];
        if ($this->db instanceof mysqli && function_exists('fetchRoomAdminUserIds')) {
            require_once __DIR__ . '/room_moderation_helpers.php';
            $adminUserIds = fetchRoomAdminUserIds($this->db, (int) $roomId);
        }
        return [
            'event' => 'seats:update',
            'data' => [
                'room_id' => (int) $roomId,
                'mic_count' => $micMax,
                'total_seats' => $micMax,
                'occupied_seats' => $occupiedCount,
                'available_seats' => $availableCount,
                'seats_complete' => count($seatList) === $micMax,
                'admin_user_ids' => $adminUserIds,
                'seats' => $seatList,
            ],
        ];
    }

    private function broadcastRoomSeatsUpdate($roomId, $excludeConn = null, $excludeUserId = null): void
    {
        $roomId = (int) $roomId;
        $now = microtime(true);
        $last = (float) ($this->lastSeatBroadcastAt[$roomId] ?? 0);
        if (($now - $last) < 0.25) {
            $this->pendingSeatBroadcastRooms[$roomId] = true;
            return;
        }
        $this->flushSeatBroadcast($roomId);
    }

    public function flushPendingSeatBroadcasts(): void
    {
        $this->flushPendingSpamVacates();
        $rooms = array_keys($this->pendingSeatBroadcastRooms);
        $this->pendingSeatBroadcastRooms = [];
        foreach ($rooms as $roomId) {
            $this->flushSeatBroadcast((int) $roomId);
        }
    }

    private function flushSeatBroadcast(int $roomId): void
    {
        if ($this->seatOccupancyAlreadySent($roomId)) {
            return;
        }
        $payload = $this->buildSeatsPayload($roomId);
        if ($payload === null) {
            return;
        }
        $this->lastSeatBroadcastAt[$roomId] = microtime(true);
        $this->markSeatOccupancySent($roomId);
        $this->broadcastToRoom($roomId, $payload);
    }

    private function seatOccupancyFingerprint(int $roomId): string
    {
        if (!isset($this->roomSeats[$roomId]) || !is_array($this->roomSeats[$roomId])) {
            return '';
        }
        $parts = [];
        foreach ($this->roomSeats[$roomId] as $n => $s) {
            $uid = (!empty($s['is_occupied']) && !empty($s['user_id'])) ? (int) $s['user_id'] : 0;
            $lock = (!empty($s['is_reserved']) || !empty($s['is_locked'])) ? 1 : 0;
            $parts[] = ((int) $n) . ':' . $uid . ':' . $lock;
        }
        sort($parts);
        return implode('|', $parts);
    }

    private function seatOccupancyAlreadySent(int $roomId): bool
    {
        $fp = $this->seatOccupancyFingerprint($roomId);
        return $fp !== ''
            && isset($this->lastSeatOccupancyFp[$roomId])
            && $this->lastSeatOccupancyFp[$roomId] === $fp;
    }

    private function markSeatOccupancySent(int $roomId): void
    {
        $this->lastSeatOccupancyFp[$roomId] = $this->seatOccupancyFingerprint($roomId);
    }

    private function sendSeatUpdate(ConnectionInterface $conn, $roomId)
    {
        $payload = $this->buildSeatsPayload($roomId);
        if ($payload !== null) {
            $conn->send($this->encodeSeatJson($payload));
        }
    }

    private function userHasActiveConnection(int $roomId, int $userId, ?string $excludeConnId = null): bool
    {
        foreach ($this->userConnections as $connId => $userInfo) {
            if ($excludeConnId !== null && $connId === $excludeConnId) {
                continue;
            }
            if (!empty($userInfo['internal'])) {
                continue;
            }
            if ((int) ($userInfo['room_id'] ?? 0) !== $roomId) {
                continue;
            }
            // Match users.id OR unique_user_id — seats store internal id, WS often uses unique.
            if ($this->seatUserMatches($userInfo['user_id'] ?? null, $userId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * True if room_participants has any id form for this user (internal or unique).
     */
    private function userHasRoomParticipant(int $roomId, int $userId): bool
    {
        if ($roomId <= 0 || $userId <= 0 || !$this->db) {
            return false;
        }
        $ids = $this->getSeatUserIdCandidates($userId);
        if ($ids === []) {
            $ids = [$userId];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT id FROM room_participants WHERE room_id = ? AND user_id IN ($placeholders) LIMIT 1";
        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            return false;
        }
        $types = 'i' . str_repeat('i', count($ids));
        mysqli_stmt_bind($stmt, $types, array_merge([$roomId], $ids));
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return !empty($row);
    }

    /** App-facing contract: user_id = users.id, unique_user_id = public unique. */
    private function resolveAppUserIds(int $userRef): array
    {
        $ids = $this->contractUserIds($userRef);
        return [
            'app_user_id' => (int) ($ids['user_id'] ?? $userRef),
            'user_id' => $ids['user_id'],
            'unique_user_id' => $ids['unique_user_id'],
            'internal_id' => $ids['user_id'],
        ];
    }

    private function contractUserIds($userRef): array
    {
        $ref = (int) $userRef;
        if ($ref <= 0) {
            return ['user_id' => null, 'unique_user_id' => null];
        }
        if (function_exists('room_seat_contract_ids')) {
            $info = $this->getUserInfo($ref);
            if (is_array($info) && !empty($info['id'])) {
                return room_seat_contract_ids($info['id'], $info['unique_user_id'] ?? 0, $ref);
            }
            if ($this->db instanceof mysqli && function_exists('room_seat_identity_from_conn')) {
                return room_seat_identity_from_conn($this->db, $ref);
            }
            return room_seat_contract_ids($ref, 0, $ref);
        }
        return ['user_id' => $ref, 'unique_user_id' => $ref];
    }

    private function dbOccupiedSeatCount(int $roomId): int
    {
        if ($roomId <= 0 || !$this->db) {
            return 0;
        }
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS c FROM room_seats WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IS NOT NULL'
        );
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['c'] ?? 0);
    }

    private function sanitizeSeatListForContract(array $seatList): array
    {
        foreach ($seatList as &$seat) {
            if (empty($seat['is_occupied'])) {
                $seat['user_id'] = null;
                $seat['unique_user_id'] = null;
                continue;
            }
            $ids = $this->contractUserIds($seat['user_id'] ?? $seat['unique_user_id'] ?? 0);
            $seat['user_id'] = $ids['user_id'];
            $seat['unique_user_id'] = $ids['unique_user_id'];
            if (empty($seat['username']) || empty($seat['profile_url'])) {
                $info = $this->getUserInfo((int) ($ids['user_id'] ?? 0));
                if (is_array($info)) {
                    if (empty($seat['username'])) {
                        $seat['username'] = $info['username'] ?? $info['name'] ?? null;
                    }
                    if (empty($seat['name']) && empty($seat['user_name'])) {
                        $seat['name'] = $info['name'] ?? $seat['username'];
                        $seat['user_name'] = $seat['name'];
                    }
                    if (empty($seat['profile_url'])) {
                        $seat['profile_url'] = $info['profile_url'] ?? null;
                    }
                }
            }
            if (!empty($seat['user_info']) && is_array($seat['user_info'])) {
                $seat['user_info']['user_id'] = $ids['user_id'];
                $seat['user_info']['unique_user_id'] = $ids['unique_user_id'];
                if (empty($seat['user_info']['profile_url'])) {
                    $seat['user_info']['profile_url'] = $seat['profile_url'] ?? null;
                }
                if (empty($seat['user_info']['username'])) {
                    $seat['user_info']['username'] = $seat['username'] ?? null;
                }
            }
        }
        unset($seat);
        return $seatList;
    }

    private function offlinePresenceKey(int $roomId, int $userId): string
    {
        $canonical = $userId;
        if ($this->db && $userId > 0) {
            if (!function_exists('room_seat_resolve_store_id')) {
                require_once __DIR__ . '/room_seat_switch_helper.php';
            }
            if (function_exists('room_seat_resolve_store_id')) {
                $resolved = (int) room_seat_resolve_store_id($this->db, $userId);
                if ($resolved > 0) {
                    $canonical = $resolved;
                }
            }
        }
        return $roomId . ':' . $canonical;
    }

    private function cancelPendingOffline(int $roomId, int $userId): void
    {
        if ($roomId <= 0 || $userId <= 0) {
            return;
        }
        $ids = [$userId];
        if ($this->db) {
            $candidates = $this->getSeatUserIdCandidates($userId);
            if ($candidates !== []) {
                $ids = $candidates;
            }
        }
        foreach ($ids as $id) {
            $key = $this->offlinePresenceKey($roomId, (int) $id);
            unset($this->pendingOffline[$key], $this->seatOfflineSince[$key], $this->softOfflineOccupants[$key]);
        }
    }

    private function flushPendingOfflineBroadcasts(): void
    {
        if ($this->pendingOffline === []) {
            return;
        }
        $now = time();
        foreach ($this->pendingOffline as $key => $dueAt) {
            if ($now < (int) $dueAt) {
                continue;
            }
            $parts = explode(':', (string) $key, 2);
            $roomId = (int) ($parts[0] ?? 0);
            $userId = (int) ($parts[1] ?? 0);
            unset($this->pendingOffline[$key], $this->softOfflineOccupants[$key]);
            if ($roomId <= 0 || $userId <= 0) {
                continue;
            }
            if ($this->userHasActiveConnection($roomId, $userId)) {
                unset($this->seatOfflineSince[$key]);
                continue;
            }
            // Grace ended — ghost (no participant) or stale member (participant stuck, no WS).
            if (!$this->isUserInRoomPresence($roomId, $userId)) {
                $this->vacateGhostSeatAndBroadcast($roomId, $userId, 'disconnect_timeout');
            } elseif ($this->shouldServerEvictStaleMember($roomId, $userId)) {
                $this->evictStaleRoomMember($roomId, $userId, 'disconnect_timeout');
            } else {
                echo "⏳ disconnect_timeout soft-expire room={$roomId} user={$userId} (reconnect cache active)\n";
            }
        }
    }

    /**
     * Flicker-safe stale eviction: only after offlineGraceSeconds with no WS and no reconn/grace cache.
     * Does not affect app-initiated vacate (handled separately with preserve-vacate).
     */
    private function reconnectCacheBlocksStaleEvict(int $roomId, int $userId): bool
    {
        if ($roomId <= 0 || $userId <= 0) {
            return false;
        }
        if (!function_exists('room_seat_vacate_blocked_by_presence')) {
            @require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        if (!function_exists('room_seat_vacate_blocked_by_presence')) {
            return false;
        }
        $ids = [$userId];
        $candidates = $this->getSeatUserIdCandidates($userId);
        if ($candidates !== []) {
            $ids = array_values(array_unique(array_merge($ids, $candidates)));
        }
        foreach ($ids as $id) {
            if (room_seat_vacate_blocked_by_presence((int) $id, $roomId, [])) {
                return true;
            }
        }
        return false;
    }

    private function staleOfflineSeconds(int $roomId, int $userId, ?int $seatUpdatedUnix = null): int
    {
        $key = $this->offlinePresenceKey($roomId, $userId);
        $since = (int) ($this->seatOfflineSince[$key] ?? 0);
        if ($since > 0) {
            return max(0, time() - $since);
        }
        if ($seatUpdatedUnix !== null && $seatUpdatedUnix > 0) {
            return max(0, time() - $seatUpdatedUnix);
        }
        return 0;
    }

    private function shouldServerEvictStaleMember(int $roomId, int $userId, ?int $seatUpdatedUnix = null): bool
    {
        if ($roomId <= 0 || $userId <= 0) {
            return false;
        }
        if ($this->userHasActiveConnection($roomId, $userId)) {
            return false;
        }
        if ($this->reconnectCacheBlocksStaleEvict($roomId, $userId)) {
            return false;
        }

        $key = $this->offlinePresenceKey($roomId, $userId);
        if (isset($this->softOfflineOccupants[$key]) && !empty($this->softOfflineOccupants[$key]['seat_preserved'])) {
            return false; // Never drop while seat_preserved is true
        }

        return $this->staleOfflineSeconds($roomId, $userId, $seatUpdatedUnix) >= $this->offlineGraceSeconds;
    }

    /**
     * Server-only: remove stuck participant + vacate seat after grace (restore pre-regression cleanup).
     */
    private function evictStaleRoomMember(int $roomId, int $userId, string $reason): bool
    {
        $roomId = (int) $roomId;
        $userId = (int) $userId;
        if ($roomId <= 0 || $userId <= 0) {
            return false;
        }
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return false;
        }
        require_once __DIR__ . '/room_seat_switch_helper.php';

        $isSeated = function_exists('room_seat_find_user_seat_row')
            && room_seat_find_user_seat_row($this->db, $roomId, $userId);

        if ($isSeated) {
            $evicted = $this->vacateGhostSeatAndBroadcast($roomId, $userId, $reason);
            if ($evicted) {
                echo "🧹 stale_evict seated room={$roomId} user={$userId} reason={$reason}\n";
            }
            return $evicted;
        }

        if (!$this->userHasRoomParticipant($roomId, $userId)) {
            return false;
        }

        $ids = $this->resolveAppUserIds($userId);
        $appUserId = (int) ($ids['app_user_id'] ?? $userId);
        $uniqueUserId = $ids['unique_user_id'] ?? null;

        $this->removeUserFromRoomParticipants($roomId, $userId);
        if (function_exists('room_seat_clear_disconnect_grace')) {
            room_seat_clear_disconnect_grace($userId, $roomId);
        }
        if ($this->db instanceof mysqli) {
            require_once __DIR__ . '/user_room_presence_helper.php';
            user_room_presence_clear($this->db, $appUserId > 0 ? $appUserId : $userId, true);
        }

        $leavePayload = [
            'room_id' => $roomId,
            'user_id' => $appUserId,
            'unique_user_id' => $uniqueUserId,
            'reason' => $reason,
            'seat_preserved' => false,
            'timestamp' => date('Y-m-d H:i:s'),
        ];
        $this->broadcastToRoom($roomId, [
            'event' => 'user:left',
            'data' => $leavePayload,
        ]);
        $this->publishHotParticipantCount($roomId);

        $key = $this->offlinePresenceKey($roomId, $userId);
        unset($this->seatOfflineSince[$key], $this->pendingOffline[$key], $this->softOfflineOccupants[$key]);
        echo "🧹 stale_evict audience room={$roomId} user={$appUserId} reason={$reason}\n";
        return true;
    }

    /**
     * User still counts as in-room during brief WS reconnect grace.
     */
    private function isUserInRoomPresence(int $roomId, int $userId): bool
    {
        if ($roomId <= 0 || $userId <= 0) {
            return false;
        }
        if ($this->userHasActiveConnection($roomId, $userId)) {
            return true;
        }
        $now = time();
        $ids = [$userId];
        $candidates = $this->getSeatUserIdCandidates($userId);
        if ($candidates !== []) {
            $ids = array_values(array_unique(array_merge($ids, $candidates)));
        }
        foreach ($ids as $id) {
            $key = $this->offlinePresenceKey($roomId, (int) $id);
            $soft = $this->softOfflineOccupants[$key] ?? null;
            if (is_array($soft) && $now < (int) ($soft['until'] ?? 0)) {
                return true;
            }
        }
        return $this->userHasRoomParticipant($roomId, $userId);
    }

    /**
     * Vacate a seated user who is no longer in the room and broadcast seat:vacated + seats:update.
     */
    private function vacateGhostSeatAndBroadcast(int $roomId, int $userId, string $reason): bool
    {
        $roomId = (int) $roomId;
        $userId = (int) $userId;
        if ($roomId <= 0 || $userId <= 0) {
            return false;
        }
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return false;
        }
        require_once __DIR__ . '/room_seat_switch_helper.php';
        if (!function_exists('room_seat_find_user_seat_row')) {
            return false;
        }
        if (!room_seat_find_user_seat_row($this->db, $roomId, $userId)) {
            $this->clearUserSeatInMemory($roomId, $userId);
            return false;
        }

        $vacate = room_seat_vacate_user($this->db, $roomId, $userId);
        if (empty($vacate['ok'])) {
            echo "⚠️ ghost vacate failed room={$roomId} user={$userId} reason={$reason}: "
                . ($vacate['message'] ?? 'unknown') . "\n";
            return false;
        }

        $seatNumber = (int) ($vacate['seat_number'] ?? 0);
        $this->clearUserSeatInMemory($roomId, $userId);
        $this->markRoomSeatsMutated($roomId);
        $this->removeUserFromRoomParticipants($roomId, $userId);
        if (function_exists('room_seat_clear_disconnect_grace')) {
            room_seat_clear_disconnect_grace($userId, $roomId);
        }
        if ($this->db instanceof mysqli) {
            require_once __DIR__ . '/user_room_presence_helper.php';
            $ids = $this->resolveAppUserIds($userId);
            $appUserId = (int) ($ids['app_user_id'] ?? $userId);
            user_room_presence_clear($this->db, $appUserId > 0 ? $appUserId : $userId, true);
        }
        if (isset($this->roomSeats[$roomId])) {
            $this->hydrateRoomSeatsFromDatabase($roomId);
        }

        $ids = $this->resolveAppUserIds($userId);
        $appUserId = (int) ($ids['app_user_id'] ?? $userId);
        $uniqueUserId = $ids['unique_user_id'] ?? null;

        $this->broadcastToRoom($roomId, [
            'event' => 'seat:vacated',
            'data' => [
                'room_id' => $roomId,
                'seat_number' => $seatNumber,
                'user_id' => $appUserId,
                'unique_user_id' => $uniqueUserId,
                'reason' => $reason,
                'timestamp' => date('Y-m-d H:i:s'),
            ],
        ]);
        $this->broadcastRoomSeatsUpdate($roomId);
        $key = $this->offlinePresenceKey($roomId, $userId);
        unset($this->seatOfflineSince[$key], $this->pendingOffline[$key], $this->softOfflineOccupants[$key]);
        $this->publishHotParticipantCount($roomId);
        echo "🧹 ghost seat cleared room={$roomId} user={$appUserId} seat={$seatNumber} reason={$reason}\n";
        return true;
    }

    /**
     * Soft presence only — seat stays. Used on brief WS drop / reconnect gap.
     */
    private function broadcastUserSoftOffline(int $roomId, int $userId, string $reason = 'soft_disconnect'): void
    {
        if ($reason === '') {
            $reason = 'soft_disconnect';
        }
        $userData = [];
        $appUserId = (int) $userId;
        $uniqueUserId = null;
        $seatNumber = null;
        try {
            $userData = $this->getUserInfo($userId) ?: [];
            $ids = $this->resolveAppUserIds($userId);
            $appUserId = (int) ($ids['app_user_id'] ?? $userId);
            if ($appUserId <= 0) {
                $appUserId = (int) $userId;
            }
            $uniqueUserId = $ids['unique_user_id'] ?? null;
            if ($this->db && function_exists('room_seat_find_user_seat')) {
                require_once __DIR__ . '/room_seat_switch_helper.php';
                $found = room_seat_find_user_seat($this->db, $roomId, $userId);
                if ($found) {
                    $seatNumber = (int) $found;
                }
            }
        } catch (Throwable $e) {
            $appUserId = (int) $userId;
        }

        $payload = [
            'room_id' => $roomId,
            'user_id' => $appUserId,
            'unique_user_id' => $uniqueUserId,
            'reason' => $reason,
            'seat_number' => $seatNumber,
            'seat_preserved' => true,
            'seat_vacated' => false,
            'timestamp' => date('Y-m-d H:i:s'),
            'username' => $userData['username'] ?? null,
            'user_name' => $userData['name'] ?? null,
            'profile_url' => $userData['profile_url'] ?? null,
            'message' => ($userData['username'] ?? 'User') . ' temporarily offline',
        ];
        // Prefer offline-only — do NOT emit user:left (app treats that as left room).
        $this->broadcastToRoom($roomId, [
            'event' => 'user:offline',
            'data' => $payload,
        ]);
        echo "🔌 User {$appUserId} soft-offline room $roomId reason={$reason} seat_preserved=1\n";
    }

    private function broadcastUserOffline(int $roomId, int $userId, string $reason = 'disconnected'): void
    {
        // Hard leave path only (leave_room / kick / ghost after long grace).
        // Generic disconnected/connection_closed must NOT clear seats.
        $softReasons = ['disconnected', 'connection_closed', 'socket_close', 'soft_disconnect', 'disconnect_timeout'];
        if (in_array($reason, $softReasons, true)) {
            $this->broadcastUserSoftOffline($roomId, $userId, $reason === 'disconnected' ? 'soft_disconnect' : $reason);
            return;
        }

        if ($reason === '') {
            $reason = 'disconnected';
        }

        $userData = [];
        $appUserId = (int) $userId;
        $uniqueUserId = null;
        try {
            $userData = $this->getUserInfo($userId) ?: [];
            $ids = $this->resolveAppUserIds($userId);
            $appUserId = (int) ($ids['app_user_id'] ?? $userId);
            if ($appUserId <= 0) {
                $appUserId = (int) $userId;
            }
            $uniqueUserId = $ids['unique_user_id'] ?? null;
        } catch (Throwable $e) {
            $appUserId = (int) $userId;
        }

        $leftPayload = [
            'room_id' => $roomId,
            'user_id' => $appUserId,
            'unique_user_id' => $uniqueUserId,
            'reason' => $reason,
            'seat_number' => null,
            'seat_preserved' => false,
            'timestamp' => date('Y-m-d H:i:s'),
        ];
        $this->broadcastToRoom($roomId, [
            'event' => 'user:left',
            'data' => $leftPayload,
        ]);
        $this->broadcastToRoom($roomId, [
            'event' => 'user:offline',
            'data' => array_merge($leftPayload, [
                'username' => $userData['username'] ?? null,
                'user_name' => $userData['name'] ?? null,
                'profile_url' => $userData['profile_url'] ?? null,
                'message' => ($userData['username'] ?? 'User') . ' left the room',
                'seat_vacated' => true,
            ]),
        ]);
        echo "🔌 User {$appUserId} hard-leave room $roomId reason={$reason}\n";

        $seatNumber = 0;
        $vacated = false;
        try {
            $this->checkDatabaseConnection();
            if ($this->db) {
                require_once __DIR__ . '/room_seat_switch_helper.php';
                $vacateResult = room_seat_vacate_user($this->db, $roomId, $userId);
                if (!empty($vacateResult['ok'])) {
                    $seatNumber = (int) ($vacateResult['seat_number'] ?? 0);
                    $vacated = $seatNumber > 0;
                    $this->clearUserSeatInMemory($roomId, $userId);
                    $this->markRoomSeatsMutated($roomId);
                    if (function_exists('room_seat_clear_disconnect_grace')) {
                        room_seat_clear_disconnect_grace($userId, $roomId);
                    }
                } elseif (function_exists('room_seat_find_user_seat')) {
                    $seatNumber = (int) (room_seat_find_user_seat($this->db, $roomId, $userId) ?? 0);
                }
                $this->removeUserFromRoomParticipants($roomId, $userId);
            }

            if (isset($this->roomSeats[$roomId])) {
                $this->hydrateRoomSeatsFromDatabase($roomId);
            }

            if ($vacated && $seatNumber > 0) {
                $this->broadcastToRoom($roomId, [
                    'event' => 'seat:vacated',
                    'data' => [
                        'room_id' => $roomId,
                        'seat_number' => $seatNumber,
                        'user_id' => $appUserId,
                        'unique_user_id' => $uniqueUserId,
                        'reason' => $reason,
                        'timestamp' => date('Y-m-d H:i:s'),
                    ],
                ]);
                $this->broadcastCanonicalSeatsUpdate($roomId);
            }
        } catch (Throwable $e) {
            echo "⚠️ offline cleanup room {$roomId} user {$userId}: " . $e->getMessage() . "\n";
        }

        $this->publishHotParticipantCount($roomId);
        echo "🔌 User {$appUserId} hard cleanup room $roomId reason={$reason}"
            . ($vacated ? " — vacated seat {$seatNumber}" : " — no seat") . "\n";
    }

    /**
     * Clear ghost/stale seats after real absence:
     * - occupied + not in room_participants + no active WS + no soft grace
     * - occupied + participant stuck + no WS + offlineGrace elapsed + reconn cache clear
     * Flicker preserve-vacate paths are unchanged; this is server-only eviction.
     */
    private function sweepGhostSeats(): void
    {
        $now = time();
        if (($now - $this->lastGhostSeatSweepAt) < 30) {
            return;
        }
        $this->lastGhostSeatSweepAt = $now;
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return;
        }

        try {
            require_once __DIR__ . '/room_seat_switch_helper.php';
            // Heal orphan rows: is_occupied=0 but user_id still set.
            @$this->db->query(
                'UPDATE room_seats SET user_id = NULL, receiving_value = 0, occupied_at = NULL
                 WHERE COALESCE(is_occupied, 0) = 0 AND user_id IS NOT NULL'
            );
            $sql = "
                SELECT rs.room_id, rs.seat_number, rs.user_id, rs.updated_at
                FROM room_seats rs
                WHERE COALESCE(rs.is_occupied, 0) <> 0
                  AND rs.user_id IS NOT NULL
                LIMIT 120
            ";
            $res = $this->db->query($sql);
            if (!$res) {
                return;
            }

            $seenKeys = [];
            while ($row = $res->fetch_assoc()) {
                $roomId = (int) $row['room_id'];
                $userId = (int) $row['user_id']; // DB canonical users.id
                $seatNumber = (int) $row['seat_number'];
                if ($roomId <= 0 || $userId <= 0) {
                    continue;
                }
                $key = $this->offlinePresenceKey($roomId, $userId);
                $seenKeys[$key] = true;
                $candidates = $this->getSeatUserIdCandidates($userId);
                $idsHint = $candidates !== [] ? implode(',', $candidates) : (string) $userId;

                // Still connected on seat WS (any ID form) — keep seat
                if ($this->userHasActiveConnection($roomId, $userId)) {
                    unset($this->seatOfflineSince[$key], $this->pendingOffline[$key], $this->softOfflineOccupants[$key]);
                    // Heal participant row if missing under this ID form
                    if (!$this->userHasRoomParticipant($roomId, $userId)) {
                        $this->addUserToRoomParticipants($roomId, $userId);
                    }
                    continue;
                }

                $hasParticipant = $this->userHasRoomParticipant($roomId, $userId);
                $inRoom = $this->isUserInRoomPresence($roomId, $userId);
                $seatUpdatedUnix = !empty($row['updated_at']) ? (int) strtotime((string) $row['updated_at']) : null;

                if ($hasParticipant || $inRoom) {
                    if ($this->shouldServerEvictStaleMember($roomId, $userId, $seatUpdatedUnix)) {
                        echo "🧹 ghost_cleanup stale room={$roomId} seat={$seatNumber}"
                            . " seated_user_id={$userId} candidates=[{$idsHint}]"
                            . " socket_open=no why=stale_absence\n";
                        $this->evictStaleRoomMember($roomId, $userId, 'stale_absence');
                    } else {
                        unset($this->seatOfflineSince[$key]);
                    }
                    continue;
                }

                echo "🧹 ghost_cleanup classify room={$roomId} seat={$seatNumber}"
                    . " seated_user_id={$userId} candidates=[{$idsHint}] participant=no"
                    . " socket_open=no why=presence_gone\n";
                $this->vacateGhostSeatAndBroadcast($roomId, $userId, 'presence_gone');
            }

            // Evict disconnected audience members (not in room_seats) after grace period
            $now = time();
            foreach ($this->seatOfflineSince as $key => $offlineAt) {
                if (isset($seenKeys[$key])) {
                    continue; // Already processed in the room_seats loop above
                }
                if (($now - $offlineAt) >= $this->offlineGraceSeconds) {
                    $parts = explode(':', $key);
                    $pRoomId = (int) ($parts[0] ?? 0);
                    $pUserId = (int) ($parts[1] ?? 0);
                    if ($pRoomId > 0 && $pUserId > 0) {
                        $this->evictStaleRoomMember($pRoomId, $pUserId, 'stale_absence');
                    }
                    unset($this->seatOfflineSince[$key]);
                }
            }

            // ✅ Hard database sweep for stale room participants (solves server restart orphans)
            // Audience only. Seated users are handled by the loop above with grace periods.
            try {
                $staleSql = "SELECT room_id, user_id FROM room_participants WHERE joined_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)";
                $staleRes = $this->db->query($staleSql);
                if ($staleRes) {
                    while ($staleRow = $staleRes->fetch_assoc()) {
                        $pRoomId = (int) $staleRow['room_id'];
                        $pUserId = (int) $staleRow['user_id'];
                        if ($pRoomId > 0 && $pUserId > 0) {
                            $key = $this->offlinePresenceKey($pRoomId, $pUserId);
                            if (!isset($seenKeys[$key]) && !$this->userHasActiveConnection($pRoomId, $pUserId)) {
                                $this->evictStaleRoomMember($pRoomId, $pUserId, 'stale_absence');
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                echo "participant sweep error: " . $e->getMessage() . "\n";
            }
        } catch (Exception $e) {
            echo "ghost seat sweep error: " . $e->getMessage() . "\n";
        }
    }

    /** Accept action from action, event, or type (Flutter may send event-only ping). */
    private function resolveIncomingAction(array $data): string
    {
        foreach (['action', 'event', 'type'] as $field) {
            if (!isset($data[$field])) {
                continue;
            }
            $value = strtolower(trim((string) $data[$field]));
            if ($value !== '') {
                return $value;
            }
        }
        return '';
    }

    /** Merge nested data.{fields} into top-level WS payloads (Flutter sometimes nests). */
    private function flattenSeatPayload(array $data): array
    {
        if (!isset($data['data']) || !is_array($data['data'])) {
            return $data;
        }
        foreach ($data['data'] as $key => $value) {
            if (!array_key_exists($key, $data) || $data[$key] === '' || $data[$key] === null) {
                $data[$key] = $value;
            }
        }
        return $data;
    }

    private function forceMicKey(int $roomId, int $userId): string
    {
        return $roomId . ':' . $userId;
    }

    private function wasRecentForceMicRemove(int $roomId, int $userId, int $withinSeconds = 30): bool
    {
        $key = $this->forceMicKey($roomId, $userId);
        if (isset($this->forceMicBlock[$key])) {
            return true;
        }
        $at = (int) ($this->forceMicRecentAt[$key] ?? 0);
        return $at > 0 && (time() - $at) <= $withinSeconds;
    }

    private function touchConnectionActivity(ConnectionInterface $conn): void
    {
        $connId = $this->getConnectionId($conn);
        if (isset($this->userConnections[$connId])) {
            $this->userConnections[$connId]['last_activity'] = time();
        }
    }

    private function handleClientPing(ConnectionInterface $conn, array $data): void
    {
        $connId = $this->getConnectionId($conn);
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);

        if (isset($this->userConnections[$connId])) {
            $this->userConnections[$connId]['last_activity'] = time();
            if ($roomId <= 0) {
                $roomId = (int) ($this->userConnections[$connId]['room_id'] ?? 0);
            }
            if ($userId <= 0) {
                $userId = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
            }
        }

        if ($roomId > 0 && $userId > 0) {
            $this->cancelPendingOffline($roomId, $userId);
        }

        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'pong',
            'action' => 'pong',
            'message' => 'pong',
            'timestamp' => time(),
            'seat_preserved' => true,
        ]));
    }

    /**
     * Server-side keepalive so mobile proxies do not drop idle connections.
     */
    public function sendKeepaliveToAll(): void
    {
        $this->flushPendingOfflineBroadcasts();
        $this->sweepGhostSeats();

        $payload = json_encode([
            'status' => 'success',
            'event' => 'ping',
            'action' => 'ping',
            'timestamp' => time(),
        ]);

        $dead = [];
        foreach ($this->userConnections as $connId => $userInfo) {
            if (!isset($userInfo['connection'])) {
                continue;
            }
            try {
                $userInfo['connection']->send($payload);
            } catch (Exception $e) {
                // Do NOT silent-forget: that drops get_room_users without user:left.
                $dead[] = $connId;
            }
        }
        foreach ($dead as $connId) {
            $this->dropDeadConnection($connId, 'disconnected');
        }
    }

    /**
     * Drop a dead WS and broadcast leave/offline if it was the user's last socket.
     * Used by onClose and keepalive — never forget without presence push.
     */
    private function dropDeadConnection(string $connId, string $reason = 'disconnected'): void
    {
        if (!isset($this->userConnections[$connId])) {
            return;
        }

        $userInfo = $this->userConnections[$connId];
        $roomId = (int) ($userInfo['room_id'] ?? 0);
        $userId = (int) ($userInfo['user_id'] ?? 0);

        $this->forgetUserConnection($connId);

        if ($roomId <= 0 || $userId <= 0) {
            return;
        }
        // Another tab/device still connected — keep seat + presence
        if ($this->userHasActiveConnection($roomId, $userId)) {
            echo "🔌 User $userId disconnected one socket but still online in room $roomId\n";
            return;
        }

        // Soft drop: keep seat + occupants list during grace (slow-net reconnect).
        // Hard vacate only via ghost_cleanup after grace.
        $key = $this->offlinePresenceKey($roomId, $userId);
        if (!isset($this->seatOfflineSince[$key])) {
            $this->seatOfflineSince[$key] = time();
        }
        $until = (int) $this->seatOfflineSince[$key] + $this->offlineGraceSeconds;
        $this->pendingOffline[$key] = $until;
        $this->softOfflineOccupants[$key] = [
            'room_id' => $roomId,
            'user_id' => $userId,
            'username' => (string) ($userInfo['username'] ?? ''),
            'name' => (string) ($userInfo['name'] ?? ''),
            'profile_url' => (string) ($userInfo['profile_url'] ?? ''),
            'until' => $until,
        ];
        if (function_exists('room_seat_mark_disconnect_grace')) {
            room_seat_mark_disconnect_grace($userId, $roomId, $this->offlineGraceSeconds);
        }
        // Do not emit user:offline for seated users — app may clear the mic avatar
        // even when seat_preserved=true, while Zego voice stays up.
        $seated = false;
        if (isset($this->roomSeats[$roomId]) && is_array($this->roomSeats[$roomId])) {
            foreach ($this->roomSeats[$roomId] as $seat) {
                if (!empty($seat['is_occupied']) && $this->seatUserMatches($seat['user_id'] ?? null, $userId)) {
                    $seated = true;
                    break;
                }
            }
        }
        if (!$seated && $this->db && function_exists('room_seat_find_user_seat')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
            $seated = (bool) room_seat_find_user_seat($this->db, $roomId, $userId);
        }
        if ($seated) {
            echo "🚪 User {$userId} soft-disconnect room {$roomId} seated skip user:offline grace={$this->offlineGraceSeconds}s\n";
        } else {
            $this->broadcastUserSoftOffline($roomId, $userId, $reason !== '' ? $reason : 'soft_disconnect');
            echo "🚪 User {$userId} soft-disconnect room {$roomId} seat_preserved grace={$this->offlineGraceSeconds}s\n";
        }
        $this->endMusicSessionIfController($roomId, $userId, 'controller_disconnected');
    }

    private function handleUserDisconnect(ConnectionInterface $conn)
    {
        $this->dropDeadConnection($this->getConnectionId($conn), 'disconnected');
    }

    /**
     * ✅ Add user to room_participants (get_rooms active count).
     * Stores the client-sent user_id only — presence matching uses ID candidates separately.
     */
    private function addUserToRoomParticipants($roomId, $userId)
    {
        $userId = (int) $userId;
        $roomId = (int) $roomId;
        if ($roomId <= 0 || $userId <= 0 || !$this->db) {
            return;
        }
        try {
            $isHost = 0;
            $insert = $this->db->prepare("INSERT IGNORE INTO room_participants (room_id, user_id, is_host, joined_at) VALUES (?, ?, ?, NOW())");
            if ($insert) {
                $insert->bind_param("iii", $roomId, $userId, $isHost);
                $insert->execute();
                $insert->close();
            }
        } catch (Exception $e) {
            // Silently fail - not critical for functionality
        }
    }

    /**
     * ✅ Remove user from room_participants (all ID forms for this person).
     */
    private function removeUserFromRoomParticipants($roomId, $userId)
    {
        $roomId = (int) $roomId;
        $userId = (int) $userId;
        if ($roomId <= 0 || $userId <= 0 || !$this->db) {
            return;
        }
        try {
            $ids = [$userId];
            $candidates = $this->getSeatUserIdCandidates($userId);
            if ($candidates !== []) {
                $ids = $candidates;
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $sql = "DELETE FROM room_participants WHERE room_id = ? AND user_id IN ($placeholders)";
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                return;
            }
            $types = 'i' . str_repeat('i', count($ids));
            mysqli_stmt_bind($stmt, $types, array_merge([$roomId], $ids));
            $stmt->execute();
            $stmt->close();
            echo "✅ User $userId removed from room_participants for room $roomId\n";
            if ($this->db instanceof mysqli && function_exists('mic_invite_cancel_for_user')) {
                mic_invite_cancel_for_user($this->db, $roomId, $userId, 'left_room');
            }
            if ($this->db instanceof mysqli) {
                require_once __DIR__ . '/user_room_presence_helper.php';
                // Only clear profile presence if user is not still in another room connection
                $stillElsewhere = false;
                foreach ($this->userConnections as $info) {
                    if (!empty($info['internal'])) {
                        continue;
                    }
                    $rid = (int) ($info['room_id'] ?? 0);
                    $uid = (int) ($info['user_id'] ?? 0);
                    if ($rid > 0 && $rid !== $roomId && $this->seatUserMatches($uid, $userId)) {
                        $stillElsewhere = true;
                        break;
                    }
                }
                if (!$stillElsewhere) {
                    user_room_presence_clear($this->db, $userId, true);
                }
            }
        } catch (Exception $e) {
            echo "❌ Error removing from room_participants: " . $e->getMessage() . "\n";
        }
    }

    public function tickMicInvites(): void
    {
        if (!($this->db instanceof mysqli) || !function_exists('mic_invite_expire_due')) {
            return;
        }
        try {
            $expired = mic_invite_expire_due($this->db);
            foreach ($expired as $row) {
                $roomId = (int) ($row['room_id'] ?? 0);
                if ($roomId <= 0) {
                    continue;
                }
                $payload = mic_invite_ws_payload($row, 'mic_invite_expired', $this->db);
                $msg = array_merge($payload, [
                    'event' => 'mic_invite_expired',
                    'action' => 'mic_invite_expired',
                    'data' => $payload,
                ]);
                $invitee = (int) ($payload['invited_user_id'] ?? $row['invited_user_id'] ?? 0);
                if ($invitee > 0) {
                    $this->sendPrivateToUser($roomId, $invitee, $msg);
                }
                $this->broadcastToRoom($roomId, $msg);
            }
        } catch (Throwable $e) {
            // never break the seat loop
        }
    }
}

// 🚀 Start the server
echo "🚀 Starting Seat WebSocket Server...\n";
echo "💡 Make sure port 8083 is not blocked by firewall\n";

$port = (int) (getenv('WS_PORT') ?: 8083);

$seat = new SeatWebSocket();
$server = IoServer::factory(
    new HttpServer(
        new WsServer($seat)
    ),
    $port
);

$luckyTick = (strpos(str_replace('\\', '/', __DIR__), 'oniza-voice') !== false) ? 1.0 : 0.25;
$seat->setLoop($server->loop);
$server->loop->addPeriodicTimer($luckyTick, function () use ($seat) {
    $seat->tickLuckyBags();
});

$server->loop->addPeriodicTimer(0.25, function () use ($seat) {
    $seat->flushPendingSeatBroadcasts();
});

$server->loop->addPeriodicTimer(1.0, function () use ($seat) {
    $seat->tickMicInvites();
});

$server->loop->addPeriodicTimer(10.0, function () use ($seat) {
    $seat->sendKeepaliveToAll();
});

echo "✅ Seat WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "🗄️ Database integration: ACTIVE\n";
echo "💬 Message broadcasting: ENABLED\n";
echo "💓 Keepalive ping: every 10s to all clients (ping/pong + event/action)\n";
echo "🪑 Disconnect policy: keep seat while still a room member; vacate only on leave/kick/presence_gone\n";
echo "🎁 Lucky Bag: expire sweep every 250ms + batch WS push (lucky_bag:send / lucky_bag:click)\n";

$server->run();
?>