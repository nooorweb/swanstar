<?php
/**
 * POSTS SYSTEM WEBSOCKET SERVER
 * Real-time posts, likes, and comments with WebSocket
 */

require_once 'vendor/autoload.php';
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class PostsWebSocket implements MessageComponentInterface {
    protected $clients;
    protected $userConnections;
    protected $db;
    
    public function __construct() {
        $this->clients = new \SplObjectStorage;
        $this->userConnections = [];
        
        // Initialize database connection
        $this->initializeDatabase();
        
        echo "📱 Posts WebSocket Server Started\n";
        echo "📡 Listening on port 8079\n";
        echo "🗄️ Database connected\n";
        echo "💬 Posts, likes, comments - REAL-TIME ENABLED\n";
    }
    
    /**
     * Initialize database connection
     */
    private function initializeDatabase() {
        $host = "localhost";
        $user = "root";
        $pass = "";
        $db = "swanstar_api";
        
        $this->db = new mysqli($host, $user, $pass, $db);
        
        if ($this->db->connect_error) {
            die("❌ Database connection failed: " . $this->db->connect_error);
        }
    }
    
    /**
     * Check if DB is alive, if not, reconnect
     */
    private function checkDatabaseConnection() {
        if (!$this->db || !$this->db->ping()) {
            echo "⚠️ Database connection lost. Reconnecting...\n";
            $this->initializeDatabase();
        }
    }
    
    /**
     * Get user info from database
     */
    private function getUserInfo($userId) {
        $query = "SELECT id, username, name, profile_url, email, country 
                  FROM users 
                  WHERE id = ? OR unique_user_id = ? 
                  LIMIT 1";
        
        $stmt = $this->db->prepare($query);
        if (!$stmt) {
            echo "❌ Database prepare error: " . $this->db->error . "\n";
            return null;
        }
        
        $stmt->bind_param("ii", $userId, $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $stmt->close();
            
            return [
                'id' => $user['id'],
                'username' => $user['username'] ?? $user['name'] ?? "User",
                'name' => $user['name'] ?? $user['username'] ?? "User",
                'profile_url' => $user['profile_url'] ?? null,
                'email' => $user['email'] ?? null,
                'country' => $user['country'] ?? null
            ];
        } else {
            $stmt->close();
            return [
                'id' => $userId,
                'username' => "Guest",
                'name' => "Guest",
                'profile_url' => null,
                'email' => null,
                'country' => null
            ];
        }
    }
    
    /**
     * Get post info from database
     */
private function getPostInfo($postId, $conn = null) {
        $query = "SELECT p.*, u.username, u.name, u.profile_url 
                  FROM user_posts p
                  JOIN users u ON p.user_id = u.id OR p.user_id = u.unique_user_id
                  WHERE p.id = ? AND p.is_active = 1
                  LIMIT 1";
        
        $stmt = $this->db->prepare($query);
        if (!$stmt) {
            return null;
        }
        
        $stmt->bind_param("i", $postId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $post = $result->fetch_assoc();
            $stmt->close();
            
            // Get likes count
            $likesQuery = "SELECT COUNT(*) as likes_count FROM post_likes WHERE post_id = ?";
            $likesStmt = $this->db->prepare($likesQuery);
            $likesStmt->bind_param("i", $postId);
            $likesStmt->execute();
            $likesResult = $likesStmt->get_result();
            $likesCount = $likesResult->fetch_assoc()['likes_count'] ?? 0;
            $likesStmt->close();
            
            // Get comments count
            $commentsQuery = "SELECT COUNT(*) as comments_count FROM post_comments WHERE post_id = ?";
            $commentsStmt = $this->db->prepare($commentsQuery);
            $commentsStmt->bind_param("i", $postId);
            $commentsStmt->execute();
            $commentsResult = $commentsStmt->get_result();
            $commentsCount = $commentsResult->fetch_assoc()['comments_count'] ?? 0;
            $commentsStmt->close();
            
            // Check if current user liked this post
// Check if current user liked this post
$userLiked = false;
if ($conn !== null && isset($this->userConnections[spl_object_hash($conn)])) {
    $connId = spl_object_hash($conn);
    $userId = $this->userConnections[$connId]['user_id'] ?? null;
    if ($userId) {
        $checkLike = $this->db->prepare("SELECT id FROM post_likes WHERE post_id = ? AND user_id = ?");
        $checkLike->bind_param("ii", $postId, $userId);
        $checkLike->execute();
        $userLiked = $checkLike->get_result()->num_rows > 0;
        $checkLike->close();
    }
}
            return [
                'id' => $post['id'],
                'user_id' => $post['user_id'],
                'username' => $post['username'],
                'user_name' => $post['name'],
                'profile_url' => $post['profile_url'],
                'caption' => $post['caption'],
                'media_url' => $post['media_url'],
                'media_type' => $post['media_type'],
                'likes_count' => $likesCount,
                'comments_count' => $commentsCount,
                'visibility' => $post['visibility'],
                'is_liked' => $userLiked,
                'created_at' => $post['created_at'],
                'formatted_date' => date('M d, Y', strtotime($post['created_at']))
            ];
        } else {
            $stmt->close();
            return null;
        }
    }
    
    public function onOpen(ConnectionInterface $conn) {
        $this->checkDatabaseConnection();
        $this->clients->attach($conn);
        $connId = spl_object_hash($conn);
        
        echo "🔗 New connection: {$connId}\n";
        
        // Extract URL parameters
        $queryParams = [];
        if ($conn->httpRequest) {
            $queryString = $conn->httpRequest->getUri()->getQuery();
            parse_str($queryString, $queryParams);
            
            $userId = isset($queryParams['user_id']) ? (int)$queryParams['user_id'] : null;
            
            if ($userId) {
                $userInfo = $this->getUserInfo($userId);
                
                if ($userInfo) {
                    $this->userConnections[$connId] = [
                        'user_id' => $userId,
                        'username' => $userInfo['username'],
                        'name' => $userInfo['name'],
                        'profile_url' => $userInfo['profile_url'],
                        'connection' => $conn
                    ];
                    
                    echo "✅ User {$userInfo['username']} ($userId) connected to posts server\n";
                    
                    // Send initial feed
                    $this->sendInitialFeed($conn, $userId);
                }
            }
        }
    }
    
    public function onMessage(ConnectionInterface $from, $msg) {
        $this->checkDatabaseConnection();
        
        try {
            $data = json_decode($msg, true);
            
            if (!$data || !isset($data['action'])) {
                $this->sendError($from, 'Invalid message format');
                return;
            }
            
            $action = $data['action'];
            
            echo "📨 Action: $action\n";
            
            switch ($action) {
                case 'create_post':
                    $this->handleCreatePost($from, $data);
                    break;
                    
                case 'get_feed':
                    $this->handleGetFeed($from, $data);
                    break;
                    
                case 'get_user_posts':
                    $this->handleGetUserPosts($from, $data);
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
        } catch (Exception $e) {
            echo "❌ Error processing message: " . $e->getMessage() . "\n";
            $this->sendError($from, 'Error: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle creating a new post
     */
    private function handleCreatePost(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $caption = $data['caption'] ?? '';
        $mediaUrl = $data['media_url'] ?? null;
        $mediaType = $data['media_type'] ?? 'text';
        $visibility = $data['visibility'] ?? 'public';
        $hashtags = $data['hashtags'] ?? [];
        
        if (!$userId) {
            $this->sendError($conn, 'User ID is required');
            return;
        }
        
        if (empty($caption) && empty($mediaUrl)) {
            $this->sendError($conn, 'Post must have caption or media');
            return;
        }
        
        // Get user info
        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            return;
        }
        
        try {
            // Insert post
            $query = "INSERT INTO user_posts (user_id, caption, media_url, media_type, visibility) 
                      VALUES (?, ?, ?, ?, ?)";
            
            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                $this->sendError($conn, 'Database error');
                return;
            }
            
            $stmt->bind_param("issss", $userId, $caption, $mediaUrl, $mediaType, $visibility);
            $stmt->execute();
            $postId = $stmt->insert_id;
            $stmt->close();
            
            // Save hashtags
            if (!empty($hashtags) && is_array($hashtags)) {
                foreach ($hashtags as $hashtag) {
                    $hashtag = trim($hashtag);
                    if (!empty($hashtag)) {
                        $tagStmt = $this->db->prepare("INSERT INTO post_hashtags (post_id, hashtag) VALUES (?, ?)");
                        $tagStmt->bind_param("is", $postId, $hashtag);
                        $tagStmt->execute();
                        $tagStmt->close();
                    }
                }
            }
            
            // Get complete post info
            $postInfo = $this->getPostInfo($postId);
            
            // ✅ BROADCAST new post to ALL connected users (for public posts)
            if ($visibility === 'public') {
                $this->broadcastToAll([
                    'event' => 'post:created',
                    'data' => $postInfo
                ]);
            }
            
            $this->sendSuccess($conn, 'Post created successfully', [
                'post_id' => $postId,
                'post' => $postInfo
            ]);
            
            echo "📝 New post created by {$userInfo['username']}: ID $postId\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Error creating post: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle getting feed posts
     */
    private function handleGetFeed(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $page = $data['page'] ?? 1;
        $limit = $data['limit'] ?? 10;
        $offset = ($page - 1) * $limit;
        
        try {
            // For now, get all public posts
            // You can modify this to show friends' posts, etc.
            $query = "SELECT p.*, u.username, u.name, u.profile_url 
                      FROM user_posts p
                      JOIN users u ON p.user_id = u.id OR p.user_id = u.unique_user_id
                      WHERE p.is_active = 1 AND p.visibility = 'public'
                      ORDER BY p.created_at DESC
                      LIMIT ? OFFSET ?";
            
            $stmt = $this->db->prepare($query);
            if (!$stmt) {
                $this->sendError($conn, 'Database error');
                return;
            }
            
            $stmt->bind_param("ii", $limit, $offset);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $posts = [];
            while ($row = $result->fetch_assoc()) {
                $postId = $row['id'];
                
                // Get likes count
                $likesQuery = "SELECT COUNT(*) as likes_count FROM post_likes WHERE post_id = ?";
                $likesStmt = $this->db->prepare($likesQuery);
                $likesStmt->bind_param("i", $postId);
                $likesStmt->execute();
                $likesResult = $likesStmt->get_result();
                $likesCount = $likesResult->fetch_assoc()['likes_count'] ?? 0;
                $likesStmt->close();
                
                // Get comments count
                $commentsQuery = "SELECT COUNT(*) as comments_count FROM post_comments WHERE post_id = ?";
                $commentsStmt = $this->db->prepare($commentsQuery);
                $commentsStmt->bind_param("i", $postId);
                $commentsStmt->execute();
                $commentsResult = $commentsStmt->get_result();
                $commentsCount = $commentsResult->fetch_assoc()['comments_count'] ?? 0;
                $commentsStmt->close();
                
                // Check if current user liked this post
                $userLiked = false;
                if ($userId) {
                    $checkLike = $this->db->prepare("SELECT id FROM post_likes WHERE post_id = ? AND user_id = ?");
                    $checkLike->bind_param("ii", $postId, $userId);
                    $checkLike->execute();
                    $userLiked = $checkLike->get_result()->num_rows > 0;
                    $checkLike->close();
                }
                
                // Get hashtags
                $hashtags = [];
                $tagsStmt = $this->db->prepare("SELECT hashtag FROM post_hashtags WHERE post_id = ?");
                $tagsStmt->bind_param("i", $postId);
                $tagsStmt->execute();
                $tagsResult = $tagsStmt->get_result();
                while ($tag = $tagsResult->fetch_assoc()) {
                    $hashtags[] = $tag['hashtag'];
                }
                $tagsStmt->close();
                
                $posts[] = [
                    'id' => $postId,
                    'user_id' => $row['user_id'],
                    'username' => $row['username'],
                    'user_name' => $row['name'],
                    'profile_url' => $row['profile_url'],
                    'caption' => $row['caption'],
                    'media_url' => $row['media_url'],
                    'media_type' => $row['media_type'],
                    'likes_count' => $likesCount,
                    'comments_count' => $commentsCount,
                    'visibility' => $row['visibility'],
                    'is_liked' => $userLiked,
                    'hashtags' => $hashtags,
                    'created_at' => $row['created_at'],
                    'formatted_date' => date('M d, Y', strtotime($row['created_at']))
                ];
            }
            
            $stmt->close();
            
            $this->sendSuccess($conn, 'Feed loaded', [
                'posts' => $posts,
                'page' => $page,
                'limit' => $limit,
                'total' => count($posts)
            ]);
            
            echo "📰 Sent feed to user $userId: " . count($posts) . " posts\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading feed: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle liking a post
     */
    private function handleLikePost(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $postId = $data['post_id'] ?? null;
        
        if (!$userId || !$postId) {
            $this->sendError($conn, 'Missing user_id or post_id');
            return;
        }
        
        try {
            // Check if already liked
            $check = $this->db->prepare("SELECT id FROM post_likes WHERE post_id = ? AND user_id = ?");
            $check->bind_param("ii", $postId, $userId);
            $check->execute();
            
            if ($check->get_result()->num_rows > 0) {
                $check->close();
                $this->sendError($conn, 'Post already liked');
                return;
            }
            $check->close();
            
            // Add like
            $likeStmt = $this->db->prepare("INSERT INTO post_likes (post_id, user_id) VALUES (?, ?)");
            $likeStmt->bind_param("ii", $postId, $userId);
            $likeStmt->execute();
            $likeStmt->close();
            
            // Update post likes count
            $updateStmt = $this->db->prepare("UPDATE user_posts SET likes_count = likes_count + 1 WHERE id = ?");
            $updateStmt->bind_param("i", $postId);
            $updateStmt->execute();
            $updateStmt->close();
            
            // Get post info
            $postInfo = $this->getPostInfo($postId);
            $userInfo = $this->getUserInfo($userId);
            
            // ✅ BROADCAST like to ALL connected users
            $this->broadcastToAll([
                'event' => 'post:liked',
                'data' => [
                    'post_id' => $postId,
                    'user_id' => $userId,
                    'username' => $userInfo['username'],
                    'user_name' => $userInfo['name'],
                    'profile_url' => $userInfo['profile_url'],
                    'likes_count' => $postInfo['likes_count'] ?? 0,
                    'timestamp' => date('Y-m-d H:i:s')
                ]
            ]);
            
            $this->sendSuccess($conn, 'Post liked', [
                'post_id' => $postId,
                'user_id' => $userId,
                'likes_count' => $postInfo['likes_count'] ?? 0,
                'is_liked' => true
            ]);
            
            echo "❤️ User {$userInfo['username']} liked post $postId\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Error liking post: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle unliking a post
     */
    private function handleUnlikePost(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $postId = $data['post_id'] ?? null;
        
        if (!$userId || !$postId) {
            $this->sendError($conn, 'Missing user_id or post_id');
            return;
        }
        
        try {
            // Remove like
            $unlikeStmt = $this->db->prepare("DELETE FROM post_likes WHERE post_id = ? AND user_id = ?");
            $unlikeStmt->bind_param("ii", $postId, $userId);
            $unlikeStmt->execute();
            
            if ($unlikeStmt->affected_rows > 0) {
                // Update post likes count
                $updateStmt = $this->db->prepare("UPDATE user_posts SET likes_count = GREATEST(likes_count - 1, 0) WHERE id = ?");
                $updateStmt->bind_param("i", $postId);
                $updateStmt->execute();
                $updateStmt->close();
                
                // Get post info
                $postInfo = $this->getPostInfo($postId);
                $userInfo = $this->getUserInfo($userId);
                
                // ✅ BROADCAST unlike to ALL connected users
                $this->broadcastToAll([
                    'event' => 'post:unliked',
                    'data' => [
                        'post_id' => $postId,
                        'user_id' => $userId,
                        'username' => $userInfo['username'],
                        'user_name' => $userInfo['name'],
                        'likes_count' => $postInfo['likes_count'] ?? 0,
                        'timestamp' => date('Y-m-d H:i:s')
                    ]
                ]);
                
                $this->sendSuccess($conn, 'Post unliked', [
                    'post_id' => $postId,
                    'user_id' => $userId,
                    'likes_count' => $postInfo['likes_count'] ?? 0,
                    'is_liked' => false
                ]);
                
                echo "💔 User {$userInfo['username']} unliked post $postId\n";
            } else {
                $this->sendError($conn, 'Post was not liked');
            }
            
            $unlikeStmt->close();
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Error unliking post: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle adding a comment
     */
    private function handleAddComment(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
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
                      JOIN users u ON c.user_id = u.id OR c.user_id = u.unique_user_id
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
                    'profile_url' => $userInfo['profile_url'],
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
                    'profile_url' => $userInfo['profile_url'],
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
    private function handleGetComments(ConnectionInterface $conn, $data) {
        $postId = $data['post_id'] ?? null;
        $page = $data['page'] ?? 1;
        $limit = $data['limit'] ?? 20;
        $offset = ($page - 1) * $limit;
        
        if (!$postId) {
            $this->sendError($conn, 'Missing post_id');
            return;
        }
        
        try {
            // Get comments
            $query = "SELECT c.*, u.username, u.name, u.profile_url 
                      FROM post_comments c
                      JOIN users u ON c.user_id = u.id OR c.user_id = u.unique_user_id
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
                    'profile_url' => $row['profile_url'],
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
                'page' => $page,
                'limit' => $limit,
                'total' => count($comments)
            ]);
            
            echo "📝 Sent comments for post $postId: " . count($comments) . " comments\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading comments: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle getting user's posts
     */
    private function handleGetUserPosts(ConnectionInterface $conn, $data) {
        $targetUserId = $data['target_user_id'] ?? null;
        $page = $data['page'] ?? 1;
        $limit = $data['limit'] ?? 10;
        $offset = ($page - 1) * $limit;
        
        if (!$targetUserId) {
            $this->sendError($conn, 'Missing target_user_id');
            return;
        }
        
        try {
            $query = "SELECT p.*, u.username, u.name, u.profile_url 
                      FROM user_posts p
                      JOIN users u ON p.user_id = u.id OR p.user_id = u.unique_user_id
                      WHERE p.user_id = ? AND p.is_active = 1
                      ORDER BY p.created_at DESC
                      LIMIT ? OFFSET ?";
            
            $stmt = $this->db->prepare($query);
            $stmt->bind_param("iii", $targetUserId, $limit, $offset);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $posts = [];
            while ($row = $result->fetch_assoc()) {
                $postId = $row['id'];
                
                // Get likes count
                $likesCount = 0;
                $likesStmt = $this->db->prepare("SELECT COUNT(*) as count FROM post_likes WHERE post_id = ?");
                $likesStmt->bind_param("i", $postId);
                $likesStmt->execute();
                $likesResult = $likesStmt->get_result();
                if ($likesRow = $likesResult->fetch_assoc()) {
                    $likesCount = $likesRow['count'];
                }
                $likesStmt->close();
                
                // Get comments count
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
                    'profile_url' => $row['profile_url'],
                    'caption' => $row['caption'],
                    'media_url' => $row['media_url'],
                    'media_type' => $row['media_type'],
                    'likes_count' => $likesCount,
                    'comments_count' => $commentsCount,
                    'visibility' => $row['visibility'],
                    'created_at' => $row['created_at'],
                    'formatted_date' => date('M d, Y', strtotime($row['created_at']))
                ];
            }
            
            $stmt->close();
            
            $this->sendSuccess($conn, 'User posts loaded', [
                'target_user_id' => $targetUserId,
                'posts' => $posts,
                'page' => $page,
                'limit' => $limit,
                'total' => count($posts)
            ]);
            
            echo "👤 Sent user posts for user $targetUserId: " . count($posts) . " posts\n";
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Error loading user posts: ' . $e->getMessage());
        }
    }
    
    /**
     * Handle deleting a post
     */
    private function handleDeletePost(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $postId = $data['post_id'] ?? null;
        
        if (!$userId || !$postId) {
            $this->sendError($conn, 'Missing user_id or post_id');
            return;
        }
        
        try {
            // Check if post belongs to user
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
    private function handleSearchPosts(ConnectionInterface $conn, $data) {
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
                    'profile_url' => $row['profile_url'],
                    'caption' => $row['caption'],
                    'media_url' => $row['media_url'],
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
    private function handleGetTrendingPosts(ConnectionInterface $conn, $data) {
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
                    'profile_url' => $row['profile_url'],
                    'caption' => $row['caption'],
                    'media_url' => $row['media_url'],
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
    private function sendInitialFeed(ConnectionInterface $conn, $userId) {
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
    private function broadcastToAll($message) {
        $messageJson = json_encode($message);
        $eventName = $message['event'] ?? 'unknown';
        $broadcastCount = 0;
        
        echo "📡 Broadcasting $eventName to all users\n";
        
        foreach ($this->userConnections as $connId => $userInfo) {
            if (isset($userInfo['connection'])) {
                try {
                    $userInfo['connection']->send($messageJson);
                    $broadcastCount++;
                } catch (Exception $e) {
                    echo "❌ Error broadcasting to user {$userInfo['username']}: {$e->getMessage()}\n";
                    unset($this->userConnections[$connId]);
                }
            }
        }
        
        echo "✅ Broadcasted $eventName to $broadcastCount users\n";
    }
    
    public function onClose(ConnectionInterface $conn) {
        $this->checkDatabaseConnection();
        $connId = spl_object_hash($conn);
        
        if (isset($this->userConnections[$connId])) {
            $userInfo = $this->userConnections[$connId];
            echo "👋 User {$userInfo['username']} disconnected from posts server\n";
            unset($this->userConnections[$connId]);
        }
        
        $this->clients->detach($conn);
        echo "❌ Connection closed: {$connId}\n";
    }
    
    public function onError(ConnectionInterface $conn, \Exception $e) {
        $connId = spl_object_hash($conn);
        echo "❌ Error for connection {$connId}: {$e->getMessage()}\n";
        $conn->close();
    }
    
    private function sendSuccess(ConnectionInterface $conn, $message, $data = []) {
        $response = [
            'status' => 'success',
            'message' => $message,
            'data' => $data
        ];
        $conn->send(json_encode($response));
    }
    
    private function sendError(ConnectionInterface $conn, $message) {
        $response = [
            'status' => 'error',
            'message' => $message
        ];
        $conn->send(json_encode($response));
    }
}

// 🚀 Start the server
echo "🚀 Starting Posts WebSocket Server...\n";
echo "💡 Make sure port 8079 is not blocked by firewall\n";

$port = 8079;

$server = IoServer::factory(
    new HttpServer(
        new WsServer(
            new PostsWebSocket()
        )
    ),
    $port
);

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

















































