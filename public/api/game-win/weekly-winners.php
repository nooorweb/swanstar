<?php
/**
 * GET /api/game-win/weekly-winners.php?user_id={USER_OR_UNIQUE_ID}&period=this_week&limit=50
 *
 * Returns up to 50 users from the viewer's country with the most coins won
 * across distinct settled winning rounds. period: this_week | last_week.
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/game_win_helper.php';
require_once dirname(__DIR__, 2) . '/unique_id_history_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}
$userRef = trim((string) ($_GET['user_id'] ?? $_GET['uid'] ?? $_GET['userId'] ?? $_GET['id'] ?? $_GET['vanity'] ?? $_GET['unique_user_id'] ?? ''));
$period = strtolower(trim((string) ($_GET['period'] ?? 'this_week')));
$period = $period === 'last_week' ? 'last_week' : 'this_week';

if ($userRef === '' || preg_match('~^\{.*\}$~', $userRef)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'user_id is required']);
    exit;
}

try {
    $userId = unique_id_resolve_user_id($conn, $userRef);
    if ($userId <= 0 && ctype_digit($userRef)) {
        $userId = (int) $userRef;
    }
    if ($userId <= 0) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        exit;
    }

    $viewer = game_win_fetch_user($conn, $userId);
    $countryCode = game_win_normalize_country((string) ($viewer['country'] ?? ''));
    if ($countryCode === '') {
        http_response_code(422);
        echo json_encode([
            'status' => 'error',
            'message' => 'The user must have a country before rankings can be shown',
        ]);
        exit;
    }

    $window = game_win_week_window($period);
    game_win_backfill_recent_country($conn, $countryCode);
    $rangeSql = "SELECT {$window['start_sql']} AS starts_at, {$window['end_sql']} AS ends_at";
    $rangeResult = $conn->query($rangeSql);
    $range = $rangeResult ? ($rangeResult->fetch_assoc() ?: []) : [];
    $limit = isset($_GET['limit']) ? max(1, min(100, (int) $_GET['limit'])) : 50;
    $winners = game_win_get_weekly_top4($conn, $countryCode, $period, $limit);

    echo json_encode([
        'status' => 'success',
        'message' => 'Weekly game winners fetched',
        'data' => [
            'viewer_user_id' => $userId,
            'viewer' => [
                'user_id' => $userId,
                'unique_user_id' => (string) ($viewer['unique_user_id'] ?? ''),
                'user_name' => (string) ($viewer['user_name'] ?? 'User'),
                'profile_url' => (string) ($viewer['profile_url'] ?? ''),
            ],
            'country' => game_win_country_label($countryCode),
            'country_code' => $countryCode,
            'period' => $period,
            'period_label' => $period === 'last_week' ? 'Last week winners' : 'This week winners',
            'starts_at' => (string) ($range['starts_at'] ?? ''),
            'ends_at' => (string) ($range['ends_at'] ?? ''),
            'total' => count($winners),
            'winners' => $winners,
            'ranking_rule' => 'Highest total coins won; ties use winning-round count, biggest win, then user ID.',
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to fetch weekly game winners',
    ]);
}
