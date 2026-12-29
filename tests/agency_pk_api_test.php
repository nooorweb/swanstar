<?php
/**
 * Isolated tests of the actual API entrypoint, authentication, and authorization.
 * Run: php tests/agency_pk_api_test.php
 *
 * Uses the in-memory SQL adapter in agency_pk_workflows_test.php; no network.
 * Refuses to run if a local production config.php would be loaded by the API.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('AGENCY_PK_TEST_SKIP_CONFIG', true);
define('AGENCY_PK_FIXTURES_ONLY', true);
require_once __DIR__ . '/agency_pk_workflows_test.php';

$case = $_SERVER['argv'][1] ?? '';
if ($case !== '') {
    if (!defined('MYSQLI_REPORT_ERROR')) { define('MYSQLI_REPORT_ERROR', 1); }
    if (!defined('MYSQLI_REPORT_STRICT')) { define('MYSQLI_REPORT_STRICT', 2); }
    if (!function_exists('mysqli_report')) { function mysqli_report(int $flags): bool { return true; } }
    $conn = fixtures();
    $conn->db->exec(<<<'SQL'
CREATE TABLE admins (id INTEGER PRIMARY KEY, username TEXT, role TEXT, country TEXT, is_active INTEGER);
CREATE TABLE admin_permissions (admin_id INTEGER, permission_key TEXT);
INSERT INTO admins VALUES (9,'global','admin','Global',1),(10,'pkadmin','super_admin','Pakistan',1),(11,'disabled','admin','Global',0),(12,'noperm','sub_admin','Pakistan',1);
INSERT INTO agency_pk_reward_claims (id,event_id,country_code,agency_id,owner_user_id,rank_position,eligible_coins,eligible_usd,status) VALUES (1,1,'PK',1,101,1,25000000000,25000,'eligible'),(2,1,'BD',2,201,1,25000000000,25000,'eligible');
SQL);
    $API_TOKEN = 'test-static-token';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = ['action' => 'admin_overview'];
    $_POST = [];
    $_SESSION = ['user_id' => 9, 'admin_last_activity' => time(), 'agency_pk_csrf_token' => 'test-csrf'];
    if (str_starts_with($case, 'ongoing_')) {
        $conn->now = '2026-12-02 19:00:00';
        $conn->db->exec("UPDATE agency_pk_events SET start_at_utc='2026-11-30 19:00:00',end_at_utc=NULL,is_finalized=0");
    }
    switch ($case) {
        case 'anonymous': $_SESSION = []; break;
        case 'inactive': $_SESSION['user_id'] = 11; break;
        case 'expired': $_SESSION['admin_last_activity'] = time() - 601; break;
        case 'spoof_role':
            $_SESSION['user_id'] = 12;
            $_SESSION['role'] = 'admin';
            $_SESSION['permissions'] = ['agency_manage'];
            break;
        case 'country_overview':
            $_SESSION['user_id'] = 10;
            $_GET['country'] = 'BD';
            break;
        case 'country_board':
        case 'country_reward':
            $_SESSION['user_id'] = 10;
            $_GET = ['action' => $case === 'country_board' ? 'board' : 'reward', 'country' => 'BD', 'user_id' => 'ownerbd'];
            break;
        case 'csrf_missing':
        case 'csrf_invalid':
        case 'claim_pk':
        case 'claim_cross_country':
        case 'country_config':
        case 'frozen_config':
        case 'reopen':
        case 'config_valid':
        case 'bearer_missing_actor':
        case 'bearer_actor':
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = [];
            $_POST = ['action' => 'admin_claim_action', 'claim_id' => 1, 'claim_action' => 'approve'];
            if (in_array($case, ['csrf_missing','csrf_invalid','claim_pk','claim_cross_country','bearer_missing_actor','bearer_actor'], true)) {
                $conn->db->exec('UPDATE agency_pk_events SET is_finalized=1');
            }
            if ($case !== 'csrf_missing') { $_SERVER['HTTP_X_AGENCY_PK_CSRF'] = $case === 'csrf_invalid' ? 'wrong' : 'test-csrf'; }
            if (in_array($case, ['claim_pk','claim_cross_country','country_config'], true)) { $_SESSION['user_id'] = 10; }
            if ($case === 'claim_cross_country') { $_POST['claim_id'] = 2; }
            if (in_array($case, ['country_config','frozen_config','reopen','config_valid'], true)) {
                $_POST = ['action' => 'admin_update_config', 'target_usd' => '30000.00'];
            }
            if ($case === 'frozen_config') { $conn->db->exec('UPDATE agency_pk_events SET is_finalized=1'); }
            if ($case === 'reopen') { $_POST['reopen'] = 1; }
            if (str_starts_with($case, 'bearer_')) {
                $_SESSION = [];
                unset($_SERVER['HTTP_X_AGENCY_PK_CSRF']);
                $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer test-static-token';
                if ($case === 'bearer_actor') { $_POST['admin_id'] = 9; }
            }
            break;
        case 'ongoing_time':
            $_SESSION = [];
            $_GET = ['action' => 'time'];
            break;
        case 'ongoing_config':
        case 'open_config':
        case 'ongoing_invalid_end':
        case 'ongoing_finalize':
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = [];
            $_SERVER['HTTP_X_AGENCY_PK_CSRF'] = 'test-csrf';
            $_POST = ['action' => 'admin_update_config', 'end_at_local' => ''];
            if ($case === 'ongoing_invalid_end') { $_POST['end_at_local'] = 'bad-date'; }
            if ($case === 'ongoing_finalize') { $_POST = ['action' => 'admin_finalize_event']; }
            break;
        case 'mutation_get': $_GET = ['action' => 'admin_finalize_event']; break;
        case 'board_post': $_SERVER['REQUEST_METHOD'] = 'POST'; $_GET = ['action' => 'board']; break;
        default: throw new RuntimeException('Unknown API test case');
    }
    ob_start();
    register_shutdown_function(static function () use ($conn) {
        $raw = ob_get_clean();
        echo json_encode([
            'code' => http_response_code() ?: 200,
            'body' => json_decode($raw, true),
            'claims' => $conn->db->query('SELECT id,status FROM agency_pk_reward_claims ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'event' => $conn->db->query('SELECT target_usd,target_coins,is_finalized FROM agency_pk_events WHERE id=1')->fetch(PDO::FETCH_ASSOC),
        ]);
    });
    require __DIR__ . '/../public/agency_pk_api.php';
    exit;
}

function api_case(string $name): array
{
    $command = escapeshellarg(PHP_BINARY) . ' -n -d extension_dir=' . escapeshellarg(ini_get('extension_dir'))
        . ' -d extension=pdo_sqlite ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($name);
    $output = shell_exec($command);
    $result = json_decode($output ?? '', true);
    if (!is_array($result)) { throw new RuntimeException("Invalid API harness output for {$name}: {$output}"); }
    return $result;
}

try {
    foreach (['anonymous','inactive','expired','spoof_role'] as $name) {
        check(api_case($name)['code'] === 403, "API denies {$name} admin session");
    }
    foreach (['csrf_missing','csrf_invalid'] as $name) {
        $result = api_case($name);
        check($result['code'] === 403 && $result['claims'][0]['status'] === 'eligible', "API rejects {$name} without mutating claims");
    }
    $result = api_case('country_overview');
    check($result['code'] === 200 && $result['body']['selected_country'] === 'PK'
        && $result['body']['countries'] === ['PK'] && count($result['body']['claims']) === 1,
        'country admin overview limits country list, standings, and claims');
    $result = api_case('country_board');
    check($result['code'] === 200 && $result['body']['country']['code'] === 'PK', 'country admin board cannot select another country');
    $result = api_case('country_reward');
    check($result['code'] === 200 && $result['body']['viewer']['country_code'] === 'PK' && $result['body']['viewer_claim'] === null,
        'country admin reward request cannot retrieve other country claim');
    $result = api_case('claim_pk');
    check($result['code'] === 200 && $result['claims'][0]['status'] === 'approved', 'country admin may approve own country claim with CSRF token');
    $result = api_case('claim_cross_country');
    check($result['code'] === 403 && $result['claims'][1]['status'] === 'eligible', 'country admin cannot approve cross country claim');
    check(api_case('country_config')['code'] === 403, 'country admin cannot edit global event configuration');
    $result = api_case('frozen_config');
    check($result['code'] === 400 && $result['event']['target_usd'] == 25000, 'finalized event configuration remains immutable');
    check(api_case('reopen')['code'] === 400, 'API refuses reopening final standings');
    $result = api_case('config_valid');
    check($result['code'] === 200 && $result['event']['target_usd'] == 30000 && $result['event']['target_coins'] == 30000000000,
        'global admin can save configuration with exact derived target');
    check(api_case('bearer_missing_actor')['code'] === 403, 'static bearer mutations require active audit actor');
    check(api_case('bearer_actor')['code'] === 200, 'static bearer with active actor may approve claim');
    check(api_case('mutation_get')['code'] === 405, 'GET cannot finalize event');
    check(api_case('board_post')['code'] === 405, 'POST cannot invoke read board route');
    $openTime = api_case('ongoing_time');
    check($openTime['code'] === 200 && $openTime['body']['is_ongoing'] && !$openTime['body']['is_ended']
        && $openTime['body']['seconds_elapsed'] === 172800, 'time API exposes active elapsed timer');
    foreach (['ongoing_config', 'open_config'] as $caseName) {
        $openConfig = api_case($caseName);
        check($openConfig['code'] === 200 && $openConfig['body']['event']['end_at_utc'] === null,
            "API saves blank end date: {$caseName}");
    }
    check(api_case('ongoing_invalid_end')['code'] === 400, 'API still rejects invalid nonempty end dates');
    $openFinalize = api_case('ongoing_finalize');
    check(!$openFinalize['body']['success'] && !$openFinalize['body']['event']['is_frozen'], 'API cannot freeze ongoing event');

    echo "\n{$checks} Agency PK API authorization checks passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n" . $error->getTraceAsString() . "\n");
    exit(1);
}
