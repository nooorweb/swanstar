<?php
/**
 * Isolated tests of the Official Ranking API entrypoint, auth, and CSRF.
 * Run: php tests/official_ranking_api_test.php
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('OFFICIAL_RANKING_TEST_SKIP_CONFIG', true);
define('OFFICIAL_RANKING_FIXTURES_ONLY', true);
require_once __DIR__ . '/official_ranking_workflows_test.php';

$case = $_SERVER['argv'][1] ?? '';
if ($case !== '') {
    if (!defined('MYSQLI_REPORT_ERROR')) { define('MYSQLI_REPORT_ERROR', 1); }
    if (!defined('MYSQLI_REPORT_STRICT')) { define('MYSQLI_REPORT_STRICT', 2); }
    if (!function_exists('mysqli_report')) { function mysqli_report(int $flags): bool { return true; } }
    $conn = official_fixtures();
    $conn->db->exec(<<<'SQL'
CREATE TABLE admins (id INTEGER PRIMARY KEY, username TEXT, role TEXT, country TEXT, is_active INTEGER);
CREATE TABLE admin_permissions (admin_id INTEGER, permission_key TEXT);
INSERT INTO admins VALUES (9,'global','admin','Global',1),(10,'pkadmin','super_admin','Pakistan',1),(11,'disabled','admin','Global',0),(12,'noperm','sub_admin','Pakistan',1);
INSERT INTO official_ranking_reward_claims (id,event_id,country_code,official_user_id,rank_position,eligible_coins,eligible_usd,status) VALUES (1,1,'PK',11,1,35000000000,35000,'eligible');
SQL);
    $API_TOKEN = 'test-static-token';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = ['action' => 'admin_overview'];
    $_POST = [];
    $_SESSION = ['user_id' => 9, 'admin_last_activity' => time(), 'official_ranking_csrf_token' => 'test-csrf'];
    if (str_starts_with($case, 'ongoing_')) {
        $conn->now = '2026-12-02 19:00:00';
        $conn->db->exec("UPDATE official_ranking_events SET start_at_utc='2026-11-30 19:00:00',end_at_utc=NULL,is_finalized=0");
    }
    switch ($case) {
        case 'public_board':
            $_SESSION = [];
            $_GET = ['action' => 'board', 'user_id' => 'off1'];
            break;
        case 'public_reward':
            $_SESSION = [];
            $_GET = ['action' => 'reward', 'user_id' => 'off1'];
            break;
        case 'public_time':
            $_SESSION = [];
            $_GET = ['action' => 'time'];
            break;
        case 'anonymous': $_SESSION = []; break;
        case 'inactive': $_SESSION['user_id'] = 11; break;
        case 'expired': $_SESSION['admin_last_activity'] = time() - 601; break;
        case 'spoof_role':
            $_SESSION['user_id'] = 12;
            $_SESSION['role'] = 'admin';
            $_SESSION['permissions'] = ['agency_manage'];
            break;
        case 'csrf_missing':
        case 'csrf_invalid':
        case 'claim_approve':
        case 'frozen_config':
        case 'reopen':
        case 'config_valid':
        case 'bearer_missing_actor':
        case 'bearer_actor':
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = [];
            $_POST = ['action' => 'admin_claim_action', 'claim_id' => 1, 'claim_action' => 'approve'];
            if (in_array($case, ['csrf_missing', 'csrf_invalid', 'claim_approve', 'bearer_missing_actor', 'bearer_actor'], true)) {
                $conn->db->exec('UPDATE official_ranking_events SET is_finalized=1');
            }
            if ($case !== 'csrf_missing') {
                $_SERVER['HTTP_X_OFFICIAL_RANKING_CSRF'] = $case === 'csrf_invalid' ? 'wrong' : 'test-csrf';
            }
            if (in_array($case, ['frozen_config', 'reopen', 'config_valid'], true)) {
                $_POST = ['action' => 'admin_update_config', 'target_usd' => '40000.00'];
            }
            if ($case === 'frozen_config') {
                $conn->db->exec('UPDATE official_ranking_events SET is_finalized=1');
            }
            if ($case === 'reopen') {
                $_POST['reopen'] = 1;
            }
            if (str_starts_with($case, 'bearer_')) {
                $_SESSION = [];
                unset($_SERVER['HTTP_X_OFFICIAL_RANKING_CSRF']);
                $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer test-static-token';
                if ($case === 'bearer_actor') {
                    $_POST['admin_id'] = 9;
                }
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
            $_SERVER['HTTP_X_OFFICIAL_RANKING_CSRF'] = 'test-csrf';
            $_POST = ['action' => 'admin_update_config', 'end_at_local' => ''];
            if ($case === 'ongoing_invalid_end') { $_POST['end_at_local'] = 'bad-date'; }
            if ($case === 'ongoing_finalize') { $_POST = ['action' => 'admin_finalize_event']; }
            break;
        case 'mutation_get':
            $_GET = ['action' => 'admin_finalize_event'];
            break;
        case 'board_post':
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = ['action' => 'board'];
            break;
        default:
            throw new RuntimeException('Unknown API test case');
    }

    ob_start();
    register_shutdown_function(static function () use ($conn) {
        $raw = ob_get_clean();
        echo json_encode([
            'code' => http_response_code() ?: 200,
            'body' => json_decode($raw, true),
            'claims' => $conn->db->query('SELECT id,status FROM official_ranking_reward_claims ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'event' => $conn->db->query('SELECT target_usd,target_coins,is_finalized FROM official_ranking_events WHERE id=1')->fetch(PDO::FETCH_ASSOC),
        ]);
    });
    require __DIR__ . '/../public/official_ranking_api.php';
    exit;
}

function or_api_case(string $name): array
{
    $command = escapeshellarg(PHP_BINARY) . ' -n -d extension_dir=' . escapeshellarg(ini_get('extension_dir'))
        . ' -d extension=pdo_sqlite ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($name);
    $output = shell_exec($command);
    $result = json_decode($output ?? '', true);
    if (!is_array($result)) {
        throw new RuntimeException("Invalid API harness output for {$name}: {$output}");
    }
    return $result;
}

try {
    $board = or_api_case('public_board');
    check($board['code'] === 200 && $board['body']['success'] && $board['body']['country']['code'] === 'GLOBAL'
        && $board['body']['reward']['item_image_url'] === '/assets/agency_pk/reward_iphone17_official.png',
        'public board returns Global Top 50 payload and exact iPhone 17 asset');

    $reward = or_api_case('public_reward');
    check($reward['code'] === 200 && $reward['body']['reward']['coins'] == 60000000
        && $reward['body']['reward']['coins_image_url'] === '/assets/agency_pk/figma/reward_coins_60m.png',
        'public reward returns 60M coins and exact coin asset');

    $time = or_api_case('public_time');
    check($time['code'] === 200 && isset($time['body']['seconds_remaining']), 'public time endpoint returns server clock');

    foreach (['anonymous', 'inactive', 'expired', 'spoof_role'] as $name) {
        check(or_api_case($name)['code'] === 403, "API denies {$name} admin session");
    }
    foreach (['csrf_missing', 'csrf_invalid'] as $name) {
        $result = or_api_case($name);
        check($result['code'] === 403 && $result['claims'][0]['status'] === 'eligible', "API rejects {$name} without mutating claims");
    }

    $result = or_api_case('claim_approve');
    check($result['code'] === 200 && $result['claims'][0]['status'] === 'approved', 'super admin can approve claim');

    check(or_api_case('frozen_config')['code'] === 400, 'finalized event rejects configuration edits');
    check(or_api_case('reopen')['code'] === 400 && (int) or_api_case('reopen')['event']['is_finalized'] === 0, 'API rejects reopening finalized events');

    $cfg = or_api_case('config_valid');
    check($cfg['code'] === 200 && (float) $cfg['event']['target_usd'] === 40000.0 && (float) $cfg['event']['target_coins'] === 40000000000.0,
        'valid super-admin config update recomputes target coins');

    check(or_api_case('bearer_missing_actor')['code'] === 403, 'bearer token mutations require active admin_id');
    check(or_api_case('bearer_actor')['code'] === 200 && or_api_case('bearer_actor')['claims'][0]['status'] === 'approved',
        'bearer token with active admin_id succeeds');

    check(or_api_case('mutation_get')['code'] === 405, 'GET requests cannot invoke admin mutations');
    check(or_api_case('board_post')['code'] === 405, 'POST requests cannot invoke read actions');

    $openTime = or_api_case('ongoing_time');
    check($openTime['code'] === 200 && $openTime['body']['is_ongoing'] && !$openTime['body']['is_ended']
        && $openTime['body']['seconds_elapsed'] === 172800, 'time API exposes active elapsed timer');
    foreach (['ongoing_config', 'open_config'] as $caseName) {
        $openConfig = or_api_case($caseName);
        check($openConfig['code'] === 200 && $openConfig['body']['event']['end_at_utc'] === null,
            "API saves blank end date: {$caseName}");
    }
    check(or_api_case('ongoing_invalid_end')['code'] === 400, 'API still rejects invalid nonempty end dates');
    $openFinalize = or_api_case('ongoing_finalize');
    check(!$openFinalize['body']['success'] && !$openFinalize['body']['event']['is_frozen'], 'API cannot freeze ongoing event');

    echo "\n{$checks} Official Ranking API tests passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
