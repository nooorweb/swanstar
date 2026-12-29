<?php
require_once 'vendor/autoload.php';
require_once __DIR__ . '/broadcast_message_helper.php';

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class BroadcastMessageWebSocket implements MessageComponentInterface
{
    protected $clients;
    protected $connections;
    protected $db;
    protected $port;

    public function __construct(int $port)
    {
        $this->clients = new \SplObjectStorage();
        $this->connections = [];
        $this->port = $port;
        $this->initializeDatabase();

        echo "📣 Broadcast Message WebSocket started\n";
        echo "📡 Listening on port {$this->port}\n";
    }

    private function initializeDatabase(): void
    {
        include 'config.php';
        $this->db = $conn;
        broadcast_message_ensure_schema($this->db);
        echo "✅ Database connected successfully\n";
    }

    public function onOpen(ConnectionInterface $conn)
    {
        $this->clients->attach($conn);
        $connId = $this->getConnectionId($conn);

        $request = $conn->httpRequest;
        $queryString = $request->getUri()->getQuery();
        parse_str($queryString, $params);

        $userId = isset($params['user_id']) ? (int) $params['user_id'] : null;
        $isInternal = !empty($params['internal']);
        $this->connections[$connId] = [
            'user_id' => $userId,
            'internal' => $isInternal,
            'connection' => $conn,
        ];

        echo "🔗 Connection opened: {$connId}" . ($userId ? " user={$userId}" : '') . ($isInternal ? " internal=1" : "") . "\n";

        $conn->send(json_encode([
            'event' => 'broadcast_socket:connected',
            'data' => [
                'connected' => true,
                'timestamp' => date('Y-m-d H:i:s'),
            ],
        ]));
    }

    public function onMessage(ConnectionInterface $from, $msg)
    {
        $data = json_decode($msg, true);
        if (!$data || !isset($data['action'])) {
            $this->sendError($from, 'Invalid message format');
            return;
        }

        $action = (string) $data['action'];

        switch ($action) {
            case 'ping':
                $from->send(json_encode([
                    'event' => 'pong',
                    'timestamp' => time(),
                ]));
                break;

            case 'get_recent_broadcasts':
                $limit = max(1, min(50, (int) ($data['limit'] ?? 20)));
                $messages = broadcast_message_fetch_recent($this->db, $limit, 0, true);
                $from->send(json_encode([
                    'event' => 'broadcast_message:history',
                    'data' => [
                        'messages' => $messages,
                        'returned' => count($messages),
                    ],
                ]));
                break;

            case 'broadcast_message':
                $token = (string) ($data['token'] ?? '');
                if ($token !== broadcast_message_internal_token()) {
                    $this->sendError($from, 'Unauthorized broadcast trigger');
                    return;
                }

                $payload = $data['data'] ?? [];
                $event = (string) ($data['event'] ?? 'broadcast_message');
                $this->broadcastToAll([
                    'event' => $event,
                    'data' => $payload,
                ]);
                $from->send(json_encode([
                    'event' => 'broadcast_socket:ack',
                    'data' => [
                        'broadcasted' => true,
                        'event' => $event,
                        'timestamp' => date('Y-m-d H:i:s'),
                    ],
                ]));
                break;

            default:
                $this->sendError($from, 'Unknown action: ' . $action);
        }
    }

    public function onClose(ConnectionInterface $conn)
    {
        $connId = $this->getConnectionId($conn);
        unset($this->connections[$connId]);
        $this->clients->detach($conn);
        echo "❌ Connection closed: {$connId}\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e)
    {
        $connId = $this->getConnectionId($conn);
        echo "❌ Error on {$connId}: {$e->getMessage()}\n";
        $conn->close();
    }

    private function getConnectionId(ConnectionInterface $conn): string
    {
        return spl_object_hash($conn);
    }

    private function sendError(ConnectionInterface $conn, string $message): void
    {
        $conn->send(json_encode([
            'event' => 'broadcast_socket:error',
            'message' => $message,
        ]));
    }

    private function broadcastToAll(array $message): void
    {
        $encoded = json_encode($message);
        $count = 0;
        foreach ($this->clients as $client) {
            try {
                $client->send($encoded);
                $count++;
            } catch (\Exception $e) {
                echo "❌ Broadcast send failed: {$e->getMessage()}\n";
            }
        }
        echo "✅ Broadcasted {$message['event']} to {$count} connections\n";
    }
}

$port = (int) (getenv('BROADCAST_MESSAGE_WS_PORT') ?: 18197);
$server = IoServer::factory(
    new HttpServer(
        new WsServer(
            new BroadcastMessageWebSocket($port)
        )
    ),
    $port
);

$server->run();

