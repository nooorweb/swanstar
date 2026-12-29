<?php
require_once 'config.php';

class WebSocketRoomHandler {
    private $rooms;
    
    public function __construct() {
        $this->rooms = [];
    }
    
    public function handleMessage($client, $data) {
        $message = json_decode($data, true);
        
        if (!$message || !isset($message['action'])) {
            return $this->sendError($client, 'Invalid message format');
        }
        
        $action = $message['action'];
        $userId = $message['user_id'] ?? null;
        $roomId = $message['room_id'] ?? null;
        
        switch ($action) {
            case 'join_room':
                return $this->handleJoinRoom($client, $userId, $roomId, $message);
                
            case 'leave_room':
                return $this->handleLeaveRoom($client, $userId, $roomId);
                
            case 'ping':
                return $this->sendToClient($client, ['action' => 'pong', 'timestamp' => time()]);
                
            default:
                return $this->sendError($client, 'Unknown action');
        }
    }
    
    private function handleJoinRoom($client, $userId, $roomId, $message) {
        global $conn;
        
        // Your existing join room logic here
        // Similar to the socket version but for WebSocket protocol
        
        $response = [
            'action' => 'user_joined',
            'user_id' => $userId,
            'room_id' => $roomId,
            'timestamp' => time()
        ];
        
        $this->broadcastToRoom($roomId, $response, $client);
        return $this->sendToClient($client, $response);
    }
    
    private function handleLeaveRoom($client, $userId, $roomId) {
        // Your existing leave room logic here
        
        $response = [
            'action' => 'user_left',
            'user_id' => $userId,
            'room_id' => $roomId,
            'timestamp' => time()
        ];
        
        $this->broadcastToRoom($roomId, $response, $client);
        return $this->sendToClient($client, $response);
    }
    
    private function broadcastToRoom($roomId, $message, $excludeClient = null) {
        if (!isset($this->rooms[$roomId])) return;
        
        foreach ($this->rooms[$roomId] as $client) {
            if ($client !== $excludeClient) {
                $this->sendToClient($client, $message);
            }
        }
    }
    
    private function sendToClient($client, $message) {
        // WebSocket send implementation
        $messageJson = json_encode($message);
        // WebSocket frame sending logic here
    }
    
    private function sendError($client, $message) {
        return $this->sendToClient($client, [
            'status' => 'error',
            'message' => $message
        ]);
    }
}
?>