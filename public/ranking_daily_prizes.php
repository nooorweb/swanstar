<?php
/**
 * Basic Rankings daily prize bar.
 * GET /ranking_daily_prizes.php?board=wealth|charm&user_id={viewer}&period=daily
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/ranking_daily_prize_helper.php';

function ranking_daily_fail(int $code, string $errorCode, string $message): void
{
    http_response_code($code);
    echo json_encode([
        'status' => 'error',
        'code' => $errorCode,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    ranking_daily_fail(405, 'method_not_allowed', 'Method not allowed');
}

$userRaw = trim((string) ($_GET['user_id'] ?? ''));
if ($userRaw === '' || !ctype_digit($userRaw) || (int) $userRaw <= 0) {
    ranking_daily_fail(400, 'invalid_user_id', 'user_id is required and must be a positive integer');
}

$board = strtolower(trim((string) ($_GET['board'] ?? '')));
if ($board !== 'wealth' && $board !== 'charm') {
    ranking_daily_fail(400, 'invalid_board', 'board must be wealth or charm');
}

$period = strtolower(trim((string) ($_GET['period'] ?? 'daily')));
if ($period !== 'daily') {
    ranking_daily_fail(400, 'invalid_period', 'period must be daily');
}

if (!ranking_daily_user_exists($conn, $userRaw)) {
    ranking_daily_fail(400, 'invalid_user_id', 'user_id does not match a user');
}

$country = ranking_daily_resolve_country($conn, $userRaw);
if ($country === null) {
    ranking_daily_fail(400, 'ranking_country_required', 'Country identity is required. Send the logged-in user as user_id, or a per-user Bearer token.');
}

ranking_daily_ensure_schema($conn);

echo json_encode([
    'status' => 'success',
    'data' => ranking_daily_payload($conn, $board, $country),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
