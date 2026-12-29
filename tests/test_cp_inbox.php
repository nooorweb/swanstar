<?php
declare(strict_types=1);

// Real helper SQL runs against private, in-memory fixtures. No production writes.
$root = $argv[1] ?? dirname(__DIR__);
$areFriends = false;
function friend_are_friends(mysqli $conn, int $a, int $b): bool { return $GLOBALS['areFriends']; }
function chat_is_protected_system_peer(mysqli $conn, int $id): bool { return $id === 99; }
function chat_ensure_hides_table(mysqli $conn): void {}
function gift_resolve_user_id(mysqli $conn, mixed $id): int { return (int) $id; }
function chat_user_refs(mysqli $conn, int $id): array { return [$id, $id + 1000]; }
function chat_messages_has_column(mysqli $conn, string $column): bool { return true; }

class CpInboxRows extends RuntimeException
{
    public function __construct(public array $rows) { parent::__construct('Captured inbox query'); }
}

class CpInboxResult extends mysqli_result
{
    private int $cursor = 0;
    public function __construct(private array $rows) {}
    public function fetch_assoc(): array|null|false { return $this->rows[$this->cursor++] ?? null; }
}

class CpInboxStatement extends mysqli_stmt
{
    private array $params = [];
    private array $rows = [];
    public function __construct(private PDO $db, private string $sql) {}
    public function bind_param(string $types, mixed &...$vars): bool { $this->params = &$vars; return true; }
    public function execute(?array $params = null): bool
    {
        $stmt = $this->db->prepare($this->sql);
        $stmt->execute($params ?? $this->params);
        $this->rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return true;
    }
    public function get_result(): mysqli_result|false
    {
        // Check the actual shared inbox query before unrelated profile/presence work.
        if (str_contains($this->sql, 'SELECT cr.*')) {
            throw new CpInboxRows($this->rows);
        }
        return new CpInboxResult($this->rows);
    }
    public function close(): true { return true; }
}

class CpInboxDatabase extends mysqli
{
    public PDO $fixture;
    public function __construct() { $this->fixture = new PDO('sqlite::memory:'); }
    public function prepare(string $query): mysqli_stmt|false { return new CpInboxStatement($this->fixture, $query); }
}

require_once $root . '/public/chat_realtime_helper.php';
require_once $root . '/public/friend_helpers.php';
$conn = new CpInboxDatabase();
$db = $conn->fixture;
$db->exec('CREATE TABLE cp_relationships (user_a_id INTEGER, user_b_id INTEGER, status TEXT);
    CREATE TABLE chat_blocked_users (user_id INTEGER, blocked_user_id INTEGER);
    CREATE TABLE chatrooms (id INTEGER, user1_id INTEGER, user2_id INTEGER, last_activity TEXT, created_at TEXT);
    CREATE TABLE chatroom_hides (user_id INTEGER, chatroom_id INTEGER, hidden_at TEXT);
    CREATE TABLE chat_messages (chatroom_id INTEGER, created_at TEXT, is_deleted INTEGER);
    INSERT INTO chatrooms VALUES (1,10,20,NULL,"2026-11-20 10:00:00"), (2,30,40,NULL,"2026-11-20 10:00:00");
    INSERT INTO chat_messages VALUES (1,"2026-11-20 10:00:00",0), (2,"2026-11-20 10:00:00",0);');
$checks = 0;
function cp_inbox_assert(bool $ok, string $label): void
{
    if (!$ok) { throw new RuntimeException($label); }
    $GLOBALS['checks']++;
    echo "PASS: $label\n";
}
function cp_inbox_ids(mysqli $conn, int $userId): array
{
    try { chat_list_inbox_for_user($conn, $userId); }
    catch (CpInboxRows $captured) { return array_map('intval', array_column($captured->rows, 'id')); }
    throw new RuntimeException('Shared inbox SQL was not executed');
}

cp_inbox_assert(!friend_can_send_dm($conn, 0, 20), 'Invalid sender denied');
cp_inbox_assert(!friend_can_send_dm($conn, 10, 10), 'Self messaging denied');
cp_inbox_assert(friend_can_send_dm($conn, 10, 99), 'System peer exemption preserved');
cp_inbox_assert(!friend_can_send_dm($conn, 10, 20), 'Unrelated nonfriends denied');
foreach (['pending', 'rejected', 'ended', 'active'] as $status) {
    $db->exec('DELETE FROM cp_relationships');
    $db->prepare('INSERT INTO cp_relationships VALUES (10,20,?)')->execute([$status]);
    foreach ([[10,20], [20,10]] as [$sender,$receiver]) {
        cp_inbox_assert(friend_can_send_dm($conn, $sender, $receiver) === ($status === 'active'), "$status CP permission $sender to $receiver");
    }
}
$db->exec('INSERT INTO chat_blocked_users VALUES (10,20)');
cp_inbox_assert(!friend_can_send_dm($conn, 10, 20), 'CP does not bypass sender block');
cp_inbox_assert(!friend_can_send_dm($conn, 20, 10), 'CP does not bypass receiver block');
$db->exec('DELETE FROM chat_blocked_users');
$areFriends = true;
$db->exec('DELETE FROM cp_relationships');
cp_inbox_assert(friend_can_send_dm($conn, 10, 20), 'Mutual friends still allowed without CP');
$areFriends = false;

cp_inbox_assert(!chat_user_has_hidden_chatroom($conn, 10, 1), 'Visible conversation is not hidden');
cp_inbox_assert(cp_inbox_ids($conn, 10) === [1], 'Shared inbox excludes unrelated chatrooms');
$db->exec('INSERT INTO chatroom_hides VALUES (10,1,"2026-11-21 10:00:00")');
cp_inbox_assert(chat_user_has_hidden_chatroom($conn, 10, 1), 'Deleted old history remains hidden');
cp_inbox_assert(cp_inbox_ids($conn, 10) === [], 'Shared inbox hides old history');
cp_inbox_assert(!chat_user_has_hidden_chatroom($conn, 20, 1), 'Hide is specific to the deleting user');
cp_inbox_assert(cp_inbox_ids($conn, 20) === [1], 'Other partner retains their inbox row');
$db->exec('INSERT INTO chat_messages VALUES (2,"2026-11-22 10:00:00",0), (1,"2026-11-22 10:00:00",1)');
cp_inbox_assert(chat_user_has_hidden_chatroom($conn, 10, 1), 'Deleted messages and another room do not restore history');
cp_inbox_assert(cp_inbox_ids($conn, 10) === [], 'Shared inbox ignores deleted new messages');
$db->exec('INSERT INTO chat_messages VALUES (1,"2026-11-23 10:00:00",0)');
cp_inbox_assert(!chat_user_has_hidden_chatroom($conn, 10, 1), 'New message restores HTTP conversation visibility');
cp_inbox_assert(cp_inbox_ids($conn, 10) === [1], 'New message restores shared HTTP and WS inbox visibility');
$db->exec('UPDATE chatroom_hides SET user_id=1010');
cp_inbox_assert(cp_inbox_ids($conn, 10) === [1], 'New messages restore legacy user-reference inbox hides');
$db->exec('UPDATE chatroom_hides SET hidden_at="2026-11-24 10:00:00"');
cp_inbox_assert(cp_inbox_ids($conn, 10) === [], 'Deleting again hides the conversation until another message');
echo "$checks CP inbox checks passed\n";
