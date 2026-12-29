<?php
/**
 * POSTS SYSTEM WEBSOCKET SERVER
 * Real-time posts, likes, and comments with WebSocket
 */

require_once 'vendor/autoload.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/posts_moment_helpers.php';
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

if (!function_exists('getFullUrl')) {
    /**
     * Get full absolute URL for a path.
     * Guarantees a valid https:// URL without throwing or crashing on missing local files.
     */
    function getFullUrl($path)
    {
        if ($path === null) {
            return null;
        }
        $path = trim((string) $path);
        if ($path === '' || strtolower($path) === 'null') {
            return null;
        }
        // If already an absolute http/https URL, ensure HTTPS
        if (preg_match('#^https?://#i', $path)) {
            if (stripos($path, 'http://') === 0) {
                return 'https://' . substr($path, 7);
            }
            return $path;
        }
        // Normalize relative path
        $cleanPath = ltrim(str_replace('\\', '/', $path), '/');

        // Use shaheen_public_url / mobile_absolutize_url if available
        if (!function_exists('shaheen_public_url')) {
            if (is_file(__DIR__ . '/shaheen_public_url.php')) {
                @require_once __DIR__ . '/shaheen_public_url.php';
            }
        }
        if (function_exists('shaheen_public_url')) {
            try {
                $url = shaheen_public_url($cleanPath);
                if (is_string($url) && $url !== '') {
                    if (stripos($url, 'http://') === 0) {
                        return 'https://' . substr($url, 7);
                    }
                    return $url;
                }
            } catch (\Throwable $e) {
                // fallback below
            }
        }

        if (!function_exists('mobile_absolutize_url')) {
            if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
                @require_once __DIR__ . '/mobile_api_compat_helper.php';
            }
        }
        if (function_exists('mobile_absolutize_url')) {
            try {
                $url = mobile_absolutize_url($cleanPath);
                if (is_string($url) && $url !== '') {
                    if (stripos($url, 'http://') === 0) {
                        return 'https://' . substr($url, 7);
                    }
                    return $url;
                }
            } catch (\Throwable $e) {
                // fallback below
            }
        }

        $base = getenv('APP_BASE_URL') ?: 'https://swanstarvoice.online';
        $base = rtrim($base, '/');
        return $base . '/' . $cleanPath;
    }
}

class PostsWebSocket implements MessageComponentInterface
{
    public $clients;
    protected $userConnections;
    protected $db;
    protected $lastAction = '';
    protected $lastDbPing = 0;

    public function __construct()
    {
        $this->clients = new \SplObjectStorage;
        $this->userConnections = [];

        // Initialize database connection
        $this->initializeDatabase();
        if ($this->db) {
            try {
                posts_moment_ensure_schema($this->db);
            } catch (\Throwable $e) {
                echo "⚠️ Schema check warning: " . $e->getMessage() . "\n";
            }
        }

        $port = (int) (getenv('POSTS_WS_PORT') ?: 58079);
        echo "📱 Posts WebSocket Server Initialized\n";
        echo "📡 Listening port configured: $port\n";
        echo "🗄️ Database ready\n";
        echo "💬 Posts, likes, comments - REAL-TIME ENABLED\n";
    }

    /**
     * Send keepalive ping to all active clients (called by ws_register_keepalive timer)
     */
    public function sendKeepaliveToAll(): void
    {
        if (!$this->clients || $this->clients->count() === 0) {
            return;
        }
        $payload = json_encode([
            'event' => 'ping',
            'action' => 'ping',
            'timestamp' => time(),
        ]);
        foreach ($this->clients as $client) {
            try {
                $client->send($payload);
            } catch (\Throwable $e) {
                // Stale connection handled by Ratchet
            }
        }
    }

    /**
     * Initialize database connection
     */
    /**
     * Save base64 encoded file
     */
    // private function saveBase64File($base64String, $subDir = 'posts') {
    //     try {
    //         if (preg_match('/^data:(\w+\/\w+);base64,/', $base64String, $type)) {
    //             $data = substr($base64String, strpos($base64String, ',') + 1);
    //             $mimeType = strtolower($type[1]);

    //             $extension = 'png';
    //             if (strpos($mimeType, 'jpeg') !== false) $extension = 'jpg';
    //             else if (strpos($mimeType, 'gif') !== false) $extension = 'gif';
    //             else if (strpos($mimeType, 'mp4') !== false) $extension = 'mp4';

    //             $data = base64_decode($data);
    //             if ($data === false) return null;
    //         } else {
    //             return null;
    //         }

    //         $fileName = 'media_' . time() . '_' . uniqid() . '.' . $extension;
    //         $uploadDir = __DIR__ . '/uploads/' . $subDir . '/';

    //         if (!is_dir($uploadDir)) {
    //             mkdir($uploadDir, 0777, true);
    //         }

    //         $filePath = $uploadDir . $fileName;
    //         file_put_contents($filePath, $data);

    //         return 'uploads/' . $subDir . '/' . $fileName;

    //     } catch (Exception $e) {
    //         echo "❌ Base64 save error: " . $e->getMessage() . PHP_EOL;
    //         return null;
    //     }
    // }
    private function initializeDatabase(): bool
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

            $this->db->set_charset('utf8mb4');
            @$this->db->query("SET SESSION wait_timeout=28800");
            @$this->db->query("SET SESSION interactive_timeout=28800");
            @$this->db->query("SET SESSION net_read_timeout=30");
            @$this->db->query("SET SESSION net_write_timeout=30");

            echo "✅ Database connection established\n";
            return true;
        } catch (\Throwable $e) {
            echo "❌ Exception in initializeDatabase: " . $e->getMessage() . "\n";
            $this->db = null;
            return false;
        }
    }

    /**
     * Check if DB is alive, if not, reconnect (throttled to every 30 seconds)
     */
    private function checkDatabaseConnection(): void
    {
        try {
            $now = time();
            if ($this->db && ($now - $this->lastDbPing) < 30) {
                return;
            }

            if (!$this->db) {
                echo "⚠️ Database connection missing. Reconnecting...\n";
                $this->initializeDatabase();
                $this->lastDbPing = $now;
                return;
            }

            if (!@$this->db->ping()) {
                echo "⚠️ Database connection lost. Reconnecting...\n";
                $this->initializeDatabase();
            }
            $this->lastDbPing = $now;
        } catch (\Throwable $e) {
            echo "❌ Database connection check failed: " . $e->getMessage() . "\n";
            try {
                $this->initializeDatabase();
            } catch (\Throwable $reconnectError) {
                echo "❌ Failed to reconnect to database: " . $reconnectError->getMessage() . "\n";
            }
        }
    }


    /**
     * Save base64 encoded file
     */
    private function saveBase64File($base64String, $subDir = 'posts')
    {
        try {
            // Check if it's a base64 string
            if (preg_match('/^data:(\w+\/\w+);base64,/', $base64String, $type)) {
                $data = substr($base64String, strpos($base64String, ',') + 1);
                $mimeType = strtolower($type[1]); // e.g. image/png

                $extension = 'png';
                if (strpos($mimeType, 'image/jpeg') !== false || strpos($mimeType, 'image/jpg') !== false)
                    $extension = 'jpg';
                else if (strpos($mimeType, 'image/gif') !== false)
                    $extension = 'gif';
                else if (strpos($mimeType, 'video/mp4') !== false)
                    $extension = 'mp4';

                $data = base64_decode($data);
                if ($data === false)
                    return null;
            } else {
                return null;
            }

            $fileName = 'media_' . time() . '_' . uniqid() . '.' . $extension;
            $uploadDir = 'uploads/' . $subDir . '/';

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $filePath = $uploadDir . $fileName;
            file_put_contents($filePath, $data);

            return $filePath;
        } catch (Exception $e) {
            echo "❌ Error saving base64 file: " . $e->getMessage() . "\n";
            return null;
        }
    }

    /**
     * Get user info from database
     */
    private function getUserInfo($userId)
    {
        try {
            if (!$this->db) {
                $this->checkDatabaseConnection();
                if (!$this->db) {
                    return null;
                }
            }
            $internalId = posts_moment_resolve_user_id($this->db, $userId);
            if ($internalId <= 0) {
                return null;
            }
            $query = "SELECT id, username, name, profile_url, email, country 
                      FROM users 
                      WHERE id = ?
                      LIMIT 1";

            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                echo "❌ Database prepare error: " . $this->db->error . "\n";
                return null;
            }

            $stmt->bind_param("i", $internalId);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows > 0) {
                $user = $result->fetch_assoc();
                $stmt->close();
                $country = trim((string) ($user['country'] ?? ''));
                return [
                    'id' => (int) $user['id'],
                    'username' => $user['username'] ?? $user['name'] ?? "User",
                    'name' => $user['name'] ?? $user['username'] ?? "User",
                    'profile_url' => posts_moment_https_url($user['profile_url'] ?? null, true),
                    'email' => $user['email'] ?? null,
                    'country' => $country,
                    'country_code' => posts_moment_country_code($country),
                ];
            }
            if ($stmt) {
                $stmt->close();
            }
            return null;
        } catch (\Throwable $e) {
            echo "❌ Error in getUserInfo($userId): " . $e->getMessage() . "\n";
            return null;
        }
    }

    /**
     * Get post info from database
     */
    private function getPostInfo($postId, $conn = null, $viewerId = 0)
    {
        try {
            if (!$this->db) {
                $this->checkDatabaseConnection();
                if (!$this->db) {
                    return null;
                }
            }
            $postId = (int) $postId;
            $query = "SELECT p.*, u.username, u.name, u.profile_url,
                             p.country AS post_country, p.country_code AS post_country_code
                      FROM user_posts p
                      LEFT JOIN users u ON u.id = p.user_id
                      WHERE p.id = ? AND p.is_active = 1
                      LIMIT 1";

            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                return null;
            }

            $stmt->bind_param("i", $postId);
            $stmt->execute();
            $result = $stmt->get_result();

            if (!$result || $result->num_rows === 0) {
                $stmt->close();
                return null;
            }
            $post = $result->fetch_assoc();
            $stmt->close();

            if ($viewerId <= 0 && $conn !== null && isset($this->userConnections[spl_object_hash($conn)])) {
                $viewerId = posts_moment_resolve_user_id(
                    $this->db,
                    $this->userConnections[spl_object_hash($conn)]['user_id'] ?? 0
                );
            }
            $counts = posts_moment_counts($this->db, $postId, (int) $viewerId);
            $post['likes_count_live'] = $counts['likes'];
            $post['comments_count_live'] = $counts['comments'];
            return posts_moment_format_post($post, $counts['liked']);
        } catch (\Throwable $e) {
            echo "❌ Error in getPostInfo: " . $e->getMessage() . "\n";
            return null;
        }
    }

    public function onOpen(ConnectionInterface $conn)
    {
        try {
            $this->checkDatabaseConnection();
            $this->clients->attach($conn);
            $connId = spl_object_hash($conn);

            echo "🔗 New connection: {$connId}\n";

            // Extract URL parameters safely
            $queryParams = [];
            try {
                if (isset($conn->httpRequest) && is_object($conn->httpRequest) && method_exists($conn->httpRequest, 'getUri')) {
                    $queryString = $conn->httpRequest->getUri()->getQuery();
                    parse_str($queryString, $queryParams);
                }
            } catch (\Throwable $e) {
                echo "⚠️ Error parsing query params on connect: " . $e->getMessage() . "\n";
            }

            $userId = $queryParams['user_id'] ?? $queryParams['userId'] ?? $queryParams['unique_user_id'] ?? null;

            if ($userId) {
                try {
                    $userInfo = $this->getUserInfo($userId);

                    if ($userInfo) {
                        $this->userConnections[$connId] = [
                            'user_id' => (int) $userInfo['id'],
                            'username' => $userInfo['username'],
                            'name' => $userInfo['name'],
                            'profile_url' => $userInfo['profile_url'],
                            'country' => $userInfo['country'] ?? '',
                            'country_code' => $userInfo['country_code'] ?? '',
                            'connection' => $conn
                        ];

                        echo "✅ User {$userInfo['username']} ($userId) connected to posts server\n";

                        // Send initial feed guarded so connection is preserved if feed fails
                        try {
                            $this->sendInitialFeed($conn, $userId);
                        } catch (\Throwable $feedErr) {
                            echo "⚠️ Error sending initial feed to user $userId: " . $feedErr->getMessage() . "\n";
                        }
                    }
                } catch (\Throwable $userErr) {
                    echo "⚠️ Error loading user info for $userId on connect: " . $userErr->getMessage() . "\n";
                }
            }
        } catch (\Throwable $e) {
            echo "❌ Fatal caught in onOpen: " . $e->getMessage() . "\n";
        }
    }

    public function onMessage(ConnectionInterface $from, $msg)
    {
        $this->checkDatabaseConnection();

        try {
            $data = json_decode($msg, true);

            if (!$data || !isset($data['action'])) {
                $this->sendError($from, 'Invalid message format');
                return;
            }

            $action = $data['action'];
            $this->lastAction = $action;

            echo "📨 Action: $action\n";

            switch ($action) {
                case 'ping':
                    $from->send(json_encode([
                        'event' => 'pong',
                        'action' => 'pong',
                        'timestamp' => time()
                    ]));
                    break;

                case 'create_post':
                    $this->handleCreatePost($from, $data);
                    break;

                case 'get_feed':
                    $this->handleGetFeed($from, $data);
                    break;

                case 'get_user_posts':
                    $this->handleGetUserPosts($from, $data);
                    break;

                case 'get_post':
                    $this->handleGetPost($from, $data);
                    break;

                case 'like_post':
                    $this->handleLikePost($from, $data);
                    break;

                case 'unlike_post':
                    $this->handleUnlikePost($from, $data);
                    break;

                case 'add_comment':
                    $this->handleAddComment($from, $data);
                    break;

                case 'get_comments':
                    $this->handleGetComments($from, $data);
                    break;

                case 'delete_post':
                    $this->handleDeletePost($from, $data);
                    break;

                case 'search_posts':
                    $this->handleSearchPosts($from, $data);
                    break;

                case 'get_trending_posts':
                    $this->handleGetTrendingPosts($from, $data);
                    break;

                default:
                    $this->sendError($from, 'Unknown action: ' . $action);
            }
        } catch (\Throwable $e) {
            echo "❌ Error processing message: " . $e->getMessage() . "\n";
            $this->sendError($from, 'Error: ' . $e->getMessage());
        }
    }

    /**
     * Handle creating a new post
     */
    // private function handleCreatePost(ConnectionInterface $conn, $data) {
    //     $userId = $data['user_id'] ?? null;
    //     $caption = $data['caption'] ?? '';
    //     $mediaUrl = $data['media_url'] ?? null;
    //     $mediaType = $data['media_type'] ?? 'text';
    //     $visibility = $data['visibility'] ?? 'public';
    //     $hashtags = $data['hashtags'] ?? [];

    //     if (!$userId) {
    //         $this->sendError($conn, 'User ID is required');
    //         return;
    //     }

    //     if (empty($caption) && empty($mediaUrl)) {
    //         $this->sendError($conn, 'Post must have caption or media');
    //         return;
    //     }

    //     // Get user info
    //     $userInfo = $this->getUserInfo($userId);
    //     if (!$userInfo) {
    //         $this->sendError($conn, 'User not found');
    //         return;
    //     }

    //     // Handle media_url
    //     if ($mediaUrl) {
    //         // 1. Check if it's a local Android path (ERROR)
    //         if (strpos($mediaUrl, '/data/user/') !== false || strpos($mediaUrl, '/storage/emulated/') !== false) {
    //             $this->sendError($conn, 'Invalid media path. Please send image as base64 string.');
    //             return;
    //         }

    //         // 2. Check if it's base64 data
    //         if (strpos($mediaUrl, 'data:') === 0 && strpos($mediaUrl, ';base64,') !== false) {
    //             $savedPath = $this->saveBase64File($mediaUrl);
    //             if ($savedPath) {
    //                 $mediaUrl = $savedPath;
    //             } else {
    //                 $this->sendError($conn, 'Failed to process image data');
    //                 return;
    //             }
    //         }
    //     }

    //     try {
    //         // Insert post
    //         $query = "INSERT INTO user_posts (user_id, caption, media_url, media_type, visibility) 
    //                   VALUES (?, ?, ?, ?, ?)";

    //         $stmt = $this->db->prepare($query);
    //         if (!$stmt) {
    //             $this->sendError($conn, 'Database error');
    //             return;
    //         }

    //         $stmt->bind_param("issss", $userId, $caption, $mediaUrl, $mediaType, $visibility);
    //         $stmt->execute();
    //         $postId = $stmt->insert_id;
    //         $stmt->close();

    //         // Save hashtags
    //         if (!empty($hashtags) && is_array($hashtags)) {
    //             foreach ($hashtags as $hashtag) {
    //                 $hashtag = trim($hashtag);
    //                 if (!empty($hashtag)) {
    //                     $tagStmt = $this->db->prepare("INSERT INTO post_hashtags (post_id, hashtag) VALUES (?, ?)");
    //                     $tagStmt->bind_param("is", $postId, $hashtag);
    //                     $tagStmt->execute();
    //                     $tagStmt->close();
    //                 }
    //             }
    //         }

    //         // Get complete post info
    //         $postInfo = $this->getPostInfo($postId);

    //         // ✅ BROADCAST new post to ALL connected users (for public posts)
    //         if ($visibility === 'public') {
    //             $this->broadcastToAll([
    //                 'event' => 'post:created',
    //                 'data' => $postInfo
    //             ]);
    //         }

    //         $this->sendSuccess($conn, 'Post created successfully', [
    //             'post_id' => $postId,
    //             'post' => $postInfo
    //         ]);

    //         echo "📝 New post created by {$userInfo['username']}: ID $postId\n";

    //     } catch (Exception $e) {
    //         $this->sendError($conn, 'Error creating post: ' . $e->getMessage());
    //     }
    // }
    /**
     * Handle creating a new post
     */
    private function handleCreatePost(ConnectionInterface $conn, $data)
    {
        posts_moment_ensure_schema($this->db);
        $userId = posts_moment_resolve_user_id($this->db, $data['user_id'] ?? 0);
        $caption = trim((string) ($data['caption'] ?? ''));
        if (function_exists('mb_substr')) {
            $caption = mb_substr($caption, 0, 1000);
        } else {
            $caption = substr($caption, 0, 1000);
        }
        $mediaUrl = $data['media_url'] ?? null;
        $mediaType = strtolower(trim((string) ($data['media_type'] ?? '')));
        $visibility = $data['visibility'] ?? 'public';
        $hashtags = $data['hashtags'] ?? [];
        $duration = (float) ($data['duration'] ?? $data['video_duration'] ?? 0);
        if ($duration > 1000) {
            $duration = $duration / 1000;
        }

        if ($userId <= 0) {
            $this->sendError($conn, 'User ID is required');
            return;
        }

        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            return;
        }

        $finalMediaUrl = $mediaUrl;
        if ($mediaUrl && (strpos((string) $mediaUrl, '/data/user/') !== false || strpos((string) $mediaUrl, '/storage/emulated/') !== false)) {
            $this->sendError($conn, 'Invalid media path. Upload media and send a public https URL or base64 data URI.');
            return;
        }
        if ($mediaUrl && strpos((string) $mediaUrl, 'data:') === 0 && strpos((string) $mediaUrl, ';base64,') !== false) {
            $savedPath = $this->saveBase64File($mediaUrl);
            if ($savedPath) {
                $finalMediaUrl = $savedPath;
            } else {
                $this->sendError($conn, 'Failed to process media data');
                return;
            }
        }

        if ($mediaType === '' && $finalMediaUrl) {
            $lower = strtolower((string) $finalMediaUrl);
            if (preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/', $lower) || strpos($lower, 'video') !== false) {
                $mediaType = 'video';
            } else {
                $mediaType = 'image';
            }
        }

        if (!posts_moment_has_media(is_string($finalMediaUrl) ? $finalMediaUrl : null, $mediaType)) {
            $this->sendError($conn, 'A post must include an image or video. Text-only posts are not allowed');
            return;
        }

        if ($mediaType === 'video') {
            if ($duration <= 0) {
                $this->sendError($conn, 'Video duration is required');
                return;
            }
            if ($duration > 15) {
                $this->sendError($conn, 'Videos must be 15 seconds or shorter');
                return;
            }
        }

        $country = trim((string) ($data['country'] ?? $userInfo['country'] ?? ''));
        $countryCode = strtoupper(trim((string) ($data['country_code'] ?? '')));
        if ($countryCode === '') {
            $countryCode = posts_moment_country_code($country);
        }
        if ($country === '') {
            $country = $countryCode;
        }

        $httpsMedia = posts_moment_https_url($finalMediaUrl, false);
        if (!$httpsMedia) {
            $this->sendError($conn, 'media_url must be a public https URL');
            return;
        }

        try {
            $query = "INSERT INTO user_posts (user_id, caption, media_url, media_type, visibility, country, country_code, duration, created_at)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                $this->sendError($conn, 'Database error');
                return;
            }
            $internalId = (int) $userInfo['id'];
            $stmt->bind_param("issssssd", $internalId, $caption, $finalMediaUrl, $mediaType, $visibility, $country, $countryCode, $duration);
            $stmt->execute();
            $postId = $stmt->insert_id;
            $stmt->close();

            if (!empty($hashtags) && is_array($hashtags)) {
                foreach ($hashtags as $hashtag) {
                    $hashtag = trim((string) $hashtag);
                    if ($hashtag !== '') {
                        $tagStmt = $this->db->prepare("INSERT INTO post_hashtags (post_id, hashtag) VALUES (?, ?)");
                        $tagStmt->bind_param("is", $postId, $hashtag);
                        $tagStmt->execute();
                        $tagStmt->close();
                    }
                }
            }

            $postInfo = $this->getPostInfo($postId, $conn, $internalId);
            if ($visibility === 'public') {
                $this->broadcastToSameCountry($countryCode, $country, [
                    'event' => 'post:created',
                    'data' => ['post' => $postInfo],
                ]);
            }

            $this->sendSuccess($conn, 'Post created successfully', [
                'post_id' => $postId,
                'post' => $postInfo,
            ]);
            echo "📝 New post created by {$userInfo['username']}: ID $postId\n";
        } catch (Exception $e) {
            $this->sendError($conn, 'Error creating post: ' . $e->getMessage());
        }
    }
    /**
     * Handle getting feed posts
     */
    private function handleGetFeed(ConnectionInterface $conn, $data)
    {
        try {
            $result = posts_moment_load_feed($this->db, $data);
            if (empty($result['ok'])) {
                $this->sendError($conn, $result['message'] ?? 'Error loading feed');
                return;
            }
            $this->sendFeedSuccess($conn, 'feed', 'Feed loaded', [
                'posts' => $result['posts'] ?? [],
                'feed_type' => $result['feed_type'] ?? 'for_you',
                'has_more' => (bool) ($result['has_more'] ?? false),
                'limit' => (int) ($result['limit'] ?? 20),
                'offset' => (int) ($result['offset'] ?? 0),
                'pagination' => $result['pagination'] ?? [
                    'has_more' => (bool) ($result['has_more'] ?? false),
                    'limit' => (int) ($result['limit'] ?? 20),
                    'offset' => (int) ($result['offset'] ?? 0),
                ],
                'total' => count($result['posts'] ?? []),
            ]);
        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading feed: ' . $e->getMessage());
        }
    }

    /**
     * Handle liking a post
     */
    private function handleLikePost(ConnectionInterface $conn, $data)
    {
        $userId = posts_moment_resolve_user_id($this->db, $data['user_id'] ?? 0);
        $postId = (int) ($data['post_id'] ?? 0);

        if ($userId <= 0 || $postId <= 0) {
            $this->sendError($conn, 'Missing user_id or post_id');
            return;
        }

        try {
            $check = $this->db->prepare("SELECT id FROM post_likes WHERE post_id = ? AND user_id = ? LIMIT 1");
            $check->bind_param("ii", $postId, $userId);
            $check->execute();
            $already = $check->get_result()->num_rows > 0;
            $check->close();

            if ($already) {
                $unlikeStmt = $this->db->prepare("DELETE FROM post_likes WHERE post_id = ? AND user_id = ?");
                $unlikeStmt->bind_param("ii", $postId, $userId);
                $unlikeStmt->execute();
                $unlikeStmt->close();
                $updateStmt = $this->db->prepare("UPDATE user_posts SET likes_count = GREATEST(likes_count - 1, 0) WHERE id = ?");
                $updateStmt->bind_param("i", $postId);
                $updateStmt->execute();
                $updateStmt->close();
                $isLiked = false;
            } else {
                $likeStmt = $this->db->prepare("INSERT INTO post_likes (post_id, user_id) VALUES (?, ?)");
                $likeStmt->bind_param("ii", $postId, $userId);
                $likeStmt->execute();
                $likeStmt->close();
                $updateStmt = $this->db->prepare("UPDATE user_posts SET likes_count = likes_count + 1 WHERE id = ?");
                $updateStmt->bind_param("i", $postId);
                $updateStmt->execute();
                $updateStmt->close();
                $isLiked = true;
            }

            $postInfo = $this->getPostInfo($postId, $conn, $userId);
            $userInfo = $this->getUserInfo($userId);
            $likesCount = (int) ($postInfo['likes_count'] ?? 0);

            $this->broadcastToAll([
                'event' => 'post:liked',
                'data' => [
                    'post_id' => $postId,
                    'user_id' => $userId,
                    'username' => $userInfo['username'] ?? '',
                    'likes_count' => $likesCount,
                    'is_liked' => $isLiked ? 1 : 0,
                ]
            ]);

            $this->sendSuccess($conn, $isLiked ? 'Post liked' : 'Post unliked', [
                'post_id' => $postId,
                'likes_count' => $likesCount,
                'is_liked' => $isLiked ? 1 : 0,
            ]);
        } catch (Exception $e) {
            $this->sendError($conn, 'Error liking post: ' . $e->getMessage());
        }
    }

    /**
     * Handle unliking a post
     */
    private function handleUnlikePost(ConnectionInterface $conn, $data)
    {
        $userId = posts_moment_resolve_user_id($this->db, $data['user_id'] ?? 0);
        $postId = (int) ($data['post_id'] ?? 0);
        if ($userId <= 0 || $postId <= 0) {
            $this->sendError($conn, 'Missing user_id or post_id');
            return;
        }
        $unlikeStmt = $this->db->prepare("DELETE FROM post_likes WHERE post_id = ? AND user_id = ?");
        $unlikeStmt->bind_param("ii", $postId, $userId);
        $unlikeStmt->execute();
        $unlikeStmt->close();
        $updateStmt = $this->db->prepare("UPDATE user_posts SET likes_count = GREATEST(likes_count - 1, 0) WHERE id = ?");
        $updateStmt->bind_param("i", $postId);
        $updateStmt->execute();
        $updateStmt->close();
        $postInfo = $this->getPostInfo($postId, $conn, $userId);
        $this->sendSuccess($conn, 'Post unliked', [
            'post_id' => $postId,
            'likes_count' => (int) ($postInfo['likes_count'] ?? 0),
            'is_liked' => 0,
        ]);
    }

    /**
     * Handle adding a comment
     */
    private function handleAddComment(ConnectionInterface $conn, $data)
    {
        $userId = posts_moment_resolve_user_id($this->db, $data['user_id'] ?? 0);
        $postId = $data['post_id'] ?? null;
        $comment = trim($data['comment'] ?? '');
        $parentCommentId = $data['parent_comment_id'] ?? null;

        if (!$userId || !$postId || empty($comment)) {
            $this->sendError($conn, 'Missing user_id, post_id, or comment');
            return;
        }

        try {
            // Add comment
            $commentStmt = $this->db->prepare("INSERT INTO post_comments (post_id, user_id, comment, parent_comment_id) VALUES (?, ?, ?, ?)");
            $commentStmt->bind_param("iisi", $postId, $userId, $comment, $parentCommentId);
            $commentStmt->execute();
            $commentId = $commentStmt->insert_id;
            $commentStmt->close();

            // Update post comments count
            $updateStmt = $this->db->prepare("UPDATE user_posts SET comments_count = comments_count + 1 WHERE id = ?");
            $updateStmt->bind_param("i", $postId);
            $updateStmt->execute();
            $updateStmt->close();

            // Get comment info with user details
            $query = "SELECT c.*, u.username, u.name, u.profile_url 
                      FROM post_comments c
                      JOIN users u ON u.id = c.user_id
                      WHERE c.id = ?";

            $stmt = $this->db->prepare($query);
            $stmt->bind_param("i", $commentId);
            $stmt->execute();
            $result = $stmt->get_result();
            $commentData = $result->fetch_assoc();
            $stmt->close();

            // Get post info
            $postInfo = $this->getPostInfo($postId);
            $userInfo = $this->getUserInfo($userId);

            // ✅ BROADCAST comment to ALL connected users
            $this->broadcastToAll([
                'event' => 'post:commented',
                'data' => [
                    'post_id' => $postId,
                    'comment_id' => $commentId,
                    'user_id' => $userId,
                    'username' => $userInfo['username'],
                    'user_name' => $userInfo['name'],
                    'profile_url' => getFullUrl($userInfo['profile_url']),
                    'comment' => $comment,
                    'parent_comment_id' => $parentCommentId,
                    'comments_count' => $postInfo['comments_count'] ?? 0,
                    'created_at' => $commentData['created_at'] ?? date('Y-m-d H:i:s'),
                    'formatted_date' => date('M d, Y H:i', strtotime($commentData['created_at'] ?? 'now'))
                ]
            ]);

            $this->sendSuccess($conn, 'Comment added', [
                'post_id' => $postId,
                'comment_id' => $commentId,
                'comment' => [
                    'id' => $commentId,
                    'post_id' => $postId,
                    'user_id' => $userId,
                    'username' => $userInfo['username'],
                    'user_name' => $userInfo['name'],
                    'profile_url' => getFullUrl($userInfo['profile_url']),
                    'comment' => $comment,
                    'parent_comment_id' => $parentCommentId,
                    'created_at' => $commentData['created_at'] ?? date('Y-m-d H:i:s'),
                    'formatted_date' => date('M d, Y H:i', strtotime($commentData['created_at'] ?? 'now'))
                ],
                'comments_count' => $postInfo['comments_count'] ?? 0
            ]);

            echo "💬 User {$userInfo['username']} commented on post $postId\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Error adding comment: ' . $e->getMessage());
        }
    }

    /**
     * Handle getting comments for a post
     */
    private function handleGetComments(ConnectionInterface $conn, $data)
    {
        $postId = $data['post_id'] ?? null;
        [$limit, $offset] = posts_moment_limit_offset($data);

        if (!$postId) {
            $this->sendError($conn, 'Missing post_id');
            return;
        }

        try {
            // Get comments
            $query = "SELECT c.*, u.username, u.name, u.profile_url 
                      FROM post_comments c
                      JOIN users u ON u.id = c.user_id
                      WHERE c.post_id = ?
                      ORDER BY c.created_at DESC
                      LIMIT ? OFFSET ?";

            $stmt = $this->db->prepare($query);
            $stmt->bind_param("iii", $postId, $limit, $offset);
            $stmt->execute();
            $result = $stmt->get_result();

            $comments = [];
            while ($row = $result->fetch_assoc()) {
                $comments[] = [
                    'id' => $row['id'],
                    'post_id' => $row['post_id'],
                    'user_id' => $row['user_id'],
                    'username' => $row['username'],
                    'user_name' => $row['name'],
                    'profile_url' => getFullUrl($row['profile_url']),
                    'comment' => $row['comment'],
                    'parent_comment_id' => $row['parent_comment_id'],
                    'created_at' => $row['created_at'],
                    'formatted_date' => date('M d, Y H:i', strtotime($row['created_at']))
                ];
            }

            $stmt->close();

            $this->sendSuccess($conn, 'Comments loaded', [
                'post_id' => $postId,
                'comments' => $comments,
                'limit' => $limit,
                'offset' => $offset,
            ]);

            echo "📝 Sent comments for post $postId: " . count($comments) . " comments\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading comments: ' . $e->getMessage());
        }
    }

    /**
     * Handle getting user's posts
     */
    private function handleGetUserPosts(ConnectionInterface $conn, $data)
    {
        $targetUserId = posts_moment_resolve_user_id($this->db, $data['target_user_id'] ?? 0);
        $viewerId = posts_moment_resolve_user_id($this->db, $data['user_id'] ?? 0);
        [$limit, $offset] = posts_moment_limit_offset($data);
        if ($targetUserId <= 0) {
            $this->sendError($conn, 'Missing target_user_id');
            return;
        }
        $mediaSql = posts_moment_media_sql('p');
        $fetchLimit = $limit + 1;
        try {
            $query = "SELECT p.*, u.username, u.name, u.profile_url,
                             p.country AS post_country, p.country_code AS post_country_code
                      FROM user_posts p
                      JOIN users u ON u.id = p.user_id
                      WHERE p.user_id = ? AND p.is_active = 1 AND {$mediaSql}
                      ORDER BY p.created_at DESC
                      LIMIT ? OFFSET ?";
            $stmt = $this->db->prepare($query);
            $stmt->bind_param("iii", $targetUserId, $fetchLimit, $offset);
            $stmt->execute();
            $result = $stmt->get_result();
            $posts = [];
            while ($row = $result->fetch_assoc()) {
                $counts = posts_moment_counts($this->db, (int) $row['id'], $viewerId);
                $row['likes_count_live'] = $counts['likes'];
                $row['comments_count_live'] = $counts['comments'];
                $posts[] = posts_moment_format_post($row, $counts['liked']);
            }
            $stmt->close();
            $hasMore = count($posts) > $limit;
            if ($hasMore) {
                $posts = array_slice($posts, 0, $limit);
            }
            $this->sendFeedSuccess($conn, 'user_posts', 'User posts loaded', array_merge([
                'target_user_id' => $targetUserId,
                'posts' => $posts,
            ], posts_moment_pagination_meta($limit, $offset, $hasMore)));
        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading user posts: ' . $e->getMessage());
        }
    }

    private function handleGetPost(ConnectionInterface $conn, $data)
    {
        $postId = (int) ($data['post_id'] ?? $data['id'] ?? 0);
        $viewerId = posts_moment_resolve_user_id($this->db, $data['user_id'] ?? 0);
        if ($postId <= 0) {
            $this->sendError($conn, 'post_id is required');
            return;
        }
        $post = $this->getPostInfo($postId, $conn, $viewerId);
        if (!$post || !posts_moment_has_media($post['media_url'] ?? '', $post['media_type'] ?? '')) {
            $this->sendError($conn, 'Post not found');
            return;
        }
        $this->sendSuccess($conn, 'Post loaded', ['post' => $post]);
    }

    /**
     * Handle deleting a post
     */
    private function handleDeletePost(ConnectionInterface $conn, $data)
    {
        $userId = posts_moment_resolve_user_id($this->db, $data['user_id'] ?? 0);
        $postId = (int) ($data['post_id'] ?? 0);

        if ($userId <= 0 || $postId <= 0) {
            $this->sendError($conn, 'Missing user_id or post_id');
            return;
        }

        try {
            $check = $this->db->prepare("SELECT id FROM user_posts WHERE id = ? AND user_id = ?");
            $check->bind_param("ii", $postId, $userId);
            $check->execute();

            if ($check->get_result()->num_rows === 0) {
                $check->close();
                $this->sendError($conn, 'Post not found or you do not have permission to delete it');
                return;
            }
            $check->close();

            // Soft delete (mark as inactive)
            $deleteStmt = $this->db->prepare("UPDATE user_posts SET is_active = 0 WHERE id = ?");
            $deleteStmt->bind_param("i", $postId);
            $deleteStmt->execute();

            if ($deleteStmt->affected_rows > 0) {
                // ✅ BROADCAST post deletion to ALL connected users
                $this->broadcastToAll([
                    'event' => 'post:deleted',
                    'data' => [
                        'post_id' => $postId,
                        'user_id' => $userId,
                        'timestamp' => date('Y-m-d H:i:s')
                    ]
                ]);

                $this->sendSuccess($conn, 'Post deleted successfully', [
                    'post_id' => $postId
                ]);

                echo "🗑️ Post $postId deleted by user $userId\n";
            } else {
                $this->sendError($conn, 'Failed to delete post');
            }

            $deleteStmt->close();

        } catch (Exception $e) {
            $this->sendError($conn, 'Error deleting post: ' . $e->getMessage());
        }
    }

    /**
     * Handle searching posts
     */
    private function handleSearchPosts(ConnectionInterface $conn, $data)
    {
        $searchTerm = $data['search_term'] ?? '';
        $page = $data['page'] ?? 1;
        $limit = $data['limit'] ?? 10;
        $offset = ($page - 1) * $limit;

        if (empty($searchTerm)) {
            $this->sendError($conn, 'Search term is required');
            return;
        }

        try {
            $searchPattern = "%" . $this->db->real_escape_string($searchTerm) . "%";

            // Search in captions, hashtags, and usernames
            $query = "SELECT DISTINCT p.*, u.username, u.name, u.profile_url 
                      FROM user_posts p
                      JOIN users u ON p.user_id = u.id OR p.user_id = u.unique_user_id
                      LEFT JOIN post_hashtags ph ON p.id = ph.post_id
                      WHERE p.is_active = 1 
                        AND p.visibility = 'public'
                        AND (p.caption LIKE ? 
                             OR u.username LIKE ? 
                             OR u.name LIKE ? 
                             OR ph.hashtag LIKE ?)
                      ORDER BY p.created_at DESC
                      LIMIT ? OFFSET ?";

            $stmt = $this->db->prepare($query);
            $stmt->bind_param("ssssii", $searchPattern, $searchPattern, $searchPattern, $searchPattern, $limit, $offset);
            $stmt->execute();
            $result = $stmt->get_result();

            $posts = [];
            while ($row = $result->fetch_assoc()) {
                $postId = $row['id'];

                // Get counts
                $likesCount = 0;
                $likesStmt = $this->db->prepare("SELECT COUNT(*) as count FROM post_likes WHERE post_id = ?");
                $likesStmt->bind_param("i", $postId);
                $likesStmt->execute();
                $likesResult = $likesStmt->get_result();
                if ($likesRow = $likesResult->fetch_assoc()) {
                    $likesCount = $likesRow['count'];
                }
                $likesStmt->close();

                $commentsCount = 0;
                $commentsStmt = $this->db->prepare("SELECT COUNT(*) as count FROM post_comments WHERE post_id = ?");
                $commentsStmt->bind_param("i", $postId);
                $commentsStmt->execute();
                $commentsResult = $commentsStmt->get_result();
                if ($commentsRow = $commentsResult->fetch_assoc()) {
                    $commentsCount = $commentsRow['count'];
                }
                $commentsStmt->close();

                $posts[] = [
                    'id' => $postId,
                    'user_id' => $row['user_id'],
                    'username' => $row['username'],
                    'user_name' => $row['name'],
                    'profile_url' => getFullUrl($row['profile_url']),
                    'caption' => $row['caption'],
                    'media_url' => getFullUrl($row['media_url']),
                    'media_type' => $row['media_type'],
                    'likes_count' => $likesCount,
                    'comments_count' => $commentsCount,
                    'created_at' => $row['created_at'],
                    'formatted_date' => date('M d, Y', strtotime($row['created_at']))
                ];
            }

            $stmt->close();

            $this->sendSuccess($conn, 'Search results', [
                'search_term' => $searchTerm,
                'posts' => $posts,
                'page' => $page,
                'limit' => $limit,
                'total' => count($posts)
            ]);

            echo "🔍 Search for '$searchTerm': " . count($posts) . " results\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Error searching posts: ' . $e->getMessage());
        }
    }

    /**
     * Handle getting trending posts
     */
    private function handleGetTrendingPosts(ConnectionInterface $conn, $data)
    {
        $limit = $data['limit'] ?? 10;

        try {
            // Get posts with most likes in last 7 days
            $query = "SELECT p.*, u.username, u.name, u.profile_url, 
                             COUNT(pl.id) as recent_likes
                      FROM user_posts p
                      JOIN users u ON p.user_id = u.id OR p.user_id = u.unique_user_id
                      LEFT JOIN post_likes pl ON p.id = pl.post_id AND pl.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                      WHERE p.is_active = 1 AND p.visibility = 'public'
                      GROUP BY p.id
                      ORDER BY recent_likes DESC, p.likes_count DESC
                      LIMIT ?";

            $stmt = $this->db->prepare($query);
            $stmt->bind_param("i", $limit);
            $stmt->execute();
            $result = $stmt->get_result();

            $posts = [];
            while ($row = $result->fetch_assoc()) {
                $postId = $row['id'];

                // Get total likes count
                $totalLikes = $row['recent_likes'];

                $posts[] = [
                    'id' => $postId,
                    'user_id' => $row['user_id'],
                    'username' => $row['username'],
                    'user_name' => $row['name'],
                    'profile_url' => getFullUrl($row['profile_url']),
                    'caption' => $row['caption'],
                    'media_url' => getFullUrl($row['media_url']),
                    'media_type' => $row['media_type'],
                    'likes_count' => $totalLikes,
                    'comments_count' => $row['comments_count'],
                    'trending_score' => $row['recent_likes'],
                    'created_at' => $row['created_at'],
                    'formatted_date' => date('M d, Y', strtotime($row['created_at']))
                ];
            }

            $stmt->close();

            $this->sendSuccess($conn, 'Trending posts loaded', [
                'posts' => $posts,
                'limit' => $limit,
                'total' => count($posts)
            ]);

            echo "🔥 Sent trending posts: " . count($posts) . " posts\n";

        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading trending posts: ' . $e->getMessage());
        }
    }

    /**
     * Send initial feed to user
     */
    private function sendInitialFeed(ConnectionInterface $conn, $userId)
    {
        $data = [
            'action' => 'get_feed',
            'user_id' => $userId,
            'page' => 1,
            'limit' => 20
        ];

        $this->handleGetFeed($conn, $data);
    }

    /**
     * Broadcast message to ALL connected users
     */
    /**
     * Broadcast message to ALL connected users
     */
    private function broadcastToAll($message)
    {
        $messageJson = json_encode($message);
        $eventName = $message['event'] ?? 'unknown';
        $broadcastCount = 0;

        echo "📡 Broadcasting $eventName to all users\n";

        foreach ($this->userConnections as $connId => $userInfo) {
            if (isset($userInfo['connection'])) {
                try {
                    $userInfo['connection']->send($messageJson);
                    $broadcastCount++;
                } catch (\Throwable $e) {
                    echo "❌ Error broadcasting to user {$userInfo['username']}: {$e->getMessage()}\n";
                    unset($this->userConnections[$connId]);
                }
            }
        }

        echo "✅ Broadcasted $eventName to $broadcastCount users\n";
    }

    public function onClose(ConnectionInterface $conn)
    {
        try {
            $this->checkDatabaseConnection();
            $connId = spl_object_hash($conn);

            if (isset($this->userConnections[$connId])) {
                $userInfo = $this->userConnections[$connId];
                echo "👋 User {$userInfo['username']} disconnected from posts server\n";
                unset($this->userConnections[$connId]);
            }

            $this->clients->detach($conn);
            echo "❌ Connection closed: {$connId}\n";
        } catch (\Throwable $e) {
            echo "⚠️ Error in onClose: " . $e->getMessage() . "\n";
        }
    }

    public function onError(ConnectionInterface $conn, \Throwable $e)
    {
        try {
            $connId = spl_object_hash($conn);
            echo "❌ Error for connection {$connId}: {$e->getMessage()}\n";
            $conn->close();
        } catch (\Throwable $closeErr) {
            // connection already closed
        }
    }

    private function sendSuccess(ConnectionInterface $conn, $message, $data = [])
    {
        try {
            $response = [
                'status' => 'success',
                'message' => $message,
                'data' => $data
            ];
            $conn->send(json_encode($response));
        } catch (\Throwable $e) {
            echo "⚠️ Error in sendSuccess: " . $e->getMessage() . "\n";
        }
    }

    /** Moments feed / profile posts — includes event for Flutter. */
    private function sendFeedSuccess(ConnectionInterface $conn, string $event, string $message, array $data = []): void
    {
        try {
            $response = [
                'status' => 'success',
                'event' => $event,
                'action' => $event === 'user_posts' ? 'get_user_posts' : 'get_feed',
                'message' => $message,
                'data' => $data,
            ];
            $conn->send(json_encode($response));
        } catch (\Throwable $e) {
            echo "⚠️ Error in sendFeedSuccess: " . $e->getMessage() . "\n";
        }
    }

    private function broadcastToSameCountry(string $countryCode, string $country, array $message): void
    {
        $code = strtolower(trim($countryCode));
        $name = strtolower(trim($country));
        $messageJson = json_encode($message);
        foreach ($this->userConnections as $connId => $userInfo) {
            if (empty($userInfo['connection'])) {
                continue;
            }
            $uc = strtolower(trim((string) ($userInfo['country_code'] ?? '')));
            $un = strtolower(trim((string) ($userInfo['country'] ?? '')));
            $ok = ($code !== '' && ($uc === $code || $un === $code))
                || ($name !== '' && ($un === $name || $uc === $name));
            if (!$ok) {
                continue;
            }
            try {
                $userInfo['connection']->send($messageJson);
            } catch (\Throwable $e) {
                unset($this->userConnections[$connId]);
            }
        }
    }

    private function sendError(ConnectionInterface $conn, $message)
    {
        try {
            $response = [
                'status' => 'error',
                'action' => $this->lastAction !== '' ? $this->lastAction : 'unknown',
                'message' => $message
            ];
            $conn->send(json_encode($response));
        } catch (\Throwable $e) {
            echo "⚠️ Error in sendError: " . $e->getMessage() . "\n";
        }
    }
}

// 🚀 Start the server
$port = (int) (getenv('POSTS_WS_PORT') ?: 58079);

echo "🚀 Starting Posts WebSocket Server...\n";
echo "💡 Make sure port $port is not blocked by firewall\n";

require_once __DIR__ . '/backend_gate.php';
$postsApp = new PostsWebSocket();
$postsGate = new BackendGateWs($postsApp);
$server = IoServer::factory(
    new HttpServer(
        new WsServer($postsGate)
    ),
    $port
);
require_once __DIR__ . '/websocket_keepalive_helper.php';
backend_gate_arm($server, $postsGate);
ws_register_keepalive($server, $postsApp, 20.0);

echo "✅ Posts WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "📱 Posts System Features:\n";
echo "   📝 Create posts (text, images, videos)\n";
echo "   ❤️ Real-time likes/unlikes\n";
echo "   💬 Real-time comments\n";
echo "   🔍 Search posts\n";
echo "   🔥 Trending posts\n";
echo "   👤 User profile posts\n";
echo "   🗑️ Delete posts\n";
echo "   📊 Hashtag support\n";

$server->run();
?>