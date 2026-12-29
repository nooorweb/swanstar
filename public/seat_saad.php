<?php
/**
 * SEAT MANAGEMENT WEBSOCKET SERVER - WITH BROADCAST TO ALL USERS
 * Real-time seat management with proper message broadcasting
 */

require_once 'vendor/autoload.php';
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class SeatWebSocket implements MessageComponentInterface {
    protected $clients;
    protected $roomSeats;
    protected $userConnections;
    protected $db; // Database connection
    
    public function __construct() {
        $this->clients = new \SplObjectStorage;
        $this->roomSeats = [];
        $this->userConnections = [];
        
        // Initialize database connection
        $this->initializeDatabase();
        
        echo "🎯 Seat WebSocket Server Started\n";
        echo "📡 Listening on port 8083\n";
        echo "🗄️ Database connected\n";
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
     * ✅ NEW FUNCTION: Check seat time and reward 1000 coins if > 2 hours
     */

/**
     * ✅ NEW FUNCTION: Check if DB is alive, if not, reconnect
     */
    private function checkDatabaseConnection() {
        // If connection is missing or ping fails
        if (!$this->db || !$this->db->ping()) {
            echo "⚠️ Database connection lost. Reconnecting...\n";
            $this->initializeDatabase();
        }
    }

    private function checkAndRewardSeatTime($userId, $startTimeString) {
        if (empty($startTimeString)) return;

        // 1. Calculate how long they sat (in seconds)
        $startTime = strtotime($startTimeString);
        $duration = time() - $startTime; // Current time - Start time
        
        if ($duration < 60) return; // Ignore if less than 1 minute

        $today = date('Y-m-d'); // Today's date (resets every 24 hours)

        try {
            // 2. Add this time to the database
            // If entry exists, it adds to the previous time (accumulates)
            $stmt = $this->db->prepare("
                INSERT INTO daily_seat_activity (user_id, activity_date, total_seconds) 
                VALUES (?, ?, ?) 
                ON DUPLICATE KEY UPDATE total_seconds = total_seconds + ?
            ");
            $stmt->bind_param("isii", $userId, $today, $duration, $duration);
            $stmt->execute();
            $stmt->close();

            // 3. Check if they reached the target (7200 seconds = 2 Hours)
            $check = $this->db->prepare("
                SELECT total_seconds, reward_claimed 
                FROM daily_seat_activity 
                WHERE user_id = ? AND activity_date = ?
            ");
            $check->bind_param("is", $userId, $today);
            $check->execute();
            $result = $check->get_result();

            if ($row = $result->fetch_assoc()) {
                // Target: 2 Hours (7200 seconds)
                if ($row['total_seconds'] >= 3600 && $row['reward_claimed'] == 0) {
                    
                    // 4. GIVE REWARD: Add 1000 Gold
                    // (Ensure your column is named 'gold' or 'wallet')
                    $this->db->query("UPDATE users SET gold = gold + 1000 WHERE id = $userId");
                    
                    // Mark as claimed so they don't get it twice today
                    $this->db->query("UPDATE daily_seat_activity SET reward_claimed = 1 WHERE user_id = $userId AND activity_date = '$today'");
                    
                    echo "🎁 REWARD: User $userId earned 1000 gold for sitting 2 hours!\n";
                }
            }
            $check->close();

        } catch (Exception $e) {
            echo "❌ Reward Error: " . $e->getMessage() . "\n";
        }
    }
    /**
     * Get real user data from database
     */
    private function getUserInfo($userId) {
        // Query users table with both possible ID fields
        $query = "SELECT id, username, name, profile_url, email, country 
                  FROM users 
                  WHERE id = ? OR unique_user_id = ? 
                  LIMIT 1";
        
        $stmt = $this->db->prepare($query);
        if (!$stmt) {
            echo "❌ Database prepare error: " . $this->db->error . "\n";
            return null;
        }
        
        $stmt->bind_param("ss", $userId, $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $stmt->close();
            
            echo "✅ Found user in DB: ID={$user['id']}, Username={$user['username']}\n";
            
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
            echo "❌ User not found in database: $userId\n";
            
            // Fallback - still better than "User 100252"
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
    
    // public function onOpen(ConnectionInterface $conn) {
    //     $this->clients->attach($conn);
    //     $connId = $this->getConnectionId($conn);
        
    //     echo "🔗 New connection: {$connId}\n";
    // }
    public function onOpen(ConnectionInterface $conn) {
        $this->checkDatabaseConnection(); // <--- ADD THIS LINE
    $this->clients->attach($conn);
    $connId = $this->getConnectionId($conn);
    
    echo "🔗 New connection: {$connId}\n";
    
    // ✅ STEP 1: EXTRACT URL PARAMETERS
    $queryParams = [];
    if ($conn->httpRequest) {
        $queryString = $conn->httpRequest->getUri()->getQuery();
        parse_str($queryString, $queryParams);
        
        echo "📋 Raw query string: " . $queryString . "\n";
        echo "📋 Parsed query params:\n";
        print_r($queryParams);
    }
    
    $roomId = isset($queryParams['room_id']) ? (int)$queryParams['room_id'] : null;
    $userId = isset($queryParams['user_id']) ? (int)$queryParams['user_id'] : null;
    $username = $queryParams['username'] ?? null;
    $profileUrl = $queryParams['profile_url'] ?? null;
    
    echo "🎯 URL Params - Room: $roomId, User: $userId, Username: $username\n";
    
    // ✅ STEP 2: REGISTER USER IMMEDIATELY IF PARAMETERS PROVIDED
    if ($roomId && $userId) {
        echo "🔍 Attempting to register user from URL params...\n";
        
        // Get REAL user info from database
        $userInfo = $this->getUserInfo($userId);
        
        if ($userInfo) {
            // Store user connection info
            $this->userConnections[$connId] = [
                'room_id' => $roomId,
                'user_id' => $userId,
                'username' => $userInfo['username'],
                'name' => $userInfo['name'],
                'profile_url' => $userInfo['profile_url'],
                'connection' => $conn
            ];
            
            // Initialize room seats if needed
            if (!isset($this->roomSeats[$roomId])) {
                $this->initializeRoomSeats($roomId);
            }
            
            // Send current seat status to user
            $this->sendSeatUpdate($conn, $roomId);
            
            echo "✅ User {$userInfo['username']} ($userId) auto-registered in room $roomId via URL\n";
            echo "📊 Total users in room $roomId: " . $this->countUsersInRoom($roomId) . "\n";
            
            // ✅ STEP 3: BROADCAST "joined the room" message
            $this->broadcastToRoom($roomId, [
                'event' => 'user:joined',
                'data' => [
                    'room_id' => $roomId,
                    'user_id' => $userId,
                    'username' => $userInfo['username'],
                    'user_name' => $userInfo['name'],
                    'profile_url' => $userInfo['profile_url'],
                    'timestamp' => date('Y-m-d H:i:s'),
                    'message' => $userInfo['username'] . ' joined the room'
                ]
            ]);
            
        } else {
            echo "❌ User $userId not found in database for URL registration\n";
        }
    } else {
        echo "⚠️ Connection without room_id/user_id - user will need to send join_room action\n";
    }
}
    public function onMessage(ConnectionInterface $from, $msg) {
        $this->checkDatabaseConnection(); // <--- ADD THIS LINE
        try {
            $data = json_decode($msg, true);
            
            if (!$data || !isset($data['action'])) {
                $this->sendError($from, 'Invalid message format');
                return;
            }
            
            $action = $data['action'];
            $roomId = $data['room_id'] ?? null;
            $userId = $data['user_id'] ?? null;
            
            echo "📨 Action: $action, Room: $roomId, User: $userId\n";
            
            switch ($action) {
                case 'join_room':
                    $this->handleJoinRoom($from, $data);
                    break;
                    
                case 'occupy_seat':
                    $this->handleOccupySeat($from, $data);
                    break;
                    
                case 'vacate_seat':
                    $this->handleVacateSeat($from, $data);
                    break;
                    
                case 'get_seats':
                    $this->handleGetSeats($from, $data);
                    break;
                    
                case 'initialize_seats':
                    $this->handleInitializeSeats($from, $data);
                    break;
                
                case 'mic:on':
                case 'mic:off':
                    echo "🎤 Handling mic status: $action\n";
                    $this->handleMicStatus($from, $data, $action);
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
private function handleGetAllRoomMessages(ConnectionInterface $conn, $data) {
    $roomId = $data['room_id'] ?? null;
    $limit = $data['limit'] ?? 100; // Default 100 messages
    
    if (!$roomId) {
        $this->sendError($conn, 'Missing room_id');
        return;
    }
    
    try {
        // Query ALL messages from database for this room
        $query = "SELECT rm.*, u.username, u.name, u.profile_url 
                  FROM room_messages rm
                  LEFT JOIN users u ON rm.user_id = u.id OR rm.user_id = u.unique_user_id
                  WHERE rm.room_id = ?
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
private function handleGetAllSeatsInfo(ConnectionInterface $conn, $data) {
    $roomId = $data['room_id'] ?? null;
    
    if (!$roomId) {
        $this->sendError($conn, 'Missing room_id');
        return;
    }
    
    try {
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
                'is_occupied' => (bool)$row['is_occupied'],
                'is_reserved' => (bool)$row['is_reserved'],
                'reserved_until' => $row['reserved_until'],
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at']
            ];
            
            if ($row['is_occupied']) {
                $occupiedCount++;
            } else {
                $availableCount++;
            }
            
            $seats[] = $seat;
        }
        
        $stmt->close();
        
        // Get user information for occupied seats
        $occupiedSeats = [];
        foreach ($seats as $seat) {
            if ($seat['is_occupied'] && $seat['user_id']) {
                $userInfo = $this->getUserInfo($seat['user_id']);
                if ($userInfo) {
                    $seat['user_info'] = [
                        'user_id' => $userInfo['id'],
                        'username' => $userInfo['username'],
                        'name' => $userInfo['name'],
                        'profile_url' => $userInfo['profile_url']
                    ];
                }
            }
            $occupiedSeats[] = $seat;
        }
        
        // Send seats info to requester
        $this->sendSuccess($conn, 'Seats information loaded', [
            'room_id' => $roomId,
            'total_seats' => count($seats),
            'occupied_seats' => $occupiedCount,
            'available_seats' => $availableCount,
            'seats' => $occupiedSeats
        ]);
        
        echo "🪑 Sent seats info for room $roomId: " . count($seats) . " seats\n";
        
    } catch (Exception $e) {
        $this->sendError($conn, 'Error loading seats information: ' . $e->getMessage());
    }
}
private function handleSendMessage(ConnectionInterface $conn, $data) {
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
    
    // ✅ 2. Get REAL user info from database
    $userInfo = $this->getUserInfo($userId);
    if (!$userInfo) {
        $this->sendError($conn, 'User not found');
        echo "❌ User not found in database: $userId\n";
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
            'room_id' => (int)$roomId,
            'user_id' => (int)$userId,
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
    private function handleGetChatHistory(ConnectionInterface $conn, $data) {
        $roomId = $data['room_id'] ?? null;
        $limit = $data['limit'] ?? 50; // Default 50 messages
        
        if (!$roomId) {
            $this->sendError($conn, 'Missing room_id');
            return;
        }
        
        try {
            // Query messages from database
            $query = "SELECT rm.*, u.username, u.name, u.profile_url 
                      FROM room_messages rm
                      LEFT JOIN users u ON rm.user_id = u.id OR rm.user_id = u.unique_user_id
                      WHERE rm.room_id = ?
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
    private function saveMessageToDatabase($roomId, $userId, $message) {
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
    private function handleJoinRoom(ConnectionInterface $conn, $data) {
    $roomId = $data['room_id'];
    $userId = $data['user_id'];
    $connId = $this->getConnectionId($conn);
    
    echo "🔄 Join Room Request - Room: $roomId, User: $userId, ConnID: $connId\n";
    
    // ✅ Check if user is already registered via URL parameters
    if (isset($this->userConnections[$connId])) {
        echo "ℹ️ User already registered via URL, updating room info if needed\n";
        
        // Check if user is trying to join a different room
        if ($this->userConnections[$connId]['room_id'] != $roomId) {
            echo "🔄 User changing rooms from {$this->userConnections[$connId]['room_id']} to $roomId\n";
        }
    }
    
    // Get REAL user info
    $userInfo = $this->getUserInfo($userId);
    if (!$userInfo) {
        $this->sendError($conn, 'User not found');
        return;
    }
    
    // Store/Update user connection info
    $this->userConnections[$connId] = [
        'room_id' => $roomId,
        'user_id' => $userId,
        'username' => $userInfo['username'],
        'name' => $userInfo['name'],
        'profile_url' => $userInfo['profile_url'],
        'connection' => $conn
    ];
    
    // Initialize room seats if needed
    if (!isset($this->roomSeats[$roomId])) {
        $this->initializeRoomSeats($roomId);
    }
    
    // Send current seat status to user
    $this->sendSeatUpdate($conn, $roomId);
    
    // ✅ BROADCAST "joined the room" message to ALL users
    $this->broadcastToRoom($roomId, [
        'event' => 'user:joined',
        'data' => [
            'room_id' => $roomId,
            'user_id' => $userId,
            'username' => $userInfo['username'],
            'user_name' => $userInfo['name'],
            'profile_url' => $userInfo['profile_url'],
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => $userInfo['username'] . ' joined the room'
        ]
    ]);
    
    echo "👤 User {$userInfo['username']} ($userId) joined room $roomId\n";
    echo "📊 Total users in room $roomId: " . $this->countUsersInRoom($roomId) . "\n";
}
/**
 * ✅ Helper method to count users in a room
 */
private function countUsersInRoom($roomId) {
    $count = 0;
    foreach ($this->userConnections as $userInfo) {
        if ($userInfo['room_id'] == $roomId) {
            $count++;
        }
    }
    return $count;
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
private function broadcastToRoom($roomId, $message) {
    $messageJson = json_encode($message);
    $eventName = $message['event'] ?? 'unknown';
    $broadcastCount = 0;
    $userIds = [];
    
    echo "📡 Attempting to broadcast {$eventName} to room {$roomId}\n";
    echo "📊 Users currently registered in room {$roomId}:\n";
    
    // List all users in the room
    foreach ($this->userConnections as $connId => $userInfo) {
        if ($userInfo['room_id'] == $roomId) {
            echo "   👤 {$userInfo['username']} (ID: {$userInfo['user_id']}, Conn: $connId)\n";
            $userIds[] = $userInfo['user_id'];
        }
    }
    
    echo "📤 Broadcasting to " . count($userIds) . " users\n";
    
    // Actually send the message
    foreach ($this->userConnections as $connId => $userInfo) {
        if ($userInfo['room_id'] == $roomId && isset($userInfo['connection'])) {
            try {
                $userInfo['connection']->send($messageJson);
                $broadcastCount++;
                echo "   ✅ Sent to {$userInfo['username']} ($connId)\n";
            } catch (Exception $e) {
                echo "❌ Error broadcasting to connection {$connId}: {$e->getMessage()}\n";
                unset($this->userConnections[$connId]);
            }
        }
    }
    
    echo "📡 Broadcasted {$eventName} to {$broadcastCount} users in room {$roomId}\n";
    echo "==========================================\n";
    
    if ($broadcastCount === 0) {
        echo "⚠️ WARNING: Message was NOT broadcasted to any users!\n";
        echo "💡 Check if users are being registered in onOpen() or join_room\n";
    }
}
    /**
     * Handle seat occupation with REAL user data
     */
    private function handleOccupySeat(ConnectionInterface $conn, $data) {
        $roomId = $data['room_id'];
        $userId = $data['user_id'];
        $seatNumber = $data['seat_number'];
        
        // Validate inputs
        if (!$this->validateSeatInputs($roomId, $userId, $seatNumber)) {
            $this->sendError($conn, 'Invalid inputs');
            return;
        }
        
        // Check if room exists
        if (!isset($this->roomSeats[$roomId])) {
            $this->sendError($conn, 'Room not found');
            return;
        }
        
        // Check if seat exists
        if (!isset($this->roomSeats[$roomId][$seatNumber])) {
            $this->sendError($conn, 'Seat not found');
            return;
        }
        
        $seat = &$this->roomSeats[$roomId][$seatNumber];
        
        // Check if seat is available
        if ($seat['is_occupied']) {
            $this->sendError($conn, 'Seat is already occupied');
            return;
        }
        
        // Seat lock: if seat is reserved (locked), only room owner can assign via invite_to_seat API
        if (!empty($seat['is_reserved'])) {
            $this->sendError($conn, 'This seat is locked. Only the room owner can assign it via invite.');
            return;
        }
        
        // Check if user is already seated
        foreach ($this->roomSeats[$roomId] as $seatData) {
            if ($seatData['user_id'] == $userId && $seatData['is_occupied']) {
                $this->sendError($conn, 'You are already seated in this room');
                return;
            }
        }
        
        // Get REAL user info
        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            return;
        }
        
        // Occupy the seat with REAL user data
        $seat['is_occupied'] = true;
        $seat['user_id'] = $userId;
        $seat['occupied_at'] = date('Y-m-d H:i:s');
        $seat['username'] = $userInfo['username'];
        $seat['name'] = $userInfo['name'];
        $seat['profile_url'] = $userInfo['profile_url'];
        
        // ✅ BROADCAST with REAL user data
        $this->broadcastToRoom($roomId, [
            'event' => 'seat:occupied',
            'data' => [
                'room_id' => $roomId,
                'seat_number' => $seatNumber,
                'user_id' => $userId,
                'username' => $userInfo['username'],
                'user_name' => $userInfo['name'],
                'profile_url' => $userInfo['profile_url'],
                'seat_data' => $seat
            ]
        ]);
        
        $this->sendSuccess($conn, 'Seat occupied successfully', [
            'seat_number' => $seatNumber,
            'user_id' => $userId,
            'username' => $userInfo['username']
        ]);
        
        echo "✅ User {$userInfo['username']} occupied seat $seatNumber in room $roomId\n";
    }
    
    /**
     * Handle mic status with REAL user data
     */
    private function handleMicStatus(ConnectionInterface $conn, $data, $action) {
        $roomId = $data['room_id'] ?? null;
        $userId = $data['user_id'] ?? null;
        $isMuted = $data['is_muted'] ?? ($action === 'mic:off' ? 1 : 0);
        $seatNumber = $data['seat_number'] ?? null;
        
        if (!$roomId || !$userId) {
            $this->sendError($conn, 'Missing room_id or user_id');
            return;
        }
        
        // Get REAL user info
        $userInfo = $this->getUserInfo($userId);
        if (!$userInfo) {
            $this->sendError($conn, 'User not found');
            return;
        }
        
        // ✅ BROADCAST to ALL users in room with REAL user data
        $this->broadcastToRoom($roomId, [
            'event' => $action, // 'mic:on' or 'mic:off'
            'data' => [
                'room_id' => $roomId,
                'user_id' => $userId,
                'username' => $userInfo['username'],
                'user_name' => $userInfo['name'],
                'seat_number' => $seatNumber,
                'is_muted' => $isMuted,
                'profile_url' => $userInfo['profile_url']
            ]
        ]);
        
        // ✅ Send success response to sender
        $this->sendSuccess($conn, 'Mic status updated', [
            'room_id' => $roomId,
            'user_id' => $userId,
            'is_muted' => $isMuted
        ]);
        
        echo "🎤 Mic $action for {$userInfo['username']} in room $roomId (muted: $isMuted)\n";
    }
    
    // ==================== EXISTING METHODS (Keep as is) ====================
    
    private function handleVacateSeat(ConnectionInterface $conn, $data) {
        $roomId = $data['room_id'];
        $userId = $data['user_id'];
        
        if (!isset($this->roomSeats[$roomId])) {
            $this->sendError($conn, 'Room not found');
            return;
        }
        
        $vacatedSeat = null;
        
        foreach ($this->roomSeats[$roomId] as $seatNumber => &$seat) {
            // / 🔥 ADD THIS LINE HERE 🔥
                $this->checkAndRewardSeatTime($userId, $seat['occupied_at']);
            if ($seat['user_id'] == $userId && $seat['is_occupied']) {
                $seat['is_occupied'] = false;
                $seat['user_id'] = null;
                $seat['occupied_at'] = null;
                $vacatedSeat = $seatNumber;
                break;
            }
        }
        
        if ($vacatedSeat !== null) {
            $this->broadcastToRoom($roomId, [
                'event' => 'seat:vacated',
                'data' => [
                    'room_id' => $roomId,
                    'seat_number' => $vacatedSeat,
                    'user_id' => $userId
                ]
            ]);
            
            $this->sendSuccess($conn, 'Seat vacated successfully');
            echo "🔄 User $userId vacated seat $vacatedSeat in room $roomId\n";
        } else {
            $this->sendError($conn, 'You are not seated in this room');
        }
    }
    
    private function handleGetSeats(ConnectionInterface $conn, $data) {
        $roomId = $data['room_id'];
        
        if (!isset($this->roomSeats[$roomId])) {
            $this->initializeRoomSeats($roomId);
        }
        
        $this->sendSeatUpdate($conn, $roomId);
    }
    
    private function handleInitializeSeats(ConnectionInterface $conn, $data) {
        $roomId = $data['room_id'];
        $this->initializeRoomSeats($roomId);
        $this->sendSeatUpdate($conn, $roomId);
        $this->sendSuccess($conn, 'Seats initialized successfully');
    }
    
    public function onClose(ConnectionInterface $conn) {
        $this->checkDatabaseConnection(); // <--- ADD THIS LINE
        $this->handleUserDisconnect($conn);
        $this->clients->detach($conn);
        $connId = $this->getConnectionId($conn);
        echo "❌ Connection closed: {$connId}\n";
    }
    
    public function onError(ConnectionInterface $conn, \Exception $e) {
        $connId = $this->getConnectionId($conn);
        echo "❌ Error for connection {$connId}: {$e->getMessage()}\n";
        $conn->close();
    }
    
    private function getConnectionId(ConnectionInterface $conn) {
        return spl_object_hash($conn);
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
    
    private function validateSeatInputs($roomId, $userId, $seatNumber) {
        return !empty($roomId) && !empty($userId) && 
               $seatNumber >= 1 && $seatNumber <= 20;
    }
    
    private function initializeRoomSeats($roomId) {
        $this->roomSeats[$roomId] = [];
        
        for ($i = 1; $i <= 20; $i++) {
            $this->roomSeats[$roomId][$i] = [
                'seat_number' => $i,
                'is_occupied' => false,
                'user_id' => null,
                'username' => null,
                'name' => null,
                'profile_url' => null,
                'occupied_at' => null,
                'is_reserved' => false
            ];
        }
        
        echo "🎯 Initialized 20 seats for room $roomId\n";
    }
    
    private function sendSeatUpdate(ConnectionInterface $conn, $roomId) {
        if (!isset($this->roomSeats[$roomId])) {
            $this->initializeRoomSeats($roomId);
        }
        
        $occupiedCount = 0;
        $availableCount = 0;
        
        foreach ($this->roomSeats[$roomId] as $seat) {
            if ($seat['is_occupied']) {
                $occupiedCount++;
            } else {
                $availableCount++;
            }
        }
        
        $response = [
            "event" => "seats:update",
            "data" => [
                "room_id" => (int)$roomId,
                "total_seats" => 20,
                "occupied_seats" => $occupiedCount,
                "available_seats" => $availableCount,
                "seats" => array_values($this->roomSeats[$roomId])
            ]
        ];
        
        $conn->send(json_encode($response));
    }
    
    private function handleUserDisconnect(ConnectionInterface $conn) {
        $connId = $this->getConnectionId($conn);
        
        if (isset($this->userConnections[$connId])) {
            $userInfo = $this->userConnections[$connId];
            $roomId = $userInfo['room_id'];
            $userId = $userInfo['user_id'];
            
            $userData = $this->getUserInfo($userId);
            
            if (isset($this->roomSeats[$roomId])) {
                foreach ($this->roomSeats[$roomId] as $seatNumber => &$seat) {
                    if ($seat['user_id'] == $userId && $seat['is_occupied']) {
                        // 🔥 ADD THIS LINE HERE 🔥
                        $this->checkAndRewardSeatTime($userId, $seat['occupied_at']);
                        $seat['is_occupied'] = false;
                        $seat['user_id'] = null;
                        $seat['username'] = null;
                        $seat['name'] = null;
                        $seat['profile_url'] = null;
                        $seat['occupied_at'] = null;
                        
                        $this->broadcastToRoom($roomId, [
                            'event' => 'seat:vacated',
                            'data' => [
                                'room_id' => $roomId,
                                'seat_number' => $seatNumber,
                                'user_id' => $userId,
                                'username' => $userData['username'],
                                'user_name' => $userData['name'],
                                'reason' => 'user_disconnected',
                                'profile_url' => $userData['profile_url']
                            ]
                        ]);
                        
                        echo "🔌 User {$userData['username']} disconnected, seat $seatNumber vacated\n";
                        break;
                    }
                }
            }
            
            $this->broadcastToRoom($roomId, [
                'event' => 'user:left',
                'data' => [
                    'room_id' => $roomId,
                    'user_id' => $userId,
                    'username' => $userData['username'],
                    'user_name' => $userData['name'],
                    'profile_url' => $userData['profile_url'],
                    'timestamp' => date('Y-m-d H:i:s'),
                    'message' => $userData['username'] . ' left the room'
                ]
            ]);
            
            unset($this->userConnections[$connId]);
        }
    }
}

// 🚀 Start the server
echo "🚀 Starting Seat WebSocket Server...\n";
echo "💡 Make sure port 8083 is not blocked by firewall\n";

$port = 8083;

$server = IoServer::factory(
    new HttpServer(
        new WsServer(
            new SeatWebSocket()
        )
    ),
    $port
);

echo "✅ Seat WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "🗄️ Database integration: ACTIVE\n";
echo "💬 Message broadcasting: ENABLED\n";

$server->run();
?>




















