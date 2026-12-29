<?php
/**
 * USER SEARCH & FOLLOW WEBSOCKET SERVER
 * Real-time user search, follow/unfollow functionality
 * Handles user discovery, profile management, and social connections
 */

require_once 'vendor/autoload.php';
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class UserSearchWebSocket implements MessageComponentInterface {
    protected $clients;
    protected $userConnections;
    protected $conn; // Database connection
    
    public function __construct() {
        $this->clients = new \SplObjectStorage;
        $this->userConnections = [];
        $this->initializeDatabase();
        
        echo "👥 User Search & Follow WebSocket Server Started\n";
        echo "📡 Listening on port 8087\n";
    }

    /**
     * Initialize database connection
     */
    private function initializeDatabase() {
        try {
            include 'websocket_config.php';
            require_once __DIR__ . '/user_follow_helper.php';
            require_once __DIR__ . '/unique_id_history_helpers.php';
            require_once __DIR__ . '/room_country_helper.php';
            if (is_file(__DIR__ . '/app_search_helper.php')) {
                require_once __DIR__ . '/app_search_helper.php';
            }
            $this->conn = $conn;
            echo "✅ Database connection established\n";
        } catch (Exception $e) {
            echo "❌ Database connection failed: " . $e->getMessage() . "\n";
        }
    }

    public function onOpen(ConnectionInterface $conn) {
        $this->clients->attach($conn);
        $connId = $this->getConnectionId($conn);
        
        try {
            $request = $conn->httpRequest;
            $queryString = $request->getUri()->getQuery();
            parse_str($queryString, $params);
            
            $userId = isset($params['user_id']) ? (int)$params['user_id'] : null;
            
            if ($userId) {
                $this->userConnections[$connId] = [
                    'user_id' => $userId,
                    'username' => $params['username'] ?? null,
                    'user_name' => $params['name'] ?? null,
                    'profile_url' => $params['profile_url'] ?? null,
                    'connection' => $conn
                ];
                
                echo "👤 User $userId connected to search system (Connection: $connId)\n";
                
                // Send initial user data
                $this->sendInitialUserData($conn, $userId);
            } else {
                echo "⚠️ Search connection without user_id: {$connId}\n";
            }
        } catch (Exception $e) {
            echo "❌ Error extracting query params: {$e->getMessage()}\n";
        }
        
        echo "🔗 New search connection: {$connId}\n";
    }

    public function onMessage(ConnectionInterface $from, $msg) {
        try {
            $raw = trim((string) $msg);
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                $data = json_decode(stripslashes($raw), true);
            }
            if (!is_array($data) && $raw !== '' && ($raw[0] ?? '') !== '{' && strpos($raw, '=') !== false) {
                $parsed = [];
                parse_str($raw, $parsed);
                if (is_array($parsed) && $parsed !== []) {
                    $data = $parsed;
                }
            }
            
            if (!$data || !isset($data['action'])) {
                $this->sendError($from, 'Invalid message format');
                return;
            }

            $action = strtolower(trim((string) $data['action']));
            if (in_array($action, ['users:search', 'searchusers', 'search_user', 'users_search'], true)) {
                $action = 'search_users';
            }
            if (in_array($action, ['rooms:search', 'searchrooms', 'search_room', 'rooms_search'], true)) {
                $action = 'search_rooms';
            }
            if (in_array($action, ['user_rooms', 'search_user_rooms', 'search:user_rooms', 'user:rooms_search'], true)) {
                $action = 'search_user_rooms';
            }
            $userId = $data['user_id'] ?? null;

            echo "📨 Search Action: $action, User: $userId\n";

            switch ($action) {
                case 'ping':
                    $from->send(json_encode([
                        'event' => 'pong',
                        'action' => 'pong',
                        'timestamp' => time()
                    ]));
                    break;

                case 'search_users':
                    $this->handleSearchUsers($from, $data);
                    break;

                case 'search_rooms':
                    $this->handleSearchRooms($from, $data);
                    break;

                case 'search_user_rooms':
                    $this->handleSearchUserRooms($from, $data);
                    break;
                    
                case 'get_user_profile':
                    $this->handleGetUserProfile($from, $data);
                    break;

                case 'get_chatrooms':
                case 'getchatrooms':
                case 'chatrooms:list':
                case 'chatrooms_list':
                    $this->handleGetChatrooms($from, $data);
                    break;

                case 'follow_user':
                    $this->handleFollowUser($from, $data);
                    break;
                    
                case 'unfollow_user':
                    $this->handleUnfollowUser($from, $data);
                    break;
                    
                case 'get_followers':
                    $this->handleGetFollowers($from, $data);
                    break;
                    
                case 'get_following':
                    $this->handleGetFollowing($from, $data);
                    break;
                    
                case 'check_follow_status':
                    $this->handleCheckFollowStatus($from, $data);
                    break;
                    
                case 'get_suggested_users':
                    $this->handleGetSuggestedUsers($from, $data);
                    break;
                    
                case 'get_online_users':
                    $this->handleGetOnlineUsers($from, $data);
                    break;
                    
                case 'update_user_status':
                    $this->handleUpdateUserStatus($from, $data);
                    break;
                    
                default:
                    echo "❌ Unknown search action: $action\n";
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
            echo "👋 User {$userInfo['user_id']} disconnected from search system (Connection: $connId)\n";
            
            // Update user as offline
            $this->updateUserOnlineStatus($userInfo['user_id'], false);
            unset($this->userConnections[$connId]);
        }
        
        $this->clients->detach($conn);
        echo "❌ Search connection closed: {$connId}\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e) {
        $connId = $this->getConnectionId($conn);
        echo "❌ Search error for connection {$connId}: {$e->getMessage()}\n";
        $conn->close();
    }

    private function resolveViewerCountryFromPayload(array $data): ?string
    {
        if (!function_exists('room_resolve_search_viewer_country')) {
            return null;
        }
        return room_resolve_search_viewer_country($this->conn, $data);
    }

    /**
     * Handle user search
     */
    private function handleSearchUsers(ConnectionInterface $conn, $data) {
        $searchTerm = trim((string) ($data['search_term'] ?? $data['query'] ?? $data['keyword'] ?? $data['q'] ?? ''));
        $userId = $data['user_id'] ?? null;
        $limit = (int) ($data['limit'] ?? 20);
        $offset = (int) ($data['offset'] ?? 0);
        if ($limit <= 0) {
            $limit = 20;
        }
        if ($limit > 50) {
            $limit = 50;
        }
        if ($offset < 0) {
            $offset = 0;
        }
        
        if ($searchTerm === '') {
            $this->sendError($conn, 'Search term is required');
            return;
        }
        
        try {
            if (!function_exists('app_search_user_rooms')) {
                require_once __DIR__ . '/app_search_helper.php';
            }
            $viewerCountry = $this->resolveViewerCountryFromPayload(is_array($data) ? $data : []);
            $byId = app_search_user_rooms($this->conn, $searchTerm, $viewerCountry);
            if ($byId['user'] !== null && $offset === 0) {
                $users = [$byId['user']];
                $conn->send(json_encode([
                    'status' => 'success',
                    'event' => 'users:search_results',
                    'action' => 'search_users',
                    'data' => [
                        'users' => $users,
                        'results' => $users,
                        'user' => $byId['user'],
                        'rooms' => $byId['rooms'],
                        'search_term' => $searchTerm,
                        'limit' => $limit,
                        'offset' => $offset,
                        'total_results' => 1,
                        'total' => 1,
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                echo "✅ Sent complete-ID user search for: '$searchTerm'\n";
                return;
            }
            $pack = $this->searchUsersInDatabase($searchTerm, $userId, $limit, $offset);
            $users = $pack['data']['results'] ?? [];
            
            $response = [
                "status" => "success",
                "event" => "users:search_results",
                "action" => "search_users",
                "data" => [
                    "users" => $users,
                    "results" => $users,
                    "search_term" => $searchTerm,
                    "limit" => $limit,
                    "offset" => $offset,
                    "total_results" => count($users),
                    "total" => count($users),
                ]
            ];
            
            $conn->send(json_encode($response));
            echo "✅ Sent search results for: '$searchTerm' to user $userId\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Search failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle room search (Search screen Rooms tab)
     */
    private function handleSearchRooms(ConnectionInterface $conn, $data) {
        $searchTerm = trim((string) ($data['search_term'] ?? $data['query'] ?? $data['keyword'] ?? $data['q'] ?? ''));
        $userId = (int) ($data['user_id'] ?? $data['viewer_id'] ?? 0);
        $limit = (int) ($data['limit'] ?? 20);
        $offset = (int) ($data['offset'] ?? 0);
        if ($limit <= 0) {
            $limit = 20;
        }
        if ($limit > 50) {
            $limit = 50;
        }
        if ($offset < 0) {
            $offset = 0;
        }
        if ($searchTerm === '') {
            $this->sendError($conn, 'Search term is required');
            return;
        }
        try {
            if (!function_exists('app_search_rooms')) {
                require_once __DIR__ . '/app_search_helper.php';
            }
            $pack = app_search_rooms($this->conn, $searchTerm, $userId, $limit, $offset);
            $rooms = $pack['results'] ?? [];
            $viewerCountry = $this->resolveViewerCountryFromPayload(is_array($data) ? $data : []);
            $byId = function_exists('app_search_user_rooms')
                ? app_search_user_rooms($this->conn, $searchTerm, $viewerCountry)
                : ['user' => null, 'rooms' => []];
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'rooms:search_results',
                'action' => 'search_rooms',
                'data' => [
                    'user' => $byId['user'] ?? null,
                    'rooms' => $rooms,
                    'results' => $rooms,
                    'search_term' => $searchTerm,
                    'limit' => $limit,
                    'offset' => $offset,
                    'total_results' => count($rooms),
                    'total' => (int) ($pack['total'] ?? count($rooms)),
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            echo "✅ Sent room search results for: '$searchTerm'\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Room search failed: ' . $e->getMessage());
        }
    }

    private function handleSearchUserRooms(ConnectionInterface $conn, $data)
    {
        $lookup = trim((string) ($data['user_id'] ?? $data['target_user_id'] ?? $data['search_term'] ?? $data['q'] ?? $data['query'] ?? ''));
        $viewerId = (int) ($data['viewer_id'] ?? 0);
        if ($viewerId > 0 && (string) $viewerId === $lookup) {
            // viewer_id is the searcher; keep lookup from search_term fields
        }
        if (isset($data['search_term']) || isset($data['q']) || isset($data['query'])) {
            $term = trim((string) ($data['search_term'] ?? $data['q'] ?? $data['query'] ?? ''));
            if ($term !== '') {
                $lookup = $term;
            }
        }
        if ($lookup === '') {
            $this->sendError($conn, 'Complete user_id is required');
            return;
        }
        try {
            if (!function_exists('app_search_user_rooms')) {
                require_once __DIR__ . '/app_search_helper.php';
            }
            $viewerCountry = $this->resolveViewerCountryFromPayload(is_array($data) ? $data : []);
            $pack = app_search_user_rooms($this->conn, $lookup, $viewerCountry);
            if ($pack['user'] === null) {
                $conn->send(json_encode([
                    'status' => 'error',
                    'event' => 'user_rooms:search_results',
                    'action' => 'search_user_rooms',
                    'message' => 'User not found',
                    'search_user_id' => $pack['search_user_id'],
                    'data' => ['user' => null, 'rooms' => [], 'total' => 0],
                ], JSON_UNESCAPED_UNICODE));
                return;
            }
            $conn->send(json_encode([
                'status' => 'success',
                'event' => 'user_rooms:search_results',
                'action' => 'search_user_rooms',
                'search_user_id' => $pack['search_user_id'],
                'is_in_room' => $pack['is_in_room'],
                'data' => [
                    'user' => $pack['user'],
                    'rooms' => $pack['rooms'],
                    'total' => count($pack['rooms']),
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (Exception $e) {
            $this->sendError($conn, 'Search failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle get user profile
     */
    private function handleGetUserProfile(ConnectionInterface $conn, $data) {
        $targetUserId = $data['target_user_id'] ?? null;
        $currentUserId = $data['user_id'] ?? null;
        
        if (!$targetUserId) {
            $this->sendError($conn, 'Target user ID is required');
            return;
        }
        
        try {
            $profile = $this->getUserProfileFromDatabase($targetUserId, $currentUserId);
            
            $response = [
                "event" => "user:profile",
                "data" => $profile
            ];
            
            $conn->send(json_encode($response));
            echo "✅ Sent profile for user $targetUserId to user $currentUserId\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to get profile: ' . $e->getMessage());
        }
    }

    /**
     * Handle follow user
     */
    private function handleFollowUser(ConnectionInterface $conn, $data) {
        $requestedFollowerId = isset($data['user_id']) ? (int)$data['user_id'] : null;
        $requestedFollowingId = isset($data['target_user_id']) ? (int)$data['target_user_id'] : null;
        
        if (!$requestedFollowerId || !$requestedFollowingId) {
            $this->sendError($conn, 'Both user_id and target_user_id are required');
            return;
        }
        
        if ($requestedFollowerId === $requestedFollowingId) {
            $this->sendError($conn, 'Cannot follow yourself');
            return;
        }
        
        try {
            $followerId = $this->resolveUserId($requestedFollowerId);
            $followingId = $this->resolveUserId($requestedFollowingId);

            if (!$followerId || !$followingId) {
                $this->sendError($conn, 'One or both users not found');
                return;
            }

            if ($followerId === $followingId) {
                $this->sendError($conn, 'Cannot follow yourself');
                return;
            }

            $this->conn->begin_transaction();
            
            // Check if already following
            $checkStmt = $this->conn->prepare("
                SELECT id FROM user_follows 
                WHERE follower_id = ? AND following_id = ?
            ");
            $checkStmt->bind_param("ii", $followerId, $followingId);
            $checkStmt->execute();
            
            if ($checkStmt->get_result()->num_rows > 0) {
                $this->conn->rollback();
                if (function_exists('user_follow_sync_agency_invite')) {
                    user_follow_sync_agency_invite($this->conn, $followerId, $followingId, true);
                }
                $profile = $this->getUserProfileFromDatabase($followingId, $followerId);
                $this->sendSuccess($conn, 'User followed successfully', [
                    "follower_id" => $followerId,
                    "following_id" => $followingId,
                    "target_user_id" => $requestedFollowingId,
                    "is_following" => true,
                    "profile" => $profile,
                    "timestamp" => date("Y-m-d H:i:s")
                ]);
                return;
            }
            
            // Create follow relationship
            $followStmt = $this->conn->prepare("
                INSERT INTO user_follows (follower_id, following_id, created_at) 
                VALUES (?, ?, NOW())
            ");
            $followStmt->bind_param("ii", $followerId, $followingId);
            $followStmt->execute();
            
            $followId = $followStmt->insert_id;
            
            $this->conn->commit();
            if (function_exists('user_follow_sync_agency_invite')) {
                user_follow_sync_agency_invite($this->conn, $followerId, $followingId, true);
            }
            
            // Get updated profile data
            $profile = $this->getUserProfileFromDatabase($followingId, $followerId);
            
            // Send success response
            $this->sendSuccess($conn, 'User followed successfully', [
                "follow_id" => $followId,
                "follower_id" => $followerId,
                "following_id" => $followingId,
                "target_user_id" => $requestedFollowingId,
                "is_following" => true,
                "profile" => $profile,
                "timestamp" => date("Y-m-d H:i:s")
            ]);
            
            // Notify the followed user if online
            $this->notifyUserFollowed($followingId, $followerId);
            
            echo "✅ User $followerId started following user $followingId\n";
            
        } catch (Exception $e) {
            $this->conn->rollback();
            $this->sendError($conn, 'Follow failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle unfollow user
     */
    private function handleUnfollowUser(ConnectionInterface $conn, $data) {
        $requestedFollowerId = isset($data['user_id']) ? (int)$data['user_id'] : null;
        $requestedFollowingId = isset($data['target_user_id']) ? (int)$data['target_user_id'] : null;
        
        if (!$requestedFollowerId || !$requestedFollowingId) {
            $this->sendError($conn, 'Both user_id and target_user_id are required');
            return;
        }
        
        try {
            $followerId = $this->resolveUserId($requestedFollowerId);
            $followingId = $this->resolveUserId($requestedFollowingId);

            if (!$followerId || !$followingId) {
                $this->sendError($conn, 'One or both users not found');
                return;
            }

            $this->conn->begin_transaction();
            
            // Remove follow relationship
            $unfollowStmt = $this->conn->prepare("
                DELETE FROM user_follows 
                WHERE follower_id = ? AND following_id = ?
            ");
            $unfollowStmt->bind_param("ii", $followerId, $followingId);
            $unfollowStmt->execute();
            
            if ($unfollowStmt->affected_rows === 0) {
                $this->conn->rollback();
                $profile = $this->getUserProfileFromDatabase($followingId, $followerId);
                $this->sendSuccess($conn, 'User unfollowed successfully', [
                    "follower_id" => $followerId,
                    "following_id" => $followingId,
                    "target_user_id" => $requestedFollowingId,
                    "is_following" => false,
                    "profile" => $profile,
                    "timestamp" => date("Y-m-d H:i:s")
                ]);
                return;
            }
            
            $this->conn->commit();
            if (function_exists('user_follow_sync_agency_invite')) {
                user_follow_sync_agency_invite($this->conn, $followerId, $followingId, false);
            }
            
            // Get updated profile data
            $profile = $this->getUserProfileFromDatabase($followingId, $followerId);
            
            // Send success response
            $this->sendSuccess($conn, 'User unfollowed successfully', [
                "follower_id" => $followerId,
                "following_id" => $followingId,
                "target_user_id" => $requestedFollowingId,
                "is_following" => false,
                "profile" => $profile,
                "timestamp" => date("Y-m-d H:i:s")
            ]);
            
            echo "✅ User $followerId unfollowed user $followingId\n";
            
        } catch (Exception $e) {
            $this->conn->rollback();
            $this->sendError($conn, 'Unfollow failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle get followers list
     */
    private function handleGetFollowers(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $limit = $data['limit'] ?? 50;
        $offset = $data['offset'] ?? 0;
        
        if (!$userId) {
            $this->sendError($conn, 'User ID is required');
            return;
        }
        
        try {
            $followers = $this->getUserFollowersFromDatabase($userId, $limit, $offset);
            
            $response = [
                "event" => "user:followers",
                "data" => $followers
            ];
            
            $conn->send(json_encode($response));
            echo "✅ Sent followers list to user $userId\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to get followers: ' . $e->getMessage());
        }
    }

    /**
     * Handle get following list
     */
    private function handleGetFollowing(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $limit = $data['limit'] ?? 50;
        $offset = $data['offset'] ?? 0;
        
        if (!$userId) {
            $this->sendError($conn, 'User ID is required');
            return;
        }
        
        try {
            $following = $this->getUserFollowingFromDatabase($userId, $limit, $offset);
            
            $response = [
                "event" => "user:following",
                "data" => $following
            ];
            
            $conn->send(json_encode($response));
            echo "✅ Sent following list to user $userId\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to get following: ' . $e->getMessage());
        }
    }

    /**
     * Handle check follow status
     */
    private function handleCheckFollowStatus(ConnectionInterface $conn, $data) {
        $requestedFollowerId = isset($data['user_id']) ? (int)$data['user_id'] : null;
        $requestedFollowingId = isset($data['target_user_id']) ? (int)$data['target_user_id'] : null;
        
        if (!$requestedFollowerId || !$requestedFollowingId) {
            $this->sendError($conn, 'Both user_id and target_user_id are required');
            return;
        }
        
        try {
            $followerId = $this->resolveUserId($requestedFollowerId);
            $followingId = $this->resolveUserId($requestedFollowingId);

            if (!$followerId || !$followingId) {
                $this->sendError($conn, 'One or both users not found');
                return;
            }

            $isFollowing = $this->checkFollowStatus($followerId, $followingId);
            
            $this->sendSuccess($conn, 'Follow status retrieved', [
                "follower_id" => $followerId,
                "following_id" => $followingId,
                "target_user_id" => $requestedFollowingId,
                "is_following" => $isFollowing
            ]);
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to check follow status: ' . $e->getMessage());
        }
    }

    /**
     * Handle get suggested users
     */
    private function handleGetSuggestedUsers(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $limit = $data['limit'] ?? 10;
        
        if (!$userId) {
            $this->sendError($conn, 'User ID is required');
            return;
        }
        
        try {
            $suggestedUsers = $this->getSuggestedUsersFromDatabase($userId, $limit);
            
            $response = [
                "event" => "users:suggested",
                "data" => $suggestedUsers
            ];
            
            $conn->send(json_encode($response));
            echo "✅ Sent suggested users to user $userId\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to get suggested users: ' . $e->getMessage());
        }
    }

    /**
     * Handle get online users
     */
    private function handleGetOnlineUsers(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $limit = $data['limit'] ?? 50;
        
        try {
            $onlineUsers = $this->getOnlineUsers($limit);
            
            $response = [
                "event" => "users:online",
                "data" => $onlineUsers
            ];
            
            $conn->send(json_encode($response));
            echo "✅ Sent online users list to user $userId\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to get online users: ' . $e->getMessage());
        }
    }

    /**
     * Handle update user status
     */
    private function handleUpdateUserStatus(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $status = $data['status'] ?? 'online'; // online, away, busy, offline
        
        if (!$userId) {
            $this->sendError($conn, 'User ID is required');
            return;
        }
        
        try {
            $this->updateUserOnlineStatus($userId, $status !== 'offline');
            
            $this->sendSuccess($conn, 'Status updated successfully', [
                "user_id" => $userId,
                "status" => $status,
                "timestamp" => date("Y-m-d H:i:s")
            ]);
            
            echo "✅ Updated status for user $userId to: $status\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to update status: ' . $e->getMessage());
        }
    }

    /**
     * Search users in database
     * Matches: username/name (LIKE), unique_user_id (LIKE/exact), users.id (exact),
     * and unique_id history resolve (old/deleted display IDs).
     */
    private function searchUsersInDatabase($searchTerm, $currentUserId, $limit = 20, $offset = 0) {
        if (function_exists('unique_id_normalize')) {
            $searchTerm = unique_id_normalize($searchTerm);
        } else {
            $searchTerm = trim((string) $searchTerm);
        }
        $like = '%' . $searchTerm . '%';
        $currentUserId = (int) $currentUserId;
        $limit = (int) $limit;
        $offset = (int) $offset;

        $resolvedId = 0;
        if (function_exists('unique_id_resolve_user_id') && $searchTerm !== '') {
            $resolvedId = (int) unique_id_resolve_user_id($this->conn, $searchTerm);
        }
        
        $stmt = $this->conn->prepare("
            SELECT 
                u.id,
                u.unique_user_id,
                u.username,
                u.name,
                u.profile_url,
                u.country,
                u.gender,
                u.created_at,
                uc.gold_coins,
                uc.diamond_coins,
                (SELECT COUNT(*) FROM user_follows uf1 WHERE uf1.following_id = u.id) as followers_count,
                (SELECT COUNT(*) FROM user_follows uf2 WHERE uf2.follower_id = u.id) as following_count,
                CASE 
                    WHEN uf.id IS NOT NULL THEN 1 
                    ELSE 0 
                END as is_following,
                CASE 
                    WHEN uf2.id IS NOT NULL THEN 1 
                    ELSE 0 
                END as is_followed_by
            FROM users u
            LEFT JOIN user_coins uc ON u.id = uc.user_id
            LEFT JOIN user_follows uf ON uf.follower_id = ? AND uf.following_id = u.id
            LEFT JOIN user_follows uf2 ON uf2.follower_id = u.id AND uf2.following_id = ?
            WHERE (
                    u.username LIKE ?
                    OR u.name LIKE ?
                    OR CAST(u.unique_user_id AS CHAR) LIKE ?
                    OR CAST(u.id AS CHAR) = ?
                    OR (? > 0 AND u.id = ?)
                )
                AND (u.id != ? OR (? > 0 AND u.id = ?))
            ORDER BY 
                CASE 
                    WHEN CAST(u.id AS CHAR) = ? THEN 0
                    WHEN (? > 0 AND u.id = ?) THEN 0
                    WHEN CAST(u.unique_user_id AS CHAR) = ? THEN 0
                    WHEN u.username LIKE ? THEN 1 
                    WHEN u.name LIKE ? THEN 2 
                    ELSE 3 
                END,
                followers_count DESC
            LIMIT ? OFFSET ?
        ");
        
        // 19 binds matching the SQL placeholders above
        $stmt->bind_param(
            "iissssiiiiisiisssii",
            $currentUserId,
            $currentUserId,
            $like,
            $like,
            $like,
            $searchTerm,
            $resolvedId,
            $resolvedId,
            $currentUserId,
            $resolvedId,
            $resolvedId,
            $searchTerm,
            $resolvedId,
            $resolvedId,
            $searchTerm,
            $like,
            $like,
            $limit,
            $offset
        );
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $users = [];
        while ($user = $result->fetch_assoc()) {
            $users[] = unique_id_with_display_fields([
                "id" => (int)$user['id'],
                "unique_user_id" => $user['unique_user_id'] ?? '',
                "username" => $user['username'] ?? '',
                "name" => $user['name'] ?? '',
                "profile_url" => $user['profile_url'] ? 
                    (strpos($user['profile_url'], 'http') === 0 ? $user['profile_url'] : 'https://swanstarvoice.online/' . $user['profile_url']) : '',
                "country" => $user['country'] ?? '',
                "gender" => $user['gender'] ?? '',
                "gold_coins" => $user['gold_coins'] ?? '0.00',
                "diamond_coins" => $user['diamond_coins'] ?? '0.00',
                "followers_count" => (int)$user['followers_count'],
                "following_count" => (int)$user['following_count'],
                "is_following" => (bool)$user['is_following'],
                "is_followed_by" => (bool)$user['is_followed_by'],
                "is_online" => $this->isUserOnline($user['id']),
                "created_at" => $user['created_at'] ?? ''
            ], $this->conn);
        }
        
        $stmt->close();
        
        return [
            "status" => "success",
            "message" => "Search completed",
            "data" => [
                "search_term" => $searchTerm,
                "results" => $users,
                "total_results" => count($users),
                "limit" => $limit,
                "offset" => $offset
            ]
        ];
    }

    /**
     * Get user profile from database
     */
    private function getUserProfileFromDatabase($targetUserId, $currentUserId = null) {
        $stmt = $this->conn->prepare("
            SELECT 
                u.id,
                u.unique_user_id,
                u.username,
                u.name,
                u.profile_url,
                u.country,
                u.gender,
                u.email,
                u.phone,
                u.dob,
                u.created_at,
                uc.gold_coins,
                uc.diamond_coins,
                (SELECT COUNT(*) FROM user_follows WHERE following_id = u.id) as followers_count,
                (SELECT COUNT(*) FROM user_follows WHERE follower_id = u.id) as following_count,
                CASE 
                    WHEN ? IS NOT NULL AND uf.id IS NOT NULL THEN 1 
                    ELSE 0 
                END as is_following,
                CASE 
                    WHEN ? IS NOT NULL AND uf2.id IS NOT NULL THEN 1 
                    ELSE 0 
                END as is_followed_by
            FROM users u
            LEFT JOIN user_coins uc ON u.id = uc.user_id
            LEFT JOIN user_follows uf ON uf.follower_id = ? AND uf.following_id = u.id
            LEFT JOIN user_follows uf2 ON uf2.follower_id = u.id AND uf2.following_id = ?
            WHERE u.id = ?
        ");
        
        $stmt->bind_param("iiiii", 
            $currentUserId, $currentUserId,
            $currentUserId, $currentUserId,
            $targetUserId
        );
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception('User not found');
        }
        
        $user = $result->fetch_assoc();
        $stmt->close();
        
        return [
            "status" => "success",
            "message" => "Profile retrieved successfully",
            "data" => unique_id_with_display_fields([
                "id" => (int)$user['id'],
                "unique_user_id" => $user['unique_user_id'] ?? '',
                "username" => $user['username'] ?? '',
                "name" => $user['name'] ?? '',
                "profile_url" => $user['profile_url'] ? 
                    (strpos($user['profile_url'], 'http') === 0 ? $user['profile_url'] : 'https://swanstarvoice.online/' . $user['profile_url']) : '',
                "country" => $user['country'] ?? '',
                "gender" => $user['gender'] ?? '',
                "email" => $user['email'] ?? '',
                "phone" => $user['phone'] ?? '',
                "dob" => $user['dob'] ?? '',
                "gold_coins" => $user['gold_coins'] ?? '0.00',
                "diamond_coins" => $user['diamond_coins'] ?? '0.00',
                "followers_count" => (int)$user['followers_count'],
                "following_count" => (int)$user['following_count'],
                "is_following" => (bool)$user['is_following'],
                "is_followed_by" => (bool)$user['is_followed_by'],
                "is_online" => $this->isUserOnline($targetUserId),
                "created_at" => $user['created_at'] ?? ''
            ], $this->conn)
        ];
    }

    /**
     * Get user followers from database
     */
    private function getUserFollowersFromDatabase($userId, $limit = 50, $offset = 0) {
        $stmt = $this->conn->prepare("
            SELECT 
                u.id,
                u.unique_user_id,
                u.username,
                u.name,
                u.profile_url,
                u.country,
                u.created_at
            FROM user_follows uf
            JOIN users u ON uf.follower_id = u.id
            WHERE uf.following_id = ?
            ORDER BY uf.created_at DESC
            LIMIT ? OFFSET ?
        ");
        
        $stmt->bind_param("iii", $userId, $limit, $offset);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $followers = [];
        while ($follower = $result->fetch_assoc()) {
            $followers[] = unique_id_with_display_fields([
                "id" => (int)$follower['id'],
                "unique_user_id" => $follower['unique_user_id'] ?? '',
                "username" => $follower['username'] ?? '',
                "name" => $follower['name'] ?? '',
                "profile_url" => $follower['profile_url'] ? 
                    (strpos($follower['profile_url'], 'http') === 0 ? $follower['profile_url'] : 'https://swanstarvoice.online/' . $follower['profile_url']) : '',
                "country" => $follower['country'] ?? '',
                "is_online" => $this->isUserOnline($follower['id']),
                "followed_at" => $follower['created_at'] ?? ''
            ], $this->conn);
        }
        
        $stmt->close();
        
        // Get total count
        $countStmt = $this->conn->prepare("
            SELECT COUNT(*) as total FROM user_follows WHERE following_id = ?
        ");
        $countStmt->bind_param("i", $userId);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $total = $countResult->fetch_assoc()['total'];
        $countStmt->close();
        
        return [
            "status" => "success",
            "message" => "Followers retrieved successfully",
            "data" => [
                "followers" => $followers,
                "total_followers" => (int)$total,
                "limit" => $limit,
                "offset" => $offset
            ]
        ];
    }

    /**
     * Get user following from database
     */
    private function getUserFollowingFromDatabase($userId, $limit = 50, $offset = 0) {
        $stmt = $this->conn->prepare("
            SELECT 
                u.id,
                u.unique_user_id,
                u.username,
                u.name,
                u.profile_url,
                u.country,
                u.created_at
            FROM user_follows uf
            JOIN users u ON uf.following_id = u.id
            WHERE uf.follower_id = ?
            ORDER BY uf.created_at DESC
            LIMIT ? OFFSET ?
        ");
        
        $stmt->bind_param("iii", $userId, $limit, $offset);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $following = [];
        while ($followed = $result->fetch_assoc()) {
            $following[] = unique_id_with_display_fields([
                "id" => (int)$followed['id'],
                "unique_user_id" => $followed['unique_user_id'] ?? '',
                "username" => $followed['username'] ?? '',
                "name" => $followed['name'] ?? '',
                "profile_url" => $followed['profile_url'] ? 
                    (strpos($followed['profile_url'], 'http') === 0 ? $followed['profile_url'] : 'https://swanstarvoice.online/' . $followed['profile_url']) : '',
                "country" => $followed['country'] ?? '',
                "is_online" => $this->isUserOnline($followed['id']),
                "followed_at" => $followed['created_at'] ?? ''
            ], $this->conn);
        }
        
        $stmt->close();
        
        // Get total count
        $countStmt = $this->conn->prepare("
            SELECT COUNT(*) as total FROM user_follows WHERE follower_id = ?
        ");
        $countStmt->bind_param("i", $userId);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $total = $countResult->fetch_assoc()['total'];
        $countStmt->close();
        
        return [
            "status" => "success",
            "message" => "Following retrieved successfully",
            "data" => [
                "following" => $following,
                "total_following" => (int)$total,
                "limit" => $limit,
                "offset" => $offset
            ]
        ];
    }

    /**
     * Get suggested users from database
     */
    private function getSuggestedUsersFromDatabase($userId, $limit = 10) {
        $stmt = $this->conn->prepare("
            SELECT 
                u.id,
                u.unique_user_id,
                u.username,
                u.name,
                u.profile_url,
                u.country,
                u.created_at,
                (SELECT COUNT(*) FROM user_follows WHERE following_id = u.id) as followers_count
            FROM users u
            WHERE u.id != ? 
                AND u.id NOT IN (
                    SELECT following_id FROM user_follows WHERE follower_id = ?
                )
            ORDER BY followers_count DESC, RAND()
            LIMIT ?
        ");
        
        $stmt->bind_param("iii", $userId, $userId, $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $suggestedUsers = [];
        while ($user = $result->fetch_assoc()) {
            $suggestedUsers[] = unique_id_with_display_fields([
                "id" => (int)$user['id'],
                "unique_user_id" => $user['unique_user_id'] ?? '',
                "username" => $user['username'] ?? '',
                "name" => $user['name'] ?? '',
                "profile_url" => $user['profile_url'] ? 
                    (strpos($user['profile_url'], 'http') === 0 ? $user['profile_url'] : 'https://swanstarvoice.online/' . $user['profile_url']) : '',
                "country" => $user['country'] ?? '',
                "followers_count" => (int)$user['followers_count'],
                "is_online" => $this->isUserOnline($user['id'])
            ], $this->conn);
        }
        
        $stmt->close();
        
        return [
            "status" => "success",
            "message" => "Suggested users retrieved",
            "data" => [
                "suggested_users" => $suggestedUsers
            ]
        ];
    }

    /**
     * Get online users
     */
    private function getOnlineUsers($limit = 50) {
        $onlineUsers = [];
        
        foreach ($this->userConnections as $connId => $userInfo) {
            if (count($onlineUsers) >= $limit) break;
            
            $onlineUsers[] = [
                "id" => $userInfo['user_id'],
                "username" => $userInfo['username'] ?? '',
                "name" => $userInfo['user_name'] ?? '',
                "profile_url" => $userInfo['profile_url'] ?? ''
            ];
        }
        
        return [
            "status" => "success",
            "message" => "Online users retrieved",
            "data" => [
                "online_users" => $onlineUsers,
                "total_online" => count($onlineUsers)
            ]
        ];
    }

    /**
     * Resolve either the database user id or the public/display unique_user_id.
     */
    private function resolveUserId($userId) {
        return user_follow_resolve_id($this->conn, $userId);
    }

    /**
     * Check if user is following another user
     */
    private function checkFollowStatus($followerId, $followingId) {
        $stmt = $this->conn->prepare("
            SELECT id FROM user_follows 
            WHERE follower_id = ? AND following_id = ?
        ");
        $stmt->bind_param("ii", $followerId, $followingId);
        $stmt->execute();
        $result = $stmt->get_result();
        $isFollowing = $result->num_rows > 0;
        $stmt->close();
        
        return $isFollowing;
    }

    /**
     * Check if user is online
     */
    private function isUserOnline($userId) {
        foreach ($this->userConnections as $userInfo) {
            if ($userInfo['user_id'] == $userId) {
                return true;
            }
        }
        return false;
    }

    /**
     * Update user online status
     */
    private function updateUserOnlineStatus($userId, $isOnline) {
        // You can implement this to update a dedicated online_status table
        // For now, we're using the connection tracking
        return true;
    }

    /**
     * Notify user when they are followed
     */
    private function notifyUserFollowed($targetUserId, $followerId) {
        // Find the target user's connection
        foreach ($this->userConnections as $connId => $userInfo) {
            if ($userInfo['user_id'] == $targetUserId) {
                try {
                    // Get follower info
                    $followerStmt = $this->conn->prepare("
                        SELECT username, name, profile_url FROM users WHERE id = ?
                    ");
                    $followerStmt->bind_param("i", $followerId);
                    $followerStmt->execute();
                    $followerResult = $followerStmt->get_result();
                    
                    if ($followerResult->num_rows > 0) {
                        $follower = $followerResult->fetch_assoc();
                        
                        $notification = [
                            "event" => "user:followed_you",
                            "data" => [
                                "follower_id" => $followerId,
                                "follower_username" => $follower['username'],
                                "follower_name" => $follower['name'],
                                "follower_profile_url" => $follower['profile_url'],
                                "timestamp" => date("Y-m-d H:i:s")
                            ]
                        ];
                        
                        $userInfo['connection']->send(json_encode($notification));
                        echo "📢 Notified user $targetUserId about new follower: $followerId\n";
                    }
                    
                    $followerStmt->close();
                } catch (Exception $e) {
                    echo "❌ Error notifying user: " . $e->getMessage() . "\n";
                }
                break;
            }
        }
    }

    /**
     * Send initial user data when connection opens
     */
    private function sendInitialUserData(ConnectionInterface $conn, $userId) {
        try {
            // Get user's basic stats
            $profile = $this->getUserProfileFromDatabase($userId, $userId);
            
            $initialData = [
                "event" => "user:initial_data",
                "data" => $profile
            ];
            
            $conn->send(json_encode($initialData));
            echo "✅ Sent initial data to user $userId\n";
            
        } catch (Exception $e) {
            echo "❌ Error sending initial data: " . $e->getMessage() . "\n";
        }
    }

    /**
     * Chat inbox list when client uses search WebSocket for get_chatrooms.
     */
    private function handleGetChatrooms(ConnectionInterface $conn, array $data): void
    {
        $userId = (int) ($data['user_id'] ?? 0);
        if ($userId <= 0) {
            $this->sendError($conn, 'user_id is required');
            return;
        }

        require_once __DIR__ . '/chat_realtime_helper.php';

        try {
            $result = chat_list_inbox_for_user($this->conn, $userId);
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
            echo "✅ Sent chatrooms list to user $resolvedUserId via search socket\n";
        } catch (Throwable $e) {
            $this->sendError($conn, 'Failed to fetch chatrooms: ' . $e->getMessage());
        }
    }

    /**
     * Get unique connection ID
     */
    private function getConnectionId(ConnectionInterface $conn) {
        return spl_object_hash($conn);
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

// 🚀 Start WebSocket Server
echo "🚀 Starting User Search & Follow WebSocket Server...\n";

require_once __DIR__ . '/websocket_keepalive_helper.php';
require_once __DIR__ . '/backend_gate.php';

$port = (int) (getenv('USER_SEARCH_WS_PORT') ?: 8087);
$userSearchWs = new UserSearchWebSocket();
$userSearchGate = new BackendGateWs($userSearchWs);

$server = IoServer::factory(
    new HttpServer(
        new WsServer($userSearchGate)
    ),
    $port
);

backend_gate_arm($server, $userSearchGate);
ws_register_keepalive($server, $userSearchWs, 45.0);

echo "✅ User Search & Follow WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "💡 Make sure to allow port $port in your firewall\n";
echo "💓 Keepalive ping: every 45s\n";

$server->run();
?>
















