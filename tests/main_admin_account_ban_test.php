<?php
/** Real moderation guards with a fake DB; never connects or bans a real account. */
require_once __DIR__ . '/../public/room_moderation_guard.php';

class AccountBanTestResult extends mysqli_result
{
    public function __construct(private ?array $row) {}
    public function fetch_assoc(): array|null|false { return $this->row; }
}

class AccountBanTestStatement extends mysqli_stmt
{
    private array $params = [];
    public function __construct(private string $sql, private array $state) {}
    public function bind_param(string $types, mixed &...$vars): bool
    {
        $this->params = $vars;
        return true;
    }
    public function execute(?array $params = null): bool { return true; }
    public function close(): true { return true; }
    public function get_result(): mysqli_result|false
    {
        if (str_contains($this->sql, 'FROM admins')) {
            return new AccountBanTestResult(($this->params[0] ?? 0) === 7 ? ['id' => 7] : null);
        }
        if (str_contains($this->sql, 'SELECT anti_ban FROM users')) {
            return new AccountBanTestResult(['anti_ban' => $this->state['anti_ban'] ?? 1]);
        }
        if (str_contains($this->sql, 'AND is_banned = 1')) {
            $active = !empty($this->state['is_banned']) && empty($this->state['ban_expired']);
            return new AccountBanTestResult($active ? ['id' => 123] : null);
        }
        if (str_contains($this->sql, 'FROM user_vips')) {
            return new AccountBanTestResult(null);
        }
        if (str_contains($this->sql, 'FROM user_svips')) {
            return new AccountBanTestResult(!empty($this->state['svip']) ? ['id' => 1, 'svip_level' => 8] : null);
        }
        if (str_contains($this->sql, 'SELECT svip_level FROM users')) {
            return new AccountBanTestResult(['svip_level' => 0]);
        }
        throw new RuntimeException('Unexpected SQL: ' . $this->sql);
    }
}

class AccountBanTestDatabase extends mysqli
{
    public function __construct(private array $state) {}
    public function prepare(string $query): mysqli_stmt|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            throw new RuntimeException('Guards must never write or remove Anti-Ban');
        }
        return new AccountBanTestStatement($query, $this->state);
    }
}

if (($argv[1] ?? '') === '--child') {
    $case = json_decode(base64_decode($argv[2]), true, 512, JSON_THROW_ON_ERROR);
    $_SESSION = $case['session'] ?? [];
    $_SERVER['REQUEST_METHOD'] = $case['method'] ?? 'POST';
    $_SERVER['HTTP_HOST'] = 'swanstarvoice.online';
    $_SERVER['HTTP_ORIGIN'] = $case['origin'] ?? 'https://swanstarvoice.online';
    $_SERVER['HTTP_SEC_FETCH_SITE'] = $case['fetch_site'] ?? 'same-origin';
    $conn = new AccountBanTestDatabase($case);
    ob_start();
    register_shutdown_function(function () {
        $body = ob_get_clean();
        echo json_encode(['http' => http_response_code() ?: 200, 'body' => json_decode($body, true)]);
    });
    if (($case['op'] ?? '') === 'socket') {
        echo json_encode(antiBanSocketRejection($conn, $case['event'],
            ['user_id' => 123, 'reason' => 'account_ban', 'admin_id' => 7, 'bypass_anti_ban' => true]) ?? ['allowed' => true]);
        exit;
    } elseif (($case['op'] ?? 'account') === 'room') {
        assertUserCanBeRoomKickedOrBanned($conn, 123);
        $adminId = 0;
    } elseif (($case['op'] ?? '') === 'staff') {
        require_once __DIR__ . '/../public/flutter_staff_helper.php';
        echo json_encode(flutter_staff_apply_ban($conn, 123, 1, 'test', 321, '1day', $case['staff_role']));
        exit;
    } else {
        $adminId = assertUserCanBeAccountBanned($conn, 123, $case['admin_id'] ?? 7);
    }
    echo json_encode(['allowed' => true, 'admin_id' => $adminId]);
    exit;
}

function accountBanCase(array $case): array
{
    $process = proc_open([PHP_BINARY, __FILE__, '--child', base64_encode(json_encode($case))],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException($err . $out);
    return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
}

$checks = 0;
function accountBanCheck(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

$owner = ['user_id' => 7, 'role' => 'admin', 'admin_last_activity' => time()];
foreach ([0, 1] as $antiBan) {
    foreach ([false, true] as $svip) {
        $result = accountBanCase(['session' => $owner, 'anti_ban' => $antiBan, 'svip' => $svip]);
        accountBanCheck(($result['body']['allowed'] ?? false) && $result['body']['admin_id'] === 7,
            'Main admin may ban regardless of Anti-Ban or SVIP status, with verified audit actor');
    }
}
foreach ([[], ['user_id' => 7, 'role' => 'admin'],
    ['user_id' => 8, 'role' => 'admin', 'admin_last_activity' => time()],
    ['user_id' => 9, 'role' => 'admin', 'admin_last_activity' => time()],
    ['user_id' => 7, 'role' => 'admin', 'admin_last_activity' => time() - 601]] as $session) {
    $result = accountBanCase(['session' => $session]);
    accountBanCheck($result['http'] === 403 && $result['body']['code'] === 'anti_ban_protected',
        'Submitted admin ID, missing/expired session, revoked or inactive admin cannot override');
}
foreach (['sub_admin', 'manager', 'assistant_manager', 'support', 'super_admin', 'bd', 'Admin', 'room_owner', 'room_admin'] as $role) {
    $result = accountBanCase(['session' => array_replace($owner, ['role' => $role])]);
    accountBanCheck($result['http'] === 403 && $result['body']['code'] === 'anti_ban_protected', "$role cannot override");
}
foreach (['manager', 'assistant_manager', 'super_admin', 'admin', 'bd'] as $role) {
    $result = accountBanCase(['op' => 'staff', 'staff_role' => $role, 'session' => $owner]);
    accountBanCheck($result['http'] === 403 && $result['body']['code'] === 'anti_ban_protected', "App $role remains blocked, even with web session");
}
$result = accountBanCase(['session' => $owner, 'admin_id' => 8]);
accountBanCheck($result['http'] === 403, 'Mismatched submitted admin ID cannot override');
$result = accountBanCase(['session' => $owner, 'admin_id' => 0]);
accountBanCheck($result['body']['admin_id'] === 7, 'Missing submitted actor resolves to authenticated main admin');
foreach ([['origin' => 'https://foreign.example'], ['fetch_site' => 'cross-site'], ['method' => 'GET']] as $extra) {
    $result = accountBanCase(['session' => $owner] + $extra);
    accountBanCheck(in_array($result['http'], [403, 405], true), 'Override requires same-origin POST');
}
$result = accountBanCase(['op' => 'room', 'session' => $owner]);
accountBanCheck($result['http'] === 403 && $result['body']['code'] === 'anti_ban_protected', 'Room kick/ban protection is preserved');
$result = accountBanCase(['anti_ban' => 0]);
accountBanCheck($result['body']['allowed'] && $result['body']['admin_id'] === 0, 'Unprotected account follows existing permissions');
$result = accountBanCase(['anti_ban' => 0, 'svip' => true]);
accountBanCheck($result['body']['code'] === 'svip8_protected', 'SVIP immunity remains for other actors');
foreach (['user:kicked', 'user:banned', 'user:blocked', 'kick_user', 'ban_user', 'block_user'] as $event) {
    $result = accountBanCase(['op' => 'socket', 'event' => $event, 'is_banned' => 1]);
    accountBanCheck($result['body']['allowed'] ?? false, "$event enforces a saved account ban without removing Anti-Ban");
    foreach ([['is_banned' => 0], ['is_banned' => 1, 'ban_expired' => true]] as $state) {
        $result = accountBanCase(['op' => 'socket', 'event' => $event] + $state);
        accountBanCheck($result['body']['code'] === 'anti_ban_protected', "$event rejects forged bypass payloads without an active saved ban");
    }
}
echo "PASS: $checks main-admin account ban policy checks; no database connection or account changes\n";
