<?php
require __DIR__ . '/vendor/autoload.php';

// Direct DB connection for CLI (avoids session_start/header in config.php)
$conn = new mysqli('localhost', 'root', '', 'swanstar_api');
if ($conn->connect_error) {
    die("DB connection failed: " . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

            use Ratchet\MessageComponentInterface;
            use Ratchet\ConnectionInterface;
            use Ratchet\Server\IoServer;
            use Ratchet\Http\HttpServer;
            use Ratchet\WebSocket\WsServer;

            class VoiceChatWebSocket implements MessageComponentInterface {
                protected $clients;
                protected $conn;

                protected $lastRoomId;

                protected $lastJoinId;

                protected $userConnections; // user_id => ConnectionInterface

                public function __construct($conn) {
                    $this->clients = new \SplObjectStorage;
                    $this->userConnections = [];
                    $this->conn = $conn;
                    $this->lastRoomId = $this->getLastRoomId();
                    $this->lastJoinId = $this->getLastJoinId();
                    echo "Voice Chat WebSocket server started\n";
                }

                public function onOpen(ConnectionInterface $conn) {
                    $this->clients->attach($conn);
                    
                    // Parse query string to get user_id
                    $queryString = $conn->httpRequest->getUri()->getQuery();
                    parse_str($queryString, $queryParams);
                    
                    $userId = $queryParams['user_id'] ?? 0;
                    if ($userId > 0) {
                        $this->userConnections[$userId] = $conn;
                        $conn->userId = $userId;
                        echo "User {$userId} connected ({$conn->resourceId})\n";
                    } else {
                        echo "New connection ({$conn->resourceId}) without user_id\n";
                    }
                }

                public function onMessage(ConnectionInterface $from, $msg) {
                    $data = json_decode($msg, true);
                    
                    if (!$data || !isset($data['type'])) {
                        return;
                    }

                    switch ($data['type']) {
                        case 'ping':
                            $from->send(json_encode(['type' => 'pong']));
                            break;
                            
                        case 'join_room':
                            $this->handleJoinRoom($from, $data);
                            break;
                            
                        case 'leave_room':
                            $this->handleLeaveRoom($from, $data);
                            break;
                    }
                }

                public function onClose(ConnectionInterface $conn) {
                    $this->clients->detach($conn);
                    
                    if (isset($conn->userId)) {
                        unset($this->userConnections[$conn->userId]);
                        echo "User {$conn->userId} disconnected\n";
                    } else {
                        echo "Connection {$conn->resourceId} closed\n";
                    }
                }

                public function onError(ConnectionInterface $conn, \Exception $e) {
                    echo "Error: " . $e->getMessage() . "\n";
                    $conn->close();
                }

                // ---------- Custom Methods ----------
                
                private function handleJoinRoom(ConnectionInterface $conn, $data) {
                    $roomId = $data['room_id'] ?? 0;
                    $userId = $conn->userId ?? 0;
                    
                    if ($roomId > 0 && $userId > 0) {
                        // Notify all clients about user joining
                        $this->broadcastToAll([
                            'type' => 'user_joined_room',
                            'room_id' => $roomId,
                            'user_id' => $userId,
                            'timestamp' => time()
                        ]);
                    }
                }
                
                private function handleLeaveRoom(ConnectionInterface $conn, $data) {
                    $roomId = $data['room_id'] ?? 0;
                    $userId = $conn->userId ?? 0;
                    
                    if ($roomId > 0 && $userId > 0) {
                        $this->broadcastToAll([
                            'type' => 'user_left_room',
                            'room_id' => $roomId,
                            'user_id' => $userId,
                            'timestamp' => time()
                        ]);
                    }
                }
                
                private function broadcastToAll($message) {
                    $payload = json_encode($message);
                    foreach ($this->clients as $client) {
                        $client->send($payload);
                    }
                }
                
                private function broadcastToRoom($roomId, $message) {
                    $payload = json_encode($message);
                    // You can implement room-specific broadcasting here
                    foreach ($this->clients as $client) {
                        $client->send($payload);
                    }
                }

                // ---------- Polling Methods ----------
                
                private function getLastRoomId() {
                    $result = $this->conn->query("SELECT IFNULL(MAX(id), 0) AS maxid FROM rooms");
                    $row = $result->fetch_assoc();
                    return (int) $row['maxid'];
                }

                private function getLastJoinId() {
                    $result = $this->conn->query("SELECT IFNULL(MAX(id), 0) AS maxid FROM room_participants");
                    $row = $result->fetch_assoc();
                    return (int) $row['maxid'];
                }

                public function pollDatabaseChanges() {
                    $this->pollNewRooms();
                    $this->pollRoomUpdates();
                    $this->pollJoinEvents();
                    $this->pollLeaveEvents();
                }

                private function pollNewRooms() {
                    $stmt = $this->conn->prepare("
                        SELECT r.*, u.name as creator_name
                        FROM rooms r
                        JOIN users u ON r.host_user_id = u.id
                        WHERE r.id > ? AND r.room_status = 'active'
                        ORDER BY r.id ASC
                    ");
                    $stmt->bind_param("i", $this->lastRoomId);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    $newRooms = [];
                    while ($row = $result->fetch_assoc()) {
                        $newRooms[] = $row;
                        $this->lastRoomId = $row['id'];
                    }

                    if (!empty($newRooms)) {
                        $this->broadcastToAll([
                            'type' => 'new_rooms',
                            'data' => $newRooms
                        ]);
                        echo "Broadcasted " . count($newRooms) . " new room(s)\n";
                    }
                }
                
                private function pollRoomUpdates() {
                    // Check for recent room status changes using id index
                    $stmt = $this->conn->prepare("
                        SELECT id, room_name as name, room_status as status
                        FROM rooms
                        WHERE room_status != 'active' AND id > GREATEST(? - 20, 0)
                    ");
                    $stmt->bind_param("i", $this->lastRoomId);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    $updatedRooms = [];
                    while ($row = $result->fetch_assoc()) {
                        $updatedRooms[] = $row;
                    }

                    if (!empty($updatedRooms)) {
                        $this->broadcastToAll([
                            'type' => 'rooms_updated',
                            'data' => $updatedRooms
                        ]);
                        echo "Broadcasted " . count($updatedRooms) . " room update(s)\n";
                    }
                }

                private function pollJoinEvents() {
                    $stmt = $this->conn->prepare("
                        SELECT rp.id, rp.user_id, u.name AS user_name, 
                            rp.room_id, r.name AS room_name, rp.joined_at
                        FROM room_participants rp
                        JOIN users u ON rp.user_id = u.id
                        JOIN rooms r ON rp.room_id = r.id
                        WHERE rp.id > ?
                        ORDER BY rp.id ASC
                    ");
                    $stmt->bind_param("i", $this->lastJoinId);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    $newJoins = [];
                    while ($row = $result->fetch_assoc()) {
                        $newJoins[] = $row;
                        $this->lastJoinId = $row['id'];
                    }

                    if (!empty($newJoins)) {
                        $this->broadcastToAll([
                            'type' => 'participants_updated',
                            'data' => $newJoins
                        ]);
                    }
                }
                
                private function pollLeaveEvents() {
                    // Skip if left_at column doesn't exist
                    static $columnChecked = false;
                    static $hasColumn = false;
                    if (!$columnChecked) {
                        $colResult = $this->conn->query("SHOW COLUMNS FROM room_participants LIKE 'left_at'");
                        $hasColumn = ($colResult && $colResult->num_rows > 0);
                        $columnChecked = true;
                    }
                    if (!$hasColumn) return;

                    $stmt = $this->conn->prepare("
                        SELECT room_id, user_id
                        FROM room_participants
                        WHERE left_at IS NOT NULL AND id > GREATEST(? - 50, 0)
                    ");
                    $stmt->bind_param("i", $this->lastJoinId);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    $leftUsers = [];
                    while ($row = $result->fetch_assoc()) {
                        $leftUsers[] = $row;
                    }

                    if (!empty($leftUsers)) {
                        $this->broadcastToAll([
                            'type' => 'users_left',
                            'data' => $leftUsers
                        ]);
                    }
                }
            }

            // ---------- Create and Run WebSocket Server ----------
            $loop = React\EventLoop\Factory::create();
            $websocket = new VoiceChatWebSocket($conn);

            $socket = new React\Socket\Server('0.0.0.0:8080', $loop);
            $wsServer = new Ratchet\WebSocket\WsServer($websocket);
            $httpServer = new Ratchet\Http\HttpServer($wsServer);
            $ioServer = new Ratchet\Server\IoServer($httpServer, $socket, $loop);

            // Poll every 10 seconds for database changes (reduced from 2s to save DB load)
            $loop->addPeriodicTimer(10, function () use ($websocket) {
                $websocket->pollDatabaseChanges();
            });

            echo "Voice Chat WebSocket Server listening at ws://0.0.0.0:8080\n";
            $loop->run();
