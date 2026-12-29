<?php
/** Server integration suite. Uses only an isolated swanstar_antiban_test_* database. */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function antiBanTestConnection(string $database): mysqli
{
    if (!preg_match('/^swanstar_antiban_test_[0-9]+$/D', $database)) {
        throw new RuntimeException('Refusing a non-test database');
    }
    $ini = is_file('/root/.my.cnf') ? parse_ini_file('/root/.my.cnf', true, INI_SCANNER_RAW) : [];
    $client = $ini['client'] ?? [];
    return new mysqli($client['host'] ?? 'localhost', $client['user'] ?? 'root', $client['password'] ?? '', $database);
}

if (($argv[1] ?? '') === '--child') {
    $case = json_decode(base64_decode($argv[2]), true);
    $conn = antiBanTestConnection($case['db']);
    $_SERVER['REQUEST_METHOD'] = $case['method'] ?? 'POST';
    $_SERVER['HTTP_HOST'] = 'swanstarvoice.online';
    $_SERVER['HTTP_ORIGIN'] = $case['origin'] ?? 'https://swanstarvoice.online';
    $_SESSION = $case['session'] ?? [];
    $_GET = ($_SERVER['REQUEST_METHOD'] === 'GET') ? ($case['request'] ?? []) : [];
    $_POST = $_REQUEST = $case['request'] ?? [];
    chdir($case['fixture']);
    ob_start();
    register_shutdown_function(function () {
        $body = ob_get_clean();
        echo json_encode(['http' => http_response_code() ?: 200, 'body' => json_decode($body, true), 'raw' => $body]);
    });
    require_once $case['public'] . '/anti_ban_helper.php';
    switch ($case['op']) {
        case 'api': require $case['public'] . '/admin_antiban_kick.php'; break;
        case 'room_api': require $case['public'] . '/room_creator_moderation_api.php'; break;
        case 'kick_api': require $case['public'] . '/kickout_user_from_room.php'; break;
        case 'legacy_set':
            require $case['public'] . '/admin_room_manager_features.php';
            adminSetRoomKickBanProtection($conn, 123, 1, 1);
            break;
        case 'account':
            require $case['public'] . '/flutter_staff_helper.php';
            echo json_encode(flutter_staff_apply_ban($conn, 123, 1, 'test', 321, '1day', $case['role'] ?? 'admin'));
            break;
        case 'room_guard':
            require $case['public'] . '/room_moderation_guard.php';
            assertUserCanBeRoomKickedOrBanned($conn, 123);
            echo json_encode(['allowed' => true]);
            break;
        case 'socket':
            echo json_encode(antiBanSocketRejection($conn, $case['event'], ['user_id' => 123]) ?? ['allowed' => true]);
            break;
    }
    exit;
}

$public = realpath($argv[1] ?? (__DIR__ . '/../public'));
$db = $argv[2] ?? '';
$conn = antiBanTestConnection($db);
$fixture = sys_get_temp_dir() . '/swanstar_antiban_fixture_' . getmypid();
mkdir($fixture, 0700);
file_put_contents($fixture . '/config.php', '<?php /* Test connection is supplied by the child harness. */');
$passed = 0;
function check(bool $ok, string $message): void
{
    global $passed;
    if (!$ok) throw new RuntimeException($message);
    $passed++;
}
function runCase(string $op, array $options = []): array
{
    global $public, $db, $fixture;
    $case = array_merge(['op' => $op, 'public' => $public, 'db' => $db, 'fixture' => $fixture], $options);
    $cmd = [PHP_BINARY, __FILE__, '--child', base64_encode(json_encode($case))];
    $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) throw new RuntimeException('Child failed: ' . $err . ' ' . $out);
    $result = json_decode($out, true);
    if (!is_array($result)) throw new RuntimeException('Invalid child output: ' . $out . $err);
    return $result;
}
function api(string $action, array $session = [], array $extra = []): array
{
    return runCase('api', ['session' => $session, 'request' => array_merge([
        'action' => $action, 'target_user_id' => 123, 'admin_id' => 1], $extra)]);
}

function antiBanTestMethod(string $source, string $name): string
{
    $tokens = token_get_all($source);
    foreach ($tokens as $i => $token) {
        if (!is_array($token) || $token[0] !== T_FUNCTION) continue;
        $j = $i + 1;
        while (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][1] !== $name) continue;
        $body = ''; $depth = 0; $opened = false;
        for ($j = $i; isset($tokens[$j]); $j++) {
            $part = $tokens[$j];
            $body .= is_array($part) ? $part[1] : $part;
            if ($part === '{' || (is_array($part) && in_array($part[0], [T_CURLY_OPEN,T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++; $opened = true;
            } elseif ($part === '}' && --$depth === 0 && $opened) return $body;
        }
    }
    throw new RuntimeException('Missing method ' . $name);
}

function testRealSocketHandlers(mysqli $conn, string $public): void
{
    require_once '/var/www/swanstar/public/vendor/autoload.php';
    require_once $public . '/anti_ban_helper.php';
    putenv('WS_INTERNAL_TOKEN=antiban-isolated-test');
    require_once $public . '/websocket_push_helper.php';
    eval('class AntiBanTestSocket implements Ratchet\ConnectionInterface {
        public array $messages=[];
        public function send($data) { $this->messages[]=json_decode($data,true); return $this; }
        public function close() { throw new RuntimeException("Protected connection closed"); }
    }');
    foreach (['seat_websocket.php'=>'AntiBanSeatTestProbe','get_all_rooms_websocket.php'=>'AntiBanRoomsTestProbe'] as $file=>$class) {
        $source = file_get_contents($public . '/' . $file);
        $methods = antiBanTestMethod($source, 'handlePushEvent') . antiBanTestMethod($source, 'handlePushEventsBatch');
        if ($file === 'seat_websocket.php') $methods .= antiBanTestMethod($source, 'onMessage') . antiBanTestMethod($source, 'checkRoomKickout');
        $methods = str_replace('__DIR__', var_export($public, true), $methods);
        eval('use Ratchet\ConnectionInterface; class ' . $class . ' {
            public $db; public array $kickoutCache=[];
            public function checkDatabaseConnection() {}
            ' . $methods . '
        }');
        $probe = new $class;
        $probe->db = $conn;
        foreach (['handlePushEvent','handlePushEventsBatch'] as $method) {
            $socket = new AntiBanTestSocket;
            $event = ['event'=>'user:kicked','data'=>['room_id'=>777,'user_id'=>123]];
            $data = $method === 'handlePushEvent' ? $event : ['events'=>[$event]];
            $data['token'] = 'antiban-isolated-test';
            (new ReflectionMethod($probe,$method))->invoke($probe,$socket,$data);
            check(count($socket->messages) === 1 && $socket->messages[0]['code'] === 'anti_ban_protected', "$file $method rejects before side effects");
        }
        if ($file === 'seat_websocket.php') {
            $socket = new AntiBanTestSocket;
            $probe->onMessage($socket,json_encode(['action'=>'kick_user','target_user_id'=>123,'room_id'=>777]));
            check($socket->messages[0]['code'] === 'anti_ban_protected', 'Direct seat socket moderation rejected');
            $probe->kickoutCache['777:123'] = ['expires'=>time()+999,'result'=>['is_kicked'=>true]];
            $result = (new ReflectionMethod($probe,'checkRoomKickout'))->invoke($probe,123,777);
            check($result === null && !isset($probe->kickoutCache['777:123']), 'Protected join ignores and clears stale socket kick cache');
        }
    }
}

try {
    // These are deliberately small fixtures; no production users are copied.
    $ddl = [
        'CREATE TABLE users (id INT PRIMARY KEY, unique_user_id VARCHAR(100), username VARCHAR(100), name VARCHAR(100), svip_level INT DEFAULT 0, is_banned TINYINT DEFAULT 0, ban_reason TEXT, ban_expires_at DATETIME NULL, banned_by INT NULL, banned_by_role VARCHAR(50), total_bans INT DEFAULT 0, room_kick_ban_protected TINYINT DEFAULT 0, room_kick_ban_protected_by INT NULL, room_kick_ban_protected_at DATETIME NULL)',
        'CREATE TABLE admins (id INT PRIMARY KEY, username VARCHAR(100), role VARCHAR(50), is_active TINYINT)',
        'CREATE TABLE admin_logs (id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT, action VARCHAR(100), target_user_id INT, old_value TEXT, new_value TEXT)',
        'CREATE TABLE room_kickouts (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, room_id INT, expires_at DATETIME NULL)',
        'CREATE TABLE user_bans (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, room_id INT, is_active TINYINT, banned_until DATETIME NULL, unbanned_at DATETIME NULL, unbanned_by INT NULL)',
        'CREATE TABLE room_blocked_users (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, room_id INT, is_active TINYINT, expires_at DATETIME NULL)',
        'CREATE TABLE user_vips (id INT, user_id INT, is_active TINYINT, expires_at DATETIME NULL)',
        'CREATE TABLE user_svips (id INT, user_id INT, svip_level INT, is_active TINYINT, expires_at DATETIME NULL)',
        'CREATE TABLE rooms (id INT PRIMARY KEY, creator_id INT)',
        'CREATE TABLE room_participants (room_id INT, user_id INT, is_admin TINYINT DEFAULT 0)',
    ];
    foreach ($ddl as $sql) $conn->query($sql);
    $conn->query("INSERT INTO users (id, unique_user_id, username, name) VALUES (123, '123', 'test', 'Test user'), (321, '321', 'actor', 'Room owner')");
    $conn->query("INSERT INTO admins VALUES (1,'owner','admin',1),(2,'sub','sub_admin',1),(3,'inactive','admin',0)");
    $conn->query('INSERT INTO rooms VALUES (777,321)');
    $conn->query('INSERT INTO room_participants VALUES (777,321,1),(777,123,0)');
    $conn->query("INSERT INTO users (id,username,room_kick_ban_protected,room_kick_ban_protected_by,room_kick_ban_protected_at) VALUES (124,'legacy',1,1,NOW())");
    $migration = file_get_contents(getenv('ANTI_BAN_TEST_MIGRATION') ?: (dirname($public) . '/sql/anti_ban_2026_11_24.sql'));
    foreach ([1,2] as $run) {
        $conn->multi_query($migration);
        do { if ($result = $conn->store_result()) $result->free(); }
        while ($conn->more_results() && $conn->next_result());
        check((int)$conn->query('SELECT anti_ban FROM users WHERE id=124')->fetch_row()[0] === 1, "Migration run $run preserves legacy protection");
    }
    $owner = ['user_id' => 1, 'role' => 'admin', 'admin_last_activity' => time()];
    $result = api('get_kick_ban_protection');
    check($result['http'] === 200 && $result['body']['anti_ban'] === 0 && $result['body']['ban_protected'] === 0, 'Unprotected read contract');

    foreach (['set_anti_ban', 'remove_anti_ban', 'set_kick_ban_protection'] as $action) {
        foreach ([[], ['user_id'=>1], ['user_id'=>1,'role'=>'admin'],
            ['user_id'=>2,'role'=>'admin','admin_last_activity'=>time()],
            ['user_id'=>3,'role'=>'admin','admin_last_activity'=>time()],
            ['user_id'=>1,'role'=>'admin','admin_last_activity'=>time()-601]] as $session) {
            $result = api($action, $session);
            check($result['http'] === 403 && $result['body']['code'] === 'forbidden', "$action session gate");
        }
        foreach (['sub_admin','manager','assistant_manager','support','super_admin','bd','Admin','room_owner','room_admin'] as $role) {
            $result = api($action, ['user_id'=>1,'role'=>$role,'admin_last_activity'=>time()]);
            check($result['http'] === 403 && $result['body']['code'] === 'forbidden', "$action rejects $role");
        }
    }
    check(api('set_anti_ban', $owner, ['admin_id'=>2])['http'] === 403, 'Reject mismatched actor');
    check(runCase('api', ['session'=>$owner,'method'=>'GET','request'=>['action'=>'set_anti_ban','target_user_id'=>123]])['http'] === 405, 'No GET writes');
    check(runCase('api', ['session'=>$owner,'origin'=>'https://foreign.example','request'=>['action'=>'set_anti_ban','target_user_id'=>123]])['http'] === 403, 'Reject cross-origin writes');
    check(runCase('legacy_set')['http'] === 403, 'Legacy setter session gate');

    $conn->query("INSERT INTO room_kickouts (user_id,room_id,expires_at) VALUES (123,777,DATE_ADD(NOW(),INTERVAL 1 DAY)),(123,778,NULL),(456,777,NULL)");
    $conn->query("INSERT INTO user_bans (user_id,room_id,is_active,banned_until) VALUES (123,777,1,DATE_ADD(NOW(),INTERVAL 1 DAY)),(123,778,1,NULL),(456,777,1,NULL)");
    $conn->query("INSERT INTO room_blocked_users (user_id,room_id,is_active,expires_at) VALUES (123,777,1,DATE_ADD(NOW(),INTERVAL 1 DAY)),(123,778,1,NULL),(456,777,1,NULL)");
    $result = api('set_anti_ban', $owner);
    check($result['http'] === 200 && $result['body']['anti_ban'] === 1 && $result['body']['ban_protected'] === 1, 'Owner enables protection');
    check((int)$result['body']['anti_ban_set_by'] === 1 && !empty($result['body']['anti_ban_set_at']), 'Setter metadata');
    $row = $conn->query('SELECT * FROM users WHERE id=123')->fetch_assoc();
    check((int)$row['anti_ban'] === 1 && (int)$row['room_kick_ban_protected'] === 1, 'Canonical flag and legacy mirror');
    check((int)$conn->query('SELECT COUNT(*) FROM room_kickouts WHERE user_id=123')->fetch_row()[0] === 0, 'Old kicks cleared across rooms');
    foreach (['user_bans'=>'banned_until','room_blocked_users'=>'expires_at'] as $table=>$expiry) {
        check((int)$conn->query("SELECT COUNT(*) FROM $table WHERE user_id=123 AND (is_active=1 OR $expiry>NOW() OR $expiry IS NULL)")->fetch_row()[0] === 0, "$table restrictions cleared");
        check((int)$conn->query("SELECT COUNT(*) FROM $table WHERE user_id=456 AND is_active=1")->fetch_row()[0] === 1, "$table unrelated target preserved");
    }
    $result = api('get_kick_ban_protection');
    check($result['body']['anti_ban'] === 1 && $result['body']['ban_protected'] === 1 && $result['body']['anti_ban_set_by_name'] === 'owner', 'Protected read and attribution');
    $message = $result['body']['message'];
    foreach (['super_admin','admin','assistant_manager','manager','bd','room_owner','room_admin'] as $role) {
        $result = runCase('account', ['role'=>$role]);
        check($result['http'] === 403 && $result['body']['code'] === 'anti_ban_protected' && $result['body']['message'] === $message, "Account ban rejects $role");
    }
    check((int)$conn->query('SELECT is_banned FROM users WHERE id=123')->fetch_row()[0] === 0, 'Rejected bans leave account unchanged');
    check(runCase('room_guard')['body']['code'] === 'anti_ban_protected', 'Shared room guard');
    foreach (['kick_user','ban_user'] as $action) {
        $result = runCase('room_api', ['request'=>['action'=>$action,'room_id'=>777,'user_id'=>321,'target_user_id'=>123]]);
        check($result['http'] === 403 && $result['body']['code'] === 'anti_ban_protected', "Room creator API $action");
    }
    $result = runCase('kick_api', ['request'=>['action'=>'kick_user','admin_id'=>321,'user_id'=>123,'room_id'=>777,'duration'=>'5min']]);
    check($result['http'] === 403 && $result['body']['code'] === 'anti_ban_protected', 'Kick endpoint enforcement');
    foreach (['user:kicked','user:banned','user:blocked','kick_user','ban_user','block_user'] as $event) {
        $result = runCase('socket', ['event'=>$event]);
        check($result['body']['code'] === 'anti_ban_protected' && $result['body']['anti_ban'] === 1, "Socket rejects $event");
    }
    check(runCase('socket', ['event'=>'session_replaced'])['body']['allowed'] === true, 'Session replacement remains available');
    testRealSocketHandlers($conn, $public);

    // Force an audit failure: the flag/cleanup must all roll back together.
    $conn->query('RENAME TABLE admin_logs TO hidden_admin_logs');
    $result = api('remove_anti_ban', $owner);
    check($result['http'] === 500 && (int)$conn->query('SELECT anti_ban FROM users WHERE id=123')->fetch_row()[0] === 1, 'Failed write rolls back');
    $conn->query('RENAME TABLE hidden_admin_logs TO admin_logs');

    $result = api('remove_anti_ban', $owner);
    check($result['body']['anti_ban'] === 0 && $result['body']['ban_protected'] === 0, 'Owner removes protection');
    $conn->query("INSERT INTO room_kickouts (user_id,room_id,expires_at) VALUES (123,777,DATE_ADD(NOW(),INTERVAL 1 DAY))");
    $conn->query('RENAME TABLE admin_logs TO hidden_admin_logs');
    $result = api('set_anti_ban', $owner);
    check($result['http'] === 500 && (int)$conn->query('SELECT anti_ban FROM users WHERE id=123')->fetch_row()[0] === 0
        && (int)$conn->query('SELECT COUNT(*) FROM room_kickouts WHERE user_id=123')->fetch_row()[0] === 1, 'Failed enabling restores flag and room restrictions');
    $conn->query('RENAME TABLE hidden_admin_logs TO admin_logs');
    check(runCase('room_guard')['body']['allowed'] === true, 'Room moderation restored after removal');
    check(runCase('socket', ['event'=>'user:kicked'])['body']['allowed'] === true, 'Socket moderation restored after removal');
    $result = runCase('account');
    check(!empty($result['body']['ok']) && (int)$conn->query('SELECT is_banned FROM users WHERE id=123')->fetch_row()[0] === 1, 'Staff account ban restored after removal');
    check((int)$conn->query("SELECT COUNT(*) FROM admin_logs WHERE action IN ('set_anti_ban','remove_anti_ban')")->fetch_row()[0] === 2, 'Both changes audited');

    // SVIP8 still has its independent immunity; Anti-Ban takes precedence when both apply.
    $conn->query('UPDATE users SET svip_level=8 WHERE id=123');
    check(runCase('room_guard')['body']['code'] === 'svip8_protected', 'SVIP8 compatibility');
    api('set_anti_ban', $owner);
    check(runCase('room_guard')['body']['code'] === 'anti_ban_protected', 'Anti-Ban precedence over SVIP8');
    echo "Anti-Ban integration: $passed checks passed\n";
} finally {
    unlink($fixture . '/config.php');
    rmdir($fixture);
}
