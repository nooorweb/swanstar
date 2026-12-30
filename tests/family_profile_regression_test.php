<?php
declare(strict_types=1);

// Run with MySQL CREATE/DROP DATABASE privileges. All fixtures live in a random,
// isolated database; config.php and production data are never loaded.
require_once __DIR__ . '/../public/family_helper.php';
require_once __DIR__ . '/../public/family_profile_helper.php';

function family_test_connection(string $database = ''): mysqli
{
    $defaults = getenv('FAMILY_TEST_DEFAULTS_FILE');
    $settings = $defaults ? (parse_ini_file($defaults, true, INI_SCANNER_RAW)['client'] ?? []) : [];
    $conn = new mysqli(
        $settings['host'] ?? 'localhost', $settings['user'] ?? 'root', $settings['password'] ?? '',
        $database, (int) ($settings['port'] ?? 3306), $settings['socket'] ?? null
    );
    $conn->set_charset('utf8mb4');
    return $conn;
}

function family_test_assert(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
}

function family_test_migrate(mysqli $conn): void
{
    $conn->multi_query((string) file_get_contents(__DIR__ . '/../family_profile_admin_role_2026_11_24.sql'));
    do {
        if ($result = $conn->store_result()) {
            $result->free();
        }
    } while ($conn->more_results() && $conn->next_result());
}

function family_test_endpoint(int $userId, bool $post = false, int $signedInUser = 5): array
{
    global $fixtureDirectory, $database;
    $runner = 'chdir(getenv("FAMILY_TEST_CONFIG_DIR")); '
        . '$_SERVER["REQUEST_METHOD"] = getenv("FAMILY_TEST_METHOD"); '
        . '$_SERVER["HTTP_HOST"] = "untrusted.invalid"; '
        . '$_SESSION["user_id"] = (int) getenv("FAMILY_TEST_SIGNED_IN"); '
        . 'if ($_SERVER["REQUEST_METHOD"] === "POST") { $_POST["user_id"] = getenv("FAMILY_TEST_USER"); } '
        . 'else { $_GET["user_id"] = getenv("FAMILY_TEST_USER"); } '
        . 'require getenv("FAMILY_TEST_ENDPOINT");';
    $environment = array_merge(getenv(), [
        'FAMILY_TEST_DB' => $database, 'FAMILY_TEST_CONFIG_DIR' => $fixtureDirectory,
        'FAMILY_TEST_USER' => (string) $userId, 'FAMILY_TEST_METHOD' => $post ? 'POST' : 'GET',
        'FAMILY_TEST_SIGNED_IN' => (string) $signedInUser,
        'FAMILY_TEST_ENDPOINT' => realpath(__DIR__ . '/../public/get_my_family.php'),
    ]);
    $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $runner],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $fixtureDirectory, $environment);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start isolated endpoint');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    family_test_assert($exit === 0 && $errors === '', 'Endpoint process failed: ' . $errors);
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$checks = 0;
$database = 'swanstar_family_qa_' . bin2hex(random_bytes(6));
$fixtureDirectory = sys_get_temp_dir() . '/' . $database;
$conn = family_test_connection();
$conn->query('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$conn->select_db($database);
mkdir($fixtureDirectory, 0700);

try {
    // The isolated config only creates a connection to our generated test DB.
    $config = '<?php $defaults = getenv("FAMILY_TEST_DEFAULTS_FILE"); '
        . '$s = $defaults ? (parse_ini_file($defaults, true, INI_SCANNER_RAW)["client"] ?? []) : []; '
        . '$db = getenv("FAMILY_TEST_DB"); '
        . 'if (!preg_match("/^swanstar_family_qa_[a-f0-9]{12}$/D", $db)) { exit(9); } '
        . '$conn = new mysqli($s["host"] ?? "localhost", $s["user"] ?? "root", $s["password"] ?? "", '
        . '$db, (int) ($s["port"] ?? 3306), $s["socket"] ?? null); $conn->set_charset("utf8mb4");';
    file_put_contents($fixtureDirectory . '/config.php', $config);
    chmod($fixtureDirectory . '/config.php', 0600);

    foreach ([
        'CREATE TABLE users (id INT PRIMARY KEY, username VARCHAR(100), name VARCHAR(255), profile_url TEXT, country VARCHAR(100))',
        'CREATE TABLE families (id INT AUTO_INCREMENT PRIMARY KEY, family_id VARCHAR(5) UNIQUE, leader_id INT,
            name VARCHAR(255), logo TEXT, level INT DEFAULT 0, approval_status VARCHAR(20), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)',
        "CREATE TABLE family_members (id INT AUTO_INCREMENT PRIMARY KEY, family_id VARCHAR(5), user_id INT,
            role ENUM('leader','member') NULL DEFAULT 'member', joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
        'CREATE TABLE family_levels (id INT AUTO_INCREMENT PRIMARY KEY, level_number INT, name VARCHAR(255),
            min_coins DECIMAL(15,2), max_coins DECIMAL(15,2), is_active TINYINT DEFAULT 1)',
        'CREATE TABLE family_requests (id INT AUTO_INCREMENT PRIMARY KEY, family_id VARCHAR(5), user_id INT,
            status VARCHAR(20), requested_at DATETIME, responded_at DATETIME)',
        'CREATE TABLE family_gift_transactions (family_id VARCHAR(5), sender_id INT, coins_amount DECIMAL(15,2))',
        'CREATE TABLE family_sending_stats (family_id VARCHAR(5), total_sending DECIMAL(15,2), monthly_sending DECIMAL(15,2),
            current_month VARCHAR(7), last_updated DATETIME)',
    ] as $sql) {
        $conn->query($sql);
    }
    $conn->query("INSERT INTO users VALUES
        (1,'owner','Owner','uploads/profiles/owner.jpg','PK'),
        (2,'admin','Admin','/uploads/profiles/admin.jpg','PK'),
        (3,'member','Member','https://cdn.example.com/member.jpg','PK'),
        (4,'outsider','Outsider','uploads/profiles/outsider.jpg','PK'),
        (5,'other','Other owner','uploads/profiles/other.jpg','PK'),
        (6,'pending','Pending owner','uploads/profiles/pending.jpg','PK')");
    $conn->query("INSERT INTO families (family_id,leader_id,name,logo,approval_status) VALUES
        ('TEST1',1,'Test family','uploads/family/logo.jpg','approved'),
        ('TEST2',5,'Other family','uploads/family/other.jpg','approved'),
        ('PEND1',6,'Pending family','uploads/family/pending.jpg','pending')");
    $conn->query("INSERT INTO family_members (family_id,user_id,role) VALUES
        ('TEST1',1,'leader'),('TEST1',2,'member'),('TEST1',3,'member'),('TEST2',5,'leader')");
    $before = $conn->query('SELECT user_id,role FROM family_members ORDER BY user_id')->fetch_all(MYSQLI_ASSOC);
    family_test_migrate($conn);
    family_test_migrate($conn);
    $after = $conn->query('SELECT user_id,role FROM family_members ORDER BY user_id')->fetch_all(MYSQLI_ASSOC);
    family_test_assert($before === $after, 'Migration must preserve existing role assignments and be idempotent');
    $conn->query("UPDATE family_members SET role='admin' WHERE user_id=2");

    $payloads = [];
    foreach ([1 => 'leader', 2 => 'admin', 3 => 'member'] as $userId => $role) {
        $response = family_test_endpoint($userId);
        $data = $response['data'];
        $family = $data['family'];
        family_test_assert($response['status'] === 'success' && $data['is_family'] === 1, "$role gets family");
        family_test_assert($family['family_id'] === 'TEST1' && $family['viewer_role'] === $role, "$role resolves requested profile");
        family_test_assert($family['member_count'] === 3 && count($data['members']) === 3, "$role receives complete roster");
        family_test_assert(in_array($userId, array_column($data['members'], 'user_id'), true), "$role is present in roster");
        family_test_assert($family['leader']['role'] === 'leader' && $family['leader']['user_id'] === 1, 'Explicit leader identity');
        family_test_assert($family['leader']['profile_url'] === 'https://swanstarvoice.online/uploads/profiles/owner.jpg', 'Absolute leader image');
        family_test_assert($family['logo'] === 'https://swanstarvoice.online/uploads/family/logo.jpg', 'Canonical family logo ignores request host');
        family_test_assert($family['level'] === ['name' => 'Iron', 'level_number' => 1], 'Non-null unconfigured level fallback');
        foreach ($data['members'] as $member) {
            family_test_assert(isset($member['user_id'], $member['name'], $member['role'], $member['profile_url'])
                && (bool) preg_match('~^https://~', $member['profile_url']), 'Complete member identity with full image URL');
        }
        $payloads[$userId] = $data;
    }
    family_test_assert($payloads[1]['members'] === $payloads[2]['members']
        && $payloads[1]['members'] === $payloads[3]['members'], 'Leader/admin/member return identical rosters');
    family_test_assert($payloads[1]['family']['logo'] === $payloads[3]['family']['logo'], 'Same profile banner logo');
    family_test_assert(family_test_endpoint(3, true)['data']['members'] === $payloads[3]['members'], 'POST form compatibility');
    family_test_assert(family_test_endpoint(3, false, 1)['data']['family']['family_id'] === 'TEST1', 'Signed-in identity cannot replace profile user');
    family_test_assert(family_test_endpoint(5, false, 1)['data']['family']['family_id'] === 'TEST2', 'Different profile never echoes signed-in family');
    $outside = family_test_endpoint(4)['data'];
    family_test_assert($outside['is_family'] === 0 && $outside['family'] === null && $outside['members'] === [], 'No-family profile has empty roster');
    family_test_assert(family_test_endpoint(999)['data']['is_family'] === 0, 'Unknown profile cannot inherit signed-in family');
    family_test_assert(family_test_endpoint(0)['status'] === 'error', 'Missing/zero user ID rejected');
    $pending = family_test_endpoint(6)['data'];
    family_test_assert($pending['is_family'] === 1 && $pending['family']['family_id'] === 'PEND1'
        && $pending['family']['approval_status'] === 'approved'
        && $pending['pending_family'] === null, 'Pending family is auto-approved and returned as membership');

    $conn->query("INSERT INTO family_levels (level_number,name,min_coins,max_coins) VALUES (2,'Silver',0,1000)");
    family_test_assert(family_test_endpoint(3)['data']['family']['level']['name'] === 'Silver', 'Configured progression takes precedence');
    $profile = ['user' => ['id' => 2]];
    family_profile_attach_to_response($conn, $profile);
    family_test_assert($profile['family']['viewer_role'] === 'admin'
        && $profile['family'] === $profile['user']['family'] && $profile['user']['is_family'] === 1, 'Profile fallback supports admin and same family object');
    $profile = ['user' => ['id' => 4]];
    family_profile_attach_to_response($conn, $profile);
    family_test_assert($profile['family'] === null && $profile['user']['is_family'] === 0, 'Fallback excludes unrelated family');
    family_test_assert(family_format_logo_url('//cdn.example.com/avatar.jpg') === 'https://cdn.example.com/avatar.jpg', 'Protocol-relative image normalization');
    family_test_assert(family_format_logo_url('https://cdn.example.com/avatar.jpg') === 'https://cdn.example.com/avatar.jpg', 'Existing CDN image preserved');
    family_test_assert(family_format_logo_url('  ') === null, 'Blank media remains absent');
    echo "Family profile regression: $checks checks passed in isolated database.\n";
} finally {
    // Only the exact randomly created fixture schema and known config are removed.
    if (preg_match('/^swanstar_family_qa_[a-f0-9]{12}$/D', $database)) {
        $conn->query('DROP DATABASE `' . $database . '`');
    }
    if (is_file($fixtureDirectory . '/config.php')) {
        unlink($fixtureDirectory . '/config.php');
    }
    rmdir($fixtureDirectory);
    $conn->close();
}
