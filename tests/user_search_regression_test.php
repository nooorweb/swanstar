<?php
declare(strict_types=1);

// Integration regression suite. Use an isolated local MySQL/MariaDB instance;
// never load config.php or connect to the production database.
require_once __DIR__ . '/../public/unique_id_history_helpers.php';
require_once __DIR__ . '/../public/coin_seller_helpers.php';
require_once __DIR__ . '/../public/app_search_helper.php';
require_once __DIR__ . '/../public/svip_equipment_helper.php';

function search_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Load the actual handlers without starting the daemon or running API dispatch/auth.
function search_test_function(string $file, string $name): string
{
    $tokens = token_get_all((string) file_get_contents($file));
    foreach ($tokens as $i => $token) {
        if (!is_array($token) || $token[0] !== T_FUNCTION) {
            continue;
        }
        $j = $i + 1;
        while (isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
            $j++;
        }
        if (!is_array($tokens[$j]) || $tokens[$j][1] !== $name) {
            continue;
        }
        $source = '';
        $depth = 0;
        $opened = false;
        for ($j = $i; isset($tokens[$j]); $j++) {
            $part = $tokens[$j];
            $source .= is_array($part) ? $part[1] : $part;
            if ($part === '{') {
                $depth++;
                $opened = true;
            } elseif ($part === '}' && --$depth === 0 && $opened) {
                return $source;
            }
        }
    }
    throw new RuntimeException('Handler not found: ' . $name);
}

$wsSource = search_test_function(__DIR__ . '/../public/user_search_websocket.php', 'searchUsersInDatabase');
$onlineSource = search_test_function(__DIR__ . '/../public/user_search_websocket.php', 'isUserOnline');
eval('class SearchRegressionProbe { public mysqli $conn; public array $userConnections = []; ' . $wsSource . $onlineSource . ' }');
eval(search_test_function(__DIR__ . '/../public/admin_room_manager.php', 'searchUsers'));
eval(search_test_function(__DIR__ . '/../public/room_user_manager.php', 'searchUsersForRoom'));
eval(search_test_function(__DIR__ . '/../public/coin_seller_api.php', 'handle_list_sellers'));

function admin_country_filter(): ?string { return null; }
$merchantSource = (string) file_get_contents(__DIR__ . '/../public/manager_merchant.php');
$merchantStart = strpos($merchantSource, "case 'get_merchants':");
$merchantEnd = strpos($merchantSource, "case 'get_merchant_details':", $merchantStart);
$merchantCase = substr($merchantSource, $merchantStart, $merchantEnd - $merchantStart);
eval('function search_test_merchants(mysqli $conn, array $request): void {
    $_REQUEST = $request; $limit = 20; $offset = 0;
    switch ("get_merchants") { ' . $merchantCase . ' }
}');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('127.0.0.1', 'root', '', '', (int) (getenv('SEARCH_TEST_DB_PORT') ?: 33317));
$database = 'swanstar_search_regression_' . getmypid();
$conn->query('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$conn->select_db($database);
$conn->set_charset('utf8mb4');

try {
    foreach ([
        'CREATE TABLE users (
            id INT PRIMARY KEY, unique_user_id VARCHAR(32), username VARCHAR(100), name VARCHAR(255),
            email VARCHAR(255), country VARCHAR(100), profile_url TEXT, gender VARCHAR(20), created_at DATETIME,
            phone VARCHAR(50), merchant INT DEFAULT 0, merchant_coins DECIMAL(20,2) DEFAULT 0,
            seller_type VARCHAR(20), seller_whatsapp VARCHAR(64), seller_status VARCHAR(20), seller_parent_id INT
        )',
        'CREATE TABLE user_coins (user_id INT PRIMARY KEY, gold_coins DECIMAL(20,2), diamond_coins DECIMAL(20,2))',
        'CREATE TABLE user_follows (id INT PRIMARY KEY, follower_id INT, following_id INT)',
        'CREATE TABLE room_participants (room_id INT, user_id INT)',
        'CREATE TABLE coin_transactions (
            sender_id INT, receiver_id INT, transaction_type VARCHAR(40),
            gold_coins_sent DECIMAL(20,2), diamond_coins_received DECIMAL(20,2)
        )',
        'CREATE TABLE unique_id_change_history (
            id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, old_unique_id VARCHAR(32),
            new_unique_id VARCHAR(32), deleted_at DATETIME NULL
        )',
        'CREATE TABLE user_svips (
            id INT PRIMARY KEY, user_id INT, svip_level INT, is_active INT, expires_at DATETIME NULL
        )',
        "INSERT INTO users (id, unique_user_id, username, name, email, country, profile_url, gender, created_at) VALUES
            (30044227, '30044227', 'ceo', 'Other account', '', 'Bangladesh', '', 'male', NOW()),
            (60019630, 'CEO', 'OFFLINE', 'CEO account', '', 'Pakistan', '', 'male', NOW()),
            (60019631, NULL, 'ordinary', 'Regular user', '', 'Pakistan', '', 'female', NOW()),
            (60019632, '77', 'numeric', 'Numeric unique', '', 'Pakistan', '', 'male', NOW())",
        "UPDATE users SET merchant = 1, seller_type = 'global', seller_status = 'active' WHERE id = 60019630",
        "INSERT INTO users (id, unique_user_id, username, name, email, country, profile_url, gender, created_at) VALUES
            (77, 'shop77', 'shop77', 'Account id 77', '', 'Bangladesh', '', 'male', NOW())",
        "UPDATE users SET merchant = 1, seller_type = 'normal', seller_status = 'active' WHERE id = 77",
        "INSERT INTO unique_id_change_history (user_id, old_unique_id, new_unique_id)
            VALUES (60019631, 'formerID', 'ordinaryID')",
        "INSERT INTO user_svips VALUES
            (1, 60019630, 5, 1, DATE_ADD(NOW(), INTERVAL 30 DAY)),
            (2, 60019631, 8, 1, DATE_SUB(NOW(), INTERVAL 1 DAY)),
            (3, 60019632, 3, 0, DATE_ADD(NOW(), INTERVAL 30 DAY))",
    ] as $sql) {
        $conn->query($sql);
    }

    foreach (['CEO', 'ceo', ' CEO ', '60019630', 60019630] as $ref) {
        search_test_assert(coin_seller_resolve_user_id($conn, $ref) === 60019630, 'CEO Unique ID must beat username collision');
        $pack = app_search_users($conn, (string) $ref);
        search_test_assert((int) ($pack['results'][0]['id'] ?? 0) === 60019630, 'HTTP search must resolve both IDs');
    }
    search_test_assert(coin_seller_resolve_user_id($conn, '77.0') === 60019632, 'Numeric-string normalization');
    search_test_assert(coin_seller_resolve_user_id($conn, 'ordinary') === 60019631, 'Keep username fallback');
    search_test_assert(coin_seller_resolve_user_id($conn, 'formerID') === 60019631, 'Keep historical Unique ID fallback');
    search_test_assert(coin_seller_resolve_user_id($conn, '60019630junk') === 0, 'Never coerce an invalid ID to another user');
    search_test_assert(coin_seller_resolve_user_id($conn, '99999999') === 0, 'Unknown IDs must not resolve');

    // WebSocket fallback used to throw: 19 placeholders/values, only 18 type characters.
    $probe = new SearchRegressionProbe();
    $probe->conn = $conn;
    foreach (['CEO', '60019630', 'Regular', 'missing-user'] as $term) {
        $result = $probe->searchUsersInDatabase($term, 60019632);
        $ids = array_map('intval', array_column($result['data']['results'], 'id'));
        search_test_assert(
            $term === 'missing-user' ? $ids === [] : in_array($term === 'Regular' ? 60019631 : 60019630, $ids, true),
            'WebSocket search must support both IDs, names, and no matches'
        );
    }
    foreach (['CEO', '60019630', 'Regular'] as $term) {
        ob_start();
        searchUsers($conn, ['search_term' => $term]);
        $result = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
        $ids = array_map('intval', array_column($result['data']['users'], 'id'));
        search_test_assert(in_array($term === 'Regular' ? 60019631 : 60019630, $ids, true), 'Room admin search must find either ID and preserve names');

        ob_start();
        searchUsersForRoom($conn, $term, 1);
        $result = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
        $ids = array_map('intval', array_column($result['data']['users'], 'id'));
        search_test_assert(in_array($term === 'Regular' ? 60019631 : 60019630, $ids, true), 'Room member search must support IDs and names');
    }
    $conn->query('INSERT INTO room_participants VALUES (1, 60019630)');
    ob_start();
    searchUsersForRoom($conn, 'CEO', 1);
    $result = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
    $ids = array_map('intval', array_column($result['data']['users'], 'id'));
    search_test_assert(!in_array(60019630, $ids, true), 'Existing room membership exclusion must remain enforced');

    foreach (['CEO', '60019630'] as $term) {
        ob_start();
        handle_list_sellers($conn, ['q' => $term], true);
        $result = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
        search_test_assert((int) ($result['sellers'][0]['id'] ?? 0) === 60019630, 'Seller listing must accept User ID and Unique ID');

        ob_start();
        search_test_merchants($conn, ['search' => $term, 'country' => 'Pakistan']);
        $result = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
        search_test_assert((int) ($result['data']['merchants'][0]['id'] ?? 0) === 60019630, 'Merchant management search must accept both IDs');
        search_test_assert((int) $result['data']['total_merchants'] === 1, 'Merchant pagination counts must use the same ID/country filters');
    }
    ob_start();
    handle_list_sellers($conn, ['q' => '77', 'country' => 'Pakistan'], true);
    $result = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
    search_test_assert((int) ($result['sellers'][0]['id'] ?? 0) === 77, 'Account id must still find the seller when that number is another user Unique ID');
    ob_start();
    handle_list_sellers($conn, ['q' => 'CEO account'], true);
    $result = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
    search_test_assert((int) ($result['sellers'][0]['id'] ?? 0) === 60019630, 'Seller listing must accept a name string');
    ob_start();
    handle_list_sellers($conn, ['name' => 'Account id'], true);
    $result = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
    $ids = array_map('intval', array_column($result['sellers'] ?? [], 'id'));
    search_test_assert(in_array(77, $ids, true), 'Seller listing must accept a partial name');
    $conn->query("UPDATE users SET seller_status = 'suspended' WHERE id = 60019630");
    ob_start();
    handle_list_sellers($conn, ['q' => 'CEO'], true);
    $result = json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
    search_test_assert($result['sellers'] === [], 'Public seller search must still exclude suspended sellers');

    $active = svip_equipment_payload($conn, 60019630);
    search_test_assert($active['svip_level'] === 5 && $active['has_active_svip'], 'Profile SVIP payload must exist and retain active membership');
    search_test_assert($active['equipped']['svip_frame'] === true && $active['equipped']['svip_mic'] === true, 'Missing preferences default to equipped');
    svip_equipment_set($conn, 60019630, 'svip_frame', false);
    search_test_assert(svip_equipment_payload($conn, 60019630)['equipped']['svip_frame'] === false, 'Preserve disabled equipment');
    foreach ([0, 99999999, 60019631, 60019632] as $id) {
        $inactive = svip_equipment_payload($conn, $id);
        search_test_assert($inactive['svip_level'] === 0 && $inactive['equipped'] === [], 'Invalid, unknown, expired, and inactive SVIP must return a valid empty payload');
    }
    echo "User search regression tests passed (HTTP helpers, Coin Agency ID resolution, room admin, WebSocket, SVIP profile payload).\n";
} finally {
    $conn->query('DROP DATABASE `' . $database . '`');
    $conn->close();
}
