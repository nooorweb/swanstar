<?php
declare(strict_types=1);

namespace Ratchet {
    interface MessageComponentInterface {}
    interface ConnectionInterface { public function send($data); public function close(); }
}
namespace {
    function session_is_token_recently_valid(int $id, string $token): bool { return $token === 'recent-user-token'; }
    function ws_internal_token(): string { return 'internal-test-token'; }
    function gift_resolve_user_id($db, $id): int { return (int) $id; }
    final class AuthTestConnection implements \Ratchet\ConnectionInterface {
        public array $messages = [];
        public string $remoteAddress = '';
        public $httpRequest;
        public function send($data) { $this->messages[] = json_decode($data, true); }
        public function close() {}
    }
    final class AuthTestResult {
        public function __construct(private $row) {}
        public function fetch_assoc() { return $this->row; }
    }
    final class AuthTestStatement {
        public function __construct(private AuthTestDatabase $db, private string $sql) {}
        public function bind_param($types, &...$params) {}
        public function execute() {}
        public function get_result(): AuthTestResult {
            if (str_contains($this->sql, 'last_device_id')) {
                return new AuthTestResult($this->db->deviceMatches ? ['1' => 1] : null);
            }
            return new AuthTestResult(str_contains($this->sql, 'user_login_ips')
                ? ($this->db->loginMatches ? ['1' => 1] : null) : $this->db->user);
        }
        public function close() {}
    }
    final class AuthTestDatabase {
        public bool $loginMatches = true;
        public bool $deviceMatches = false;
        public array $user = ['api_token' => 'valid-user-token', 'is_banned' => 0];
        public function ping(): bool { return true; }
        public function query($sql): AuthTestResult { return new AuthTestResult(['db' => 'test']); }
        public function prepare($sql): AuthTestStatement { return new AuthTestStatement($this, $sql); }
    }

    // Load the production class without opening a database or starting a socket server.
    $projectRoot = $argv[1] ?? dirname(__DIR__);
    $source = file_get_contents($projectRoot . '/public/get_all_gifts_websocket.php');
    $start = strpos($source, 'class GiftsWebSocket');
    $end = strpos($source, '// 🚀 Start WebSocket Server', $start);
    eval('use Ratchet\\ConnectionInterface; use Ratchet\\MessageComponentInterface; ' . substr($source, $start, $end - $start));
    $class = new \ReflectionClass('GiftsWebSocket');
    $server = $class->newInstanceWithoutConstructor();
    $conn = new AuthTestConnection();
    $db = new AuthTestDatabase();
    $class->getProperty('conn')->setValue($server, $db);
    $class->getProperty('appApiToken')->setValue($server, 'shared-app-token');
    $class->getProperty('clients')->setValue($server, new \SplObjectStorage());
    foreach (['127.0.0.1', '127.0.0.1:1234', 'tcp://127.0.0.1:1234', '::1', '[::1]:1234'] as $peer) {
        $conn->remoteAddress = $peer;
        $conn->httpRequest = new class {
            public function getUri() { return new class { public function getQuery() { return 'user_id=123&country=Pakistan&country_code=PK'; } }; }
            public function getHeaderLine($header) { return ['X-Real-IP' => '192.0.2.1', 'User-Agent' => 'Dart/3.13'][$header] ?? ''; }
        };
        ob_start();
        $server->onOpen($conn);
        ob_end_clean();
        $meta = $class->getProperty('userConnections')->getValue($server)[spl_object_hash($conn)];
        if ($meta['client_ip'] !== '192.0.2.1' || $meta['auth_user_id'] !== 123) {
            throw new \RuntimeException('Handshake peer parsing failed for ' . $peer);
        }
    }
    $method = $class->getMethod('authorizeWsUserAction');
    $base = ['auth_user_id' => 123, 'origin' => '', 'user_agent' => 'Dart/3.13',
        'client_ip' => '192.0.2.1', 'auth_tokens' => [], 'internal_direct' => false];
    $checks = 0;
    $check = function (string $name, bool $expected, array $meta, array $data = [], int $id = 123) use ($server, $class, $conn, $method, &$checks): void {
        $class->getProperty('userConnections')->setValue($server, [spl_object_hash($conn) => $meta]);
        $actual = $method->invoke($server, $conn, $id, $data);
        if ($actual !== $expected) { throw new \RuntimeException($name . ' failed'); }
        $checks++;
    };
    $check('legacy Flutter with verified login', true, $base);
    $check('Chrome spoof', false, array_replace($base, ['user_agent' => 'Chrome/157']));
    $check('node spoof', false, array_replace($base, ['user_agent' => 'node']));
    $check('browser Origin with Dart header', false, array_replace($base, ['origin' => 'http://localhost:31337']));
    $check('bound user spoof', false, $base, [], 456);
    $check('join_room cannot rebind auth identity', false, array_replace($base, ['user_id' => 456]), [], 456);
    $check('missing IP', false, array_replace($base, ['client_ip' => '']));
    $db->loginMatches = false;
    $check('IP absent from recent login history', false, $base);
    $db->loginMatches = true;
    foreach (['api_token', 'token', 'login_token'] as $key) {
        $check($key . ' correct', true, $base, [$key => 'valid-user-token']);
        $check($key . ' invalid never falls back', false, $base, [$key => 'wrong']);
        $check($key . ' empty uses the logged-in phone', true, $base, [$key => '']);
        $db->loginMatches = false;
        $check($key . ' empty without this phone login', false, $base, [$key => '']);
        $db->loginMatches = true;
        $check($key . ' array rejected', false, $base, [$key => ['bad']]);
    }
    $check('handshake token', true, array_replace($base, ['auth_tokens' => ['token' => 'valid-user-token']]));
    $check('valid login token is kept when the socket also has a stale token', true, array_replace($base, ['auth_tokens' => ['token' => 'wrong']]), ['api_token' => 'valid-user-token']);
    $check('blank socket token does not block the login token', true, array_replace($base, ['auth_tokens' => ['token' => '']]), ['api_token' => 'valid-user-token']);
    $db->loginMatches = false;
    $check('shared app token alone is not a user login', false, $base, ['token' => 'shared-app-token']);
    $db->deviceMatches = true;
    $check('same phone after login without repeating the token', true, array_replace($base, ['device_id' => 'phone-1']), ['token' => '']);
    $db->deviceMatches = false;
    $db->loginMatches = true;
    $check('shared app token still allows the phone that just logged in', true, $base, ['token' => 'shared-app-token']);
    $check('recent transition token', true, $base, ['token' => 'recent-user-token']);
    $check('external internal token rejected', false, $base, ['token' => 'internal-test-token']);
    $check('direct authenticated internal sender', true, array_replace($base, ['internal_direct' => true]), ['token' => 'internal-test-token']);
    $db->user['api_token'] = '';
    $check('cleared token official app with recent login', true, $base, ['api_token' => '']);
    $check('cleared token stale app value still official', true, $base, ['token' => 'old-token']);
    $check('cleared token chrome still blocked', false, array_replace($base, ['user_agent' => 'Chrome/157']), ['token' => 'old-token']);
    $db->loginMatches = false;
    $check('cleared token with no recent login', false, $base, ['api_token' => '']);
    $db->loginMatches = true;
    $db->user['api_token'] = 'valid-user-token';
    $db->user['is_banned'] = 1;
    $check('banned legacy user', false, $base);
    $check('banned token user', false, $base, ['api_token' => 'valid-user-token']);
    $check('banned internal sender', false, array_replace($base, ['internal_direct' => true]), ['token' => 'internal-test-token']);
    $pushMethod = $class->getMethod('isTrustedInternalPush');
    foreach ([[false,'internal-test-token',false],[true,'internal-test-token',true],[true,'wrong',false],[true,'',false]] as [$direct,$token,$expected]) {
        $class->getProperty('userConnections')->setValue($server, [spl_object_hash($conn) => ['internal_direct' => $direct]]);
        if ($pushMethod->invoke($server, $conn, $token) !== $expected) { throw new \RuntimeException('Internal push boundary failed'); }
    }
    foreach (['handleSendGift', 'handleGetUserBalance', 'handleSendGlobalMessage'] as $name) {
        $handler = $class->getMethod($name);
        $lines = explode("\n", $source);
        $classStartLine = substr_count(substr($source, 0, $start), "\n");
        $body = implode("\n", array_slice($lines, $classStartLine + $handler->getStartLine() - 1, $handler->getEndLine() - $handler->getStartLine() + 1));
        if (!str_contains($body, 'authorizeWsUserAction')) { throw new \RuntimeException($name . ' missing auth'); }
    }
    echo "Gift WS authorization: {$checks} authorization, 5 handshake, and 4 internal-push scenarios passed\n";
}
