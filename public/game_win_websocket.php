<?php
/**
 * Game Win WebSocket
 * Public: wss://domain:8098/?user_id=123&country=PK
 * Events:
 *   - game_win:announcement
 *   - game_win:top5_updated
 *   - game_win:top5 (on connect / get_top5 action)
 */

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/game_win_helper.php';
require_once __DIR__ . '/db_connection_helper.php';

use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class GameWinWebSocket implements MessageComponentInterface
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
        echo "🎮 Game Win WebSocket started on port {$this->port}\n";
    }

    private function initializeDatabase(): void
    {
        global $host, $user, $pass, $db, $conn;

        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $user = getenv('DB_USER') ?: '';
        $pass = getenv('DB_PASS') ?: '';
        $db = getenv('DB_NAME') ?: '';

        if ($user === '' || $db === '') {
            if (!defined('SKIP_SESSION')) {
                define('SKIP_SESSION', true);
            }
            include __DIR__ . '/config.php';
            $this->db = $conn;
        } else {
            $this->db = db_connect($host, $user, $pass, $db);
        }

        game_win_ensure_schema($this->db);
        echo "✅ DB connected\n";
    }

    private function ensureDatabase(): void
    {
        global $host, $user, $pass, $db, $conn;

        if (!$this->db instanceof mysqli) {
            $this->initializeDatabase();
            return;
        }

        try {
            if (!$this->db->ping()) {
                throw new RuntimeException('ping failed');
            }
        } catch (Throwable $e) {
            $connectHost = (string) ($host ?? getenv('DB_HOST') ?: '127.0.0.1');
            if (str_starts_with($connectHost, 'p:')) {
                $connectHost = substr($connectHost, 2);
            }
            $this->db = db_connect(
                $connectHost,
                (string) ($user ?? getenv('DB_USER') ?: ''),
                (string) ($pass ?? getenv('DB_PASS') ?: ''),
                (string) ($db ?? getenv('DB_NAME') ?: '')
            );
            $conn = $this->db;
        }
    }

    private function connId(ConnectionInterface $conn): string
    {
        return spl_object_hash($conn);
    }

    public function onOpen(ConnectionInterface $conn)
    {
        $this->clients->attach($conn);
        $id = $this->connId($conn);

        $query = $conn->httpRequest->getUri()->getQuery();
        parse_str($query, $params);

        $userId = isset($params['user_id']) ? (int) $params['user_id'] : 0;
        $countryParam = isset($params['country']) ? trim((string) $params['country']) : '';
        $isInternal = !empty($params['internal']);

        $countryCode = '';
        if ($countryParam !== '') {
            $countryCode = game_win_normalize_country($countryParam);
        } elseif ($userId > 0) {
            try {
                $this->ensureDatabase();
                $user = game_win_fetch_user($this->db, $userId);
                $countryCode = game_win_normalize_country($user['country'] ?? '');
            } catch (Throwable $e) {
                echo "⚠ user country lookup failed for {$userId}: {$e->getMessage()}\n";
            }
        }

        $this->connections[$id] = [
            'connection' => $conn,
            'user_id' => $userId,
            'country_code' => $countryCode,
            'internal' => $isInternal,
        ];

        $conn->send(json_encode([
            'event' => 'game_win:connected',
            'data' => [
                'connected' => true,
                'country_code' => $countryCode,
                'min_win_coins' => (int) GAME_WIN_ANNOUNCE_MIN_COINS,
                'timestamp' => date('Y-m-d H:i:s'),
            ],
        ], JSON_UNESCAPED_UNICODE));

        if ($countryCode !== '' && !$isInternal) {
            try {
                $this->ensureDatabase();
                $top5 = game_win_get_top5($this->db, $countryCode, 'all', true);
                $conn->send(json_encode([
                    'event' => 'game_win:top5',
                    'data' => [
                        'country_code' => $countryCode,
                        'country' => game_win_country_label($countryCode),
                        'period' => 'all',
                        'winners' => $top5,
                    ],
                ], JSON_UNESCAPED_UNICODE));
            } catch (Throwable $e) {
                echo "⚠ top5 fetch failed for {$countryCode}: {$e->getMessage()}\n";
            }
        }

        echo "🔗 open {$id} user={$userId} country={$countryCode}" . ($isInternal ? " internal" : '') . "\n";
    }

    public function onMessage(ConnectionInterface $from, $msg)
    {
        $data = json_decode($msg, true);
        if (!is_array($data) || empty($data['action'])) {
            $this->sendError($from, 'Invalid message format');
            return;
        }

        $action = (string) $data['action'];
        switch ($action) {
            case 'ping':
                $from->send(json_encode(['event' => 'pong', 'timestamp' => time()]));
                break;

            case 'get_top5':
                $country = game_win_normalize_country($data['country'] ?? '');
                $period = (string) ($data['period'] ?? 'all');
                if ($country === '') {
                    $id = $this->connId($from);
                    $country = $this->connections[$id]['country_code'] ?? '';
                }
                if ($country === '') {
                    $this->sendError($from, 'country required');
                    return;
                }
                $this->ensureDatabase();
                $winners = game_win_get_top5($this->db, $country, $period, true);
                $from->send(json_encode([
                    'event' => 'game_win:top5',
                    'data' => [
                        'country_code' => $country,
                        'country' => game_win_country_label($country),
                        'period' => $period,
                        'winners' => $winners,
                    ],
                ], JSON_UNESCAPED_UNICODE));
                break;

            case 'subscribe_country':
                $id = $this->connId($from);
                $country = game_win_normalize_country($data['country'] ?? '');
                if ($country === '') {
                    $this->sendError($from, 'country required');
                    return;
                }
                if (isset($this->connections[$id])) {
                    $this->connections[$id]['country_code'] = $country;
                }
                $from->send(json_encode([
                    'event' => 'game_win:subscribed',
                    'data' => ['country_code' => $country],
                ]));
                break;

            case 'push_event':
                $token = (string) ($data['token'] ?? '');
                if ($token !== game_win_internal_token()) {
                    $this->sendError($from, 'Unauthorized');
                    return;
                }
                $event = (string) ($data['event'] ?? 'game_win:announcement');
                $payload = $data['data'] ?? [];
                $countryCode = game_win_normalize_country($data['country_code'] ?? ($payload['country_code'] ?? ''));
                $this->broadcastToCountry([
                    'event' => $event,
                    'data' => $payload,
                ], $countryCode);
                $from->send(json_encode([
                    'event' => 'game_win:ack',
                    'data' => ['broadcasted' => true, 'event' => $event],
                ]));
                break;

            default:
                $this->sendError($from, 'Unknown action: ' . $action);
        }
    }

    public function onClose(ConnectionInterface $conn)
    {
        $id = $this->connId($conn);
        unset($this->connections[$id]);
        $this->clients->detach($conn);
        echo "❌ closed {$id}\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e)
    {
        echo "⚠ error: {$e->getMessage()}\n";
        try {
            $conn->send(json_encode([
                'event' => 'error',
                'status' => 'error',
                'message' => 'Temporary server error',
            ]));
        } catch (Throwable $ignored) {
        }
    }

    private function broadcastToCountry(array $message, string $countryCode): void
    {
        $countryCode = game_win_normalize_country($countryCode);
        if ($countryCode === '') {
            echo "⚠ skip broadcast: empty country\n";
            return;
        }
        $sent = 0;
        foreach ($this->connections as $id => $info) {
            if (!empty($info['internal'])) {
                continue;
            }
            $clientCountry = game_win_normalize_country((string) ($info['country_code'] ?? ''));
            if ($clientCountry !== $countryCode) {
                continue;
            }
            try {
                $info['connection']->send(json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $sent++;
            } catch (Exception $e) {
                unset($this->connections[$id]);
            }
        }
        $event = (string) ($message['event'] ?? '');
        echo "📢 {$event} country={$countryCode} sent={$sent}\n";
    }

    private function sendError(ConnectionInterface $conn, string $message): void
    {
        $conn->send(json_encode([
            'event' => 'error',
            'status' => 'error',
            'message' => $message,
        ]));
    }
}

$port = (int) (getenv('GAME_WIN_WS_PORT') ?: game_win_default_internal_port());
echo "🚀 Starting Game Win WS on {$port}\n";
require_once __DIR__ . '/backend_gate.php';
$gameWinWs = new GameWinWebSocket($port);
$gameWinGate = new BackendGateWs($gameWinWs);
$server = IoServer::factory(
    new HttpServer(new WsServer($gameWinGate)),
    $port
);
backend_gate_arm($server, $gameWinGate);
$server->run();
