<?php
declare(strict_types=1);

// Run on the production PHP runtime. Fixtures stay in memory: no DB connection,
// user/room mutations, daemon startup, or messages to real users.
$root = $argv[1] ?? dirname(__DIR__);
require_once $root . '/public/vendor/autoload.php';

function cp_assert(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function cp_method(string $source, string $name): string
{
    $tokens = token_get_all($source);
    foreach ($tokens as $i => $token) {
        if (!is_array($token) || $token[0] !== T_FUNCTION) continue;
        $j = $i + 1;
        while (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][1] !== $name) continue;
        $body = '';
        $depth = 0;
        $opened = false;
        for ($j = $i; isset($tokens[$j]); $j++) {
            $part = $tokens[$j];
            $body .= is_array($part) ? $part[1] : $part;
            if ($part === '{' || (is_array($part) && in_array($part[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
                $opened = true;
            } elseif ($part === '}' && --$depth === 0 && $opened) {
                return $body;
            }
        }
    }
    throw new RuntimeException('Missing method: ' . $name);
}

class CpFixtureResult extends mysqli_result
{
    public function __construct(private array $rows) {}
    public function fetch_all(int $mode = MYSQLI_NUM): array { return $this->rows; }
}

class CpFixtureStatement extends mysqli_stmt
{
    private array $params = [];
    public function __construct(private CpFixtureDatabase $fixture) {}
    public function bind_param(string $types, mixed &...$vars): bool { $this->params = &$vars; return true; }
    public function execute(?array $params = null): bool { return true; }
    public function get_result(): mysqli_result|false
    {
        return new CpFixtureResult(array_values(array_filter($this->fixture->rows, fn ($r) =>
            $r['status'] === 'active' && $r['slug'] === 'couple' && $r['is_active'] === 1
            && in_array($this->params[0], [$r['user_a_id'], $r['user_b_id']], true)
        )));
    }
    public function close(): true { return true; }
}

class CpFixtureDatabase extends mysqli
{
    public array $rows = [];
    public bool $fail = false;
    public function __construct() {}
    public function prepare(string $query): mysqli_stmt|false
    {
        cp_assert(str_contains($query, "r.status = 'active'") && str_contains($query, "c.slug = 'couple'")
            && str_contains($query, 'c.is_active = 1'), 'Only active Couple bonds qualify');
        cp_assert(!preg_match('/current_level\s*[><=]/', $query), 'All real CP levels qualify');
        if ($this->fail) throw new RuntimeException('Fixture lookup failure');
        return new CpFixtureStatement($this);
    }
}

class CpFixtureConnection implements Ratchet\ConnectionInterface
{
    public array $messages = [];
    public function send($data) { $this->messages[] = json_decode($data, true, 512, JSON_THROW_ON_ERROR); return $this; }
    public function close() {}
    public function events(string $event): array { return array_values(array_filter($this->messages, fn ($m) => ($m['event'] ?? '') === $event)); }
}

// Load the actual event, dedupe, vacate, and room-routing methods from the file
// under test. Only user lookup is substituted; SQL and socket I/O are captured.
$source = (string) file_get_contents($root . '/public/seat_websocket.php');
$methods = '';
foreach (['broadcastCpPairOnSeat', 'cpProfileUrl', 'cpPairKey', 'reconcileCpPairStateForRoom',
    'findSeatedUserByInternalId', 'clearUserSeatInMemory', 'broadcastToRoom', 'encodeSeatJson',
    'absoluteAssetUrl', 'getAppBaseUrl'] as $method) {
    $methods .= cp_method($source, $method);
}
eval('class CpSeatProbe {
    public $db; public $roomSeats = []; public $userConnections = [];
    public $users = []; public $cpActivePairs = []; public $appBaseUrl = null;
    private function getUserInfo($id) { return $this->users[$id] ?? null; }
    private function seatUserMatches($a, $b) { return $a === $b; }
    ' . $methods . '
}');

$call = static function (object $probe, string $method, ...$args) {
    return (new ReflectionMethod($probe, $method))->invoke($probe, ...$args);
};
$fixture = static function (int $level = 2): array {
    $probe = new CpSeatProbe;
    $probe->db = new CpFixtureDatabase;
    $probe->db->rows = [[
        'user_a_id' => 101, 'user_b_id' => 202, 'current_level' => $level,
        'status' => 'active', 'slug' => 'couple', 'is_active' => 1,
        'user_a_username' => 'Alice', 'user_b_username' => 'Bob',
        'user_a_profile_url' => 'uploads/profiles/alice.jpg',
        'user_b_profile_url' => 'http://cdn.example/bob.webp',
    ]];
    $probe->users = [101 => ['id' => 101], 202 => ['id' => 202], 22 => ['id' => 202]];
    $probe->roomSeats = [12345 => [1 => ['user_id' => 101, 'is_occupied' => true], 2 => ['user_id' => 202, 'is_occupied' => true]]];
    $connections = [];
    foreach ([12345, 12345, 12345, 99999] as $i => $room) {
        $connections[$i] = new CpFixtureConnection;
        $probe->userConnections[$i] = ['room_id' => (string) $room, 'connection' => $connections[$i]];
    }
    $probe->userConnections[4] = ['room_id' => 12345, 'internal' => true, 'connection' => new CpFixtureConnection];
    return [$probe, $connections];
};

$scenarios = 0;
ob_start();
try {
    foreach ([0, 1, 2, 3, 4, 5, 6, 9] as $level) {
        [$probe, $connections] = $fixture($level);
        $call($probe, 'broadcastCpPairOnSeat', 12345, 202);
        foreach (array_slice($connections, 0, 3) as $connection) {
            cp_assert(count($connection->events('cp:pair_on_seat')) === 1, 'Exactly one event for every room member including both partners');
            $data = $connection->events('cp:pair_on_seat')[0]['data'];
            cp_assert($data['room_id'] === 12345 && $data['cp_level'] === $level, 'Real room and level');
            cp_assert($data['first_partner']['user_id'] === 101 && $data['first_partner']['username'] === 'Alice', 'Already-seated partner is first/right');
            cp_assert($data['second_partner']['user_id'] === 202 && $data['second_partner']['username'] === 'Bob', 'Newly-seated partner is second/left');
            cp_assert($data['first_partner']['profile_url'] === 'https://swanstarvoice.online/uploads/profiles/alice.jpg', 'Relative avatar becomes absolute HTTPS');
            cp_assert($data['second_partner']['profile_url'] === 'https://cdn.example/bob.webp', 'HTTP avatar becomes HTTPS');
            cp_assert($data['event_id'] === '12345:101:202', 'Stable dedupe ID');
            cp_assert(count($connection->events('cp6:pair_on_mic')) === ($level >= 6 ? 1 : 0), 'Legacy patti only for level 6+');
        }
        cp_assert($connections[3]->messages === [] && $probe->userConnections[4]['connection']->messages === [], 'No other-room or internal recipients');
        $call($probe, 'broadcastCpPairOnSeat', 12345, 202);
        $call($probe, 'broadcastCpPairOnSeat', 12345, 101);
        cp_assert(count($connections[0]->events('cp:pair_on_seat')) === 1, 'No replay while co-seated');

        // Atomic switch preserves membership; the active interval stays armed.
        $probe->roomSeats[12345][3] = $probe->roomSeats[12345][2];
        unset($probe->roomSeats[12345][2]);
        $call($probe, 'reconcileCpPairStateForRoom', 12345);
        $call($probe, 'broadcastCpPairOnSeat', 12345, 202);
        cp_assert(count($connections[0]->events('cp:pair_on_seat')) === 1, 'No replay on seat switch');

        // Real vacate clears the marker and an immediate reseat emits again.
        $call($probe, 'clearUserSeatInMemory', 12345, 202);
        cp_assert($probe->cpActivePairs === [], 'Vacate re-arms pair');
        $probe->roomSeats[12345][2] = ['user_id' => 202, 'is_occupied' => true];
        $call($probe, 'broadcastCpPairOnSeat', 12345, 22);
        cp_assert(count($connections[0]->events('cp:pair_on_seat')) === 2, 'Immediate reseat emits even within former cooldown, resolving display ID');
        $call($probe, 'clearUserSeatInMemory', 12345, 101);
        $probe->roomSeats[12345][1] = ['user_id' => 101, 'is_occupied' => true];
        $call($probe, 'broadcastCpPairOnSeat', 12345, 101);
        $reverse = $connections[0]->events('cp:pair_on_seat')[2]['data'];
        cp_assert($reverse['first_partner']['user_id'] === 202 && $reverse['second_partner']['user_id'] === 101, 'Partner ordering follows arrival, not numeric ID');
        $scenarios++;
    }

    foreach (['best_friend', 'love', 'close_friend', 'brother', 'sister', 'family'] as $slug) {
        [$probe, $connections] = $fixture();
        $probe->db->rows[0]['slug'] = $slug;
        $call($probe, 'broadcastCpPairOnSeat', 12345, 202);
        cp_assert($connections[0]->messages === [], 'Excluded non-Couple bond: ' . $slug);
        $scenarios++;
    }
    foreach (['pending', 'ended', 'rejected', 'disabled_category', 'partner_other_room', 'newcomer_not_seated', 'lookup_error'] as $case) {
        [$probe, $connections] = $fixture();
        if (in_array($case, ['pending', 'ended', 'rejected'], true)) $probe->db->rows[0]['status'] = $case;
        if ($case === 'disabled_category') $probe->db->rows[0]['is_active'] = 0;
        if ($case === 'partner_other_room') unset($probe->roomSeats[12345][1]);
        if ($case === 'newcomer_not_seated') unset($probe->roomSeats[12345][2]);
        if ($case === 'lookup_error') $probe->db->fail = true;
        $call($probe, 'broadcastCpPairOnSeat', 12345, 202);
        cp_assert($connections[0]->messages === [], 'No event: ' . $case);
        $scenarios++;
    }
    [$probe] = $fixture();
    cp_assert($call($probe, 'cpProfileUrl', '//cdn.example/avatar.png') === 'https://cdn.example/avatar.png', 'Protocol-relative HTTPS avatar');
    $occupy = cp_method($source, 'handleOccupySeat');
    cp_assert(strpos($occupy, 'if (empty($result[\'already\']))') < strpos($occupy, '$this->broadcastCpPairOnSeat('), 'Fresh occupy guard');
    cp_assert(!str_contains(cp_method($source, 'handleJoinRoom'), 'broadcastCpPairOnSeat'), 'Room entry never triggers CP event');
    cp_assert(!str_contains(cp_method($source, 'handleSwitchSeat'), 'broadcastCpPairOnSeat'), 'Seat switch never triggers CP event');
    cp_assert(str_contains(cp_method($source, 'hydrateRoomSeatsFromDatabase'), 'reconcileCpPairStateForRoom'), 'DB hydration re-arms vacated pairs');
    $scenarios++;
} finally {
    ob_end_clean();
}
echo "OK: {$scenarios} CP seating scenarios passed; no production data changed.\n";
