<?php
/**
 * SUD games global ON/OFF flag for mobile app.
 * GET or POST — no auth required.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

define('SKIP_SESSION', true);
try {
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/sud_game_visibility_helper.php';

sud_visibility_ensure_schema($conn);
$enabled = sud_provider_enabled($conn);
$appId = sud_get_setting($conn, 'app_id');
if ($appId === null || $appId === '' || $appId === '2060271097863938048') {
    $appId = '2108123775193014272';
}
$appKey = sud_get_setting($conn, 'app_key');
if ($appKey === null || $appKey === '') {
    $appKey = 'tc3esdsto6fawd14dak4dtckdy1dmcly';
}
$isTestEnv = sud_is_test_env($conn);

echo json_encode([
    'status' => 'success',
    'enabled' => $enabled,
    'provider' => 'sud',
    'app_id' => $appId,
    'appId' => $appId,
    'app_key' => $appKey,
    'appKey' => $appKey,
    'isTestEnv' => $isTestEnv,
    'is_test_env' => $isTestEnv,
    'games' => [
        ['mgid' => '1641330097642704898', 'name' => 'Big Eater'],
        ['mgid' => '1900380052055908354', 'name' => 'fruit party'],
        ['mgid' => '1765373136321560578', 'name' => 'Ludo'],
        ['mgid' => '2095048183333588993', 'name' => 'GreedyKing'],
        ['mgid' => '1900379352064319489', 'name' => 'TeenPatti'],
        ['mgid' => '1900379203401408513', 'name' => 'piratefishing'],
        ['mgid' => '1930441621103575042', 'name' => 'gatesofOlympus']
    ]
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load SUD status',
        'enabled' => true,
        'provider' => 'sud',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
