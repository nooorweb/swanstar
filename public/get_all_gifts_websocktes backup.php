<?php
/**
 * GIFTS MANAGEMENT WEBSOCKET SERVER
 * Real-time gift management using WebSockets
 * Handles gift listing, filtering, sending, and real-time updates
 */

require_once 'vendor/autoload.php';
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class GiftsWebSocket implements MessageComponentInterface {
    protected $clients;
    protected $userConnections;
    protected $giftsData;
    protected $conn; // Database connection
    

    public function __construct() {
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
    private function initializeDatabase() {
        try {
            // Include your config file
// Include WebSocket-specific config (no headers/sessions)
            include 'websocket_config.php';            
            $this->conn = $conn;
            echo "✅ Database connection established\n";
        } catch (Exception $e) {
            echo "❌ Database connection failed: " . $e->getMessage() . "\n";
        }
    }

    public function onOpen(ConnectionInterface $conn) {
        $this->clients->attach($conn);
        $connId = $this->getConnectionId($conn);
        
        // ✅ Extract query parameters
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
                
                echo "👤 User $userId connected (Connection: $connId)\n";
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

            $action = $data['action'];
            $userId = $data['user_id'] ?? null;

            echo "📨 Action: $action, User: $userId\n";

            switch ($action) {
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
                    
                case 'get_user_balance':
                    $this->handleGetUserBalance($from, $data);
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
            echo "👋 User {$userInfo['user_id']} disconnected (Connection: $connId)\n";
            unset($this->userConnections[$connId]);
        }
        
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
     * Handle get all gifts request
     */
    private function handleGetGifts(ConnectionInterface $conn, $data) {
        try {
            $filters = [
                'category' => $data['category'] ?? 'all',
                'coin_type' => $data['coin_type'] ?? 'all',
                'is_active' => $data['is_active'] ?? 1,
                'limit' => $data['limit'] ?? 50,
                'offset' => $data['offset'] ?? 0,
                'page' => $data['page'] ?? 1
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
    private function handleGetGiftById(ConnectionInterface $conn, $data) {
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
    private function handleFilterGifts(ConnectionInterface $conn, $data) {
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
    private function handleSearchGifts(ConnectionInterface $conn, $data) {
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
    private function handleRefreshGifts(ConnectionInterface $conn, $data) {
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

    /**
     * Handle send gift - IMPLEMENTED FROM YOUR SEND_GIFT.PHP
     */
    // private function handleSendGift(ConnectionInterface $conn, $data) {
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

    //     // Check if sender and receiver are the same
    //     // if ($sender_id === $receiver_id) {
    //     //     $this->sendError($conn, 'Cannot send gift to yourself');
    //     //     return;
    //     // }

    //     try {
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
    //         $coin_type = $gift['coin_type'];
            
    //         // ✅ Check if both users are seated in the room (if room_id provided)
    //         if (!empty($room_id)) {
    //             $check_seats = $this->conn->prepare("
    //                 SELECT 
    //                     (SELECT seat_number FROM room_seats WHERE room_id = ? AND user_id = ? AND is_occupied = TRUE) as sender_seat,
    //                     (SELECT seat_number FROM room_seats WHERE room_id = ? AND user_id = ? AND is_occupied = TRUE) as receiver_seat
    //             ");
    //             $check_seats->bind_param("iiii", $room_id, $sender_id, $room_id, $receiver_id);
    //             $check_seats->execute();
    //             $seats_result = $check_seats->get_result();
    //             $seats_data = $seats_result->fetch_assoc();
                
    //             if (empty($seats_data['sender_seat'])) {
    //                 $this->conn->rollback();
    //                 $this->sendError($conn, 'Sender is not seated in this room. Only seated users can send gifts.');
    //                 return;
    //             }
                
    //             if (empty($seats_data['receiver_seat'])) {
    //                 $this->conn->rollback();
    //                 $this->sendError($conn, 'Receiver is not seated in this room. Only seated users can receive gifts.');
    //                 return;
    //             }
                
    //             $sender_seat = $seats_data['sender_seat'];
    //             $receiver_seat = $seats_data['receiver_seat'];
    //         }
            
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
            
    //         if ($coin_type === 'gold' && $sender_coins['gold_coins'] < $gift_price) {
    //             $this->conn->rollback();
    //             $this->sendError($conn, 'Insufficient gold coins balance');
    //             return;
    //         }
            
    //         if ($coin_type === 'diamond' && $sender_coins['diamond_coins'] < $gift_price) {
    //             $this->conn->rollback();
    //             $this->sendError($conn, 'Insufficient diamond coins balance');
    //             return;
    //         }
            
    //         // ✅ Get or create receiver coins account
    //         $receiver_coins_stmt = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
    //         $receiver_coins_stmt->bind_param("i", $receiver_id);
    //         $receiver_coins_stmt->execute();
    //         $receiver_coins_result = $receiver_coins_stmt->get_result();
            
    //         if ($receiver_coins_result->num_rows === 0) {
    //             // Create receiver coins account
    //             $create_receiver = $this->conn->prepare("
    //                 INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
    //                 VALUES (?, 0.00, 0.00)
    //             ");
    //             $create_receiver->bind_param("i", $receiver_id);
    //             $create_receiver->execute();
    //         }
            
    //         // ✅ Update sender's coins (deduct)
    //         if ($coin_type === 'gold') {
    //             $update_sender = $this->conn->prepare("
    //                 UPDATE user_coins 
    //                 SET gold_coins = gold_coins - ?, updated_at = NOW() 
    //                 WHERE user_id = ?
    //             ");
    //         } else {
    //             $update_sender = $this->conn->prepare("
    //                 UPDATE user_coins 
    //                 SET diamond_coins = diamond_coins - ?, updated_at = NOW() 
    //                 WHERE user_id = ?
    //             ");
    //         }
    //         $update_sender->bind_param("di", $gift_price, $sender_id);
    //         $update_sender->execute();
            
    //         // ✅ Record gift transaction
    //         $transaction_stmt = $this->conn->prepare("
    //             INSERT INTO gift_transactions 
    //             (sender_id, receiver_id, gift_id, gift_price, coin_type, room_id, seat_number, created_at) 
    //             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    //         ");
    //         $transaction_stmt->bind_param("iiidsii", $sender_id, $receiver_id, $gift_id, $gift_price, $coin_type, $room_id, $seat_number);
    //         $transaction_stmt->execute();
            
    //         $transaction_id = $transaction_stmt->insert_id;
            
    //         // ✅ Record gift message in room (if room_id provided)
    //         $gift_message_text = '';
    //         if (!empty($room_id)) {
    //             $gift_message = $this->conn->prepare("
    //                 INSERT INTO room_messages (room_id, user_id, message) 
    //                 VALUES (?, ?, ?)
    //             ");
                
    //             // Get usernames for the message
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
            
    //         echo "✅ Gift sent from user $sender_id to user $receiver_id (Gift ID: $gift_id)\n";
            
    //     } catch (Exception $e) {
    //         $this->conn->rollback();
    //         $this->sendError($conn, 'Gift sending failed: ' . $e->getMessage());
    //     }
    // }
private function handleSendGift(ConnectionInterface $conn, $data) {
    $sender_id = $data['sender_id'] ?? 0;
    $receiver_id = $data['receiver_id'] ?? 0;
    $gift_id = $data['gift_id'] ?? 0;
    $room_id = $data['room_id'] ?? null;
    $seat_number = $data['seat_number'] ?? null;

    // Validate required fields
    if ($sender_id <= 0 || $receiver_id <= 0 || $gift_id <= 0) {
        $this->sendError($conn, 'Missing required fields: sender_id, receiver_id, gift_id');
        return;
    }

    try {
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
        $gift_price = $gift['gift_price'];
        $coin_type = $gift['coin_type'];
        
        // ✅ Check if both users are seated in the room (if room_id provided)
        // if (!empty($room_id)) {
        //     $check_seats = $this->conn->prepare("
        //         SELECT 
        //             (SELECT seat_number FROM room_seats WHERE room_id = ? AND user_id = ? AND is_occupied = TRUE) as sender_seat,
        //             (SELECT seat_number FROM room_seats WHERE room_id = ? AND user_id = ? AND is_occupied = TRUE) as receiver_seat
        //     ");
        //     $check_seats->bind_param("iiii", $room_id, $sender_id, $room_id, $receiver_id);
        //     $check_seats->execute();
        //     $seats_result = $check_seats->get_result();
        //     $seats_data = $seats_result->fetch_assoc();
            
        //     if (empty($seats_data['sender_seat'])) {
        //         $this->conn->rollback();
        //         $this->sendError($conn, 'Sender is not seated in this room. Only seated users can send gifts.');
        //         return;
        //     }
            
        //     if (empty($seats_data['receiver_seat'])) {
        //         $this->conn->rollback();
        //         $this->sendError($conn, 'Receiver is not seated in this room. Only seated users can receive gifts.');
        //         return;
        //     }
            
        //     $sender_seat = $seats_data['sender_seat'];
        //     $receiver_seat = $seats_data['receiver_seat'];
        // }
        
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
        
        if ($coin_type === 'gold' && $sender_coins['gold_coins'] < $gift_price) {
            $this->conn->rollback();
            $this->sendError($conn, 'Insufficient gold coins balance');
            return;
        }
        
        if ($coin_type === 'diamond' && $sender_coins['diamond_coins'] < $gift_price) {
            $this->conn->rollback();
            $this->sendError($conn, 'Insufficient diamond coins balance');
            return;
        }
        
        // ✅ Get or create receiver coins account
        $receiver_coins_stmt = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
        $receiver_coins_stmt->bind_param("i", $receiver_id);
        $receiver_coins_stmt->execute();
        $receiver_coins_result = $receiver_coins_stmt->get_result();
        
        if ($receiver_coins_result->num_rows === 0) {
            // Create receiver coins account
            $create_receiver = $this->conn->prepare("
                INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
                VALUES (?, 0.00, 0.00)
            ");
            $create_receiver->bind_param("i", $receiver_id);
            $create_receiver->execute();
        }
        
        // ✅ Update sender's coins (deduct)
        if ($coin_type === 'gold') {
            $update_sender = $this->conn->prepare("
                UPDATE user_coins 
                SET gold_coins = gold_coins - ?, updated_at = NOW() 
                WHERE user_id = ?
            ");
        } else {
            $update_sender = $this->conn->prepare("
                UPDATE user_coins 
                SET diamond_coins = diamond_coins - ?, updated_at = NOW() 
                WHERE user_id = ?
            ");
        }
        $update_sender->bind_param("di", $gift_price, $sender_id);
        $update_sender->execute();
        
        // ✅ Record gift transaction
        $transaction_stmt = $this->conn->prepare("
            INSERT INTO gift_transactions 
            (sender_id, receiver_id, gift_id, gift_price, coin_type, room_id, seat_number, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $transaction_stmt->bind_param("iiidsii", $sender_id, $receiver_id, $gift_id, $gift_price, $coin_type, $room_id, $seat_number);
        $transaction_stmt->execute();
        
        $transaction_id = $transaction_stmt->insert_id;
        
        // ✅ Record gift message in room (if room_id provided)
        $gift_message_text = '';
        if (!empty($room_id)) {
            $gift_message = $this->conn->prepare("
                INSERT INTO room_messages (room_id, user_id, message) 
                VALUES (?, ?, ?)
            ");
            
            $get_names = $this->conn->prepare("
                SELECT 
                    (SELECT username FROM users WHERE id = ?) as sender_name,
                    (SELECT username FROM users WHERE id = ?) as receiver_name
            ");
            $get_names->bind_param("ii", $sender_id, $receiver_id);
            $get_names->execute();
            $names_result = $get_names->get_result();
            $names = $names_result->fetch_assoc();
            
            $gift_message_text = "🎁 " . $names['sender_name'] . " sent a " . $gift['gift_name'] . " gift to " . $names['receiver_name'] . "!";
            $gift_message->bind_param("iis", $room_id, $sender_id, $gift_message_text);
            $gift_message->execute();
        }
        
        // ✅ Commit transaction
        $this->conn->commit();
        
        // ✅ Get updated sender balance
        $updated_sender = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
        $updated_sender->bind_param("i", $sender_id);
        $updated_sender->execute();
        $sender_balance = $updated_sender->get_result()->fetch_assoc();
        
        // ✅ Send success response to sender
        $this->sendSuccess($conn, 'Gift sent successfully', [
            "transaction_id" => $transaction_id,
            "sender_id" => $sender_id,
            "receiver_id" => $receiver_id,
            "gift_id" => $gift_id,
            "gift_name" => $gift['gift_name'],
            "gift_price" => $gift_price,
            "coin_type" => $coin_type,
            "room_id" => $room_id,
            "seat_number" => $seat_number,
            "sender_balance" => $sender_balance,
            "gift_message" => $gift_message_text,
            "timestamp" => date("Y-m-d H:i:s")
        ]);
        
        // ✅ Broadcast gift event to room (if room_id provided)
        if (!empty($room_id)) {
            $this->broadcastGiftToRoom($room_id, [
                'event' => 'gift:sent',
                'data' => [
                    'sender_id' => $sender_id,
                    'receiver_id' => $receiver_id,
                    'gift_id' => $gift_id,
                    'gift_name' => $gift['gift_name'],
                    'gift_image' => $gift['gift_image'],
                    'gift_price' => $gift_price,
                    'coin_type' => $coin_type,
                    'room_id' => $room_id,
                    'message' => $gift_message_text,
                    'timestamp' => date("Y-m-d H:i:s")
                ]
            ]);
        }
        
        echo "✅ Gift sent from user $sender_id to user $receiver_id (Gift ID: $gift_id)\n";
        
    } catch (Exception $e) {
        $this->conn->rollback();
        $this->sendError($conn, 'Gift sending failed: ' . $e->getMessage());
    }
}



// private function handleSendGift(ConnectionInterface $conn, $data) {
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
//         $coin_type = $gift['coin_type'];
        
//         // ✅ REMOVED: Seat validation checks - users can send/receive gifts without being seated
        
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
        
//         if ($coin_type === 'gold' && $sender_coins['gold_coins'] < $gift_price) {
//             $this->conn->rollback();
//             $this->sendError($conn, 'Insufficient gold coins balance');
//             return;
//         }
        
//         if ($coin_type === 'diamond' && $sender_coins['diamond_coins'] < $gift_price) {
//             $this->conn->rollback();
//             $this->sendError($conn, 'Insufficient diamond coins balance');
//             return;
//         }
        
//         // ✅ Get or create receiver coins account
//         $receiver_coins_stmt = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
//         $receiver_coins_stmt->bind_param("i", $receiver_id);
//         $receiver_coins_stmt->execute();
//         $receiver_coins_result = $receiver_coins_stmt->get_result();
        
//         if ($receiver_coins_result->num_rows === 0) {
//             // Create receiver coins account
//             $create_receiver = $this->conn->prepare("
//                 INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
//                 VALUES (?, 0.00, 0.00)
//             ");
//             $create_receiver->bind_param("i", $receiver_id);
//             $create_receiver->execute();
//         }
        
//         // ✅ Update sender's coins (deduct)
//         if ($coin_type === 'gold') {
//             $update_sender = $this->conn->prepare("
//                 UPDATE user_coins 
//                 SET gold_coins = gold_coins - ?, updated_at = NOW() 
//                 WHERE user_id = ?
//             ");
//         } else {
//             $update_sender = $this->conn->prepare("
//                 UPDATE user_coins 
//                 SET diamond_coins = diamond_coins - ?, updated_at = NOW() 
//                 WHERE user_id = ?
//             ");
//         }
//         $update_sender->bind_param("di", $gift_price, $sender_id);
//         $update_sender->execute();
        
//         // ✅ Record gift transaction
//         $transaction_stmt = $this->conn->prepare("
//             INSERT INTO gift_transactions 
//             (sender_id, receiver_id, gift_id, gift_price, coin_type, room_id, seat_number, created_at) 
//             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
//         ");
//         $transaction_stmt->bind_param("iiidsii", $sender_id, $receiver_id, $gift_id, $gift_price, $coin_type, $room_id, $seat_number);
//         $transaction_stmt->execute();
        
//         $transaction_id = $transaction_stmt->insert_id;
        
//         // ✅ Record gift message in room (if room_id provided)
//         $gift_message_text = '';
//         if (!empty($room_id)) {
//             $gift_message = $this->conn->prepare("
//                 INSERT INTO room_messages (room_id, user_id, message) 
//                 VALUES (?, ?, ?)
//             ");
            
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
        
//         echo "✅ Gift sent from user $sender_id to user $receiver_id (Gift ID: $gift_id)\n";
        
//     } catch (Exception $e) {
//         $this->conn->rollback();
//         $this->sendError($conn, 'Gift sending failed: ' . $e->getMessage());
//     }
// }
    /**
     * Handle get user balance
     */
    private function handleGetUserBalance(ConnectionInterface $conn, $data) {
        $user_id = $data['user_id'] ?? null;
        
        if (!$user_id) {
            $this->sendError($conn, 'Missing user_id');
            return;
        }
        
        try {
            $balance_stmt = $this->conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
            $balance_stmt->bind_param("i", $user_id);
            $balance_stmt->execute();
            $balance_result = $balance_stmt->get_result();
            
            if ($balance_result->num_rows === 0) {
                $this->sendError($conn, 'User balance not found');
                return;
            }
            
            $balance = $balance_result->fetch_assoc();
            
            $this->sendSuccess($conn, 'Balance retrieved successfully', [
                'user_id' => $user_id,
                'gold_coins' => $balance['gold_coins'],
                'diamond_coins' => $balance['diamond_coins'],
                'updated_at' => $balance['updated_at']
            ]);
            
        } catch (Exception $e) {
            $this->sendError($conn, 'Failed to get balance: ' . $e->getMessage());
        }
    }

    /**
     * Broadcast gift event to all users in a room
     */
    private function broadcastGiftToRoom($roomId, $message) {
        foreach ($this->userConnections as $connId => $userInfo) {
            // You might want to check if user is in the specific room
            // For now, we'll broadcast to all connections
            try {
                $userInfo['connection']->send(json_encode($message));
                echo "📤 Broadcasted gift event to user {$userInfo['user_id']}\n";
            } catch (Exception $e) {
                echo "❌ Error broadcasting to connection {$connId}: {$e->getMessage()}\n";
                unset($this->userConnections[$connId]);
            }
        }
    }

    /**
     * Fetch gifts from database
     */
    private function fetchGiftsFromDatabase($filters) {
        if (!$this->conn) {
            throw new Exception("Database connection not available");
        }

        $whereConditions = ["is_active = " . ($filters['is_active'] ?? 1)];
        $params = [];
        $paramTypes = '';
        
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
        
        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
        $limit = isset($filters['limit']) ? "LIMIT " . intval($filters['limit']) : '';
        $offset = isset($filters['offset']) ? "OFFSET " . intval($filters['offset']) : '';
        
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
        
        $gifts = [];
        while ($gift = $result->fetch_assoc()) {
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
                "filters" => $filters,
                "gifts" => $gifts
            ]
        ];
    }

    /**
     * Fetch single gift by ID
     */
    private function fetchGiftByIdFromDatabase($giftId) {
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
                "created_at" => $gift['created_at'] ?? '',
                "updated_at" => $gift['updated_at'] ?? ''
            ]
        ];
    }

    /**
     * Search gifts in database
     */
    private function searchGiftsInDatabase($searchTerm) {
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
        
        $gifts = [];
        while ($gift = $result->fetch_assoc()) {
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
echo "🚀 Starting Gifts WebSocket Server...\n";

$port = 8085;

$server = IoServer::factory(
    new HttpServer(
        new WsServer(
            new GiftsWebSocket()
        )
    ),
    $port
);

echo "✅ Gifts WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "💡 Make sure to allow port $port in your firewall\n";

$server->run();
?>




