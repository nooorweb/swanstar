<?php
require_once 'config.php';
require_once __DIR__ . '/room_country_helper.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

class RoomSocketServer {
    private $clients;
    private $rooms;
    
    public function __construct() {
        $this->clients = [];
        $this->rooms = [];
    }
    
    public function start($host = '0.0.0.0', $port = 8080) {
        $socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);
        socket_bind($socket, $host, $port);
        socket_listen($socket);
        
        echo "🚀 Room Socket Server started on $host:$port\n";
        
        while (true) {
            $read = array_merge([$socket], $this->clients);
            $write = $except = null;
            
            if (socket_select($read, $write, $except, 0) < 1) {
                continue;
            }
            
            // New connection
            if (in_array($socket, $read)) {
                $newClient = socket_accept($socket);
                $this->clients[] = $newClient;
                $key = array_search($socket, $read);
                unset($read[$key]);
                
                echo "🔗 New client connected\n";
            }
            
            // Handle messages from clients
            foreach ($read as $client) {
                $data = @socket_read($client, 1024, PHP_NORMAL_READ);
                
                if ($data === false || trim($data) === '') {
                    // Client disconnected
                    $this->handleDisconnect($client);
                    continue;
                }
                
                $this->handleMessage($client, trim($data));
            }
        }
    }
    
    private function handleMessage($client, $data) {
        try {
            $message = json_decode($data, true);
            
            if (!$message || !isset($message['action'])) {
                $this->sendToClient($client, [
                    'status' => 'error',
                    'message' => 'Invalid message format'
                ]);
                return;
            }
            
            $action = $message['action'];
            $userId = $message['user_id'] ?? null;
            $roomId = $message['room_id'] ?? null;
            
            switch ($action) {
                case 'join_room':
                    $this->handleJoinRoom($client, $userId, $roomId, $message);
                    break;
                    
                case 'leave_room':
                    $this->handleLeaveRoom($client, $userId, $roomId);
                    break;
                    
                case 'get_room_users':
                    $this->handleGetRoomUsers($client, $roomId);
                    break;
                    
                default:
                    $this->sendToClient($client, [
                        'status' => 'error',
                        'message' => 'Unknown action'
                    ]);
            }
            
        } catch (Exception $e) {
            $this->sendToClient($client, [
                'status' => 'error',
                'message' => 'Server error: ' . $e->getMessage()
            ]);
        }
    }
    
    private function handleJoinRoom($client, $userId, $roomId, $message) {
        global $conn;
        
        if (!$userId || !$roomId) {
            $this->sendToClient($client, [
                'status' => 'error',
                'message' => 'Missing user_id or room_id'
            ]);
            return;
        }
        
        try {
            // Check if room exists
            $stmt = $conn->prepare("SELECT id, is_private, password FROM rooms WHERE id = ?");
            $stmt->bind_param("i", $roomId);
            $stmt->execute();
            $result = $stmt->get_result();
            $room = $result->fetch_assoc();
            
            if (!$room) {
                $this->sendToClient($client, [
                    'status' => 'error',
                    'message' => 'Room not found'
                ]);
                return;
            }
            
            // Check password if room is private
            if ($room['is_private'] && !empty($room['password'])) {
                $password = $message['password'] ?? '';
                if (empty($password) || !password_verify($password, $room['password'])) {
                    $this->sendToClient($client, [
                        'status' => 'error',
                        'message' => 'Invalid room password'
                    ]);
                    return;
                }
            }
            
            // Check if user already in room
            $check = $conn->prepare("SELECT id FROM room_participants WHERE room_id = ? AND user_id = ?");
            $check->bind_param("ii", $roomId, $userId);
            $check->execute();
            $check_result = $check->get_result();
            
            if ($check_result->num_rows > 0) {
                $this->sendToClient($client, [
                    'status' => 'success',
                    'message' => 'User already in room',
                    'action' => 'join_room'
                ]);
            } else {
                $countryDeny = room_join_country_deny_payload($conn, (int) $userId, (int) $roomId);
                if ($countryDeny !== null) {
                    $this->sendToClient($client, $countryDeny);
                    return;
                }
                // Add user to room
                $is_host = 0;
                $insert = $conn->prepare("INSERT INTO room_participants (room_id, user_id, is_host, joined_at) VALUES (?, ?, ?, NOW())");
                $insert->bind_param("iii", $roomId, $userId, $is_host);
                
                if ($insert->execute()) {
                    $this->sendToClient($client, [
                        'status' => 'success',
                        'message' => 'Joined room successfully',
                        'action' => 'join_room',
                        'data' => [
                            'room_id' => $roomId,
                            'user_id' => $userId
                        ]
                    ]);
                } else {
                    $this->sendToClient($client, [
                        'status' => 'error',
                        'message' => 'Failed to join room'
                    ]);
                    return;
                }
            }
            
            // Update room participant count
            $update_room_stmt = $conn->prepare("
                UPDATE rooms 
                SET participant_count = (
                    SELECT COUNT(*) FROM room_participants WHERE room_id = ?
                ), 
                updated_at = NOW() 
                WHERE id = ?
            ");
            $update_room_stmt->bind_param("ii", $roomId, $roomId);
            $update_room_stmt->execute();
            
            // Store client in room
            $this->rooms[$roomId][$userId] = $client;
            
            // Broadcast to all users in room
            $this->broadcastToRoom($roomId, [
                'action' => 'user_joined',
                'user_id' => $userId,
                'room_id' => $roomId,
                'participant_count' => $this->getRoomParticipantCount($roomId),
                'timestamp' => time()
            ]);
            
            // Send current room users to the joining user
            $this->sendRoomUsers($client, $roomId);
            
        } catch (Exception $e) {
            $this->sendToClient($client, [
                'status' => 'error',
                'message' => 'Database error: ' . $e->getMessage()
            ]);
        }
    }
    
    private function handleLeaveRoom($client, $userId, $roomId) {
        global $conn;
        
        if (!$userId || !$roomId) {
            $this->sendToClient($client, [
                'status' => 'error',
                'message' => 'Missing user_id or room_id'
            ]);
            return;
        }
        
        try {
            // Check if user is in room
            $check_stmt = $conn->prepare("SELECT id FROM room_participants WHERE user_id = ? AND room_id = ?");
            $check_stmt->bind_param("ii", $userId, $roomId);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                $this->sendToClient($client, [
                    'status' => 'error',
                    'message' => 'User is not in this room'
                ]);
                return;
            }
            
            // Remove user from room
            $delete_stmt = $conn->prepare("DELETE FROM room_participants WHERE user_id = ? AND room_id = ?");
            $delete_stmt->bind_param("ii", $userId, $roomId);
            
            if ($delete_stmt->execute()) {
                // Update room participant count
                $update_room_stmt = $conn->prepare("
                    UPDATE rooms 
                    SET participant_count = (
                        SELECT COUNT(*) FROM room_participants WHERE room_id = ?
                    ), 
                    updated_at = NOW() 
                    WHERE id = ?
                ");
                $update_room_stmt->bind_param("ii", $roomId, $roomId);
                $update_room_stmt->execute();
                
                // Remove client from room
                if (isset($this->rooms[$roomId][$userId])) {
                    unset($this->rooms[$roomId][$userId]);
                }
                
                $this->sendToClient($client, [
                    'status' => 'success',
                    'message' => 'Successfully left the room',
                    'action' => 'leave_room',
                    'data' => [
                        'user_id' => $userId,
                        'room_id' => $roomId
                    ]
                ]);
                
                // Broadcast to all users in room
                $this->broadcastToRoom($roomId, [
                    'action' => 'user_left',
                    'user_id' => $userId,
                    'room_id' => $roomId,
                    'participant_count' => $this->getRoomParticipantCount($roomId),
                    'timestamp' => time()
                ]);
                
            } else {
                $this->sendToClient($client, [
                    'status' => 'error',
                    'message' => 'Failed to leave room'
                ]);
            }
            
        } catch (Exception $e) {
            $this->sendToClient($client, [
                'status' => 'error',
                'message' => 'Database error: ' . $e->getMessage()
            ]);
        }
    }
    
    private function handleGetRoomUsers($client, $roomId) {
        $this->sendRoomUsers($client, $roomId);
    }
    
    private function sendRoomUsers($client, $roomId) {
        global $conn;
        
        try {
            $stmt = $conn->prepare("
                SELECT u.id, u.name, u.username, u.profile_url, rp.joined_at 
                FROM room_participants rp 
                JOIN users u ON rp.user_id = u.id 
                WHERE rp.room_id = ? 
                ORDER BY rp.joined_at ASC
            ");
            $stmt->bind_param("i", $roomId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $users = [];
            while ($row = $result->fetch_assoc()) {
                $users[] = $row;
            }
            
            $this->sendToClient($client, [
                'action' => 'room_users',
                'room_id' => $roomId,
                'users' => $users,
                'participant_count' => count($users)
            ]);
            
        } catch (Exception $e) {
            $this->sendToClient($client, [
                'status' => 'error',
                'message' => 'Failed to get room users: ' . $e->getMessage()
            ]);
        }
    }
    
    private function getRoomParticipantCount($roomId) {
        global $conn;
        
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM room_participants WHERE room_id = ?");
        $stmt->bind_param("i", $roomId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        
        return $row['count'] ?? 0;
    }
    
    private function broadcastToRoom($roomId, $message) {
        if (!isset($this->rooms[$roomId])) {
            return;
        }
        
        $messageJson = json_encode($message) . "\n";
        
        foreach ($this->rooms[$roomId] as $userId => $client) {
            @socket_write($client, $messageJson, strlen($messageJson));
        }
    }
    
    private function sendToClient($client, $message) {
        $messageJson = json_encode($message) . "\n";
        @socket_write($client, $messageJson, strlen($messageJson));
    }
    
    private function handleDisconnect($client) {
        $clientKey = array_search($client, $this->clients);
        if ($clientKey !== false) {
            unset($this->clients[$clientKey]);
        }
        
        // Remove client from all rooms
        foreach ($this->rooms as $roomId => $users) {
            foreach ($users as $userId => $userClient) {
                if ($userClient === $client) {
                    unset($this->rooms[$roomId][$userId]);
                    
                    // Broadcast user left if room still exists
                    if (isset($this->rooms[$roomId])) {
                        $this->broadcastToRoom($roomId, [
                            'action' => 'user_left',
                            'user_id' => $userId,
                            'room_id' => $roomId,
                            'participant_count' => $this->getRoomParticipantCount($roomId),
                            'timestamp' => time(),
                            'reason' => 'disconnected'
                        ]);
                    }
                }
            }
        }
        
        echo "🔌 Client disconnected\n";
        socket_close($client);
    }
}

// Start the server
$server = new RoomSocketServer();
$server->start('0.0.0.0', 8080);
?>