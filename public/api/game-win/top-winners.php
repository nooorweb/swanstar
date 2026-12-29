<?php
/**
 * GET /api/game-win/top-winners?country=PK&period=all
 * Also: /api/game-win/top-winners.php
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/game_win_helper.php';

header('Content-Type: application/json');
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

$country = trim((string) ($_GET['country'] ?? ''));
$period = strtolower(trim((string) ($_GET['period'] ?? 'all')));
$userId = isset($_GET['user_id']) ? (int) $_GET['user_id'] : 0;

if ($country === '' && $userId > 0) {
    $user = game_win_fetch_user($conn, $userId);
    $country = (string) ($user['country'] ?? '');
}

$countryCode = game_win_normalize_country($country);
if ($countryCode === '') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'country is required (e.g. PK or Pakistan). Or pass user_id.',
    ]);
    exit;
}

if (!in_array($period, ['all', 'today', 'week', 'month'], true)) {
    $period = 'all';
}

try {
    game_win_ensure_schema($conn);
    $winners = game_win_get_top5($conn, $countryCode, $period, true);

    echo json_encode([
        'status' => 'success',
        'message' => 'Top winners fetched',
        'data' => [
            'country' => game_win_country_label($countryCode),
            'country_code' => $countryCode,
            'period' => $period,
            'min_win_coins' => (int) GAME_WIN_ANNOUNCE_MIN_COINS,
            'total' => count($winners),
            'winners' => $winners,
            'rule' => [
                'qualify' => 'gain win_coins >= ' . (int) GAME_WIN_ANNOUNCE_MIN_COINS . ' AND user.country set',
                'top5' => 'Unique users per country ranked by highest single qualified win DESC',
            ],
            'websocket' => [
                'url' => 'wss://' . parse_url(game_win_base_url(), PHP_URL_HOST) . ':' . game_win_default_public_port() . '/?user_id={USER_ID}&country=' . rawurlencode($countryCode),
                'events' => ['game_win:announcement', 'game_win:top5_updated', 'game_win:top5', 'game_win:connected'],
                'scope' => 'country_only',
            ],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to fetch top winners',
        'error' => $e->getMessage(),
    ]);
}
