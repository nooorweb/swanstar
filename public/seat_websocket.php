<?php
/**
 * SEAT MANAGEMENT WEBSOCKET SERVER - WITH BROADCAST TO ALL USERS
 * Real-time seat management with proper message broadcasting
 */

require_once 'vendor/autoload.php';
require_once __DIR__ . '/fcm_config.php';
require_once __DIR__ . '/fcm_send_helper.php';
require_once __DIR__ . '/lucky_bag_room_trait.php';
require_once __DIR__ . '/room_music_session_helper.php';
require_once __DIR__ . '/livekit_music_bot_helper.php';
require_once __DIR__ . '/room_youtube_session_helper.php';
require_once __DIR__ . '/room_chat_image_helper.php';
require_once __DIR__ . '/mastermind_helpers.php';
require_once __DIR__ . '/room_seat_mute_helper.php';
require_once __DIR__ . '/room_moderation_helpers.php';
require_once __DIR__ . '/vip_user_level_helper.php';
require_once __DIR__ . '/room_effects_helpers.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/ban_enforcement_helper.php';
require_once __DIR__ . '/broadcast_message_helper.php';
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
    protected $musicSessions = [];
    /** @var array<int, array<string, mixed>> room_id => youtube session */
    protected $youtubeSessions = [];
    protected $userConnections;
    protected $db; // Database connection
    protected $userInfoCache; // Cache for user info to avoid repeated DB queries
    protected $lastDbPing = 0;
    protected $roomMicMaxCache = [];
    protected $seatHydrateAt = [];
    /** @var array<int, int> room_id => unix time of last seat DB mutation */
    protected $seatMutationAt = [];
    protected $kickoutCache = [];
    protected $seatUserIdCandidatesCache = [];
    /** @var array<string, int> user|device => unix time the ban check may be skipped */
    protected $banAllowUntil = [];
    protected $appBaseUrl = null;
    /** @var \React\EventLoop\LoopInterface|null */
    protected $loop = null;
    /** @var array<int, array<string, array{user_a_id:int,user_b_id:int}>> */
    protected $cpActivePairs = [];
    public function __construct()
    {
        $this->clients = new \SplObjectStorage;
        $this->roomSeats = [];
        $this->userConnections = [];
        $this->userInfoCache = []; // Initialize user info cache
        $this->roomParticipantsCache = [];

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
        } catch (\Throwable $e) {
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
        // Hourly seat coin reward is permanently disabled per management request.
        return;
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

            // Step 1: Try Primary Key `id = ?` (0.01ms indexed lookup)
            $stmt = $this->db->prepare("SELECT id, unique_user_id, username, name, profile_url, email, country FROM users WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $userId);
                if ($stmt->execute()) {
                    $result = $stmt->get_result();
                    if ($result && $result->num_rows > 0) {
                        $user = $result->fetch_assoc();
                        $stmt->close();

                        $userInfo = [
                            'id' => (int) $user['id'],
                            'unique_user_id' => (string) ($user['unique_user_id'] ?? ''),
                            'username' => $user['username'] ?? $user['name'] ?? "User",
                            'name' => $user['name'] ?? $user['username'] ?? "User",
                            'profile_url' => $this->absoluteAssetUrl($user['profile_url'] ?? null),
                            'email' => $user['email'] ?? null,
                            'country' => $user['country'] ?? null,
                            'vip_level' => 0,
                        ];
                        $this->attachVipLevelToUserInfo($userInfo);
                        $this->userInfoCache[$userId] = $userInfo;
                        $this->userInfoCache[(int) $user['id']] = $userInfo;
                        return $userInfo;
                    }
                }
                $stmt->close();
            }

            // Step 2: Fallback to unique_user_id (string bind for varchar column to hit unique index!)
            $stmt2 = $this->db->prepare("SELECT id, unique_user_id, username, name, profile_url, email, country FROM users WHERE unique_user_id = ? LIMIT 1");
            if ($stmt2) {
                $uidStr = (string) $userId;
                $stmt2->bind_param("s", $uidStr);
                if ($stmt2->execute()) {
                    $result2 = $stmt2->get_result();
                    if ($result2 && $result2->num_rows > 0) {
                        $user = $result2->fetch_assoc();
                        $stmt2->close();

                        $userInfo = [
                            'id' => (int) $user['id'],
                            'unique_user_id' => (string) ($user['unique_user_id'] ?? ''),
                            'username' => $user['username'] ?? $user['name'] ?? "User",
                            'name' => $user['name'] ?? $user['username'] ?? "User",
                            'profile_url' => $this->absoluteAssetUrl($user['profile_url'] ?? null),
                            'email' => $user['email'] ?? null,
                            'country' => $user['country'] ?? null,
                            'vip_level' => 0,
                        ];
                        $this->attachVipLevelToUserInfo($userInfo);
                        $this->userInfoCache[$userId] = $userInfo;
                        $this->userInfoCache[(int) $user['id']] = $userInfo;
                        return $userInfo;
                    }
                }
                $stmt2->close();
            }

            // Fallback - still better than "User 100252"
            $guestInfo = [
                'id' => $userId,
                'unique_user_id' => (string) $userId,
                'username' => "Guest",
                'name' => "Guest",
                'profile_url' => null,
                'email' => null,
                'country' => null
            ];

            // Cache guest info too
            $this->userInfoCache[$userId] = $guestInfo;
            return $guestInfo;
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
            $sql = "SELECT id, unique_user_id, username, name, profile_url, email, country
                    FROM users
                    WHERE id IN ($placeholders) OR unique_user_id IN ($placeholders)";
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                return $map;
            }

            $types = str_repeat('i', count($missing) * 2);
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
                    'country' => $row['country'] ?? null,
                    'vip_level' => 0,
                ];
                $internalId = (int) $row['id'];
                $uniqueId = (int) ($row['unique_user_id'] ?? 0);
                $this->userInfoCache[$internalId] = $userInfo;
                $map[$internalId] = $userInfo;
                if ($uniqueId > 0 && $uniqueId !== $internalId) {
                    $this->userInfoCache[$uniqueId] = $userInfo;
                    $map[$uniqueId] = $userInfo;
                }
            }
            $stmt->close();
            $this->attachVipLevelsToUserInfoMap($map);
        } catch (Exception $e) {
            echo '⚠️ getUserInfoBatch failed: ' . $e->getMessage() . "\n";
        }

        return $map;
    }

    /**
     * Attach live vip_level from user_vips onto a single userInfo row.
     *
     * @param array<string,mixed> $userInfo
     */
    private function attachVipLevelToUserInfo(array &$userInfo): void
    {
        if (!$this->db instanceof mysqli) {
            $userInfo['vip_level'] = (int) ($userInfo['vip_level'] ?? 0);
            return;
        }
        try {
            vip_user_attach_to_user($this->db, $userInfo, true);
        } catch (Throwable $e) {
            $userInfo['vip_level'] = (int) ($userInfo['vip_level'] ?? 0);
        }
    }

    /**
     * Batch-attach vip_level for seat hydration user maps.
     *
     * @param array<int,array<string,mixed>> $map
     */
    private function attachVipLevelsToUserInfoMap(array &$map): void
    {
        if (!$this->db instanceof mysqli || $map === []) {
            return;
        }
        try {
            $ids = [];
            foreach ($map as $info) {
                $id = (int) ($info['id'] ?? 0);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
            $levels = vip_user_levels_map($this->db, $ids);
            foreach ($map as $key => &$info) {
                $id = (int) ($info['id'] ?? 0);
                $level = $id > 0 ? (int) ($levels[$id] ?? 0) : 0;
                $info['vip_level'] = $level;
                if ($id > 0) {
                    $this->userInfoCache[$id] = $info;
                }
                if (is_int($key) || ctype_digit((string) $key)) {
                    $this->userInfoCache[(int) $key] = $info;
                }
            }
            unset($info);
        } catch (Throwable $e) {
            // optional
        }
    }

    /**
     * Match seat occupant against app user_id (internal id or unique_user_id).
     */
    private function seatUserMatches($seatUserId, $requestUserId): bool
    {
        if ($seatUserId === null || $requestUserId === null) {
            return false;
        }
        $rId = (int) $requestUserId;
        if ($rId <= 0) {
            return false;
        }

        if (is_array($seatUserId)) {
            $sId = (int) ($seatUserId['user_id'] ?? 0);
            $sUid = (int) ($seatUserId['unique_user_id'] ?? 0);
            if (($sId > 0 && $sId === $rId) || ($sUid > 0 && $sUid === $rId)) {
                return true;
            }
            $candidates = $this->getSeatUserIdCandidates($rId);
            if (($sId > 0 && in_array($sId, $candidates, true)) || ($sUid > 0 && in_array($sUid, $candidates, true))) {
                return true;
            }
            if ($sId > 0 && in_array($rId, $this->getSeatUserIdCandidates($sId), true)) {
                return true;
            }
            if ($sUid > 0 && in_array($rId, $this->getSeatUserIdCandidates($sUid), true)) {
                return true;
            }
            return false;
        }

        $sId = (int) $seatUserId;
        if ($sId <= 0) {
            return false;
        }
        if ($sId === $rId) {
            return true;
        }

        $candidates = $this->getSeatUserIdCandidates($rId);
        if (in_array($sId, $candidates, true)) {
            return true;
        }
        $seatCandidates = $this->getSeatUserIdCandidates($sId);
        return in_array($rId, $seatCandidates, true);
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
            $this->checkDatabaseConnection();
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
            $isInternal = isset($queryParams['internal']) && (string) $queryParams['internal'] === '1';
            $username = $queryParams['username'] ?? null;
            $profileUrl = $queryParams['profile_url'] ?? null;
            $deviceId = ban_enforce_normalize_device_id(
                (string) ($queryParams['device_id'] ?? $queryParams['deviceId'] ?? '')
            );

            echo "🎯 URL Params - Room: $roomId, User: $userId\n";

            if ($isInternal) {
                $this->userConnections[$connId] = [
                    'room_id' => (int) $roomId,
                    'user_id' => 0,
                    'username' => 'internal',
                    'name' => 'internal',
                    'profile_url' => null,
                    'internal' => true,
                    'connection' => $conn,
                ];
                echo "🔧 Internal seat push connection: {$connId}\n";
                return;
            }

            // ✅ STEP 2: REGISTER USER IMMEDIATELY IF PARAMETERS PROVIDED
            if ($roomId && $userId) {
                try {
                    $roomId = (int) $roomId;
                    $userId = (int) $userId;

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
                                    echo "⛔ Rejecting replaced device connection on /ws/seat user={$userId} dev={$deviceId} active={$activeDev}\n";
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

                    $userCountry = null;
                    if (!empty($queryParams['country'])) {
                        $userCountry = trim((string) $queryParams['country']);
                    } elseif (!empty($queryParams['country_code'])) {
                        $userCountry = trim((string) $queryParams['country_code']);
                    }

                    // Accept the socket before any database work so the next user is not queued.
                    $this->userConnections[$connId] = [
                        'room_id' => $roomId,
                        'user_id' => $userId,
                        'username' => $username ?? 'User',
                        'name' => $username ?? 'User',
                        'profile_url' => $this->absoluteAssetUrl($profileUrl),
                        'device_id' => $deviceId,
                        'country' => $userCountry,
                        'country_code' => !empty($queryParams['country_code']) ? trim((string) $queryParams['country_code']) : ($userCountry ? room_country_iso_upper($userCountry) : null),
                        'connection' => $conn
                    ];

                    // Tell this phone it is in the room before any seat query.
                    // A cold room used to block the socket until the database answered,
                    // so the user could not tell whether join had worked.
                    $this->sendRoomJoinedAck($conn, $roomId, $userId);
                    if (isset($this->roomSeats[$roomId])) {
                        $this->sendSeatUpdate($conn, $roomId);
                    }

                    $this->deferAfterJoin(function () use ($conn, $connId, $roomId, $userId, $deviceId) {
                        if (!isset($this->userConnections[$connId])) {
                            return;
                        }
                        if ($this->rejectIfBanned($conn, $userId, $deviceId)) {
                            return;
                        }
                        $this->clearSeatDisconnectGrace($roomId, $userId);
                        if (!isset($this->roomSeats[$roomId])) {
                            $this->sendFreshSeatUpdate($conn, $roomId, false);
                        }
                        $this->sendRoomMusicSessionSnapshot($conn, $roomId);
                        $this->sendRoomYoutubeSessionSnapshot($conn, $roomId);
                        $userInfo = $this->getUserInfo($userId);
                        if (!$userInfo || !isset($userInfo['id'])) {
                            echo "❌ User $userId not found in database for URL registration - using guest mode\n";
                            return;
                        }
                        $deny = room_join_country_deny_payload($this->db, (int) $userInfo['id'], $roomId);
                        if ($deny !== null) {
                            unset($this->userConnections[$connId]);
                            $this->sendError($conn, $deny['message'], $deny);
                            echo "🚫 country_mismatch URL join user={$userId} room={$roomId}\n";
                            try {
                                $conn->close();
                            } catch (Throwable $e) {
                            }
                            return;
                        }
                        if (!isset($this->userConnections[$connId])) {
                            return;
                        }
                        $this->userConnections[$connId]['user_id'] = (int) $userInfo['id'];
                        $this->userConnections[$connId]['raw_user_id'] = $userId;
                        $this->userConnections[$connId]['unique_user_id'] = (string) ($userInfo['unique_user_id'] ?? '');
                        $this->userConnections[$connId]['username'] = $userInfo['username'] ?? 'Guest';
                        $this->userConnections[$connId]['name'] = $userInfo['name'] ?? 'Guest';
                        $this->userConnections[$connId]['profile_url'] = $userInfo['profile_url'] ?? null;
                        if (!empty($userInfo['country'])) {
                            $this->userConnections[$connId]['country'] = $userInfo['country'];
                            if (empty($this->userConnections[$connId]['country_code'])) {
                                $this->userConnections[$connId]['country_code'] = room_country_iso_upper($userInfo['country']);
                            }
                        }
                        echo "✅ User " . ($userInfo['username'] ?? 'Guest') . " ($userId) auto-registered in room $roomId via URL\n";
                        try {
                            $this->broadcastUserJoined($roomId, $userId, $userInfo, null, $conn);
                            if (isset($this->userConnections[$connId])) {
                                $this->userConnections[$connId]['entry_fx_sent'] = true;
                            }
                        } catch (Exception $e) {
                            echo "⚠️ Error broadcasting join message: " . $e->getMessage() . "\n";
                        }
                        try {
                            $this->addUserToRoomParticipants($roomId, $userId);
                        } catch (Exception $e) {
                            echo "⚠️ Error adding to room_participants: " . $e->getMessage() . "\n";
                        }
                    });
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

            if (!$data || (!isset($data['action']) && empty($data['event']))) {
                $this->sendError($from, 'Invalid message format');
                return;
            }

            // Allow event-style payloads: {"event":"room:entry_effect", ...}
            if (!isset($data['action']) && isset($data['event'])) {
                $data['action'] = $data['event'];
            }

            $action = $data['action'];
            // Fast path: ping/heartbeat must not wait on DB (mobile keepalive).
            if (in_array($action, ['ping', 'heartbeat', 'keepalive', 'background_keepalive'], true)) {
                $from->send(json_encode([
                    'status' => 'success',
                    'event' => 'pong',
                    'action' => 'pong',
                    'message' => 'pong',
                    'timestamp' => time(),
                    'seat_preserved' => true,
                ]));
                return;
            }

            $this->checkDatabaseConnection();

            require_once __DIR__ . '/anti_ban_helper.php';
            $moderationPayload = array_merge($data, is_array($data['data'] ?? null) ? $data['data'] : []);
            $rejection = antiBanSocketRejection($this->db, (string) $action, $moderationPayload);
            if ($rejection !== null) {
                $from->send(json_encode($rejection));
                return;
            }

            $roomId = $data['room_id'] ?? null;
            $userId = $data['user_id'] ?? null;
            $connId = $this->getConnectionId($from);
            if ($userId === null || $userId === '' || (int) $userId <= 0) {
                $userId = $this->userConnections[$connId]['user_id'] ?? null;
            }
            $deviceId = ban_enforce_normalize_device_id(
                (string) ($data['device_id'] ?? $data['deviceId']
                    ?? ($this->userConnections[$connId]['device_id'] ?? ''))
            );
            if ((int) $userId > 0 || $deviceId !== '') {
                if ($this->rejectIfBanned($from, (int) $userId, $deviceId)) {
                    return;
                }
            }

            if (!in_array($action, ['get_seats', 'ping', 'get_room_users'], true)) {
                echo "📨 Action: $action, Room: $roomId, User: $userId\n";
            }

            switch ($action) {
                case 'join_room':
                    $this->handleJoinRoom($from, $data);
                    break;

                case 'room:entry_effect':
                case 'room_entry_effect':
                case 'entry_effect':
                    $this->handleClientRoomEntryEffect($from, $data);
                    break;

                case 'backpack:equipped':
                case 'backpack_equipped':
                case 'svip:equipped':
                case 'svip_equipped':
                case 'vip:equipped':
                case 'vip_equipped':
                    $this->handleBackpackEquipped($from, $data, (string) $action);
                    break;

                case 'occupy_seat':
                case 'occupy':
                case 'take_seat':
                    $this->handleOccupySeat($from, $data);
                    break;

                case 'vacate_seat':
                case 'leave_seat':
                case 'leave_mic':
                    $this->handleVacateSeat($from, $data);
                    break;

                case 'switch_seat':
                case 'switch':
                case 'change_seat':
                case 'switch_mic':
                case 'change_mic':
                    $this->handleSwitchSeat($from, $data);
                    break;

                case 'sticker:send':
                case 'sticker_send':
                case 'sticker:show':
                case 'sticker_show':
                case 'send_sticker':
                    echo "🖼 Handling sticker send\n";
                    $this->handleStickerSend($from, $data);
                    break;

                case 'leave_room':
                    $this->handleLeaveRoom($from, $data);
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

                case 'seat_mute:on':
                case 'seat_mute:off':
                case 'seat_mute_on':
                case 'seat_mute_off':
                case 'seat:mute':
                case 'seat:unmute':
                    echo "🔇 Handling seat mute: $action\n";
                    $this->handleSeatMute($from, $data, $action);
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


                case 'music:start':
                case 'music_session:start':
                case 'music_session_start':
                    $this->handleMusicSessionStart($from, $data);
                    break;
                case 'music:update':
                case 'music_session:update':
                case 'music_session_update':
                    $this->handleMusicSessionUpdate($from, $data);
                    break;
                case 'music:stop':
                case 'music_session:stop':
                case 'music_session_stop':
                    $this->handleMusicSessionStop($from, $data);
                    break;

                case 'youtube_mode':
                case 'youtube:mode':
                    $this->handleYoutubeMode($from, $data);
                    break;
                case 'youtube_mode:update':
                case 'youtube:mode:update':
                case 'youtube_mode_update':
                    $this->handleYoutubeModeUpdate($from, $data);
                    break;

                case 'get_all_seats_info':
                    echo "🪑 Getting all seats info\n";
                    $this->handleGetAllSeatsInfo($from, $data);
                    break;

                case 'get_room_users':
                    $this->handleGetRoomUsers($from, $data);
                    break;


                case 'get_chat_history':
                    echo "📜 Loading chat history\n";
                    $this->handleGetChatHistory($from, $data);
                    break;

                case 'lucky_bag:send':
                    $this->handleLuckyBagSend($from, $data);
                    break;

                case 'lucky_bag:click':
                    $this->handleLuckyBagClick($from, $data);
                    break;

                case 'send_gift':
                    $this->handleSendGift($from, $data);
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
        $limit = (int) ($data['limit'] ?? 20);
        if ($limit <= 0) {
            $limit = 20;
        }
        if ($limit > 100) {
            $limit = 100;
        }
        $beforeId = (int) ($data['before_id'] ?? $data['before_message_id'] ?? 0);

        if (!$roomId) {
            $this->sendError($conn, 'Missing room_id');
            return;
        }

        try {
            if ($this->db instanceof mysqli && function_exists('room_chat_ensure_message_columns')) {
                room_chat_ensure_message_columns($this->db);
            }

            $query = "SELECT rm.*, COALESCE(u1.username, u2.username) as username, COALESCE(u1.name, u2.name) as name, COALESCE(u1.profile_url, u2.profile_url) as profile_url
                  FROM room_messages rm
                  LEFT JOIN users u1 ON rm.user_id = u1.id
                  LEFT JOIN users u2 ON u1.id IS NULL
                    AND u2.unique_user_id = CAST(rm.user_id AS CHAR) COLLATE utf8mb4_unicode_ci
                  WHERE rm.room_id = ?";
            if ($beforeId > 0) {
                $query .= " AND rm.id < ?";
            }
            $query .= " ORDER BY rm.created_at DESC, rm.id DESC LIMIT ?";

            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                $this->sendError($conn, 'Database error: ' . ($this->db->error ?? 'prepare failed'));
                return;
            }

            if ($beforeId > 0) {
                $stmt->bind_param("iii", $roomId, $beforeId, $limit);
            } else {
                $stmt->bind_param("ii", $roomId, $limit);
            }
            if (!$stmt->execute()) {
                $this->sendError($conn, 'Database error: ' . $stmt->error);
                $stmt->close();
                return;
            }
            $result = $stmt->get_result();

            $messages = [];
            $oldestId = null;
            while ($row = $result->fetch_assoc()) {
                $row['user_name'] = $row['name'] ?? ($row['username'] ?? 'User');
                $messages[] = function_exists('room_chat_format_message_row')
                    ? room_chat_format_message_row($row, $this->db instanceof mysqli ? $this->db : null)
                    : [
                        'message_id' => $row['id'],
                        'room_id' => $row['room_id'],
                        'user_id' => $row['user_id'],
                        'username' => $row['username'] ?? 'User',
                        'user_name' => $row['name'] ?? 'User',
                        'message' => $row['message'],
                        'message_text' => $row['message'],
                        'profile_url' => $row['profile_url'],
                        'timestamp' => $row['created_at'],
                        'created_at' => $row['created_at'],
                    ];
                $id = (int) ($row['id'] ?? 0);
                if ($oldestId === null || ($id > 0 && $id < $oldestId)) {
                    $oldestId = $id;
                }
            }

            $stmt->close();
            $hasMore = count($messages) >= $limit;

            $this->sendSuccess($conn, 'All room messages loaded', [
                'room_id' => $roomId,
                'total_messages' => count($messages),
                'limit' => $limit,
                'before_id' => $beforeId > 0 ? $beforeId : null,
                'next_before_id' => $hasMore ? $oldestId : null,
                'has_more' => $hasMore,
                'messages' => array_reverse($messages)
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
        $roomId = $data['room_id'] ?? null;

        if (!$roomId) {
            $this->sendError($conn, 'Missing room_id');
            return;
        }

        $roomId = (int) $roomId;
        if (isset($this->roomSeats[$roomId]) && is_array($this->roomSeats[$roomId])) {
            $seats = [];
            $occupiedCount = 0;
            $availableCount = 0;
            foreach ($this->roomSeats[$roomId] as $seat) {
                $isOccupied = !empty($seat['is_occupied']);
                if ($isOccupied) {
                    $occupiedCount++;
                } else {
                    $availableCount++;
                }
                $row = [
                    'room_id' => $roomId,
                    'seat_number' => (int) ($seat['seat_number'] ?? 0),
                    'user_id' => $seat['user_id'] ?? null,
                    'is_occupied' => $isOccupied,
                    'is_reserved' => !empty($seat['is_reserved']),
                    'receiving_value' => (float) ($seat['receiving_value'] ?? 0),
                    'is_seat_muted' => (int) ($seat['is_seat_muted'] ?? 0),
                    'seat_muted' => !empty($seat['seat_muted']),
                ];
                if ($isOccupied && !empty($seat['user_id'])) {
                    $row['user_info'] = [
                        'user_id' => (int) $seat['user_id'],
                        'username' => $seat['username'] ?? '',
                        'name' => $seat['name'] ?? ($seat['username'] ?? ''),
                        'profile_url' => $seat['profile_url'] ?? null,
                        'vip_level' => (int) ($seat['vip_level'] ?? 0),
                    ];
                    $row['vip_level'] = (int) ($seat['vip_level'] ?? 0);
                }
                $seats[] = $row;
            }
            $this->sendSuccess($conn, 'Seats information loaded', [
                'room_id' => $roomId,
                'total_seats' => count($seats),
                'occupied_seats' => $occupiedCount,
                'available_seats' => $availableCount,
                'seats' => $seats,
            ]);
            return;
        }

        static $cache = [];
        $now = microtime(true);
        $mutatedAt = (int) ($this->seatMutationAt[$roomId] ?? 0);
        if (
            isset($cache[$roomId])
            && ($now - $cache[$roomId]['t']) < 5
            && $mutatedAt < (int) $cache[$roomId]['t']
        ) {
            $this->sendSuccess($conn, 'Seats information loaded', $cache[$roomId]['data']);
            return;
        }

        try {
            $this->ensureRoomSeatRows($roomId);

            // Query seats from database
            $query = "SELECT * FROM room_seats 
                  WHERE room_id = ?
                  ORDER BY seat_number ASC";

            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                $this->sendError($conn, 'Database error');
                return;
            }

            $stmt->bind_param("i", $roomId);
            $stmt->execute();
            $result = $stmt->get_result();

            $seats = [];
            $occupiedCount = 0;
            $availableCount = 0;

            while ($row = $result->fetch_assoc()) {
                $seat = [
                    'id' => $row['id'],
                    'room_id' => $row['room_id'],
                    'seat_number' => $row['seat_number'],
                    'user_id' => $row['user_id'],
                    'is_occupied' => (bool) $row['is_occupied'],
                    'is_reserved' => (bool) $row['is_reserved'],
                    'reserved_until' => $row['reserved_until'],
                    'receiving_value' => (float) ($row['receiving_value'] ?? 0),
                    'created_at' => $row['created_at'],
                    'updated_at' => $row['updated_at']
                ];
                room_seat_attach_mute_fields($seat);

                if ($row['is_occupied']) {
                    $occupiedCount++;
                } else {
                    $availableCount++;
                }

                $seats[] = $seat;
            }

            $stmt->close();

            // Get user information for occupied seats (single batch query)
            $occupiedUserIds = [];
            foreach ($seats as $seat) {
                if ($seat['is_occupied'] && $seat['user_id']) {
                    $occupiedUserIds[] = (int) $seat['user_id'];
                }
            }
            $userMap = $this->getUserInfoBatch($occupiedUserIds);

            $occupiedSeats = [];
            foreach ($seats as $seat) {
                if ($seat['is_occupied'] && $seat['user_id']) {
                    $uid = (int) $seat['user_id'];
                    $userInfo = $userMap[$uid] ?? $this->getUserInfo($uid);
                    if ($userInfo) {
                        $seat['user_info'] = [
                            'user_id' => $userInfo['id'],
                            'username' => $userInfo['username'],
                            'name' => $userInfo['name'],
                            'profile_url' => $userInfo['profile_url'],
                            'vip_level' => (int) ($userInfo['vip_level'] ?? 0),
                        ];
                        $seat['vip_level'] = (int) ($userInfo['vip_level'] ?? 0);
                    }
                }
                $occupiedSeats[] = $seat;
            }

            $seatPayload = [
                'room_id' => $roomId,
                'total_seats' => count($seats),
                'occupied_seats' => $occupiedCount,
                'available_seats' => $availableCount,
                'seats' => $occupiedSeats
            ];
            $cache[$roomId] = ['t' => $now, 'data' => $seatPayload];
            if (count($cache) > 300) {
                $cache = array_slice($cache, -150, null, true);
            }
            $this->sendSuccess($conn, 'Seats information loaded', $seatPayload);

            echo "🪑 Sent seats info for room $roomId: " . count($seats) . " seats\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading seats information: ' . $e->getMessage());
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
            CURLOPT_CONNECTTIMEOUT_MS => 400,
            CURLOPT_TIMEOUT_MS => 1500,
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

    private function handleSendMessage(ConnectionInterface $conn, $data)
    {
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        $message = trim((string) ($data['message'] ?? $data['caption'] ?? ''));
        $messageType = strtolower(trim((string) ($data['message_type'] ?? 'text')));
        if ($messageType === '' || $messageType === 'send_message') {
            $messageType = 'text';
        }
        $mediaUrl = trim((string) (
            $data['media_url']
            ?? $data['attachment_url']
            ?? $data['image_url']
            ?? ''
        ));

        echo "📨 Received message action - Room: $roomId, User: $userId, Type: $messageType, Message: '$message'\n";

        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Missing room_id or user_id');
            echo "❌ Validation failed - Missing required fields\n";
            return;
        }

        if ($messageType === 'image') {
            if (!($this->db instanceof mysqli)) {
                $this->sendError($conn, 'Database unavailable');
                return;
            }
            $levelCheck = room_chat_can_send_image($this->db, $userId);
            if (!$levelCheck['ok']) {
                $this->sendError($conn, $levelCheck['message'] ?? 'Sending level 10 required');
                return;
            }
            $mediaUrl = room_chat_normalize_media_url($mediaUrl);
            if ($mediaUrl === '') {
                $this->sendError($conn, 'Valid public https media_url is required for image messages');
                return;
            }
        } elseif ($message === '') {
            $this->sendError($conn, 'Missing room_id, user_id, or message');
            echo "❌ Validation failed - Missing required fields\n";
            return;
        } else {
            $mediaUrl = null;
            $messageType = 'text';
        }

        if ($this->db instanceof mysqli) {
            $muteCheck = room_chat_mute_blocks($this->db, $roomId, $userId);
            if (!$muteCheck['ok']) {
                $this->sendError($conn, $muteCheck['message'] ?? 'Chat is muted by the room owner');
                return;
            }
        }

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

        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            echo "❌ User not found in database: $userId\n";
            return;
        }

        $this->ensureConnectionInRoom($conn, $roomId, $userId, $userInfo);

        echo "✅ User found: ID={$userInfo['id']}, Username='{$userInfo['username']}', Profile='{$userInfo['profile_url']}'\n";

        $messageId = $this->saveMessageToDatabase($roomId, $userId, $message, $messageType, $mediaUrl);

        if (!$messageId) {
            $this->sendError($conn, 'Failed to save message');
            echo "❌ Failed to save message to database\n";
            return;
        }

        echo "💾 Message saved with ID: $messageId\n";

        $profileUrl = $this->absoluteAssetUrl($userInfo['profile_url'] ?? null);
        $payload = function_exists('room_chat_format_message_row')
            ? room_chat_format_message_row([
                'id' => $messageId,
                'message_id' => $messageId,
                'room_id' => $roomId,
                'user_id' => (int) ($userInfo['id'] ?? $userId),
                'username' => $userInfo['username'] ?? 'User',
                'user_name' => $userInfo['name'] ?? ($userInfo['username'] ?? 'User'),
                'profile_url' => $profileUrl,
                'message' => $message,
                'message_type' => $messageType,
                'media_url' => $mediaUrl,
                'created_at' => date('Y-m-d H:i:s'),
            ], $this->db instanceof mysqli ? $this->db : null)
            : [
                'message_id' => $messageId,
                'room_id' => $roomId,
                'user_id' => (int) ($userInfo['id'] ?? $userId),
                'username' => $userInfo['username'] ?? 'User',
                'user_name' => $userInfo['name'] ?? ($userInfo['username'] ?? 'User'),
                'message' => $message,
                'message_text' => $message,
                'profile_url' => $profileUrl,
                'message_type' => $messageType,
                'media_url' => $mediaUrl,
                'attachment_url' => $mediaUrl,
                'image_url' => $messageType === 'image' ? $mediaUrl : '',
                'timestamp' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s'),
            ];

        $messageData = function_exists('room_chat_broadcast_payload')
            ? room_chat_broadcast_payload($payload)
            : array_merge($payload, [
                'event' => 'message',
                'action' => 'message',
                'type' => 'message',
                'data' => $payload,
            ]);

        echo "📤 Prepared broadcast data:\n";
        echo $this->encodeSeatJson($messageData) . "\n";

        $sent = $this->broadcastToRoom($roomId, $messageData);
        echo "📡 room chat broadcast room={$roomId} recipients={$sent}\n";

        $this->sendSuccess($conn, 'Message sent', [
            'room_id' => $roomId,
            'user_id' => $userId,
            'message_id' => $messageId,
            'message' => $message,
            'message_type' => $messageType,
            'media_url' => $mediaUrl,
            'attachment_url' => $mediaUrl,
            'image_url' => $messageType === 'image' ? $mediaUrl : '',
            'broadcast_count' => $sent,
        ]);

        echo "✅ Message from {$userInfo['username']} in room $roomId type={$messageType} (Broadcasted to {$sent} users)\n";
        echo "==========================================\n";
    }
    /**
     * ✅ NEW: Load chat history from database
     */
    private function handleGetChatHistory(ConnectionInterface $conn, $data)
    {
        $roomId = $data['room_id'] ?? null;
        $limit = (int) ($data['limit'] ?? 20);
        if ($limit <= 0) {
            $limit = 20;
        }
        if ($limit > 100) {
            $limit = 100;
        }
        $beforeId = (int) ($data['before_id'] ?? $data['before_message_id'] ?? 0);

        if (!$roomId) {
            $this->sendError($conn, 'Missing room_id');
            return;
        }

        try {
            if ($this->db instanceof mysqli && function_exists('room_chat_ensure_message_columns')) {
                room_chat_ensure_message_columns($this->db);
            }

            $query = "SELECT rm.*, COALESCE(u1.username, u2.username) as username, COALESCE(u1.name, u2.name) as name, COALESCE(u1.profile_url, u2.profile_url) as profile_url
                      FROM room_messages rm
                      LEFT JOIN users u1 ON rm.user_id = u1.id
                      LEFT JOIN users u2 ON u1.id IS NULL
                        AND u2.unique_user_id = CAST(rm.user_id AS CHAR) COLLATE utf8mb4_unicode_ci
                      WHERE rm.room_id = ?";
            if ($beforeId > 0) {
                $query .= " AND rm.id < ?";
            }
            $query .= " ORDER BY rm.created_at DESC, rm.id DESC LIMIT ?";

            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                $this->sendError($conn, 'Database error: ' . ($this->db->error ?? 'prepare failed'));
                return;
            }

            if ($beforeId > 0) {
                $stmt->bind_param("iii", $roomId, $beforeId, $limit);
            } else {
                $stmt->bind_param("ii", $roomId, $limit);
            }
            if (!$stmt->execute()) {
                $this->sendError($conn, 'Database error: ' . $stmt->error);
                $stmt->close();
                return;
            }
            $result = $stmt->get_result();

            $messages = [];
            $oldestId = null;
            while ($row = $result->fetch_assoc()) {
                $row['user_name'] = $row['name'] ?? ($row['username'] ?? 'User');
                $messages[] = function_exists('room_chat_format_message_row')
                    ? room_chat_format_message_row($row, $this->db instanceof mysqli ? $this->db : null)
                    : [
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
                $id = (int) ($row['id'] ?? 0);
                if ($oldestId === null || ($id > 0 && $id < $oldestId)) {
                    $oldestId = $id;
                }
            }

            $stmt->close();
            $hasMore = count($messages) >= $limit;

            $this->sendSuccess($conn, 'Chat history loaded', [
                'room_id' => $roomId,
                'total_messages' => count($messages),
                'limit' => $limit,
                'before_id' => $beforeId > 0 ? $beforeId : null,
                'next_before_id' => $hasMore ? $oldestId : null,
                'has_more' => $hasMore,
                'messages' => array_reverse($messages)
            ]);

            echo "📜 Sent chat history for room $roomId: " . count($messages) . " messages\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading chat history: ' . $e->getMessage());
        }
    }

    /**
     * Save message to database and return message ID
     */
    private function saveMessageToDatabase($roomId, $userId, $message, $messageType = 'text', $mediaUrl = null)
    {
        try {
            if ($this->db instanceof mysqli && function_exists('room_chat_insert_message')) {
                $messageId = room_chat_insert_message(
                    $this->db,
                    (int) $roomId,
                    (int) $userId,
                    (string) $message,
                    (string) $messageType,
                    $mediaUrl !== null && $mediaUrl !== '' ? (string) $mediaUrl : null
                );
                if ($messageId) {
                    echo "💾 Message saved to database with ID: $messageId\n";
                    return $messageId;
                }
            }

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

        require_once __DIR__ . '/anti_ban_helper.php';
        if (isUserAntiBanProtected($this->db, (int) $userId)) {
            unset($this->kickoutCache[(int) $roomId . ':' . (int) $userId]);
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

        // Optional client-provided entry_effect (ignored for auth of ride ownership —
        // we always re-load from DB; this only hints to retry broadcast).
        $clientEntryHint = is_array($data['entry_effect'] ?? null) ? $data['entry_effect'] : null;

        // onOpen already registered same room — avoid duplicate DB + double seat payload
        if (isset($this->userConnections[$connId])) {
            $existing = $this->userConnections[$connId];
            $sameRoom = (int) ($existing['room_id'] ?? 0) === $roomId;
            $sameUser = $this->seatUserMatches($existing['user_id'] ?? 0, $userId)
                || $this->seatUserMatches($existing['raw_user_id'] ?? 0, $userId);
            if ($sameRoom && $sameUser) {
                $existingUserInfo = $this->getUserInfo($userId) ?: [
                    'id' => $userId,
                    'username' => $existing['username'] ?? 'Guest',
                    'name' => $existing['name'] ?? 'Guest',
                    'profile_url' => $existing['profile_url'] ?? null,
                ];
                $existingJoinId = (int) ($existingUserInfo['id'] ?? $userId);
                $existingDeny = room_join_country_deny_payload($this->db, $existingJoinId, $roomId);
                if ($existingDeny !== null) {
                    unset($this->userConnections[$connId]);
                    $this->sendError($conn, $existingDeny['message'], $existingDeny);
                    echo "🚫 country_mismatch join_room (existing) user={$userId} room={$roomId}\n";
                    try {
                        $conn->close();
                    } catch (Throwable $e) {
                    }
                    return;
                }
                // Always refresh connection handle + normalized room id
                $this->userConnections[$connId]['room_id'] = $roomId;
                $this->userConnections[$connId]['connection'] = $conn;
                $this->sendRoomJoinedAck($conn, $roomId, $userId);
                $this->clearSeatDisconnectGrace($roomId, $existingJoinId);
                if (isset($this->roomSeats[$roomId])) {
                    $this->sendSeatUpdate($conn, $roomId);
                } else {
                    $this->deferAfterJoin(function () use ($conn, $roomId) {
                        $this->sendFreshSeatUpdate($conn, $roomId, false);
                        $this->sendRoomMusicSessionSnapshot($conn, $roomId);
                        $this->sendRoomYoutubeSessionSnapshot($conn, $roomId);
                    });
                }
                if (isset($this->roomSeats[$roomId])) {
                    $this->sendRoomMusicSessionSnapshot($conn, $roomId);
                    $this->sendRoomYoutubeSessionSnapshot($conn, $roomId);
                }
                // onOpen may have broadcast user:joined before equipped-ride lookup
                // used the wrong id — ensure room:entry_effect once per connection.
                if (empty($this->userConnections[$connId]['entry_fx_sent'])) {
                    $this->broadcastEntryEffectOnly($roomId, $userId, $existingUserInfo, $clientEntryHint);
                    $this->userConnections[$connId]['entry_fx_sent'] = true;
                }
                echo "✅ join_room (existing) user={$userId} room={$roomId}\n";
                return;
            }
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
            return;
        }

        // Get REAL user info (cached)
        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            return;
        }

        $joinUserId = (int) ($userInfo['id'] ?? $userId);
        $deny = room_join_country_deny_payload($this->db, $joinUserId, $roomId);
        if ($deny !== null) {
            $this->sendError($conn, $deny['message'], $deny);
            echo "🚫 country_mismatch join_room user={$userId} room={$roomId}\n";
            return;
        }

        $this->ensureConnectionInRoom($conn, $roomId, $userId, $userInfo);
        $this->sendRoomJoinedAck($conn, $roomId, $joinUserId);
        $this->clearSeatDisconnectGrace($roomId, $joinUserId);

        if (isset($this->roomSeats[$roomId])) {
            $this->sendSeatUpdate($conn, $roomId);
            $this->sendRoomMusicSessionSnapshot($conn, $roomId);
            $this->sendRoomYoutubeSessionSnapshot($conn, $roomId);
        } else {
            $this->deferAfterJoin(function () use ($conn, $roomId) {
                $this->sendFreshSeatUpdate($conn, $roomId, false);
                $this->sendRoomMusicSessionSnapshot($conn, $roomId);
                $this->sendRoomYoutubeSessionSnapshot($conn, $roomId);
            });
        }

        // Announce before the participant write and the home-list socket push.
        $this->broadcastUserJoined($roomId, $userId, $userInfo, $clientEntryHint, $conn);
        $this->deferAfterJoin(function () use ($roomId, $userId) {
            $this->addUserToRoomParticipants($roomId, $userId);
        });
        if (isset($this->userConnections[$connId])) {
            $this->userConnections[$connId]['entry_fx_sent'] = true;
        }
        echo "✅ join_room user={$userId} room={$roomId}\n";
    }

    /**
     * Resolve backpack/effects user id: prefer internal users.id from getUserInfo.
     * Clients often send unique_user_id; backpack.is_equipped is keyed by users.id.
     */
    private function resolveEffectsUserId($userId, array $userInfo = []): int
    {
        $internal = (int) ($userInfo['id'] ?? 0);
        if ($internal > 0) {
            return $internal;
        }
        return (int) $userId;
    }

    /**
     * True when this person already has another live socket in the room.
     * A second announce makes the client append the same participant again.
     */
    private function anotherConnectionAlreadyInRoom(int $roomId, int $userId, ?string $exceptConnId): bool
    {
        if ($roomId <= 0 || $userId <= 0) {
            return false;
        }
        foreach ($this->userConnections as $connId => $info) {
            if ($exceptConnId !== null && (string) $connId === $exceptConnId) {
                continue;
            }
            if ((int) ($info['room_id'] ?? 0) !== $roomId || !empty($info['internal'])) {
                continue;
            }
            if ($this->seatUserMatches($info['user_id'] ?? 0, $userId) || $this->seatUserMatches($info['raw_user_id'] ?? 0, $userId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Broadcast user:joined and, when applicable, room:entry_effect (mall Cars / VIP banner).
     */
    private function broadcastUserJoined($roomId, $userId, array $userInfo, ?array $clientEntryHint = null, ?ConnectionInterface $origin = null): void
    {
        $roomId = (int) $roomId;
        $effectsUserId = $this->resolveEffectsUserId($userId, $userInfo);
        $originId = $origin ? $this->getConnectionId($origin) : null;
        if ($this->anotherConnectionAlreadyInRoom($roomId, $effectsUserId, $originId)) {
            echo "ℹ️ skip duplicate user:joined user={$effectsUserId} room={$roomId}\n";
            return;
        }

        $shownId = (int) ($userInfo['id'] ?? $userId);
        $joinPayload = [
            'room_id' => $roomId,
            'user_id' => $shownId,
            'unique_user_id' => (string) ($userInfo['unique_user_id'] ?? ''),
            'username' => $userInfo['username'] ?? 'Guest',
            'user_name' => $userInfo['name'] ?? ($userInfo['username'] ?? 'Guest'),
            'profile_url' => $userInfo['profile_url'] ?? null,
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => ($userInfo['username'] ?? 'Guest') . ' joined the room',
            'occupant_count' => $this->countUsersInRoom($roomId),
        ];
        if ($this->db instanceof mysqli && function_exists('getRoomModerationPowers')) {
            try {
                $powers = getRoomModerationPowers($this->db, $roomId, $effectsUserId);
                $joinPayload['is_admin'] = !empty($powers['is_admin']) || !empty($powers['is_owner']) ? 1 : 0;
                $joinPayload['is_owner'] = !empty($powers['is_owner']) ? 1 : 0;
            } catch (Throwable $e) {
            }
        }

        $this->broadcastToRoom($roomId, [
            'event' => 'user:joined',
            'data' => $joinPayload,
        ]);

        // Car / VIP entry runs after the loop can flush this join and accept the next socket.
        $this->deferAfterJoin(function () use ($roomId, $shownId, $userInfo, $clientEntryHint) {
            $this->broadcastEntryEffectOnly($roomId, $shownId, $userInfo, $clientEntryHint);
        });
    }

    public function bindLoop($loop): void
    {
        $this->loop = $loop;
    }

    private function deferAfterJoin(callable $fn): void
    {
        if ($this->loop) {
            $slot = count($this->userConnections) % 6;
            $this->loop->addTimer(0.02 + ($slot * 0.03), $fn);
            return;
        }
        $fn();
    }

    /**
     * Emit room:entry_effect only (used when user:joined already went out on onOpen).
     */
    private function broadcastEntryEffectOnly($roomId, $userId, array $userInfo, ?array $clientEntryHint = null): void
    {
        $roomId = (int) $roomId;
        $effectsUserId = $this->resolveEffectsUserId($userId, $userInfo);
        $entry = null;
        $enabled = true;

        if ($this->db instanceof mysqli) {
            try {
                require_once __DIR__ . '/room_effects_helpers.php';
                $settings = function_exists('room_effects_get_settings')
                    ? room_effects_get_settings($this->db, $roomId)
                    : ['room_entry_special_effects_enabled' => true];
                $enabled = !empty($settings['room_entry_special_effects_enabled']);
                if ($enabled && function_exists('room_effects_get_user_entry_effect')) {
                    $entry = room_effects_get_user_entry_effect($this->db, $effectsUserId);
                }
            } catch (Throwable $e) {
                echo "⚠️ entry_effect lookup failed: " . $e->getMessage() . "\n";
            }
        }

        if ((!is_array($entry) || $entry === []) && is_array($clientEntryHint) && $clientEntryHint !== []) {
            if (($clientEntryHint['source'] ?? '') === 'mall' || isset($clientEntryHint['backpack_id'])) {
                $entry = $clientEntryHint;
            }
        }

        if (!$enabled || !is_array($entry) || $entry === []) {
            echo "ℹ️ entry_fx skip user={$effectsUserId} room={$roomId}\n";
            return;
        }

        $this->emitRoomEntryEffect($roomId, (int) ($userInfo['id'] ?? $userId), $userInfo, $entry);
    }

    /**
     * @param array<string,mixed> $entry
     */
    private function emitRoomEntryEffect(int $roomId, int $userId, array $userInfo, array $entry): void
    {
        $fxPayload = [
            'room_id' => $roomId,
            'user_id' => $userId,
            'username' => $userInfo['username'] ?? 'Guest',
            'user_name' => $userInfo['name'] ?? ($userInfo['username'] ?? 'Guest'),
            'profile_url' => $userInfo['profile_url'] ?? null,
            'room_entry_special_effects_enabled' => true,
            'entry_effect' => $entry,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        $sent = $this->broadcastToRoom($roomId, array_merge([
            'event' => 'room:entry_effect',
            'data' => $fxPayload,
        ], $fxPayload));
        echo "🚗 room:entry_effect user={$userId} room={$roomId} source=" . ($entry['source'] ?? '?') . " sent={$sent}\n";
    }

    /**
     * Client-requested entry FX relay (optional). Prefer server DB equip state;
     * fall back to client entry_effect payload when provided.
     */
    private function handleClientRoomEntryEffect(ConnectionInterface $conn, array $data): void
    {
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        $connId = $this->getConnectionId($conn);

        if ($roomId <= 0) {
            $roomId = (int) ($this->userConnections[$connId]['room_id'] ?? 0);
        }
        if ($userId <= 0) {
            $userId = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
        }
        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'room_id and user_id required for room:entry_effect');
            return;
        }

        $userInfo = $this->getUserInfo($userId) ?: [
            'id' => $userId,
            'username' => $this->userConnections[$connId]['username'] ?? 'Guest',
            'name' => $this->userConnections[$connId]['name'] ?? 'Guest',
            'profile_url' => $this->userConnections[$connId]['profile_url'] ?? null,
        ];

        $clientEntry = null;
        if (is_array($data['entry_effect'] ?? null)) {
            $clientEntry = $data['entry_effect'];
        } elseif (is_array($data['data']['entry_effect'] ?? null)) {
            $clientEntry = $data['data']['entry_effect'];
        }

        $this->broadcastEntryEffectOnly($roomId, $userId, $userInfo, $clientEntry);
        $conn->send($this->encodeSeatJson([
            'status' => 'success',
            'event' => 'room:entry_effect_ack',
            'data' => ['room_id' => $roomId, 'user_id' => (int) ($userInfo['id'] ?? $userId)],
        ]));
    }

    /**
     * Relay backpack/vip/svip equipped event to the whole room (including sender).
     * Accepts action or event: backpack:equipped, svip:equipped, vip:equipped (+ underscore variants).
     */
    private function handleBackpackEquipped(ConnectionInterface $conn, array $data, string $action): void
    {
        $connId = $this->getConnectionId($conn);
        $nested = is_array($data['data'] ?? null) ? $data['data'] : [];
        $payload = array_merge($data, $nested);

        $userId = (int) ($payload['user_id'] ?? $payload['userId'] ?? ($this->userConnections[$connId]['user_id'] ?? 0));
        $roomId = (int) ($payload['room_id'] ?? $payload['roomId'] ?? ($this->userConnections[$connId]['room_id'] ?? 0));

        // If user is not in a room in payload/connection, look up their current room and fan out there
        $targetRooms = [];
        if ($roomId > 0) {
            $targetRooms[$roomId] = $roomId;
        } else {
            if ($this->db instanceof mysqli && $userId > 0) {
                require_once __DIR__ . '/svip_equipment_helper.php';
                if (function_exists('svip_equipment_user_room_ids')) {
                    foreach (svip_equipment_user_room_ids($this->db, $userId) as $rId) {
                        $targetRooms[$rId] = $rId;
                    }
                }
            }
        }

        // Canonical event name (preserve colon style if sent with colon or match incoming)
        $eventName = $action;
        if (isset($data['event']) && trim((string) $data['event']) !== '') {
            $eventName = trim((string) $data['event']);
        }

        // Relay payload unchanged (both flat and nested under data so all client parsers match)
        $cleanPayload = $payload;
        unset($cleanPayload['token']); // strip internal token if present

        foreach ($targetRooms as $rId) {
            $roomItem = $cleanPayload;
            $roomItem['room_id'] = $rId;
            $roomItem['user_id'] = $userId;

            $broadcastMsg = array_merge($roomItem, [
                'event' => $eventName,
                'action' => $eventName,
                'data' => $roomItem,
            ]);

            // Broadcast to the whole room, including the sender ($excludeConn = null)
            $this->broadcastToRoom($rId, $broadcastMsg);

            // When play_mall_ride is true, also relay room:entry_effect (payload includes entry_effect)
            if (!empty($roomItem['play_mall_ride'])) {
                $clientEntry = null;
                if (is_array($roomItem['entry_effect'] ?? null)) {
                    $clientEntry = $roomItem['entry_effect'];
                }
                $userInfo = $this->getUserInfo($userId) ?: [
                    'id' => $userId,
                    'username' => $this->userConnections[$connId]['username'] ?? 'User',
                    'name' => $this->userConnections[$connId]['name'] ?? 'User',
                    'profile_url' => $this->userConnections[$connId]['profile_url'] ?? null,
                ];
                $this->broadcastEntryEffectOnly($rId, $userId, $userInfo, $clientEntry);
            }
        }

        // Send ACK back to sender connection
        $conn->send($this->encodeSeatJson([
            'status' => 'success',
            'event' => $eventName . '_ack',
            'action' => $eventName,
            'data' => [
                'user_id' => $userId,
                'room_ids' => array_values($targetRooms),
                'relayed' => true,
            ],
        ]));
        echo "🎒 Relayed {$eventName} for user={$userId} to rooms=" . implode(',', array_keys($targetRooms)) . "\n";
    }

    /**
     * Rich enough for Flutter to update occupant list without get_room_users poll.
     */
    private function buildUserJoinedPayload($roomId, $userId, array $userInfo): array
    {
        $roomId = (int) $roomId;
        $effectsUserId = $this->resolveEffectsUserId($userId, $userInfo);
        $data = [
            'room_id' => $roomId,
            'user_id' => (int) ($userInfo['id'] ?? $userId),
            'unique_user_id' => (string) ($userInfo['unique_user_id'] ?? ''),
            'username' => $userInfo['username'] ?? 'Guest',
            'user_name' => $userInfo['name'] ?? ($userInfo['username'] ?? 'Guest'),
            'profile_url' => $userInfo['profile_url'] ?? null,
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => ($userInfo['username'] ?? 'Guest') . ' joined the room',
            'occupant_count' => $this->countUsersInRoom($roomId),
        ];

        if ($this->db instanceof mysqli) {
            try {
                require_once __DIR__ . '/room_effects_helpers.php';
                if (function_exists('room_effects_build_user_join_data')) {
                    $data = array_merge($data, room_effects_build_user_join_data(
                        $this->db,
                        $roomId,
                        $effectsUserId,
                        $userInfo
                    ));
                    $data['user_id'] = (int) ($userInfo['id'] ?? $userId);
                    $data['occupant_count'] = $this->countUsersInRoom($roomId);
                }
            } catch (Throwable $e) {
                echo "⚠️ room_effects join payload error: " . $e->getMessage() . "\n";
            }
            try {
                require_once __DIR__ . '/room_moderation_helpers.php';
                if (function_exists('getRoomModerationPowers')) {
                    $powers = getRoomModerationPowers($this->db, $roomId, $effectsUserId);
                    $data['is_admin'] = !empty($powers['is_admin']) || !empty($powers['is_owner']) ? 1 : 0;
                    $data['is_owner'] = !empty($powers['is_owner']) ? 1 : 0;
                    $data['powers'] = $powers;
                }
            } catch (Throwable $e) {
                // optional
            }
        }

        return $data;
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

    private function handleGetRoomUsers(ConnectionInterface $conn, $data): void
    {
        $nested = is_array($data['data'] ?? null) ? $data['data'] : [];
        $roomId = (int) ($data['room_id'] ?? ($nested['room_id'] ?? 0));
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

    private function sendRoomUsersSnapshot(ConnectionInterface $conn, $roomId, array $msg = []): void
    {
        $roomId = (int) $roomId;
        $allUsers = $this->liveOccupantRows($roomId);
        $nested = is_array($msg['data'] ?? null) ? $msg['data'] : [];
        $filter = strtolower(trim((string) ($msg['filter'] ?? ($nested['filter'] ?? ''))));
        $audienceOnly = !empty($msg['audience_only']) || !empty($msg['exclude_seated']) || !empty($nested['audience_only']) || $filter === 'audience';
        $seatedOnly = !empty($msg['seated_only']) || !empty($nested['seated_only']) || $filter === 'seated';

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

    private function liveOccupantRows($roomId): array
    {
        $roomId = (int) $roomId;
        $users = [];
        $seen = [];
        if ($roomId <= 0 || !$this->db) {
            return $users;
        }
        static $cache = [];
        $now = time();
        if (isset($cache[$roomId]) && ($now - $cache[$roomId]['t']) < 2) {
            return $cache[$roomId]['rows'];
        }

        $seatedMap = [];
        $userIds = [];
        try {
            $seatStmt = $this->db->prepare("SELECT user_id, seat_number FROM room_seats WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IS NOT NULL");
            if ($seatStmt) {
                $seatStmt->bind_param('i', $roomId);
                $seatStmt->execute();
                $seatRes = $seatStmt->get_result();
                while ($row = $seatRes->fetch_assoc()) {
                    $uid = (int) ($row['user_id'] ?? 0);
                    if ($uid <= 0) {
                        continue;
                    }
                    $userIds[] = $uid;
                    $seatedMap[$uid] = (int) ($row['seat_number'] ?? 1);
                }
                $seatStmt->close();
            }

            $partStmt = $this->db->prepare("SELECT user_id FROM room_participants WHERE room_id = ?");
            if ($partStmt) {
                $partStmt->bind_param('i', $roomId);
                $partStmt->execute();
                $partRes = $partStmt->get_result();
                while ($row = $partRes->fetch_assoc()) {
                    $uid = (int) ($row['user_id'] ?? 0);
                    if ($uid > 0) {
                        $userIds[] = $uid;
                    }
                }
                $partStmt->close();
            }
        } catch (Throwable $e) {
            echo "⚠️ liveOccupantRows room {$roomId}: " . $e->getMessage() . "\n";
            return $users;
        }

        $infoMap = $this->getUserInfoBatch($userIds);
        foreach ($userIds as $uid) {
            $info = $infoMap[$uid] ?? $this->getUserInfo($uid);
            if (!is_array($info)) {
                continue;
            }
            $internal = (int) ($info['id'] ?? 0);
            if ($internal <= 0) {
                $internal = $uid;
            }
            $duplicate = isset($seen[$internal]) || isset($seen[$uid]);
            if (!$duplicate) {
                foreach (array_keys($seen) as $existingId) {
                    if ($this->seatUserMatches($existingId, $uid) || $this->seatUserMatches($uid, $existingId)) {
                        $duplicate = true;
                        break;
                    }
                }
            }
            if ($duplicate) {
                continue;
            }
            $seen[$internal] = true;
            $seen[$uid] = true;
            $seatNumber = $seatedMap[$uid] ?? ($seatedMap[$internal] ?? null);
            $isSeated = $seatNumber !== null;
            $users[] = [
                'user_id' => $internal,
                'id' => $internal,
                'unique_user_id' => (string) ($info['unique_user_id'] ?? ''),
                'username' => (string) ($info['username'] ?? $info['name'] ?? 'User'),
                'name' => (string) ($info['name'] ?? $info['username'] ?? 'User'),
                'profile_url' => $info['profile_url'] ?? null,
                'is_seated' => $isSeated,
                'is_on_mic' => $isSeated,
                'on_seat' => $isSeated ? 1 : 0,
                'seat_number' => $seatNumber,
            ];
        }

        $cache[$roomId] = ['t' => $now, 'rows' => $users];
        if (count($cache) > 300) {
            $cache = array_slice($cache, -150, null, true);
        }
        return $users;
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
    private function encodeSeatJson($payload): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $json = json_encode($payload, $flags);
        return $json === false ? '{}' : $json;
    }

    private function ensureConnectionInRoom(ConnectionInterface $conn, int $roomId, int $userId, ?array $userInfo = null): void
    {
        if ($roomId <= 0 || $userId <= 0) {
            return;
        }
        $connId = $this->getConnectionId($conn);
        $existing = $this->userConnections[$connId] ?? [];
        if ($userInfo === null) {
            $userInfo = $this->getUserInfo($userId) ?: [
                'username' => $existing['username'] ?? 'User',
                'name' => $existing['name'] ?? 'User',
                'profile_url' => $existing['profile_url'] ?? null,
            ];
        }

        $canonicalUid = !empty($userInfo['id']) ? (int) $userInfo['id'] : (!empty($existing['user_id']) ? (int) $existing['user_id'] : $userId);
        $rawUid = $existing['raw_user_id'] ?? $userId;
        $uniqueUid = (string) ($userInfo['unique_user_id'] ?? ($existing['unique_user_id'] ?? ''));

        $this->userConnections[$connId] = [
            'room_id' => $roomId,
            'user_id' => $canonicalUid,
            'raw_user_id' => $rawUid,
            'unique_user_id' => $uniqueUid,
            'username' => $userInfo['username'] ?? ($existing['username'] ?? 'User'),
            'name' => $userInfo['name'] ?? ($existing['name'] ?? 'User'),
            'profile_url' => $userInfo['profile_url'] ?? ($existing['profile_url'] ?? null),
            'country' => $userInfo['country'] ?? ($existing['country'] ?? null),
            'country_code' => $userInfo['country_code'] ?? ($existing['country_code'] ?? null),
            'connection' => $conn,
            'internal' => !empty($existing['internal']),
        ];
    }

    /**
     * Playback-only gift:global from the gifts WS: deliver to occupied same-country rooms
     * (origin and global_gifts_enabled=0 rooms excluded). room_id stays the origin room.
     */
    private function fanOutGlobalGift(array $payload): int
    {
        try {
            if (!($this->db instanceof mysqli)) {
                return 0;
            }
            require_once __DIR__ . '/global_gift_helper.php';
            $playback = global_gift_playback_payload($payload);
            $occupied = [];
            foreach ($this->userConnections as $info) {
                if (empty($info['internal']) && (int) ($info['room_id'] ?? 0) > 0) {
                    $occupied[(int) $info['room_id']] = true;
                }
            }
            $sent = 0;
            $frame = global_gift_frame($playback);
            foreach (global_gift_target_rooms($this->db, $playback, array_keys($occupied)) as $targetRoomId) {
                $sent += (int) $this->broadcastToRoom($targetRoomId, $frame);
            }
            return $sent;
        } catch (\Throwable $e) {
            error_log('Seat WS global gift fan-out failed: ' . $e->getMessage());
            return 0;
        }
    }

    private function broadcastToRoom($roomId, $message, $excludeConn = null)
    {
        $roomId = (int) $roomId;
        $messageJson = $this->encodeSeatJson($message);
        $eventName = $message['event'] ?? 'unknown';
        $broadcastCount = 0;

        foreach ($this->userConnections as $connId => $userInfo) {
            if (!empty($userInfo['internal'])) {
                continue;
            }
            // Always compare as int — string/int mismatch was dropping chat to peers
            if ((int) ($userInfo['room_id'] ?? 0) !== $roomId || !isset($userInfo['connection'])) {
                continue;
            }
            if ($excludeConn !== null && $userInfo['connection'] === $excludeConn) {
                continue;
            }
            try {
                $userInfo['connection']->send($messageJson);
                $broadcastCount++;
            } catch (Exception $e) {
                unset($this->userConnections[$connId]);
            }
        }

        if ($broadcastCount === 0) {
            echo "⚠️ No users to broadcast {$eventName} to in room {$roomId}\n";
        }
        return $broadcastCount;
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
        $this->hydrateRoomSeatsFromDatabase($roomId);

        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            return;
        }
        $profileUrl = $this->absoluteAssetUrl($userInfo['profile_url']);

        $fromSeat = isset($result['from_seat']) ? (int) $result['from_seat'] : 0;
        $toSeat = (int) ($result['to_seat'] ?? $result['seat_number'] ?? $seatNumber);
        $isSwitch = $fromSeat > 0 && $fromSeat !== $toSeat;

        if ($isSwitch) {
            $this->applySeatSwitchInMemory($roomId, $userId, $userInfo, $fromSeat, $toSeat);
            $this->sendSuccess($conn, 'Seat switched successfully', [
                'room_id' => $roomId,
                'user_id' => $userId,
                'from_seat' => $fromSeat,
                'to_seat' => $toSeat,
            ]);

            $snapshot = $this->buildSeatsSnapshot($roomId);
            $this->broadcastSeatSwitch($roomId, $userId, $userInfo, $fromSeat, $toSeat, $snapshot);
        } else {
            $internalId = (int) ($userInfo['id'] ?? $userId);
            $uniqueId = (string) ($userInfo['unique_user_id'] ?? '');
            $username = $userInfo['username'] ?? ($userInfo['name'] ?? 'User');
            $name = $userInfo['name'] ?? ($userInfo['username'] ?? 'User');
            $vipLevel = (int) ($userInfo['vip_level'] ?? 0);
            $userInfoObj = [
                'user_id' => $internalId,
                'unique_user_id' => $uniqueId,
                'username' => $username,
                'name' => $name,
                'user_name' => $name,
                'profile_url' => $profileUrl,
                'vip_level' => $vipLevel,
            ];

            if (isset($this->roomSeats[$roomId][$toSeat])) {
                $this->roomSeats[$roomId][$toSeat]['is_occupied'] = true;
                $this->roomSeats[$roomId][$toSeat]['user_id'] = $internalId;
                $this->roomSeats[$roomId][$toSeat]['unique_user_id'] = $uniqueId;
                $this->roomSeats[$roomId][$toSeat]['username'] = $username;
                $this->roomSeats[$roomId][$toSeat]['name'] = $name;
                $this->roomSeats[$roomId][$toSeat]['user_name'] = $name;
                $this->roomSeats[$roomId][$toSeat]['profile_url'] = $profileUrl;
                $this->roomSeats[$roomId][$toSeat]['vip_level'] = $vipLevel;
                $this->roomSeats[$roomId][$toSeat]['user_info'] = $userInfoObj;
                $this->roomSeats[$roomId][$toSeat]['user'] = $userInfoObj;
            }

            $this->sendSuccess($conn, !empty($result['already']) ? 'Already on this seat' : 'Seat occupied successfully', [
                'seat_number' => $toSeat,
                'user_id' => $userId,
                'unique_user_id' => $uniqueId,
                'username' => $username,
                'profile_url' => $profileUrl,
                'user_info' => $userInfoObj,
                'user' => $userInfoObj,
            ]);

            if (empty($result['already'])) {
                // One chair only. A following seats:update carries mic_count, and
                // the phone treats that as "Mic count changed" and leaves the
                // new person off the seat while the chat line still says they joined.
                $this->broadcastToRoom($roomId, [
                    'event' => 'seat:occupied',
                    'data' => [
                        'room_id' => $roomId,
                        'seat_number' => $toSeat,
                        'user_id' => $userId,
                        'unique_user_id' => $uniqueId,
                        'username' => $username,
                        'user_name' => $name,
                        'profile_url' => $profileUrl,
                        'user_info' => $userInfoObj,
                        'user' => $userInfoObj,
                        'seat_data' => $this->roomSeats[$roomId][$toSeat] ?? null,
                    ],
                ]);
                $this->broadcastCpPairOnSeat($roomId, $userId);
            }
        }

        $this->syncVacatedOtherRooms($userId, $roomId);
    }

    /**
     * Broadcast when a fresh seat occupation completes an active Couple pair
     * at any level (including stored level 0). Repeated occupy requests are
     * filtered by handleOccupySeat()'s `already` guard, and switches/mute events
     * never call this method. A genuine vacate re-arms the pair immediately;
     * the client controls its own animation cooldown.
     */
    private function broadcastCpPairOnSeat(int $roomId, int $justJoinedUserRef): void
    {
        if ($roomId <= 0 || $justJoinedUserRef <= 0 || !$this->db instanceof mysqli) {
            return;
        }

        try {
            $secondInfo = $this->getUserInfo($justJoinedUserRef);
            $secondUserId = (int) ($secondInfo['id'] ?? 0);
            if ($secondUserId <= 0 || $this->findSeatedUserByInternalId($roomId, $secondUserId) === null) {
                return;
            }

            $stmt = $this->db->prepare("
                SELECT r.user_a_id, r.user_b_id, r.current_level,
                       ua.username AS user_a_username, ua.name AS user_a_name,
                       ua.profile_url AS user_a_profile_url,
                       ub.username AS user_b_username, ub.name AS user_b_name,
                       ub.profile_url AS user_b_profile_url
                FROM cp_relationships r
                INNER JOIN cp_categories c ON c.id = r.category_id
                INNER JOIN users ua ON ua.id = r.user_a_id
                INNER JOIN users ub ON ub.id = r.user_b_id
                WHERE r.status = 'active'
                  AND c.slug = 'couple'
                  AND c.is_active = 1
                  AND (r.user_a_id = ? OR r.user_b_id = ?)
                ORDER BY r.current_level DESC, r.updated_at DESC
            ");
            if (!$stmt) {
                return;
            }

            $stmt->bind_param('ii', $secondUserId, $secondUserId);
            $stmt->execute();
            $relationships = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            foreach ($relationships as $relationship) {
                $userAId = (int) ($relationship['user_a_id'] ?? 0);
                $userBId = (int) ($relationship['user_b_id'] ?? 0);
                $firstUserId = $secondUserId === $userAId ? $userBId : $userAId;
                if ($firstUserId <= 0 || $firstUserId === $secondUserId) {
                    continue;
                }

                // The first partner must already occupy another seat in this room.
                if ($this->findSeatedUserByInternalId($roomId, $firstUserId) === null) {
                    continue;
                }

                $pairKey = $this->cpPairKey($firstUserId, $secondUserId);
                if (isset($this->cpActivePairs[$roomId][$pairKey])) {
                    return;
                }

                // Keep active for the whole co-seated interval, across switches.
                $this->cpActivePairs[$roomId][$pairKey] = [
                    'user_a_id' => min($firstUserId, $secondUserId),
                    'user_b_id' => max($firstUserId, $secondUserId),
                ];

                $firstIsA = $firstUserId === $userAId;
                $firstUsername = (string) ($firstIsA
                    ? ($relationship['user_a_username'] ?? $relationship['user_a_name'] ?? 'User')
                    : ($relationship['user_b_username'] ?? $relationship['user_b_name'] ?? 'User'));
                $firstProfileUrl = $this->cpProfileUrl($firstIsA
                    ? ($relationship['user_a_profile_url'] ?? null)
                    : ($relationship['user_b_profile_url'] ?? null));

                $secondIsA = $secondUserId === $userAId;
                $secondUsername = (string) ($secondIsA
                    ? ($relationship['user_a_username'] ?? $relationship['user_a_name'] ?? 'User')
                    : ($relationship['user_b_username'] ?? $relationship['user_b_name'] ?? 'User'));
                $secondProfileUrl = $this->cpProfileUrl($secondIsA
                    ? ($relationship['user_a_profile_url'] ?? null)
                    : ($relationship['user_b_profile_url'] ?? null));

                $cpLevel = (int) ($relationship['current_level'] ?? 0);
                $eventId = $roomId . ':' . $pairKey;
                $payload = [
                    'room_id' => $roomId,
                    'cp_level' => $cpLevel,
                    'event_id' => $eventId,
                    'first_partner' => [
                        'user_id' => $firstUserId,
                        'username' => $firstUsername,
                        'profile_url' => $firstProfileUrl,
                    ],
                    'second_partner' => [
                        'user_id' => $secondUserId,
                        'username' => $secondUsername,
                        'profile_url' => $secondProfileUrl,
                    ],
                    // Flat aliases are included for older client builds.
                    'first_user_id' => $firstUserId,
                    'second_user_id' => $secondUserId,
                    'first_username' => $firstUsername,
                    'second_username' => $secondUsername,
                    'first_profile_url' => $firstProfileUrl,
                    'second_profile_url' => $secondProfileUrl,
                ];

                // No exclusion: every connected room member, including the joiner.
                $sent = $this->broadcastToRoom($roomId, [
                    'event' => 'cp:pair_on_seat',
                    'data' => $payload,
                ]);
                // Preserve the top-patti event for older level-6+ clients.
                if ($cpLevel >= 6) {
                    $this->broadcastToRoom($roomId, [
                        'event' => 'cp6:pair_on_mic',
                        'data' => $payload,
                    ]);
                }
                echo "CP pair-on-seat room={$roomId} first={$firstUserId} second={$secondUserId} level={$cpLevel} recipients={$sent}\n";
                return;
            }
        } catch (Throwable $e) {
            // A CP lookup must never interrupt the successful seat operation.
            echo 'CP pair-on-seat lookup failed: ' . $e->getMessage() . "\n";
        }
    }

    private function cpProfileUrl(?string $path): ?string
    {
        if ($path !== null) {
            $path = trim($path);
            if (str_starts_with($path, '//')) {
                $path = 'https:' . $path;
            }
        }
        $url = $this->absoluteAssetUrl($path);
        return $url === null ? null : preg_replace('/^http:\/\//i', 'https://', $url);
    }

    private function cpPairKey(int $userAId, int $userBId): string
    {
        return min($userAId, $userBId) . ':' . max($userAId, $userBId);
    }

    /**
     * Drop active markers as soon as either partner is no longer seated.
     */
    private function reconcileCpPairStateForRoom(int $roomId): void
    {
        if (empty($this->cpActivePairs[$roomId])) {
            return;
        }
        foreach ($this->cpActivePairs[$roomId] as $pairKey => $pair) {
            $userAId = (int) ($pair['user_a_id'] ?? 0);
            $userBId = (int) ($pair['user_b_id'] ?? 0);
            if (
                $userAId <= 0
                || $userBId <= 0
                || $this->findSeatedUserByInternalId($roomId, $userAId) === null
                || $this->findSeatedUserByInternalId($roomId, $userBId) === null
            ) {
                unset($this->cpActivePairs[$roomId][$pairKey]);
            }
        }
        if (empty($this->cpActivePairs[$roomId])) {
            unset($this->cpActivePairs[$roomId]);
        }
    }

    /** @return array<string, mixed>|null */
    private function findSeatedUserByInternalId(int $roomId, int $internalUserId): ?array
    {
        foreach ($this->roomSeats[$roomId] ?? [] as $seat) {
            if (empty($seat['is_occupied']) || empty($seat['user_id'])) {
                continue;
            }
            $seatUser = $this->getUserInfo((int) $seat['user_id']);
            if ((int) ($seatUser['id'] ?? 0) === $internalUserId) {
                return $seat;
            }
        }
        return null;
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

    private function handleStickerSend(ConnectionInterface $conn, $data)
    {
        $payload = is_array($data) ? $data : [];
        if (isset($payload['data']) && is_array($payload['data'])) {
            $payload = array_merge($payload, $payload['data']);
        }

        $connId = $this->getConnectionId($conn);
        $roomId = (int) ($payload['room_id'] ?? 0);
        if ($roomId <= 0) {
            $roomId = (int) ($this->userConnections[$connId]['room_id'] ?? 0);
        }
        $userId = (int) ($payload['user_id'] ?? 0);
        if ($userId <= 0) {
            $userId = (int) ($this->userConnections[$connId]['user_id'] ?? ($this->userConnections[$connId]['raw_user_id'] ?? 0));
        }
        if ($roomId <= 0 || $userId <= 0) {
            echo "❌ sticker:send missing room_id or user_id\n";
            return;
        }

        $userInfo = $this->getUserInfo($userId) ?: [];
        $shownId = (int) ($userInfo['id'] ?? $userId);
        $uniqueUserId = (string) ($userInfo['unique_user_id'] ?? ($this->userConnections[$connId]['unique_user_id'] ?? ''));
        if ($uniqueUserId === '') {
            $uniqueUserId = (string) $userId;
        }

        $seatNumber = (int) ($payload['seat_number'] ?? 0);
        if (isset($this->roomSeats[$roomId]) && is_array($this->roomSeats[$roomId])) {
            foreach ($this->roomSeats[$roomId] as $sn => $seat) {
                if (empty($seat['is_occupied']) || !$this->seatUserMatches($seat['user_id'] ?? null, $userId)) {
                    continue;
                }
                $seatNumber = (int) $sn;
                if ($uniqueUserId === '' && !empty($seat['unique_user_id'])) {
                    $uniqueUserId = (string) $seat['unique_user_id'];
                }
                break;
            }
        }

        $eventData = [
            'room_id' => $roomId,
            'user_id' => $userId,
            'id' => $shownId,
            'unique_user_id' => $uniqueUserId,
            'seat_number' => $seatNumber > 0 ? $seatNumber : null,
            'sticker_id' => (int) ($payload['sticker_id'] ?? 0),
            'category_id' => (int) ($payload['category_id'] ?? 0),
            'sticker_name' => (string) ($payload['sticker_name'] ?? $payload['name'] ?? ''),
            'file_url' => (string) ($payload['file_url'] ?? $payload['sticker_url'] ?? $payload['url'] ?? $payload['image'] ?? ''),
            'ts' => $payload['ts'] ?? (int) round(microtime(true) * 1000),
        ];

        // Clients switch on action/type and read sticker fields at the top level.
        // event-only nested data was delivered, then ignored, so only the sender's local UI showed it.
        $broadcastMessage = array_merge($eventData, [
            'event' => 'sticker:sent',
            'action' => 'sticker:sent',
            'type' => 'sticker:sent',
            'data' => $eventData,
        ]);

        $sent = $this->broadcastToRoom($roomId, $broadcastMessage);
        echo "🏷️ Sticker broadcast room={$roomId} user={$userId} sticker={$eventData['sticker_id']} recipients={$sent}\n";
    }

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

        $kickout_info = $this->checkRoomKickout($userId, $roomId);
        if ($kickout_info) {
            echo "⚠ mic status while kicked user={$userId} room={$roomId} — still broadcasting\n";
        }

        $userInfo = $this->getUserInfo($userId);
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

        // Seat-level admin mute blocks self-unmute (user mic:on).
        if ($isMuted === 0 && $seatNumber > 0 && isset($this->roomSeats[$roomId][$seatNumber])) {
            if (room_seat_row_is_seat_muted($this->roomSeats[$roomId][$seatNumber])) {
                $this->sendError($conn, 'This seat is muted by room admin', [
                    'code' => 'seat_muted',
                    'room_id' => $roomId,
                    'seat_number' => $seatNumber,
                    'is_seat_muted' => 1,
                    'seat_muted' => true,
                ]);
                return;
            }
        }

        if ($seatNumber > 0 && isset($this->roomSeats[$roomId][$seatNumber])) {
            $this->roomSeats[$roomId][$seatNumber]['is_muted'] = $isMuted;
        }

        $uniqueUserId = (string) ($userInfo['unique_user_id'] ?? ($this->roomSeats[$roomId][$seatNumber]['unique_user_id'] ?? ''));
        if ($uniqueUserId === '' && $userId > 0) {
            $uniqueUserId = (string) $userId;
        }
        $profileUrl = !empty($userInfo['profile_url']) ? $this->absoluteAssetUrl($userInfo['profile_url']) : null;

        $vipLevel = (int) ($userInfo['vip_level'] ?? ($this->roomSeats[$roomId][$seatNumber]['vip_level'] ?? 0));
        $userInfoObj = [
            'id' => (int) ($userInfo['id'] ?? $userId),
            'user_id' => $userId,
            'unique_user_id' => $uniqueUserId,
            'username' => $userInfo['username'] ?? null,
            'name' => $userInfo['name'] ?? null,
            'user_name' => $userInfo['name'] ?? null,
            'nickname' => $userInfo['name'] ?? null,
            'profile_url' => $profileUrl,
            'profile_pic' => $profileUrl,
            'avatar' => $profileUrl,
            'gender' => (int) ($userInfo['gender'] ?? 0),
            'vip_level' => $vipLevel,
        ];

        $payload = [
            'room_id' => $roomId,
            'user_id' => $userId,
            'unique_user_id' => $uniqueUserId,
            'seat_number' => $seatNumber > 0 ? $seatNumber : null,
            'is_muted' => $isMuted,
            'muted' => $isMuted === 1,
            'username' => $userInfo['username'] ?? null,
            'user_name' => $userInfo['name'] ?? null,
            'profile_url' => $profileUrl,
            'user_info' => $userInfoObj,
            'user' => $userInfoObj,
        ];

        $roomMsg = array_merge($payload, [
            'event' => $action,
            'action' => $action,
            'type' => $action,
            'data' => $payload,
        ]);
        $this->broadcastToRoom($roomId, $roomMsg, $conn);

        $statusMsg = array_merge($payload, [
            'event' => 'mic_status',
            'action' => 'mic_status',
            'type' => 'mic_status',
            'data' => array_merge($payload, ['action' => $action, 'event' => $action]),
        ]);
        $this->broadcastToRoom($roomId, $statusMsg);

        echo "🎤 mic broadcast room={$roomId} user={$userId} seat={$seatNumber} muted={$isMuted} action={$action}\n";

        $this->sendSuccess($conn, 'Mic status updated', [
            'room_id' => $roomId,
            'user_id' => $userId,
            'unique_user_id' => $uniqueUserId,
            'seat_number' => $seatNumber > 0 ? $seatNumber : null,
            'is_muted' => $isMuted,
            'action' => $action,
            'event' => $action,
        ]);
    }

    /**
     * Admin/owner seat-level mute — persists per seat, room-wide broadcast for red mute icon.
     * Separate from user mic:on / mic:off.
     */
    private function handleSeatMute(ConnectionInterface $conn, $data, $action): void
    {
        $data = $this->flattenSeatPayload(is_array($data) ? $data : []);
        $roomId = (int) ($data['room_id'] ?? 0);
        $seatNumber = (int) ($data['seat_number'] ?? 0);
        $userId = (int) ($data['user_id'] ?? $data['admin_user_id'] ?? $data['actor_user_id'] ?? 0);

        if ($userId <= 0) {
            $connId = $this->getConnectionId($conn);
            if (isset($this->userConnections[$connId])) {
                $userId = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
            }
        }

        if ($roomId <= 0 || $seatNumber <= 0) {
            $this->sendError($conn, 'Missing room_id or seat_number', ['code' => 'invalid_request']);
            return;
        }

        $max = $this->getRoomMicMax($roomId);
        if ($seatNumber < 1 || $seatNumber > $max) {
            $this->sendError($conn, 'Invalid seat_number', ['code' => 'invalid_seat']);
            return;
        }

        if ($userId <= 0) {
            $this->sendError($conn, 'Missing user_id', ['code' => 'invalid_request']);
            return;
        }

        $this->checkDatabaseConnection();
        if (!$this->db) {
            $this->sendError($conn, 'Database unavailable');
            return;
        }

        $isSeatMuted = room_seat_mute_parse_flag((string) $action, $data);
        $actorInternal = $this->resolveSeatUserRef($userId);
        $result = room_seat_set_muted($this->db, $roomId, $seatNumber, $actorInternal, $isSeatMuted);
        if (empty($result['ok'])) {
            $this->sendError($conn, $result['message'] ?? 'Failed to update seat mute', [
                'code' => 'seat_mute_denied',
            ]);
            return;
        }

        if (!isset($this->roomSeats[$roomId])) {
            $this->ensureRoomSeatsSkeleton($roomId);
        }
        if (!isset($this->roomSeats[$roomId][$seatNumber])) {
            $this->roomSeats[$roomId][$seatNumber] = [
                'seat_number' => $seatNumber,
                'is_occupied' => false,
                'user_id' => null,
                'username' => null,
                'name' => null,
                'profile_url' => null,
                'occupied_at' => null,
                'receiving_value' => 0,
                'is_reserved' => false,
                'is_seat_muted' => $isSeatMuted,
                'seat_muted' => $isSeatMuted === 1,
            ];
        } else {
            $this->roomSeats[$roomId][$seatNumber]['is_seat_muted'] = $isSeatMuted;
            $this->roomSeats[$roomId][$seatNumber]['seat_muted'] = $isSeatMuted === 1;
        }

        // Keep occupant in force-muted local state when seat is admin-muted.
        if ($isSeatMuted === 1 && !empty($this->roomSeats[$roomId][$seatNumber]['is_occupied'])) {
            $this->roomSeats[$roomId][$seatNumber]['is_muted'] = 1;
        }

        $this->markRoomSeatsMutated($roomId);

        $canonicalAction = $isSeatMuted === 1 ? 'seat_mute:on' : 'seat_mute:off';
        $payload = [
            'room_id' => $roomId,
            'seat_number' => $seatNumber,
            'is_seat_muted' => $isSeatMuted,
            'seat_muted' => $isSeatMuted === 1,
            'user_id' => $userId,
            'actor_user_id' => $userId,
        ];
        $occupantUserId = $result['data']['occupant_user_id'] ?? null;
        if ($occupantUserId) {
            $payload['occupant_user_id'] = (int) $occupantUserId;
        }

        $roomMsg = array_merge($payload, [
            'event' => $canonicalAction,
            'action' => $canonicalAction,
            'type' => $canonicalAction,
            'data' => $payload,
        ]);
        $this->broadcastToRoom($roomId, $roomMsg);

        // Optional aliases some clients also listen for.
        $aliases = $isSeatMuted === 1
            ? ['seat_mute_on', 'seat:mute']
            : ['seat_mute_off', 'seat:unmute'];
        foreach ($aliases as $alias) {
            $this->broadcastToRoom($roomId, array_merge($payload, [
                'event' => $alias,
                'action' => $alias,
                'type' => $alias,
                'data' => $payload,
            ]));
        }

        $this->sendSuccess($conn, $isSeatMuted === 1 ? 'Seat muted' : 'Seat unmuted', $payload);
        echo "🔇 seat mute room={$roomId} seat={$seatNumber} muted={$isSeatMuted} by={$userId}\n";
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
        $userId = (int) ($result['user_id'] ?? $userId);
        unset($this->seatUserIdCandidatesCache[$userId]);

        $this->markRoomSeatsMutated((int) $roomId);
        $this->hydrateRoomSeatsFromDatabase($roomId);

        $userInfo = $this->getUserInfo($userId);
        $userRow = $result['user'] ?? [];
        if (!$userInfo) {
            $userInfo = [
                'id' => $userId,
                'unique_user_id' => (string) ($userRow['unique_user_id'] ?? ''),
                'username' => $userRow['username'] ?? '',
                'name' => $userRow['name'] ?? '',
                'profile_url' => $userRow['profile_url'] ?? null,
            ];
        } else {
            if (!empty($userRow['unique_user_id'])) $userInfo['unique_user_id'] = (string) $userRow['unique_user_id'];
            if (!empty($userRow['username'])) $userInfo['username'] = $userRow['username'];
            if (!empty($userRow['name'])) $userInfo['name'] = $userRow['name'];
            if (!empty($userRow['profile_url'])) $userInfo['profile_url'] = $userRow['profile_url'];
        }
        if (!empty($userInfo['profile_url'])) {
            $userInfo['profile_url'] = $this->absoluteAssetUrl($userInfo['profile_url']);
        }

        $this->applySeatSwitchInMemory($roomId, $userId, $userInfo, $fromSeat, $toSeat);

        $this->sendSuccess($conn, 'Seat switched successfully', [
            'room_id' => $roomId,
            'user_id' => $userId,
            'from_seat' => $fromSeat,
            'to_seat' => $toSeat,
        ]);

        $snapshot = $this->buildSeatsSnapshot($roomId);
        $this->broadcastSeatSwitch($roomId, $userId, $userInfo, $fromSeat, $toSeat, $snapshot);
    }

    private function applySeatSwitchInMemory($roomId, $userId, array $userInfo, $fromSeat, $toSeat): void
    {
        if (!isset($this->roomSeats[$roomId])) {
            return;
        }

        $prevMuted = 0;
        if (isset($this->roomSeats[$roomId][$fromSeat])) {
            $prevMuted = (int) ($this->roomSeats[$roomId][$fromSeat]['is_muted'] ?? 0);
            $this->roomSeats[$roomId][$fromSeat]['is_occupied'] = false;
            $this->roomSeats[$roomId][$fromSeat]['user_id'] = null;
            $this->roomSeats[$roomId][$fromSeat]['unique_user_id'] = null;
            $this->roomSeats[$roomId][$fromSeat]['username'] = null;
            $this->roomSeats[$roomId][$fromSeat]['name'] = null;
            $this->roomSeats[$roomId][$fromSeat]['user_name'] = null;
            $this->roomSeats[$roomId][$fromSeat]['profile_url'] = null;
            $this->roomSeats[$roomId][$fromSeat]['user_info'] = null;
            $this->roomSeats[$roomId][$fromSeat]['user'] = null;
            $this->roomSeats[$roomId][$fromSeat]['occupied_at'] = null;
            $this->roomSeats[$roomId][$fromSeat]['receiving_value'] = 0;
            $this->roomSeats[$roomId][$fromSeat]['vip_level'] = 0;
            $this->roomSeats[$roomId][$fromSeat]['is_muted'] = 0;
        }

        if (!isset($this->roomSeats[$roomId][$toSeat])) {
            return;
        }

        $internalId = (int) ($userInfo['id'] ?? $userId);
        $uniqueId = (string) ($userInfo['unique_user_id'] ?? '');
        $username = $userInfo['username'] ?? ($userInfo['name'] ?? 'User');
        $name = $userInfo['name'] ?? ($userInfo['username'] ?? 'User');
        $profileUrl = !empty($userInfo['profile_url']) ? $this->absoluteAssetUrl($userInfo['profile_url']) : null;
        $vipLevel = (int) ($userInfo['vip_level'] ?? 0);

        $isSeatMuted = !empty($this->roomSeats[$roomId][$toSeat]['is_seat_muted']) ? 1 : 0;
        $finalMuted = $isSeatMuted === 1 ? 1 : $prevMuted;

        $userInfoObj = [
            'id' => $internalId,
            'user_id' => $internalId,
            'unique_user_id' => $uniqueId,
            'username' => $username,
            'name' => $name,
            'user_name' => $name,
            'profile_url' => $profileUrl,
            'profile_pic' => $profileUrl,
            'avatar' => $profileUrl,
            'vip_level' => $vipLevel,
        ];

        $this->roomSeats[$roomId][$toSeat]['is_occupied'] = true;
        $this->roomSeats[$roomId][$toSeat]['user_id'] = $internalId;
        $this->roomSeats[$roomId][$toSeat]['unique_user_id'] = $uniqueId;
        $this->roomSeats[$roomId][$toSeat]['username'] = $username;
        $this->roomSeats[$roomId][$toSeat]['name'] = $name;
        $this->roomSeats[$roomId][$toSeat]['user_name'] = $name;
        $this->roomSeats[$roomId][$toSeat]['profile_url'] = $profileUrl;
        $this->roomSeats[$roomId][$toSeat]['vip_level'] = $vipLevel;
        $this->roomSeats[$roomId][$toSeat]['user_info'] = $userInfoObj;
        $this->roomSeats[$roomId][$toSeat]['user'] = $userInfoObj;
        $this->roomSeats[$roomId][$toSeat]['occupied_at'] = date('Y-m-d H:i:s');
        $this->roomSeats[$roomId][$toSeat]['receiving_value'] = (float) ($this->roomSeats[$roomId][$toSeat]['receiving_value'] ?? 0);
        $this->roomSeats[$roomId][$toSeat]['is_reserved'] = false;
        $this->roomSeats[$roomId][$toSeat]['is_seat_muted'] = $isSeatMuted;
        $this->roomSeats[$roomId][$toSeat]['seat_muted'] = ($isSeatMuted === 1);
        $this->roomSeats[$roomId][$toSeat]['is_muted'] = $finalMuted;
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
        }
        $inMemSeat = $this->clearUserSeatInMemory($roomId, $userId);
        if ($seatNumber <= 0 && $inMemSeat !== null) {
            $seatNumber = (int) $inMemSeat;
        }

        unset($this->seatUserIdCandidatesCache[$userId]);
        $this->markRoomSeatsMutated((int) $roomId);
        $this->hydrateRoomSeatsFromDatabase($roomId);

        $this->sendSuccess($conn, 'Left room successfully', [
            'room_id' => $roomId,
            'user_id' => $userId,
            'seat_vacated' => ($seatNumber > 0),
            'seat_number' => $seatNumber,
        ]);

        $this->removeUserFromRoomParticipants($roomId, $userId);
        $connId = $this->getConnectionId($conn);
        if (isset($this->userConnections[$connId])) {
            unset($this->userConnections[$connId]);
        }
        $cacheKey = $roomId . ':' . $userId;
        unset($this->roomParticipantsCache[$cacheKey]);

        if (!$this->userHasActiveConnection($roomId, $userId)) {
            $this->endMusicSessionIfController($roomId, $userId, 'controller_left');
            $this->endYoutubeSessionIfOwner($roomId, $userId, 'owner_left');
        }

        if ($seatNumber > 0) {
            $vacatePayload = [
                'room_id' => $roomId,
                'seat_number' => $seatNumber,
                'user_id' => $userId,
                'reason' => 'left_room',
            ];
            foreach (['seat:vacated', 'seat_vacated', 'vacate_seat', 'leave_seat'] as $alias) {
                $this->broadcastToRoom($roomId, [
                    'event' => $alias,
                    'action' => $alias,
                    'data' => $vacatePayload,
                ]);
            }
            $this->broadcastRoomSeatsUpdate($roomId);
        }

        $leftPayload = [
            'room_id' => $roomId,
            'user_id' => $userId,
            'reason' => 'left_room',
            'seat_vacated' => ($seatNumber > 0),
            'seat_number' => $seatNumber,
            'occupant_count' => max(0, $this->countUsersInRoom($roomId)),
        ];
        $this->broadcastToRoom($roomId, [
            'event' => 'user:left',
            'action' => 'user:left',
            'data' => $leftPayload,
        ]);
        $this->broadcastToRoom($roomId, [
            'event' => 'user_left',
            'action' => 'user_left',
            'data' => $leftPayload,
        ]);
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
            $this->reconcileCpPairStateForRoom($otherRoom);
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

        require_once __DIR__ . '/anti_ban_helper.php';
        $rejection = antiBanSocketRejection($this->db, $event, $payload);
        if ($rejection !== null) {
            $conn->send(json_encode($rejection));
            return;
        }

        if ($event === 'gift:global') {
            $n = $this->fanOutGlobalGift($payload);
            $conn->send(json_encode(['status' => 'success', 'event' => 'push_ack', 'data' => ['event' => $event, 'sockets' => $n]]));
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
                $kickEventMsg = json_encode([
                    'event' => 'user:kicked',
                    'status' => 'error',
                    'action' => 'force_logout',
                    'code' => 'session_replaced',
                    'user_id' => $targetUid,
                    'message' => $payload['message'] ?? 'Someone has logged in with another device',
                    'data' => [
                        'user_id' => $targetUid,
                        'reason' => 'session_replaced',
                        'message' => 'Someone has logged in with another device',
                    ],
                ], JSON_UNESCAPED_UNICODE);
                $kicked = 0;
                foreach ($this->clients as $client) {
                    $cId = $this->getConnectionId($client);
                    $connMeta = $this->userConnections[$cId] ?? null;
                    if (!$connMeta) {
                        continue;
                    }
                    $cUser = (int) ($connMeta['user_id'] ?? 0);
                    $cRawUser = (int) ($connMeta['raw_user_id'] ?? 0);
                    if ($cUser !== $targetUid && $cRawUser !== $targetUid) {
                        continue;
                    }
                    $keepDev = trim((string) ($payload['keep_device_id'] ?? ''));
                    $connDev = trim((string) ($connMeta['device_id'] ?? ''));
                    $db = ($this->db instanceof mysqli) ? $this->db : null;
                    if (function_exists('session_ws_is_current_device') && session_ws_is_current_device($db, $connDev, $keepDev)) {
                        continue;
                    }
                    $cRoomId = (int) ($connMeta['room_id'] ?? 0);
                    if ($cRoomId > 0) {
                        $fromSeat = $this->clearUserSeatInMemory($cRoomId, $targetUid);
                        $this->removeUserFromRoomParticipants($cRoomId, $targetUid);
                        if ($fromSeat !== null) {
                            $this->broadcastToRoom($cRoomId, [
                                'event' => 'seat:vacated',
                                'data' => [
                                    'room_id' => $cRoomId,
                                    'seat_number' => $fromSeat,
                                    'user_id' => $targetUid,
                                    'reason' => 'session_replaced',
                                ],
                            ]);
                        }
                        $this->broadcastToRoom($cRoomId, [
                            'event' => 'user:kicked',
                            'data' => [
                                'room_id' => $cRoomId,
                                'user_id' => $targetUid,
                                'action' => 'force_logout',
                                'code' => 'session_replaced',
                                'reason' => 'session_replaced',
                                'message' => 'Someone has logged in with another device',
                            ],
                        ]);
                        $this->broadcastToRoom($cRoomId, [
                            'event' => 'user:left',
                            'data' => [
                                'room_id' => $cRoomId,
                                'user_id' => $targetUid,
                                'reason' => 'session_replaced',
                            ],
                        ]);
                    }
                    try {
                        $client->send($kickEventMsg);
                        $client->send($logoutMsg);
                        $client->close();
                        $kicked++;
                    } catch (\Throwable $e) {}
                    unset($this->userConnections[$cId]);
                }
                echo "🚪 Force logout user={$targetUid} kicked={$kicked} seat connections\n";
                $conn->send(json_encode([
                    'status' => 'success',
                    'event' => 'push_ack',
                    'data' => ['kicked_connections' => $kicked, 'user_id' => $targetUid],
                ]));
                return;
            }
        }

        $isGlobalFlying = in_array($event, [
            'global_flying_message',
            'global_message',
            'flying_screen_message',
            'global_message_sent',
            'flying_message'
        ], true);

        if ($isGlobalFlying) {
            require_once __DIR__ . '/room_country_helper.php';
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
            $count = $this->broadcastToCountry($flyingMsg, (string) ($targetCountry ?: $targetCountryCode));
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event, 'target_country' => $targetCountry, 'recipients' => $count],
            ]));
            return;
        }

        $roomId = (int) ($payload['room_id'] ?? $data['room_id'] ?? 0);
        $targetUserId = (int) ($payload['user_id'] ?? 0);

        if ($roomId <= 0) {
            $this->sendError($conn, 'room_id is required');
            return;
        }

        if ($event === 'gift_sent') {
            $event = 'gift:sent';
        }
        if ($event === 'lucky_gift_result') {
            $event = 'lucky_gift:result';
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
            $seatsPayload = $this->buildSeatsSnapshot($roomId);
            $this->broadcastToRoom($roomId, [
                'event' => 'seats:update',
                'data' => $seatsPayload,
            ]);
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'seats:update') {
            if (!isset($this->roomSeats[$roomId])) {
                $this->initializeRoomSeats($roomId);
            }
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $snapshot = $this->buildSeatsSnapshot($roomId);
            // Snapshot last so a partial/empty push cannot wipe occupied seats.
            $payload = array_merge($payload, $snapshot);
            $this->broadcastToRoom($roomId, [
                'event' => 'seats:update',
                'data' => $payload,
            ]);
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

        if ($event === 'seat:switched') {
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $snapshot = $this->buildSeatsSnapshot($roomId);
            $fromSeat = (int) ($payload['from_seat'] ?? 0);
            $toSeat = (int) ($payload['to_seat'] ?? $payload['seat_number'] ?? 0);
            $pushUserId = (int) ($payload['user_id'] ?? $targetUserId ?? 0);

            $userInfo = $this->getUserInfo($pushUserId) ?: [];
            $mergedUserInfo = array_merge($userInfo, $payload);

            $this->broadcastSeatSwitch($roomId, $pushUserId, $mergedUserInfo, $fromSeat, $toSeat, $snapshot);

            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'seat:vacated') {
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $snapshot = $this->buildSeatsSnapshot($roomId);
            $this->broadcastToRoom($roomId, [
                'event' => $event,
                'data' => array_merge($payload, ['seats' => $snapshot['seats'] ?? []]),
            ]);
            $this->broadcastRoomSeatsUpdate($roomId);
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'push_ack',
                'data' => ['broadcasted' => true, 'event' => $event],
            ]));
            return;
        }

        if ($event === 'user:kicked' && $targetUserId > 0) {
            $fromSeat = $this->clearUserSeatInMemory($roomId, $targetUserId);
            if ($fromSeat !== null) {
                $payload['from_seat'] = $fromSeat;
                $this->broadcastToRoom($roomId, [
                    'event' => 'seat:vacated',
                    'data' => [
                        'room_id' => $roomId,
                        'seat_number' => $fromSeat,
                        'user_id' => $targetUserId,
                        'reason' => 'kicked',
                    ],
                ]);
            }

            $this->broadcastToRoom($roomId, [
                'event' => 'user:kicked',
                'data' => $payload,
            ]);

            $this->broadcastToRoom($roomId, [
                'event' => 'user:left',
                'data' => [
                    'room_id' => $roomId,
                    'user_id' => $targetUserId,
                    'reason' => 'kicked',
                ],
            ]);

            $this->disconnectUserFromRoom($roomId, $targetUserId, $payload);
        } elseif ($event === 'user:left' || $event === 'user_left') {
            $leftUserId = (int) ($payload['user_id'] ?? $targetUserId ?? 0);
            if ($leftUserId > 0) {
                $clearedSeat = $this->clearUserSeatInMemory($roomId, $leftUserId);
                unset($this->seatUserIdCandidatesCache[$leftUserId]);
                $cacheKey = $roomId . ':' . $leftUserId;
                unset($this->roomParticipantsCache[$cacheKey]);
                $this->removeUserFromRoomParticipants($roomId, $leftUserId);
                $this->markRoomSeatsMutated((int) $roomId);
                $this->hydrateRoomSeatsFromDatabase($roomId);

                $seatNum = $clearedSeat !== null ? (int) $clearedSeat : (int) ($payload['seat_number'] ?? 0);
                if ($seatNum > 0 || !empty($payload['seat_vacated'])) {
                    if ($seatNum > 0) {
                        $vacateMsg = [
                            'room_id' => $roomId,
                            'seat_number' => $seatNum,
                            'user_id' => $leftUserId,
                            'reason' => $payload['reason'] ?? 'left_room',
                        ];
                        foreach (['seat:vacated', 'seat_vacated', 'vacate_seat', 'leave_seat'] as $alias) {
                            $this->broadcastToRoom($roomId, ['event' => $alias, 'action' => $alias, 'data' => $vacateMsg]);
                        }
                    }
                    $this->broadcastRoomSeatsUpdate($roomId);
                }
            }
            $this->broadcastToRoom($roomId, [
                'event' => 'user:left',
                'action' => 'user:left',
                'data' => $payload,
            ]);
            $this->broadcastToRoom($roomId, [
                'event' => 'user_left',
                'action' => 'user_left',
                'data' => $payload,
            ]);
        } else {
            if ($event === 'message' && function_exists('room_chat_broadcast_payload')) {
                $this->broadcastToRoom($roomId, room_chat_broadcast_payload($payload));
            } elseif ($event === 'room:entry_effect' || $event === 'room_entry_effect') {
                // Flat + nested so clients can read entry_effect at top-level or under data.
                $this->broadcastToRoom($roomId, array_merge([
                    'event' => 'room:entry_effect',
                    'data' => $payload,
                ], $payload));
            } elseif (in_array($event, ['backpack:equipped', 'backpack_equipped', 'svip:equipped', 'svip_equipped', 'vip:equipped', 'vip_equipped'], true)) {
                $this->broadcastToRoom($roomId, array_merge($payload, [
                    'event' => $event,
                    'action' => $event,
                    'data' => $payload,
                ]));
            } else {
                $this->broadcastToRoom($roomId, [
                    'event' => $event,
                    'data' => $payload,
                ]);
            }
        }

        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'push_ack',
            'data' => ['broadcasted' => true, 'event' => $event],
        ]));
    }

    /**
     * Batch internal push — one handshake, many broadcasts.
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

            require_once __DIR__ . '/anti_ban_helper.php';
            $rejection = antiBanSocketRejection($this->db, $event, $payload);
            if ($rejection !== null) {
                $conn->send(json_encode($rejection));
                return;
            }

            $roomId = (int) ($ev['room_id'] ?? $payload['room_id'] ?? $defaultRoomId);
            if ($event === 'gift:global') {
                $this->fanOutGlobalGift($payload);
                $count++;
                continue;
            }
            if ($roomId <= 0) {
                continue;
            }
            $eventName = $event;
            if ($eventName === 'gift_sent') {
                $eventName = 'gift:sent';
            }
            if ($eventName === 'lucky_gift_result') {
                $eventName = 'lucky_gift:result';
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
            if ($event === 'seats:update') {
                if (!isset($this->roomSeats[$roomId])) {
                    $this->initializeRoomSeats($roomId);
                }
                $this->hydrateRoomSeatsFromDatabase($roomId);
                $snapshot = $this->buildSeatsSnapshot($roomId);
                $this->broadcastToRoom($roomId, [
                    'event' => 'seats:update',
                    'data' => array_merge($payload, $snapshot),
                ]);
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

    public function broadcastToCountry(array $message, string $targetCountry): int
    {
        require_once __DIR__ . '/room_country_helper.php';
        $scopeCountry = trim($targetCountry);
        $messageJson = $this->encodeSeatJson($message);
        $count = 0;

        foreach ($this->userConnections as $connId => $userInfo) {
            if (!empty($userInfo['internal']) || !isset($userInfo['connection'])) {
                continue;
            }

            if ($scopeCountry !== '') {
                $userCountry = $userInfo['country'] ?? null;
                $userId = (int) ($userInfo['user_id'] ?? 0);
                if (($userCountry === null || $userCountry === '') && $userId > 0) {
                    $u = $this->getUserInfo($userId);
                    $userCountry = $u['country'] ?? null;
                    if ($userCountry) {
                        $this->userConnections[$connId]['country'] = $userCountry;
                        if (empty($this->userConnections[$connId]['country_code'])) {
                            $this->userConnections[$connId]['country_code'] = room_country_iso_upper($userCountry);
                        }
                    }
                }
                if (!empty($userCountry) && !room_same_country($userCountry, $scopeCountry)) {
                    continue;
                }
            }

            try {
                $userInfo['connection']->send($messageJson);
                $count++;
            } catch (Exception $e) {
                echo "❌ Error broadcasting global flying to {$connId}: " . $e->getMessage() . "\n";
                unset($this->userConnections[$connId]);
            }
        }

        return $count;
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

        if (stripos($message, 'lucky bag') !== false) {
            $message = str_ireplace('lucky bag', 'gift bag', $message);
        }

        require_once __DIR__ . '/room_country_helper.php';
        $country = trim((string) ($data['country'] ?? ($data['sender_country'] ?? ($this->userConnections[$connId]['country'] ?? ''))));
        $countryCode = trim((string) ($data['country_code'] ?? ''));

        if ($country === '' && $countryCode === '' && $userId > 0) {
            $u = $this->getUserInfo($userId);
            $country = $u['country'] ?? '';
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
        if (($senderName === '' || $profileUrl === '') && $userId > 0) {
            $u = $this->getUserInfo($userId);
            if ($u) {
                if ($senderName === '') {
                    $senderName = $u['name'] ?: $u['username'];
                }
                if ($username === '') {
                    $username = $u['username'] ?: $u['name'];
                }
                if ($profileUrl === '') {
                    require_once __DIR__ . '/broadcast_message_helper.php';
                    $profileUrl = broadcast_message_format_profile_url($u['profile_url'] ?? '');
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

        // Broadcast to all online users in the same country on seat socket
        $this->broadcastToCountry($flyingMessage, $country !== '' ? $country : $countryCode);

        // Also push to rooms (28084) and gifts (28085) so users on those sockets get it
        require_once __DIR__ . '/websocket_push_helper.php';
        $extra = ['country' => $country, 'country_code' => $countryCode];
        ws_push_event(ws_port('rooms'), $event, $broadcastPayload, $extra, 1500000);
        ws_push_event(ws_port('gifts'), $event, $broadcastPayload, $extra, 1500000);

        // ACK sender
        $conn->send(json_encode([
            'status' => 'success',
            'event' => 'global_flying_message_sent',
            'action' => 'send_global_message',
            'data' => $broadcastPayload,
        ]));
    }

    private function buildSeatsSnapshot($roomId)
    {
        $occupiedCount = 0;
        $availableCount = 0;
        require_once __DIR__ . '/svip_equipment_helper.php';
        foreach ($this->roomSeats[$roomId] as &$seat) {
            if (!empty($seat['is_occupied'])) {
                $occupiedCount++;
                $info = $this->getUserInfo((int)$seat['user_id']);
                if ($this->db instanceof mysqli && (int)($info['id'] ?? 0) > 0) {
                    $seat['svip'] = svip_equipment_payload($this->db, (int)$info['id']);
                    $seat['svip_level'] = $seat['svip']['svip_level'];
                }
            } else {
                $availableCount++;
            }
        }
        unset($seat);

        return [
            'room_id' => (int) $roomId,
            'mic_count' => $this->getRoomMicMax($roomId),
            'total_seats' => $this->getRoomMicMax($roomId),
            'occupied_seats' => $occupiedCount,
            'available_seats' => $availableCount,
            'seats' => array_values($this->roomSeats[$roomId]),
        ];
    }

    private function getRoomMicMax($roomId, int $override = 0): int
    {
        if ($override > 0) {
            return max(1, min(30, $override));
        }
        if (isset($this->roomMicMaxCache[$roomId])) {
            return (int) $this->roomMicMaxCache[$roomId];
        }
        $max = 10;
        $this->checkDatabaseConnection();
        if ($this->db) {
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
        $max = max(1, min(30, $max > 0 ? $max : 10));
        $this->roomMicMaxCache[$roomId] = $max;
        return $max;
    }

    private function reinitRoomSeatsForMicCount($roomId, int $micCount): void
    {
        $micCount = max(1, min(30, $micCount));
        $this->roomMicMaxCache[$roomId] = $micCount;
        $this->roomSeats[$roomId] = [];
        for ($i = 1; $i <= $micCount; $i++) {
            $this->roomSeats[$roomId][$i] = [
                'seat_number' => $i,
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
                'is_seat_muted' => 0,
                'seat_muted' => false,
                'is_muted' => 0,
                'user_info' => null,
                'user' => null,
                'vip_level' => 0,
            ];
        }
        $this->hydrateRoomSeatsFromDatabase($roomId);
    }

    private function broadcastSeatSwitch($roomId, $userId, array $userInfo, $fromSeat, $toSeat, array $seatsPayload)
    {
        $roomId = (int) $roomId;
        $userId = (int) $userId;
        $fromSeat = (int) $fromSeat;
        $toSeat = (int) $toSeat;

        if (empty($userInfo['unique_user_id']) && $userId > 0) {
            $dbUser = $this->getUserInfo($userId);
            if (!empty($dbUser['unique_user_id'])) {
                $userInfo['unique_user_id'] = $dbUser['unique_user_id'];
            }
        }

        $uniqueUserId = (string) ($userInfo['unique_user_id'] ?? '');
        if ($uniqueUserId === '' && $userId > 0) {
            $uniqueUserId = (string) $userId;
        }
        $username = (string) ($userInfo['username'] ?? $userInfo['name'] ?? 'User');
        $userName = (string) ($userInfo['name'] ?? $userInfo['username'] ?? 'User');
        $profileUrl = $userInfo['profile_url'] ?? null;
        if (!empty($profileUrl)) {
            $profileUrl = $this->absoluteAssetUrl($profileUrl);
        }

        $vipLevel = (int) ($userInfo['vip_level'] ?? 0);
        $userInfoObj = [
            'id' => (int) ($userInfo['id'] ?? $userId),
            'user_id' => $userId,
            'unique_user_id' => $uniqueUserId,
            'username' => $username,
            'name' => $userName,
            'nickname' => $userName,
            'user_name' => $userName,
            'profile_url' => $profileUrl,
            'profile_pic' => $profileUrl,
            'avatar' => $profileUrl,
            'gender' => (int) ($userInfo['gender'] ?? 0),
            'vip_level' => $vipLevel,
        ];

        if (isset($seatsPayload['data']) && is_array($seatsPayload['data'])) {
            $seatsData = $seatsPayload['data'];
        } elseif (isset($seatsPayload['seats']) && is_array($seatsPayload['seats'])) {
            $seatsData = $seatsPayload;
        } else {
            $seatsData = $this->buildSeatsSnapshot($roomId);
        }
        $seatsList = $seatsData['seats'] ?? array_values($this->roomSeats[$roomId] ?? []);

        $seatData = $this->roomSeats[$roomId][$toSeat] ?? null;
        if (is_array($seatData)) {
            $seatData['user_info'] = $userInfoObj;
            $seatData['user'] = $userInfoObj;
            $seatData['profile_url'] = $profileUrl;
            $seatData['avatar'] = $profileUrl;
            $seatData['unique_user_id'] = $uniqueUserId;
            $seatData['username'] = $username;
            $seatData['name'] = $userName;
            $seatData['user_name'] = $userName;
            $seatData['vip_level'] = $vipLevel;
            $seatData['is_occupied'] = true;
            $this->roomSeats[$roomId][$toSeat] = $seatData;
        }

        foreach ($seatsList as $i => $seatRow) {
            if (!is_array($seatRow)) {
                continue;
            }
            $num = (int) ($seatRow['seat_number'] ?? 0);
            if ($num === $toSeat && is_array($seatData)) {
                $seatsList[$i] = array_merge($seatRow, $seatData);
            } elseif ($num === $fromSeat) {
                $seatsList[$i]['is_occupied'] = false;
                $seatsList[$i]['user_id'] = null;
                $seatsList[$i]['unique_user_id'] = null;
                $seatsList[$i]['username'] = null;
                $seatsList[$i]['name'] = null;
                $seatsList[$i]['user_name'] = null;
                $seatsList[$i]['profile_url'] = null;
                $seatsList[$i]['avatar'] = null;
                $seatsList[$i]['user_info'] = null;
                $seatsList[$i]['user'] = null;
            }
        }

        $switchData = [
            'room_id' => $roomId,
            'user_id' => $userId,
            'unique_user_id' => $uniqueUserId,
            'username' => $username,
            'user_name' => $userName,
            'profile_url' => $profileUrl,
            'avatar' => $profileUrl,
            'user_info' => $userInfoObj,
            'user' => $userInfoObj,
            'from_seat' => $fromSeat,
            'to_seat' => $toSeat,
            'seat_number' => $toSeat,
            'reason' => 'switch',
            'seat_data' => $seatData,
            'seats' => $seatsList,
        ];

        foreach (['seat:switched', 'seat_switched'] as $ev) {
            $this->broadcastSeatEvent($roomId, $ev, $switchData);
        }

        // seat:vacated on a move was clearing the person's avatar while the
        // voice stream stayed up. The seats list above already empties the old chair.

        $occupyData = [
            'room_id' => $roomId,
            'seat_number' => $toSeat,
            'user_id' => $userId,
            'unique_user_id' => $uniqueUserId,
            'username' => $username,
            'user_name' => $userName,
            'profile_url' => $profileUrl,
            'avatar' => $profileUrl,
            'user_info' => $userInfoObj,
            'user' => $userInfoObj,
            'seat_data' => $seatData,
            'from_seat' => $fromSeat,
            'reason' => 'switch',
        ];
        foreach (['seat:occupied', 'seat_occupied'] as $ev) {
            $this->broadcastSeatEvent($roomId, $ev, $occupyData);
        }
        echo "🪑 seat switch broadcast room={$roomId} user={$userId} {$fromSeat}->{$toSeat}\n";
    }

    private function broadcastSeatEvent(int $roomId, string $event, array $payload): void
    {
        $this->broadcastToRoom($roomId, array_merge($payload, [
            'event' => $event,
            'action' => $event,
            'type' => $event,
            'data' => $payload,
        ]));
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
                $seat['username'] = null;
                $seat['name'] = null;
                $seat['profile_url'] = null;
                $seat['occupied_at'] = null;
                $seat['receiving_value'] = 0;
                $this->reconcileCpPairStateForRoom((int) $roomId);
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
                && (int) ($userInfo['user_id'] ?? 0) === (int) $userId
                && !empty($userInfo['connection'])
            ) {
                try {
                    $userInfo['connection']->send(json_encode([
                        'event' => 'user:kicked',
                        'status' => 'error',
                        'message' => $payload['message'] ?? 'You were removed from this room',
                        'data' => $payload,
                    ]));
                } catch (Exception $e) {
                    // ignore
                }
                unset($this->userConnections[$connId]);
            }
        }
    }

    // ==================== EXISTING METHODS (Keep as is) ====================

    private function handleVacateSeat(ConnectionInterface $conn, $data)
    {
        require_once __DIR__ . '/room_seat_switch_helper.php';

        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);

        if ($roomId <= 0 || $userId <= 0) {
            $this->sendError($conn, 'Invalid room_id or user_id');
            return;
        }

        $this->checkDatabaseConnection();
        if (!$this->db) {
            $this->sendError($conn, 'Database unavailable');
            return;
        }

        $reqStart = room_seat_request_started();
        $vacateResult = room_seat_vacate_user($this->db, $roomId, $userId, $reqStart);

        if (!empty($vacateResult['busy'])) {
            $this->sendError($conn, 'Seat action in progress, try again');
            return;
        }

        if (empty($vacateResult['ok']) && !room_seat_find_user_seat_row($this->db, $roomId, $userId)) {
            $this->sendSuccess($conn, 'Seat vacated successfully', [
                'room_id' => $roomId,
                'user_id' => $userId,
                'already_vacated' => true,
            ]);
            $this->hydrateRoomSeatsFromDatabase($roomId);
            $this->sendSeatUpdate($conn, $roomId);
            return;
        }

        if (empty($vacateResult['ok'])) {
            $this->sendError($conn, $vacateResult['message'] ?? 'You are not seated in this room');
            return;
        }

        $vacatedSeat = (int) ($vacateResult['seat_number'] ?? 0);
        unset($this->seatUserIdCandidatesCache[$userId]);
        $this->markRoomSeatsMutated((int) $roomId);
        $this->hydrateRoomSeatsFromDatabase($roomId);

        $this->sendSuccess($conn, 'Seat vacated successfully', [
            'room_id' => $roomId,
            'seat_number' => $vacatedSeat,
            'user_id' => $userId,
        ]);

        if ($vacatedSeat > 0) {
            $vacatedEvent = [
                'event' => 'seat:vacated',
                'data' => [
                    'room_id' => $roomId,
                    'seat_number' => $vacatedSeat,
                    'user_id' => $userId,
                    'reason' => 'user_left',
                ],
            ];
            $conn->send(json_encode($vacatedEvent));
            $this->broadcastToRoom($roomId, $vacatedEvent, $conn);
            $this->broadcastRoomSeatsUpdate($roomId);
        }

        $this->sendSeatUpdate($conn, $roomId);
        echo "🔄 User $userId vacated seat $vacatedSeat in room $roomId (db-first)\n";
    }

    private function handleGetSeats(ConnectionInterface $conn, $data)
    {
        $roomId = $data['room_id'];
        // Poll-friendly: throttle DB hydrate (avoid blocking occupy/switch on same worker).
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

    /**
     * Mid-session account/device ban: send shared ban JSON then close.
     * @return bool true if rejected (caller should return)
     */
    private function rejectIfBanned(ConnectionInterface $conn, int $userId, string $deviceId = ''): bool
    {
        if (!($this->db instanceof mysqli)) {
            return false;
        }
        if (!function_exists('ban_enforce_check')) {
            return false;
        }
        $cacheKey = $userId . '|' . $deviceId;
        if ($userId > 0 && isset($this->banAllowUntil[$cacheKey]) && $this->banAllowUntil[$cacheKey] > time()) {
            return false;
        }
        $payload = ban_enforce_check(
            $this->db,
            $userId,
            $deviceId !== '' ? $deviceId : null
        );
        if ($payload === null) {
            $this->banAllowUntil[$cacheKey] = time() + 45;
            if (count($this->banAllowUntil) > 4000) {
                $this->banAllowUntil = [];
            }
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
        echo "🚫 Banned user/device rejected user={$userId} type=" . ($payload['ban_type'] ?? '') . "\n";
        return true;
    }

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

    private function resolveSeatUserRef($ref): int
    {
        $ref = (int) $ref;
        if ($ref <= 0 || !$this->db) {
            return $ref;
        }
        if (!function_exists('unique_id_resolve_user_id')) {
            require_once __DIR__ . '/unique_id_history_helpers.php';
        }
        if (function_exists('unique_id_resolve_user_id')) {
            $resolved = unique_id_resolve_user_id($this->db, $ref);
            if ($resolved > 0) {
                return $resolved;
            }
        }
        return $ref;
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

    private function broadcastMusicSession(int $roomId, array $payload, $excludeConn = null): void
    {
        $this->broadcastToRoom((int) $roomId, $payload, $excludeConn);
    }

    private function sendRoomMusicSessionSnapshot(ConnectionInterface $conn, int $roomId): void
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0) {
            return;
        }
        $session = $this->getMusicSession($roomId);
        $payload = room_music_session_snapshot($roomId, $session, $session !== null, '', 'music_session');
        // Prefer nested music_session key for late-join clients.
        $state = room_music_session_client_state($session, $session !== null);
        $payload['music_session'] = $state;
        if (isset($payload['data']) && is_array($payload['data'])) {
            $payload['data']['music_session'] = $state;
        }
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
        $wasBot = ($session['delivery'] ?? '') === 'livekit_bot' || !empty($session['bot_active']);
        unset($this->musicSessions[$roomId]);
        if ($wasBot) {
            livekit_music_bot_stop($roomId);
        }
        // Keep the uploaded file. Clients retry the same audio_url after a drop.
        $payload = room_music_session_snapshot($roomId, null, false, $reason, 'music_session:stop');
        if ($wasBot) {
            $payload = $this->annotateMusicPayload($payload, [
                'delivery' => 'livekit_bot',
                'playback_mode' => 'livekit_bot',
                'bot_active' => false,
                'bot_identity' => '',
            ]);
        }
        $this->broadcastMusicSession($roomId, $payload);
        echo "🎵 Music session ended room {$roomId} reason={$reason}\n";
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function annotateMusicPayload(array $payload, array $fields): array
    {
        foreach ($fields as $key => $value) {
            $payload[$key] = $value;
            if (isset($payload['data']) && is_array($payload['data'])) {
                $payload['data'][$key] = $value;
            }
        }
        return $payload;
    }

    public function tickMusicBots(): void
    {
        if ($this->musicSessions === []) {
            return;
        }
        foreach ($this->musicSessions as $roomId => $session) {
            if (($session['delivery'] ?? '') !== 'livekit_bot' || empty($session['bot_active']) || empty($session['is_playing'])) {
                continue;
            }
            $status = livekit_music_bot_status((int) $roomId);
            if (empty($status['ok']) && empty($status['publishing']) && !empty($status['error'])) {
                $session['bot_fail_streak'] = (int) ($session['bot_fail_streak'] ?? 0) + 1;
                if ($session['bot_fail_streak'] < 2) {
                    $this->musicSessions[$roomId] = $session;
                    continue;
                }
                $session = livekit_music_bot_apply_result($session, $status);
                $session['updated_at'] = date('Y-m-d H:i:s');
                $this->musicSessions[$roomId] = $session;
                $this->broadcastMusicSession((int) $roomId, room_music_session_snapshot((int) $roomId, $session, true, '', 'music_session:update'));
                continue;
            }
            $session['bot_fail_streak'] = 0;
            if (!empty($status['ended'])) {
                $duration = (int) ($session['duration_ms'] ?? $status['duration_ms'] ?? 0);
                $session['is_playing'] = false;
                $session['position_ms'] = $duration > 0 ? $duration : (int) ($status['position_ms'] ?? 0);
                $session['updated_at'] = date('Y-m-d H:i:s');
                $this->musicSessions[$roomId] = $session;
                $this->broadcastMusicSession((int) $roomId, room_music_session_snapshot((int) $roomId, $session, true, '', 'music_session:update'));
                continue;
            }
            if (empty($status['publishing'])) {
                $session = livekit_music_bot_apply_result($session, $status);
                $session['updated_at'] = date('Y-m-d H:i:s');
                $this->musicSessions[$roomId] = $session;
                $this->broadcastMusicSession((int) $roomId, room_music_session_snapshot((int) $roomId, $session, true, '', 'music_session:update'));
                continue;
            }
            $session['position_ms'] = (int) ($status['position_ms'] ?? $session['position_ms'] ?? 0);
            $session['updated_at'] = date('Y-m-d H:i:s');
            $session['is_playing'] = true;
            $lastPush = (int) ($session['last_position_push'] ?? 0);
            $nowTs = time();
            if ($nowTs - $lastPush >= 5) {
                $session['last_position_push'] = $nowTs;
                $this->musicSessions[$roomId] = $session;
                $this->broadcastMusicSession((int) $roomId, room_music_session_snapshot((int) $roomId, $session, true, '', 'music_session:update'));
            } else {
                $this->musicSessions[$roomId] = $session;
            }
        }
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
        $connId = $this->getConnectionId($conn);
        $connectedInRoom = isset($this->userConnections[$connId])
            && (int) ($this->userConnections[$connId]['room_id'] ?? 0) === $roomId
            && $this->seatUserMatches($this->userConnections[$connId]['user_id'] ?? null, $userId);
        $allowed = $connectedInRoom
            || ($internalUserId > 0 && room_music_session_can_start($this->db, $roomId, $internalUserId));
        if (!$allowed) {
            $this->sendError($conn, 'Only a user currently in the room can start room music', [
                'code' => 'music_not_allowed',
            ]);
            return;
        }

        $audioUrl = trim((string) ($data['audio_url'] ?? $data['url'] ?? $data['media_url'] ?? ''));
        if ($audioUrl === '' || !preg_match('#^https://#i', $audioUrl)) {
            $this->sendError($conn, 'audio_url (https) is required', ['code' => 'music_audio_url_required']);
            return;
        }
        $audioUrl = room_music_session_public_url($audioUrl);

        $title = isset($data['title']) ? trim((string) $data['title']) : '';
        $durationMs = null;
        if (isset($data['duration_ms']) && is_numeric($data['duration_ms'])) {
            $durationMs = (int) $data['duration_ms'];
        }
        $isPlaying = array_key_exists('is_playing', $data)
            ? filter_var($data['is_playing'], FILTER_VALIDATE_BOOLEAN)
            : true;
        $positionMs = array_key_exists('position_ms', $data) ? $data['position_ms'] : 0;
        $volume = array_key_exists('volume', $data) ? $data['volume'] : null;

        $existing = $this->getMusicSession($roomId);
        $replaced = $existing !== null
            && !$this->musicSessionIsController($roomId, $existing['controller_user_id'] ?? 0, $userId);
        if ($existing !== null && !empty($existing['audio_url']) && (string) $existing['audio_url'] !== $audioUrl) {
            room_music_session_delete_audio_file((string) $existing['audio_url']);
        }

        $session = room_music_session_new(
            $roomId,
            $userId,
            $title !== '' ? $title : null,
            $durationMs,
            $audioUrl,
            $isPlaying,
            $positionMs,
            $volume
        );
        // A start replaces the track already in the room. Same audio_url restarts.
        // force_restart true must not be ignored.
        $forceRestart = !array_key_exists('force_restart', $data)
            || filter_var($data['force_restart'], FILTER_VALIDATE_BOOLEAN);
        $existingBot = $existing !== null
            && (($existing['delivery'] ?? '') === 'livekit_bot' || !empty($existing['bot_active']));
        if (livekit_music_bot_wants($data) || $existingBot) {
            $session['force_restart'] = $forceRestart;
            $session = livekit_music_bot_start($session);
        }
        $session['updated_at'] = date('Y-m-d H:i:s');
        $this->musicSessions[$roomId] = $session;

        $payload = room_music_session_snapshot($roomId, $session, true, '', 'music_session:start');
        if (!empty($session['bot_active'])) {
            $payload = $this->annotateMusicPayload($payload, [
                'delivery' => 'livekit_bot',
                'playback_mode' => 'livekit_bot',
                'bot_active' => true,
                'bot_identity' => (string) ($session['bot_identity'] ?? livekit_music_bot_identity($roomId)),
            ]);
        }
        if ($replaced) {
            $payload['replaced_previous'] = true;
            $payload['data']['replaced_previous'] = true;
        }

        // Broadcast SAME payload to ALL users in the room (including DJ).
        $this->broadcastMusicSession($roomId, $payload);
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
        // Keep audio_url if client resends it; never drop stored URL.
        $previousAudioUrl = (string) ($session['audio_url'] ?? '');
        if (array_key_exists('audio_url', $data)) {
            $nextUrl = trim((string) $data['audio_url']);
            if ($nextUrl !== '') {
                $session['audio_url'] = room_music_session_public_url($nextUrl);
            }
        }
        $session['updated_at'] = date('Y-m-d H:i:s');

        $wasBot = ($session['delivery'] ?? '') === 'livekit_bot' && !empty($session['bot_active']);
        if ($wasBot) {
            $nextAudioUrl = (string) ($session['audio_url'] ?? '');
            $urlChanged = $nextAudioUrl !== '' && $nextAudioUrl !== $previousAudioUrl;
            // Volume and pause echoes often include the current position_ms.
            // That is not a scrub. A scrub sets seek/scrub, or sends only a new position.
            $explicitSeek = false;
            foreach (['seek', 'scrub', 'force_seek'] as $seekKey) {
                if (array_key_exists($seekKey, $data) && filter_var($data[$seekKey], FILTER_VALIDATE_BOOLEAN)) {
                    $explicitSeek = true;
                    break;
                }
            }
            $hasPos = array_key_exists('position_ms', $data) && is_numeric($data['position_ms']);
            $hasVolume = array_key_exists('volume', $data);
            $hasPlay = array_key_exists('is_playing', $data);
            $delta = $hasPos ? abs((int) $data['position_ms'] - (int) ($session['position_ms'] ?? 0)) : 0;
            // A 1s position tick is about 1s off the bot clock. Ignore that.
            // Volume and pause echoes are not a scrub. A real jump still seeks.
            $clientSeek = $hasPos && (
                $explicitSeek
                || $delta > 2500
                || (!$hasVolume && !$hasPlay && $delta > 1500)
            );
            $session = livekit_music_bot_control($session, $urlChanged, $clientSeek);
        } elseif (livekit_music_bot_wants($data)) {
            $session = livekit_music_bot_start($session);
        }
        $this->musicSessions[$roomId] = $session;
        $payload = room_music_session_snapshot($roomId, $session, true, '', 'music_session:update');
        // Broadcast to all other users (DJ can be skipped).
        $this->broadcastMusicSession($roomId, $payload, $conn);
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

        $wasBot = ($session['delivery'] ?? '') === 'livekit_bot' || !empty($session['bot_active']);
        unset($this->musicSessions[$roomId]);
        if ($wasBot) {
            livekit_music_bot_stop($roomId);
        }

        $payload = room_music_session_snapshot($roomId, null, false, 'stopped', 'music_session:stop');
        if ($wasBot) {
            $payload = $this->annotateMusicPayload($payload, [
                'delivery' => 'livekit_bot',
                'playback_mode' => 'livekit_bot',
                'bot_active' => false,
                'bot_identity' => '',
            ]);
        }
        $this->broadcastMusicSession($roomId, $payload);
        echo "🎵 Music session stopped room {$roomId} by user {$userId}\n";
    }

    private function getYoutubeSession(int $roomId): ?array
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0 || !isset($this->youtubeSessions[$roomId])) {
            return null;
        }
        return $this->youtubeSessions[$roomId];
    }

    private function youtubeSessionIsOwner(int $roomId, $ownerRef, int $userRef): bool
    {
        return $this->seatUserMatches($ownerRef, $userRef);
    }

    private function broadcastYoutubeSession(int $roomId, array $payload, $excludeConn = null): void
    {
        $this->broadcastToRoom((int) $roomId, $payload, $excludeConn);
    }

    private function sendRoomYoutubeSessionSnapshot(ConnectionInterface $conn, int $roomId): void
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0) {
            return;
        }
        $session = $this->getYoutubeSession($roomId);
        $state = room_youtube_session_client_state($session, $session !== null);
        $payload = [
            'action' => 'youtube_session',
            'event' => 'youtube_session',
            'room_id' => $roomId,
            'youtube_session' => $state,
            'data' => [
                'room_id' => $roomId,
                'youtube_session' => $state,
            ],
        ];
        // Flat fields when active so clients that read top-level video_id still work.
        if (!empty($state['active'])) {
            $payload = array_merge($payload, $state);
            $payload['data'] = array_merge($payload['data'], $state);
        } else {
            $payload['active'] = false;
            $payload['data']['active'] = false;
        }
        $conn->send($this->encodeSeatJson($payload));
    }

    private function endYoutubeSessionIfOwner(int $roomId, int $userRef, string $reason): void
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0 || $userRef <= 0) {
            return;
        }
        $session = $this->getYoutubeSession($roomId);
        if ($session === null) {
            return;
        }
        if (!$this->youtubeSessionIsOwner($roomId, $session['owner_user_id'] ?? 0, $userRef)) {
            return;
        }
        unset($this->youtubeSessions[$roomId]);
        $payload = room_youtube_session_snapshot($roomId, null, false, 'youtube_mode');
        $this->broadcastYoutubeSession($roomId, $payload);
        echo "▶️ YouTube session ended room {$roomId} reason={$reason}\n";
    }

    /**
     * START (active=true) or STOP (active=false) via action youtube_mode / youtube:mode.
     */
    private function handleYoutubeMode(ConnectionInterface $conn, array $data): void
    {
        $data = $this->flattenSeatPayload($data);
        $roomId = (int) ($data['room_id'] ?? 0);
        if ($roomId <= 0) {
            $this->sendError($conn, 'Invalid room_id', ['code' => 'invalid_request']);
            return;
        }

        $active = array_key_exists('active', $data)
            ? filter_var($data['active'], FILTER_VALIDATE_BOOLEAN)
            : true;

        if (!$active) {
            $this->handleYoutubeModeStop($conn, $data, $roomId);
            return;
        }

        $userId = (int) ($data['owner_user_id'] ?? $data['user_id'] ?? 0);
        if ($userId <= 0) {
            $connId = $this->getConnectionId($conn);
            if (isset($this->userConnections[$connId])) {
                $userId = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
            }
        }
        if ($userId <= 0) {
            $this->sendError($conn, 'Invalid owner_user_id or user_id', ['code' => 'invalid_request']);
            return;
        }

        $videoId = trim((string) ($data['video_id'] ?? ''));
        if ($videoId === '') {
            $this->sendError($conn, 'video_id is required to start YouTube mode', [
                'code' => 'youtube_video_id_required',
            ]);
            return;
        }

        $connId = $this->getConnectionId($conn);
        $connectedInRoom = isset($this->userConnections[$connId])
            && (int) ($this->userConnections[$connId]['room_id'] ?? 0) === $roomId;
        if (!$connectedInRoom) {
            // Soft allow if room_id matches payload and connection exists elsewhere —
            // still require a registered connection for fan-out room targeting.
            $this->sendError($conn, 'Join the room before starting YouTube mode', [
                'code' => 'youtube_not_in_room',
            ]);
            return;
        }

        $session = room_youtube_session_new($roomId, $userId, $data);
        $this->youtubeSessions[$roomId] = $session;

        $payload = room_youtube_session_snapshot($roomId, $session, true, 'youtube_mode');
        // Broadcast SAME payload to ALL users in the room (including owner).
        $this->broadcastYoutubeSession($roomId, $payload);
        echo "▶️ YouTube mode started room {$roomId} owner {$userId} video={$videoId}\n";
    }

    private function handleYoutubeModeStop(ConnectionInterface $conn, array $data, int $roomId): void
    {
        $userId = (int) ($data['owner_user_id'] ?? $data['user_id'] ?? 0);
        if ($userId <= 0) {
            $connId = $this->getConnectionId($conn);
            if (isset($this->userConnections[$connId])) {
                $userId = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
            }
        }

        $session = $this->getYoutubeSession($roomId);
        if ($session === null) {
            // Idempotent stop — still broadcast inactive so peers close UI.
            $payload = room_youtube_session_snapshot($roomId, null, false, 'youtube_mode');
            $this->broadcastYoutubeSession($roomId, $payload);
            return;
        }

        if ($userId > 0) {
            $isOwner = $this->youtubeSessionIsOwner($roomId, $session['owner_user_id'] ?? 0, $userId);
            if (!$isOwner) {
                $this->checkDatabaseConnection();
                $internalUserId = $this->resolveSeatUserRef($userId);
                $allowed = false;
                if ($this->db && $internalUserId > 0 && function_exists('isRoomCreatorOrAdmin')) {
                    $allowed = isRoomCreatorOrAdmin($this->db, $roomId, $internalUserId);
                }
                if (!$allowed) {
                    $this->sendError($conn, 'Only the YouTube owner or room admin can stop YouTube mode', [
                        'code' => 'youtube_not_allowed',
                        'owner_user_id' => (int) ($session['owner_user_id'] ?? 0),
                    ]);
                    return;
                }
            }
        }

        unset($this->youtubeSessions[$roomId]);
        $payload = room_youtube_session_snapshot($roomId, null, false, 'youtube_mode');
        $this->broadcastYoutubeSession($roomId, $payload);
        echo "▶️ YouTube mode stopped room {$roomId}\n";
    }

    private function handleYoutubeModeUpdate(ConnectionInterface $conn, array $data): void
    {
        $data = $this->flattenSeatPayload($data);
        $roomId = (int) ($data['room_id'] ?? 0);
        $userId = (int) ($data['owner_user_id'] ?? $data['user_id'] ?? 0);
        if ($roomId <= 0) {
            $this->sendError($conn, 'Invalid room_id', ['code' => 'invalid_request']);
            return;
        }
        if ($userId <= 0) {
            $connId = $this->getConnectionId($conn);
            if (isset($this->userConnections[$connId])) {
                $userId = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
            }
        }
        if ($userId <= 0) {
            $this->sendError($conn, 'Invalid owner_user_id or user_id', ['code' => 'invalid_request']);
            return;
        }

        $session = $this->getYoutubeSession($roomId);
        if ($session === null) {
            // If client sends a full update while no session, treat as start when video_id present.
            $videoId = trim((string) ($data['video_id'] ?? ''));
            if ($videoId !== '' && filter_var($data['active'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                $this->handleYoutubeMode($conn, array_merge($data, ['active' => true]));
                return;
            }
            $this->sendError($conn, 'No active YouTube session in this room', [
                'code' => 'youtube_not_active',
            ]);
            return;
        }

        $isOwner = function ($ownerRef, $actorRef) use ($roomId) {
            return $this->youtubeSessionIsOwner($roomId, $ownerRef, (int) $actorRef);
        };
        if (!room_youtube_session_can_control($session, $userId, $isOwner)) {
            $this->sendError($conn, 'Only the YouTube owner can update playback', [
                'code' => 'youtube_not_owner',
                'owner_user_id' => (int) ($session['owner_user_id'] ?? 0),
            ]);
            return;
        }

        if (array_key_exists('is_playing', $data)) {
            $session['is_playing'] = filter_var($data['is_playing'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('position_ms', $data) && is_numeric($data['position_ms'])) {
            $session['position_ms'] = room_youtube_session_clamp_position($data['position_ms']);
        }
        if (array_key_exists('duration_ms', $data) && is_numeric($data['duration_ms'])) {
            $durationMs = (int) $data['duration_ms'];
            $session['duration_ms'] = $durationMs > 0 ? $durationMs : null;
        }
        if (array_key_exists('video_id', $data)) {
            $nextVideo = trim((string) $data['video_id']);
            if ($nextVideo !== '') {
                $session['video_id'] = $nextVideo;
            }
        }
        if (array_key_exists('title', $data)) {
            $session['title'] = trim((string) $data['title']);
        }
        $session['updated_at'] = date('Y-m-d H:i:s');

        $this->youtubeSessions[$roomId] = $session;
        $payload = room_youtube_session_snapshot($roomId, $session, true, 'youtube_mode:update');
        // Broadcast to all other users (owner can be skipped).
        $this->broadcastYoutubeSession($roomId, $payload, $conn);
    }

    private function sendRoomJoinedAck(ConnectionInterface $conn, int $roomId, int $userId): void
    {
        if ($roomId <= 0 || $userId <= 0) {
            return;
        }
        try {
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'room:joined',
                'action' => 'join_room',
                'message' => 'Joined room',
                'data' => [
                    'room_id' => $roomId,
                    'user_id' => $userId,
                    'joined' => true,
                    'timestamp' => date('Y-m-d H:i:s'),
                ],
            ]));
        } catch (Throwable $e) {
        }
    }

    private function clearSeatDisconnectGrace(int $roomId, int $userId): void
    {
        if ($roomId <= 0 || $userId <= 0) {
            return;
        }
        require_once __DIR__ . '/room_seat_switch_helper.php';
        if (!function_exists('room_seat_clear_disconnect_grace')) {
            return;
        }
        $ids = [$userId];
        foreach ($this->getSeatUserIdCandidates($userId) as $id) {
            $ids[] = (int) $id;
        }
        foreach (array_unique($ids) as $id) {
            if ($id > 0) {
                room_seat_clear_disconnect_grace($id, $roomId);
            }
        }
    }

    private function sendSuccess(ConnectionInterface $conn, $message, $data = [])
    {
        $response = [
            'status' => 'success',
            'message' => $message,
            'data' => $data
        ];
        $conn->send(json_encode($response));
    }

    private function sendError(ConnectionInterface $conn, $message, $data = null)
    {
        $response = [
            'status' => 'error',
            'message' => $message
        ];
        if (is_array($data)) {
            if (isset($data['code'])) {
                $response['code'] = $data['code'];
            }
            $response['data'] = $data;
            // Flatten country_mismatch for clients that read top-level fields
            if (($data['code'] ?? '') === 'country_mismatch') {
                $response['code'] = 'country_mismatch';
                if (!empty($data['message'])) {
                    $response['message'] = $data['message'];
                }
            }
        } elseif ($data !== null) {
            $response['data'] = $data;
        }
        $conn->send(json_encode($response));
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
            $this->roomSeats[$roomId][$i] = [
                'seat_number' => $i,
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
                'is_seat_muted' => 0,
                'seat_muted' => false,
                'is_muted' => 0,
                'user_info' => null,
                'user' => null,
                'vip_level' => 0,
            ];
        }
    }

    private function initializeRoomSeats($roomId)
    {
        $max = $this->getRoomMicMax($roomId);
        $this->roomSeats[$roomId] = [];

        for ($i = 1; $i <= $max; $i++) {
            $this->roomSeats[$roomId][$i] = [
                'seat_number' => $i,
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
                'is_seat_muted' => 0,
                'seat_muted' => false,
                'is_muted' => 0,
                'user_info' => null,
                'user' => null,
                'vip_level' => 0,
            ];
        }

        $this->ensureRoomSeatRows($roomId);
        $this->hydrateRoomSeatsFromDatabase($roomId);

        echo "🎯 Initialized {$max} seats for room $roomId\n";
    }

    private function ensureRoomSeatRows($roomId)
    {
        $max = $this->getRoomMicMax($roomId);
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return;
        }

        try {
            room_seat_mute_ensure_schema($this->db);
            $check = $this->db->prepare("SELECT 1 FROM room_seats WHERE room_id = ? LIMIT 1");
            if ($check) {
                $check->bind_param("i", $roomId);
                $check->execute();
                $hasRows = $check->get_result()->num_rows > 0;
                $check->close();
                if ($hasRows) {
                    return;
                }
            }

            $values = [];
            $types = '';
            $params = [];
            for ($seatNumber = 1; $seatNumber <= $max; $seatNumber++) {
                $values[] = "(?, ?, 0, 0, 0, 0, NOW(), NOW())";
                $types .= "ii";
                $params[] = $roomId;
                $params[] = $seatNumber;
            }
            $sql = "INSERT IGNORE INTO room_seats (room_id, seat_number, is_occupied, is_reserved, receiving_value, sending_value, created_at, updated_at) VALUES " . implode(',', $values);
            $stmt = $this->db->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Exception $e) {
            echo "⚠️ Failed ensuring room_seats rows for room $roomId: " . $e->getMessage() . "\n";
        }
    }

    private function markRoomSeatsMutated(int $roomId): void
    {
        $this->seatMutationAt[$roomId] = time();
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
                    rs.is_seat_muted,
                    rs.occupied_at,
                    rs.receiving_value,
                    COALESCE(u.id, u2.id) AS u_internal_id,
                    COALESCE(u.unique_user_id, u2.unique_user_id) AS unique_user_id,
                    COALESCE(u.username, u2.username) AS username,
                    COALESCE(u.name, u2.name) AS name,
                    COALESCE(u.profile_url, u2.profile_url) AS profile_url
                FROM room_seats rs
                LEFT JOIN users u ON u.id = rs.user_id
                LEFT JOIN users u2 ON u.id IS NULL AND u2.unique_user_id = CAST(rs.user_id AS CHAR) COLLATE utf8mb4_unicode_ci
                WHERE rs.room_id = ?
                ORDER BY rs.seat_number ASC
            ");
            if (!$stmt) {
                // Older DB without is_seat_muted — fall back and ensure schema.
                room_seat_mute_ensure_schema($this->db);
                $stmt = $this->db->prepare("
                    SELECT
                        rs.seat_number,
                        rs.user_id,
                        rs.is_occupied,
                        rs.is_reserved,
                        rs.is_seat_muted,
                        rs.occupied_at,
                        rs.receiving_value,
                        COALESCE(u.id, u2.id) AS u_internal_id,
                        COALESCE(u.unique_user_id, u2.unique_user_id) AS unique_user_id,
                        COALESCE(u.username, u2.username) AS username,
                        COALESCE(u.name, u2.name) AS name,
                        COALESCE(u.profile_url, u2.profile_url) AS profile_url
                    FROM room_seats rs
                    LEFT JOIN users u ON u.id = rs.user_id
                    LEFT JOIN users u2 ON u.id IS NULL AND u2.unique_user_id = CAST(rs.user_id AS CHAR) COLLATE utf8mb4_unicode_ci
                    WHERE rs.room_id = ?
                    ORDER BY rs.seat_number ASC
                ");
            }
            if (!$stmt) {
                return;
            }

            $stmt->bind_param("i", $roomId);
            $stmt->execute();
            $result = $stmt->get_result();
            $max = $this->getRoomMicMax($roomId);

            while ($row = $result->fetch_assoc()) {
                $seatNumber = (int) $row['seat_number'];
                if ($seatNumber < 1 || $seatNumber > $max) {
                    continue;
                }

                $isOccupied = (int) ($row['is_occupied'] ?? 0) === 1 && !empty($row['user_id']);
                $uid = $isOccupied ? (int) $row['user_id'] : 0;
                $username = $row['username'] ?? null;
                $name = $row['name'] ?? null;
                $profileUrl = $row['profile_url'] ?? null;

                if ($isOccupied && empty($username)) {
                    $fallbackInfo = $this->getUserInfo($uid);
                    if ($fallbackInfo) {
                        $username = $fallbackInfo['username'] ?? null;
                        $name = $fallbackInfo['name'] ?? null;
                        $profileUrl = $fallbackInfo['profile_url'] ?? null;
                        if (!empty($fallbackInfo['id'])) {
                            $row['u_internal_id'] = $fallbackInfo['id'];
                        }
                        if (!empty($fallbackInfo['unique_user_id'])) {
                            $row['unique_user_id'] = $fallbackInfo['unique_user_id'];
                        }
                    }
                }

                if (!empty($profileUrl)) {
                    $profileUrl = $this->absoluteAssetUrl($profileUrl);
                }

                if ($isOccupied && $username) {
                    $internalId = (int) ($row['u_internal_id'] ?? $uid);
                    $userInfo = [
                        'id' => $internalId,
                        'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
                        'username' => $username,
                        'name' => $name ?? $username,
                        'profile_url' => $profileUrl,
                        'email' => null,
                        'country' => null,
                        'vip_level' => 0,
                    ];
                    $this->userInfoCache[$internalId] = $userInfo;
                    $uniqueId = (int) ($row['unique_user_id'] ?? 0);
                    if ($uniqueId > 0) {
                        $this->userInfoCache[$uniqueId] = $userInfo;
                    }
                    $this->userInfoCache[$uid] = $userInfo;
                }

                $prevSeat = $this->roomSeats[$roomId][$seatNumber] ?? null;
                $prevMuted = 0;
                if ($isOccupied && is_array($prevSeat) && !empty($prevSeat['is_occupied'])) {
                    if ($this->seatUserMatches($prevSeat, $uid)) {
                        $prevMuted = (int) ($prevSeat['is_muted'] ?? 0);
                    }
                }
                $isSeatMuted = room_seat_row_is_seat_muted($row) ? 1 : 0;
                $vipLevel = 0;
                if ($isOccupied) {
                    $cached = $this->userInfoCache[$uid] ?? $this->userInfoCache[(int) ($row['u_internal_id'] ?? 0)] ?? null;
                    $vipLevel = (int) ($cached['vip_level'] ?? 0);
                }
                $userInfoObj = null;
                if ($isOccupied) {
                    $userInfoObj = [
                        'id' => (int) ($row['u_internal_id'] ?? $uid),
                        'user_id' => $uid,
                        'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
                        'username' => $username,
                        'name' => $name ?? $username,
                        'user_name' => $name ?? $username,
                        'nickname' => $name ?? $username,
                        'profile_url' => $profileUrl,
                        'profile_pic' => $profileUrl,
                        'avatar' => $profileUrl,
                        'gender' => 0,
                        'vip_level' => $vipLevel,
                    ];
                }
                $this->roomSeats[$roomId][$seatNumber] = [
                    'seat_number' => $seatNumber,
                    'is_occupied' => $isOccupied,
                    'user_id' => $isOccupied ? $uid : null,
                    'unique_user_id' => $isOccupied ? (string) ($row['unique_user_id'] ?? '') : null,
                    'username' => $username,
                    'name' => $name,
                    'user_name' => $name,
                    'profile_url' => $profileUrl,
                    'vip_level' => $isOccupied ? $vipLevel : 0,
                    'occupied_at' => $row['occupied_at'] ?? null,
                    'receiving_value' => (float) ($row['receiving_value'] ?? 0),
                    'is_reserved' => (int) ($row['is_reserved'] ?? 0) === 1,
                    'is_seat_muted' => $isSeatMuted,
                    'seat_muted' => $isSeatMuted === 1,
                    'is_muted' => $isOccupied ? ($isSeatMuted === 1 ? 1 : $prevMuted) : 0,
                    'user_info' => $userInfoObj,
                    'user' => $userInfoObj,
                ];
            }
            $stmt->close();

            // Fill live vip_level from user_vips for occupied seats (users.vip_level can lag).
            $occupiedIds = [];
            foreach ($this->roomSeats[$roomId] as $seatRow) {
                if (!empty($seatRow['is_occupied']) && !empty($seatRow['user_id'])) {
                    $occupiedIds[] = (int) $seatRow['user_id'];
                }
            }
            if ($occupiedIds !== []) {
                $levels = vip_user_levels_map($this->db, $occupiedIds);
                foreach ($this->roomSeats[$roomId] as $seatKey => $seatRow) {
                    if (empty($seatRow['is_occupied']) || empty($seatRow['user_id'])) {
                        continue;
                    }
                    $uid = (int) $seatRow['user_id'];
                    $level = (int) ($levels[$uid] ?? 0);
                    $this->roomSeats[$roomId][$seatKey]['vip_level'] = $level;
                    if (isset($this->roomSeats[$roomId][$seatKey]['user_info']) && is_array($this->roomSeats[$roomId][$seatKey]['user_info'])) {
                        $this->roomSeats[$roomId][$seatKey]['user_info']['vip_level'] = $level;
                        $this->roomSeats[$roomId][$seatKey]['user']['vip_level'] = $level;
                    }
                    if (isset($this->userInfoCache[$uid])) {
                        $this->userInfoCache[$uid]['vip_level'] = $level;
                    }
                    if ($level > 0) {
                        vip_user_heal_users_column($this->db, $uid, $level);
                    }
                }
            }

            foreach (array_keys($this->roomSeats[$roomId]) as $seatKey) {
                if ((int) $seatKey > $max) {
                    unset($this->roomSeats[$roomId][$seatKey]);
                }
            }
            $this->reconcileCpPairStateForRoom((int) $roomId);
            $this->seatHydrateAt[$roomId] = time();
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

        if ($force) {
            $this->hydrateRoomSeatsFromDatabase($roomId);
            return;
        }

        $mutatedAt = $this->seatMutationAt[$roomId] ?? 0;
        $lastHydrate = $this->seatHydrateAt[$roomId] ?? 0;
        if ($mutatedAt > $lastHydrate) {
            $this->hydrateRoomSeatsFromDatabase($roomId);
            return;
        }

        $lastHydrate = $this->seatHydrateAt[$roomId] ?? 0;
        if (time() - $lastHydrate > 15) {
            $this->hydrateRoomSeatsFromDatabase($roomId);
        }
    }

    /** Single seats:update from DB — avoids stale-then-fresh UI flip. */
    private function sendFreshSeatUpdate(ConnectionInterface $conn, $roomId, bool $forceHydrate = true): void
    {
        $this->ensureRoomSeatsFresh((int) $roomId, $forceHydrate);
        $this->sendSeatUpdate($conn, $roomId);
    }

    private function sendSeatsFast(ConnectionInterface $conn, $roomId): void
    {
        if (isset($this->roomSeats[$roomId])) {
            $this->sendSeatUpdate($conn, $roomId);
            return;
        }

        $max = $this->roomMicMaxCache[$roomId] ?? 10;
        $seats = [];
        for ($i = 1; $i <= $max; $i++) {
            $seats[] = [
                'seat_number' => $i,
                'is_occupied' => false,
                'user_id' => null,
                'username' => null,
                'name' => null,
                'profile_url' => null,
                'occupied_at' => null,
                'receiving_value' => 0,
                'is_reserved' => false,
                'is_seat_muted' => 0,
                'seat_muted' => false,
            ];
        }

        $conn->send(json_encode([
            'event' => 'seats:update',
            'data' => [
                'room_id' => (int) $roomId,
                'mic_count' => $max,
                'total_seats' => $max,
                'occupied_seats' => 0,
                'available_seats' => $max,
                'seats' => $seats,
            ],
        ]));
    }

    private function buildSeatsPayload($roomId): ?array
    {
        if (!isset($this->roomSeats[$roomId])) {
            return null;
        }

        $occupiedCount = 0;
        $availableCount = 0;
        require_once __DIR__ . '/svip_equipment_helper.php';
        foreach ($this->roomSeats[$roomId] as &$seat) {
            if (!empty($seat['is_occupied'])) {
                $occupiedCount++;
                $info = $this->getUserInfo((int)$seat['user_id']);
                if ($this->db instanceof mysqli && (int)($info['id'] ?? 0) > 0) {
                    $seat['svip'] = svip_equipment_payload($this->db, (int)$info['id']);
                    $seat['svip_level'] = $seat['svip']['svip_level'];
                }
            } else {
                $availableCount++;
            }
        }
        unset($seat);

        $micMax = $this->getRoomMicMax($roomId);
        $session = $this->getMusicSession((int) $roomId);
        $youtubeSession = $this->getYoutubeSession((int) $roomId);
        return [
            'event' => 'seats:update',
            'data' => [
                'room_id' => (int) $roomId,
                'mic_count' => $micMax,
                'total_seats' => $micMax,
                'occupied_seats' => $occupiedCount,
                'available_seats' => $availableCount,
                'seats' => array_values($this->roomSeats[$roomId]),
                'music_session' => room_music_session_client_state($session, $session !== null),
                'youtube_session' => room_youtube_session_client_state($youtubeSession, $youtubeSession !== null),
            ],
        ];
    }

    private function broadcastRoomSeatsUpdate($roomId): void
    {
        $payload = $this->buildSeatsPayload($roomId);
        if ($payload !== null) {
            $this->broadcastToRoom($roomId, $payload);
        }
    }

    private function sendSeatUpdate(ConnectionInterface $conn, $roomId)
    {
        $payload = $this->buildSeatsPayload($roomId);
        if ($payload !== null) {
            $conn->send(json_encode($payload));
        }
    }

    private function userHasActiveConnection(int $roomId, int $userId, ?string $excludeConnId = null): bool
    {
        foreach ($this->userConnections as $connId => $userInfo) {
            if ($excludeConnId !== null && $connId === $excludeConnId) {
                continue;
            }
            if ((int) ($userInfo['room_id'] ?? 0) !== $roomId) {
                continue;
            }
            $connUid = (int) ($userInfo['user_id'] ?? 0);
            $rawUid = (int) ($userInfo['raw_user_id'] ?? 0);
            $uniqueUid = (string) ($userInfo['unique_user_id'] ?? '');

            if ($connUid === $userId || $rawUid === $userId) {
                return true;
            }
            if ($this->seatUserMatches($connUid, $userId)) {
                return true;
            }
            if ($rawUid > 0 && $this->seatUserMatches($rawUid, $userId)) {
                return true;
            }
            if ($uniqueUid !== '' && $this->seatUserMatches($uniqueUid, $userId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Server-side keepalive so mobile proxies do not drop idle connections.
     */
    public function sendKeepaliveToAll(): void
    {
        $payload = json_encode([
            'event' => 'ping',
            'action' => 'ping',
            'timestamp' => time(),
        ]);

        foreach ($this->userConnections as $connId => $userInfo) {
            if (!isset($userInfo['connection'])) {
                continue;
            }
            try {
                $userInfo['connection']->send($payload);
            } catch (Exception $e) {
                unset($this->userConnections[$connId]);
            }
        }
    }

    private function handleUserDisconnect(ConnectionInterface $conn)
    {
        $connId = $this->getConnectionId($conn);

        if (!isset($this->userConnections[$connId])) {
            return;
        }

        $userInfo = $this->userConnections[$connId];
        $roomId = (int) $userInfo['room_id'];
        $userId = (int) $userInfo['user_id'];

        unset($this->userConnections[$connId]);

        // Another tab/device still connected — keep seat
        if ($this->userHasActiveConnection($roomId, $userId)) {
            echo "🔌 User $userId disconnected one socket but still online in room $roomId\n";
            return;
        }

        $seatNumber = 0;
        if (isset($this->roomSeats[$roomId]) && is_array($this->roomSeats[$roomId])) {
            foreach ($this->roomSeats[$roomId] as $sn => $seat) {
                if (!empty($seat['is_occupied']) && $this->seatUserMatches($seat, $userId)) {
                    $seatNumber = (int) $sn;
                    break;
                }
            }
        }
        if ($seatNumber <= 0 && $this->db) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
            if (function_exists('room_seat_find_user_seat')) {
                $foundSeat = room_seat_find_user_seat($this->db, $roomId, $userId);
                if ($foundSeat) {
                    $seatNumber = (int) $foundSeat;
                }
            }
        }

        // Brief socket drop must not mute the mic or look like a room leave.
        // The app treats user:left / mic:off as "dropped from seat".
        if ($seatNumber > 0) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
            $graceIds = $this->getSeatUserIdCandidates($userId);
            if ($graceIds === []) {
                $graceIds = [$userId];
            }
            foreach ($graceIds as $graceId) {
                $graceId = (int) $graceId;
                if ($graceId > 0 && function_exists('room_seat_mark_disconnect_grace')) {
                    room_seat_mark_disconnect_grace($graceId, $roomId, 300);
                }
            }
            echo "🚪 User {$userId} soft-disconnect room {$roomId} seat={$seatNumber} mic kept\n";
            return;
        }

        // Audience member / non-seated user:
        // Do not immediately kick out if user minimized or briefly switched apps.
        // Grant a 30s grace window for reconnection.
        $cleanupAudience = function () use ($roomId, $userId, $seatNumber) {
            if ($this->userHasActiveConnection($roomId, $userId)) {
                echo "🔌 User {$userId} reconnected to room $roomId during grace window\n";
                return;
            }

            $this->endMusicSessionIfController($roomId, $userId, 'controller_disconnected');
            $this->endYoutubeSessionIfOwner($roomId, $userId, 'owner_disconnected');
            $this->removeUserFromRoomParticipants($roomId, $userId);
            $cacheKey = $roomId . ':' . $userId;
            unset($this->roomParticipantsCache[$cacheKey]);

            $userData = $this->getUserInfo($userId);
            $userProfUrl = !empty($userData['profile_url']) ? $this->absoluteAssetUrl($userData['profile_url']) : null;

            $this->broadcastToRoom($roomId, [
                'event' => 'user:offline',
                'data' => [
                    'room_id' => $roomId,
                    'user_id' => $userId,
                    'username' => $userData['username'] ?? null,
                    'user_name' => $userData['name'] ?? null,
                    'profile_url' => $userProfUrl,
                    'timestamp' => date('Y-m-d H:i:s'),
                    'message' => ($userData['username'] ?? 'User') . ' connection lost',
                    'seat_preserved' => ($seatNumber > 0),
                ],
            ]);

            $leftData = [
                'room_id' => $roomId,
                'user_id' => $userId,
                'username' => $userData['username'] ?? null,
                'user_name' => $userData['name'] ?? null,
                'profile_url' => $userProfUrl,
                'timestamp' => date('Y-m-d H:i:s'),
                'reason' => 'disconnected',
                'seat_preserved' => ($seatNumber > 0),
                'seat_number' => $seatNumber,
                'occupant_count' => max(0, $this->countUsersInRoom($roomId)),
            ];
            $this->broadcastToRoom($roomId, [
                'event' => 'user:left',
                'action' => 'user:left',
                'data' => $leftData,
            ]);
            $this->broadcastToRoom($roomId, [
                'event' => 'user_left',
                'action' => 'user_left',
                'data' => $leftData,
            ]);

            echo "🔌 User {$userId} disconnected from room $roomId after grace period\n";
        };

        if ($this->loop) {
            echo "⏳ User {$userId} non-seat socket drop in room $roomId — 30s grace window started\n";
            $this->loop->addTimer(30.0, $cleanupAudience);
        } else {
            $cleanupAudience();
        }

        echo "🔌 User {$userId} disconnected from room $roomId\n";
    }

    private function syncLiveOccupantsToDb($roomId): int
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0 || !$this->db) {
            return 0;
        }
        $count = $this->countUsersInRoom($roomId);
        try {
            $upd = $this->db->prepare('UPDATE rooms SET participant_count = ?, updated_at = NOW() WHERE id = ?');
            if ($upd) {
                $upd->bind_param('ii', $count, $roomId);
                $upd->execute();
                $upd->close();
            }
        } catch (\Throwable $e) {
            echo "⚠️ syncLiveOccupantsToDb room {$roomId}: " . $e->getMessage() . "\n";
        }
        return $count;
    }

    private function publishHotParticipantCount($roomId): void
    {
        $roomId = (int) $roomId;
        if ($roomId <= 0) {
            return;
        }
        $count = $this->countUsersInRoom($roomId);
        $payload = [
            'room_id' => $roomId,
            'participant_count' => $count,
        ];
        try {
            if (!function_exists('ws_push_rooms')) {
                require_once __DIR__ . '/websocket_push_helper.php';
            }
            @ws_push_rooms('room:updated', $payload);
        } catch (\Throwable $e) {
            echo "⚠️ publishHotParticipantCount room {$roomId}: " . $e->getMessage() . "\n";
        }
    }

    /**
     * ✅ Add user to room_participants table (when user joins room)
     */
    private function addUserToRoomParticipants($roomId, $userId)
    {
        if (!$this->db || empty($roomId) || empty($userId)) {
            return;
        }
        try {
            $roomId = (int) $roomId;
            $candidates = $this->getSeatUserIdCandidates((int) $userId);
            $storeId = room_seat_resolve_store_id($this->db, $userId);
            if ($storeId <= 0) {
                $storeId = (int) $userId;
            }
            if (!empty($candidates)) {
                $candList = implode(',', array_map('intval', $candidates));
                $this->db->query(
                    "DELETE FROM room_participants WHERE user_id IN ({$candList}) AND (room_id != {$roomId} OR user_id != {$storeId})"
                );
            }
            $stmt = $this->db->prepare(
                "INSERT INTO room_participants (room_id, user_id, joined_at)
                 VALUES (?, ?, NOW())
                 ON DUPLICATE KEY UPDATE joined_at = NOW()"
            );
            if ($stmt) {
                $stmt->bind_param("ii", $roomId, $storeId);
                $stmt->execute();
                $stmt->close();
            }
            $this->syncLiveOccupantsToDb($roomId);
            $this->publishHotParticipantCount($roomId);
        } catch (\Throwable $e) {
            echo "⚠️ Error adding to room_participants: " . $e->getMessage() . "\n";
        }
    }

    /**
     * ✅ Remove user from room_participants table (when user leaves/disconnects)
     */
    private function removeUserFromRoomParticipants($roomId, $userId)
    {
        try {
            $roomId = (int) $roomId;
            $candidates = $this->getSeatUserIdCandidates((int) $userId);
            if (!empty($candidates)) {
                $candList = implode(',', array_map('intval', $candidates));
                $this->db->query("DELETE FROM room_participants WHERE room_id = {$roomId} AND user_id IN ({$candList})");
            } else {
                $delete = $this->db->prepare("DELETE FROM room_participants WHERE room_id = ? AND user_id = ?");
                $delete->bind_param("ii", $roomId, $userId);
                $delete->execute();
                $delete->close();
            }
            $this->syncLiveOccupantsToDb($roomId);
            $this->publishHotParticipantCount($roomId);
            echo "✅ User $userId removed from room_participants for room $roomId\n";
        } catch (Exception $e) {
            echo "❌ Error removing from room_participants: " . $e->getMessage() . "\n";
        }
    }

    /**
     * ✅ Sweep ghost participants (unseated users who joined > 15m ago and have no live connection)
     */
    public function cleanGhostParticipants(): void
    {
        if (!$this->db) {
            return;
        }
        $this->checkDatabaseConnection();
        try {
            $sql = "
                DELETE rp FROM room_participants rp
                LEFT JOIN room_seats rs ON rs.room_id = rp.room_id 
                    AND (rs.user_id = rp.user_id) 
                    AND COALESCE(rs.is_occupied, 0) <> 0
                WHERE rs.id IS NULL 
                  AND rp.joined_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)
            ";
            $this->db->query($sql);
        } catch (\Throwable $e) {
            echo "⚠️ cleanGhostParticipants error: " . $e->getMessage() . "\n";
        }
    }

    /**
     * Unequip backpack, VIP, and SVIP cosmetics after expires_at, including offline users.
     */
    public function tickCosmeticExpiry(): void
    {
        if (!$this->db instanceof mysqli) {
            return;
        }
        $this->checkDatabaseConnection();
        try {
            require_once __DIR__ . '/cosmetic_expiry_helper.php';
            cosmetic_expiry_apply_all($this->db);
        } catch (Throwable $e) {
            echo "⚠️ cosmetic expiry: " . $e->getMessage() . "\n";
        }
    }

    /**
     * ✅ Sweep ghost seats (seats occupied by users with no active connection or presence)
     */
    public function cleanGhostSeats(): void
    {
        if (!$this->db) {
            return;
        }
        $this->checkDatabaseConnection();
        try {
            // Only consider seats where:
            // 1. Seat is marked occupied
            // 2. User has been seated for at least 30 minutes (gives plenty of grace period)
            // 3. User is NOT in room_participants under any ID representation
            $sql = "
                SELECT rs.room_id, rs.seat_number, rs.user_id, rs.occupied_at
                FROM room_seats rs
                LEFT JOIN users u ON u.id = rs.user_id
                LEFT JOIN users u2 ON u.id IS NULL AND u2.unique_user_id = CAST(rs.user_id AS CHAR) COLLATE utf8mb4_unicode_ci
                LEFT JOIN room_participants rp ON rs.room_id = rp.room_id 
                    AND (rp.user_id = rs.user_id 
                         OR (u.id IS NOT NULL AND rp.user_id = u.id)
                         OR (u.unique_user_id IS NOT NULL AND u.unique_user_id != '' AND rp.user_id = u.unique_user_id)
                         OR (u2.id IS NOT NULL AND rp.user_id = u2.id)
                         OR (u2.unique_user_id IS NOT NULL AND u2.unique_user_id != '' AND rp.user_id = u2.unique_user_id))
                WHERE rs.is_occupied = 1
                  AND rs.occupied_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)
                  AND rp.user_id IS NULL
                LIMIT 30
            ";
            $res = $this->db->query($sql);
            if ($res && $res->num_rows > 0) {
                require_once __DIR__ . '/room_seat_switch_helper.php';
                while ($row = $res->fetch_assoc()) {
                    $roomId = (int) $row['room_id'];
                    $userId = (int) $row['user_id'];
                    $seatNum = (int) $row['seat_number'];

                    // Live socket, or the reconnect grace after a blip — keep the seat.
                    if ($this->userHasActiveConnection($roomId, $userId)) {
                        continue;
                    }
                    require_once __DIR__ . '/room_seat_switch_helper.php';
                    if (function_exists('room_seat_vacate_blocked_by_presence_ids')
                        && room_seat_vacate_blocked_by_presence_ids($this->db, $userId, $roomId, [])) {
                        continue;
                    }

                    echo "🧹 Ghost seat sweep: room={$roomId} seat={$seatNum} user={$userId}\n";
                    room_seat_vacate_user($this->db, $roomId, $userId);
                    $this->clearUserSeatInMemory($roomId, $userId);
                    unset($this->seatUserIdCandidatesCache[$userId]);
                    $this->markRoomSeatsMutated($roomId);
                    $this->hydrateRoomSeatsFromDatabase($roomId);

                    $vacatePayload = [
                        'room_id' => $roomId,
                        'seat_number' => $seatNum,
                        'user_id' => $userId,
                        'reason' => 'ghost_sweep',
                    ];
                    foreach (['seat:vacated', 'seat_vacated', 'vacate_seat', 'leave_seat'] as $alias) {
                        $this->broadcastToRoom($roomId, [
                            'event' => $alias,
                            'action' => $alias,
                            'data' => $vacatePayload,
                        ]);
                    }
                    $this->broadcastRoomSeatsUpdate($roomId);
                }
            }
        } catch (Throwable $e) {
            echo "⚠️ cleanGhostSeats error: " . $e->getMessage() . "\n";
        }
    }
}

// 🚀 Start the server
echo "🚀 Starting Seat WebSocket Server...\n";
echo "💡 Make sure port 8083 is not blocked by firewall\n";

$port = (int) (getenv('WS_PORT') ?: 8083);

require_once __DIR__ . '/backend_gate.php';
$seat = new SeatWebSocket();
$seatGate = new BackendGateWs($seat);
$server = IoServer::factory(
    new HttpServer(
        new WsServer($seatGate)
    ),
    $port
);
backend_gate_arm($server, $seatGate);
$seat->bindLoop($server->loop);

$server->loop->addPeriodicTimer(2.0, function () use ($seat) {
    $seat->tickLuckyBags();
});

$server->loop->addPeriodicTimer(3.0, function () use ($seat) {
    $seat->tickMusicBots();
});

$server->loop->addPeriodicTimer(15.0, function () use ($seat) {
    $seat->sendKeepaliveToAll();
});

$server->loop->addPeriodicTimer(20.0, function () use ($seat) {
    $seat->cleanGhostSeats();
    $seat->cleanGhostParticipants();
});

$server->loop->addPeriodicTimer(60.0, function () use ($seat) {
    $seat->tickCosmeticExpiry();
});

echo "✅ Seat WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "🗄️ Database integration: ACTIVE\n";
echo "💬 Message broadcasting: ENABLED\n";
echo "💓 Keepalive ping: every 15s to all clients\n";
echo "🧹 Ghost seat sweep: every 20s\n";
echo "🎁 Lucky Bag: timer + settlement every 1s (lucky_bag:send / lucky_bag:click)\n";

$server->run();
?>
