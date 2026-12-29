<?php
/**
 * Official Ranking Event API
 * Endpoint: /official_ranking_api.php
 *
 * Public GET actions:
 *   - board (default): Global Top 50 official ranking, countdown, viewer rank, rules, reward
 *   - rankings: alias for board
 *   - reward: iPhone 17 + 60M coins reward specification & viewer claim status
 *   - time: lightweight server clock sync
 *
 * Admin GET/POST actions (Admin session OR Authorization: Bearer $API_TOKEN):
 *   - admin_overview
 *   - admin_update_config
 *   - admin_finalize_event
 *   - admin_claim_action
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
if (!defined('SKIP_JSON_HEADER')) {
    define('SKIP_JSON_HEADER', true);
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Official-Ranking-CSRF');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$configFile = __DIR__ . '/config.php';
if (!(PHP_SAPI === 'cli' && defined('OFFICIAL_RANKING_TEST_SKIP_CONFIG') && OFFICIAL_RANKING_TEST_SKIP_CONFIG === true) && is_file($configFile)) {
    require_once $configFile;
}
require_once __DIR__ . '/official_ranking_helper.php';

if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_error) {
    http_response_code(503);
    echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Database unavailable']);
    exit;
}

$rawBody = file_get_contents('php://input');
$jsonBody = $rawBody ? json_decode($rawBody, true) : null;
if ($rawBody && str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') && !is_array($jsonBody)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid JSON object is required']);
    exit;
}
$req = is_array($jsonBody) ? array_merge($_GET, $_POST, $jsonBody) : array_merge($_GET, $_POST);
$action = strtolower(trim((string) ($req['action'] ?? 'board')));

function official_ranking_api_is_admin(array $req, ?string $apiToken): array
{
    global $conn;
    require_once __DIR__ . '/admin_staff_access_helper.php';
    $denied = ['ok' => false, 'admin_id' => 0, 'is_super' => false, 'country' => '', 'via_token' => false];
    $bearer = official_ranking_extract_bearer_token();
    if ($apiToken && $bearer !== '' && hash_equals((string) $apiToken, $bearer)) {
        $adminId = (int) ($req['admin_id'] ?? 0);
        if ($adminId > 0) {
            $st = $conn->prepare('SELECT id FROM admins WHERE id = ? AND is_active = 1 LIMIT 1');
            $st->bind_param('i', $adminId);
            $st->execute();
            $adminId = (int) ($st->get_result()->fetch_assoc()['id'] ?? 0);
            $st->close();
        }
        return ['ok' => true, 'admin_id' => $adminId, 'is_super' => true, 'country' => '', 'via_token' => true];
    }

    if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
        session_start();
    }
    $sid = (int) ($_SESSION['user_id'] ?? 0);
    if ($sid <= 0) {
        return $denied;
    }
    $lastActivity = (int) ($_SESSION['admin_last_activity'] ?? 0);
    if ($lastActivity <= 0 || time() - $lastActivity > 600) {
        return $denied;
    }
    $st = $conn->prepare('SELECT id, role, country, is_active FROM admins WHERE id = ? LIMIT 1');
    $st->bind_param('i', $sid);
    $st->execute();
    $admin = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$admin || !(int) $admin['is_active']) {
        return $denied;
    }
    $isSuper = strtolower(trim((string) $admin['role'])) === 'admin';
    $hasPerm = $isSuper || admin_staff_has_key($conn, $admin, 'agency_manage');
    if (!$hasPerm) {
        return $denied;
    }
    $country = trim((string) $admin['country']);
    if (!$isSuper && $country !== '' && strcasecmp($country, 'Global') !== 0 && !official_ranking_is_valid_country($country)) {
        return $denied;
    }
    $_SESSION['admin_last_activity'] = time();
    return [
        'ok' => true,
        'admin_id' => $sid,
        'is_super' => $isSuper,
        'country' => $isSuper || strcasecmp($country, 'Global') === 0 ? '' : game_win_normalize_country($country),
        'via_token' => false,
    ];
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    official_ranking_ensure_schema($conn);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $readActions = ['board', 'rankings', 'reward', 'time', 'admin_overview'];
    if (!in_array($method, ['GET', 'POST'], true)
        || (in_array($action, $readActions, true) && $method !== 'GET')) {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        exit;
    }

    // Public GET routes (always Global Top 50)
    if ($action === 'board' || $action === 'rankings') {
        $auth = official_ranking_api_is_admin($req, $API_TOKEN ?? null);
        $payload = official_ranking_get_board_payload($conn, $req, $auth['ok']);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'reward') {
        $auth = official_ranking_api_is_admin($req, $API_TOKEN ?? null);
        $payload = official_ranking_get_reward_payload($conn, $req, $auth['ok']);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'time') {
        $event = official_ranking_get_event($conn, $req['event_key'] ?? null, true);
        echo json_encode([
            'success' => true,
            'status' => 'success',
            'server_time_utc' => $event['server_time_utc'],
            'seconds_remaining' => $event['seconds_remaining'],
            'seconds_elapsed' => $event['seconds_elapsed'],
            'is_ongoing' => $event['is_ongoing'],
            'event_status' => $event['status'],
            'is_ended' => $event['is_ended'],
            'is_frozen' => $event['is_frozen'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Admin routes
    $auth = official_ranking_api_is_admin($req, $API_TOKEN ?? null);
    if (!$auth['ok']) {
        http_response_code(403);
        echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Admin authorization required']);
        exit;
    }
    if ($method === 'POST') {
        if ($auth['admin_id'] <= 0) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'An active admin_id is required for the audit trail']);
            exit;
        }
        if (!$auth['via_token']) {
            $expected = (string) ($_SESSION['official_ranking_csrf_token'] ?? '');
            $submitted = (string) ($_SERVER['HTTP_X_OFFICIAL_RANKING_CSRF'] ?? '');
            if ($expected === '' || !hash_equals($expected, $submitted)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Session verification failed. Reload the admin page.']);
                exit;
            }
        }
    }

    if ($action === 'admin_overview') {
        $event = official_ranking_get_event($conn, $req['event_key'] ?? null, true);
        $rankings = array_slice(official_ranking_compute_global_rankings($conn, $event), 0, 50);

        $claims = [];
        $eventId = (int) $event['id'];
        $cSt = $conn->prepare("
            SELECT c.*,
                   COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), 'Official') AS official_name,
                   u.unique_user_id AS official_unique_id
            FROM official_ranking_reward_claims c
            LEFT JOIN users u ON u.id = c.official_user_id
            WHERE c.event_id = ?
            ORDER BY c.rank_position ASC, c.id ASC
        ");
        if ($cSt) {
            $cSt->bind_param('i', $eventId);
            $cSt->execute();
            $cRes = $cSt->get_result();
            while ($cr = $cRes->fetch_assoc()) {
                $claims[] = $cr;
            }
            $cSt->close();
        }

        echo json_encode([
            'success' => true,
            'status' => 'success',
            'event' => $event,
            'countries' => ['GLOBAL'],
            'selected_country' => 'GLOBAL',
            'rankings' => $rankings,
            'claims' => $claims,
            'permissions' => ['configure' => $auth['is_super'], 'finalize' => $auth['is_super'], 'claim_actions' => true],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'admin_update_config') {
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'status' => 'error', 'message' => 'POST required']);
            exit;
        }
        if (!$auth['is_super']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Super admin required to update event config']);
            exit;
        }

        $event = official_ranking_get_event($conn, $req['event_key'] ?? null, false);
        $tz = trim((string) ($req['timezone'] ?? $event['timezone']));
        if ($tz === '') {
            $tz = 'Asia/Karachi';
        }
        try {
            new DateTimeZone($tz);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Invalid timezone']);
            exit;
        }

        $startUtc = $event['start_at_utc'];
        if (!empty($req['start_at_utc'])) {
            $startUtc = (string) $req['start_at_utc'];
        } elseif (!empty($req['start_at_local'])) {
            $conv = official_ranking_local_to_utc((string) $req['start_at_local'], $tz);
            if ($conv === null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Invalid start_at_local']);
                exit;
            }
            $startUtc = $conv;
        }

        $endUtc = $event['end_at_utc'];
        if (!empty($req['end_at_utc'])) {
            $endUtc = (string) $req['end_at_utc'];
        } elseif (!empty($req['end_at_local'])) {
            $conv = official_ranking_local_to_utc((string) $req['end_at_local'], $tz);
            if ($conv === null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Invalid end_at_local']);
                exit;
            }
            $endUtc = $conv;
        }

        if ((array_key_exists('end_at_utc', $req) && trim((string) $req['end_at_utc']) === '')
            || (array_key_exists('end_at_local', $req) && trim((string) $req['end_at_local']) === '')) {
            $endUtc = null;
        }
        $startUtc = official_ranking_local_to_utc($startUtc, 'UTC');
        if ($endUtc !== null) {
            $endUtc = official_ranking_local_to_utc($endUtc, 'UTC');
            if ($endUtc === null) {
                throw new InvalidArgumentException('Invalid UTC end date');
            }
        }
        if ($startUtc === null) {
            throw new InvalidArgumentException('Invalid UTC event dates');
        }
        if ($endUtc !== null && $endUtc <= $startUtc) {
            throw new InvalidArgumentException('Deadline must be after start time');
        }

        $metric = trim((string) ($req['ranking_metric'] ?? $event['ranking_metric']));
        if ($metric !== 'official_earnings') {
            throw new InvalidArgumentException('Invalid ranking metric');
        }
        $rewardMode = trim((string) ($req['reward_mode'] ?? $event['reward_mode']));
        if (!in_array($rewardMode, ['top_qualifying_only', 'all_qualifying'], true)) {
            throw new InvalidArgumentException('Invalid reward mode');
        }

        $targetUsd = official_ranking_decimal($req['target_usd'] ?? $event['target_usd_raw']);
        $coinsPerUsd = official_ranking_decimal($req['coins_per_usd'] ?? $event['coins_per_usd_raw']);
        $targetCoins = official_ranking_decimal_multiply($targetUsd, $coinsPerUsd);
        $rewardCoins = official_ranking_decimal($req['reward_coins'] ?? $event['reward_coins_raw']);
        if (official_ranking_decimal_compare($targetUsd, '0.00') <= 0 || official_ranking_decimal_compare($coinsPerUsd, '1.00') < 0
            || official_ranking_decimal_compare($rewardCoins, '0.00') <= 0
            || official_ranking_decimal_compare($rewardCoins, '9999999999999.99') > 0
            || official_ranking_decimal_compare($targetUsd, '999999999999999999.99') > 0
            || official_ranking_decimal_compare($coinsPerUsd, '999999999999999999.99') > 0
            || official_ranking_decimal_compare($targetCoins, '9999999999999999999999.99') > 0) {
            throw new InvalidArgumentException('Amounts must be positive and fit the event and wallet limits');
        }
        $rewardItem = trim((string) ($req['reward_item_name'] ?? $event['reward_item_name'])) ?: 'iPhone 17';
        if (strlen($rewardItem) > 120) {
            throw new InvalidArgumentException('Reward name is too long');
        }
        $isActive = isset($req['is_active']) ? ((int) $req['is_active'] ? 1 : 0) : ($event['is_active'] ? 1 : 0);
        if (!empty($req['reopen'])) {
            throw new InvalidArgumentException('Final standings cannot be reopened; create a separate event');
        }

        $eventId = (int) $event['id'];
        $conn->begin_transaction();
        try {
            $lock = $conn->prepare('SELECT is_finalized, end_at_utc FROM official_ranking_events WHERE id = ? FOR UPDATE');
            $lock->bind_param('i', $eventId);
            $lock->execute();
            $lockedEvent = $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$lockedEvent || (int) $lockedEvent['is_finalized'] || (!empty($lockedEvent['end_at_utc']) && official_ranking_server_now_utc($conn) >= $lockedEvent['end_at_utc'])) {
                throw new InvalidArgumentException('Event has ended; its configuration and final standings are locked');
            }
            $st = $conn->prepare("
                UPDATE official_ranking_events
                SET ranking_metric = ?, start_at_utc = ?, end_at_utc = ?, timezone = ?,
                    target_usd = ?, coins_per_usd = ?, target_coins = ?, reward_coins = ?,
                    reward_item_name = ?, reward_mode = ?, is_active = ?
                WHERE id = ?
            ");
            $st->bind_param(
                'ssssssssssii',
                $metric, $startUtc, $endUtc, $tz,
                $targetUsd, $coinsPerUsd, $targetCoins, $rewardCoins,
                $rewardItem, $rewardMode, $isActive, $eventId
            );
            $st->execute();
            $st->close();

            official_ranking_write_admin_log($conn, (int) $auth['admin_id'], 0, 'official_ranking_config_update', "Updated Official Ranking event #{$eventId}");
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
        $updated = official_ranking_get_event($conn, $event['event_key'], true);

        echo json_encode(['success' => true, 'status' => 'success', 'message' => 'Event configuration saved', 'event' => $updated], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'admin_finalize_event') {
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'status' => 'error', 'message' => 'POST required']);
            exit;
        }
        if (!$auth['is_super']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Super admin required to finalize event']);
            exit;
        }
        $event = official_ranking_get_event($conn, $req['event_key'] ?? null, false);
        $ok = official_ranking_maybe_auto_freeze($conn, $event, true);
        if ($ok) {
            official_ranking_write_admin_log($conn, (int) $auth['admin_id'], 0, 'official_ranking_finalize', 'Finalized event #' . $event['id']);
        }
        $fresh = official_ranking_get_event($conn, $event['event_key'], false);
        echo json_encode([
            'success' => $ok,
            'status' => $ok ? 'success' : 'error',
            'message' => $ok ? 'Event standings frozen and eligible claims generated' : 'Failed to finalize event',
            'event' => $fresh,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'admin_claim_action') {
        if ($method !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'status' => 'error', 'message' => 'POST required']);
            exit;
        }
        if (!$auth['is_super'] && $auth['country'] !== '') {
            http_response_code(403);
            echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Global super admin required for Official Ranking claims']);
            exit;
        }
        $claimId = (int) ($req['claim_id'] ?? 0);
        $claimAction = trim((string) ($req['claim_action'] ?? ''));
        $notes = trim((string) ($req['notes'] ?? ''));

        $res = official_ranking_admin_process_claim($conn, $claimId, (int) $auth['admin_id'], $claimAction, $notes);
        if (!$res['ok']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'status' => 'error', 'message' => $res['message']], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'success' => true,
            'status' => 'success',
            'message' => $res['message'],
            'claim' => $res['claim'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Unknown action']);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Official Ranking API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Event data is temporarily unavailable. Please retry.']);
}
